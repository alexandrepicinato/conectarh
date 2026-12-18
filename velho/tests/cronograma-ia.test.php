<?php
/* 4.4.88 · Cronograma do Obra Ritmo › Análise com IA: contexto compacto, apelidos, validação das propostas,
   gravação no banco, reaproveitamento sem custo, limite diário, prazo, permissão e somente leitura.
   Executar: php tests/cronograma-ia.test.php */
declare(strict_types=1);
final class Db {
    public static PDO $pdo; public static string $driver = 'sqlite';
    public static function pdo(): PDO { return self::$pdo; }
    public static function q(string $s, array $p = []): PDOStatement { $st = self::$pdo->prepare($s); $st->execute($p); return $st; }
    public static function exec(string $s, array $p = []): int { return self::q($s, $p)->rowCount(); }
    public static function one(string $s, array $p = []): ?array { return self::q($s, $p)->fetch() ?: null; }
    public static function all(string $s, array $p = []): array { return self::q($s, $p)->fetchAll(); }
    public static function val(string $s, array $p = []): mixed { return self::q($s, $p)->fetchColumn(); }
    public static function id(): int { return (int)self::$pdo->lastInsertId(); }
    public static function agora(int $s = 0): string { return '2026-11-18 14:00:' . str_pad((string)(++$GLOBALS['seg'] % 60), 2, '0', STR_PAD_LEFT); }
}
$GLOBALS['seg'] = 0;
final class Http { public static function erro(int $c, string $m): never { throw new RuntimeException($m, $c); } }
final class Auth { public static function ehAdmin(?array $u): bool { return !empty($u['admin']); } }
final class ObraModulos {
    public static array $obras = ['TESTE'];
    public static function exigir(array $u, string $m): void { if (empty($u['admin']) && empty($u['planejamento'])) Http::erro(403, 'Seu perfil não possui acesso a este módulo da obra.'); }
    public static function exigirObra(array $u, string $c): void { if (empty($u['admin']) && !in_array($c, self::$obras, true)) Http::erro(403, 'Sem acesso à obra.'); }
}
final class Cfg { public static array $c = ['openai_api_key' => 'sk-teste']; public static function get(string $k, $d = null) { return self::$c[$k] ?? $d; } }
final class Config { public static function get(string $k): string { return ''; } }
final class HttpCliente {
    public static array $chamadas = []; public static array $resp = [];
    public static function requisitar(string $m, string $url, array $h, ?string $corpo, int $t = 15, int $l = 4000): array { self::$chamadas[] = json_decode((string)$corpo, true); return array_shift(self::$resp); }
}
function hoje_local(): string { return '2026-11-18'; }
final class GuiaExecucaoIA { public static function liberarBanco(): void {} }
foreach (['IaProvedor', 'CronogramaIA'] as $l) require __DIR__ . "/../app/lib/$l.php";

Db::$pdo = new PDO('sqlite::memory:');
Db::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Db::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
foreach (['CREATE TABLE gx_suite_projects(code TEXT, rhythm_id TEXT)', 'CREATE TABLE projects(id TEXT, name TEXT, payload TEXT)',
    'CREATE TABLE records(id TEXT, project_id TEXT, collection TEXT, sort_order INT, payload TEXT)', 'CREATE TABLE snapshots(id TEXT, project_id TEXT, kind TEXT, payload TEXT, created_at TEXT)'] as $s) Db::$pdo->exec($s);
$PID = 'proj-0000-1111-2222';
Db::exec('INSERT INTO gx_suite_projects VALUES (?,?)', ['TESTE', $PID]);
Db::exec('INSERT INTO projects VALUES (?,?,?)', [$PID, 'Galpão Frigorífico', json_encode(['active_baseline_id' => 'b1', 'calendar' => ['workdays' => [1, 2, 3, 4, 5]]])]);
$ativ = [
    ['id' => 'uuid-estrutura', 'name' => 'Estrutura', 'location_id' => 'l1', 'start' => '2026-11-10', 'end' => '2026-12-10', 'duration' => 22, 'progress' => 30, 'slack' => 0, 'critical' => true],
    ['id' => 'uuid-alvenaria', 'name' => 'Alvenaria', 'location_id' => 'l1', 'start' => '2026-12-11', 'end' => '2027-01-04', 'duration' => 15, 'progress' => 0, 'slack' => 0, 'critical' => true, 'responsible' => 'Girlei'],
    ['id' => 'uuid-pintura', 'name' => 'Pintura', 'location_id' => 'l1', 'start' => '2026-12-01', 'end' => '2026-12-20', 'duration' => 14, 'progress' => 0, 'slack' => 10, 'critical' => false],
    ['id' => 'uuid-fundacao', 'name' => 'Fundação', 'location_id' => 'l1', 'start' => '2026-10-01', 'end' => '2026-11-05', 'duration' => 25, 'progress' => 100, 'slack' => 0, 'critical' => false],
];
foreach ($ativ as $i => $a) Db::exec('INSERT INTO records VALUES (?,?,?,?,?)', [$a['id'], $PID, 'activities', $i, json_encode($a)]);
Db::exec('INSERT INTO records VALUES (?,?,?,?,?)', ['d1', $PID, 'dependencies', 0, json_encode(['id' => 'd1', 'from' => 'uuid-estrutura', 'to' => 'uuid-alvenaria', 'type' => 'FS', 'lag' => 0])]);
Db::exec('INSERT INTO records VALUES (?,?,?,?,?)', ['l1', $PID, 'locations', 0, json_encode(['id' => 'l1', 'name' => 'Pavimento 01'])]);
Db::exec('INSERT INTO snapshots VALUES (?,?,?,?,?)', ['b1', $PID, 'baseline', json_encode(['activities' => [['end' => '2026-12-20'], ['end' => '2026-12-15']]]), '2026-10-01']);
$antes = json_encode(Db::all('SELECT * FROM records ORDER BY id'));

$ok = 0;
$check = function (bool $c, string $m) use (&$ok) { if (!$c) { fwrite(STDERR, "FALHA: $m\n"); exit(1); } $ok++; };
$erro = function (callable $f, int $cod, string $m) use ($check) { try { $f(); $check(false, $m . ' (não recusou)'); } catch (RuntimeException $e) { $check($e->getCode() === $cod, $m . ' — ' . $e->getMessage()); } };
$resposta = fn(array $j) => ['status' => 200, 'corpo' => json_encode(['choices' => [['message' => ['content' => json_encode($j)], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 800, 'completion_tokens' => 400]]), 'erro' => null];
$ia = ['resumo' => 'Estrutura e alvenaria definem o fim.', 'achados' => [['titulo' => 'Alvenaria colada na estrutura', 'detalhe' => 'Sem folga.', 'impacto' => 'alto', 'atividades' => ['A2', 'A99']]],
    'propostas' => [['atividade' => 'A2', 'novo_inicio' => '2026-12-07', 'nova_duracao' => 12, 'recurso' => '+1 equipe de alvenaria', 'justificativa' => 'Iniciar por pavimento liberado.'],
        ['atividade' => 'A99', 'novo_inicio' => '2026-12-01', 'nova_duracao' => 0, 'justificativa' => 'inventada'],
        ['atividade' => 'A3', 'novo_inicio' => '2020-01-01', 'nova_duracao' => 0, 'justificativa' => 'data no passado'],
        ['atividade' => 'a1', 'novo_inicio' => '', 'nova_duracao' => 18, 'recurso' => 'sábado + 2 h/dia', 'justificativa' => 'Reforçar equipe.']],
    'fim_estimado' => '2026-12-28', 'atinge_prazo' => 'nao_se_aplica', 'caminho' => [['atividade' => 'A1', 'observacao' => 'em andamento'], ['atividade' => 'A2', 'observacao' => '']], 'monitorar' => ['Concretagem semanal']];
$adm = ['id' => 1, 'nome' => 'Vinicius', 'admin' => 1];
$eng = ['id' => 2, 'nome' => 'Alexandre', 'admin' => 0, 'planejamento' => 1];

// contexto compacto e sem ids reais
$ctx = CronogramaIA::contexto($PID);
$check(array_column($ctx['dados']['atividades'], 'a') === ['A1', 'A2', 'A3'] && $ctx['dados']['atividades'][0]['n'] === 'Estrutura', 'só atividades em aberto, críticas primeiro, com apelidos A1…');
$check($ctx['dados']['atividades'][1]['pr'] === ['A1:FS'] && $ctx['dados']['atividades'][1]['l'] === 'Pavimento 01' && !isset($ctx['dados']['atividades'][2]['c']), 'predecessoras e local por apelido; c=0 omitido');
$check(!str_contains(json_encode($ctx['dados']), 'uuid-') && $ctx['mapa']['A2'] === 'uuid-alvenaria', 'ids reais não vão para a IA');
$check($ctx['resumo']['fim_atual'] === '2027-01-04' && $ctx['resumo']['fim_linha_de_base'] === '2026-12-20' && $ctx['resumo']['criticas'] === 2, 'resumo: fim atual, linha de base ativa e críticas');

// 1ª análise: chama a IA, grava e valida
HttpCliente::$resp[] = $resposta($ia);
$a = CronogramaIA::analisar($eng, $PID, 'caminho_critico');
$check($a['origem'] === 'nova' && count(HttpCliente::$chamadas) === 1 && $a['tokens']['entrada'] === 800, 'primeira análise chama a IA e grava tokens');
$p = $a['resultado']['propostas'];
$check(count($p) === 2 && $p[0]['id'] === 'uuid-alvenaria' && $p[0]['nova_duracao'] === 12 && $p[1]['id'] === 'uuid-estrutura' && $p[1]['novo_inicio'] === '' && $a['resultado']['propostas_descartadas'] === 2, 'propostas: apelido inexistente e data no passado descartados; minúscula aceita');
$check($a['resultado']['achados'][0]['atividades'] === ['A2'] && count($a['resultado']['caminho']) === 2 && $a['atividades']['A2']['nome'] === 'Alvenaria', 'achados e caminho só com apelidos válidos; tela recebe os nomes');
$check((int)Db::val('SELECT COUNT(*) FROM ia_cronograma') === 1 && str_contains((string)Db::val('SELECT contexto FROM ia_cronograma'), '"A1"'), 'análise salva no banco com o contexto enviado');
$check(str_contains(HttpCliente::$chamadas[0]['messages'][1]['content'] ?? '', '"a":"A1"'), 'prompt leva os dados compactos');

// mesmo cronograma: análise salva, sem IA
$b = CronogramaIA::analisar($eng, $PID, 'caminho_critico');
$check($b['origem'] === 'mesmo_cronograma' && $b['id'] === $a['id'] && count(HttpCliente::$chamadas) === 1, 'cronograma igual: abre a análise salva sem gastar tokens');
// forçar: nova chamada
HttpCliente::$resp[] = $resposta($ia);
$c = CronogramaIA::analisar($eng, $PID, 'caminho_critico', '', true);
$check($c['origem'] === 'nova' && $c['id'] !== $a['id'] && count(HttpCliente::$chamadas) === 2 && $c['usadas_hoje'] === 2, '"Gerar nova análise" chama a IA de novo e conta no limite');

// limite diário: mostra a última salva
Cfg::$c['cronograma_ia_por_dia'] = 2;
Db::exec("UPDATE records SET payload=? WHERE id='uuid-pintura'", [json_encode(['id' => 'uuid-pintura', 'name' => 'Pintura', 'start' => '2026-12-02', 'end' => '2026-12-21', 'duration' => 14, 'progress' => 0, 'slack' => 9])]);
$d = CronogramaIA::analisar($eng, $PID, 'caminho_critico');
$check($d['origem'] === 'limite_diario' && $d['id'] === $c['id'] && count(HttpCliente::$chamadas) === 2, 'acima do limite do dia: exibe a última análise salva, sem IA');
$erro(fn() => CronogramaIA::analisar($eng, $PID, 'melhorias'), 429, 'acima do limite e sem análise salva do tipo: avisa');
HttpCliente::$resp[] = $resposta($ia);
$check(CronogramaIA::analisar($adm, $PID, 'melhorias')['origem'] === 'nova', 'limite é por usuário: outro usuário ainda analisa no dia');
Cfg::$c['cronograma_ia_por_dia'] = 20;

// prazo: usa a linha de base como padrão e valida data
HttpCliente::$resp[] = $resposta(['atinge_prazo' => 'sim'] + $ia);
$pz = CronogramaIA::analisar($eng, $PID, 'prazo');
$check($pz['prazo'] === '2026-12-20' && $pz['resultado']['atinge_prazo'] === 'sim' && str_contains(HttpCliente::$chamadas[count(HttpCliente::$chamadas) - 1]['messages'][1]['content'], '"prazo_alvo":"2026-12-20"'), 'prazo: data-alvo padrão = fim da linha de base');
$erro(fn() => CronogramaIA::analisar($eng, $PID, 'prazo', '31/12/2026'), 422, 'prazo em formato inválido recusado');
$erro(fn() => CronogramaIA::analisar($eng, $PID, 'outra'), 400, 'tipo inválido recusado');

// permissão
$erro(fn() => CronogramaIA::analisar(['id' => 3, 'nome' => 'X', 'admin' => 0], $PID, 'melhorias'), 403, 'sem Planejamento: 403');
ObraModulos::$obras = [];
$erro(fn() => CronogramaIA::historico($eng, $PID), 403, 'sem acesso à obra: 403');
ObraModulos::$obras = ['TESTE'];
$erro(fn() => CronogramaIA::analisar($eng, "x'; DROP", 'melhorias'), 400, 'projeto inválido recusado');

// histórico, abrir e aplicada
$h = CronogramaIA::historico($eng, $PID);
$check(count($h['analises']) === 4 && !isset($h['analises'][0]['contexto']) && $h['limite_dia'] === 20, 'histórico lista as análises (sem o contexto)');
$check(CronogramaIA::abrir($eng, $a['id'])['origem'] === 'salva', 'abrir análise salva');
CronogramaIA::marcarAplicada($eng, $a['id'], ['uuid-alvenaria', "bad'id"]);
$check(Db::val('SELECT aplicado FROM ia_cronograma WHERE id=?', [$a['id']]) === '["uuid-alvenaria"]' && Db::val('SELECT aplicado_por FROM ia_cronograma WHERE id=?', [$a['id']]) === 'Alexandre', 'replanejamento confirmado fica registrado');

// somente leitura: o cronograma não foi alterado pela análise (só pelo UPDATE do próprio teste)
Db::exec("UPDATE records SET payload=? WHERE id='uuid-pintura'", [json_encode(['id' => 'uuid-pintura', 'name' => 'Pintura', 'location_id' => 'l1', 'start' => '2026-12-01', 'end' => '2026-12-20', 'duration' => 14, 'progress' => 0, 'slack' => 10, 'critical' => false])]);
$check(json_encode(Db::all('SELECT * FROM records ORDER BY id')) === $antes, 'análise não grava no cronograma');
echo "OK: $ok verificações — contexto compacto, validação, banco, reaproveitamento, limite diário, prazo, permissão e somente leitura.\n";
