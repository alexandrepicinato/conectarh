<?php
declare(strict_types=1);

const TENANT_ROOTS = ['usuarios','projetos','secoes','etiquetas','restricao_etapas','notificacoes','ideias','configuracoes'];

function tenant_id(): int {
  if (!empty($GLOBALS['PLANORA_API_EMPRESA'])) return (int)$GLOBALS['PLANORA_API_EMPRESA'];
  $u = require_login();
  return (int)$u['empresa_id'];
}

function tenant_user(int $id): array {
  $u = row('SELECT id,nome,email,permissao,ativo FROM usuarios WHERE id=? AND empresa_id=?', [$id,tenant_id()]);
  if (!$u) json_error(404, 'Usuário não encontrado nesta empresa.');
  return $u;
}

function cfg_get(string $key, bool $lock = false): ?string {
  $r = row('SELECT valor FROM configuracoes WHERE empresa_id=? AND chave=?' . ($lock ? ' FOR UPDATE' : ''), [tenant_id(),$key]);
  return $r ? (string)$r['valor'] : null;
}
function cfg_set(string $key, string $value): void {
  q('INSERT INTO configuracoes (empresa_id,chave,valor) VALUES (?,?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)', [tenant_id(),$key,$value]);
}
function cfg_init(string $key, string $value): void {
  q('INSERT IGNORE INTO configuracoes (empresa_id,chave,valor) VALUES (?,?,?)', [tenant_id(),$key,$value]);
}
function saas_meta(string $key, string $default = ''): string {
  return (string)(row('SELECT valor FROM saas_meta WHERE chave=?',[$key])['valor'] ?? $default);
}
function tenant_subscription(?int $empresaId = null): array {
  $id = $empresaId ?? tenant_id();
  $s = row('SELECT a.*,p.nome plano_nome,p.codigo,p.valor_centavos,p.modelo_cobranca,p.obras_incluidas,p.valor_obra_extra_centavos,p.max_obras,p.max_usuarios,p.custos,p.qualidade,p.diario,p.financeiro,p.armazenamento_gb,p.ativo plano_ativo,e.status empresa_status,e.nome empresa_nome,e.slug FROM saas_assinaturas a JOIN saas_planos p ON p.id=a.plano_id JOIN saas_empresas e ON e.id=a.empresa_id WHERE a.empresa_id=?',[$id]);
  if (!$s) json_error(503,'Assinatura não configurada. Contate o suporte.');
  $valid = $s['empresa_status'] === 'ativa' && (int)$s['plano_ativo'] === 1;
  if ($s['status'] === 'trial') $valid = $valid && !empty($s['trial_fim']) && $s['trial_fim'] > now();
  elseif ($s['status'] === 'ativa') $valid = $valid && (empty($s['vencimento']) || $s['vencimento'] > now());
  else $valid = false;
  $s['liberada'] = $valid;
  return $s;
}
function tenant_access(string $route): void {
  if (str_starts_with($route,'auth/') || str_starts_with($route,'saas/') || str_starts_with($route,'pagamentos/') || $route === 'dados/bootstrap') return;
  $s = tenant_subscription();
  if (!$s['liberada']) json_error(402, 'Assinatura vencida ou empresa suspensa. Acesse Minha assinatura ou contate o suporte.');
}
function tenant_feature(string $name): void {
  $s = tenant_subscription();
  if (!$s['liberada']) json_error(402,'Assinatura indisponível. Acesse Minha assinatura.');
  if (in_array($name,['custos','qualidade','diario','financeiro'],true) && !(int)$s[$name]) json_error(403,'A Gestão de Custos não está incluída no plano contratado.');
}
/** Chamador deve manter transação: bloqueia a empresa para serializar o consumo de limites. */
function tenant_quota(string $kind, int $extra = 1): void {
  if (!db()->inTransaction()) throw new LogicException('Limite exige transação.');
  q('SELECT id FROM saas_empresas WHERE id=? FOR UPDATE',[tenant_id()]);
  $s = tenant_subscription();
  if (!$s['liberada']) json_error(402,'Assinatura indisponível.');
  $table = $kind === 'obras' ? 'projetos' : 'usuarios';
  $limit = (int)$s[$kind === 'obras' ? 'max_obras' : 'max_usuarios'];
  $where = $table === 'usuarios' ? ' AND ativo=1' : '';
  $n = (int)row("SELECT COUNT(*) n FROM `$table` WHERE empresa_id=?$where FOR UPDATE",[tenant_id()])['n'];
  if ($limit > 0 && $n + $extra > $limit) json_error(403,'Limite de ' . $kind . ' do plano atingido. Consulte Minha assinatura.');
}
function saas_audit(string $action, array $data = [], ?int $empresaId = null): void {
  $api=!empty($GLOBALS['PLANORA_API_EMPRESA']);
  $platform = !$api && !empty($_SESSION['saas_admin_id']);
  q('INSERT INTO saas_auditoria (empresa_id,ator_tipo,ator_id,acao,dados_json,ip_hash,criado_em) VALUES (?,?,?,?,?,?,?)',[
    $empresaId ?? (!empty($_SESSION['empresa_id']) ? (int)$_SESSION['empresa_id'] : null),
    $api?'api':($platform?'plataforma':'usuario'),$api?null:($platform?$_SESSION['saas_admin_id']:($_SESSION['uid']??null)),$action,
    json_encode($data,JSON_UNESCAPED_UNICODE),hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'')),now()]);
}
function tenant_seed(int $id, string $name): void {
  $defaults = ['empresa_nome'=>$name,'perm_contratos_visualizacao'=>'0','perm_macrofluxo_normal'=>'0','notificacoes_json'=>'{}','integracao_json'=>'{}','custos_schema_versao'=>'1','custos_formula'=>'prevision','seguranca_json'=>'{"min":8}'];
  foreach ($defaults as $k=>$v) q('INSERT INTO configuracoes (empresa_id,chave,valor) VALUES (?,?,?)',[$id,$k,$v]);
  foreach ([['A Fazer','unstarted'],['Fazendo','started'],['Stand By','started'],['Completa','done']] as $i=>$stage) q('INSERT INTO restricao_etapas (empresa_id,nome,fase,posicao) VALUES (?,?,?,?)',[$id,$stage[0],$stage[1],$i+1]);
  q('INSERT INTO secoes (empresa_id,nome,posicao) VALUES (?,?,0)',[$id,'Minhas obras']);
}

function tenant_pricing(int $empresaId, array $plan): array {
  $n=(int)row('SELECT COUNT(*) n FROM projetos WHERE empresa_id=? AND arquivado_em IS NULL',[$empresaId])['n'];
  $included=max(0,(int)($plan['obras_incluidas']??0));
  $extra=($plan['modelo_cobranca']??'fixo')==='por_obra'?max(0,$n-$included):0;
  $total=(int)$plan['valor_centavos']+$extra*(int)($plan['valor_obra_extra_centavos']??0);
  if($total>2147483647)json_error(400,'O total excede o limite de faturamento.');
  return ['modelo'=>$plan['modelo_cobranca']??'fixo','obras_ativas'=>$n,'obras_incluidas'=>$included,'obras_excedentes'=>$extra,
    'base_centavos'=>(int)$plan['valor_centavos'],'unitario_obra_centavos'=>(int)($plan['valor_obra_extra_centavos']??0),
    'total_centavos'=>$total];
}
function plan_validate_usage(int $empresaId, array $plan): void {
  foreach (['projetos'=>'max_obras','usuarios'=>'max_usuarios'] as $table=>$column) {
    $limit=(int)$plan[$column];
    $filter=$table==='usuarios'?' AND ativo=1':'';
    $n=(int)row("SELECT COUNT(*) n FROM `$table` WHERE empresa_id=?$filter",[$empresaId])['n'];
    if ($limit>0 && $n>$limit) json_error(409,'A utilização atual excede os limites do plano. Ajuste os cadastros ou escolha outro plano.');
  }
}

/** Gera a próxima mensalidade até três dias antes do vencimento; não efetua débito automático. */
function saas_generate_due_invoices(int $limit=100): int {
 $companies=rows("SELECT a.empresa_id FROM saas_assinaturas a JOIN saas_empresas e ON e.id=a.empresa_id WHERE e.status='ativa' AND a.status IN ('ativa','trial') AND COALESCE(a.vencimento,a.trial_fim) IS NOT NULL AND COALESCE(a.vencimento,a.trial_fim)<=? ORDER BY a.empresa_id LIMIT ".max(1,min(1000,$limit)),[date('Y-m-d H:i:s',time()+3*86400)]);$created=0;
 foreach($companies as $item){$pdo=db();$pdo->beginTransaction();try{
  $id=(int)$item['empresa_id'];q('SELECT id FROM saas_empresas WHERE id=? FOR UPDATE',[$id]);
  $sub=row('SELECT a.*,p.* FROM saas_assinaturas a JOIN saas_planos p ON p.id=a.plano_id WHERE a.empresa_id=?',[$id]);
  if(!$sub||(int)$sub['ativo']!==1){$pdo->commit();continue;}$calc=tenant_pricing($id,$sub);
  if(!$calc['total_centavos']){q("UPDATE saas_assinaturas SET status='ativa',trial_fim=NULL,vencimento=? WHERE empresa_id=?",[date('Y-m-d H:i:s',time()+30*86400),$id]);}
  elseif(!row("SELECT id FROM saas_faturas WHERE empresa_id=? AND plano_id=? AND status='pendente' LIMIT 1",[$id,$sub['plano_id']])){
   q('INSERT INTO saas_faturas (empresa_id,plano_id,referencia,valor_centavos,calculo_json,criado_em) VALUES (?,?,?,?,?,?)',[$id,$sub['plano_id'],bin2hex(random_bytes(16)),$calc['total_centavos'],json_encode($calc),now()]);$created++;saas_audit('fatura.gerar_ciclo',['fatura_id'=>(int)$pdo->lastInsertId()],$id);
  }$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}}
 return $created;
}
