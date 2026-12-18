<?php
declare(strict_types=1);

function mp_digits(string $value): bool {return preg_match('/^\d+$/',$value)===1;}
function mp_key(): string {
 $file=(string)($GLOBALS['CFG']['saas_key_file']??getenv('PLANORA_SAAS_KEY_FILE')?:'');
 if($file==='')$file=saas_meta('private_key_path');
 if($file===''){$documentRoot=(string)($_SERVER['DOCUMENT_ROOT']??'');$doc=($documentRoot!==''?realpath($documentRoot):false)?:dirname(__DIR__,2);$file=dirname($doc).'/planora-private/'.substr(hash('sha256',dirname(__DIR__,2)),0,16).'.key';}
 if(!is_file($file)){$dir=dirname($file);if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Não foi possível criar a pasta privada de chaves. Configure saas_key_file fora da pasta pública.');
  $f=@fopen($file,'x');if($f){@chmod($file,0600);fwrite($f,random_bytes(32));fclose($f);}}
 $key=@file_get_contents($file);if($key!==false&&strlen($key)===32)q("INSERT INTO saas_meta (chave,valor) VALUES ('private_key_path',?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)",[$file]);if($key===false||strlen($key)!==32)throw new RuntimeException('Chave privada indisponível. Restaure a chave original; não substitua por outra.');return $key;
}
function mp_encrypt(string $value): string {if(!function_exists('openssl_encrypt'))throw new RuntimeException('Ative OpenSSL no PHP.');$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($value,'aes-256-gcm',mp_key(),OPENSSL_RAW_DATA,$iv,$tag);if($cipher===false)throw new RuntimeException('Falha ao proteger credencial.');return base64_encode($iv.$tag.$cipher);}
function mp_decrypt(string $value): string {$raw=base64_decode($value,true);if($raw===false||strlen($raw)<29)throw new RuntimeException('Credencial inválida.');$out=openssl_decrypt(substr($raw,28),'aes-256-gcm',mp_key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));if($out===false)throw new RuntimeException('Não foi possível abrir a credencial. Confira a chave privada.');return $out;}
function mp_secret(string $name): string {
 $names=$name==='token'?['MERCADOPAGO_ACCESS_TOKEN','MERCADO_PAGO_ACCESS_TOKEN']:['MERCADOPAGO_WEBHOOK_SECRET'];
 foreach($names as $key){$value=getenv($key);if($value!==false&&$value!=='')return $value;}
 $encoded=saas_meta($name==='token'?'mp_token_enc':'mp_webhook_enc');return $encoded!==''?mp_decrypt($encoded):'';
}
function mp_valid_base(string $url): bool {$p=parse_url($url);return is_array($p)&&($p['scheme']??'')==='https'&&!empty($p['host'])&&!isset($p['user'])&&!isset($p['pass'])&&!isset($p['query'])&&!isset($p['fragment']);}
function mp_http(string $method,string $path,?array $body=null,?string $key=null): array {
 if(!preg_match('~^/(?:checkout/preferences(?:\?.*)?|v1/payments(?:/\d+|/search\?.*)?|users/me)$~',$path))throw new LogicException('Rota de pagamento inválida.');
 if(isset($GLOBALS['MP_TEST_TRANSPORT'])&&is_callable($GLOBALS['MP_TEST_TRANSPORT']))return ($GLOBALS['MP_TEST_TRANSPORT'])($method,$path,$body);
 $token=mp_secret('token');if($token==='')throw new RuntimeException('Mercado Pago aguardando credenciais no superadministrador.');
 $headers=['Authorization: Bearer '.$token,'Content-Type: application/json','Accept: application/json'];if($key)$headers[]='X-Idempotency-Key: '.$key;
 $url='https://api.mercadopago.com'.$path;$payload=$body!==null?json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR):null;
 if(function_exists('curl_init')){$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>18,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);if($payload!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,$payload);$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);}
 else{$context=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$payload??'','timeout'=>18,'ignore_errors'=>true,'follow_location'=>0],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);$raw=@file_get_contents($url,false,$context);$status=0;foreach($http_response_header??[] as $header)if(preg_match('~^HTTP/\S+ (\d+)~',$header,$m))$status=(int)$m[1];}
 if($raw===false||$status<200||$status>=300){error_log('PrazObra Mercado Pago HTTP '.$status);throw new RuntimeException('Não foi possível concluir a consulta ao Mercado Pago. Confira as credenciais e tente novamente.');}
 $data=json_decode($raw,true);if(!is_array($data))throw new RuntimeException('Resposta inválida do Mercado Pago.');return $data;
}
function mp_invoice(int $id): array {$r=row('SELECT f.*,p.nome plano_nome FROM saas_faturas f JOIN saas_planos p ON p.id=f.plano_id WHERE f.id=? AND f.empresa_id=?',[$id,tenant_id()]);if(!$r)json_error(404,'Fatura não encontrada.');return $r;}
function mp_checkout_for(array $invoice): array {
 if(saas_meta('mp_habilitado')!=='1')json_error(503,'Checkout aguardando configuração do superadministrador.');
 $base=saas_meta('mp_base_url');if(!mp_valid_base($base))json_error(503,'Configure a URL pública HTTPS no painel Mercado Pago.');
 if($invoice['status']!=='pendente')json_error(409,'Esta fatura não está pendente.');
 $lock='planora_checkout_'.$invoice['id'];if(!(int)row('SELECT GET_LOCK(?,5) v',[$lock])['v'])json_error(409,'O checkout desta fatura já está sendo preparado.');
 try {
  $invoice=row('SELECT f.*,p.nome plano_nome FROM saas_faturas f JOIN saas_planos p ON p.id=f.plano_id WHERE f.id=?',[$invoice['id']]);
  if($invoice['mp_checkout_url'])return ['url'=>$invoice['mp_checkout_url'],'preferencia'=>$invoice['mp_preferencia'],'fatura_id'=>$invoice['id']];
  $company=row('SELECT * FROM saas_empresas WHERE id=?',[$invoice['empresa_id']]);if($company['status']!=='ativa')json_error(403,'Empresa suspensa. Contate o suporte.');
  $billing=json_decode((string)$company['faturamento_json'],true)?:[];if(empty($billing['razao_social'])||empty($billing['email_financeiro']))json_error(400,'Complete os dados de faturamento antes de pagar.');
  $me=mp_http('GET','/users/me');$collector=(string)($me['id']??'');if(!mp_digits($collector))throw new RuntimeException('Conta recebedora inválida.');
  q("INSERT INTO saas_meta (chave,valor) VALUES ('mp_collector_id',?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)",[$collector]);
  $payer=['name'=>$billing['razao_social'],'email'=>$billing['email_financeiro']];
  // CPF e CNPJ numéricos são enviados ao pagador; documentos alfanuméricos continuam no cadastro fiscal.
  if(mp_digits($billing['documento']))$payer['identification']=['type'=>$billing['tipo_pessoa']==='PF'?'CPF':'CNPJ','number'=>$billing['documento']];
  $payer['address']=['zip_code'=>$billing['cep'],'street_name'=>$billing['logradouro'],'street_number'=>mp_digits($billing['numero'])?(int)$billing['numero']:0];
  $ref=$invoice['referencia'];$return=$base.'/retorno-pagamento.php';
  $body=['items'=>[['id'=>'planora-'.$invoice['plano_id'],'title'=>'PrazObra · '.$invoice['plano_nome'].' · 30 dias','quantity'=>1,'currency_id'=>'BRL','unit_price'=>(int)$invoice['valor_centavos']/100]],'payer'=>$payer,'external_reference'=>$ref,
   'metadata'=>['app'=>'planora','fatura_id'=>(int)$invoice['id'],'empresa_id'=>(int)$invoice['empresa_id']],
   'back_urls'=>['success'=>$return,'failure'=>$return,'pending'=>$return],'auto_return'=>'approved','notification_url'=>$base.'/planora-api.php?r=pagamentos/webhook'];
  q('UPDATE saas_faturas SET checkout_iniciado_em=? WHERE id=?',[now(),$invoice['id']]);
  $pref=mp_http('POST','/checkout/preferences',$body,'planora-'.$ref);$url=(string)($pref[saas_meta('mp_ambiente')==='sandbox'?'sandbox_init_point':'init_point']??'');
  if(!preg_match('~^https://(?:www\.|sandbox\.)?mercadopago\.(?:com\.br|com)/~',$url))throw new RuntimeException('Mercado Pago não retornou endereço válido para checkout.');
  q('UPDATE saas_faturas SET mp_preferencia=?,mp_checkout_url=? WHERE id=?',[(string)$pref['id'],$url,$invoice['id']]);
  saas_audit('checkout.criar',['fatura_id'=>$invoice['id']],(int)$invoice['empresa_id']);return ['url'=>$url,'preferencia'=>$pref['id'],'fatura_id'=>$invoice['id']];
 }finally{q('SELECT RELEASE_LOCK(?)',[$lock]);}
}

/** Consulta oficial, validação de referência/valor/moeda/recebedor e baixa idempotente. */
function mp_process_payment(string $paymentId): void {
 if(!mp_digits($paymentId))throw new RuntimeException('ID de pagamento inválido.');$p=mp_http('GET','/v1/payments/'.$paymentId);
 $ref=(string)($p['external_reference']??'');$invoice=row('SELECT * FROM saas_faturas WHERE referencia=?',[$ref]);if(!$invoice)throw new RuntimeException('Pagamento sem referência reconhecida.');
 $amount=(int)round((float)($p['transaction_amount']??0)*100);$meta=(array)($p['metadata']??[]);
 if((string)($p['id']??'')!==$paymentId||($p['currency_id']??'')!=='BRL'||$amount!==(int)$invoice['valor_centavos']||$amount<=0||(int)($meta['empresa_id']??0)!==(int)$invoice['empresa_id']||(int)($meta['fatura_id']??0)!==(int)$invoice['id'])throw new RuntimeException('Pagamento não confere com a fatura.');
 $collector=saas_meta('mp_collector_id');if($collector===''||(string)($p['collector_id']??'')!==$collector)throw new RuntimeException('Recebedor do pagamento não confere.');
 if((bool)($p['live_mode']??false)!==(saas_meta('mp_ambiente')==='producao'))throw new RuntimeException('Ambiente do pagamento não confere.');
 $status=(string)($p['status']??'unknown');$pdo=db();$pdo->beginTransaction();
 try{
  q('SELECT id FROM saas_empresas WHERE id=? FOR UPDATE',[$invoice['empresa_id']]);$invoice=row('SELECT * FROM saas_faturas WHERE id=? FOR UPDATE',[$invoice['id']]);
  $existing=row('SELECT * FROM saas_pagamentos WHERE mp_payment_id=? FOR UPDATE',[$paymentId]);
  if($existing&&(int)$existing['fatura_id']!==(int)$invoice['id'])throw new RuntimeException('Pagamento já vinculado a outra fatura.');
  q('INSERT INTO saas_pagamentos (mp_payment_id,fatura_id,status,valor_centavos,criado_em,atualizado_em) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),atualizado_em=VALUES(atualizado_em)',[$paymentId,$invoice['id'],$status,$amount,now(),now()]);
  if($status==='approved' && $invoice['status']==='pendente'){
   $sub=row('SELECT * FROM saas_assinaturas WHERE empresa_id=? FOR UPDATE',[$invoice['empresa_id']]);
   $anchor=$sub['status']==='ativa'&&(int)$sub['plano_id']===(int)$invoice['plano_id']&&!empty($sub['vencimento'])&&$sub['vencimento']>now()?strtotime($sub['vencimento']):time();
   q("UPDATE saas_faturas SET status='paga',pago_em=?,mp_payment_id=? WHERE id=?",[now(),$paymentId,$invoice['id']]);
   q("UPDATE saas_assinaturas SET plano_id=?,status='ativa',trial_fim=NULL,vencimento=?,fatura_ativa_id=?,atualizado_em=? WHERE empresa_id=?",[$invoice['plano_id'],date('Y-m-d H:i:s',$anchor+(int)$invoice['periodo_dias']*86400),$invoice['id'],now(),$invoice['empresa_id']]);
   saas_audit('pagamento.aprovado',['fatura_id'=>$invoice['id'],'payment_id'=>$paymentId],(int)$invoice['empresa_id']);
  }elseif(in_array($status,['refunded','charged_back'],true)&&$invoice['status']==='paga'&&$invoice['mp_payment_id']===$paymentId){
   q("UPDATE saas_faturas SET status='estornada' WHERE id=?",[$invoice['id']]);
   q("UPDATE saas_assinaturas SET status='pendente',vencimento=?,atualizado_em=? WHERE empresa_id=? AND fatura_ativa_id=?",[now(),now(),$invoice['empresa_id'],$invoice['id']]);
   saas_audit('pagamento.estornado',['fatura_id'=>$invoice['id'],'payment_id'=>$paymentId],(int)$invoice['empresa_id']);
  }elseif($status==='approved'&&$invoice['status']==='paga'&&$invoice['mp_payment_id']!==$paymentId){saas_audit('pagamento.duplicado_conciliar',['fatura_id'=>$invoice['id'],'payment_id'=>$paymentId],(int)$invoice['empresa_id']);}
  $pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function mp_process_queue(int $limit=10): int {
 $done=0;foreach(rows("SELECT * FROM saas_webhook_fila WHERE status='pendente' AND (proxima_tentativa IS NULL OR proxima_tentativa<=?) ORDER BY id LIMIT ".max(1,min(50,$limit)),[now()]) as $job){
  try{mp_process_payment((string)$job['mp_payment_id']);q("UPDATE saas_webhook_fila SET status='concluido',erro=NULL,tentativas=tentativas+1 WHERE id=?",[$job['id']]);$done++;}
  catch(Throwable $e){error_log('PrazObra pagamento fila '.$job['id'].': '.$e->getMessage());q('UPDATE saas_webhook_fila SET tentativas=tentativas+1,status=?,erro=?,proxima_tentativa=? WHERE id=?',[(int)$job['tentativas']>=9?'falha':'pendente',mb_substr($e->getMessage(),0,300),date('Y-m-d H:i:s',time()+300),$job['id']]);}
 }return $done;
}
