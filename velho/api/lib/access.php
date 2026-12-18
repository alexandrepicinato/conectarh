<?php
declare(strict_types=1);

/** Todo perfil, inclusive admin, fica restrito à empresa autenticada. */
function project_scope(string $column = 'projeto_id'): array {
  if (!preg_match('/^[a-z_]+(?:\.[a-z_]+)?$/', $column)) throw new LogicException('Coluna de escopo inválida');
  $u = require_login();
  $sql = "$column IN (SELECT p_scope.id FROM projetos p_scope WHERE p_scope.empresa_id = ?";
  $args = [tenant_id()];
  if ($u['permissao'] !== 'admin') { $sql .= ' AND p_scope.id IN (SELECT projeto_id FROM projeto_membros WHERE usuario_id = ?)'; $args[] = (int)$u['id']; }
  return [$sql . ')', $args];
}

function require_project(int $pid): array {
  if ($pid < 1) json_error(400, 'Projeto não informado.');
  [$scope, $args] = project_scope('id');
  $p = row("SELECT * FROM projetos WHERE id = ? AND $scope", array_merge([$pid], $args));
  if (!$p) json_error(404, 'Projeto não encontrado ou sem acesso.');
  return $p;
}

function require_resource(string $table, int $id): array {
  $allowed = ['medicoes', 'versoes', 'restricoes', 'orcamentos', 'contratos', 'custos_analises'];
  if (!in_array($table, $allowed, true)) throw new LogicException('Recurso inválido');
  $r = row("SELECT * FROM `$table` WHERE id = ?", [$id]);
  if (!$r) json_error(404, 'Registro não encontrado.');
  require_project((int)$r['projeto_id']);
  return $r;
}

function require_cost_record(string $table, int $id): array {
  if (!in_array($table, ['custos_documentos', 'custos_ajustes', 'custos_comentarios'], true)) throw new LogicException('Recurso inválido');
  $r = row("SELECT * FROM `$table` WHERE id = ?", [$id]);
  if (!$r) json_error(404, 'Registro não encontrado.');
  require_resource('custos_analises', (int)$r['analise_id']);
  return $r;
}

function readable_settings(): array {
  $all = array_column(rows('SELECT chave, valor FROM configuracoes WHERE empresa_id=?',[tenant_id()]), 'valor', 'chave');
  if (require_login()['permissao'] === 'admin') return $all;
  // Lista positiva: uma configuração nova nunca se torna pública por acidente.
  $keys = ['empresa_nome', 'empresa_logo', 'perm_contratos_visualizacao', 'perm_macrofluxo_normal', 'custos_formula', 'custos_previsao_json', 'custos_idc_json', 'seguranca_json'];
  $public = array_intersect_key($all, array_flip($keys));
  $integration = json_decode((string)($all['integracao_json'] ?? '{}'), true) ?: [];
  $public['integracao_json'] = json_encode(['erp' => array_intersect_key((array)($integration['erp'] ?? []), array_flip(['software', 'subdominio'])), 'formularios' => $integration['formularios'] ?? []], JSON_UNESCAPED_UNICODE);
  $prefs = json_decode((string)($all['notificacoes_json'] ?? '{}'), true) ?: [];
  $uid = (string)require_login()['id'];
  $public['notificacoes_json'] = json_encode((object)[$uid => $prefs[$uid] ?? new stdClass()]);
  return $public;
}

/** Escopo das tabelas do CRUD, inclusive relações indiretas e registros pessoais. */
function table_scope(string $table): array {
  $u = require_login();
  if ($table === 'projetos') return project_scope('id');
  if ($table === 'orcamento_itens') {
    [$s, $p] = project_scope('projeto_id');
    return ["orcamento_id IN (SELECT id FROM orcamentos WHERE $s)", $p];
  }
  if ($table === 'equipe_basica') {
    [$s, $p] = project_scope('projeto_id');
    return ["pacote_id IN (SELECT id FROM pacotes WHERE $s)", $p];
  }
  if ($table === 'notificacoes' && $u['permissao'] !== 'admin') return ['empresa_id=? AND (usuario_id = ? OR usuario_id IS NULL)', [tenant_id(),(int)$u['id']]];
  if (!empty(table_def($table)['projeto'])) return project_scope(table_def($table)['projeto']);
  if (in_array($table,TENANT_ROOTS,true)) return ['empresa_id=?',[tenant_id()]];
  throw new LogicException('Tabela sem política de isolamento.');
}

function authorize_table_write(string $table): void {
  if (in_array($table, ['configuracoes', 'notificacoes', 'secoes', 'etiquetas'], true)) { require_admin(); return; }
  if ($table === 'contratos') { require_once dirname(__DIR__) . '/modules/gestao.php'; gestao_require_contratos(); return; }
  require_write();
  if ($table === 'macrofluxos' && require_login()['permissao'] !== 'admin') {
    if ((readable_settings()['perm_macrofluxo_normal'] ?? '0') !== '1') json_error(403, 'A criação e edição de macrofluxos não foi liberada.');
  }
}

function authorize_table_row(string $table, array $r): void {
  if (in_array($table,TENANT_ROOTS,true) && isset($r['empresa_id']) && (int)$r['empresa_id'] !== tenant_id()) json_error(404,'Registro não encontrado nesta empresa.');
  if ($table === 'projetos') { require_project((int)$r['id']); return; }
  if (!empty(table_def($table)['projeto'])) require_project((int)$r[table_def($table)['projeto']]);
  if ($table === 'orcamento_itens') require_resource('orcamentos', (int)$r['orcamento_id']);
  if ($table === 'equipe_basica') {
    $p = row('SELECT projeto_id FROM pacotes WHERE id = ?', [(int)$r['pacote_id']]);
    if (!$p) json_error(400, 'Pacote inválido.');
    require_project((int)$p['projeto_id']);
  }
  if ($table === 'ideias' && (int)($r['autor_id'] ?? 0) !== (int)require_login()['id'] && require_login()['permissao'] !== 'admin') json_error(403, 'Apenas o autor ou administrador pode alterar esta ideia.');
}

function validate_relations(string $table, array $r): void {
  foreach (['inicio', 'fim', 'base_inicio', 'base_fim', 'real_inicio', 'real_fim', 'data', 'data_entrega', 'semana_inicio', 'mes'] as $field) {
    if (empty($r[$field])) continue;
    $value = (string)$r[$field];
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$d || $d->format('Y-m-d') !== $value) json_error(400, 'Data inválida: ' . $field);
  }
  $pid = $table === 'projetos' ? (int)($r['id'] ?? 0) : (int)($r['projeto_id'] ?? 0);
  if (!empty($r['secao_id']) && !row('SELECT id FROM secoes WHERE id=? AND empresa_id=?',[(int)$r['secao_id'],tenant_id()])) json_error(400,'Seção não pertence à empresa.');
  foreach (['usuario_id','criado_por'] as $column) if (!empty($r[$column])) tenant_user((int)$r[$column]);
  $links = ['lote_id' => 'lotes', 'grupo_id' => 'grupos_lotes', 'pacote_id' => 'pacotes', 'atividade_id' => 'atividades', 'predecessora_id' => 'atividades', 'responsavel_id' => 'responsaveis', 'recurso_id' => 'recursos', 'categoria_id' => 'orcamento_categorias'];
  if ($table === 'equipe_basica') {
    $p = row('SELECT projeto_id FROM pacotes WHERE id = ?', [(int)($r['pacote_id'] ?? 0)]);
    $pid = (int)($p['projeto_id'] ?? 0);
  }
  foreach ($links as $column => $target) {
    if (empty($r[$column])) continue;
    $ref = row("SELECT projeto_id FROM `$target` WHERE id = ?", [(int)$r[$column]]);
    if (!$ref || ($pid && (int)$ref['projeto_id'] !== $pid)) json_error(400, 'Vínculo inválido ou pertencente a outra obra: ' . $column);
    require_project((int)$ref['projeto_id']);
  }
  if ($table === 'dependencias') {
    $activity = (int)($r['atividade_id'] ?? 0); $predecessor = (int)($r['predecessora_id'] ?? 0);
    if (!$activity || !$predecessor || $activity === $predecessor) json_error(400, 'Uma atividade não pode depender de si mesma.');
    $graph = [];
    foreach (rows('SELECT id, atividade_id, predecessora_id FROM dependencias WHERE projeto_id = ?', [$pid]) as $edge) {
      if ((int)$edge['id'] !== (int)($r['id'] ?? 0)) $graph[(int)$edge['atividade_id']][] = (int)$edge['predecessora_id'];
    }
    $queue = [$predecessor]; $seen = [];
    while ($queue) {
      $node = array_pop($queue);
      if ($node === $activity) json_error(400, 'A dependência criaria um ciclo no cronograma.');
      if (isset($seen[$node])) continue;
      $seen[$node] = true;
      foreach ($graph[$node] ?? [] as $parent) $queue[] = $parent;
    }
  }
  if ($table === 'atividades' && empty($r['lote_id'])) json_error(400, 'Selecione o lote.');
  if ($table === 'atividades') {
    $name=trim((string)($r['nome']??''));
    if ($name==='' && empty($r['pacote_id'])) json_error(400,'Digite o nome da atividade. O pacote de trabalho é opcional.');
    if (mb_strlen($name,'UTF-8')>190) json_error(400,'O nome da atividade deve ter até 190 caracteres.');
  }
  if (isset($r['duracao']) && (float)$r['duracao'] <= 0) json_error(400, 'A duração deve ser maior que zero.');
  if (isset($r['perc_realizado']) && ((float)$r['perc_realizado'] < 0 || (float)$r['perc_realizado'] > 100)) json_error(400, 'Avanço deve ficar entre 0 e 100.');
  if (!empty($r['inicio']) && !empty($r['fim']) && $r['fim'] < $r['inicio']) json_error(400, 'A data final deve ser igual ou posterior à inicial.');
}
