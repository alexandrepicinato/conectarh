<?php
declare(strict_types=1);
// Encaixa — núcleo da API (PHP 8.2+, PDO MySQL)
if (!defined('ENCAIXA')) { http_response_code(403); exit; }

const APP_VERSION = '4.4.1';

final class ApiError extends Exception {
    public function __construct(string $msg, public int $status = 400) { parent::__construct($msg); }
}

function cfg(?string $key = null, $default = null) {
    static $c = null;
    if ($c === null) {
        $f = __DIR__ . '/../config.php';
        $c = is_file($f) ? (require $f) : [];
    }
    if ($key === null) return $c;
    $v = $c;
    foreach (explode('.', $key) as $k) { if (!is_array($v) || !array_key_exists($k, $v)) return $default; $v = $v[$k]; }
    return $v;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $d = cfg('db');
    if (!$d) throw new ApiError('NAO_INSTALADO', 503);
    if (($d['driver'] ?? 'mysql') === 'sqlite' && getenv('ENCAIXA_TEST') === '1') {   // somente testes automatizados
        $pdo = new PDO('sqlite:' . $d['path']);
        $pdo->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $d['host'], (int)($d['port'] ?? 3306), $d['name']);
        $pdo = new PDO($dsn, $d['user'], $d['pass'], [PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone='+00:00'"]);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    return $pdo;
}
function isMysql(): bool { return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }
function forUpdate(): string { return isMysql() ? ' FOR UPDATE' : ''; }
function insertIgnore(): string { return isMysql() ? 'INSERT IGNORE' : 'INSERT OR IGNORE'; }

function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function tx(callable $fn) {
    $pdo = db();
    if (!isMysql()) $pdo->exec('BEGIN IMMEDIATE'); else $pdo->beginTransaction();
    try { $r = $fn(); isMysql() ? $pdo->commit() : $pdo->exec('COMMIT'); return $r; }
    catch (Throwable $e) { try { isMysql() ? $pdo->rollBack() : $pdo->exec('ROLLBACK'); } catch (Throwable $x) {} throw $e; }
}

function uuid(): string { $b = random_bytes(16); $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80); return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4)); }
function now(): string { return gmdate('Y-m-d H:i:s'); }
function iso(?string $dt): ?string { return $dt ? str_replace(' ', 'T', $dt) . 'Z' : null; }
function jdec(?string $s, $def = []) { if ($s === null || $s === '') return $def; $v = json_decode($s, true); return $v === null ? $def : $v; }
function jenc($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64ud(string $s): string { return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }
function str(array $in, string $k, int $max = 500): string { return mb_substr(trim((string)($in[$k] ?? '')), 0, $max); }

// ---------- carimbo de versão: o app consulta para saber se precisa recarregar ----------
function bump(): void {
    $v = (string)(int)(microtime(true) * 1000);
    if (isMysql()) q('INSERT INTO enc_meta(k,v) VALUES(\'stamp\',?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [$v]);
    else q('INSERT INTO enc_meta(k,v) VALUES(\'stamp\',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v', [$v]);
}
function stamp(): string { $r = one('SELECT v FROM enc_meta WHERE k=\'stamp\''); return $r['v'] ?? '0'; }

// ---------- configurações (cobrança / notificações) ----------
function defaults(): array { static $d = null; return $d ??= json_decode((string)file_get_contents(__DIR__ . '/../defaults.json'), true); }
function deepMerge(array $base, array $over): array {
    foreach ($over as $k => $v) {
        if (is_array($v) && isset($base[$k]) && is_array($base[$k]) && !array_is_list($v) && !array_is_list($base[$k])) $base[$k] = deepMerge($base[$k], $v);
        else $base[$k] = $v;
    }
    return $base;
}
function setting(string $k): array {
    $r = one('SELECT v FROM enc_settings WHERE k=?', [$k]);
    $b = deepMerge(defaults()[$k] ?? [], jdec($r['v'] ?? null, []));
    if ($k === 'billing') $b['servicos']['contato']['gratis'] = false;   // regra estrita
    return $b;
}
function saveSetting(string $k, array $v, ?string $by): void {
    if (isMysql()) q('INSERT INTO enc_settings(k,v,updated_at,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE v=VALUES(v),updated_at=VALUES(updated_at),updated_by=VALUES(updated_by)', [$k, jenc($v), now(), $by]);
    else q('INSERT INTO enc_settings(k,v,updated_at,updated_by) VALUES(?,?,?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v,updated_at=excluded.updated_at,updated_by=excluded.updated_by', [$k, jenc($v), now(), $by]);
}
function audit(string $action, array $detail, ?array $user): void {
    q('INSERT INTO enc_audit_log(at,actor_id,actor_email,action,detail) VALUES(?,?,?,?,?)', [now(), $user['id'] ?? null, $user['email'] ?? 'sistema', $action, jenc($detail)]);
}
function ledger(array $co, string $fonte, int $delta, ?int $saldo, string $motivo, ?array $ref, ?array $user): void {
    q('INSERT INTO enc_credit_ledger(company_id,fonte,delta,saldo,motivo,ref,actor_id,actor_email,at) VALUES(?,?,?,?,?,?,?,?,?)',
      [$co['id'], $fonte, $delta, $saldo, mb_substr($motivo, 0, 255), $ref ? jenc($ref) : null, $user['id'] ?? null, $user['email'] ?? 'sistema', now()]);
}

// ---------- autenticação por token (Authorization: Bearer) ----------
function bearer(): string {
    $headers = [$_SERVER['HTTP_AUTHORIZATION'] ?? '', $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '', $_SERVER['HTTP_X_ENCAIXA_TOKEN'] ?? ''];
    if (function_exists('getallheaders')) foreach (getallheaders() as $k => $v) if (in_array(strtolower($k), ['authorization', 'x-encaixa-token'], true)) $headers[] = $v;
    foreach ($headers as $h) {
        $h = trim((string)$h);
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $h, $m)) return strtolower($m[1]);
        if (preg_match('/^[a-f0-9]{64}$/i', $h)) return strtolower($h);
    }
    return '';
}
function currentUser(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $t = bearer();
    $u = $t ? one('SELECT u.id,u.email,u.is_admin FROM enc_sessions s JOIN enc_users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>?', [hash('sha256', $t), now()]) : null;
    if ($u) $u['is_admin'] = (int)$u['is_admin'] === 1;
    return $u;
}
function requireUser(): array { $u = currentUser(); if (!$u) throw new ApiError('Faça login para continuar.', 401); return $u; }
function requireAdmin(): array { $u = requireUser(); if (!$u['is_admin']) throw new ApiError('NAO_AUTORIZADO', 403); return $u; }
function newSession(string $userId): string {
    $tok = bin2hex(random_bytes(32));
    q('INSERT INTO enc_sessions(token_hash,user_id,expires_at,created_at) VALUES(?,?,?,?)', [hash('sha256', $tok), $userId, gmdate('Y-m-d H:i:s', time() + 30 * 86400), now()]);
    return $tok;
}
function myCompanyIds(?array $u): array { return $u ? array_column(all('SELECT id FROM enc_companies WHERE user_id=?', [$u['id']]), 'id') : []; }
function myWorkerIds(?array $u): array { return $u ? array_column(all('SELECT id FROM enc_workers WHERE user_id=?', [$u['id']]), 'id') : []; }
function ownCompany(array $u, string $id): array {
    $c = one('SELECT * FROM enc_companies WHERE id=?' . forUpdate(), [$id]);
    if (!$c || ($c['user_id'] !== $u['id'] && !$u['is_admin'])) throw new ApiError('NAO_AUTORIZADO', 403);
    return $c;
}
function ownVacancy(array $u, string $vid): array {
    $v = one('SELECT * FROM enc_vacancies WHERE id=?', [$vid]);
    if (!$v) throw new ApiError('Vaga não encontrada.', 404);
    ownCompany($u, $v['company_id']);
    return $v;
}
const NAME_SKIP = ['de', 'da', 'do', 'das', 'dos', 'e', 'ltda', 'me', 'epp', 'sa', 's/a', 'eireli', '&', '-'];
/** só as duas primeiras iniciais — o que aparece antes do desbloqueio pago */
function initials(?string $n): string {
    $p = array_values(array_filter(preg_split('/\s+/', trim((string)$n)) ?: [], fn($w) => $w !== '' && !in_array(mb_strtolower($w), NAME_SKIP, true)));
    if (!$p) return '?';
    return mb_strtoupper(mb_substr($p[0], 0, 1)) . '.' . (isset($p[1]) ? ' ' . mb_strtoupper(mb_substr($p[1], 0, 1)) . '.' : '');
}
function pubName(string $n): string { return initials($n); }
/** troca o nome (e as palavras próprias dele) pelas iniciais dentro de textos livres */
function maskName(?string $text, string $nome): string {
    $text = (string)$text; if ($text === '' || trim($nome) === '') return $text;
    $ini = initials($nome);
    $text = str_ireplace($nome, $ini, $text);
    $generic = ['construtora', 'engenharia', 'obras', 'construcoes', 'construções', 'comercio', 'comércio', 'servicos', 'serviços', 'industria', 'indústria', 'empresa', 'grupo', 'brasil', 'incorporadora', 'edificacoes', 'edificações'];
    foreach (preg_split('/\s+/', $nome) ?: [] as $w) {
        $w = trim($w, ".,;:()"); if (mb_strlen($w) < 4 || in_array(mb_strtolower($w), array_merge($generic, NAME_SKIP), true)) continue;
        $text = preg_replace('/\b' . preg_quote($w, '/') . '\b/iu', mb_strtoupper(mb_substr($w, 0, 1)) . '.', $text);
    }
    return $text;
}
/** CPF: só dígitos e dígitos verificadores válidos */
function cpfValido(string $c): ?string {
    $c = preg_replace('/\D/', '', $c);
    if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) return null;
    for ($t = 9; $t < 11; $t++) { $d = 0; for ($i = 0; $i < $t; $i++) $d += (int)$c[$i] * (($t + 1) - $i); $d = ((10 * $d) % 11) % 10; if ((int)$c[$t] !== $d) return null; }
    return $c;
}
/** data de nascimento (AAAA-MM-DD ou DD/MM/AAAA) com idade mínima de 16 anos */
function nascValido(string $d): ?string {
    $d = trim($d);
    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $d, $m)) $d = "$m[3]-$m[2]-$m[1]";
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
    $idade = (int)((time() - strtotime($d . ' UTC')) / (365.25 * 86400));
    return ($idade >= 16 && $idade <= 90) ? $d : null;
}
const MUDANCA = ['sim', 'nao', 'depende'];
function clientIp(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64); }
