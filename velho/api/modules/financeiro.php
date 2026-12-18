<?php
require_once dirname(__DIR__).'/lib/module_helpers.php';
function financial_cents($value): int {
 if(is_string($value)){$s=preg_replace('/[\sR$]/u','',$value);if(str_contains($s,','))$s=str_replace(',','.',str_replace('.','',$s));elseif(preg_match('/^\d{1,3}(?:\.\d{3})+$/',$s))$s=str_replace('.','',$s);if(!preg_match('/^\d+(?:\.\d{1,2})?$/',$s))json_error(400,'Valor monetário inválido.');$value=$s;}
 if(!is_numeric($value)||!is_finite((float)$value)||(float)$value<=0||(float)$value>10000000000)json_error(400,'O valor deve ser positivo.');return (int)round((float)$value*100);
}
function financial_date($value): string {
 if(is_numeric($value)&&(float)$value>20000&&(float)$value<100000)$value=gmdate('Y-m-d',((int)$value-25569)*86400);
 if(preg_match('~^(\d{2})/(\d{2})/(\d{4})$~',(string)$value,$m))$value=$m[3].'-'.$m[2].'-'.$m[1];return app_date((string)$value);
}
function financial_row(array $in,string $origin='manual',bool $external=false): array {
 $pid=(int)($in['projeto_id']??0);if($external){if(!row('SELECT id FROM projetos WHERE id=? AND empresa_id=?',[$pid,tenant_id()]))json_error(404,'Obra não encontrada.');}else require_project($pid);
 $type=(string)($in['tipo']??'pagar');$description=app_text($in['descricao']??'',300);if(!in_array($type,['pagar','receber'],true)||$description==='')json_error(400,'Informe tipo e descrição do título.');
 return ['projeto_id'=>$pid,'tipo'=>$type,'descricao'=>$description,'categoria'=>app_text($in['categoria']??'',100),'favorecido'=>app_text($in['favorecido']??'',190),'documento'=>app_text($in['documento']??'',100),'emissao'=>financial_date($in['emissao']??date('Y-m-d')),'vencimento'=>financial_date($in['vencimento']??''),'valor'=>financial_cents($in['valor']??0)/100,'origem'=>$origin,'referencia_externa'=>($v=app_text($in['referencia_externa']??'',100))!==''?$v:null];
}
function financial_store(array $r,int $id=0): int {
 if($id){$old=app_resource('financeiro_lancamentos',$id);if((int)$old['projeto_id']!==$r['projeto_id'])json_error(400,'Não é permitido mover o título para outra obra.');$paid=(float)row('SELECT COALESCE(SUM(valor),0) n FROM financeiro_baixas WHERE lancamento_id=? AND estornado_em IS NULL FOR UPDATE',[$id])['n'];if($paid>0&&$old['tipo']!==$r['tipo'])json_error(409,'Estorne as baixas antes de alterar o tipo do título.');if((float)$r['valor']+0.001<$paid)json_error(409,'Valor menor que o total já baixado.');q('UPDATE financeiro_lancamentos SET tipo=?,descricao=?,categoria=?,favorecido=?,documento=?,emissao=?,vencimento=?,valor=?,atualizado_em=? WHERE id=?',[$r['tipo'],$r['descricao'],$r['categoria'],$r['favorecido'],$r['documento'],$r['emissao'],$r['vencimento'],$r['valor'],now(),$id]);}
 else{q('INSERT INTO financeiro_lancamentos (projeto_id,tipo,descricao,categoria,favorecido,documento,emissao,vencimento,valor,origem,referencia_externa,criado_por,criado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',[$r['projeto_id'],$r['tipo'],$r['descricao'],$r['categoria'],$r['favorecido'],$r['documento'],$r['emissao'],$r['vencimento'],$r['valor'],$r['origem'],$r['referencia_externa'],empty($GLOBALS['PLANORA_API_EMPRESA'])?($_SESSION['uid']??null):null,now()]);$id=(int)db()->lastInsertId();}return $id;
}
function financeiro_listar(): void {
 require_login();tenant_feature('financeiro');[$scope,$args]=project_scope('l.projeto_id');$pid=(int)($_GET['projeto_id']??0);if($pid){require_project($pid);$scope.=' AND l.projeto_id=?';$args[]=$pid;}
 $type=(string)($_GET['tipo']??'');if(in_array($type,['pagar','receber'],true)){$scope.=' AND l.tipo=?';$args[]=$type;}
 $data=cast_rows(rows("SELECT l.*,p.nome projeto_nome,COALESCE((SELECT SUM(b.valor) FROM financeiro_baixas b WHERE b.lancamento_id=l.id AND b.estornado_em IS NULL),0) baixado FROM financeiro_lancamentos l JOIN projetos p ON p.id=l.projeto_id WHERE $scope ORDER BY l.vencimento DESC,l.id DESC LIMIT 1000",$args));
 foreach($data as &$r){$r['saldo']=max(0,round((float)$r['valor']-(float)$r['baixado'],2));$r['status']=(int)$r['cancelado']?'cancelado':($r['saldo']<0.01?'pago':((float)$r['baixado']>0?'parcial':'aberto'));}json_out($data);
}
function financeiro_resumo(): void {
 require_login();tenant_feature('financeiro');[$scope,$args]=project_scope('l.projeto_id');$pid=(int)($_GET['projeto_id']??0);if($pid){require_project($pid);$scope.=' AND l.projeto_id=?';$args[]=$pid;}
 json_out(cast_rows(rows("SELECT l.tipo,SUM(l.valor) total,SUM(COALESCE((SELECT SUM(b.valor) FROM financeiro_baixas b WHERE b.lancamento_id=l.id AND b.estornado_em IS NULL),0)) baixado FROM financeiro_lancamentos l WHERE ($scope) AND l.cancelado=0 GROUP BY l.tipo",$args)));
}
function financeiro_detalhe(): void {require_login();tenant_feature('financeiro');$r=app_resource('financeiro_lancamentos',(int)($_GET['id']??0));$r['baixas']=cast_rows(rows('SELECT * FROM financeiro_baixas WHERE lancamento_id=? ORDER BY id DESC',[$r['id']]));json_out(cast_rows([$r])[0]);}
function financeiro_salvar(): void {
 require_write();tenant_feature('financeiro');$in=input();$id=(int)($in['id']??0);$r=financial_row($in);$pdo=db();$pdo->beginTransaction();try{if($id){app_resource('financeiro_lancamentos',$id);q('SELECT id FROM financeiro_lancamentos WHERE id=? FOR UPDATE',[$id]);}$id=financial_store($r,$id);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}saas_audit('financeiro.salvar',['id'=>$id]);json_out(['ok'=>true,'id'=>$id]);
}
function financeiro_baixar(): void {
 $u=require_write();tenant_feature('financeiro');$in=input();$r=app_resource('financeiro_lancamentos',(int)($in['id']??0));$amount=financial_cents($in['valor']??0);$date=financial_date($in['data']??'');$pdo=db();$pdo->beginTransaction();try{
  $r=row('SELECT * FROM financeiro_lancamentos WHERE id=? FOR UPDATE',[$r['id']]);if((int)$r['cancelado'])json_error(409,'Título cancelado.');$paid=(int)round((float)row('SELECT COALESCE(SUM(valor),0) n FROM financeiro_baixas WHERE lancamento_id=? AND estornado_em IS NULL FOR UPDATE',[$r['id']])['n']*100);
  if($paid+$amount>(int)round((float)$r['valor']*100))json_error(400,'A baixa excede o saldo do título.');
  q('INSERT INTO financeiro_baixas (lancamento_id,valor,data,forma,observacao,criado_por,criado_em) VALUES (?,?,?,?,?,?,?)',[$r['id'],$amount/100,$date,app_text($in['forma']??'',50),app_text($in['observacao']??'',500),$u['id'],now()]);$id=(int)$pdo->lastInsertId();$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}saas_audit('financeiro.baixa',['id'=>$id]);json_out(['ok'=>true,'id'=>$id]);
}
function financeiro_estornar(): void {
 require_write();tenant_feature('financeiro');$id=(int)(input()['id']??0);$r=row('SELECT * FROM financeiro_baixas WHERE id=?',[$id]);if(!$r)json_error(404,'Baixa não encontrada.');app_resource('financeiro_lancamentos',(int)$r['lancamento_id']);q('UPDATE financeiro_baixas SET estornado_em=? WHERE id=? AND estornado_em IS NULL',[now(),$id]);saas_audit('financeiro.estornar',['id'=>$id]);json_out(['ok'=>true]);
}
function financeiro_cancelar(): void {
 require_write();tenant_feature('financeiro');$r=app_resource('financeiro_lancamentos',(int)(input()['id']??0));$pdo=db();$pdo->beginTransaction();try{q('SELECT id FROM financeiro_lancamentos WHERE id=? FOR UPDATE',[$r['id']]);if((float)row('SELECT COALESCE(SUM(valor),0) n FROM financeiro_baixas WHERE lancamento_id=? AND estornado_em IS NULL FOR UPDATE',[$r['id']])['n']>0)json_error(409,'Estorne as baixas antes de cancelar.');q('UPDATE financeiro_lancamentos SET cancelado=1 WHERE id=?',[$r['id']]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}saas_audit('financeiro.cancelar',['id'=>$r['id']]);json_out(['ok'=>true]);
}
function financial_import(array $in,string $origin,bool $external=false): void {
 $list=(array)($in['linhas']??[]);if(!$list||count($list)>1000)json_error(400,'Envie de 1 a 1.000 linhas por lote.');$clean=[];
 foreach($list as $item){$item=(array)$item;if(empty($item['projeto_id']))$item['projeto_id']=$in['projeto_id']??0;$r=financial_row($item,$origin,$external);if($r['referencia_externa']===null)json_error(400,'A importação exige referencia_externa para impedir duplicação.');$clean[]=$r;}
 $pdo=db();$pdo->beginTransaction();$ids=[];$skipped=0;try{
  q('SELECT id FROM saas_empresas WHERE id=? FOR UPDATE',[tenant_id()]);foreach($clean as $r){$existing=$r['referencia_externa']?row('SELECT id FROM financeiro_lancamentos WHERE projeto_id=? AND origem=? AND referencia_externa=?',[$r['projeto_id'],$origin,$r['referencia_externa']]):null;if($existing){$skipped++;continue;}$ids[]=financial_store($r);}$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}saas_audit('financeiro.importar',['origem'=>$origin,'incluidos'=>count($ids),'ignorados'=>$skipped],tenant_id());json_out(['ok'=>true,'incluidos'=>count($ids),'ignorados'=>$skipped,'ids'=>$ids]);
}
function financeiro_importar(): void {require_write();tenant_feature('financeiro');financial_import(input(),'excel');}
function financeiro_api_receber(): void {api_company_auth();tenant_feature('financeiro');financial_import(input(),'api',true);}
