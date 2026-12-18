<?php
/* 4.4.112 · A aba Incorporadora (tabelas inc_*) vira uma obra comum do ObraOS ("Kimber Empreendimento").
   Roda o script database/08_incorporadora_para_obra.sql (escrito para MariaDB) numa base SQLite, por um tradutor de teste,
   e confere: obra criada, demandas/notificações/anexos/recorrências copiados, pontos reapontados, nada do ObraOS alterado,
   tabelas inc_* intactas, repetição sem efeito, travas (código ocupado, id repetido) e a leitura pelo próprio ObraOS.
   Executar: php tests/migracao-incorporadora-obra.test.php */
declare(strict_types=1);
$arq = sys_get_temp_dir() . '/gx-mig-inc-' . getmypid() . '.sqlite'; @unlink($arq);
final class Cfg { public static array $c = []; public static function get(string $k, $d = null) { return self::$c[$k] ?? $d; } }
Cfg::$c['db_dsn'] = 'sqlite:' . $arq;
final class Http { public static function erro(int $c, string $m): never { throw new RuntimeException($m, $c); } }
final class Auth { public static function ehAdmin(?array $u): bool { return !empty($u['admin']); } public static function ehGestao(?array $u): bool { return !empty($u['admin']) || !empty($u['gestao']); } }
final class ObraModulos { public static function permissoes(array $u): array { return []; }
    /** Como no sistema: administrador e escritório veem todas as obras ativas; os demais, só as liberadas. */
    public static function obrasVisiveis(array $u): array { $t = Db::all('SELECT codigo, nome FROM obra WHERE ativo=1 ORDER BY nome');
        return !empty($u['admin']) || !isset($u['obras']) ? $t : array_values(array_filter($t, fn($o) => in_array($o['codigo'], $u['obras'], true))); } }
final class Usuarios { private static array $l = ['alexandre', 'mayara', 'aline', 'deyvid'];
    public static function todosLogins(): array { return array_fill_keys(self::$l, true); } public static function loginsAtivos(): array { return array_fill_keys(self::$l, true); }
    public static function loginsGestao(): array { return ['alexandre']; } public static function mapaEquipe(): array { return []; } }
final class Notificador { public static function eventoDaChave(string $c): string { return 'outro'; } public static function deNotificacao(array $n, bool $c = false): int { return 0; } }
final class Auditoria { public static function registrar(...$a): void {} }
final class Cripto { public static function token(int $n): string { return bin2hex(random_bytes($n)); } }
final class Motor { public static function rodar(bool $f = false): int { return 0; } public static function nivelDe(?string $p): int { return 0; } }
function hoje_local(): string { return '2026-12-01'; }
function d_dias(?string $d): int { return $d ? (int)round((strtotime($d) - strtotime('2026-12-01')) / 86400) : 0; }
foreach (['Db', 'Sanitiza', 'LogAcoes', 'BaseDados', 'Estado'] as $l) require __DIR__ . "/../app/lib/$l.php";
require __DIR__ . '/fixtures/sql-mariadb-em-sqlite.php';
$SQL = __DIR__ . '/../database/08_incorporadora_para_obra.sql';

$ok = 0; $check = function (bool $c, string $m) use (&$ok) { if (!$c) { fwrite(STDERR, "FALHA: $m\n"); exit(1); } $ok++; };
$J = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

/** Base com o ObraOS (obra COO) e a Incorporadora (2 obras digitadas, 1 empresa) — o estado de antes da migração. */
$montar = function (PDO $pdo, bool $comRecorrenciaInc = true) use ($J): void {
    $rec = '(id TEXT PRIMARY KEY, obra TEXT NOT NULL, titulo TEXT NOT NULL, responsavel TEXT NOT NULL, solicitante TEXT NOT NULL, modelo TEXT NOT NULL, regra TEXT NOT NULL, descricao_regra TEXT NOT NULL, antecedencia INT NOT NULL DEFAULT 0, inicio TEXT NOT NULL, proximo TEXT, gerar_em TEXT, fim TEXT, max_vezes INT, geradas INT NOT NULL DEFAULT 0, ultima_demanda TEXT, ativa INT NOT NULL DEFAULT 1, situacao TEXT, criado_por TEXT NOT NULL, criado_em TEXT NOT NULL, atualizado_em TEXT NOT NULL, encerrada_por TEXT)';
    $dem = '(id TEXT PRIMARY KEY, cod TEXT NOT NULL, responsavel TEXT, solicitante TEXT, criado_por TEXT, obra TEXT, status TEXT NOT NULL, prazo TEXT, dados TEXT NOT NULL, versao INT NOT NULL DEFAULT 1, criado_em TEXT NOT NULL, atualizado_em TEXT NOT NULL, atualizado_por TEXT)';
    $not = '(id TEXT PRIMARY KEY, chave TEXT NOT NULL UNIQUE, tipo TEXT NOT NULL, texto TEXT NOT NULL, dem TEXT, nivel INT NOT NULL DEFAULT 0, q TEXT NOT NULL, para TEXT NOT NULL, criado_por TEXT, criado_em TEXT NOT NULL)';
    foreach (['CREATE TABLE app_meta(chave TEXT PRIMARY KEY, valor TEXT, atualizado_em TEXT)', 'CREATE TABLE usuario(id INTEGER, login TEXT, nome TEXT, lider_id INTEGER)',
        'CREATE TABLE obra (id INTEGER PRIMARY KEY AUTOINCREMENT, codigo TEXT NOT NULL UNIQUE, nome TEXT NOT NULL, cidade TEXT, uf TEXT, tipo TEXT NOT NULL DEFAULT \'obra\', ativo INT NOT NULL DEFAULT 1, criado_em TEXT)',
        "CREATE TABLE demanda $dem", "CREATE TABLE inc_demanda $dem", "CREATE TABLE notificacao $not", "CREATE TABLE inc_notificacao $not",
        'CREATE TABLE notificacao_lida (notif_id TEXT NOT NULL, login TEXT NOT NULL, lida_em TEXT NOT NULL, PRIMARY KEY(notif_id, login))',
        'CREATE TABLE inc_notificacao_lida (notif_id TEXT NOT NULL, login TEXT NOT NULL, lida_em TEXT NOT NULL, PRIMARY KEY(notif_id, login))',
        'CREATE TABLE evento_ponto(id INTEGER PRIMARY KEY, u TEXT, tipo TEXT, pts INT, dem TEXT, q TEXT, criado_por TEXT, criado_em TEXT)',
        'CREATE TABLE gx_projects (id TEXT PRIMARY KEY, company_id TEXT, code TEXT NOT NULL, name TEXT NOT NULL, city TEXT, state TEXT, status TEXT NOT NULL DEFAULT \'Planejamento\', calendar TEXT NOT NULL DEFAULT \'5\', created_at TEXT NOT NULL, updated_at TEXT NOT NULL, deleted_at TEXT)',
        'CREATE TABLE gx_project_links (project_id TEXT NOT NULL, obra_codigo TEXT NOT NULL)',
        'CREATE TABLE gx_manage_files (id TEXT PRIMARY KEY, project_id TEXT NOT NULL, record_id TEXT, name TEXT NOT NULL, mime TEXT NOT NULL, size INT NOT NULL, sha256 TEXT NOT NULL, created_by TEXT NOT NULL, created_at TEXT NOT NULL)',
        'CREATE TABLE gx_file_refs (file_id TEXT PRIMARY KEY, kind TEXT NOT NULL, ref TEXT NOT NULL)',
        'CREATE TABLE inc_anexo (id TEXT PRIMARY KEY, demanda_id TEXT NOT NULL, name TEXT NOT NULL, mime TEXT NOT NULL, size INT NOT NULL, sha256 TEXT NOT NULL, created_by TEXT NOT NULL, created_at TEXT NOT NULL)',
        'CREATE TABLE inc_empresa (id INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT NOT NULL, chave TEXT NOT NULL, cnpj TEXT, obs TEXT, ativa INT NOT NULL DEFAULT 1, criado_por TEXT, criado_em TEXT)',
        'CREATE TABLE inc_obra (id INTEGER PRIMARY KEY AUTOINCREMENT, codigo TEXT NOT NULL UNIQUE, nome TEXT NOT NULL, chave TEXT NOT NULL, empresa_id INT NOT NULL DEFAULT 0, ativa INT NOT NULL DEFAULT 1, criado_por TEXT, criado_em TEXT)',
        "CREATE TABLE demanda_recorrencia $rec",
        "INSERT INTO usuario VALUES (1,'alexandre','Alexandre',NULL),(2,'mayara','Mayara',NULL),(3,'aline','Aline',NULL),(4,'deyvid','Deyvid',NULL)",
        "INSERT INTO app_meta VALUES ('versao','50','2026-11-30 10:00:00'),('seq','8002','2026-11-30 10:00:00'),('inc_versao','7','2026-11-30 10:00:00'),('inc_seq','1003','2026-11-30 10:00:00')",
        "INSERT INTO obra (codigo,nome,cidade,uf,tipo,ativo,criado_em) VALUES ('COO','Coopertrax','Xaxim','SC','obra',1,'2026-10-08 17:38:41')",
        "INSERT INTO gx_projects (id,code,name,created_at,updated_at) VALUES ('aaaabbbbccccddddeeeeffff00001111','COO','Coopertrax','2026-10-09 11:00:00','2026-10-09 11:00:00')",
        "INSERT INTO gx_project_links VALUES ('aaaabbbbccccddddeeeeffff00001111','COO')",
        "INSERT INTO inc_empresa (id,nome,chave,cnpj,ativa,criado_por,criado_em) VALUES (1,'Kimber Incorporadora Ltda','kimber incorporadora ltda','04389769000102',1,'mayara','2026-11-12 12:45:47')",
        "INSERT INTO inc_obra (codigo,nome,chave,empresa_id,ativa,criado_por,criado_em) VALUES ('E1','Residencial Flor','residencial flor',1,1,'alexandre','2026-11-12 13:22:24'),('E2','Escritorio','escritorio',0,1,'alexandre','2026-11-12 20:03:41')",
        "INSERT INTO evento_ponto (u,tipo,pts,dem,q,criado_por,criado_em) VALUES ('deyvid','prazo',10,'d8001','2026-11-20','alexandre','2026-11-20 12:00:00'),('mayara','incorporadora',3,'inc:d1001','2026-11-12','alexandre','2026-11-12 14:25:18'),('aline','aceite',3,'inc:d1002','2026-11-26','aline','2026-11-26 09:00:00'),('aline','check',1,'inc:d1004','2026-11-13','aline','2026-11-13 09:00:00')",
        "INSERT INTO notificacao VALUES ('n8001','d8001:nova','aceite','<b>Nova demanda para você:</b> Laje','d8001',0,'2026-11-18','[\"deyvid\"]','alexandre','2026-11-18 10:00:00')",
        "INSERT INTO notificacao_lida VALUES ('n8001','deyvid','2026-11-18 11:00:00')",
        "INSERT INTO inc_notificacao VALUES ('n1001','d1001:nova','aceite','<b>Nova demanda para você:</b> Aprovar projeto · Residencial Flor','d1001',0,'2026-11-12','[\"mayara\"]','alexandre','2026-11-12 13:22:24'),('n1002','d1002:nova','aceite','<b>Nova demanda para você:</b> Cotar esquadrias','d1002',0,'2026-11-26','[\"aline\"]','aline','2026-11-26 08:00:00'),('n1003','d1003:n3','esc','<b>Atrasada (D+1) — líder acionado:</b> Renovar alvará','d1003',3,'2026-11-28','[\"alexandre\"]','sistema','2026-11-28 17:50:34')",
        "INSERT INTO inc_notificacao_lida VALUES ('n1001','mayara','2026-11-12 14:00:00'),('n1003','alexandre','2026-11-29 08:00:00')",
        "INSERT INTO inc_anexo VALUES ('0000000000000000000000000000a001','d1001','planta \"R00\".pdf','application/pdf',308366,'" . str_repeat('a', 64) . "','alexandre','2026-11-12 18:46:44'),('0000000000000000000000000000a002','d1001','memorial.zip','application/zip',1024,'" . str_repeat('b', 64) . "','mayara','2026-11-13 09:00:00'),('0000000000000000000000000000a003','d1099','de-demanda-excluida.pdf','application/pdf',10,'" . str_repeat('c', 64) . "','aline','2026-11-13 09:00:00')",
    ] as $s) $pdo->exec($s);
    $ins = fn(string $t) => $pdo->prepare("INSERT INTO $t (id, cod, responsavel, solicitante, criado_por, obra, status, prazo, dados, versao, criado_em, atualizado_em, atualizado_por) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $d = fn(string $id, string $cod, string $obra, string $resp, string $sol, string $st, string $titulo, array $extra = []) => [$id, $cod, $resp, $sol, $sol, $obra, $st, '2026-12-05',
        $J($extra + ['id' => $id, 'cod' => $cod, 'titulo' => $titulo, 'descricao' => 'Linha 1' . "\n" . 'Linha 2 — "aspas" e \\barra', 'responsavel' => $resp, 'solicitante' => $sol, 'obra' => $obra, 'prioridade' => 'Média', 'categoria' => 'Campo',
            'prazo' => '2026-12-05', 'status' => $st, 'origem' => 'Reunião de segunda', 'aceite' => $st !== 'aberta', 'criadaEm' => '2026-11-12', 'concluidaEm' => $st === 'concluida' ? '2026-11-12' : null, 'entregueEm' => null, 'bloqueio' => null,
            'checklist' => [['t' => 'Baixar arquivos', 'ok' => true], ['t' => 'Enviar ao servidor', 'ok' => false]], 'escNivel' => 0, 'coments' => [['u' => $sol, 't' => 'Atenção à revisão ç ã õ', 'q' => '2026-11-12']],
            'hist' => [['t' => 'Criada por ' . $sol, 'q' => '2026-11-12'], ['t' => 'Aceite confirmado', 'q' => '2026-11-12']]]), 3, '2026-11-12 13:22:24', '2026-11-26 17:50:34', $resp];
    $ins('demanda')->execute($d('d8001', 'COO-8001', 'COO', 'deyvid', 'alexandre', 'andamento', 'Laje do 2º pavimento'));
    $ins('demanda')->execute($d('d8002', 'COO-8002', 'COO', 'deyvid', 'deyvid', 'aberta', 'Conferir fôrmas'));
    $ins('inc_demanda')->execute($d('d1001', 'E1-1001', 'E1', 'mayara', 'alexandre', 'concluida', 'Aprovar projeto legal — "Torre A"', ['concluidaPor' => 'mayara']));
    $ins('inc_demanda')->execute($d('d1002', 'E1-1002', 'E1', 'aline', 'aline', 'aberta', 'Cotar esquadrias'));
    $ins('inc_demanda')->execute($d('d1003', 'E2-1003', 'E2', 'alexandre', 'alexandre', 'bloqueada', 'Renovar alvará', ['bloqueio' => ['quem' => 'Prefeitura', 'prometido' => '2026-12-03', 'cobranca' => '2026-12-02', 'dono' => 'alexandre']]));
    $modelo = ['titulo' => 'Conferir contas a pagar', 'descricao' => '', 'responsavel' => 'aline', 'obra' => 'E1', 'prioridade' => 'Média', 'categoria' => 'Financeiro'];
    $linha = ['r-Kim00000001', 'E1', 'Conferir contas a pagar', 'aline', 'alexandre', $J($modelo), '{"tipo":"semanal","dias":[1]}', 'Toda segunda-feira', 0, '2026-11-16', '2026-12-07', '2026-12-07', null, null, 3, 'd1002', 1, null, 'alexandre', '2026-11-12 13:00:00', '2026-11-30 06:00:00', null];
    if ($comRecorrenciaInc) { $pdo->exec("CREATE TABLE inc_demanda_recorrencia $rec"); $pdo->prepare('INSERT INTO inc_demanda_recorrencia VALUES (' . implode(',', array_fill(0, 22, '?')) . ')')->execute($linha); }
};
$foto = fn(PDO $pdo, array $tabelas) => md5(json_encode(array_map(fn($t) => $pdo->query("SELECT * FROM $t ORDER BY 1")->fetchAll(PDO::FETCH_ASSOC), $tabelas)));
$INC = ['inc_demanda', 'inc_notificacao', 'inc_notificacao_lida', 'inc_anexo', 'inc_empresa', 'inc_obra', 'inc_demanda_recorrencia'];
$v = fn(PDO $pdo, string $sql) => $pdo->query($sql)->fetchColumn();

// ====================================================================== 1) migração normal
$pdo = Db::pdo(); Db::$driver = 'sqlite';
$montar($pdo);
$antesInc = $foto($pdo, $INC); $antesObraos = $foto($pdo, ['notificacao_lida']); $demCoo = $pdo->query("SELECT * FROM demanda ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$pontosAntes = $pdo->query('SELECT u, SUM(pts) p FROM evento_ponto GROUP BY u ORDER BY u')->fetchAll(PDO::FETCH_KEY_PAIR);
// 4.4.113: diagnóstico (somente leitura) antes da migração
$diag = function (PDO $pdo): SqlMariaEmSqlite {
    $pdo->sqliteCreateFunction('DATABASE', fn() => 'gx', 0);
    $pdo->sqliteCreateFunction('VERSION', fn() => '11.8.3-MariaDB-teste', 0);
    $pdo->exec("ATTACH DATABASE ':memory:' AS information_schema");
    $pdo->exec('CREATE TABLE information_schema.TABLES (TABLE_SCHEMA TEXT, TABLE_NAME TEXT)');
    $pdo->exec("INSERT INTO information_schema.TABLES SELECT 'gx', name FROM main.sqlite_master WHERE type='table'");
    $x = new SqlMariaEmSqlite($pdo); $x->executarArquivo(__DIR__ . '/../database/08a_incorporadora_diagnostico.sql');
    $pdo->exec('DETACH DATABASE information_schema');
    return $x;
};
$TUDO0 = ['demanda', 'notificacao', 'notificacao_lida', 'evento_ponto', 'gx_manage_files', 'gx_file_refs', 'demanda_recorrencia', 'obra', 'gx_projects', 'gx_project_links', 'app_meta'];
$a0 = $foto($pdo, array_merge($TUDO0, $INC));
$dg = $diag($pdo);
$tab = array_column($dg->consultas[0], 'situacao', 'tabela');
$itens = array_column($dg->consultas[1], null, 'item');
$check(count($tab) === 18 && !in_array('FALTA', $tab, true), 'diagnóstico: as 18 tabelas que a migração usa existem');
$check((int)$itens['Demandas da Incorporadora']['valor'] === 3 && $itens['Migração já executada?']['situacao'] === 'ok' && !in_array('TRAVA', array_column($dg->consultas[1], 'situacao'), true)
    && $itens['Obra com o nome Kimber Empreendimento']['valor'] === 'não existe — será criada' && str_starts_with((string)$itens['Pontos lançados na Incorporadora']['valor'], '3 lançamentos · 7 pts') && (int)$itens['Anexos da Incorporadora']['valor'] === 2, 'diagnóstico: contagens e nenhuma trava');
$check($foto($pdo, array_merge($TUDO0, $INC)) === $a0, 'diagnóstico não grava nada');
$m = new SqlMariaEmSqlite($pdo, '2026-12-01 13:00:00'); $m->executarArquivo($SQL);
$r = $m->ultimaConsulta[0] ?? [];
$check(str_starts_with((string)($r['resultado'] ?? ''), 'MIGRAÇÃO CONCLUÍDA') && str_contains($r['resultado'], 'Kimber Empreendimento (KIM)'), 'resultado informa a migração concluída: ' . ($r['resultado'] ?? ''));
$check((int)$r['demandas_incorporadora'] === 3 && (int)$r['demandas_na_obra'] === 3 && (int)$r['anexos_na_obra'] === 2 && (int)$r['notificacoes_na_obra'] === 3 && (int)$r['recorrencias_na_obra'] === 1 && (int)$r['pontos_ainda_com_referencia_antiga'] === 0, 'contagens do resultado: ' . $J($r));

$o = $pdo->query("SELECT * FROM obra WHERE codigo='KIM'")->fetch(PDO::FETCH_ASSOC);
$check($o && $o['nome'] === 'Kimber Empreendimento' && (int)$o['ativo'] === 1 && $o['tipo'] === 'obra' && $o['criado_em'] === '2026-12-01 13:00:00', 'obra Kimber Empreendimento (KIM) criada e ativa');
$pid = md5('gestrix:obra:KIM');
$check($v($pdo, "SELECT project_id FROM gx_project_links WHERE obra_codigo='KIM'") === $pid && $v($pdo, "SELECT name FROM gx_projects WHERE id='$pid'") === 'Kimber Empreendimento' && (int)$v($pdo, 'SELECT COUNT(*) FROM gx_project_links') === 2, 'projeto interno da obra criado (liga os anexos à obra)');

$d1 = $pdo->query("SELECT * FROM demanda WHERE id='d1001'")->fetch(PDO::FETCH_ASSOC); $j1 = json_decode($d1['dados'], true);
$i1 = json_decode((string)$v($pdo, "SELECT dados FROM inc_demanda WHERE id='d1001'"), true);
$check($d1['cod'] === 'KIM-1001' && $d1['obra'] === 'KIM' && $d1['status'] === 'concluida' && $d1['responsavel'] === 'mayara' && $d1['solicitante'] === 'alexandre' && $d1['criado_em'] === '2026-11-12 13:22:24' && (int)$d1['versao'] === 4, 'demanda d1001: mesmo id, código KIM-1001, obra KIM, datas e pessoas preservadas');
$check($j1['id'] === 'd1001' && $j1['cod'] === 'KIM-1001' && $j1['obra'] === 'KIM', 'dados da demanda: id mantido, cod e obra novos');
$h = array_pop($j1['hist']);
$check($h === ['t' => 'Migrada da aba Incorporadora (era E1-1001 · obra Residencial Flor · empresa Kimber Incorporadora Ltda)', 'q' => '2026-12-01'], 'histórico ganha a linha da migração com o código, a obra e a empresa antigos: ' . $J($h));
$check(array_diff_key($j1, ['cod' => 1, 'obra' => 1]) === array_diff_key($i1, ['cod' => 1, 'obra' => 1]) && array_keys($j1) === array_keys($i1), 'todo o resto da demanda igual ao original (título com aspas, descrição com quebra de linha, checklist, comentários, histórico)');
$j3 = json_decode((string)$v($pdo, "SELECT dados FROM demanda WHERE id='d1003'"), true);
$check($j3['cod'] === 'KIM-1003' && $j3['bloqueio']['quem'] === 'Prefeitura' && end($j3['hist'])['t'] === 'Migrada da aba Incorporadora (era E2-1003 · obra Escritorio · empresa sem empresa)', 'obra sem empresa e bloqueio preservado');
$check($pdo->query("SELECT * FROM demanda WHERE obra='COO' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) === $demCoo && (int)$v($pdo, 'SELECT COUNT(*) FROM demanda') === 5, 'demandas que já eram do ObraOS não mudam (5 no total)');

$check((int)$v($pdo, 'SELECT COUNT(*) FROM notificacao') === 4 && $v($pdo, "SELECT texto FROM notificacao WHERE id='n1003'") === '<b>Atrasada (D+1) — líder acionado:</b> Renovar alvará' && (int)$v($pdo, "SELECT nivel FROM notificacao WHERE id='n1003'") === 3, 'notificações copiadas com texto e nível');
$check($pdo->query('SELECT notif_id, login FROM notificacao_lida ORDER BY 1,2')->fetchAll(PDO::FETCH_NUM) === [['n1001', 'mayara'], ['n1003', 'alexandre'], ['n8001', 'deyvid']], 'leituras copiadas (quem já leu continua com lido)');
$fs = $pdo->query('SELECT f.id, f.project_id, f.record_id, f.name, f.size, f.created_by, r.kind, r.ref FROM gx_manage_files f JOIN gx_file_refs r ON r.file_id=f.id ORDER BY f.id')->fetchAll(PDO::FETCH_ASSOC);
$check(count($fs) === 2 && $fs[0] === ['id' => '0000000000000000000000000000a001', 'project_id' => $pid, 'record_id' => null, 'name' => 'planta "R00".pdf', 'size' => 308366, 'created_by' => 'alexandre', 'kind' => 'demanda', 'ref' => 'd1001'], 'anexos ligados à demanda migrada, na obra nova (mesmo id = mesmo arquivo no servidor); anexo de demanda excluída fica de fora');
$rc = $pdo->query("SELECT * FROM demanda_recorrencia WHERE id='r-Kim00000001'")->fetch(PDO::FETCH_ASSOC);
$check($rc && $rc['obra'] === 'KIM' && json_decode($rc['modelo'], true)['obra'] === 'KIM' && json_decode($rc['modelo'], true)['titulo'] === 'Conferir contas a pagar' && (int)$rc['geradas'] === 3 && $rc['ultima_demanda'] === 'd1002' && $rc['proximo'] === '2026-12-07', 'recorrência copiada para a obra, continua de onde parou');
$check($pdo->query('SELECT dem FROM evento_ponto ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === ['d8001', 'd1001', 'd1002', 'd1004'] && $pdo->query('SELECT u, SUM(pts) p FROM evento_ponto GROUP BY u ORDER BY u')->fetchAll(PDO::FETCH_KEY_PAIR) === $pontosAntes, 'pontos: referência "inc:" trocada pelo id da demanda; total por pessoa igual');
$check($v($pdo, "SELECT valor FROM app_meta WHERE chave='versao'") == 51 && $v($pdo, "SELECT valor FROM app_meta WHERE chave='inc_migrada_para_obra'") === 'KIM', 'versão do estado sobe (telas abertas recarregam) e a migração fica marcada');
$check($foto($pdo, $INC) === $antesInc, 'tabelas inc_* intactas (cópia de segurança)');

// ---------------------------------------------------------------------- o ObraOS lê as demandas migradas
$adm = ['id' => 1, 'login' => 'alexandre', 'admin' => 1]; $may = ['id' => 2, 'login' => 'mayara']; $ali = ['id' => 3, 'login' => 'aline', 'obras' => ['COO']];
$ids = fn(array $u) => array_column(Estado::montar($u)['dem'], 'id');
$todas = $ids($adm); sort($todas);
$check($todas === ['d1001', 'd1002', 'd1003', 'd8001', 'd8002'], 'administrador vê as 5 demandas: ' . implode(',', $todas));
$check($ids($may) === ['d1001'], 'quem vê a obra enxerga as suas demandas migradas (responsável): ' . implode(',', $ids($may)));
$check($ids($ali) === [], 'quem não tem a obra Kimber liberada não vê as demandas dela (regra comum do ObraOS)');
$est = Estado::montar($adm);
$check(count(array_filter($est['notifs'], fn($n) => in_array($n['dem'], ['d1001', 'd1002', 'd1003'], true))) === 3 && array_sum(array_column($est['eventos'], 'pts')) === 17, 'estado do ObraOS traz as notificações migradas e o mesmo total de pontos');
$pontuar = new ReflectionMethod('Estado', 'pontuar');
$dm = json_decode($d1['dados'], true);
$pontuar->invoke(null, ['status' => 'andamento'] + $dm, $dm, 'mayara', '2026-12-01');
$check($pdo->query("SELECT tipo FROM evento_ponto WHERE dem='d1001' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) === ['incorporadora'], 'reabrir e concluir a demanda migrada não pontua a conclusão de novo');

// ====================================================================== 2) executar de novo não faz nada
$antes = $foto($pdo, ['demanda', 'notificacao', 'notificacao_lida', 'evento_ponto', 'gx_manage_files', 'gx_file_refs', 'demanda_recorrencia', 'obra', 'gx_projects', 'gx_project_links', 'app_meta']);
$m2 = new SqlMariaEmSqlite($pdo, '2026-12-02 09:00:00'); $m2->executarArquivo($SQL);
$check($m2->ultimaConsulta[0]['resultado'] === 'NADA FEITO: a migração já tinha sido executada' && $foto($pdo, ['demanda', 'notificacao', 'notificacao_lida', 'evento_ponto', 'gx_manage_files', 'gx_file_refs', 'demanda_recorrencia', 'obra', 'gx_projects', 'gx_project_links', 'app_meta']) === $antes, 'segunda execução: nada muda e o resultado avisa');

// ====================================================================== 3) travas e variações (bases separadas)
$nova = function (bool $rec = true) use ($montar): PDO { $p = new PDO('sqlite::memory:'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $montar($p, $rec); return $p; };
$TUDO = ['demanda', 'notificacao', 'notificacao_lida', 'evento_ponto', 'gx_manage_files', 'gx_file_refs', 'demanda_recorrencia', 'obra', 'gx_projects', 'gx_project_links', 'app_meta'];

$p = $nova(); $p->exec("INSERT INTO obra (codigo,nome,ativo) VALUES ('KIM','Kimberly Clark',1)"); $a = $foto($p, $TUDO);
$x = new SqlMariaEmSqlite($p); $x->executarArquivo($SQL);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'NADA FEITO: o código KIM já é de outra obra') && $foto($p, $TUDO) === $a, 'código KIM já usado por outra obra: nada é gravado e o resultado explica');

$p = $nova(); $p->exec("INSERT INTO demanda (id,cod,obra,status,dados,criado_em,atualizado_em) VALUES ('d1002','COO-1002','COO','aberta','{}','2026-01-01 00:00:00','2026-01-01 00:00:00')"); $a = $foto($p, $TUDO);
$x = new SqlMariaEmSqlite($p); $x->executarArquivo($SQL);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'NADA FEITO: 1 demanda(s) da Incorporadora têm o mesmo id') && $foto($p, $TUDO) === $a, 'id de demanda repetido no ObraOS: nada é gravado e o resultado explica');

$p = $nova(); $p->exec("UPDATE inc_demanda SET dados='{quebrado' WHERE id='d1002'"); $a = $foto($p, $TUDO);
$x = new SqlMariaEmSqlite($p); $x->executarArquivo($SQL);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'NADA FEITO: 1 demanda(s) da Incorporadora com dados inválidos') && $foto($p, $TUDO) === $a, 'demanda com dados inválidos: nada é gravado');

$p = $nova(); $p->exec("INSERT INTO obra (codigo,nome,cidade,uf,ativo) VALUES ('KEMP','Kimber Empreendimento','Chapecó','SC',0)"); $p->exec("INSERT INTO gx_projects (id,code,name,created_at,updated_at) VALUES ('11112222333344445555666677778888','KEMP','Kimber Empreendimento','2026-11-30 00:00:00','2026-11-30 00:00:00')"); $p->exec("INSERT INTO gx_project_links VALUES ('11112222333344445555666677778888','KEMP')");
$x = new SqlMariaEmSqlite($p); $x->executarArquivo($SQL);
$check(str_contains($x->ultimaConsulta[0]['resultado'], '(KEMP)') && (int)$v($p, "SELECT COUNT(*) FROM obra WHERE nome='Kimber Empreendimento'") === 1 && (int)$v($p, "SELECT ativo FROM obra WHERE codigo='KEMP'") === 1 && $v($p, "SELECT cidade FROM obra WHERE codigo='KEMP'") === 'Chapecó'
    && $v($p, "SELECT cod FROM demanda WHERE id='d1001'") === 'KEMP-1001' && $v($p, "SELECT project_id FROM gx_manage_files WHERE id='0000000000000000000000000000a001'") === '11112222333344445555666677778888' && (int)$v($p, 'SELECT COUNT(*) FROM gx_projects') === 2,
    'obra "Kimber Empreendimento" já cadastrada (outro código, inativa): usa a obra existente, reativa e não cria outra');

$p = $nova(false);
$x = new SqlMariaEmSqlite($p); $x->executarArquivo($SQL);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'MIGRAÇÃO CONCLUÍDA') && (int)$v($p, 'SELECT COUNT(*) FROM demanda_recorrencia') === 0 && (int)$v($p, "SELECT COUNT(*) FROM demanda WHERE obra='KIM'") === 3, 'instalação sem a tabela de recorrências da Incorporadora: migra sem erro');

$p = $nova(); $p->exec('DELETE FROM inc_demanda'); $p->exec('DELETE FROM inc_notificacao'); $p->exec('DELETE FROM inc_notificacao_lida'); $p->exec('DELETE FROM inc_anexo'); $p->exec('DELETE FROM inc_demanda_recorrencia');
$x = new SqlMariaEmSqlite($p); $x->executarArquivo($SQL);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'MIGRAÇÃO CONCLUÍDA') && (int)$v($p, "SELECT COUNT(*) FROM obra WHERE codigo='KIM'") === 1 && (int)$v($p, 'SELECT COUNT(*) FROM demanda') === 2, 'Incorporadora vazia: só cria a obra');

// ====================================================================== 4) 4.4.113: diagnóstico com tabela faltando e desfazer
$p = $nova(); $p->exec('DROP TABLE gx_file_refs'); $p->exec("UPDATE inc_demanda SET dados='{quebrado' WHERE id='d1002'");
$dg = $diag($p);
$check(array_column($dg->consultas[0], 'situacao', 'tabela')['gx_file_refs'] === 'FALTA' && array_column($dg->consultas[1], 'situacao', 'item')['Demandas com dados inválidos (JSON)'] === 'TRAVA', 'diagnóstico aponta tabela faltando e a trava de JSON inválido');

$DESF = __DIR__ . '/../database/08b_incorporadora_desfazer.sql';
$SEM = ['demanda', 'notificacao', 'notificacao_lida', 'evento_ponto', 'gx_manage_files', 'gx_file_refs', 'demanda_recorrencia'];
$p = $nova(); $antesDesf = $foto($p, array_merge($SEM, $INC));
$x = new SqlMariaEmSqlite($p); $x->executarArquivo($DESF);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'NADA FEITO: a migração não está registrada') && $foto($p, array_merge($SEM, $INC)) === $antesDesf, 'desfazer sem migração: nada é feito');
(new SqlMariaEmSqlite($p, '2026-12-01 13:00:00'))->executarArquivo($SQL);
$x = new SqlMariaEmSqlite($p, '2026-12-01 13:05:00'); $x->executarArquivo($DESF);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'DESFEITO') && (int)$x->ultimaConsulta[0]['demandas_migradas_ainda_no_obraos'] === 0 && (int)$x->ultimaConsulta[0]['pontos_com_referencia_inc'] === 3, 'desfazer logo após a migração: resultado e pontos de volta com "inc:"');
$check($foto($p, array_merge($SEM, $INC)) === $antesDesf && $v($p, "SELECT COUNT(*) FROM app_meta WHERE chave='inc_migrada_para_obra'") == 0, 'desfazer volta demandas, notificações, leituras, anexos, recorrências e pontos ao estado de antes; inc_* intactas');
$x = new SqlMariaEmSqlite($p, '2026-12-01 13:10:00'); $x->executarArquivo($SQL);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'MIGRAÇÃO CONCLUÍDA') && (int)$x->ultimaConsulta[0]['demandas_na_obra'] === 3, 'depois de desfazer, a migração pode ser executada de novo');
$p->exec("UPDATE demanda SET atualizado_em='2026-12-01 14:00:00', status='concluida' WHERE id='d1002'"); $a = $foto($p, $SEM);
$x = new SqlMariaEmSqlite($p); $x->executarArquivo($DESF);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'NADA FEITO: 1 demanda(s) migrada(s) já foram alteradas') && $foto($p, $SEM) === $a, 'demanda alterada depois da migração trava o desfazer');
$x = new SqlMariaEmSqlite($p); $x->executar(str_replace('SET @forcar := 0;', 'SET @forcar := 1;', (string)file_get_contents($DESF)));
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'DESFEITO') && (int)$v($p, "SELECT COUNT(*) FROM demanda WHERE obra='KIM'") === 0, '@forcar = 1 desfaz mesmo assim');

$p = $nova(); (new SqlMariaEmSqlite($p, '2026-12-01 13:00:00'))->executarArquivo($SQL); $p->exec("DELETE FROM app_meta WHERE chave='inc_migrada_pontos'");
$x = new SqlMariaEmSqlite($p, '2026-12-01 13:05:00'); $x->executarArquivo($DESF);
$check(str_starts_with($x->ultimaConsulta[0]['resultado'], 'DESFEITO') && $p->query('SELECT dem FROM evento_ponto ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === ['d8001', 'inc:d1001', 'inc:d1002', 'd1004'], 'migração feita pelo 08 da 4.4.112 (sem a lista de pontos): desfaz pelos ids das demandas');

// o servidor não tem mais nenhum caminho para a base antiga
$check(!class_exists('Incorporadora', false) && !file_exists(__DIR__ . '/../app/lib/Incorporadora.php') && !file_exists(__DIR__ . '/../app/rotas/api/incorporadora.php') && !file_exists(__DIR__ . '/../js/incorporadora.js')
    && !preg_match("/'inc_\w+'\s*=>/", (string)file_get_contents(__DIR__ . '/../api/index.php')) && !str_contains((string)file_get_contents(__DIR__ . '/../management-api.php'), 'inc_')
    && !str_contains((string)file_get_contents(__DIR__ . '/../assets/suite-menu.js'), 'ncorporadora') && !str_contains((string)file_get_contents(__DIR__ . '/../assets/module-routes.json'), 'ncorporadora')
    && !str_contains((string)file_get_contents(__DIR__ . '/../operacao.html'), 'ncorporadora'), 'menu, rotas, biblioteca e script da Incorporadora removidos');

@unlink($arq);
echo "OK — $ok verificações\n";
