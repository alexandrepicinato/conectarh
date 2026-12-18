<?php
require_once dirname(__DIR__).'/lib/mercadopago.php';

function pagamentos_checkout(): void {require_admin();json_out(mp_checkout_for(mp_invoice((int)(input()['fatura_id']??0))));}
function pagamentos_verificar(): void {
 require_admin();$invoice=mp_invoice((int)(input()['fatura_id']??0));
 if($invoice['status']==='pendente'){
  $found=mp_http('GET','/v1/payments/search?external_reference='.rawurlencode($invoice['referencia']).'&sort=date_created&criteria=desc&limit=5');
  foreach(array_slice((array)($found['results']??[]),0,5) as $p)if(isset($p['id']))mp_process_payment((string)$p['id']);
 }
 json_out(['fatura'=>array_intersect_key(mp_invoice((int)$invoice['id']),array_flip(['id','status','pago_em','mp_payment_id'])),'assinatura'=>tenant_subscription()]);
}
function pagamentos_webhook(): void {
 $secret=mp_secret('webhook');if($secret==='')json_error(503,'Webhook aguardando configuração.');
 $id='';foreach(explode('&',(string)($_SERVER['QUERY_STRING']??'')) as $pair){[$k,$v]=array_pad(explode('=',$pair,2),2,'');if(urldecode($k)==='data.id'){if($id!=='')json_error(400,'Identificador duplicado.');$id=strtolower(urldecode($v));}}
 $signature=(string)($_SERVER['HTTP_X_SIGNATURE']??'');$requestId=(string)($_SERVER['HTTP_X_REQUEST_ID']??'');
 if(!mp_digits($id)||$requestId===''||strlen($requestId)>200||preg_match('/[;\r\n]/',$requestId)||!preg_match('/(?:^|,)\s*ts=(\d{10,13})(?:,|$)/',$signature,$timeMatch)||!preg_match('/(?:^|,)\s*v1=([a-fA-F0-9]{64})(?:,|$)/',$signature,$hashMatch))json_error(401,'Assinatura inválida.');
 $ts=$timeMatch[1];$seconds=strlen($ts)>10?(int)floor((float)$ts/1000):(int)$ts;
 if(abs(time()-$seconds)>900)json_error(401,'Notificação fora da janela de validade.');
 $manifest='id:'.$id.';request-id:'.$requestId.';ts:'.$ts.';';$expected=hash_hmac('sha256',$manifest,$secret);
 if(!hash_equals($expected,strtolower($hashMatch[1])))json_error(401,'Assinatura inválida.');
 $body=input();if(isset($body['data']['id'])&&(string)$body['data']['id']!==$id)json_error(400,'Identificadores divergentes.');
 if(($body['type']??'payment')!=='payment')json_out(['ok'=>true,'ignorado'=>true]);
 q('INSERT IGNORE INTO saas_webhook_fila (chave,mp_payment_id,criado_em) VALUES (?,?,?)',[hash('sha256',$id.'|'.$requestId.'|'.$ts),$id,now()]);
 // A notificação fica durável antes da consulta. Falhas transitórias serão retomadas pelo cron.
 mp_process_queue(1);json_out(['ok'=>true]);
}
