<?php
require_once dirname(__DIR__) . '/lib/security.php';
require_once dirname(__DIR__) . '/lib/billing_profile.php';

function saas_planos(): void {
  json_out(rows('SELECT id,codigo,nome,valor_centavos,modelo_cobranca,obras_incluidas,valor_obra_extra_centavos,max_obras,max_usuarios,custos,qualidade,diario,financeiro,armazenamento_gb,dias_trial FROM saas_planos WHERE ativo=1 AND publico=1 ORDER BY posicao,id'));
}
function saas_contexto(): void {
  json_out(['nome'=>saas_meta('nome_plataforma','PrazObra'),'cadastros_abertos'=>saas_meta('cadastros_abertos','1')==='1','suporte'=>saas_meta('contato_suporte'),'checkout_habilitado'=>saas_meta('mp_habilitado')==='1']);
}
function saas_cadastrar(): void {
  if (saas_meta('cadastros_abertos','1')!=='1') json_error(403,'Novos cadastros estão temporariamente fechados.');
  if (current_user()) json_error(409,'Saia da conta atual antes de cadastrar outra empresa.');
  $in=input(); $name=trim((string)($in['empresa_nome']??'')); $slug=strtolower(trim((string)($in['slug']??'')));
  $person=trim((string)($in['nome']??''));$email=strtolower(trim((string)($in['email']??'')));$password=(string)($in['senha']??'');
  if ($name==='' || mb_strlen($name)>160 || $person==='' || mb_strlen($person)>160 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190) json_error(400,'Preencha empresa, responsável e e-mail válidos.');
  if (!preg_match('/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/',$slug) || in_array($slug,['principal','admin','superadmin','api','plataforma'],true)) json_error(400,'Escolha um identificador de empresa com 3 a 60 letras minúsculas, números ou hífens.');
  if (strlen($password)<8 || strlen($password)>72) json_error(400,'Use uma senha com 8 a 72 bytes.');
  if (empty($in['aceite'])) json_error(400,'Confirme o cadastro e a responsabilidade pelos dados.');
  $billing=billing_profile((array)($in['faturamento']??[]));
  $plan=row('SELECT * FROM saas_planos WHERE id=? AND ativo=1 AND publico=1',[(int)($in['plano_id']??1)]);
  if (!$plan) json_error(400,'Plano inválido.');
  if (row('SELECT id FROM saas_empresas WHERE slug=?',[$slug])) json_error(409,'Identificador da empresa indisponível.');
  $pdo=db();$pdo->beginTransaction();
  try {
    $key=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??''));
    q('INSERT IGNORE INTO saas_signup_limites (chave,janela,tentativas) VALUES (?, ?,0)',[$key,now()]);
    $rate=row('SELECT * FROM saas_signup_limites WHERE chave=? FOR UPDATE',[$key]);
    $count=strtotime($rate['janela'])<time()-3600?1:(int)$rate['tentativas']+1;
    if ($count>5) json_error(429,'Limite de cadastros atingido. Tente novamente mais tarde.');
    q('UPDATE saas_signup_limites SET janela=?,tentativas=? WHERE chave=?',[$count===1?now():$rate['janela'],$count,$key]);
    q('INSERT INTO saas_empresas (nome,slug,email,documento,telefone,faturamento_json,criado_em) VALUES (?,?,?,?,?,?,?)',[$name,$slug,$email,$billing['documento'],$billing['telefone'],json_encode($billing,JSON_UNESCAPED_UNICODE),now()]);
    $eid=(int)$pdo->lastInsertId();
    $paid=(int)$plan['valor_centavos']>0 || ((int)$plan['valor_obra_extra_centavos']>0 && $plan['modelo_cobranca']==='por_obra');
    $trial=$paid && (int)$plan['dias_trial']>0;
    q('INSERT INTO saas_assinaturas (empresa_id,plano_id,status,inicio,trial_fim) VALUES (?,?,?,?,?)',[$eid,$plan['id'],$trial?'trial':($paid?'pendente':'ativa'),now(),$trial?date('Y-m-d H:i:s',time()+min(90,(int)$plan['dias_trial'])*86400):null]);
    tenant_seed($eid,$name);
    q('INSERT INTO usuarios (empresa_id,nome,email,senha_hash,permissao,permissao_custos,ativo,criado_em) VALUES (?,?,?,?,?,?,1,?)',[$eid,$person,$email,password_hash($password,PASSWORD_DEFAULT),'admin','admin',now()]);
    $uid=(int)$pdo->lastInsertId();
    q('INSERT INTO saas_auditoria (empresa_id,ator_tipo,ator_id,acao,criado_em) VALUES (?,\'usuario\',?,\'empresa.cadastrar\',?)',[$eid,$uid,now()]);
    $pdo->commit();
  } catch (Throwable $e) { if ($pdo->inTransaction())$pdo->rollBack(); throw $e; }
  session_regenerate_id(true);$_SESSION=['uid'=>$uid,'empresa_id'=>$eid];
  json_out(['ok'=>true,'empresa'=>['id'=>$eid,'nome'=>$name,'slug'=>$slug],'usuario'=>current_user(),'assinatura'=>tenant_subscription($eid)],201);
}
function saas_assinatura(): void {
  require_admin();$id=tenant_id();$s=tenant_subscription();
  $plan=row('SELECT * FROM saas_planos WHERE id=?',[$s['plano_id']]);
  json_out(['empresa'=>row('SELECT id,nome,slug,email,documento,telefone,faturamento_json,status FROM saas_empresas WHERE id=?',[$id]),'assinatura'=>$s,'estimativa'=>tenant_pricing($id,$plan),
    'utilizacao'=>['obras'=>(int)row('SELECT COUNT(*) n FROM projetos WHERE empresa_id=?',[$id])['n'],'usuarios'=>(int)row('SELECT COUNT(*) n FROM usuarios WHERE empresa_id=? AND ativo=1',[$id])['n']],
    'faturas'=>rows('SELECT id,plano_id,referencia,valor_centavos,status,criado_em,pago_em,calculo_json,mp_payment_id FROM saas_faturas WHERE empresa_id=? ORDER BY id DESC LIMIT 100',[$id]),
    'checkout_habilitado'=>saas_meta('mp_habilitado')==='1','suporte'=>saas_meta('contato_suporte')]);
}
function saas_empresa_salvar(): void {
  require_admin();$in=input();$name=trim((string)($in['nome']??''));$email=strtolower(trim((string)($in['email']??'')));
  if ($name===''||mb_strlen($name)>160||!filter_var($email,FILTER_VALIDATE_EMAIL))json_error(400,'Nome e e-mail válidos são obrigatórios.');
  $billing=billing_profile((array)($in['faturamento']??[]));
  q('UPDATE saas_empresas SET nome=?,email=?,documento=?,telefone=?,faturamento_json=?,atualizado_em=? WHERE id=?',[$name,$email,$billing['documento'],$billing['telefone'],json_encode($billing,JSON_UNESCAPED_UNICODE),now(),tenant_id()]);
  cfg_set('empresa_nome',$name);saas_audit('empresa.editar');json_out(['ok'=>true]);
}
function saas_fatura_criar(): void {
  require_admin();$plan=row('SELECT * FROM saas_planos WHERE id=? AND ativo=1 AND publico=1',[(int)(input()['plano_id']??0)]);
  if (!$plan)json_error(400,'Plano inválido.');
  $eid=tenant_id();$pdo=db();$pdo->beginTransaction();
  try {
    q('SELECT id FROM saas_empresas WHERE id=? FOR UPDATE',[$eid]);plan_validate_usage($eid,$plan);$calc=tenant_pricing($eid,$plan);
    if ($calc['total_centavos']===0) {
      // Só planos inteiramente gratuitos ativam sem pagamento. Base zero com adicional pago mantém cobrança.
      q("UPDATE saas_assinaturas SET plano_id=?,status='ativa',trial_fim=NULL,vencimento=?,atualizado_em=? WHERE empresa_id=?",[$plan['id'],($plan['modelo_cobranca']==='por_obra' && (int)$plan['valor_obra_extra_centavos']>0)?date('Y-m-d H:i:s',time()+30*86400):null,now(),$eid]);
      saas_audit('assinatura.plano_gratuito',['plano_id'=>$plan['id']]);$pdo->commit();json_out(['ok'=>true,'gratuito'=>true]);
    }
    $existing=row("SELECT * FROM saas_faturas WHERE empresa_id=? AND plano_id=? AND status='pendente' AND valor_centavos=? ORDER BY id DESC LIMIT 1",[$eid,$plan['id'],$calc['total_centavos']]);
    if (!$existing) {
      q('INSERT INTO saas_faturas (empresa_id,plano_id,referencia,valor_centavos,calculo_json,criado_em) VALUES (?,?,?,?,?,?)',[$eid,$plan['id'],bin2hex(random_bytes(16)),$calc['total_centavos'],json_encode($calc),now()]);
      $existing=row('SELECT * FROM saas_faturas WHERE id=?',[(int)$pdo->lastInsertId()]);saas_audit('fatura.criar',['id'=>$existing['id'],'valor_centavos'=>$calc['total_centavos']]);
    }
    $pdo->commit();json_out(['ok'=>true,'fatura'=>array_intersect_key($existing,array_flip(['id','referencia','valor_centavos','status','calculo_json']))]);
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function saas_auditoria(): void {require_admin();json_out(rows('SELECT ator_tipo,ator_id,acao,dados_json,criado_em FROM saas_auditoria WHERE empresa_id=? ORDER BY id DESC LIMIT 200',[tenant_id()]));}

function saas_fiscal_exportar(): void {
 require_admin();$id=(int)($_GET['fatura_id']??0);
 $f=row('SELECT id,referencia,valor_centavos,status,pago_em,calculo_json,empresa_id FROM saas_faturas WHERE id=? AND empresa_id=?',[$id,tenant_id()]);if(!$f)json_error(404,'Fatura não encontrada.');
 $c=row('SELECT faturamento_json FROM saas_empresas WHERE id=?',[tenant_id()]);
 json_out(['tipo'=>'preparacao_nfse','nota_emitida'=>false,'fatura'=>$f,'tomador'=>json_decode((string)$c['faturamento_json'],true),'emissor'=>json_decode(saas_meta('emissor_nfse','{}'),true),
  'observacao'=>'Dados de preparação para o emissor fiscal. Este arquivo não é NFS-e e não contém autorização de emissão.']);
}
