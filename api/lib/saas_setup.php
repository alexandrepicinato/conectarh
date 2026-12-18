<?php
declare(strict_types=1);
$cfg=require dirname(__DIR__).'/config.php';$root=dirname(__DIR__,2);$error='';$done=false;
try {
 $pdo=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$cfg['db_host'],(int)($cfg['db_port']??3306),$cfg['db_name']),$cfg['db_user'],$cfg['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $has=$pdo->query("SHOW TABLES LIKE 'saas_administradores'")->fetchColumn();
 if($has&&(int)$pdo->query('SELECT COUNT(*) FROM saas_administradores')->fetchColumn()>0){http_response_code(403);exit('Configuração inicial concluída. Use o painel do superadministrador.');}
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
  if(empty($cfg['install_key'])||$cfg['install_key']==='TROQUE-ESTA-CHAVE'||!hash_equals((string)$cfg['install_key'],(string)($_POST['chave']??'')))throw new RuntimeException('Chave de instalação inválida.');
  $name=trim((string)($_POST['nome']??''));$email=strtolower(trim((string)($_POST['email']??'')));$pass=(string)($_POST['senha']??'');
  if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<10||strlen($pass)>72)throw new RuntimeException('Preencha nome, e-mail e senha de 10 a 72 bytes.');
  require_once __DIR__.'/saas_migration.php';saas_migrate($pdo,$root);
  $pdo->beginTransaction();
  $hasAdmin=(int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE empresa_id=1 AND permissao='admin' AND ativo=1 AND senha_hash IS NOT NULL")->fetchColumn();
  $hash=password_hash($pass,PASSWORD_DEFAULT);
  if(!$hasAdmin)$pdo->prepare("INSERT INTO usuarios (empresa_id,nome,email,senha_hash,permissao,permissao_custos,ativo,criado_em) VALUES (1,?,?,?,'admin','admin',1,NOW())")->execute([$name,$email,$hash]);
  $pdo->prepare('INSERT INTO saas_administradores (nome,email,senha_hash,criado_em) VALUES (?,?,?,NOW())')->execute([$name,$email,$hash]);
  $pdo->commit();$done=true;
 }
}catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();error_log('PrazObra SaaS setup: '.$e->getMessage());$error=$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():'Falha na configuração. Confira o banco, as permissões e os registros do PHP.';}
header('Content-Type: text/html; charset=utf-8');
?><!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>PrazObra SaaS — instalação</title>
<style>body{font-family:Arial;background:#eef3fc;color:#173153;padding:30px}.card{max-width:550px;margin:30px auto;background:white;padding:30px;border-radius:18px}label{display:block;margin:15px 0}input{display:block;width:100%;box-sizing:border-box;padding:12px;border:1px solid #ccd5e3;border-radius:8px;margin-top:6px}button,a.btn{background:#2563eb;color:white;border:0;padding:13px 20px;border-radius:8px}p{line-height:1.6}.error{color:#b91c1c}</style>
<div class="card"><h1>PrazObra SaaS 2.0</h1><?php if($done):?><p>Instalação/migração concluída. Os registros anteriores pertencem à empresa <strong>principal</strong>. Os usuários existentes mantêm suas senhas.</p><p>O superadministrador usa as credenciais informadas neste formulário.</p><a href="./#/superadmin/login">Abrir painel da plataforma</a><p>Remova instalar.php e atualizar-saas.php após concluir.</p><?php else:?><p>Faça backup do banco antes de atualizar. Esta operação preserva os dados existentes, cria o isolamento multiempresa e configura o dono da plataforma.</p><?php if($error):?><p class="error"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></p><?php endif;?>
<form method="post"><label>Chave de instalação<input type="password" name="chave" required></label><label>Nome do superadministrador<input name="nome" required maxlength="160"></label><label>E-mail<input name="email" type="email" required maxlength="190"></label><label>Senha do superadministrador<input name="senha" type="password" required minlength="10" maxlength="72"></label><button>Instalar / migrar para SaaS</button></form><?php endif;?></div></html>
