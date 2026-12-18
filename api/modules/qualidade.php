<?php
require_once dirname(__DIR__).'/lib/module_helpers.php';
function qualidade_modelos(): void {require_login();tenant_feature('qualidade');$type=(string)($_GET['tipo']??'fvs');json_out(rows('SELECT * FROM qualidade_modelos WHERE empresa_id=? AND tipo=? ORDER BY ativo DESC,nome',[tenant_id(),$type]));}
function qualidade_modelo_salvar(): void {
 $u=require_write();tenant_feature('qualidade');$in=input();$id=(int)($in['id']??0);$type=(string)($in['tipo']??'fvs');$name=app_text($in['nome']??'',160);$items=(array)($in['itens']??[]);
 if(!in_array($type,['fvs','fvm'],true)||$name===''||count($items)<1||count($items)>200)json_error(400,'Informe tipo, nome e de 1 a 200 itens.');
 $clean=[];foreach($items as $item){$text=app_text(is_array($item)?($item['texto']??''):$item,500);if($text==='')json_error(400,'O checklist não pode ter item vazio.');$clean[]=['texto'=>$text,'critico'=>!empty($item['critico'])];}
 if($id){$old=row('SELECT * FROM qualidade_modelos WHERE id=? AND empresa_id=?',[$id,tenant_id()]);if(!$old)json_error(404,'Modelo não encontrado.');q('UPDATE qualidade_modelos SET nome=?,tipo=?,itens_json=?,ativo=?,versao=versao+1 WHERE id=?',[$name,$type,json_encode($clean,JSON_UNESCAPED_UNICODE),isset($in['ativo'])?(int)(bool)$in['ativo']:1,$id]);}
 else{q('INSERT INTO qualidade_modelos (empresa_id,tipo,nome,itens_json,criado_por,criado_em) VALUES (?,?,?,?,?,?)',[tenant_id(),$type,$name,json_encode($clean,JSON_UNESCAPED_UNICODE),$u['id'],now()]);$id=(int)db()->lastInsertId();}
 saas_audit('qualidade.modelo_salvar',['id'=>$id]);json_out(['ok'=>true,'id'=>$id]);
}
function qualidade_listar(): void {
 require_login();tenant_feature('qualidade');$pid=(int)($_GET['projeto_id']??0);require_project($pid);$type=(string)($_GET['tipo']??'fvs');
 json_out(rows('SELECT id,tipo,modelo_id,codigo,descricao,local_aplicacao,fornecedor,lote_material,quantidade,unidade,data,status,responsavel_id,criado_em FROM qualidade_fichas WHERE projeto_id=? AND tipo=? ORDER BY data DESC,id DESC LIMIT 1000',[$pid,$type]));
}
function qualidade_detalhe(): void {require_login();tenant_feature('qualidade');$r=app_resource('qualidade_fichas',(int)($_GET['id']??0));$r['historico']=rows('SELECT usuario_id,acao,criado_em FROM qualidade_historico WHERE ficha_id=? ORDER BY id DESC LIMIT 100',[$r['id']]);json_out($r);}
function qualidade_salvar(): void {
 $u=require_measure();tenant_feature('qualidade');$in=input();$id=(int)($in['id']??0);$old=$id?app_resource('qualidade_fichas',$id):null;$pid=$old?(int)$old['projeto_id']:(int)($in['projeto_id']??0);require_project($pid);
 if($old&&$old['status']!=='rascunho')json_error(409,'Ficha finalizada. Um administrador precisa reabrir antes de editar.');
 $model=$old?json_decode($old['modelo_snapshot'],true):row('SELECT * FROM qualidade_modelos WHERE id=? AND empresa_id=? AND ativo=1',[(int)($in['modelo_id']??0),tenant_id()]);if(!$model)json_error(400,'Modelo inválido.');
 $definition=json_decode((string)$model['itens_json'],true)?:[];$answers=(array)($in['itens']??[]);$clean=[];$failed=false;$finish=!empty($in['finalizar']);
 foreach($definition as $i=>$item){$answer=(array)($answers[$i]??[]);$status=(string)($answer['resultado']??'pendente');if(!in_array($status,['pendente','conforme','nao_conforme','na'],true))json_error(400,'Resultado inválido.');$note=app_text($answer['observacao']??'',1000);if($finish&&($status==='pendente'||(($status==='nao_conforme'||(!empty($item['critico'])&&$status==='na'))&&$note==='')))json_error(400,'Complete o checklist e justifique as não conformidades.');$failed=$failed||$status==='nao_conforme';$clean[]=['texto'=>$item['texto'],'critico'=>!empty($item['critico']),'resultado'=>$status,'observacao'=>$note];}
 $code=app_text($in['codigo']??'',80);$description=app_text($in['descricao']??'',300);if($code===''||$description==='')json_error(400,'Código e descrição são obrigatórios.');
 $vals=[$code,$description,app_text($in['local_aplicacao']??'',200),app_text($in['fornecedor']??'',190),app_text($in['lote_material']??'',100),isset($in['quantidade'])&&$in['quantidade']!==''?(float)$in['quantidade']:null,app_text($in['unidade']??'',30),app_date((string)($in['data']??'')),json_encode($clean,JSON_UNESCAPED_UNICODE),app_text($in['observacao']??'',5000),$finish?($failed?'reprovada':'aprovada'):'rascunho',$finish?$u['id']:null,$finish?now():null,now()];
 $pdo=db();$pdo->beginTransaction();try{
  if($id){$locked=row('SELECT status FROM qualidade_fichas WHERE id=? FOR UPDATE',[$id]);if(!$locked||$locked['status']!=='rascunho')json_error(409,'A ficha já foi finalizada por outra operação.');}
  if($id)q('UPDATE qualidade_fichas SET codigo=?,descricao=?,local_aplicacao=?,fornecedor=?,lote_material=?,quantidade=?,unidade=?,data=?,itens_json=?,observacao=?,status=?,responsavel_id=?,finalizado_em=?,atualizado_em=? WHERE id=?',array_merge($vals,[$id]));
  else{q('INSERT INTO qualidade_fichas (codigo,descricao,local_aplicacao,fornecedor,lote_material,quantidade,unidade,data,itens_json,observacao,status,responsavel_id,finalizado_em,atualizado_em,projeto_id,tipo,modelo_id,modelo_snapshot,criado_por,criado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',array_merge($vals,[$pid,$model['tipo'],$model['id'],json_encode($model,JSON_UNESCAPED_UNICODE),$u['id'],now()]));$id=(int)$pdo->lastInsertId();}
  q('INSERT INTO qualidade_historico (ficha_id,usuario_id,acao,dados_json,criado_em) VALUES (?,?,?,?,?)',[$id,$u['id'],$finish?'finalizar':'salvar',json_encode(['anterior'=>$old?json_decode($old['itens_json'],true):null,'atual'=>$clean],JSON_UNESCAPED_UNICODE),now()]);$pdo->commit();
 }catch(Throwable $e){$pdo->rollBack();throw $e;}saas_audit('qualidade.ficha_salvar',['id'=>$id]);json_out(['ok'=>true,'id'=>$id]);
}
function qualidade_reabrir(): void {$u=require_admin();tenant_feature('qualidade');$r=app_resource('qualidade_fichas',(int)(input()['id']??0));q("UPDATE qualidade_fichas SET status='rascunho',finalizado_em=NULL,responsavel_id=NULL WHERE id=?",[$r['id']]);q('INSERT INTO qualidade_historico (ficha_id,usuario_id,acao,criado_em) VALUES (?,?,?,?)',[$r['id'],$u['id'],'reabrir',now()]);saas_audit('qualidade.reabrir',['id'=>$r['id']]);json_out(['ok'=>true]);}
