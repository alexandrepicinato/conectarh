<?php
// Restrições (Kanban): cartões com etiquetas, responsáveis, checklist, comentários e histórico.

function restricoes_listar(): void {
  require_login();
  $ids = array_values(array_filter(array_map('intval', explode(',', (string)($_GET['projetos'] ?? '')))));
  [$scope, $scopeArgs] = project_scope('r.projeto_id');
  foreach ($ids as $pid) require_project($pid);
  $where = 'WHERE (' . $scope . ')' . ($ids ? ' AND r.projeto_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : '');
  $ids = array_merge($scopeArgs, $ids);
  $list = cast_rows(rows("SELECT r.*, p.nome AS projeto_nome FROM restricoes r LEFT JOIN projetos p ON p.id = r.projeto_id $where ORDER BY r.prazo IS NULL, r.prazo, r.id", $ids));
  if (!$list) json_out([]);
  $rid = array_column($list, 'id');
  $ph = implode(',', array_fill(0, count($rid), '?'));
  $et = rows("SELECT restricao_id, etiqueta_id FROM restricao_etiquetas WHERE restricao_id IN ($ph)", $rid);
  $re = rows("SELECT restricao_id, usuario_id FROM restricao_responsaveis WHERE restricao_id IN ($ph)", $rid);
  $ck = rows("SELECT * FROM restricao_checklist WHERE restricao_id IN ($ph) ORDER BY posicao, id", $rid);
  $by = fn($arr, $key) => array_reduce($arr, function ($a, $r) use ($key) { $a[$r['restricao_id']][] = $r[$key] ?? $r; return $a; }, []);
  $etM = $by($et, 'etiqueta_id'); $reM = $by($re, 'usuario_id');
  $ckM = []; foreach ($ck as $c) $ckM[$c['restricao_id']][] = $c;
  foreach ($list as &$r) {
    $r['etiquetas'] = array_map('intval', $etM[$r['id']] ?? []);
    $r['responsaveis'] = array_map('intval', $reM[$r['id']] ?? []);
    $r['checklist'] = $ckM[$r['id']] ?? [];
  }
  json_out($list);
}

function restricoes_detalhe(): void {
  require_login();
  $id = (int)($_GET['id'] ?? 0);
  require_resource('restricoes', $id);
  json_out([
    'comentarios' => rows('SELECT c.*, u.nome AS usuario_nome FROM restricao_comentarios c LEFT JOIN usuarios u ON u.id = c.usuario_id WHERE restricao_id = ? ORDER BY criado_em', [$id]),
    'historico' => rows('SELECT h.*, u.nome AS usuario_nome FROM restricao_historico h LEFT JOIN usuarios u ON u.id = h.usuario_id WHERE restricao_id = ? ORDER BY criado_em DESC', [$id]),
  ]);
}

function restricao_hist(int $rid, int $uid, string $txt): void { q('INSERT INTO restricao_historico (restricao_id, usuario_id, texto, criado_em) VALUES (?,?,?,?)', [$rid, $uid, $txt, now()]); }

function restricoes_salvar(): void {
  $u = require_write();
  $in = input();
  $id = (int)($in['id'] ?? 0);
  $titulo = trim((string)($in['titulo'] ?? ''));
  if ($titulo === '' || empty($in['projeto_id'])) json_error(400, 'Informe título e projeto.');
  require_project((int)$in['projeto_id']);
  if ($id) require_resource('restricoes', $id);
  validate_relations('restricoes', $in);
  $stage=(int)($in['etapa_id']??0);
  if (!$stage) $stage=(int)(row('SELECT id FROM restricao_etapas WHERE empresa_id=? ORDER BY posicao LIMIT 1',[tenant_id()])['id']??0);
  if (!row('SELECT id FROM restricao_etapas WHERE id=? AND empresa_id=?',[$stage,tenant_id()])) json_error(400,'Etapa inválida.');
  foreach ((array)($in['etiquetas']??[]) as $tag) if (!row('SELECT id FROM etiquetas WHERE id=? AND empresa_id=?',[(int)$tag,tenant_id()])) json_error(400,'Etiqueta inválida.');
  foreach ((array)($in['responsaveis']??[]) as $uid) tenant_user((int)$uid);
  $vals = [(int)$in['projeto_id'], $stage, $titulo, $in['descricao'] ?? null, ($in['prazo'] ?? null) ?: null, ($in['atividade_id'] ?? null) ?: null, ($in['pacote_id'] ?? null) ?: null, ($in['lote_id'] ?? null) ?: null];
  $pdo = db(); $pdo->beginTransaction();
  try {
    if ($id) {
      q('UPDATE restricoes SET projeto_id=?, etapa_id=?, titulo=?, descricao=?, prazo=?, atividade_id=?, pacote_id=?, lote_id=? WHERE id=?', array_merge($vals, [$id]));
      restricao_hist($id, (int)$u['id'], 'editou a restrição');
    } else {
      q('INSERT INTO restricoes (projeto_id, etapa_id, titulo, descricao, prazo, atividade_id, pacote_id, lote_id, criado_por, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge($vals, [$u['id'], now()]));
      $id = (int)$pdo->lastInsertId();
      restricao_hist($id, (int)$u['id'], 'criou a restrição');
    }
    if (isset($in['etiquetas'])) { q('DELETE FROM restricao_etiquetas WHERE restricao_id = ?', [$id]); foreach ((array)$in['etiquetas'] as $e) q('INSERT IGNORE INTO restricao_etiquetas VALUES (?, ?)', [$id, (int)$e]); }
    if (isset($in['responsaveis'])) { q('DELETE FROM restricao_responsaveis WHERE restricao_id = ?', [$id]); foreach ((array)$in['responsaveis'] as $e) q('INSERT IGNORE INTO restricao_responsaveis VALUES (?, ?)', [$id, (int)$e]); }
    if (isset($in['checklist'])) {
      q('DELETE FROM restricao_checklist WHERE restricao_id = ?', [$id]);
      foreach (array_values((array)$in['checklist']) as $i => $c) q('INSERT INTO restricao_checklist (restricao_id, texto, feito, posicao) VALUES (?,?,?,?)', [$id, (string)($c['texto'] ?? ''), !empty($c['feito']) ? 1 : 0, $i + 1]);
    }
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true, 'id' => $id]);
}

function restricoes_mover(): void {
  $u = require_write();
  $in = input();
  $id = (int)($in['id'] ?? 0);
  require_resource('restricoes', $id);
  $etapa = (int)($in['etapa_id'] ?? 0);
  $r = row('SELECT r.etapa_id, e.nome FROM restricoes r JOIN restricao_etapas e ON e.id = r.etapa_id WHERE r.id = ?', [$id]);
  $nova = row('SELECT nome, fase FROM restricao_etapas WHERE id=? AND empresa_id=?',[$etapa,tenant_id()]);
  if (!$r || !$nova) json_error(404, 'Restrição ou etapa inexistente');
  q('UPDATE restricoes SET etapa_id = ?, concluido_em = ? WHERE id = ?', [$etapa, $nova['fase'] === 'done' ? date('Y-m-d') : null, $id]);
  restricao_hist($id, (int)$u['id'], 'moveu de ' . $r['nome'] . ' para ' . $nova['nome']);
  json_out(['ok' => true]);
}

function restricoes_comentar(): void {
  $u = require_login();
  $in = input();
  $id = (int)($in['id'] ?? 0);
  require_resource('restricoes', $id);
  $txt = trim((string)($in['texto'] ?? ''));
  if ($txt === '') json_error(400, 'Comentário vazio');
  q('INSERT INTO restricao_comentarios (restricao_id, usuario_id, texto, criado_em) VALUES (?,?,?,?)', [$id, $u['id'], $txt, now()]);
  q('UPDATE restricoes SET qtd_comentarios = qtd_comentarios + 1 WHERE id = ?', [$id]);
  json_out(['ok' => true]);
}

function restricoes_excluir(): void {
  require_write();
  $ids = array_map('intval', (array)(input()['ids'] ?? [input()['id'] ?? 0]));
  foreach ($ids as $id) require_resource('restricoes', $id);
  require_once dirname(__DIR__) . '/lib/deletion.php';
  $pdo = db(); $pdo->beginTransaction();
  try {
    foreach ($ids as $id) { delete_relations('restricoes', $id); q('DELETE FROM restricoes WHERE id = ?', [$id]); }
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true]);
}
