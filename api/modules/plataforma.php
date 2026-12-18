<?php
require_once dirname(__DIR__) . '/lib/security.php';

function platform_admin(): array {
  $id=(int)($_SESSION['saas_admin_id']??0);
  $u=$id?row('SELECT id,nome,email FROM saas_administradores WHERE id=? AND ativo=1',[$id]):null;
  if(!$u)json_error(401,'Entre no painel do superadministrador.');return $u;
}
function plataforma_login(): void {
  $in=input();$email=strtolower(trim((string)($in['email']??'')));auth_throttle('plataforma:'.$email);
  $u=row('SELECT * FROM saas_administradores WHERE email=? AND ativo=1',[$email]);
  if(!$u||!password_verify((string)($in['senha']??''),$u['senha_hash']))json_error(401,'Credenciais inválidas.');
  session_regenerate_id(true);$_SESSION=['saas_admin_id'=>(int)$u['id']];saas_audit('plataforma.login');
  json_out(['usuario'=>array_intersect_key($u,array_flip(['id','nome','email']))]);
}
function plataforma_logout(): void {platform_admin();$_SESSION=[];session_destroy();json_out(['ok'=>true]);}
function plataforma_me(): void {json_out(platform_admin());}
function plataforma_resumo(): void {
  platform_admin();json_out(['empresas'=>(int)row('SELECT COUNT(*) n FROM saas_empresas')['n'],'suspensas'=>(int)row("SELECT COUNT(*) n FROM saas_empresas WHERE status='suspensa'")['n'],
    'faturas_pendentes'=>(int)row("SELECT COUNT(*) n FROM saas_faturas WHERE status='pendente'")['n'],'recebido_centavos'=>(int)row("SELECT COALESCE(SUM(valor_centavos),0) n FROM saas_faturas WHERE status='paga'")['n']]);
}
function plataforma_empresas(): void {
  platform_admin();$page=max(1,(int)($_GET['pagina']??1));$offset=min(100000,($page-1)*50);$search='%'.mb_substr((string)($_GET['busca']??''),0,100).'%';
  $list=rows("SELECT e.*,a.plano_id,a.status assinatura_status,a.vencimento,a.trial_fim,p.nome plano_nome,
   (SELECT COUNT(*) FROM projetos t WHERE t.empresa_id=e.id) obras,(SELECT COUNT(*) FROM usuarios u WHERE u.empresa_id=e.id AND u.ativo=1) usuarios
   FROM saas_empresas e JOIN saas_assinaturas a ON a.empresa_id=e.id JOIN saas_planos p ON p.id=a.plano_id
   WHERE e.nome LIKE ? OR e.slug LIKE ? OR e.email LIKE ? ORDER BY e.id DESC LIMIT 50 OFFSET $offset",[$search,$search,$search]);
  foreach($list as &$e){unset($e['faturamento_json']);$plan=row('SELECT * FROM saas_planos WHERE id=?',[$e['plano_id']]);$e['estimativa']=tenant_pricing((int)$e['id'],$plan);}
  json_out(['empresas'=>$list,'pagina'=>$page]);
}
function plataforma_empresa_salvar(): void {
  platform_admin();$in=input();$id=(int)($in['id']??0);$company=row('SELECT * FROM saas_empresas WHERE id=?',[$id]);if(!$company)json_error(404,'Empresa não encontrada.');
  $status=(string)($in['status']??$company['status']);if(!in_array($status,['ativa','suspensa'],true))json_error(400,'Status inválido.');
  $pdo=db();$pdo->beginTransaction();
  try {
    q('SELECT id FROM saas_empresas WHERE id=? FOR UPDATE',[$id]);
    q('UPDATE saas_empresas SET status=?,atualizado_em=? WHERE id=?',[$status,now(),$id]);
    if(isset($in['plano_id'])) {
      $plan=row('SELECT * FROM saas_planos WHERE id=? AND ativo=1',[(int)$in['plano_id']]);if(!$plan)json_error(400,'Plano inválido.');plan_validate_usage($id,$plan);
      $state=(string)($in['assinatura_status']??'ativa');if(!in_array($state,['ativa','trial','pendente','cancelada'],true))json_error(400,'Status de assinatura inválido.');
      $due=trim((string)($in['vencimento']??''));if($due!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$due)||!($d=DateTimeImmutable::createFromFormat('!Y-m-d',$due))||$d->format('Y-m-d')!==$due))json_error(400,'Vencimento inválido.');
      q('UPDATE saas_assinaturas SET plano_id=?,status=?,vencimento=?,trial_fim=?,atualizado_em=? WHERE empresa_id=?',[$plan['id'],$state,$state==='trial'?null:($due===''?null:$due.' 23:59:59'),$state==='trial'?($due===''?date('Y-m-d H:i:s',time()+14*86400):$due.' 23:59:59'):null,now(),$id]);
    }
    saas_audit('plataforma.empresa_alterar',['status'=>$status,'plano_id'=>$in['plano_id']??null],$id);$pdo->commit();
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
  json_out(['ok'=>true]);
}
function plataforma_planos(): void {platform_admin();json_out(rows('SELECT * FROM saas_planos ORDER BY posicao,id'));}
function plataforma_plano_salvar(): void {
  platform_admin();$in=input();$id=(int)($in['id']??0);$name=trim((string)($in['nome']??''));$code=strtolower(trim((string)($in['codigo']??'')));
  if($name===''||mb_strlen($name)>100||!preg_match('/^[a-z0-9-]{2,40}$/',$code))json_error(400,'Nome ou código do plano inválido.');
  $mode=(string)($in['modelo_cobranca']??'fixo');if(!in_array($mode,['fixo','por_obra'],true))json_error(400,'Modelo de cobrança inválido.');
  foreach(['valor_centavos','valor_obra_extra_centavos','max_obras','max_usuarios','obras_incluidas','dias_trial'] as $field)if(!isset($in[$field])||filter_var($in[$field],FILTER_VALIDATE_INT)===false||(int)$in[$field]<0||(int)$in[$field]>10000000)json_error(400,'Valor inválido: '.$field);
  if((int)$in['dias_trial']>90)json_error(400,'O teste pode ter até 90 dias.');
  $gb=$in['armazenamento_gb']??1;if(!is_numeric($gb)||(float)$gb<0||(float)$gb>10000)json_error(400,'Armazenamento deve ficar entre 0 e 10.000 GB.');
  $vals=[$code,$name,(int)$in['valor_centavos'],$mode,(int)$in['obras_incluidas'],(int)$in['valor_obra_extra_centavos'],(int)$in['max_obras'],(int)$in['max_usuarios'],!empty($in['custos'])?1:0,(int)$in['dias_trial'],!empty($in['ativo'])?1:0,!empty($in['publico'])?1:0,(int)($in['posicao']??0)];
  if($id){if(!row('SELECT id FROM saas_planos WHERE id=?',[$id]))json_error(404,'Plano não encontrado.');q('UPDATE saas_planos SET codigo=?,nome=?,valor_centavos=?,modelo_cobranca=?,obras_incluidas=?,valor_obra_extra_centavos=?,max_obras=?,max_usuarios=?,custos=?,dias_trial=?,ativo=?,publico=?,posicao=? WHERE id=?',array_merge($vals,[$id]));}
  else{q('INSERT INTO saas_planos (codigo,nome,valor_centavos,modelo_cobranca,obras_incluidas,valor_obra_extra_centavos,max_obras,max_usuarios,custos,dias_trial,ativo,publico,posicao) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',$vals);$id=(int)db()->lastInsertId();}
  q('UPDATE saas_planos SET qualidade=?,diario=?,financeiro=?,armazenamento_gb=? WHERE id=?',[!empty($in['qualidade'])?1:0,!empty($in['diario'])?1:0,!empty($in['financeiro'])?1:0,(float)$gb,$id]);
  saas_audit('plataforma.plano_salvar',['id'=>$id]);json_out(['ok'=>true,'id'=>$id]);
}
function plataforma_faturas(): void {
  platform_admin();$page=max(1,(int)($_GET['pagina']??1));$off=min(100000,($page-1)*100);
  json_out(rows("SELECT f.*,e.nome empresa_nome,e.slug,p.nome plano_nome FROM saas_faturas f JOIN saas_empresas e ON e.id=f.empresa_id JOIN saas_planos p ON p.id=f.plano_id ORDER BY f.id DESC LIMIT 100 OFFSET $off"));
}
function plataforma_auditoria(): void {platform_admin();json_out(rows('SELECT id,empresa_id,ator_tipo,ator_id,acao,dados_json,criado_em FROM saas_auditoria ORDER BY id DESC LIMIT 200'));}
function plataforma_configuracoes(): void {
  platform_admin();$all=array_column(rows('SELECT chave,valor FROM saas_meta'),'valor','chave');
  foreach(array_keys($all) as $key)if(str_contains($key,'_enc')||str_contains($key,'secret')||str_contains($key,'token')||str_contains($key,'_path'))unset($all[$key]);
  $all['mp_token_configurado']=getenv('MERCADOPAGO_ACCESS_TOKEN')!==false||saas_meta('mp_token_enc')!=='';
  $all['mp_webhook_configurado']=getenv('MERCADOPAGO_WEBHOOK_SECRET')!==false||saas_meta('mp_webhook_enc')!=='';json_out($all);
}
function plataforma_config_salvar(): void {
  platform_admin();$in=input();
  foreach(['nome_plataforma'=>100,'contato_suporte'=>190,'instrucoes_pagamento'=>2000] as $key=>$limit)if(isset($in[$key]))q('INSERT INTO saas_meta (chave,valor) VALUES (?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)',[$key,mb_substr(trim((string)$in[$key]),0,$limit)]);
  if(isset($in['cadastros_abertos']))q("UPDATE saas_meta SET valor=? WHERE chave='cadastros_abertos'",[!empty($in['cadastros_abertos'])?'1':'0']);
  require_once dirname(__DIR__).'/lib/mercadopago.php';
  foreach(['mp_token'=>'mp_token_enc','mp_webhook_secret'=>'mp_webhook_enc'] as $input=>$key)if(!empty($in[$input]))q('INSERT INTO saas_meta (chave,valor) VALUES (?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)',[$key,mp_encrypt(trim((string)$in[$input]))]);
  if(isset($in['mp_base_url'])){$base=trim((string)$in['mp_base_url']);if($base!==''&&!mp_valid_base($base))json_error(400,'A URL pública precisa ser HTTPS sem query ou fragmento.');q("UPDATE saas_meta SET valor=? WHERE chave='mp_base_url'",[rtrim($base,'/')]);}
  if(isset($in['mp_ambiente'])){if(!in_array($in['mp_ambiente'],['sandbox','producao'],true))json_error(400,'Ambiente inválido.');q("UPDATE saas_meta SET valor=? WHERE chave='mp_ambiente'",[$in['mp_ambiente']]);}
  if(isset($in['mp_habilitado']))q("UPDATE saas_meta SET valor=? WHERE chave='mp_habilitado'",[!empty($in['mp_habilitado'])?'1':'0']);
  if(isset($in['emissor_nfse'])&&(!empty($in['emissor_nfse']['documento'])||!empty($in['emissor_nfse']['razao_social']))){require_once dirname(__DIR__).'/lib/billing_profile.php';$profile=billing_profile((array)$in['emissor_nfse']);foreach(['codigo_servico','item_lista_servico','cnae','regime_tributario','aliquota_iss','descricao_servico'] as $k)$profile[$k]=mb_substr((string)($in['emissor_nfse'][$k]??''),0,$k==='descricao_servico'?1000:100);q("INSERT INTO saas_meta (chave,valor) VALUES ('emissor_nfse',?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)",[json_encode($profile,JSON_UNESCAPED_UNICODE)]);}
  saas_audit('plataforma.configuracoes');json_out(['ok'=>true]);
}
