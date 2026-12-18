<?php
// Membros da empresa (somente administradores alteram).
require_once dirname(__DIR__) . '/lib/security.php';

function usuarios_listar(): void {
  require_login();
  json_out(rows('SELECT id, nome, email, cargo, setor, telefone, foto_url, permissao, permissao_incorporacao, permissao_custos, permissao_dashboard, ativo, criado_em, (senha_hash IS NOT NULL) AS tem_senha FROM usuarios WHERE empresa_id=? ORDER BY nome',[tenant_id()]));
}

function usuarios_salvar(): void {
  require_admin();
  $in = input();
  $id = (int)($in['id'] ?? 0);
  $email = trim(strtolower((string)($in['email'] ?? '')));
  $nome = trim((string)($in['nome'] ?? ''));
  if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) json_error(400, 'Informe nome e e-mail válidos.');
  if ($id) tenant_user($id);
  $dup = row('SELECT id FROM usuarios WHERE empresa_id=? AND LOWER(email)=? AND id<>?',[tenant_id(),$email,$id]);
  if ($dup) json_error(400, 'Já existe um membro com este e-mail.');
  if (!empty($in['senha'])) password_validate((string)$in['senha']);
  if (!in_array($in['permissao'] ?? 'normal', ['admin', 'normal', 'only_read', 'only_measurement'], true)) json_error(400, 'Permissão inválida.');
  foreach (['permissao_incorporacao', 'permissao_custos'] as $field) if (!in_array($in[$field] ?? 'no_access', ['admin', 'normal', 'no_access'], true)) json_error(400, 'Permissão de módulo inválida.');
  if ($id === (int)require_login()['id'] && (($in['permissao'] ?? 'normal') !== 'admin' || (isset($in['ativo']) && !(bool)$in['ativo']))) json_error(400, 'Use outro administrador para alterar seu acesso administrativo.');
  $pdo=db(); $pdo->beginTransaction();
  if (!$id || (isset($in['ativo']) && (bool)$in['ativo'] && !(int)tenant_user($id)['ativo'])) tenant_quota('usuarios');
  $vals = [$nome, $email, $in['cargo'] ?? null, $in['setor'] ?? null, $in['telefone'] ?? null, $in['permissao'] ?? 'normal', $in['permissao_incorporacao'] ?? 'no_access', $in['permissao_custos'] ?? 'no_access', isset($in['ativo']) ? (int)(bool)$in['ativo'] : 1];
  if ($id) {
    q('UPDATE usuarios SET nome=?, email=?, cargo=?, setor=?, telefone=?, permissao=?, permissao_incorporacao=?, permissao_custos=?, ativo=? WHERE id=?', array_merge($vals, [$id]));
  } else {
    q('INSERT INTO usuarios (empresa_id,nome, email, cargo, setor, telefone, permissao, permissao_incorporacao, permissao_custos, ativo, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?)', array_merge([tenant_id()],$vals,[now()]));
    $id = (int)db()->lastInsertId();
  }
  if (!empty($in['senha'])) {
    password_validate((string)$in['senha']);
    q('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [password_hash((string)$in['senha'], PASSWORD_DEFAULT), $id]);
  }
  $pdo->commit();
  saas_audit('usuario.salvar',['id'=>$id]);
  json_out(row('SELECT id, nome, email, cargo, setor, telefone, permissao, permissao_incorporacao, permissao_custos, ativo, (senha_hash IS NOT NULL) AS tem_senha FROM usuarios WHERE id = ?', [$id]));
}

function usuarios_excluir(): void {
  $me = require_admin();
  $id = (int)(input()['id'] ?? 0);
  if ($id === (int)$me['id']) json_error(400, 'Você não pode excluir o próprio usuário.');
  tenant_user($id);
  q('UPDATE usuarios SET ativo = 0 WHERE id = ? AND empresa_id=?',[$id,tenant_id()]);
  saas_audit('usuario.desativar',['id'=>$id]);
  json_out(['ok' => true]);
}
