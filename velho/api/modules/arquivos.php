<?php
require_once dirname(__DIR__).'/lib/storage.php';
function arquivos_uso(): void {require_login();json_out(storage_usage());}
function arquivos_listar(): void {require_login();$entity=(string)($_GET['entidade']??'');$id=(int)($_GET['registro_id']??0);$target=storage_target($entity,$id);json_out(rows('SELECT id,nome_original,mime,tamanho,criado_por,criado_em FROM app_arquivos WHERE empresa_id=? AND projeto_id=? AND entidade=? AND registro_id=? AND excluido_em IS NULL ORDER BY id DESC',[tenant_id(),$target['projeto_id'],$entity,$id]));}
function arquivos_enviar(): void {
 $u=require_write();$entity=(string)($_POST['entidade']??'');$record=(int)($_POST['registro_id']??0);$target=storage_target($entity,$record);$upload=$_FILES['arquivo']??null;
 if(!$upload||is_array($upload['name']??null)||(int)($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)json_error(400,'Falha no upload. Confira upload_max_filesize e post_max_size na hospedagem.');
 if(!is_uploaded_file($upload['tmp_name']))json_error(400,'Arquivo de upload inválido.');$size=(int)filesize($upload['tmp_name']);if($size<1||$size>25*1024*1024)json_error(413,'Envie arquivo de até 25 MiB.');
 if(!class_exists('finfo'))json_error(503,'Ative a extensão fileinfo no PHP.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);$ext=strtolower(pathinfo($upload['name'],PATHINFO_EXTENSION));
 $allowed=['jpg'=>['image/jpeg'],'jpeg'=>['image/jpeg'],'png'=>['image/png'],'webp'=>['image/webp'],'pdf'=>['application/pdf'],'csv'=>['text/plain','text/csv','application/csv'],'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/zip']];
 if(!isset($allowed[$ext])||!in_array($mime,$allowed[$ext],true))json_error(400,'Formato não permitido. Use JPG, PNG, WEBP, PDF, CSV ou XLSX.');
 $name=mb_substr(preg_replace('~[\x00-\x1F\x7F/\\\\]~u','_',basename((string)$upload['name'])),0,200);$token=bin2hex(random_bytes(32));$dir=storage_root().'/'.tenant_id();if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))json_error(503,'Pasta privada indisponível.');
 $path=$dir.'/'.$token;$pdo=db();$pdo->beginTransaction();try{
  q('SELECT id FROM saas_empresas WHERE id=? FOR UPDATE',[tenant_id()]);$usage=storage_usage();if($usage['usado_bytes']+$size>$usage['limite_bytes'])json_error(413,'Limite de armazenamento da assinatura atingido.');
  if(!move_uploaded_file($upload['tmp_name'],$path))throw new RuntimeException('Não foi possível armazenar o arquivo.');@chmod($path,0600);
  q('INSERT INTO app_arquivos (empresa_id,projeto_id,entidade,registro_id,nome_original,nome_interno,mime,tamanho,criado_por,criado_em) VALUES (?,?,?,?,?,?,?,?,?,?)',[tenant_id(),$target['projeto_id'],$entity,$record,$name,$token,$mime,$size,$u['id'],now()]);$id=(int)$pdo->lastInsertId();$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if(is_file($path))@unlink($path);throw $e;}
 saas_audit('arquivo.enviar',['id'=>$id,'bytes'=>$size]);json_out(['ok'=>true,'id'=>$id,'uso'=>storage_usage()]);
}
function arquivos_baixar(): void {
 require_login();$r=row('SELECT * FROM app_arquivos WHERE id=? AND empresa_id=? AND excluido_em IS NULL',[(int)($_GET['id']??0),tenant_id()]);if(!$r)json_error(404,'Arquivo não encontrado.');storage_target($r['entidade'],(int)$r['registro_id']);$path=storage_file($r);if(!is_file($path))json_error(404,'Arquivo indisponível.');
 header('Content-Type: '.$r['mime']);header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');header('Content-Disposition: attachment; filename="arquivo"; filename*=UTF-8\'\''.rawurlencode($r['nome_original']));header('Content-Length: '.filesize($path));readfile($path);exit;
}
function arquivos_excluir(): void {require_write();$r=row('SELECT * FROM app_arquivos WHERE id=? AND empresa_id=? AND excluido_em IS NULL',[(int)(input()['id']??0),tenant_id()]);if(!$r)json_error(404,'Arquivo não encontrado.');storage_target($r['entidade'],(int)$r['registro_id']);q('UPDATE app_arquivos SET excluido_em=? WHERE id=?',[now(),$r['id']]);$path=storage_file($r);if(is_file($path))@unlink($path);saas_audit('arquivo.excluir',['id'=>$r['id']]);json_out(['ok'=>true,'uso'=>storage_usage()]);}
