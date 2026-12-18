<?php
declare(strict_types=1);
// Notificações por API — fila em MySQL processada no fim da requisição e pelo cron
if (!defined('ENCAIXA')) { http_response_code(403); exit; }

function enqueueEvent(string $evento, array $data): void {
    q('INSERT INTO enc_jobs(type,payload,status,attempts,run_after,created_at) VALUES(\'evento\',?,\'pendente\',0,?,?)', [jenc(['evento' => $evento] + $data), now(), now()]);
}
/** compara funções sem diferenciar maiúsculas, acentos e espaços */
function normFn(?string $s): string {
    $s = mb_strtolower(trim((string)$s));
    $s = strtr($s, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n']);
    return preg_replace('/\s+/', ' ', $s);
}
function raioKm(): float { $r = (float)(setting('notif')['raioKm'] ?? 100); return $r > 0 ? $r : 100; }
/** distância em km entre duas cidades conhecidas (null se alguma não tiver coordenadas) */
function distKm(?string $a, ?string $b): ?float {
    static $c = null; $c ??= json_decode((string)@file_get_contents(__DIR__ . '/../cidades.json'), true) ?: [];
    $idx = static function ($n) use ($c) { foreach ($c as $k => $v) if (normFn($k) === normFn($n)) return $v; return null; };
    $p = $idx($a); $q = $idx($b); if (!$p || !$q) return null;
    $r = fn($d) => $d * M_PI / 180; $dLa = $r($q[0] - $p[0]); $dLo = $r($q[1] - $p[1]);
    $x = sin($dLa / 2) ** 2 + cos($r($p[0])) * cos($r($q[0])) * sin($dLo / 2) ** 2;
    return 6371 * 2 * atan2(sqrt($x), sqrt(1 - $x));
}
function brl(float $n): string { return 'R$ ' . number_format($n, 2, ',', '.'); }

/** monta destinatários e textos (sem dados pessoais nos webhooks) */
function buildEvent(array $p): ?array {
    $e = $p['evento'];
    $vw = function () use ($p) {
        $v = one('SELECT id,company_id,funcao,cidade FROM enc_vacancies WHERE id=?', [$p['vacancy_id'] ?? '']);
        $co = $v ? one('SELECT id,nome,user_id,tel FROM enc_companies WHERE id=?', [$v['company_id']]) : null;
        $w = one('SELECT id,user_id,nome,tel FROM enc_workers WHERE id=?', [$p['worker_id'] ?? '']);
        return [$v, $co, $w];
    };
    if (in_array($e, ['proposta.enviada', 'proposta.aceita', 'proposta.recusada'], true)) {
        $pr = one('SELECT * FROM enc_proposals WHERE id=?', [$p['proposal_id'] ?? '']); if (!$pr) return null;
        $v = one('SELECT id,funcao,cidade FROM enc_vacancies WHERE id=?', [$pr['vacancy_id']]); $co = one('SELECT id,nome,user_id,tel FROM enc_companies WHERE id=?', [$pr['company_id']]);
        $w = one('SELECT id,user_id,nome,tel FROM enc_workers WHERE id=?', [$pr['worker_id']]); if (!$v || !$co || !$w) return null;
        $dados = ['proposta_id' => $pr['id'], 'vaga_id' => $v['id'], 'funcao' => $v['funcao'], 'empresa_id' => $co['id'], 'trabalhador_id' => $w['id'], 'salario' => (float)$pr['salario'], 'status' => $pr['status']];
        return match ($e) {
            'proposta.enviada' => ['title' => $co['nome'], 'body' => 'Proposta: ' . $v['funcao'] . ' · ' . brl((float)$pr['salario']), 'to' => [['user' => $w['user_id'], 'tel' => $w['tel']]], 'dados' => $dados],
            'proposta.aceita' => ['title' => 'Proposta aceita', 'body' => $w['nome'] . ' · ' . $v['funcao'], 'to' => [['user' => $co['user_id'], 'tel' => $co['tel']]], 'dados' => $dados],
            default => ['title' => 'Proposta recusada', 'body' => $w['nome'] . ' · ' . $v['funcao'] . ($pr['motivo'] ? ' · ' . $pr['motivo'] : ''), 'to' => [['user' => $co['user_id'], 'tel' => $co['tel']]], 'dados' => $dados],
        };
    }
    if (in_array($e, ['candidatura.criada', 'contato.liberado', 'contratacao.realizada', 'noshow.registrado'], true)) {
        [$v, $co, $w] = $vw(); if (!$v || !$co || !$w) return null;
        $dados = ['vaga_id' => $v['id'], 'funcao' => $v['funcao'], 'cidade' => $v['cidade'], 'empresa_id' => $co['id'], 'trabalhador_id' => $w['id']];
        $toW = [['user' => $w['user_id'], 'tel' => $w['tel']]]; $toC = [['user' => $co['user_id'], 'tel' => $co['tel']]];
        return match ($e) {
            'candidatura.criada' => ['title' => 'Novo candidato', 'body' => pubName($w['nome']) . ' · ' . $v['funcao'] . ' (' . $v['cidade'] . ')', 'to' => $toC, 'dados' => $dados],
            'contato.liberado' => ['title' => $co['nome'], 'body' => 'Liberou seu contato · ' . $v['funcao'] . ' (' . $v['cidade'] . ')', 'to' => $toW, 'dados' => $dados],
            'contratacao.realizada' => ['title' => $co['nome'], 'body' => 'Você foi contratado · ' . $v['funcao'], 'to' => $toW, 'dados' => $dados],
            default => ['title' => 'Não comparecimento', 'body' => $v['funcao'] . ' · ' . $co['nome'], 'to' => $toW, 'dados' => $dados],
        };
    }
    if ($e === 'vaga.publicada') {
        $v = one('SELECT * FROM enc_vacancies WHERE id=?', [$p['vacancy_id'] ?? '']); if (!$v) return null;
        $co = one('SELECT nome,areas FROM enc_companies WHERE id=?', [$v['company_id']]);
        $alvo = normFn($v['funcao']); $areas = array_map('normFn', jdec($v['areas']) ?: jdec($co['areas'] ?? null)); $raio = raioKm();
        // lote: cada profissional recebe um aviso só — o da sua função; quem casa só por área recebe o do 1º item
        $lote = array_values(array_filter((array)($p['lote'] ?? []), 'is_string')); $pos = (int)($p['pos'] ?? 0); $fnLote = [];
        if (count($lote) > 1) { $in = implode(',', array_fill(0, count($lote), '?')); foreach (all("SELECT funcao FROM enc_vacancies WHERE id IN ($in)", $lote) as $r) $fnLote[normFn($r['funcao'])] = 1; }
        $ws = array_values(array_filter(all('SELECT user_id,funcao,cidade,areas,conhecimentos FROM enc_workers WHERE user_id IS NOT NULL'), function ($w) use ($alvo, $areas, $v, $raio, $fnLote, $pos) {
            if (normFn($w['funcao']) === $alvo) return true;
            if ($fnLote && (isset($fnLote[normFn($w['funcao'])]) || $pos > 0)) return false;
            $mine = array_map('normFn', array_merge(jdec($w['areas']), jdec($w['conhecimentos'])));
            if (!$areas || !array_intersect($areas, $mine)) return false;
            $d = distKm($w['cidade'], $v['cidade']); return $d === null ? normFn($w['cidade']) === normFn($v['cidade']) : $d <= $raio;
        }));
        $qt = (int)($v['qtd'] ?? 0); $mais = $fnLote && $pos === 0 ? count($fnLote) - 1 : 0;
        return ['title' => $qt > 1 ? $qt . ' novas vagas' : 'Nova vaga', 'body' => $v['funcao'] . ($mais ? ' e mais ' . $mais . ' função(ões)' : '') . ' · ' . $v['cidade'] . ' · ' . brl((float)$v['salario']) . ($co ? ' · ' . initials($co['nome']) : ''),
            'to' => array_map(fn($x) => ['user' => $x['user_id']], $ws), 'dados' => ['vaga_id' => $v['id'], 'funcao' => $v['funcao'], 'cidade' => $v['cidade'], 'empresa_id' => $v['company_id'], 'salario' => (float)$v['salario'], 'qtd' => $qt ?: 1], 'semWhatsapp' => true];
    }
    if ($e === 'obra.publicada') {
        $o = one('SELECT * FROM enc_obras WHERE id=?', [$p['obra_id'] ?? '']); if (!$o) return null;
        $co = one('SELECT nome FROM enc_companies WHERE id=?', [$o['company_id']]); $raio = raioKm();
        $ws = array_values(array_filter(all('SELECT user_id,cidade FROM enc_workers WHERE user_id IS NOT NULL'), function ($w) use ($o, $raio) {
            $d = distKm($w['cidade'], $o['cidade']); return $d === null ? normFn($w['cidade']) === normFn($o['cidade']) : $d <= $raio;
        }));
        return ['title' => 'Nova obra na região', 'body' => ($co ? maskName($o['nome'], $co['nome']) . ' · ' . $o['cidade'] . ' · ' . initials($co['nome']) : $o['nome'] . ' · ' . $o['cidade']),
            'to' => array_map(fn($x) => ['user' => $x['user_id']], $ws), 'dados' => ['obra_id' => $o['id'], 'nome' => $o['nome'], 'cidade' => $o['cidade'], 'empresa_id' => $o['company_id'], 'status' => $o['status']], 'semWhatsapp' => true];
    }
    if ($e === 'mensagem.enviada') {
        $m = one('SELECT * FROM enc_messages WHERE id=?', [$p['message_id'] ?? '']); if (!$m) return null;
        $co = one('SELECT id,nome,user_id,tel FROM enc_companies WHERE id=?', [$m['company_id']]);
        $w = one('SELECT id,user_id,nome,tel FROM enc_workers WHERE id=?', [$m['worker_id']]);
        $toEmp = $m['from_role'] === 'trabalhador';
        return ['title' => $toEmp ? $w['nome'] : $co['nome'], 'body' => mb_substr($m['body'], 0, 140),
            'to' => [$toEmp ? ['user' => $co['user_id'], 'tel' => $co['tel']] : ['user' => $w['user_id'], 'tel' => $w['tel']]],
            'dados' => ['mensagem_id' => $m['id'], 'vaga_id' => $m['vacancy_id'], 'empresa_id' => $m['company_id'], 'trabalhador_id' => $m['worker_id'], 'de' => $m['from_role']]];
    }
    if (in_array($e, ['pedido.criado', 'pedido.confirmado', 'pedido.cancelado'], true)) {
        $o = one('SELECT * FROM enc_payment_orders WHERE code=?', [$p['code'] ?? '']); if (!$o) return null;
        $co = !empty($o['payer_worker_id']) ? one('SELECT id,nome,user_id,tel FROM enc_workers WHERE id=?',[$o['payer_worker_id']]) : one('SELECT id,nome,user_id,tel FROM enc_companies WHERE id=?', [$o['company_id']]);
        $dados = ['pedido' => $o['code'], 'empresa_id' => $o['company_id'], 'trabalhador_id' => $o['payer_worker_id'] ?: null, 'tipo' => $o['tipo'], 'item' => $o['item'], 'valor' => (float)$o['valor']];
        if ($e === 'pedido.criado') return ['title' => 'Novo pedido', 'body' => ($co['nome'] ?? '') . ' · ' . $o['descricao'] . ' · ' . brl((float)$o['valor']),
            'to' => array_map(fn($x) => ['user' => $x['id']], all('SELECT id FROM enc_users WHERE is_admin=1')), 'dados' => $dados];
        return ['title' => $e === 'pedido.confirmado' ? 'Pagamento confirmado' : 'Pedido cancelado', 'body' => (string)$o['descricao'], 'to' => [['user' => $co['user_id'] ?? null, 'tel' => $co['tel'] ?? null]], 'dados' => $dados];
    }
    if ($e === 'creditos.ajustados') {
        $co = !empty($p['worker_id']) ? one('SELECT id,user_id FROM enc_workers WHERE id=?',[$p['worker_id']]) : one('SELECT id,user_id FROM enc_companies WHERE id=?', [$p['company_id'] ?? '']); if (!$co) return null;
        $d = (int)($p['delta'] ?? 0);
        return ['title' => 'Conta atualizada', 'body' => $d ? ($d > 0 ? '+' : '') . $d . ' créditos' : 'Plano atualizado', 'to' => [['user' => $co['user_id']]], 'dados' => ['empresa_id' => $p['company_id'] ?? null, 'trabalhador_id' => $p['worker_id'] ?? null, 'delta' => $d]];
    }
    return null;
}

// ---------- canais ----------
function sendPushTo(array $userIds, array $ev, string $tag): void {
    $v = cfg('vapid'); if (!$userIds || empty($v['private_pem'])) return;
    $in = implode(',', array_fill(0, count($userIds), '?'));
    $payload = jenc(['title' => $ev['title'], 'body' => $ev['body'], 'tag' => $tag, 'url' => cfg('app_url', './')]);
    foreach (all("SELECT * FROM enc_push_subscriptions WHERE user_id IN ($in)", $userIds) as $s) {
        try { $code = webpushSend($s, $payload, $v); if ($code === 404 || $code === 410) q('DELETE FROM enc_push_subscriptions WHERE id=?', [$s['id']]); }
        catch (Throwable $x) { error_log('push: ' . $x->getMessage()); }
    }
}
function http(string $url, array $headers, string $body, int $timeout = 10): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => $headers]);
    $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    return [$code, $resp === false ? '' : (string)$resp, $err];
}
function phoneE164(?string $tel): string { $d = preg_replace('/\D/', '', (string)$tel); if ($d === '') return ''; return strlen($d) <= 11 ? '55' . $d : $d; }
function sendWhatsApp(string $tel, array $ev): bool {
    $w = cfg('whatsapp', []); $to = phoneE164($tel); if (!$to || empty($w['provider'])) return false;
    $text = '*' . $ev['title'] . "*\n" . $ev['body'] . (cfg('app_url') ? "\n" . cfg('app_url') : '');
    $r = [0, '', ''];
    if ($w['provider'] === 'zapi' && !empty($w['zapi_instance'])) {
        $r = http('https://api.z-api.io/instances/' . rawurlencode($w['zapi_instance']) . '/token/' . rawurlencode($w['zapi_token']) . '/send-text',
            array_filter(['Content-Type: application/json', !empty($w['zapi_client_token']) ? 'Client-Token: ' . $w['zapi_client_token'] : null]), jenc(['phone' => $to, 'message' => $text]));
    } elseif ($w['provider'] === 'meta' && !empty($w['meta_token'])) {
        $r = http('https://graph.facebook.com/v20.0/' . rawurlencode($w['meta_phone_id']) . '/messages', ['Authorization: Bearer ' . $w['meta_token'], 'Content-Type: application/json'],
            jenc(['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template', 'template' => ['name' => $w['meta_template'] ?: 'encaixa_aviso', 'language' => ['code' => $w['meta_lang'] ?: 'pt_BR'],
                'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => mb_substr($ev['title'] . ' — ' . $ev['body'], 0, 1000)]]]]]]));
    }
    return $r[0] >= 200 && $r[0] < 300;
}
function sendEmail(array $userIds, array $ev): void {
    $m = cfg('email', []); if (!$userIds || empty($m['resend_key']) || empty($m['from'])) return;
    $in = implode(',', array_fill(0, count($userIds), '?'));
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    foreach (all("SELECT email FROM enc_users WHERE id IN ($in) LIMIT 50", $userIds) as $u) {
        http('https://api.resend.com/emails', ['Authorization: Bearer ' . $m['resend_key'], 'Content-Type: application/json'], jenc(['from' => $m['from'], 'to' => [$u['email']], 'subject' => $ev['title'],
            'html' => '<p style="font-family:sans-serif;font-size:15px"><b>' . $h($ev['title']) . '</b><br>' . $h($ev['body']) . '</p>' . (cfg('app_url') ? '<p><a href="' . $h(cfg('app_url')) . '">Abrir o Encaixa</a></p>' : '')]));
    }
}
function deliverWebhook(array $ep, string $evento, array $dados): array {
    $body = jenc(['id' => uuid(), 'evento' => $evento, 'criado_em' => gmdate('c'), 'origem' => 'encaixa', 'dados' => $dados]);
    $sig = hash_hmac('sha256', $body, $ep['secret']);
    $code = 0; $erro = null;
    for ($i = 0; $i < 2; $i++) {
        [$code, , $err] = http($ep['url'], ['Content-Type: application/json', 'X-Encaixa-Event: ' . $evento, 'X-Encaixa-Signature: sha256=' . $sig], $body, 8);
        $erro = ($code >= 200 && $code < 300) ? null : ($err ?: 'HTTP ' . $code);
        if (!$erro || ($code > 0 && $code < 500)) break;
    }
    q('INSERT INTO enc_webhook_deliveries(at,endpoint_id,url,evento,status_code,ok,erro) VALUES(?,?,?,?,?,?,?)', [now(), $ep['id'], $ep['url'], $evento, $code ?: null, $erro ? 0 : 1, $erro ? mb_substr($erro, 0, 255) : null]);
    return ['ok' => !$erro, 'status' => $code, 'erro' => $erro];
}

function processEvent(array $p): void {
    $ev = buildEvent($p); if (!$ev) return;
    $n = setting('notif'); $c = $n['canais'] ?? [];
    $users = array_values(array_unique(array_filter(array_column($ev['to'], 'user'))));
    $tag = $p['evento'] . '-' . substr(md5(jenc($ev['dados'])), 0, 10);
    if (!empty($c['push'])) sendPushTo($users, $ev, $tag);
    if (!empty($c['whatsapp']) && empty($ev['semWhatsapp']) && in_array($p['evento'], $n['whatsappEventos'] ?? [], true))
        foreach ($ev['to'] as $t) if (!empty($t['tel'])) sendWhatsApp($t['tel'], $ev);
    if (!empty($c['email']) && in_array($p['evento'], $n['emailEventos'] ?? [], true)) sendEmail($users, $ev);
    foreach (all('SELECT * FROM enc_webhook_endpoints WHERE ativo=1') as $ep)
        if (in_array($p['evento'], jdec($ep['eventos'], []), true)) deliverWebhook($ep, $p['evento'], $ev['dados']);
}

/** processa a fila (lock otimista por job; tentativas com espera crescente) */
function runJobs(int $max = 20, int $seconds = 20): int {
    $t0 = time(); $done = 0;
    while ($done < $max && time() - $t0 < $seconds) {
        $j = one('SELECT * FROM enc_jobs WHERE status=\'pendente\' AND run_after<=? AND (locked_until IS NULL OR locked_until<?) ORDER BY id LIMIT 1', [now(), now()]);
        if (!$j) break;
        $lk = q('UPDATE enc_jobs SET locked_until=?, attempts=attempts+1 WHERE id=? AND (locked_until IS NULL OR locked_until<?)', [gmdate('Y-m-d H:i:s', time() + 120), $j['id'], now()]);
        if ($lk->rowCount() !== 1) continue;
        try {
            if ($j['type'] === 'evento') processEvent(jdec($j['payload']));
            q('UPDATE enc_jobs SET status=\'feito\', locked_until=NULL WHERE id=?', [$j['id']]);
        } catch (Throwable $e) {
            $att = (int)$j['attempts'] + 1;
            q('UPDATE enc_jobs SET status=?, locked_until=NULL, run_after=?, last_error=? WHERE id=?', [$att >= 5 ? 'falhou' : 'pendente', gmdate('Y-m-d H:i:s', time() + 60 * $att * $att), mb_substr($e->getMessage(), 0, 255), $j['id']]);
        }
        $done++;
    }
    if (mt_rand(1, 50) === 1) q('DELETE FROM enc_jobs WHERE status=\'feito\' AND created_at<?', [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
    return $done;
}

// ---------- Mercado Pago ----------
function mpCheckout(array $u, string $code, string $returnUrl): array {
    $token = cfg('mercadopago.access_token'); if (!$token) throw new ApiError('Pagamento online não configurado.', 503);
    $o = one('SELECT * FROM enc_payment_orders WHERE code=?', [$code]); if (!$o) throw new ApiError('Pedido não encontrado.', 404);
    if (!cobrancaAtiva()) throw new ApiError('COBRANCA_DESATIVADA');
    if (!empty($o['payer_worker_id'])) ownWorkerWallet($u,$o['payer_worker_id']); else ownCompany($u, $o['company_id']);
    if ($o['status'] !== 'pendente') throw new ApiError('Pedido já processado.', 409);
    $b = setting('billing');
    $map = ['pix' => 'bank_transfer', 'credito' => 'credit_card', 'debito' => 'debit_card', 'boleto' => 'ticket'];
    $excl = []; foreach ($map as $k => $id) if (empty($b['meios'][$k])) $excl[] = ['id' => $id];
    $base = preg_replace('/[?#].*$/', '', $returnUrl ?: (string)cfg('app_url'));
    $back = $base ? $base . '?pedido=' . rawurlencode($o['code']) : null;
    $pref = ['items' => [['id' => $o['code'], 'title' => $o['descricao'] ?: 'Encaixa', 'quantity' => 1, 'unit_price' => (float)$o['valor'], 'currency_id' => 'BRL']],
        'external_reference' => $o['id'], 'notification_url' => rtrim((string)cfg('app_url'), '/') . '/api/index.php?r=mp/webhook', 'statement_descriptor' => 'ENCAIXA',
        'payer' => ['email' => $u['email']], 'payment_methods' => ['excluded_payment_types' => $excl, 'installments' => max(1, min(12, (int)$b['parcelas']))]];
    if ($back) { $pref['back_urls'] = ['success' => $back, 'pending' => $back, 'failure' => $back]; $pref['auto_return'] = 'approved'; }
    [$code2, $resp] = http('https://api.mercadopago.com/checkout/preferences', ['Authorization: Bearer ' . $token, 'Content-Type: application/json', 'X-Idempotency-Key: pref-' . $o['id']], jenc($pref), 15);
    $p = jdec($resp, []);
    if ($code2 < 200 || $code2 >= 300 || empty($p['init_point'])) throw new ApiError('Falha ao abrir o pagamento.', 502);
    q('UPDATE enc_payment_orders SET external_ref=?, meio=\'mercadopago\' WHERE id=?', [$p['id'], $o['id']]);
    return ['init_point' => $p['init_point']];
}
function mpWebhook(): array {
    $raw = (string)file_get_contents('php://input'); $body = jdec($raw, []);
    $type = $body['type'] ?? ($_GET['type'] ?? ($_GET['topic'] ?? ''));
    $dataId = (string)($body['data']['id'] ?? ($_GET['data_id'] ?? ($_GET['data.id'] ?? ($_GET['id'] ?? ''))));
    if ($type !== 'payment' || $dataId === '') return ['ignored' => true];
    $secret = cfg('mercadopago.webhook_secret'); if (!$secret) throw new ApiError('Webhook não configurado.', 503);
    $sig = $_SERVER['HTTP_X_SIGNATURE'] ?? ''; $reqId = $_SERVER['HTTP_X_REQUEST_ID'] ?? '';
    $parts = []; foreach (explode(',', $sig) as $kv) { $a = explode('=', trim($kv), 2); if (count($a) === 2) $parts[$a[0]] = $a[1]; }
    $manifest = 'id:' . strtolower($dataId) . ';request-id:' . $reqId . ';ts:' . ($parts['ts'] ?? '') . ';';
    if (empty($parts['v1']) || !hash_equals(hash_hmac('sha256', $manifest, $secret), $parts['v1'])) throw new ApiError('assinatura inválida', 401);
    $ch = curl_init('https://api.mercadopago.com/v1/payments/' . rawurlencode($dataId));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . cfg('mercadopago.access_token')]]);
    $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    if ($code !== 200) throw new ApiError('pagamento não encontrado', 502);
    $pay = jdec((string)$resp, []);
    q(insertIgnore() . ' INTO enc_payment_events(provider,payment_id,order_id,status,amount,raw,at) VALUES(\'mercadopago\',?,?,?,?,?,?)',
      [(string)$pay['id'], $pay['external_reference'] ?? null, $pay['status'] ?? null, $pay['transaction_amount'] ?? null, jenc(['status_detail' => $pay['status_detail'] ?? null, 'payment_type_id' => $pay['payment_type_id'] ?? null]), now()]);
    if (($pay['status'] ?? '') === 'approved' && ($pay['currency_id'] ?? '') === 'BRL' && !empty($pay['external_reference']))
        fulfillOrder((string)$pay['external_reference'], null, 'mercadopago', (string)$pay['id'], (float)$pay['transaction_amount']);
    return ['ok' => true];
}
