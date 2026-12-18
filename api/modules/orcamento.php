<?php
// Orçamentos: categorias, orçamentos e itens da EAP.

function orcamento_listar(): void {
  require_login();
  $pid = (int)($_GET['projeto_id'] ?? 0);
  require_project($pid);
  $orcs = cast_rows(rows('SELECT o.*, (SELECT COUNT(*) FROM orcamento_itens i WHERE i.orcamento_id = o.id) AS qtd_itens, (SELECT SUM(total) FROM orcamento_itens i WHERE i.orcamento_id = o.id AND i.nivel = 1) AS valor_total FROM orcamentos o WHERE projeto_id = ? ORDER BY id', [$pid]));
  json_out(['categorias' => cast_rows(rows('SELECT * FROM orcamento_categorias WHERE projeto_id = ? ORDER BY principal DESC, id', [$pid])), 'orcamentos' => $orcs]);
}

function orcamento_itens(): void {
  require_login();
  $oid = (int)($_GET['orcamento_id'] ?? 0);
  require_resource('orcamentos', $oid);
  json_out(cast_rows(rows('SELECT * FROM orcamento_itens WHERE orcamento_id = ? ORDER BY id', [$oid])));
}

/** Itens do orçamento principal de um projeto (usado por dashboards e cronograma físico-financeiro). */
function orcamento_principal(): void {
  require_login();
  $pid = (int)($_GET['projeto_id'] ?? 0);
  require_project($pid);
  $o = row('SELECT o.* FROM orcamentos o LEFT JOIN orcamento_categorias c ON c.id = o.categoria_id WHERE o.projeto_id = ? ORDER BY c.principal DESC, o.id LIMIT 1', [$pid]);
  json_out(['orcamento' => $o, 'itens' => $o ? cast_rows(rows('SELECT * FROM orcamento_itens WHERE orcamento_id = ? ORDER BY id', [$o['id']])) : []]);
}

/** Importa itens a partir de linhas já interpretadas no navegador (CSV/Excel colado). */
function orcamento_importar(): void {
  require_write();
  $in = input();
  $pid = (int)($in['projeto_id'] ?? 0);
  $nome = trim((string)($in['nome'] ?? 'Orçamento importado'));
  $cat = (int)($in['categoria_id'] ?? 0);
  require_project($pid);
  validate_relations('orcamentos', ['projeto_id' => $pid, 'categoria_id' => $cat]);
  $pdo = db(); $pdo->beginTransaction();
  try {
    q('INSERT INTO orcamentos (projeto_id, categoria_id, nome, origem_erp, criado_em) VALUES (?,?,?,0,?)', [$pid, $cat ?: null, $nome, now()]);
    $oid = (int)$pdo->lastInsertId();
    foreach ((array)($in['itens'] ?? []) as $it) {
      $mat = (float)($it['material'] ?? 0); $mo = (float)($it['mao_obra'] ?? 0);
      $tot = isset($it['total']) && $it['total'] !== '' ? (float)$it['total'] : $mat + $mo;
      q('INSERT INTO orcamento_itens (orcamento_id, codigo, descricao, nivel, material, mao_obra, total, atualizado_em) VALUES (?,?,?,?,?,?,?,?)', [$oid, $it['codigo'] ?? null, (string)($it['descricao'] ?? ''), max(1, (int)($it['nivel'] ?? 1)), $mat, $mo, $tot, now()]);
    }
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true, 'id' => $oid]);
}
