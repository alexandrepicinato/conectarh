<?php
// Autenticação por sessão.
require_once dirname(__DIR__) . '/lib/security.php';

function auth_login(): void {
  $in = input();
  $email = trim(strtolower((string)($in['email'] ?? '')));
  $senha = (string)($in['senha'] ?? '');
  if ($email === '' || $senha === '') json_error(400, 'Informe e-mail e senha.');
  $slug=strtolower(trim((string)($in['empresa']??'principal')));
  auth_throttle($slug . ':' . $email);
  $u=row('SELECT u.id,u.empresa_id,u.senha_hash,u.ativo FROM usuarios u JOIN saas_empresas e ON e.id=u.empresa_id WHERE e.slug=? AND LOWER(u.email)=?',[$slug,$email]);
  if (!$u || !$u['senha_hash'] || !password_verify($senha, $u['senha_hash'])) json_error(401, 'E-mail ou senha incorretos.');
  if (!(int)$u['ativo']) json_error(403, 'Usuário inativo.');
  session_regenerate_id(true);
  $_SESSION=[];
  $_SESSION['uid'] = (int)$u['id'];
  $_SESSION['empresa_id']=(int)$u['empresa_id'];
  json_out(['ok' => true, 'usuario' => current_user()]);
}

function auth_verificar_email(): void {
  $email = trim(strtolower((string)(input()['email'] ?? '')));
  auth_throttle($email);
  json_out(['existe' => true, 'tem_senha' => true]);
}

function auth_logout(): void {
  $_SESSION = [];
  if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']); }
  session_destroy();
  json_out(['ok' => true]);
}

function auth_me(): void {
  json_out(['usuario' => current_user()]);
}

function auth_perfil(): void {
  $u = require_login();
  $in = input();
  if (!empty($in['nova_senha'])) password_validate((string)$in['nova_senha']);
  q('UPDATE usuarios SET nome = ?, cargo = ?, setor = ?, telefone = ? WHERE id = ?', [trim((string)($in['nome'] ?? $u['nome'])), $in['cargo'] ?? null, $in['setor'] ?? null, $in['telefone'] ?? null, $u['id']]);
  if (!empty($in['nova_senha'])) {
    password_validate((string)$in['nova_senha']);
    q('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [password_hash((string)$in['nova_senha'], PASSWORD_DEFAULT), $u['id']]);
  }
  json_out(['ok' => true, 'usuario' => row('SELECT id, nome, email, cargo, setor, telefone, foto_url, permissao, permissao_incorporacao, permissao_custos, permissao_dashboard, ativo FROM usuarios WHERE id = ?', [$u['id']])]);
}
