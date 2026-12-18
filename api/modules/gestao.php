<?php
// Gestão: orçamento (duplicar), contratos (com permissão configurável), ideias (votos por usuário),
// preferências de notificação por usuário e dashboards liberados por membro.

/** Valor de uma chave da tabela configuracoes. */
function gestao_cfg(string $chave): ?string {
  return cfg_get($chave);
}

function gestao_cfg_set(string $chave, string $valor): void {
  cfg_set($chave,$valor);
}

function gestao_json_cfg(string $chave): array {
  $v = json_decode((string)gestao_cfg($chave), true);
  return is_array($v) ? $v : [];
}

/** Escrita em contratos: perfis com edição; "Visualização e medição" só se liberado em Configurações > Geral. */
function gestao_require_contratos(): array {
  $u = require_login();
  $p = (string)$u['permissao'];
  if (in_array($p, ['only_read', 'view', 'readonly'], true)) json_error(403, 'Seu perfil é somente leitura.');
  if ($p === 'only_measurement' && gestao_cfg('perm_contratos_visualizacao') !== '1') json_error(403, 'Seu perfil não tem permissão para gerir contratos.');
  return $u;
}

function gestao_contrato_row(int $id): array {
  $r = require_resource('contratos', $id);
  return cast_rows([$r])[0];
}

/** Cria/edita contrato. */
function gestao_contrato_salvar(): void {
  gestao_require_contratos();
  $in = input();
  $id = (int)($in['id'] ?? 0);
  $pid = (int)($in['projeto_id'] ?? 0);
  if ($id) { $existing = require_resource('contratos', $id); $pid = (int)$existing['projeto_id']; }
  require_project($pid);
  validate_relations('contratos', array_merge($in, ['projeto_id' => $pid]));
  $forn = trim((string)($in['fornecedor'] ?? ''));
  if ($forn === '') json_error(400, 'Informe o fornecedor.');
  $status = (string)($in['status'] ?? 'ativo');
  if (!in_array($status, ['ativo', 'concluido', 'suspenso', 'cancelado'], true)) $status = 'ativo';
  $dt = fn($v) => (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) ? $v : null;
  $vals = [
    trim((string)($in['numero'] ?? '')) ?: null, $forn, trim((string)($in['objeto'] ?? '')) ?: null,
    !empty($in['pacote_id']) ? (int)$in['pacote_id'] : null, max(0, (float)($in['valor'] ?? 0)), max(0, (float)($in['medido'] ?? 0)),
    $dt($in['inicio'] ?? null), $dt($in['fim'] ?? null), $status,
  ];
  if ($id) {
    gestao_contrato_row($id);
    q('UPDATE contratos SET numero=?, fornecedor=?, objeto=?, pacote_id=?, valor=?, medido=?, inicio=?, fim=?, status=? WHERE id=?', array_merge($vals, [$id]));
  } else {
    if (!$pid) json_error(400, 'Projeto não informado');
    q('INSERT INTO contratos (numero, fornecedor, objeto, pacote_id, valor, medido, inicio, fim, status, projeto_id) VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge($vals, [$pid]));
    $id = (int)db()->lastInsertId();
  }
  json_out(gestao_contrato_row($id));
}

function gestao_contrato_excluir(): void {
  gestao_require_contratos();
  $id = (int)(input()['id'] ?? 0);
  require_resource('contratos', $id);
  q('DELETE FROM contratos WHERE id = ?', [$id]);
  json_out(['ok' => true]);
}

/** Lança uma medição de contrato: soma o valor em `medido` (valor negativo estorna). */
function gestao_contrato_medir(): void {
  gestao_require_contratos();
  $in = input();
  $id = (int)($in['id'] ?? 0);
  $valor = (float)($in['valor'] ?? 0);
  if (!$id || $valor == 0.0) json_error(400, 'Informe o contrato e o valor medido.');
  gestao_contrato_row($id);
  q('UPDATE contratos SET medido = GREATEST(0, medido + ?) WHERE id = ?', [$valor, $id]);
  json_out(gestao_contrato_row($id));
}

/** Duplica um orçamento com todos os itens (inclusive vínculos com o cronograma). */
function gestao_orcamento_duplicar(): void {
  require_write();
  $in = input();
  $id = (int)($in['id'] ?? 0);
  $o = require_resource('orcamentos', $id);
  $nome = trim((string)($in['nome'] ?? '')) ?: ($o['nome'] . ' (cópia)');
  $pdo = db(); $pdo->beginTransaction();
  try {
    q('INSERT INTO orcamentos (projeto_id, categoria_id, nome, origem_erp, criado_em) VALUES (?,?,?,0,?)', [$o['projeto_id'], $o['categoria_id'], $nome, now()]);
    $nid = (int)$pdo->lastInsertId();
    q('INSERT INTO orcamento_itens (orcamento_id, codigo, descricao, nivel, tipo_grupo, material, mao_obra, total, nivel_peso, vinculos_json, atualizado_em)
       SELECT ?, codigo, descricao, nivel, tipo_grupo, material, mao_obra, total, nivel_peso, vinculos_json, ? FROM orcamento_itens WHERE orcamento_id = ? ORDER BY id', [$nid, now(), $id]);
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true, 'id' => $nid]);
}

/** Ideias com o nome do autor e se o usuário atual já votou. */
function gestao_ideias(): void {
  $u = require_login();
  $votos = gestao_json_cfg('ideias_votos_json');
  $list = rows('SELECT i.*, u.nome AS autor_nome FROM ideias i LEFT JOIN usuarios u ON u.id = i.autor_id WHERE i.empresa_id=? ORDER BY i.votos DESC, i.id DESC',[tenant_id()]);
  foreach ($list as &$i) {
    $quem = array_map('intval', (array)($votos[(string)$i['id']] ?? []));
    $i['votou'] = in_array((int)$u['id'], $quem, true);
  }
  json_out($list);
}

function gestao_ideia_salvar(): void {
  $u = require_login();
  $in = input();
  $id = (int)($in['id'] ?? 0);
  $titulo = trim((string)($in['titulo'] ?? ''));
  $desc = trim((string)($in['descricao'] ?? ''));
  if ($titulo === '') json_error(400, 'Informe o título da ideia.');
  if (mb_strlen($titulo) > 255) $titulo = mb_substr($titulo, 0, 255);
  if ($id) {
    $i = row('SELECT * FROM ideias WHERE id=? AND empresa_id=?',[$id,tenant_id()]);
    if (!$i) json_error(404, 'Ideia não encontrada');
    if ((int)$i['autor_id'] !== (int)$u['id'] && $u['permissao'] !== 'admin') json_error(403, 'Apenas o autor ou um administrador pode editar esta ideia.');
    q('UPDATE ideias SET titulo = ?, descricao = ? WHERE id = ?', [$titulo, $desc ?: null, $id]);
  } else {
    q('INSERT INTO ideias (empresa_id,titulo, descricao, votos, autor_id, criado_em) VALUES (?,?,?,0,?,?)',[tenant_id(),$titulo,$desc?:null,$u['id'],now()]);
    $id = (int)db()->lastInsertId();
  }
  $r = row('SELECT i.*, u.nome AS autor_nome FROM ideias i LEFT JOIN usuarios u ON u.id = i.autor_id WHERE i.id = ?', [$id]);
  $votos = gestao_json_cfg('ideias_votos_json');
  $r['votou'] = in_array((int)$u['id'], array_map('intval', (array)($votos[(string)$id] ?? [])), true);
  json_out($r);
}

function gestao_ideia_excluir(): void {
  $u = require_login();
  $id = (int)(input()['id'] ?? 0);
  $i = row('SELECT * FROM ideias WHERE id=? AND empresa_id=?',[$id,tenant_id()]);
  if (!$i) json_error(404, 'Ideia não encontrada');
  if ((int)$i['autor_id'] !== (int)$u['id'] && $u['permissao'] !== 'admin') json_error(403, 'Apenas o autor ou um administrador pode excluir esta ideia.');
  $pdo = db(); $pdo->beginTransaction();
  try {
    q('DELETE FROM ideias WHERE id = ?', [$id]);
    cfg_init('ideias_votos_json','{}');
    $cur = ['valor'=>cfg_get('ideias_votos_json',true)];
    $votos = json_decode((string)($cur['valor'] ?? ''), true) ?: [];
    unset($votos[(string)$id]);
    gestao_cfg_set('ideias_votos_json', json_encode((object)$votos));
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true]);
}

/** Alterna o voto do usuário atual numa ideia (um voto por usuário). */
function gestao_ideia_votar(): void {
  $u = require_login();
  $id = (int)(input()['id'] ?? 0);
  if (!row('SELECT id FROM ideias WHERE id=? AND empresa_id=?',[$id,tenant_id()])) json_error(404, 'Ideia não encontrada');
  $uid = (int)$u['id'];
  $pdo = db(); $pdo->beginTransaction();
  try {
    cfg_init('ideias_votos_json','{}');
    $cur = ['valor'=>cfg_get('ideias_votos_json',true)];
    $votos = json_decode((string)($cur['valor'] ?? ''), true) ?: [];
    $quem = array_values(array_map('intval', (array)($votos[(string)$id] ?? [])));
    $votou = in_array($uid, $quem, true);
    if ($votou) { $quem = array_values(array_filter($quem, fn($x) => $x !== $uid)); q('UPDATE ideias SET votos = GREATEST(0, votos - 1) WHERE id = ?', [$id]); }
    else { $quem[] = $uid; q('UPDATE ideias SET votos = votos + 1 WHERE id = ?', [$id]); }
    if ($quem) $votos[(string)$id] = $quem; else unset($votos[(string)$id]);
    gestao_cfg_set('ideias_votos_json', json_encode((object)$votos));
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  $r = row('SELECT votos FROM ideias WHERE id = ?', [$id]);
  json_out(['ok' => true, 'id' => $id, 'votos' => (int)$r['votos'], 'votou' => !$votou]);
}

/** Preferências de notificação do usuário atual, guardadas em configuracoes.notificacoes_json[usuario_id]. */
function gestao_notificacoes_salvar(): void {
  $u = require_login();
  $prefs = (array)(input()['preferencias'] ?? []);
  $limpo = [];
  foreach ($prefs as $evento => $canais) {
    if (!preg_match('/^[a-z_]{2,60}$/', (string)$evento)) continue;
    $limpo[$evento] = [];
    foreach (['email', 'plataforma', 'navegador'] as $c) $limpo[$evento][$c] = !empty(((array)$canais)[$c]);
  }
  $pdo = db(); $pdo->beginTransaction();
  try {
    cfg_init('notificacoes_json','{}');
    $cur = ['valor'=>cfg_get('notificacoes_json',true)];
    $all = json_decode((string)($cur['valor'] ?? ''), true) ?: [];
    $all[(string)$u['id']] = $limpo;
    $valor = json_encode((object)$all, JSON_UNESCAPED_UNICODE);
    gestao_cfg_set('notificacoes_json', $valor);
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true, 'chave' => 'notificacoes_json', 'valor' => $valor]);
}

/** Dashboards adicionais liberados para um membro (coluna usuarios.permissao_dashboard). */
function gestao_usuario_dashboard(): void {
  require_admin();
  $in = input();
  $id = (int)($in['id'] ?? 0);
  tenant_user($id);
  $ok = ['dashboard:mid_term', 'dashboard:contracts', 'dashboard:real_cost', 'dashboard:long_term', 'dashboard:goal'];
  $ds = array_values(array_intersect($ok, array_map('strval', (array)($in['dashboards'] ?? []))));
  q('UPDATE usuarios SET permissao_dashboard = ? WHERE id = ?', [json_encode($ds), $id]);
  json_out(['ok' => true, 'id' => $id, 'permissao_dashboard' => json_encode($ds)]);
}
