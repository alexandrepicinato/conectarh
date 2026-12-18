<?php
declare(strict_types=1);
require_once __DIR__.'/module_helpers.php';
function storage_root(): string {
 $path=(string)($GLOBALS['CFG']['saas_storage_path']??'');if($path==='')$path=saas_meta('private_storage_path');if($path===''){$documentRoot=(string)($_SERVER['DOCUMENT_ROOT']??'');$doc=($documentRoot!==''?realpath($documentRoot):false)?:dirname(__DIR__,2);$path=dirname($doc).'/planora-storage/'.substr(hash('sha256',dirname(__DIR__,2)),0,16);}
 if(!is_dir($path)&&!@mkdir($path,0700,true)&&!is_dir($path))throw new RuntimeException('Armazenamento privado indisponível. Configure saas_storage_path.');q("INSERT INTO saas_meta (chave,valor) VALUES ('private_storage_path',?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)",[$path]);return rtrim($path,'/');
}
function storage_file(array $row): string {if(!preg_match('/^[a-f0-9]{64}$/',$row['nome_interno']))throw new RuntimeException('Arquivo inválido.');return storage_root().'/'.(int)$row['empresa_id'].'/'.$row['nome_interno'];}
function storage_usage(): array {$s=tenant_subscription();$used=(int)row('SELECT COALESCE(SUM(tamanho),0) n FROM app_arquivos WHERE empresa_id=? AND excluido_em IS NULL',[tenant_id()])['n'];$limit=(int)floor((float)$s['armazenamento_gb']*1000000000);return ['usado_bytes'=>$used,'limite_bytes'=>$limit,'usado_gb'=>$used/1000000000,'limite_gb'=>(float)$s['armazenamento_gb'],'max_arquivo_bytes'=>25*1024*1024];}
function storage_target(string $entity,int $id): array {$tables=['diario'=>'diarios_obra','qualidade'=>'qualidade_fichas','financeiro'=>'financeiro_lancamentos'];if(!isset($tables[$entity]))json_error(400,'Tipo de anexo inválido.');tenant_feature($entity==='qualidade'?'qualidade':($entity==='diario'?'diario':'financeiro'));return app_resource($tables[$entity],$id);}
function storage_cleanup(int $limit=100): void {foreach(rows('SELECT * FROM app_arquivos WHERE excluido_em IS NOT NULL ORDER BY id LIMIT '.max(1,min(1000,$limit))) as $r){$file=storage_file($r);if(is_file($file))@unlink($file);}}
