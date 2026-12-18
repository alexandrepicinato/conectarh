<?php
declare(strict_types=1);
// Migração automática: cria tabelas novas e acrescenta colunas que faltam. Nunca apaga dados.
if (!defined('ENCAIXA')) { http_response_code(403); exit; }

const SCHEMA_VERSION = '4.4.1';

function schemaStatements(string $sql, bool $sqlite): array {
    $sql = preg_replace('/^--.*$/m', '', $sql);
    if ($sqlite) {   // somente testes automatizados
        $sql = preg_replace('/\)\s*ENGINE=[^;]*;/', ');', $sql);
        $sql = str_replace('BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
        $sql = preg_replace('/UNIQUE KEY \w+ \(/', 'UNIQUE (', $sql);
        $sql = preg_replace('/,\s*KEY \w+ \([^)]*\)/', '', $sql);
    }
    return array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', $sql))));
}
/** colunas declaradas no schema.sql, por tabela: [tabela => [coluna => definição]] */
function schemaColumns(string $sql): array {
    $out = [];
    if (!preg_match_all('/CREATE TABLE IF NOT EXISTS (\w+) \((.*?)\)\s*ENGINE/s', $sql, $m, PREG_SET_ORDER)) return $out;
    foreach ($m as $t) {
        foreach (preg_split('/,\s*\n/', $t[2]) as $line) {
            $line = trim($line);
            if (!preg_match('/^(\w+)\s+(.+)$/s', $line, $c)) continue;
            if (in_array(strtoupper($c[1]), ['PRIMARY', 'UNIQUE', 'KEY', 'INDEX', 'CONSTRAINT'], true)) continue;
            $out[$t[1]][$c[1]] = $c[2];
        }
    }
    return $out;
}
function columnExists(PDO $pdo, string $table, string $col): bool {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
        $s->execute([$table, $col]); return (int)$s->fetchColumn() > 0;
    }
    foreach ($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) as $r) if ($r['name'] === $col) return true;
    return false;
}
/** índices declarados (KEY/UNIQUE KEY) por tabela: [tabela => [nome => [colunas, unico]]] */
function schemaIndexes(string $sql): array {
    $out = [];
    if (!preg_match_all('/CREATE TABLE IF NOT EXISTS (\w+) \((.*?)\)\s*ENGINE/s', $sql, $m, PREG_SET_ORDER)) return $out;
    foreach ($m as $t) if (preg_match_all('/^\s*(UNIQUE )?KEY (\w+) \(([^)]+)\)/m', $t[2], $k, PREG_SET_ORDER))
        foreach ($k as $i) $out[$t[1]][$i[2]] = [trim($i[3]), $i[1] !== ''];
    return $out;
}
function indexExists(PDO $pdo, string $table, string $name): bool {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?');
        $s->execute([$table, $name]); return (int)$s->fetchColumn() > 0;
    }
    $s = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='index' AND name=?"); $s->execute([$name]); return (int)$s->fetchColumn() > 0;
}
/** pendências da migração (sem aplicar) — usado pela aba Sistema */
function pendingMigrations(PDO $pdo, string $schemaFile): array {
    $sql = (string)file_get_contents($schemaFile); $p = [];
    foreach (schemaColumns($sql) as $table => $cols) {
        $exists = true; try { $pdo->query("SELECT 1 FROM $table LIMIT 1"); } catch (Throwable $e) { $exists = false; }
        if (!$exists) { $p[] = "tabela $table"; continue; }
        foreach ($cols as $col => $def) if (!columnExists($pdo, $table, $col)) $p[] = "$table.$col";
    }
    return $p;
}
/** executa a migração; retorna [tabelas, colunas adicionadas] */
function runMigrations(PDO $pdo, string $schemaFile): array {
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql';
    $sql = (string)file_get_contents($schemaFile);
    $n = 0; foreach (schemaStatements($sql, $sqlite) as $st) { $pdo->exec($st); $n++; }
    $added = [];
    foreach (schemaColumns($sql) as $table => $cols) {
        foreach ($cols as $col => $def) {
            if (columnExists($pdo, $table, $col)) continue;
            if (stripos($def, 'PRIMARY KEY') !== false || stripos($def, 'AUTO_INCREMENT') !== false) continue;
            $def = preg_replace('/\s+NOT NULL\b(?!.*DEFAULT)/i', ' NULL', $def);   // coluna nova em tabela com dados
            $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def");
            $added[] = "$table.$col";
        }
    }
    foreach (schemaIndexes($sql) as $table => $idx) foreach ($idx as $name => [$cols, $uniq]) {
        if ($uniq || indexExists($pdo, $table, $name)) continue;   // únicos já nascem com a tabela
        try { $pdo->exec("CREATE INDEX $name ON $table ($cols)"); $added[] = "índice $name"; } catch (Throwable $e) { /* índice opcional */ }
    }
    $v = SCHEMA_VERSION;
    if ($sqlite) $pdo->prepare("INSERT INTO enc_meta(k,v) VALUES('schema',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v")->execute([$v]);
    else $pdo->prepare("INSERT INTO enc_meta(k,v) VALUES('schema',?) ON DUPLICATE KEY UPDATE v=VALUES(v)")->execute([$v]);
    return [$n, $added];
}
/** chamado pela API: migra sozinho quando os arquivos forem atualizados */
function ensureSchema(): void {
    static $done = false; if ($done) return; $done = true;
    try { $r = one("SELECT v FROM enc_meta WHERE k='schema'"); } catch (Throwable $e) { return; }
    if (($r['v'] ?? '') === SCHEMA_VERSION) return;
    $lock = sys_get_temp_dir() . '/encaixa-migrate-' . md5(__DIR__) . '.lock';
    $fh = @fopen($lock, 'c'); if ($fh && !flock($fh, LOCK_EX)) return;
    try { [, $added] = runMigrations(db(), __DIR__ . '/../schema.sql'); if ($added) audit('sistema.migrado', ['versao' => SCHEMA_VERSION, 'colunas' => $added], null); }
    finally { if ($fh) { flock($fh, LOCK_UN); fclose($fh); } }
}
