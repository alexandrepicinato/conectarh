<?php
declare(strict_types=1);
if (!defined('ENCAIXA')) { http_response_code(403); exit; }

function ownWorkerWallet(array $u, string $id): array {
    $w = one('SELECT * FROM enc_workers WHERE id=?' . forUpdate(), [$id]);
    if (!$w || $w['user_id'] !== $u['id']) throw new ApiError('NAO_AUTORIZADO', 403);
    return $w;
}
function workerCreditsEnabled(array $b): bool {
    return !empty($b['workerCredits']['ativo']) && !empty($b['formas']['creditos']);
}
/** Only call with worker row locked (or newly inserted) inside a transaction. */
function workerCreditChange(array $w, int $delta, string $reason, ?array $ref, ?array $actor): int {
    $saldo = (int)$w['creditos'] + $delta;
    if ($saldo < 0) throw new ApiError('SALDO_INSUFICIENTE');
    if ($saldo > 2147483647) throw new ApiError('Limite de saldo excedido.');
    q('UPDATE enc_workers SET creditos=? WHERE id=?', [$saldo, $w['id']]);
    q("INSERT INTO enc_credit_ledger(company_id,payer_worker_id,fonte,delta,saldo,motivo,ref,actor_id,actor_email,at) VALUES('',?,'creditos',?,?,?,?,?,?,?)", [$w['id'], $delta, $saldo, mb_substr($reason,0,255), $ref ? jenc($ref) : null, $actor['id'] ?? null, $actor['email'] ?? 'sistema', now()]);
    return $saldo;
}
function consumeWorkerCredits(array $u, string $wid, string $vid, int $expectedCost): array {
    $event = null;
    // Read the company before the transaction, avoiding an early repeatable-read snapshot.
    $v0 = one('SELECT company_id FROM enc_vacancies WHERE id=?', [$vid]);
    if (!$v0) throw new ApiError('Vaga indisponível.',404);
    $r = tx(function () use ($u,$wid,$vid,$v0,$expectedCost,&$event) {
        // Lock company then vacancy, same order as the company-side consumption.
        $co = one('SELECT id FROM enc_companies WHERE id=?' . forUpdate(), [$v0['company_id']]);
        $v = one('SELECT * FROM enc_vacancies WHERE id=?' . forUpdate(), [$vid]);
        $w = ownWorkerWallet($u,$wid);
        if (!$co || !$v || $v['company_id'] !== $co['id'] || $v['status'] !== 'aberta') throw new ApiError('Vaga indisponível.');
        if (one("SELECT 1 x FROM enc_interests WHERE type='contact' AND worker_id=? AND vacancy_id=?",[$wid,$vid])) return ['ok'=>true,'ja'=>true,'creditos'=>(int)$w['creditos']];
        $b = setting('billing');
        $cost = 0;
        if (!unlockedBy($co['id'],$wid) && cobrancaAtiva($b)) {
            if (!workerCreditsEnabled($b)) throw new ApiError('FORMA_NAO_ACEITA');
            $cost = max(1,(int)$b['workerCredits']['custo']);
            if ($expectedCost !== $cost) throw new ApiError('O custo mudou. Atualize e confirme novamente.',409);
        }
        $ref = ['vacancyId'=>$vid,'workerId'=>$wid];
        $saldo = $cost ? workerCreditChange($w,-$cost,'Desbloqueio de contato da empresa',$ref,$u) : (int)$w['creditos'];
        $event = applyEffect($co['id'],'contato',$ref);
        return ['ok'=>true,'creditos'=>$saldo,'fonte'=>$cost?'creditos':'gratis'];
    });
    if ($event) enqueueEvent($event['evento'],['vacancy_id'=>$event['vacancy_id'],'worker_id'=>$event['worker_id']]);
    bump(); return $r;
}
function createWorkerPackage(array $u,string $wid,string $item): string {
    $created = false;
    $code = tx(function () use ($u,$wid,$item,&$created) {
        ownWorkerWallet($u,$wid); $b = setting('billing');
        if (!cobrancaAtiva($b) || !workerCreditsEnabled($b)) throw new ApiError('FORMA_NAO_ACEITA');
        $k = null; foreach ($b['pacotes'] ?? [] as $p) if ($p['id'] === $item && ($p['ativo'] ?? true) !== false) $k=$p;
        if (!$k || (float)$k['preco'] <= 0 || (int)$k['creditos'] <= 0) throw new ApiError('Pacote indisponível.');
        $qty=(int)$k['creditos']+max(0,(int)($k['bonus']??0));
        $dup=one("SELECT code FROM enc_payment_orders WHERE payer_worker_id=? AND tipo='pacote' AND item=? AND status='pendente'",[$wid,$item]);
        if ($dup) return $dup['code'];
        $code=strtoupper(substr(bin2hex(random_bytes(6)),0,8));
        q("INSERT INTO enc_payment_orders(id,code,company_id,payer_worker_id,credit_quantity,tipo,item,valor,descricao,status,created_at) VALUES(?,?,'',?,?,'pacote',?,?,?,'pendente',?)",[uuid(),$code,$wid,$qty,$item,(float)$k['preco'],'Pacote '.$k['nm'].' ('.$qty.' créditos)',now()]);
        $created=true; return $code;
    });
    if ($created) enqueueEvent('pedido.criado',['code'=>$code]);
    bump(); return $code;
}
function grantWorkerCredits(array $admin,string $wid,int $delta,string $reason): void {
    if (mb_strlen(trim($reason))<5 || !$delta || $delta > 2147483647 || $delta < -2147483647) throw new ApiError('Informe quantidade e justificativa (mínimo 5 caracteres).');
    tx(function () use ($admin,$wid,$delta,$reason) {
        $w=one('SELECT * FROM enc_workers WHERE id=?'.forUpdate(),[$wid]);
        if (!$w) throw new ApiError('Profissional não encontrado.',404);
        workerCreditChange($w,$delta,'Ajuste manual: '.$reason,null,$admin);
        audit('creditos.ajuste',['worker_id'=>$wid,'delta'=>$delta,'motivo'=>$reason],$admin);
    });
    enqueueEvent('creditos.ajustados',['worker_id'=>$wid,'delta'=>$delta]); bump();
}
