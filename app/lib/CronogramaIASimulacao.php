<?php
declare(strict_types=1);

/**
 * 4.4.113 · Confere no motor do próprio Gantt (Obra Ritmo: Planning::replan) o efeito das propostas da IA.
 *
 * Usado pelo "Replanejamento terminando no prazo": em vez de confiar no "fim estimado" que a IA escreve, o Gestrix
 * recalcula o cronograma com as propostas (datas, durações e dependências) e devolve o término real, se o prazo é
 * atingido, quantos dias úteis faltam e quais atividades ficam críticas. É SOMENTE LEITURA: carrega o projeto,
 * calcula em memória e descarta — nada é gravado (mesmo caminho da prévia replan_preview do Obra Ritmo).
 * Se o motor não estiver disponível ou recusar as propostas, devolve null/erro e a tela usa a estimativa da IA.
 */
final class CronogramaIASimulacao
{
    /** Projeto do Obra Ritmo carregado pelo Store dele (mesma conexão do Gestrix), ou null se não for possível. */
    public static function carregar(string $projetoId): ?array
    {
        try {
            $raiz = dirname(__DIR__, 2) . '/obraritmo/app/';
            foreach (['Planning', 'Domain', 'Store'] as $c) require_once $raiz . $c . '.php';
            $p = (new Store(['pdo' => Db::pdo()]))->loadProject($projetoId);
            return $p ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Calcula o cronograma com as mudanças. $atividades: [['id'=>, 'start'=>?, 'duration'=>?]], $dependencias: [['id'=>, 'type'=>?, 'lag'=>?]].
     * Devolve ['ok'=>bool, 'fim'=>AAAA-MM-DD, 'criticas'=>[ids em aberto com folga 0], 'erro'=>string].
     */
    public static function simular(array $p, array $atividades = [], array $dependencias = []): array
    {
        try {
            $deps = $dependencias ? Domain::dependencyChanges($p, $dependencias) : [];
            $muda = $atividades ? Domain::changes($p, $atividades) : [];
            $novo = ($muda || $deps) ? Planning::replan($p, $muda, $deps) : Planning::schedule($p);
            $fim = (string)($novo['finish'] ?? '');
            if ($fim === '') foreach ($novo['activities'] ?? [] as $a) $fim = max($fim, (string)($a['end'] ?? ''));
            $criticas = [];
            foreach ($novo['activities'] ?? [] as $a) if (!empty($a['critical'])) $criticas[] = (string)$a['id'];
            return ['ok' => true, 'fim' => $fim, 'criticas' => $criticas, 'erro' => ''];
        } catch (Throwable $e) {
            return ['ok' => false, 'fim' => '', 'criticas' => [], 'erro' => mb_substr($e->getMessage(), 0, 200)];
        }
    }

    /** Dias úteis (calendário da obra) que o término passa do prazo; 0 quando termina no prazo ou antes. */
    public static function diasAlemDoPrazo(array $p, string $fim, string $prazo): int
    {
        if ($fim === '' || $prazo === '' || $fim <= $prazo) return 0;
        try {
            return max(0, Planning::distance($prazo, $fim, Planning::calendar($p)));
        } catch (Throwable) {
            return (int)((strtotime($fim) - strtotime($prazo)) / 86400);
        }
    }
}
