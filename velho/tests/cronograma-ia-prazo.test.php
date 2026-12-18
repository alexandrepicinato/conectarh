<?php
/* 4.4.113 · Replanejamento terminando no prazo: alavancas além de encurtar durações, conferência no motor real do
   Gantt (Obra Ritmo) e 2ª rodada automática quando a simulação ainda não fecha o prazo.
   Banco SQLite com o esquema real do Obra Ritmo; IA simulada (respostas fixas).
   Executar: php tests/cronograma-ia-prazo.test.php */
declare(strict_types=1);
date_default_timezone_set('America/Sao_Paulo');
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
    public static function exigir(array $u, string $m): void {}
    public static function exigirObra(array $u, string $c): void {}
}
final class Cfg { public static array $c = ['openai_api_key' => 'sk-teste']; public static function get(string $k, $d = null) { return self::$c[$k] ?? $d; } }
final class Config { public static function get(string $k): string { return ''; } }
final class HttpCliente {
    public static array $chamadas = []; public static array $resp = [];
    public static function requisitar(string $m, string $url, array $h, ?string $corpo, int $t = 15, int $l = 4000): array { self::$chamadas[] = json_decode((string)$corpo, true); return array_shift(self::$resp); }
}
function hoje_local(): string { return '2026-11-18'; }
final class GuiaExecucaoIA { public static function liberarBanco(): void {} }
$raiz = dirname(__DIR__);
foreach (['IaProvedor', 'CronogramaIA', 'CronogramaIASimulacao'] as $l) require "$raiz/app/lib/$l.php";
foreach (['Planning', 'Domain', 'Store'] as $c) require_once "$raiz/obraritmo/app/$c.php";

$ok = 0;
$check = function (bool $c, string $m) use (&$ok) { if (!$c) { fwrite(STDERR, "FALHA: $m\n"); exit(1); } $ok++; };

// ---------- obra no banco do Obra Ritmo: Estrutura → Alvenaria → Reboco → Pintura (2 blocos), Paisagismo com folga
Db::$pdo = new PDO('sqlite::memory:');
Db::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Db::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$store = new Store(['pdo' => Db::$pdo]);
$store->schema();
Db::$pdo->exec('CREATE TABLE gx_suite_projects(code TEXT, rhythm_id TEXT)');
$store->query("INSERT INTO companies (id,name,plan,created_at) VALUES ('c','Civil','enterprise','2026-01-01')");
$PID = 'proj-prazo-0001';
Db::exec('INSERT INTO gx_suite_projects VALUES (?,?)', ['KIM', $PID]);
$p = Domain::empty($PID, 'c', 'Edifício Teste', '2026-11-02');
$p['locations'] = [['id' => 'l1', 'name' => 'Bloco A', 'order' => 1], ['id' => 'l2', 'name' => 'Bloco B', 'order' => 2]];
$atv = fn($id, $nome, $loc, $ini, $dur, $q = 1, $un = 'un') => ['id' => $id, 'name' => $nome, 'location_id' => $loc, 'service_id' => '', 'package_id' => '', 'start' => $ini, 'duration' => $dur, 'quantity' => $q, 'unit' => $un, 'progress' => 0];
$p['activities'] = [
    $atv('estrutura', 'Estrutura', 'l1', '2026-11-16', 20, 380, 'm³'),
    $atv('alvenaria', 'Alvenaria', 'l1', '2026-11-16', 15, 1800, 'm²'),
    $atv('reboco', 'Reboco', 'l1', '2026-11-16', 15, 3600, 'm²'),
    $atv('pintura', 'Pintura', 'l1', '2026-11-16', 10, 3600, 'm²'),
    $atv('paisagismo', 'Paisagismo', 'l2', '2026-12-01', 5),
];
$p['dependencies'] = [
    ['id' => 'd1', 'from' => 'estrutura', 'to' => 'alvenaria', 'type' => 'FS', 'lag' => 0],
    ['id' => 'd2', 'from' => 'alvenaria', 'to' => 'reboco', 'type' => 'FS', 'lag' => 0],
    ['id' => 'd3', 'from' => 'reboco', 'to' => 'pintura', 'type' => 'FS', 'lag' => 0],
];
$p = Planning::schedule($p);
$store->insertProject($p);
$antes = json_encode(Db::all('SELECT * FROM records ORDER BY collection, id'));
$c = Planning::calendar($p);
$voltar = function (string $d, int $n) use ($c) { while ($n > 0) { $d = Planning::days($d, -1); if (Planning::working($d, $c)) $n--; } return $d; };
$fimHoje = $p['finish'];
$prazo = $voltar($fimHoje, 15);   // precisa recuperar 15 dias úteis

// ---------- Obra Ritmo: replan com troca de dependência (prévia e gravação com Desfazer)
$sim = Planning::replan($p, [], Domain::dependencyChanges($p, [['id' => 'd1', 'type' => 'SS', 'lag' => 10]]));
$check($sim['finish'] === $voltar($fimHoje, 10), 'motor: Estrutura>Alvenaria de TI para II+10 antecipa o término em 10 dias úteis');
$check(array_column($p['dependencies'], 'type', 'id')['d1'] === 'FS', 'prévia não altera o projeto de origem');
$u = ['id' => 'u1', 'name' => 'Planejador', 'email' => 'p@t.com'];
$gravado = Domain::mutate($p, 'replan', ['dependency_changes' => [['id' => 'd1', 'type' => 'SS', 'lag' => 10]]], $u);
$check(array_column($gravado['dependencies'], null, 'id')['d1']['type'] === 'SS' && $gravado['finish'] === $sim['finish'], 'replan grava só a dependência (sem atividades) com o mesmo término da prévia');
$desfeito = Domain::mutate($gravado, 'undo', [], $u);
$check(array_column($desfeito['dependencies'], null, 'id')['d1']['type'] === 'FS', 'Desfazer volta a dependência');
$recusa = function (array $lista) use ($p) { try { Domain::dependencyChanges($p, $lista); return ''; } catch (DomainException $e) { return $e->getMessage(); } };
$check($recusa([['id' => 'zz', 'type' => 'SS']]) !== '' && $recusa([['id' => 'd1', 'type' => 'XX']]) !== '' && $recusa([['id' => 'd1'], ['id' => 'd1']]) !== '', 'dependência inexistente, tipo inválido ou repetida são recusados');
$check(Planning::replan($p, Domain::changes($p, [['id' => 'reboco', 'duration' => 9]]))['finish'] === $voltar($fimHoje, 6), 'replan antigo (só atividades) segue igual');

// ---------- contexto: dependências por apelido, quantidade e unidade
$ctx = CronogramaIA::contexto($PID);
$ap = array_flip($ctx['mapa']);
$A = fn($id) => $ap[$id];
$check(isset($ctx['deps'][$A('estrutura') . '>' . $A('alvenaria')]) && !str_contains(json_encode($ctx['dados']), '"d1"'), 'contexto liga apelidos às dependências reais sem enviar os ids');
$est = array_values(array_filter($ctx['dados']['atividades'], fn($x) => $x['a'] === $A('estrutura')))[0];
$check($est['q'] == 380 && $est['u'] === 'm³', 'quantidade e unidade vão para a IA (produtividade)');

// ---------- IA simulada: 1ª rodada não fecha; 2ª rodada fecha
$resposta = fn(array $j) => ['status' => 200, 'corpo' => json_encode(['choices' => [['message' => ['content' => json_encode($j)], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 500]]), 'erro' => null];
$vazio = ['achados' => [], 'caminho' => [], 'monitorar' => [], 'atinge_prazo' => 'sim', 'decisoes' => [], 'recursos' => []];
$rodada1 = ['resumo' => 'Sobrepor alvenaria à estrutura.', 'fim_estimado' => $prazo,
    'propostas' => [
        ['atividade' => $A('paisagismo'), 'novo_inicio' => '', 'nova_duracao' => 3, 'alavanca' => 'reforco_equipe', 'recurso' => '+1 jardineiro', 'justificativa' => 'encurtar'],
        ['atividade' => $A('reboco'), 'novo_inicio' => '', 'nova_duracao' => 10, 'alavanca' => 'reforco_equipe', 'recurso' => '', 'justificativa' => 'sem recurso'],
    ],
    'dependencias' => [
        ['de' => $A('estrutura'), 'para' => $A('alvenaria'), 'novo_tipo' => 'SS', 'nova_defasagem' => 10, 'justificativa' => 'Alvenaria entra nos pavimentos já desformados.'],
        ['de' => $A('pintura'), 'para' => $A('paisagismo'), 'novo_tipo' => 'SS', 'nova_defasagem' => 0, 'justificativa' => 'não existe'],
    ],
    'plano_acao' => [['acao' => 'Mobilizar 2ª equipe de alvenaria', 'responsavel' => 'Engenheiro da obra', 'ate' => '2026-11-27', 'alavanca' => 'frente_paralela'], ['acao' => 'Programar entrega de blocos', 'responsavel' => 'Suprimentos', 'ate' => '2026-11-20', 'alavanca' => 'suprimentos']],
] + $vazio;
$rodada2 = $rodada1;
$rodada2['propostas'][] = ['atividade' => $A('reboco'), 'novo_inicio' => '', 'nova_duracao' => 5, 'alavanca' => 'reforco_equipe', 'recurso' => '+2 rebocadores e sábado', 'justificativa' => 'reforço no crítico'];
HttpCliente::$resp = [$resposta($rodada1), $resposta($rodada2)];
$a = CronogramaIA::analisar(['id' => 1, 'nome' => 'Vinicius', 'admin' => 1], $PID, 'prazo', $prazo);
$r = $a['resultado'];
$check(count(HttpCliente::$chamadas) === 2 && $r['rodadas'] === 2, 'simulação não fechou na 1ª rodada: a IA fez a 2ª rodada');
$p1 = HttpCliente::$chamadas[0]['messages'][1]['content'];
$check(str_contains($p1, '"dias_uteis_a_recuperar":15') && str_contains($p1, '"fim_motor":"' . $fimHoje . '"'), '1ª rodada recebe o término do motor e os 15 dias úteis a recuperar');
$p2 = HttpCliente::$chamadas[1]['messages'][1]['content'];
$check(str_contains($p2, 'RODADA DE AJUSTE') && str_contains($p2, 'faltam 5 dia') && str_contains($p2, $A('reboco')), '2ª rodada recebe o término simulado, o que falta e o novo caminho crítico');
$check(str_contains(HttpCliente::$chamadas[0]['messages'][0]['content'], 'não é só encurtar'), 'instrução do prazo pede plano de entrega, não só cortes');
$check(count($r['dependencias']) === 1 && $r['dependencias'][0]['id'] === 'd1' && $r['dependencias'][0]['tipo_atual'] === 'FS' && $r['dependencias'][0]['novo_tipo'] === 'SS', 'dependência válida vira a dependência real; a inexistente é recusada');
$porId = array_column($r['propostas'], null, 'id');
$check(!isset($porId['paisagismo']), 'corte em atividade com folga é recusado no prazo');
$check(($porId['reboco']['nova_duracao'] ?? 0) === 9 && $porId['reboco']['recurso'] !== '' && $r['avisos'] && str_contains(implode(' ', $r['avisos']), '40%'), 'corte com recurso aceito e limitado a 40% (15 → 9)');
$check(str_contains(implode(' ', $r['descartes']), 'sem o recurso'), 'corte sem recurso fica nos descartes');
$s = $r['simulacao'];
$check($s['ok'] && $s['fim_antes'] === $fimHoje && $s['fim'] === $voltar($fimHoje, 16) && $s['atinge'] === true && $s['dias_alem'] === 0 && $s['dias_alem_antes'] === 15, 'motor confirma: término antecipado 16 dias úteis e prazo atingido');
$check($r['plano_acao'][0]['ate'] === '2026-11-20' && count($r['plano_acao']) === 2, 'plano de ação ordenado pela data-limite');
$check($a['tokens']['entrada'] === 2000 && $a['tokens']['saida'] === 1000 && (int)Db::val('SELECT COUNT(*) FROM ia_cronograma') === 1, 'tokens das duas rodadas somados numa única análise salva');
$check(json_encode(Db::all('SELECT * FROM records ORDER BY collection, id')) === $antes, 'análise e simulação não gravam no cronograma');

// ---------- prazo já atendido: uma rodada só
HttpCliente::$chamadas = [];
HttpCliente::$resp = [$resposta(['resumo' => 'Prazo atendido.', 'fim_estimado' => $fimHoje, 'propostas' => [], 'dependencias' => [], 'plano_acao' => []] + $vazio)];
$b = CronogramaIA::analisar(['id' => 1, 'nome' => 'Vinicius', 'admin' => 1], $PID, 'prazo', Planning::days($fimHoje, 10));
$check(count(HttpCliente::$chamadas) === 1 && $b['resultado']['simulacao']['atinge'] === true && $b['resultado']['rodadas'] === 1 && str_contains(HttpCliente::$chamadas[0]['messages'][1]['content'], '"dias_uteis_a_recuperar":0'), 'prazo já atendido: sem 2ª rodada');

// ---------- 2ª rodada pior que a 1ª: mantém a 1ª
HttpCliente::$chamadas = [];
$pior = $rodada1;
$pior['dependencias'] = [];
HttpCliente::$resp = [$resposta($rodada1), $resposta($pior)];
$d = CronogramaIA::analisar(['id' => 1, 'nome' => 'Vinicius', 'admin' => 1], $PID, 'prazo', $voltar($fimHoje, 14), true);
$check(count(HttpCliente::$chamadas) === 2 && count($d['resultado']['dependencias']) === 1 && str_contains(implode(' ', $d['resultado']['avisos']), 'não melhorou'), 'rodada que piora o término é descartada');

// ---------- limite de rodadas configurável
HttpCliente::$chamadas = [];
Cfg::$c['cronograma_ia_rodadas_prazo'] = 1;
HttpCliente::$resp = [$resposta($rodada1)];
$e = CronogramaIA::analisar(['id' => 1, 'nome' => 'Vinicius', 'admin' => 1], $PID, 'prazo', $voltar($fimHoje, 13), true);
$check(count(HttpCliente::$chamadas) === 1 && $e['resultado']['simulacao']['atinge'] === false && $e['resultado']['simulacao']['dias_alem'] === 3, 'com 1 rodada configurada: mostra quantos dias úteis ainda faltam');

// ---------- registro do que foi aplicado (atividades + dependências)
CronogramaIA::marcarAplicada(['id' => 1, 'nome' => 'Vinicius', 'admin' => 1], $a['id'], ['reboco'], ['d1']);
$check(Db::val('SELECT aplicado FROM ia_cronograma WHERE id=?', [$a['id']]) === '{"atividades":["reboco"],"dependencias":["d1"]}', 'aplicação registra atividades e dependências');

echo "OK: $ok verificações — alavancas de prazo, dependências no motor, simulação real, 2ª rodada, limites e registro.\n";
