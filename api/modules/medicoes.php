<?php
// Medições: salva o avanço das atividades numa data e atualiza o realizado do cronograma.

function medicoes_itens(): void {
  require_login();
  $mid = (int)($_GET['id'] ?? 0);
  require_resource('medicoes', $mid);
  json_out(cast_rows(rows('SELECT * FROM medicao_itens WHERE medicao_id = ?', [$mid])));
}

function medicoes_salvar(): void {
  $u = require_measure();
  $in = input();
  $pid = (int)($in['projeto_id'] ?? 0);
  require_project($pid);
  $data = (string)($in['data'] ?? '');
  if (!$pid || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) json_error(400, 'Informe projeto e data da medição.');
  validate_relations('medicoes', ['projeto_id' => $pid, 'data' => $data]);
  $pdo = db(); $pdo->beginTransaction();
  try {
    q('SELECT id FROM projetos WHERE id = ? FOR UPDATE', [$pid]);
    $mid = (int)($in['id'] ?? 0);
    if ($mid) { $existing = require_resource('medicoes', $mid); if ((int)$existing['projeto_id'] !== $pid) json_error(400, 'Medição pertence a outra obra.'); }
    foreach ((array)($in['itens'] ?? []) as $it) {
      $activity = row('SELECT projeto_id FROM atividades WHERE id = ?', [(int)($it['atividade_id'] ?? 0)]);
      if (!$activity || (int)$activity['projeto_id'] !== $pid) json_error(400, 'Atividade não pertence à obra da medição.');
    }
    if (!$mid) { $ex = row('SELECT id FROM medicoes WHERE projeto_id = ? AND data = ?', [$pid, $data]); $mid = $ex ? (int)$ex['id'] : 0; }
    if ($mid) q('UPDATE medicoes SET data = ?, avanco_realizado = ?, avanco_previsto = ?, avanco_base = ? WHERE id = ?', [$data, $in['avanco_realizado'] ?? null, $in['avanco_previsto'] ?? null, $in['avanco_base'] ?? null, $mid]);
    else { q('INSERT INTO medicoes (projeto_id, data, avanco_realizado, avanco_previsto, avanco_base, criado_por, criado_em) VALUES (?,?,?,?,?,?,?)', [$pid, $data, $in['avanco_realizado'] ?? null, $in['avanco_previsto'] ?? null, $in['avanco_base'] ?? null, $u['id'], now()]); $mid = (int)$pdo->lastInsertId(); }
    q('DELETE FROM medicao_itens WHERE medicao_id = ?', [$mid]);
    foreach ((array)($in['itens'] ?? []) as $it) {
      $aid = (int)$it['atividade_id'];
      $perc = max(0, min(100, (float)$it['perc_realizado']));
      q('INSERT INTO medicao_itens (medicao_id, atividade_id, perc_realizado, real_inicio, real_fim, motivo_atraso, observacao) VALUES (?,?,?,?,?,?,?)', [$mid, $aid, $perc, ($it['real_inicio'] ?? null) ?: null, ($it['real_fim'] ?? null) ?: null, $it['motivo_atraso'] ?? null, $it['observacao'] ?? null]);
      if (!empty($in['atualizar_cronograma'])) q('UPDATE atividades SET perc_realizado = ?, real_inicio = COALESCE(?, real_inicio), real_fim = ? WHERE id = ? AND projeto_id = ?', [$perc, ($it['real_inicio'] ?? null) ?: null, ($it['real_fim'] ?? null) ?: null, $aid, $pid]);
    }
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true, 'id' => $mid]);
}
