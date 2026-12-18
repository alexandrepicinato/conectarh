<?php
declare(strict_types=1);
// Contatos: interesse mútuo confirmado ou desbloqueio por plano, créditos ou pedido pago.
if (!defined('ENCAIXA')) { http_response_code(403); exit; }

require_once __DIR__ . '/worker_billing.php';

const SERVICOS = ['contato', 'garantia', 'urgente'];

/** chave geral do superadmin: desligada, todos os serviços ativos saem sem custo */
function cobrancaAtiva(?array $b = null): bool { $b = $b ?? setting('billing'); return ($b['cobranca'] ?? true) !== false; }

function planById(array $b, ?string $id, bool $soAtivo = true): ?array {
    foreach ($b['planos'] ?? [] as $p) if (($p['id'] ?? null) === $id && (!$soAtivo || ($p['ativo'] ?? true) !== false)) return $p;
    return null;
}
function planActive(array $b, array $co): bool {
    return !empty($co['plano']) && !empty($co['plano_ate']) && $co['plano_ate'] > now() && planById($b, $co['plano']) !== null;
}
function planCovers(array $b, array $co, string $svc): bool {
    if (!planActive($b, $co)) return false;
    if ($svc === 'contato') return (int)$co['plano_saldo'] !== 0;
    return !empty(planById($b, $co['plano'])[$svc]);
}
function unlockedBy(string $companyId, string $workerId): bool {
    if (one('SELECT 1 x FROM enc_interests i JOIN enc_vacancies v ON v.id=i.vacancy_id WHERE i.type=\'contact\' AND i.worker_id=? AND v.company_id=? LIMIT 1', [$workerId, $companyId])) return true;
    return (bool)one("SELECT 1 x FROM enc_payment_orders WHERE company_id=? AND ref_worker=? AND tipo='servico' AND item='contato' AND status='confirmado' LIMIT 1", [$companyId, $workerId]);
}

/** Interesse explícito dos dois lados na mesma vaga. Chamado dentro da transação que trava a vaga. */
function releaseMutualMatch(string $vacancyId, string $workerId): array {
    $n = (int)(one("SELECT COUNT(DISTINCT type) n FROM enc_interests WHERE vacancy_id=? AND worker_id=? AND type IN ('interest','company_interest')", [$vacancyId, $workerId])['n'] ?? 0);
    if ($n !== 2) return ['matched' => false, 'released' => false];
    q(insertIgnore() . " INTO enc_interests(type,worker_id,vacancy_id,created_at) VALUES('match',?,?,?)", [$workerId, $vacancyId, now()]);
    $released = q(insertIgnore() . " INTO enc_interests(type,worker_id,vacancy_id,created_at) VALUES('contact',?,?,?)", [$workerId, $vacancyId, now()])->rowCount() > 0;
    return ['matched' => true, 'released' => $released];
}

/** aplica o efeito do serviço pago (chamado só dentro de transação) */
function applyEffect(string $companyId, string $svc, array $ref): ?array {
    $v = one('SELECT * FROM enc_vacancies WHERE id=?', [$ref['vacancyId'] ?? '']);
    if (!$v || $v['company_id'] !== $companyId) throw new ApiError('NAO_AUTORIZADO: vaga', 403);
    if ($svc === 'contato') {
        $w = one('SELECT id FROM enc_workers WHERE id=?', [$ref['workerId'] ?? '']);
        if (!$w) throw new ApiError('Candidato inválido.');
        q(insertIgnore() . ' INTO enc_interests(type,worker_id,vacancy_id,created_at) VALUES(\'contact\',?,?,?)', [$w['id'], $v['id'], now()]);
        return ['evento' => 'contato.liberado', 'vacancy_id' => $v['id'], 'worker_id' => $w['id']];
    }
    if ($svc === 'garantia') { q('UPDATE enc_vacancies SET guarantee=1 WHERE id=?', [$v['id']]); return null; }
    if ($svc === 'urgente') { q('UPDATE enc_vacancies SET urgente=1 WHERE id=?', [$v['id']]); return null; }
    throw new ApiError('Serviço desconhecido.');
}

/** consumo por plano ou créditos — transacional, com lock da empresa */
function consume(array $u, string $companyId, string $svc, array $ref, string $metodo): array {
    if (!in_array($svc, SERVICOS, true)) throw new ApiError('Serviço desconhecido.');
    $ev = null;
    $out = tx(function () use ($u, $companyId, $svc, $ref, $metodo, &$ev) {
        $co = ownCompany($u, $companyId);
        $v = one('SELECT company_id FROM enc_vacancies WHERE id=?' . forUpdate(), [$ref['vacancyId'] ?? '']);
        if (!$v || $v['company_id'] !== $companyId) throw new ApiError('NAO_AUTORIZADO: vaga', 403);
        $b = setting('billing'); $s = $b['servicos'][$svc];
        if ($svc !== 'contato' && ($s['ativo'] ?? true) === false) throw new ApiError('SERVICO_INATIVO');
        $fonte = null;
        if ($svc === 'contato') {
            if (one('SELECT 1 x FROM enc_interests WHERE type=\'contact\' AND worker_id=? AND vacancy_id=?', [$ref['workerId'] ?? '', $ref['vacancyId']])) return ['ok' => true, 'ja' => true];
            if (unlockedBy($companyId, (string)($ref['workerId'] ?? ''))) $fonte = 'ja_pago';
        }
        $delta = 0;
        if ($fonte === null) {
            if (!cobrancaAtiva($b)) $fonte = 'gratis';
            elseif ($svc !== 'contato' && !empty($s['gratis'])) $fonte = 'gratis';
            elseif ($metodo === 'plano') {
                if (empty($b['formas']['mensalidade']) || empty($s['formas']['mensalidade'])) throw new ApiError('FORMA_NAO_ACEITA');
                if (!planCovers($b, $co, $svc)) throw new ApiError('PLANO_SEM_COBERTURA');
                if ($svc === 'contato' && (int)$co['plano_saldo'] > 0) { $co['plano_saldo'] = (int)$co['plano_saldo'] - 1; $delta = -1; }
                $fonte = 'plano';
            } elseif ($metodo === 'creditos') {
                if (empty($b['formas']['creditos']) || empty($s['formas']['creditos'])) throw new ApiError('FORMA_NAO_ACEITA');
                $cost = max(1, (int)($s['creditos'] ?? 1));
                if ((int)$co['creditos'] < $cost) throw new ApiError('SALDO_INSUFICIENTE');
                $co['creditos'] = (int)$co['creditos'] - $cost; $delta = -$cost; $fonte = 'creditos';
            } else throw new ApiError('FORMA_NAO_ACEITA');
        }
        if ($fonte === 'plano' || $fonte === 'creditos') {
            q('UPDATE enc_companies SET plano_saldo=?, creditos=? WHERE id=?', [$co['plano_saldo'], $co['creditos'], $co['id']]);
            ledger($co, $fonte, $delta, $fonte === 'creditos' ? (int)$co['creditos'] : (int)$co['plano_saldo'], (string)$s['nm'], $ref, $u);
        }
        $ev = applyEffect($companyId, $svc, $ref);
        return ['ok' => true, 'fonte' => $fonte, 'creditos' => (int)$co['creditos'], 'plano_saldo' => (int)$co['plano_saldo']];
    });
    if ($ev) enqueueEvent($ev['evento'], ['vacancy_id' => $ev['vacancy_id'], 'worker_id' => $ev['worker_id']]);
    bump();
    return $out;
}

function orderValue(array $b, string $tipo, string $item): ?array {
    if ($tipo === 'servico') { $s = $b['servicos'][$item] ?? null; return $s ? ['valor' => (float)$s['preco'], 'nm' => $s['nm']] : null; }
    if ($tipo === 'plano') { $p = planById($b, $item); return $p ? ['valor' => (float)$p['preco'], 'nm' => 'Plano ' . $p['nm'] . ' (' . (int)$b['diasPlano'] . ' dias)'] : null; }
    if ($tipo === 'pacote') { foreach ($b['pacotes'] as $k) if ($k['id'] === $item && ($k['ativo'] ?? true) !== false) return ['valor' => (float)$k['preco'], 'nm' => 'Pacote ' . $k['nm'] . (!empty($k['bonus']) ? ' + ' . $k['bonus'] . ' bônus' : '')]; return null; }
    return null;
}

function createOrder(array $u, string $companyId, string $tipo, string $item, array $ref): string {
    $created = null;
    $code = tx(function () use ($u, $companyId, $tipo, $item, $ref, &$created) {
        ownCompany($u, $companyId);
        $b = setting('billing');
        if (!cobrancaAtiva($b)) throw new ApiError('COBRANCA_DESATIVADA');
        if (!in_array($tipo, ['servico', 'plano', 'pacote'], true)) throw new ApiError('Tipo inválido.');
        if ($tipo === 'servico') {
            if (!in_array($item, SERVICOS, true) || empty($b['formas']['avulso']) || empty($b['servicos'][$item]['formas']['avulso'])) throw new ApiError('FORMA_NAO_ACEITA');
            $v = one('SELECT company_id FROM enc_vacancies WHERE id=?', [$ref['vacancyId'] ?? '']);
            if (!$v || $v['company_id'] !== $companyId) throw new ApiError('NAO_AUTORIZADO: vaga', 403);
        }
        if ($tipo === 'plano' && empty($b['formas']['mensalidade'])) throw new ApiError('FORMA_NAO_ACEITA');
        if ($tipo === 'pacote' && empty($b['formas']['creditos'])) throw new ApiError('FORMA_NAO_ACEITA');
        $val = orderValue($b, $tipo, $item);
        if (!$val || $val['valor'] <= 0) throw new ApiError('Item indisponível ou sem preço.');
        $rv = $tipo === 'servico' ? (string)$ref['vacancyId'] : ''; $rw = $tipo === 'servico' ? (string)($ref['workerId'] ?? '') : '';
        $dup = one('SELECT code FROM enc_payment_orders WHERE status=\'pendente\' AND company_id=? AND tipo=? AND item=? AND ref_vacancy=? AND ref_worker=?', [$companyId, $tipo, $item, $rv, $rw]);
        if ($dup) return $dup['code'];
        $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
        q('INSERT INTO enc_payment_orders(id,code,company_id,tipo,item,ref_vacancy,ref_worker,valor,descricao,status,created_at) VALUES(?,?,?,?,?,?,?,?,?,\'pendente\',?)',
          [uuid(), $code, $companyId, $tipo, $item, $rv, $rw, $val['valor'], $val['nm'], now()]);
        $created = $code;
        return $code;
    });
    if ($created) { enqueueEvent('pedido.criado', ['code' => $created]); }
    bump();
    return $code;
}

/** libera pedido pago — admin manual ou webhook do Mercado Pago. Idempotente. */
function fulfillOrder(string $orderKey, ?array $actor, string $actorEmail, ?string $external, ?float $amount = null): array {
    $ev = [];
    $r = tx(function () use ($orderKey, $actor, $actorEmail, $external, $amount, &$ev) {
        $o = one('SELECT * FROM enc_payment_orders WHERE id=? OR code=?' . forUpdate(), [$orderKey, $orderKey]);
        if (!$o) throw new ApiError('Pedido não encontrado.', 404);
        if ($o['status'] === 'confirmado') return ['ok' => true, 'ja' => true];
        if ($o['status'] !== 'pendente') throw new ApiError('PEDIDO_JA_PROCESSADO', 409);
        if ($amount !== null && $amount + 0.009 < (float)$o['valor']) throw new ApiError('Valor pago divergente.', 409);
        if (!empty($o['payer_worker_id'])) {
            $w = one('SELECT * FROM enc_workers WHERE id=?' . forUpdate(), [$o['payer_worker_id']]);
            if (!$w || $o['tipo'] !== 'pacote' || (int)$o['credit_quantity'] <= 0) throw new ApiError('Pedido de profissional inválido.', 409);
            $add = (int)$o['credit_quantity'];
            workerCreditChange($w, $add, 'Compra ' . $o['descricao'], null, $actor ?? ['email' => $actorEmail]);
            q("UPDATE enc_payment_orders SET status='confirmado', confirmed_at=?, confirmed_by_email=?, external_ref=COALESCE(?,external_ref) WHERE id=?", [now(), $actorEmail, $external, $o['id']]);
            audit('pedido.confirmado', ['pedido' => $o['code'], 'worker_id' => $w['id'], 'valor' => (float)$o['valor'], 'creditos' => $add], $actor ?? ['email' => $actorEmail]);
            $ev[] = ['evento' => 'pedido.confirmado', 'code' => $o['code']];
            return ['ok' => true];
        }
        $co = one('SELECT * FROM enc_companies WHERE id=?' . forUpdate(), [$o['company_id']]);
        $b = setting('billing'); $dias = max(1, (int)$b['diasPlano']);
        if ($o['tipo'] === 'servico') {
            $e = applyEffect($co['id'], $o['item'], ['vacancyId' => $o['ref_vacancy'], 'workerId' => $o['ref_worker']]);
            if ($e) $ev[] = $e;
            ledger($co, 'avulso', 0, (int)$co['creditos'], 'Pagamento avulso R$ ' . number_format((float)$o['valor'], 2, ',', '.') . ' — ' . $o['descricao'], ['vacancyId' => $o['ref_vacancy'], 'workerId' => $o['ref_worker']], $actor);
        } elseif ($o['tipo'] === 'plano') {
            $pl = planById($b, $o['item'], false); if (!$pl) throw new ApiError('Plano não existe mais.');
            $base = ($co['plano'] === $pl['id'] && $co['plano_ate'] && $co['plano_ate'] > now()) ? strtotime($co['plano_ate'] . ' UTC') : time();
            $ate = gmdate('Y-m-d H:i:s', $base + $dias * 86400);
            q('UPDATE enc_companies SET plano=?, plano_ate=?, plano_saldo=? WHERE id=?', [$pl['id'], $ate, (int)$pl['contatos'], $co['id']]);
            ledger($co, 'plano', 0, (int)$pl['contatos'], 'Mensalidade ' . $pl['nm'] . ' — vigente até ' . gmdate('d/m/Y', strtotime($ate . ' UTC')), null, $actor);
        } else {
            $k = null; foreach ($b['pacotes'] as $p) if ($p['id'] === $o['item']) $k = $p;
            $add = $k ? (int)$k['creditos'] + (int)($k['bonus'] ?? 0) : 0; if ($add <= 0) throw new ApiError('Pacote não existe mais.');
            q('UPDATE enc_companies SET creditos=creditos+? WHERE id=?', [$add, $co['id']]);
            ledger($co, 'creditos', $add, (int)$co['creditos'] + $add, 'Compra ' . $o['descricao'], null, $actor);
        }
        q('UPDATE enc_payment_orders SET status=\'confirmado\', confirmed_at=?, confirmed_by_email=?, external_ref=COALESCE(?,external_ref) WHERE id=?', [now(), $actorEmail, $external, $o['id']]);
        audit('pedido.confirmado', ['pedido' => $o['code'], 'empresa' => $co['nome'], 'valor' => (float)$o['valor'], 'item' => $o['descricao'], 'pagamento' => $external], $actor ?? ['email' => $actorEmail]);
        $ev[] = ['evento' => 'pedido.confirmado', 'code' => $o['code']];
        return ['ok' => true];
    });
    foreach ($ev as $e) enqueueEvent($e['evento'], $e);
    bump();
    return $r;
}

function cancelOrder(array $admin, string $code, string $motivo): void {
    tx(function () use ($admin, $code, $motivo) {
        $o = one('SELECT * FROM enc_payment_orders WHERE code=?' . forUpdate(), [$code]);
        if (!$o || $o['status'] !== 'pendente') throw new ApiError('PEDIDO_JA_PROCESSADO', 409);
        q('UPDATE enc_payment_orders SET status=\'cancelado\', canceled_at=?, motivo=? WHERE id=?', [now(), mb_substr($motivo, 0, 255), $o['id']]);
        audit('pedido.cancelado', ['pedido' => $code, 'motivo' => $motivo], $admin);
    });
    enqueueEvent('pedido.cancelado', ['code' => $code]); bump();
}

function setCobranca(array $admin, bool $ativa, string $motivo): void {
    $b = setting('billing');
    if (cobrancaAtiva($b) === $ativa) return;
    $b['cobranca'] = $ativa; saveSetting('billing', $b, $admin['id']);
    $pend = (int)(one("SELECT COUNT(*) n FROM enc_payment_orders WHERE status='pendente'")['n'] ?? 0);
    audit($ativa ? 'cobranca.ativada' : 'cobranca.desativada', ['motivo' => $motivo, 'pedidos_pendentes' => $pend], $admin);
    bump();
}

function grantCredits(array $admin, string $companyId, int $delta, string $motivo): void {
    if (mb_strlen(trim($motivo)) < 5) throw new ApiError('JUSTIFICATIVA');
    if ($delta === 0) throw new ApiError('Quantidade deve ser diferente de zero.');
    tx(function () use ($admin, $companyId, $delta, $motivo) {
        $co = one('SELECT * FROM enc_companies WHERE id=?' . forUpdate(), [$companyId]);
        if (!$co) throw new ApiError('Empresa não encontrada.', 404);
        if ((int)$co['creditos'] + $delta < 0) throw new ApiError('O saldo não pode ficar negativo.');
        q('UPDATE enc_companies SET creditos=creditos+? WHERE id=?', [$delta, $companyId]);
        ledger($co, 'creditos', $delta, (int)$co['creditos'] + $delta, 'Ajuste manual: ' . $motivo, null, $admin);
        audit('creditos.ajuste', ['empresa' => $co['nome'], 'delta' => $delta, 'motivo' => $motivo], $admin);
    });
    enqueueEvent('creditos.ajustados', ['company_id' => $companyId, 'delta' => $delta]); bump();
}

function setPlan(array $admin, string $companyId, ?string $plan, string $motivo): void {
    if (mb_strlen(trim($motivo)) < 5) throw new ApiError('JUSTIFICATIVA');
    tx(function () use ($admin, $companyId, $plan, $motivo) {
        $co = one('SELECT * FROM enc_companies WHERE id=?' . forUpdate(), [$companyId]);
        if (!$co) throw new ApiError('Empresa não encontrada.', 404);
        $b = setting('billing');
        if (!$plan) q('UPDATE enc_companies SET plano=NULL, plano_ate=NULL, plano_saldo=0 WHERE id=?', [$companyId]);
        else {
            $pl = planById($b, $plan, false); if (!$pl) throw new ApiError('Plano inválido.');
            q('UPDATE enc_companies SET plano=?, plano_ate=?, plano_saldo=? WHERE id=?', [$plan, gmdate('Y-m-d H:i:s', time() + max(1, (int)$b['diasPlano']) * 86400), (int)$pl['contatos'], $companyId]);
        }
        ledger($co, 'plano', 0, null, 'Plano definido manualmente: ' . ($plan ?: 'nenhum') . ' — ' . $motivo, null, $admin);
        audit('plano.manual', ['empresa' => $co['nome'], 'plano' => $plan, 'motivo' => $motivo], $admin);
    });
    enqueueEvent('creditos.ajustados', ['company_id' => $companyId, 'delta' => 0]); bump();
}

function validateBilling(array $b): ?string {
    $wc = $b['workerCredits'] ?? [];
    foreach (['custo'=>1,'iniciais'=>0] as $key=>$min) {
        $v = filter_var($wc[$key] ?? $min,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>2147483647]]);
        if ($v === false) return 'Configuração de créditos do profissional inválida.';
    }
    $f = $b['formas'] ?? [];
    $c = $b['servicos']['contato']['formas'] ?? [];
    if (!(($f['mensalidade'] ?? false) && ($c['mensalidade'] ?? false)) && !(($f['creditos'] ?? false) && ($c['creditos'] ?? false)) && !(($f['avulso'] ?? false) && ($c['avulso'] ?? false)))
        return 'O desbloqueio de contato precisa de ao menos uma forma de pagamento aceita.';
    foreach (SERVICOS as $k) {
        $s = $b['servicos'][$k] ?? null; if (!$s) return 'Serviço ausente: ' . $k;
        if (($s['formas']['avulso'] ?? false) && ($f['avulso'] ?? false) && (float)$s['preco'] <= 0 && !($k !== 'contato' && !empty($s['gratis']))) return $s['nm'] . ': preço deve ser maior que zero.';
    }
    foreach ($b['planos'] ?? [] as $p) if (empty($p['id']) || empty($p['nm']) || (float)$p['preco'] <= 0 || (int)$p['contatos'] < -1) return 'Plano inválido: ' . ($p['nm'] ?? '?');
    foreach ($b['pacotes'] ?? [] as $k) if (empty($k['id']) || (int)$k['creditos'] <= 0 || (float)$k['preco'] <= 0) return 'Pacote inválido: ' . ($k['nm'] ?? '?');
    if ((int)($b['diasPlano'] ?? 0) < 1) return 'Vigência inválida.';
    $p = (int)($b['parcelas'] ?? 1); if ($p < 1 || $p > 12) return 'Parcelas: de 1 a 12.';
    return null;
}
