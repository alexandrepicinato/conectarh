<?php
require_once dirname(__DIR__).'/lib/module_helpers.php';
function diario_listar(): void {require_login();tenant_feature('diario');$pid=(int)($_GET['projeto_id']??0);require_project($pid);json_out(rows('SELECT id,data,clima,status,atualizado_em FROM diarios_obra WHERE projeto_id=? ORDER BY data DESC LIMIT 1000',[$pid]));}
function diario_detalhe(): void {require_login();tenant_feature('diario');json_out(app_resource('diarios_obra',(int)($_GET['id']??0)));}
function diario_salvar(): void {
 $u=require_write();tenant_feature('diario');$in=input();$id=(int)($in['id']??0);$pdo=db();$pdo->beginTransaction();$old=$id?app_resource('diarios_obra',$id):null;$pid=$old?(int)$old['projeto_id']:(int)($in['projeto_id']??0);require_project($pid);
 if($old)$old=row('SELECT * FROM diarios_obra WHERE id=? FOR UPDATE',[$id]);
 if($old&&$old['status']==='finalizado')json_error(409,'Diário finalizado. Peça reabertura ao administrador.');$date=app_date((string)($in['data']??''));
 if(row('SELECT id FROM diarios_obra WHERE projeto_id=? AND data=? AND id<>?',[$pid,$date,$id]))json_error(409,'Já existe diário para esta data.');
 $team=[];foreach(array_slice((array)($in['equipe']??[]),0,200) as $t)$team[]=['funcao'=>app_text($t['funcao']??'',100),'quantidade'=>max(0,min(10000,(int)($t['quantidade']??0)))];
 $vals=[$date,app_text($in['clima']??'',40),app_text($in['atividades']??'',20000),app_text($in['ocorrencias']??'',20000),json_encode($team,JSON_UNESCAPED_UNICODE),app_text($in['equipamentos']??'',5000),app_text($in['visitantes']??'',5000),app_text($in['observacao']??'',5000),!empty($in['finalizar'])?'finalizado':'rascunho',now()];
 if($id)q('UPDATE diarios_obra SET data=?,clima=?,atividades=?,ocorrencias=?,equipe_json=?,equipamentos=?,visitantes=?,observacao=?,status=?,atualizado_em=? WHERE id=?',array_merge($vals,[$id]));
 else{q('INSERT INTO diarios_obra (data,clima,atividades,ocorrencias,equipe_json,equipamentos,visitantes,observacao,status,atualizado_em,projeto_id,criado_por,criado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',array_merge($vals,[$pid,$u['id'],now()]));$id=(int)db()->lastInsertId();}
 $pdo->commit();
 saas_audit('diario.salvar',['id'=>$id,'status'=>$vals[8]]);json_out(['ok'=>true,'id'=>$id]);
}
function diario_reabrir(): void {require_admin();tenant_feature('diario');$r=app_resource('diarios_obra',(int)(input()['id']??0));q("UPDATE diarios_obra SET status='rascunho',atualizado_em=? WHERE id=?",[now(),$r['id']]);saas_audit('diario.reabrir',['id'=>$r['id']]);json_out(['ok'=>true]);}
