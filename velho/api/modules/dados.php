<?php
// Leitura em lote e CRUD genérico com lista fechada de tabelas/colunas (lib/tables.php).

function tables_def(): array { static $t = null; if ($t === null) $t = require dirname(__DIR__) . '/lib/tables.php'; return $t; }

function table_def(string $table): array {
  $t = tables_def();
  if (!isset($t[$table])) json_error(400, 'Tabela não permitida: ' . $table);
  return $t[$table];
}

/** Dados globais carregados ao entrar no sistema. */
function dados_bootstrap(): void {
  $u = require_login();
  $subscription=tenant_subscription();
  if (!$subscription['liberada']) json_out(['usuario'=>$u,'usuarios'=>[$u],'secoes'=>[],'projetos'=>[],'membros'=>[],'visitas'=>[],'etapas'=>[],'etiquetas'=>[],'configuracoes'=>['empresa_nome'=>$subscription['empresa_nome']],'notificacoes'=>[],'saas'=>$subscription]);
  [$scope, $scopeArgs] = project_scope('id');
  $proj = cast_rows(rows("SELECT * FROM projetos WHERE $scope ORDER BY nome", $scopeArgs));
  // Resumo por projeto para os cards (avanço físico ponderado pela duração e período)
  [$scope, $scopeArgs] = project_scope('projeto_id');
  $res = rows("SELECT projeto_id, COUNT(*) n, SUM(duracao) dur, SUM(perc_realizado*duracao) real_pond, SUM(perc_previsto*duracao) prev_pond, MIN(inicio) ini, MAX(fim) fim FROM atividades WHERE $scope GROUP BY projeto_id", $scopeArgs);
  $map = [];
  foreach ($res as $r) $map[$r['projeto_id']] = $r;
  foreach ($proj as &$p) {
    $r = $map[$p['id']] ?? null;
    $p['qtd_atividades'] = $r ? (int)$r['n'] : 0;
    $p['avanco_realizado'] = ($r && (float)$r['dur'] > 0) ? round((float)$r['real_pond'] / (float)$r['dur'], 2) : null;
    $p['avanco_previsto'] = ($r && (float)$r['dur'] > 0) ? round((float)$r['prev_pond'] / (float)$r['dur'], 2) : null;
    $p['primeira_atividade'] = $r['ini'] ?? null;
    $p['ultima_atividade'] = $r['fim'] ?? null;
  }
  $membros = rows("SELECT projeto_id, usuario_id FROM projeto_membros WHERE $scope", $scopeArgs);
  $visitas = rows('SELECT projeto_id, visitado_em FROM projeto_visitas WHERE usuario_id = ? ORDER BY visitado_em DESC LIMIT 8', [$u['id']]);
  json_out([
    'saas' => $subscription,
    'usuario' => $u,
    'usuarios' => rows('SELECT id, nome, email, cargo, setor, telefone, foto_url, permissao, permissao_incorporacao, permissao_custos, permissao_dashboard, ativo, criado_em, (senha_hash IS NOT NULL) AS tem_senha FROM usuarios WHERE empresa_id=? ORDER BY nome',[tenant_id()]),
    'secoes' => rows('SELECT * FROM secoes WHERE empresa_id=? ORDER BY posicao, id',[tenant_id()]),
    'projetos' => $proj,
    'membros' => $membros,
    'visitas' => $visitas,
    'etapas' => rows('SELECT * FROM restricao_etapas WHERE empresa_id=? ORDER BY posicao',[tenant_id()]),
    'etiquetas' => rows('SELECT * FROM etiquetas WHERE empresa_id=? ORDER BY nome',[tenant_id()]),
    'configuracoes' => readable_settings(),
    'notificacoes' => rows('SELECT * FROM notificacoes WHERE empresa_id=? AND (usuario_id IS NULL OR usuario_id=?) ORDER BY criado_em DESC LIMIT 50',[tenant_id(),$u['id']]),
  ]);
}

/** Pacote completo de um projeto (cronograma, calendário, medições etc.). */
function dados_projeto(): void {
  require_login();
  $pid = (int)($_GET['id'] ?? 0);
  if (!$pid) json_error(400, 'Projeto não informado');
  $p = require_project($pid);
  $one = fn(string $sql) => cast_rows(rows($sql, [$pid]));
  json_out([
    'projeto' => cast_rows([$p])[0],
    'cronograma_revisao' => cronograma_revision($pid),
    'grupos' => $one('SELECT * FROM grupos_lotes WHERE projeto_id = ? ORDER BY posicao, id'),
    'lotes' => $one('SELECT * FROM lotes WHERE projeto_id = ? ORDER BY posicao, id'),
    'pacotes' => $one('SELECT * FROM pacotes WHERE projeto_id = ? ORDER BY posicao, id'),
    'atividades' => $one('SELECT * FROM atividades WHERE projeto_id = ? ORDER BY inicio, id'),
    'dependencias' => $one('SELECT * FROM dependencias WHERE projeto_id = ?'),
    'calendario' => row('SELECT * FROM calendarios WHERE projeto_id = ?', [$pid]),
    'medicoes' => $one('SELECT * FROM medicoes WHERE projeto_id = ? ORDER BY data DESC'),
    'marcos' => $one('SELECT * FROM datas_marco WHERE projeto_id = ? ORDER BY data'),
    'versoes' => $one('SELECT id, projeto_id, tipo, nome, descricao, ativa, criado_por, criado_em FROM versoes WHERE projeto_id = ? ORDER BY criado_em DESC'),
    'metas' => $one('SELECT * FROM metas WHERE projeto_id = ? ORDER BY mes'),
    'recursos' => $one('SELECT * FROM recursos WHERE projeto_id = ? ORDER BY nome'),
    'equipe_basica' => cast_rows(rows('SELECT e.* FROM equipe_basica e JOIN pacotes p ON p.id = e.pacote_id WHERE p.projeto_id = ?', [$pid])),
    'responsaveis' => $one('SELECT * FROM responsaveis WHERE projeto_id = ? ORDER BY nome'),
    'macrofluxos' => $one('SELECT * FROM macrofluxos WHERE projeto_id = ? ORDER BY id'),
    'contratos' => $one('SELECT * FROM contratos WHERE projeto_id = ? ORDER BY id'),
    'custos_reais' => $one('SELECT * FROM custos_reais WHERE projeto_id = ? ORDER BY mes'),
    'membros' => array_map('intval', array_column(rows('SELECT usuario_id FROM projeto_membros WHERE projeto_id = ?', [$pid]), 'usuario_id')),
  ]);
}

function dados_versao(): void {
  require_login();
  $id = (int)($_GET['id'] ?? 0);
  $v = require_resource('versoes', $id);
  json_out($v);
}

/** Lista linhas de uma tabela permitida filtrando pelo projeto (ou tudo, se a tabela não tiver escopo). */
function dados_listar(): void {
  require_login();
  $table = (string)($_GET['t'] ?? '');
  $def = table_def($table);
  if ($table === 'configuracoes') {
    $all = [];
    foreach (readable_settings() as $key => $value) $all[] = ['chave' => $key, 'valor' => $value];
    if (isset($_GET['campo'], $_GET['valor'])) $all = array_values(array_filter($all, fn($r) => ($r[$_GET['campo']] ?? null) == $_GET['valor']));
    json_out($all);
  }
  [$scope, $args] = table_scope($table);
  $where = ["($scope)"];
  if (!empty($def['projeto']) && isset($_GET['projeto_id'])) {
    require_project((int)$_GET['projeto_id']);
    $where[] = "`{$def['projeto']}` = ?"; $args[] = (int)$_GET['projeto_id'];
  }
  if (!empty($_GET['campo']) && isset($_GET['valor'])) {
    $campo = (string)$_GET['campo'];
    if (!in_array($campo, array_merge([$def['pk']], $def['cols']), true)) json_error(400, 'Campo inválido');
    $where[] = "`$campo` = ?"; $args[] = $_GET['valor'];
  }
  json_out(cast_rows(rows("SELECT * FROM `$table` WHERE " . implode(' AND ', $where), $args)));
}

function save_row(string $table, array $row): array {
  $def = table_def($table);
  authorize_table_write($table);
  if ($table === 'configuracoes') {
    $key = (string)($row['chave'] ?? '');
    if ($key === '' || strlen($key)>120) json_error(400,'Configuração inválida.');
    cfg_set($key,(string)($row['valor'] ?? '')); return ['chave'=>$key,'valor'=>$row['valor']??''];
  }
  $ownTransaction = !db()->inTransaction();
  if ($ownTransaction) db()->beginTransaction();
  if ($table==='atividades' && array_key_exists('nome',$row) && !is_string($row['nome']) && $row['nome']!==null) json_error(400,'Nome de atividade inválido.');
  $pk = $def['pk'];
  $data = [];
  foreach ($def['cols'] as $c) if (array_key_exists($c, $row)) {
    $v = $row[$c];
    if (is_bool($v)) $v = $v ? 1 : 0;
    if (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
    $data[$c] = $v;
  }
  $id = $row[$pk] ?? null;
  $old = $id !== null && $id !== '' ? row("SELECT * FROM `$table` WHERE `$pk` = ?", [$id]) : null;
  $exists = $old !== null;
  if (in_array($table,TENANT_ROOTS,true)) $data['empresa_id']=tenant_id();
  if ($table==='projetos' && !$old) tenant_quota('obras');
  if ($old) authorize_table_row($table, $old);
  if ($old && isset($old['projeto_id'], $data['projeto_id']) && (int)$old['projeto_id'] !== (int)$data['projeto_id']) json_error(400, 'Um registro existente não pode ser transferido para outra obra.');
  if ($table==='atividades') {
    if (array_key_exists('pacote_id',$data) && empty($data['pacote_id'])) $data['pacote_id']=null;
    if (!$old && !array_key_exists('pacote_id',$data)) $data['pacote_id']=null;
    if (array_key_exists('nome',$data)) {
      if (!is_string($data['nome']) && $data['nome']!==null) json_error(400,'Nome de atividade inválido.');
      $data['nome']=trim((string)$data['nome']);
    }
  }
  $merged = array_merge($old ?? [], $data);
  if ($id !== null && $id !== '') $merged[$pk] = $id;
  if ($table === 'ideias' && !$old) $merged['autor_id'] = require_login()['id'];
  if ($table !== 'projetos') authorize_table_row($table, $merged);
  validate_relations($table, $merged);
  if ($table==='atividades') {
    $name=trim((string)($merged['nome']??''));
    if ($name==='' && !empty($merged['pacote_id'])) $name=(string)(row('SELECT nome FROM pacotes WHERE id=? AND projeto_id=?',[(int)$merged['pacote_id'],(int)$merged['projeto_id']])['nome']??'');
    if ($name==='' || mb_strlen($name,'UTF-8')>190) json_error(400,'Digite o nome da atividade (até 190 caracteres).');
    $data['nome']=$name;
  }
  if ($table === 'ideias') { unset($data['votos']); if (!$old) $data['autor_id'] = require_login()['id']; else unset($data['autor_id']); }
  if (!$old && in_array('criado_por', $def['cols'], true)) $data['criado_por'] = require_login()['id'];
  if (!$old && in_array('criado_em', $def['cols'], true)) $data['criado_em'] = now();
  if ($old) { unset($data['criado_por'], $data['criado_em']); }
  if ($exists) {
    if ($data) {
      $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($data)));
      q("UPDATE `$table` SET $sets WHERE `$pk` = ?", array_merge(array_values($data), [$id]));
    }
  } else {
    if (!empty($def['pk_manual']) || ($id !== null && $id !== '' && is_numeric($id) && (int)$id > 0)) $data = [$pk => $id] + $data;
    $cols = implode(', ', array_map(fn($c) => "`$c`", array_keys($data)));
    $ph = implode(', ', array_fill(0, count($data), '?'));
    q("INSERT INTO `$table` ($cols) VALUES ($ph)", array_values($data));
    if (empty($def['pk_manual']) && ($id === null || $id === '' || (int)$id <= 0)) $id = (int)db()->lastInsertId();
  }
  if ($table === 'projetos' && !$old) q('INSERT IGNORE INTO projeto_membros (projeto_id, usuario_id) VALUES (?, ?)', [$id, require_login()['id']]);
  $saved = row("SELECT * FROM `$table` WHERE `$pk` = ?", [$id]);
  if ($ownTransaction) db()->commit();
  return $saved ? cast_rows([$saved])[0] : [];
}

function dados_salvar(): void {
  require_write();
  $in = input();
  $table = (string)($in['tabela'] ?? '');
  authorize_table_write($table);
  json_out(save_row($table, (array)($in['linha'] ?? [])));
}

function dados_lote(): void {
  require_write();
  $in = input();
  $table = (string)($in['tabela'] ?? '');
  authorize_table_write($table);
  $linhas = (array)($in['linhas'] ?? []);
  if (count($linhas) > 1000) json_error(413, 'Envie até 1.000 registros por lote.');
  $pdo = db();
  $pdo->beginTransaction();
  $out = [];
  try {
    foreach ($linhas as $l) $out[] = save_row($table, (array)$l);
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out($out);
}

function dados_excluir(): void {
  $in = input();
  $table = (string)($in['tabela'] ?? '');
  $def = table_def($table);
  authorize_table_write($table);
  $ids = isset($in['ids']) ? (array)$in['ids'] : [$in['id'] ?? null];
  $ids = array_values(array_unique(array_filter($ids, fn($v) => is_scalar($v) && $v !== '')));
  if (!$ids || count($ids) > 1000) json_error(400, 'Informe de 1 a 1.000 registros.');
  if ($table === 'configuracoes') {
    $pdo=db(); $pdo->beginTransaction();
    try { foreach ($ids as $key) q('DELETE FROM configuracoes WHERE empresa_id=? AND chave=?',[tenant_id(),$key]); $pdo->commit(); }
    catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    json_out(['ok'=>true]);
  }
  // Autoriza todo o lote antes de excluir qualquer registro.
  foreach ($ids as $id) {
    $record = row("SELECT * FROM `$table` WHERE `{$def['pk']}` = ?", [$id]);
    if (!$record) json_error(404,'Registro não encontrado.');
    authorize_table_row($table,$record);
  }
  require_once dirname(__DIR__) . '/lib/deletion.php';
  $pdo = db(); $pdo->beginTransaction();
  try {
    foreach ($ids as $id) {
      delete_relations($table, $id);
      [$scope,$args]=table_scope($table);
      q("DELETE FROM `$table` WHERE `{$def['pk']}`=? AND ($scope)",array_merge([$id],$args));
    }
    $pdo->commit();
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  json_out(['ok' => true, 'excluidos' => count($ids)]);
}

/** Substitui todas as atividades/dependências do projeto (usado por restaurar versão e lançar macrofluxo em massa). */
function dados_substituir_cronograma(): void {
  require_write();
  $in = input();
  $pid = (int)($in['projeto_id'] ?? 0);
  require_project($pid);
  $pdo = db();
  $pdo->beginTransaction();
  try {
    if (!empty($in['limpar'])) {
      // Restaurações mantêm os IDs das atividades existentes e o histórico de medições.
      $keep = array_values(array_filter(array_map(fn($a) => is_numeric($a['id'] ?? null) && (int)$a['id'] > 0 ? (int)$a['id'] : 0, (array)($in['atividades'] ?? []))));
      require_once dirname(__DIR__) . '/lib/deletion.php';
      foreach (rows('SELECT id FROM atividades WHERE projeto_id = ?', [$pid]) as $existing) if (!in_array((int)$existing['id'], $keep, true)) { delete_relations('atividades', $existing['id']); q('DELETE FROM atividades WHERE id = ?', [$existing['id']]); }
      q('DELETE FROM dependencias WHERE projeto_id = ?', [$pid]);
    }
    $map = [];
    foreach ((array)($in['atividades'] ?? []) as $a) {
      $tmp = $a['id'] ?? null;
      if (is_numeric($tmp) && (int)$tmp > 0) { $previous = row('SELECT projeto_id FROM atividades WHERE id = ?', [(int)$tmp]); if ($previous && (int)$previous['projeto_id'] !== $pid) unset($a['id']); }
      if (($tmp !== null && !is_numeric($tmp)) || (is_numeric($tmp) && (int)$tmp <= 0)) unset($a['id']);
      $a['projeto_id'] = $pid;
      $saved = save_row('atividades', $a);
      if ($tmp !== null) $map[(string)$tmp] = $saved['id'];
    }
    foreach ((array)($in['dependencias'] ?? []) as $d) {
      unset($d['id']);
      $d['projeto_id'] = $pid;
      if (isset($map[(string)$d['atividade_id']])) $d['atividade_id'] = $map[(string)$d['atividade_id']];
      if (isset($map[(string)$d['predecessora_id']])) $d['predecessora_id'] = $map[(string)$d['predecessora_id']];
      save_row('dependencias', $d);
    }
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true, 'mapa_ids' => $map]);
}

function dados_visita(): void {
  $u = require_login();
  $pid = (int)(input()['projeto_id'] ?? 0);
  require_project($pid);
  if ($pid) q('REPLACE INTO projeto_visitas (usuario_id, projeto_id, visitado_em) VALUES (?, ?, ?)', [$u['id'], $pid, now()]);
  json_out(['ok' => true]);
}

function dados_membros(): void {
  require_admin();
  $in = input();
  $pid = (int)($in['projeto_id'] ?? 0);
  require_project($pid);
  $ids = array_unique(array_map('intval', (array)($in['usuarios'] ?? [])));
  foreach ($ids as $uid) if (!row('SELECT id FROM usuarios WHERE id = ? AND empresa_id=? AND ativo=1',[$uid,tenant_id()])) json_error(400, 'Membro inválido.');
  $pdo = db(); $pdo->beginTransaction();
  try {
    q('DELETE FROM projeto_membros WHERE projeto_id = ?', [$pid]);
    foreach ($ids as $uid) q('INSERT IGNORE INTO projeto_membros (projeto_id, usuario_id) VALUES (?, ?)', [$pid, $uid]);
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  json_out(['ok' => true]);
}

/** Revisão inclui calendário e vínculos: uma prévia antiga não sobrescreve novas edições. */
function cronograma_state(int $pid, bool $lock = false): array {
  $suffix = $lock ? ' FOR UPDATE' : '';
  return [
    'atividades' => rows('SELECT * FROM atividades WHERE projeto_id=? ORDER BY id'.$suffix, [$pid]),
    'dependencias' => rows('SELECT * FROM dependencias WHERE projeto_id=? ORDER BY id'.$suffix, [$pid]),
    'calendario' => row('SELECT * FROM calendarios WHERE projeto_id=?'.$suffix, [$pid]),
  ];
}
function cronograma_hash(array $state): string {
  return hash('sha256', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}
function cronograma_revision(int $pid): string { return cronograma_hash(cronograma_state($pid)); }

/** Aplica apenas datas planejadas em transação; mantém IDs, avanços e medições. */
function dados_ressimular(): void {
  require_write();
  $in=input(); $pid=(int)($in['projeto_id']??0); require_project($pid);
  $changes=$in['alteracoes']??[];
  if (!is_array($changes) || !$changes || count($changes)>10000) json_error(400,'Informe de 1 a 10.000 mudanças.');
  $revision=(string)($in['revisao']??'');
  if (!preg_match('/^[a-f0-9]{64}$/D',$revision)) json_error(400,'Atualize o cronograma e gere uma nova prévia.');
  $pdo=db();$pdo->beginTransaction();
  try {
    q('SELECT id FROM projetos WHERE id=? FOR UPDATE',[$pid]);
    $state=cronograma_state($pid,true);
    if (!hash_equals(cronograma_hash($state),$revision)) json_error(409,'O cronograma ou calendário mudou após a prévia. Confira os dados e gere uma nova simulação.');
    $byId=[];foreach($state['atividades'] as $a)$byId[(int)$a['id']]=$a;
    $seen=[];$validated=[];
    foreach($changes as $change){
      if(!is_array($change))json_error(400,'Mudança inválida.');
      $id=(int)($change['id']??0);$a=$byId[$id]??null;
      if(!$a||isset($seen[$id]))json_error(400,'Demanda inválida ou repetida na simulação.');
      $seen[$id]=true;
      if((int)$a['bloqueada']===1||(float)$a['perc_realizado']>0||!empty($a['real_inicio'])||!empty($a['real_fim']))json_error(409,'A demanda já foi iniciada ou está bloqueada. Gere uma nova simulação.');
      $dates=[];
      foreach(['inicio','fim'] as $key){
        $value=$change[$key]??null;
        if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))json_error(400,'Data inválida.');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
        if(!$date||$date->format('Y-m-d')!==$value||(int)$date->format('Y')<1900||(int)$date->format('Y')>2200)json_error(400,'Data inválida.');
        $dates[$key]=$date;
      }
      if($dates['fim']<$dates['inicio']||$dates['inicio']->diff($dates['fim'])->days>3660)json_error(400,'Confira o período da demanda (máximo de 10 anos).');
      $validated[]=['id'=>$id,'inicio'=>$change['inicio'],'fim'=>$change['fim']];
    }
    // Backup compatível com a estrutura de versões do projeto.
    save_row('versoes',['projeto_id'=>$pid,'tipo'=>'backup','nome'=>'Antes da ressimulação · '.now(),'descricao'=>'Cópia automática das atividades e vínculos antes da alteração das datas planejadas.','ativa'=>0,'snapshot'=>json_encode(['atividades'=>cast_rows($state['atividades']),'dependencias'=>cast_rows($state['dependencias'])],JSON_UNESCAPED_UNICODE)]);
    foreach($validated as $change)q('UPDATE atividades SET inicio=?,fim=? WHERE id=? AND projeto_id=?',[$change['inicio'],$change['fim'],$change['id'],$pid]);
    $pdo->commit();
  } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
  json_out(['ok'=>true,'alteradas'=>count($validated)]);
}
