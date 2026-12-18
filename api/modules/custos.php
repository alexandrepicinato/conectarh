<?php
// Gestão de custos: análises mensais (fechamentos), documentos importados do ERP, ajustes,
// motivos de desvio, comentários, configurações do módulo e recebimento de documentos via API.

const CUSTOS_SCHEMA_VERSAO = '1';
const CUSTOS_TIPOS = ['realizado', 'previsao', 'estoque', 'contrato', 'pedido', 'caucao'];
const CUSTOS_CONFIG = ['custos_formula', 'custos_previsao_json', 'custos_idc_json'];

/** DDL do módulo (também está em sql/01_schema.sql para instalações novas). */
function custos_ddl(): array {
  $t = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
  return [
    "CREATE TABLE IF NOT EXISTS custos_analises (id BIGINT NOT NULL AUTO_INCREMENT, projeto_id BIGINT NOT NULL, mes DATE NOT NULL, revisao INT NOT NULL DEFAULT 1, ativa TINYINT(1) NOT NULL DEFAULT 1, tipo_importacao VARCHAR(10) NOT NULL DEFAULT 'xlsx', parametros_json TEXT NULL, unidades_json TEXT NULL, arquivo VARCHAR(255) NULL, criado_por BIGINT NULL, criado_em DATETIME NULL, PRIMARY KEY (id), KEY ix_custos_analises_projeto (projeto_id, mes))$t",
    "CREATE TABLE IF NOT EXISTS custos_documentos (id BIGINT NOT NULL AUTO_INCREMENT, analise_id BIGINT NOT NULL, unidade VARCHAR(160) NOT NULL DEFAULT '', eap VARCHAR(60) NOT NULL DEFAULT '', descricao VARCHAR(400) NULL, tipo VARCHAR(12) NOT NULL DEFAULT 'realizado', data_emissao DATE NULL, data_vencimento DATE NULL, data_pagamento DATE NULL, documento VARCHAR(80) NULL, titulo VARCHAR(80) NULL, credor VARCHAR(200) NULL, valor DECIMAL(16,2) NOT NULL DEFAULT 0, pago TINYINT(1) NOT NULL DEFAULT 0, considerar TINYINT(1) NOT NULL DEFAULT 1, PRIMARY KEY (id), KEY ix_custos_documentos_analise (analise_id))$t",
    "CREATE TABLE IF NOT EXISTS custos_ajustes (id BIGINT NOT NULL AUTO_INCREMENT, analise_id BIGINT NOT NULL, unidade VARCHAR(160) NOT NULL DEFAULT '', eap VARCHAR(60) NOT NULL DEFAULT '', descricao VARCHAR(400) NULL, valor DECIMAL(16,2) NOT NULL DEFAULT 0, criado_por BIGINT NULL, criado_em DATETIME NULL, PRIMARY KEY (id), KEY ix_custos_ajustes_analise (analise_id))$t",
    "CREATE TABLE IF NOT EXISTS custos_motivos (id BIGINT NOT NULL AUTO_INCREMENT, projeto_id BIGINT NOT NULL, unidade VARCHAR(160) NOT NULL DEFAULT '', eap VARCHAR(60) NOT NULL DEFAULT '', motivo VARCHAR(60) NULL, descricao VARCHAR(400) NULL, atualizado_por BIGINT NULL, atualizado_em DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY ux_custos_motivos (projeto_id, unidade, eap))$t",
    "CREATE TABLE IF NOT EXISTS custos_comentarios (id BIGINT NOT NULL AUTO_INCREMENT, analise_id BIGINT NOT NULL, unidade VARCHAR(160) NOT NULL DEFAULT '', eap VARCHAR(60) NOT NULL DEFAULT '', texto TEXT NOT NULL, usuario_id BIGINT NULL, criado_em DATETIME NULL, PRIMARY KEY (id), KEY ix_custos_comentarios_analise (analise_id))$t",
    "CREATE TABLE IF NOT EXISTS custos_api_lotes (id BIGINT NOT NULL AUTO_INCREMENT, projeto_id BIGINT NOT NULL, recebido_em DATETIME NULL, qtd INT NOT NULL DEFAULT 0, origem VARCHAR(120) NULL, dados LONGTEXT NULL, PRIMARY KEY (id), KEY ix_custos_api_lotes_projeto (projeto_id))$t",
  ];
}

/** Cria as tabelas na primeira chamada (atualizações sem rodar SQL manualmente). */
function custos_schema(): void {
  static $ok = false;
  if ($ok) return;
  $ok = true;
  $v = ['valor'=>cfg_get('custos_schema_versao')];
  if ($v && $v['valor'] === CUSTOS_SCHEMA_VERSAO) return;
  foreach (custos_ddl() as $s) db()->exec($s);
  cfg_set('custos_schema_versao',CUSTOS_SCHEMA_VERSAO);
}

function custos_user(): array {
  $u = require_login();
  tenant_feature('custos');
  $p = $u['permissao_custos'] ?? 'no_access';
  if ($u['permissao'] !== 'admin' && !in_array($p, ['admin', 'normal'], true)) json_error(403, 'Seu usuário não tem acesso à Gestão de Custos.');
  custos_schema();
  return $u;
}

function custos_write(): array {
  $u = custos_user();
  if (($u['permissao_custos'] ?? '') !== 'admin' && !in_array($u['permissao'], ['admin', 'normal'], true)) json_error(403, 'Seu perfil não permite alterar dados de custos.');
  return $u;
}

function custos_admin(): array {
  $u = custos_user();
  if ($u['permissao'] !== 'admin' && ($u['permissao_custos'] ?? '') !== 'admin') json_error(403, 'Apenas administradores da Gestão de Custos podem alterar as configurações.');
  return $u;
}

function custos_analise(int $id): array {
  return require_resource('custos_analises', $id);
}

function custos_data(?string $v): ?string {
  if ($v === null || $v === '') return null;
  $date = substr($v, 0, 10);
  $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
  return $d && $d->format('Y-m-d') === $date ? $date : null;
}

function custos_doc_cols(): array { return ['unidade', 'eap', 'descricao', 'tipo', 'data_emissao', 'data_vencimento', 'data_pagamento', 'documento', 'titulo', 'credor', 'valor', 'pago', 'considerar']; }

/** Normaliza um documento vindo do navegador ou da API. */
function custos_doc_norm(array $d): array {
  $tipo = in_array($d['tipo'] ?? '', CUSTOS_TIPOS, true) ? $d['tipo'] : 'realizado';
  $s = fn($k, $n) => isset($d[$k]) && $d[$k] !== null && $d[$k] !== '' ? mb_substr(trim((string)$d[$k]), 0, $n) : null;
  return [
    'unidade' => $s('unidade', 160) ?? '',
    'eap' => $s('eap', 60) ?? '',
    'descricao' => $s('descricao', 400),
    'tipo' => $tipo,
    'data_emissao' => custos_data($d['data_emissao'] ?? null),
    'data_vencimento' => custos_data($d['data_vencimento'] ?? null),
    'data_pagamento' => custos_data($d['data_pagamento'] ?? null),
    'documento' => $s('documento', 80),
    'titulo' => $s('titulo', 80),
    'credor' => $s('credor', 200),
    'valor' => round((float)($d['valor'] ?? 0), 2),
    'pago' => !empty($d['pago']) ? 1 : 0,
    'considerar' => array_key_exists('considerar', $d) ? (!empty($d['considerar']) ? 1 : 0) : 1,
  ];
}

function custos_inserir_docs(int $analiseId, array $docs): int {
  $cols = custos_doc_cols();
  $n = 0;
  foreach (array_chunk($docs, 400) as $chunk) {
    $vals = []; $ph = [];
    foreach ($chunk as $d) {
      $d = custos_doc_norm((array)$d);
      $ph[] = '(' . implode(',', array_fill(0, count($cols) + 1, '?')) . ')';
      $vals[] = $analiseId;
      foreach ($cols as $c) $vals[] = $d[$c];
      $n++;
    }
    if ($ph) q('INSERT INTO custos_documentos (analise_id,' . implode(',', $cols) . ') VALUES ' . implode(',', $ph), $vals);
  }
  return $n;
}

// ---------- Análises ----------

function custos_analises(): void {
  custos_user();
  $pid = (int)($_GET['projeto_id'] ?? 0);
  require_project($pid);
  json_out(cast_rows(rows('SELECT a.*, (SELECT COUNT(*) FROM custos_documentos d WHERE d.analise_id = a.id) AS qtd_docs FROM custos_analises a WHERE a.projeto_id = ? ORDER BY a.mes DESC, a.revisao DESC', [$pid])));
}

function custos_dados(): void {
  custos_user();
  $a = custos_analise((int)($_GET['id'] ?? 0));
  json_out([
    'analise' => cast_rows([$a])[0],
    'documentos' => cast_rows(rows('SELECT * FROM custos_documentos WHERE analise_id = ? ORDER BY eap, data_emissao, id', [$a['id']])),
    'ajustes' => cast_rows(rows('SELECT * FROM custos_ajustes WHERE analise_id = ? ORDER BY id', [$a['id']])),
    'comentarios' => cast_rows(rows('SELECT * FROM custos_comentarios WHERE analise_id = ? ORDER BY id', [$a['id']])),
    'motivos' => cast_rows(rows('SELECT * FROM custos_motivos WHERE projeto_id = ?', [$a['projeto_id']])),
  ]);
}

/** Cria a análise (nova revisão do mês) e grava o primeiro lote de documentos numa transação. */
function custos_criar(): void {
  $u = custos_write();
  $in = input();
  $pid = (int)($in['projeto_id'] ?? 0);
  $mes = custos_data((string)($in['mes'] ?? ''));
  require_project($pid);
  if (!$mes) json_error(400, 'Mês de análise inválido.');
  $mes = substr($mes, 0, 8) . '01';
  $tipo = in_array($in['tipo_importacao'] ?? '', ['api', 'xlsx'], true) ? $in['tipo_importacao'] : 'xlsx';
  $pdo = db();
  $pdo->beginTransaction();
  try {
    q('SELECT id FROM projetos WHERE id = ? FOR UPDATE', [$pid]);
    $rev = (int)(row('SELECT COALESCE(MAX(revisao), 0) AS m FROM custos_analises WHERE projeto_id = ? AND mes = ?', [$pid, $mes])['m'] ?? 0) + 1;
    q('UPDATE custos_analises SET ativa = 0 WHERE projeto_id = ? AND mes = ?', [$pid, $mes]);
    q('INSERT INTO custos_analises (projeto_id, mes, revisao, ativa, tipo_importacao, parametros_json, unidades_json, arquivo, criado_por, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?)', [
      $pid, $mes, $rev, 1, $tipo,
      json_encode($in['parametros'] ?? new stdClass(), JSON_UNESCAPED_UNICODE),
      json_encode(array_values((array)($in['unidades'] ?? [])), JSON_UNESCAPED_UNICODE),
      isset($in['arquivo']) ? mb_substr((string)$in['arquivo'], 0, 255) : null, $u['id'], now(),
    ]);
    $id = (int)$pdo->lastInsertId();
    custos_inserir_docs($id, (array)($in['documentos'] ?? []));
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(cast_rows([custos_analise($id)])[0]);
}

/** Lotes adicionais de documentos (arquivos grandes são enviados em partes). */
function custos_documentos_lote(): void {
  custos_write();
  $in = input();
  $a = custos_analise((int)($in['analise_id'] ?? 0));
  $docs = (array)($in['documentos'] ?? []);
  if (count($docs) > 5000) json_error(413, 'Envie até 5.000 documentos por lote.');
  $pdo = db(); $pdo->beginTransaction();
  try { $n = custos_inserir_docs((int)$a['id'], $docs); $pdo->commit(); }
  catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['inseridos' => $n]);
}

function custos_ativar(): void {
  custos_write();
  $a = custos_analise((int)(input()['id'] ?? 0));
  q('UPDATE custos_analises SET ativa = (id = ?) WHERE projeto_id = ? AND mes = ?', [$a['id'], $a['projeto_id'], $a['mes']]);
  json_out(['ok' => true]);
}

function custos_excluir(): void {
  custos_write();
  $a = custos_analise((int)(input()['id'] ?? 0));
  $pdo = db();
  $pdo->beginTransaction();
  try {
    foreach (['custos_documentos', 'custos_ajustes', 'custos_comentarios'] as $t) q("DELETE FROM `$t` WHERE analise_id = ?", [$a['id']]);
    q('DELETE FROM custos_analises WHERE id = ?', [$a['id']]);
    if ((int)$a['ativa'] === 1) {
      $next = row('SELECT id FROM custos_analises WHERE projeto_id = ? AND mes = ? ORDER BY revisao DESC LIMIT 1', [$a['projeto_id'], $a['mes']]);
      if ($next) q('UPDATE custos_analises SET ativa = 1 WHERE id = ?', [$next['id']]);
    }
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true]);
}

/** Atualiza parâmetros (ex.: índice de indexação do orçamento). */
function custos_parametros(): void {
  custos_write();
  $in = input();
  $a = custos_analise((int)($in['id'] ?? 0));
  $atual = json_decode((string)$a['parametros_json'], true) ?: [];
  $novo = array_merge($atual, (array)($in['parametros'] ?? []));
  q('UPDATE custos_analises SET parametros_json = ? WHERE id = ?', [json_encode($novo, JSON_UNESCAPED_UNICODE), $a['id']]);
  json_out(cast_rows([custos_analise((int)$a['id'])])[0]);
}

// ---------- Documentos ----------

function custos_considerar(): void {
  custos_write();
  $in = input();
  $ids = array_values(array_filter(array_map('intval', (array)($in['ids'] ?? []))));
  if (!$ids) json_error(400, 'Selecione ao menos um documento.');
  if (count($ids) > 5000) json_error(413, 'Lote muito grande.');
  foreach ($ids as $id) require_cost_record('custos_documentos', $id);
  $v = !empty($in['considerar']) ? 1 : 0;
  foreach (array_chunk($ids, 500) as $chunk) q('UPDATE custos_documentos SET considerar = ? WHERE id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')', array_merge([$v], $chunk));
  json_out(['ok' => true, 'considerar' => $v, 'ids' => $ids]);
}

/** Divide um documento de previsão em parcelas mensais (não altera o ERP). */
function custos_distribuir(): void {
  custos_write();
  $in = input();
  $doc = require_cost_record('custos_documentos', (int)($in['id'] ?? 0));
  if ($doc['tipo'] !== 'previsao') json_error(400, 'Somente documentos de previsão podem ser distribuídos.');
  $parcelas = (array)($in['parcelas'] ?? []);
  if (count($parcelas) < 1 || count($parcelas) > 120) json_error(400, 'Informe de 1 a 120 parcelas.');
  $soma = 0.0;
  $novos = [];
  foreach ($parcelas as $i => $p) {
    $venc = custos_data((string)($p['data_vencimento'] ?? ''));
    if (!$venc) json_error(400, 'Data de vencimento inválida na parcela ' . ($i + 1) . '.');
    $valor = round((float)($p['valor'] ?? 0), 2);
    $soma += $valor;
    $novos[] = array_merge($doc, ['data_vencimento' => $venc, 'valor' => $valor, 'titulo' => trim(($doc['titulo'] ?: $doc['documento'] ?: 'PREV') . '/' . ($i + 1))]);
  }
  if (abs($soma - (float)$doc['valor']) > 0.05) json_error(400, 'A soma das parcelas (' . number_format($soma, 2, ',', '.') . ') difere do valor do documento.');
  $pdo = db();
  $pdo->beginTransaction();
  try {
    q('DELETE FROM custos_documentos WHERE id = ?', [$doc['id']]);
    custos_inserir_docs((int)$doc['analise_id'], $novos);
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(cast_rows(rows('SELECT * FROM custos_documentos WHERE analise_id = ? ORDER BY eap, data_emissao, id', [$doc['analise_id']])));
}

// ---------- Ajustes, motivos e comentários ----------

function custos_ajuste_salvar(): void {
  $u = custos_write();
  $in = input();
  $a = custos_analise((int)($in['analise_id'] ?? 0));
  $vals = [mb_substr((string)($in['unidade'] ?? ''), 0, 160), mb_substr((string)($in['eap'] ?? ''), 0, 60), mb_substr(trim((string)($in['descricao'] ?? '')), 0, 400), round((float)($in['valor'] ?? 0), 2)];
  $id = (int)($in['id'] ?? 0);
  if ($id) { $existing = require_cost_record('custos_ajustes', $id); if ((int)$existing['analise_id'] !== (int)$a['id']) json_error(400, 'Ajuste pertence a outra análise.'); }
  if ($id) q('UPDATE custos_ajustes SET unidade=?, eap=?, descricao=?, valor=? WHERE id = ? AND analise_id = ?', array_merge($vals, [$id, $a['id']]));
  else { q('INSERT INTO custos_ajustes (analise_id, unidade, eap, descricao, valor, criado_por, criado_em) VALUES (?,?,?,?,?,?,?)', array_merge([$a['id']], $vals, [$u['id'], now()])); $id = (int)db()->lastInsertId(); }
  json_out(cast_rows([row('SELECT * FROM custos_ajustes WHERE id = ?', [$id])])[0]);
}

function custos_ajuste_excluir(): void {
  custos_write();
  $r = require_cost_record('custos_ajustes', (int)(input()['id'] ?? 0));
  q('DELETE FROM custos_ajustes WHERE id = ?', [$r['id']]);
  json_out(['ok' => true]);
}

function custos_motivo_salvar(): void {
  $u = custos_write();
  $in = input();
  $pid = (int)($in['projeto_id'] ?? 0);
  $un = mb_substr((string)($in['unidade'] ?? ''), 0, 160);
  $eap = mb_substr((string)($in['eap'] ?? ''), 0, 60);
  $motivo = trim((string)($in['motivo'] ?? '')) ?: null;
  $desc = trim((string)($in['descricao'] ?? '')) ?: null;
  require_project($pid);
  if ($motivo === null && $desc === null) {
    q('DELETE FROM custos_motivos WHERE projeto_id = ? AND unidade = ? AND eap = ?', [$pid, $un, $eap]);
    json_out(['projeto_id' => $pid, 'unidade' => $un, 'eap' => $eap, 'motivo' => null, 'descricao' => null]);
  }
  q('INSERT INTO custos_motivos (projeto_id, unidade, eap, motivo, descricao, atualizado_por, atualizado_em) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE motivo = VALUES(motivo), descricao = VALUES(descricao), atualizado_por = VALUES(atualizado_por), atualizado_em = VALUES(atualizado_em)', [$pid, $un, $eap, $motivo ? mb_substr($motivo, 0, 60) : null, $desc ? mb_substr($desc, 0, 400) : null, $u['id'], now()]);
  json_out(cast_rows([row('SELECT * FROM custos_motivos WHERE projeto_id = ? AND unidade = ? AND eap = ?', [$pid, $un, $eap])])[0]);
}

function custos_comentario_salvar(): void {
  $u = custos_user();
  $in = input();
  $a = custos_analise((int)($in['analise_id'] ?? 0));
  $texto = trim((string)($in['texto'] ?? ''));
  if ($texto === '') json_error(400, 'Escreva o comentário.');
  q('INSERT INTO custos_comentarios (analise_id, unidade, eap, texto, usuario_id, criado_em) VALUES (?,?,?,?,?,?)', [$a['id'], mb_substr((string)($in['unidade'] ?? ''), 0, 160), mb_substr((string)($in['eap'] ?? ''), 0, 60), mb_substr($texto, 0, 4000), $u['id'], now()]);
  json_out(cast_rows([row('SELECT * FROM custos_comentarios WHERE id = ?', [(int)db()->lastInsertId()])])[0]);
}

function custos_comentario_excluir(): void {
  $u = custos_user();
  $c = require_cost_record('custos_comentarios', (int)(input()['id'] ?? 0));
  if ((int)$c['usuario_id'] !== (int)$u['id'] && $u['permissao'] !== 'admin') json_error(403, 'Só o autor pode excluir o comentário.');
  q('DELETE FROM custos_comentarios WHERE id = ?', [$c['id']]);
  json_out(['ok' => true]);
}

// ---------- Configurações do módulo ----------

function custos_config_salvar(): void {
  custos_admin();
  $in = input();
  $chave = (string)($in['chave'] ?? '');
  if (!in_array($chave, CUSTOS_CONFIG, true)) json_error(400, 'Configuração inválida.');
  cfg_set($chave,mb_substr((string)($in['valor']??''),0,20000));
  json_out(['chave' => $chave, 'valor' => $in['valor'] ?? '']);
}

// ---------- Integração por API (push) ----------

/** Recebe documentos de um integrador externo (ERP, n8n, Make...). Autenticação pela chave da API da plataforma
 *  (Configurações > Integrações), no cabeçalho X-Api-Key. Corpo: {projeto_id, origem?, documentos: [...]} */
function custos_api_receber(): void {
  $slug=(string)($_SERVER['HTTP_X_PRAZOBRA_EMPRESA'] ?? $_SERVER['HTTP_X_PLANORA_EMPRESA'] ?? $_GET['empresa'] ?? 'principal');
  $tenant=row('SELECT id FROM saas_empresas WHERE slug=?',[$slug]);
  if (!$tenant) json_error(401,'Empresa ou chave de API inválida.');
  $setting=row("SELECT valor FROM configuracoes WHERE empresa_id=? AND chave='integracao_json'",[(int)$tenant['id']]);
  $cfg=json_decode((string)($setting['valor']??''),true)?:[];
  $chave = (string)($cfg['plataforma']['chave'] ?? '');
  $enviada = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
  if ($chave === '' || $enviada === '' || !hash_equals($chave, $enviada)) json_error(401, 'Chave de API inválida.');
  $GLOBALS['PLANORA_API_EMPRESA']=(int)$tenant['id'];
  tenant_feature('custos');
  custos_schema();
  $in = input();
  $pid = (int)($in['projeto_id'] ?? 0);
  if (!$pid || !row('SELECT id FROM projetos WHERE id=? AND empresa_id=?',[$pid,tenant_id()])) json_error(400, 'projeto_id inválido.');
  $docs = array_map(fn($d) => custos_doc_norm((array)$d), array_values((array)($in['documentos'] ?? [])));
  if (!$docs) json_error(400, 'Nenhum documento enviado.');
  if (count($docs) > 200000) json_error(413, 'Lote muito grande (máximo 200.000 documentos).');
  q('INSERT INTO custos_api_lotes (projeto_id, recebido_em, qtd, origem, dados) VALUES (?,?,?,?,?)', [$pid, now(), count($docs), mb_substr((string)($in['origem'] ?? 'API'), 0, 120), json_encode($docs, JSON_UNESCAPED_UNICODE)]);
  // Mantém só os 5 lotes mais recentes do projeto.
  $velhos = rows('SELECT id FROM custos_api_lotes WHERE projeto_id = ? ORDER BY id DESC LIMIT 1000 OFFSET 5', [$pid]);
  foreach ($velhos as $v) q('DELETE FROM custos_api_lotes WHERE id = ?', [$v['id']]);
  json_out(['ok' => true, 'recebidos' => count($docs)]);
}

/** Último lote recebido via API para o projeto (usado pelo assistente de importação). */
function custos_api_lote(): void {
  custos_user();
  $pid = (int)($_GET['projeto_id'] ?? 0);
  require_project($pid);
  $l = row('SELECT * FROM custos_api_lotes WHERE projeto_id = ? ORDER BY id DESC LIMIT 1', [$pid]);
  if (!$l) json_out(null);
  json_out(['id' => (int)$l['id'], 'recebido_em' => $l['recebido_em'], 'qtd' => (int)$l['qtd'], 'origem' => $l['origem'], 'documentos' => json_decode((string)$l['dados'], true) ?: []]);
}

/** Valores das revisões ativas, com documentos separados por tipo para evitar dupla contagem. */
function custos_portfolio(): void {
  custos_user();
  [$scope, $args] = project_scope('p.id');
  $data = rows("SELECT p.id AS projeto_id, p.nome, a.id AS analise_id, a.mes, a.revisao, d.tipo,
    SUM(d.valor) AS valor, SUM(CASE WHEN d.pago = 1 OR d.data_pagamento IS NOT NULL THEN d.valor ELSE 0 END) AS pago,
    COUNT(d.id) AS documentos
    FROM projetos p JOIN custos_analises a ON a.projeto_id = p.id AND a.ativa = 1
    AND a.id = (SELECT b.id FROM custos_analises b WHERE b.projeto_id = a.projeto_id AND b.mes = a.mes AND b.ativa = 1 ORDER BY b.revisao DESC, b.id DESC LIMIT 1)
    LEFT JOIN custos_documentos d ON d.analise_id = a.id AND d.considerar = 1
    WHERE $scope GROUP BY p.id, p.nome, a.id, a.mes, a.revisao, d.tipo ORDER BY a.mes, p.nome", $args);
  $due = rows("SELECT p.id AS projeto_id, p.nome, DATE_FORMAT(d.data_vencimento, '%Y-%m-01') AS mes,
    d.tipo, SUM(d.valor) AS valor
    FROM projetos p JOIN custos_analises a ON a.projeto_id = p.id AND a.ativa = 1
    JOIN custos_documentos d ON d.analise_id = a.id AND d.considerar = 1 AND d.pago = 0 AND d.data_pagamento IS NULL AND d.data_vencimento IS NOT NULL
    WHERE $scope AND a.id = (SELECT b.id FROM custos_analises b WHERE b.projeto_id = p.id AND b.ativa = 1 ORDER BY b.mes DESC, b.revisao DESC, b.id DESC LIMIT 1)
    GROUP BY p.id, p.nome, DATE_FORMAT(d.data_vencimento, '%Y-%m-01'), d.tipo ORDER BY mes, p.nome", $args);
  json_out(['analises' => cast_rows($data), 'vencimentos' => cast_rows($due)]);
}

require_once dirname(__DIR__).'/lib/native_finance.php';
