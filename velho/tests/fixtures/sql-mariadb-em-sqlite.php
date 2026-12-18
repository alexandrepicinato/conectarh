<?php
declare(strict_types=1);

/**
 * Executa um script escrito para MariaDB numa base SQLite, só para os testes (4.4.112).
 * Cobre o que o script de migração usa: variáveis @x, FROM DUAL, COLLATE, IF(), CONCAT, SUBSTRING_INDEX, MD5,
 * UTC_TIMESTAMP, CONVERT_TZ, JSON_ARRAY_APPEND e CREATE TABLE … LIKE. Confere a LÓGICA do script; a sintaxe do MariaDB
 * em si só é validada no servidor.
 */
final class SqlMariaEmSqlite
{
    /** @var array<string, int|float|string|null> */
    public array $vars = [];
    /** Linhas da última consulta SELECT do script. */
    public array $ultimaConsulta = [];
    /** 4.4.113: resultado de todas as consultas SELECT do script, na ordem (o diagnóstico tem duas). */
    public array $consultas = [];
    public int $comandos = 0;

    public function __construct(private PDO $pdo, private string $agoraUtc = '2026-12-01 13:00:00')
    {
        $agora = $this->agoraUtc;
        $pdo->sqliteCreateFunction('CONCAT', static function (...$a) { foreach ($a as $x) if ($x === null) return null; return implode('', array_map('strval', $a)); });
        $pdo->sqliteCreateFunction('SUBSTRING_INDEX', static function ($s, $d, $n) {
            if ($s === null) return null;
            $p = explode((string)$d, (string)$s); $n = (int)$n;
            return implode((string)$d, $n >= 0 ? array_slice($p, 0, $n) : array_slice($p, $n));
        }, 3);
        $pdo->sqliteCreateFunction('MD5', static fn($s) => $s === null ? null : md5((string)$s), 1);
        $pdo->sqliteCreateFunction('UTC_TIMESTAMP', static fn() => $agora, 0);
        $pdo->sqliteCreateFunction('CONVERT_TZ', static function ($ts, $de, $para) {
            $seg = static function (string $o): int { $s = $o[0] === '-' ? -1 : 1; [$h, $m] = explode(':', ltrim($o, '+-')); return $s * ((int)$h * 3600 + (int)$m * 60); };
            return gmdate('Y-m-d H:i:s', strtotime($ts . ' UTC') - $seg((string)$de) + $seg((string)$para));
        }, 3);
        // No MariaDB o resultado de JSON_OBJECT() entra como objeto (não como texto) — aqui o 3º argumento é decodificado.
        $pdo->sqliteCreateFunction('JSON_ARRAY_APPEND', static function ($doc, $caminho, $valor) {
            $d = json_decode((string)$doc, true);
            if (!is_array($d)) return null;
            $k = ltrim((string)$caminho, '$.');
            if (!isset($d[$k]) || !is_array($d[$k])) return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $v = json_decode((string)$valor, true);
            $d[$k][] = is_array($v) ? $v : $valor;
            return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, 3);
    }

    public function executarArquivo(string $arquivo): void { $this->executar((string)file_get_contents($arquivo)); }

    public function executar(string $sql): void
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*(?:\n|$)/', $sql) ?: [] as $st) {
            $st = trim($st);
            if ($st === '') continue;
            $this->comandos++;
            if (preg_match('/^SET\s+(NAMES|SESSION)\b/i', $st)) continue;
            if (preg_match('/^SET\s+@(\w+)\s*:=\s*(.+)$/is', $st, $m)) {
                $this->vars[$m[1]] = $this->pdo->query('SELECT ' . $this->traduzir($m[2]))->fetchColumn();
                if ($this->vars[$m[1]] === false) $this->vars[$m[1]] = null;
                continue;
            }
            if (preg_match('/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+(\w+)\s+LIKE\s+(\w+)$/i', $st, $m)) {
                if (!$this->pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name=" . $this->pdo->quote($m[1]))->fetchColumn()) {
                    $def = (string)$this->pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name=" . $this->pdo->quote($m[2]))->fetchColumn();
                    if ($def === '') throw new RuntimeException("Tabela {$m[2]} não existe.");
                    $this->pdo->exec(preg_replace('/^CREATE\s+TABLE\s+"?' . preg_quote($m[2], '/') . '"?/i', 'CREATE TABLE ' . $m[1], $def));
                }
                continue;
            }
            if (preg_match('/^START\s+TRANSACTION$/i', $st)) { $this->pdo->beginTransaction(); continue; }
            if (preg_match('/^COMMIT$/i', $st)) { $this->pdo->commit(); continue; }
            try {
                $t = $this->traduzir($st);
                if (preg_match('/^SELECT\b/i', $t)) $this->consultas[] = $this->ultimaConsulta = $this->pdo->query($t)->fetchAll(PDO::FETCH_ASSOC);
                else $this->pdo->exec($t);
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();   // como no servidor: erro no meio desfaz tudo
                throw new RuntimeException('Falha no comando: ' . substr($st, 0, 160) . ' — ' . $e->getMessage(), 0, $e);
            }
        }
    }

    /** Traduz só o que está FORA de textos entre aspas simples (um "@nome" dentro de um texto continua texto, como no MariaDB). */
    private function traduzir(string $sql): string
    {
        $out = '';
        foreach (preg_split("/('(?:[^']|'')*')/", $sql, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $parte) {
            if ($i % 2 === 1) { $out .= $parte; continue; }
            $parte = preg_replace('/\s+COLLATE\s+utf8mb4_\w+/i', '', $parte) ?? $parte;
            $parte = preg_replace('/\s+FROM\s+DUAL\b/i', '', $parte) ?? $parte;
            $parte = preg_replace('/\bIF\s*\(/i', 'iif(', $parte) ?? $parte;
            $out .= preg_replace_callback('/@(\w+)/', function ($m) {
                if (!array_key_exists($m[1], $this->vars)) throw new RuntimeException('Variável @' . $m[1] . ' usada antes de ser definida.');
                $v = $this->vars[$m[1]];
                return $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string)$v : $this->pdo->quote((string)$v));   // texto continua texto (ex.: código "0000")
            }, $parte) ?? $parte;
        }
        return $out;
    }
}
