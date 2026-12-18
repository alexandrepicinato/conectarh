<?php
declare(strict_types=1);
/* Rota cronograma_ia — executada por api/index.php (tabela ROTAS_INDEX).
 * Contexto herdado do despachante: $r, $metodo, $appDir, $apiDir (pasta api/), $semCsrf.
 * Análise do cronograma do Obra Ritmo com IA (melhorias · prazo · caminho crítico). Somente leitura do cronograma:
 * o replanejamento acontece no Obra Ritmo, depois da confirmação do usuário. */
defined('GESTRIX_ROTA') || exit;
$u = Auth::exigirAtivo();
foreach (['IaProvedor', 'GuiaExecucaoIA', 'CronogramaIA', 'CronogramaIASimulacao', 'CronogramaIACriar'] as $lib) require_once $appDir . '/lib/' . $lib . '.php';
$b = $metodo === 'GET' ? $_GET : Http::corpo();
$projeto = (string)($b['projeto'] ?? '');
$acao = (string)($b['acao'] ?? '');

if ($metodo === 'GET') {
    if ($acao === 'abrir') Http::json(CronogramaIA::abrir($u, (int)($b['id'] ?? 0)));
    Http::json(CronogramaIA::historico($u, $projeto) + ['configurado' => IaProvedor::configurado('cronograma'), 'provedor' => IaProvedor::rotulo('cronograma')]);
}
Http::exigirMetodo('POST');
if ($acao === 'aplicada') Http::json(CronogramaIA::marcarAplicada($u, (int)($b['id'] ?? 0), (array)($b['atividades'] ?? []), (array)($b['dependencias'] ?? [])));
// 4.4.98: cria o cronograma inteiro a partir da descrição (só prévia; o Obra Ritmo grava depois da confirmação)
if ($acao === 'criar') Http::json(CronogramaIACriar::gerar($u, $projeto, $b));
if ($acao !== 'analisar') Http::erro(400, 'Ação inválida.');
Http::json(CronogramaIA::analisar($u, $projeto, (string)($b['tipo'] ?? ''), trim((string)($b['prazo'] ?? '')), !empty($b['forcar'])));
