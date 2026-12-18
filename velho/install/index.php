<?php
declare(strict_types=1);
// Encaixa — instalador web: cria/atualiza o banco MySQL, o Superadmin e o api/config.php
session_start();
define('ENCAIXA', true);
const ROOT = __DIR__ . '/..';
const CFG = ROOT . '/api/config.php';
const LOCK = ROOT . '/api/install.lock';
require ROOT . '/api/lib/bootstrap.php';
require ROOT . '/api/lib/webpush.php';
require ROOT . '/api/lib/migrate.php';

header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$testMode = getenv('ENCAIXA_TEST') === '1';
$existing = is_file(CFG) ? (require CFG) : [];
$locked = is_file(LOCK);
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

$req = [
    ['PHP 8.2 ou superior', version_compare(PHP_VERSION, '8.2.0', '>='), PHP_VERSION],
    ['Extensão pdo_mysql', extension_loaded('pdo_mysql'), ''],
    ['Extensão openssl', extension_loaded('openssl'), ''],
    ['Extensão curl', extension_loaded('curl'), ''],
    ['Extensão mbstring', extension_loaded('mbstring'), ''],
    ['Pasta api/ gravável', is_writable(ROOT . '/api'), ''],
];
$reqOk = !in_array(false, array_column($req, 1), true);

$msg = null; $err = null; $done = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Sessão expirada. Recarregue a página.');
        if ($locked) throw new RuntimeException('Instalação bloqueada. Apague api/install.lock para reinstalar ou atualizar.');
        if (!$reqOk) throw new RuntimeException('Corrija os requisitos antes de continuar.');
        $P = fn($k) => trim((string)($_POST[$k] ?? ''));
        $driver = ($testMode && $P('driver') === 'sqlite') ? 'sqlite' : 'mysql';
        $db = $driver === 'sqlite' ? ['driver' => 'sqlite', 'path' => $P('db_path')]
            : ['driver' => 'mysql', 'host' => $P('db_host') ?: 'localhost', 'port' => (int)($P('db_port') ?: 3306), 'name' => $P('db_name'), 'user' => $P('db_user'),
               'pass' => ($_POST['db_pass'] ?? '') !== '' ? (string)$_POST['db_pass'] : ($existing['db']['pass'] ?? '')];
        if ($driver === 'mysql' && (!$db['name'] || !$db['user'])) throw new RuntimeException('Informe banco e usuário do MySQL.');
        $email = strtolower($P('admin_email')); $pass = (string)($_POST['admin_pass'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('E-mail do Superadmin inválido.');
        $appUrl = rtrim($P('app_url'), '/');
        if (!preg_match('#^https?://#', $appUrl)) throw new RuntimeException('Informe a URL pública do app (https://...).');

        // 1) conexão (cria o banco se o usuário tiver permissão)
        if ($driver === 'mysql') {
            $base = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port']);
            try { $pdo = new PDO($base . ';dbname=' . $db['name'], $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }
            catch (PDOException $e) {
                if ((int)$e->getCode() !== 1049 && !str_contains($e->getMessage(), '[1049]')) throw new RuntimeException('Não conectou ao MySQL: ' . $e->getMessage());
                $pdo = new PDO($base, $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $pdo->exec('CREATE DATABASE `' . str_replace('`', '', $db['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $pdo->exec('USE `' . str_replace('`', '', $db['name']) . '`');
            }
            $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        } else {
            $pdo = new PDO('sqlite:' . $db['path'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $ver = 'SQLite (teste)';
        }
        // 2) tabelas (CREATE TABLE IF NOT EXISTS — atualização preserva dados)
        $pdo->exec("CREATE TABLE IF NOT EXISTS enc_meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v VARCHAR(190) NOT NULL)" . ($driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
        [$nT, $added] = runMigrations($pdo, ROOT . '/api/schema.sql');

        // 3) config.php (mantém chaves já existentes numa atualização)
        $vapid = !empty($existing['vapid']['private_pem']) ? $existing['vapid'] : vapidGenerate() + ['subject' => 'mailto:' . $email];
        $config = [
            'db' => $db, 'app_url' => $appUrl,
            'cron_key' => $existing['cron_key'] ?? bin2hex(random_bytes(16)),
            'vapid' => $vapid,
            'mercadopago' => ['access_token' => $P('mp_token') ?: ($existing['mercadopago']['access_token'] ?? ''), 'webhook_secret' => $P('mp_secret') ?: ($existing['mercadopago']['webhook_secret'] ?? '')],
            'whatsapp' => ['provider' => $P('wa_provider') ?: ($existing['whatsapp']['provider'] ?? ''),
                'zapi_instance' => $P('zapi_instance') ?: ($existing['whatsapp']['zapi_instance'] ?? ''), 'zapi_token' => $P('zapi_token') ?: ($existing['whatsapp']['zapi_token'] ?? ''),
                'zapi_client_token' => $P('zapi_client_token') ?: ($existing['whatsapp']['zapi_client_token'] ?? ''),
                'meta_token' => $P('meta_token') ?: ($existing['whatsapp']['meta_token'] ?? ''), 'meta_phone_id' => $P('meta_phone_id') ?: ($existing['whatsapp']['meta_phone_id'] ?? ''),
                'meta_template' => $P('meta_template') ?: ($existing['whatsapp']['meta_template'] ?? 'encaixa_aviso'), 'meta_lang' => 'pt_BR'],
            'email' => ['resend_key' => $P('resend_key') ?: ($existing['email']['resend_key'] ?? ''), 'from' => $P('email_from') ?: ($existing['email']['from'] ?? '')],
        ];
        $php = "<?php\n// Gerado pelo instalador do Encaixa em " . gmdate('Y-m-d H:i') . " UTC. Não publique este arquivo.\nreturn " . var_export($config, true) . ";\n";
        if (file_put_contents(CFG, $php, LOCK_EX) === false) throw new RuntimeException('Não consegui gravar api/config.php.');
        @chmod(CFG, 0640);

        // 4) dados iniciais e Superadmin (via a mesma camada da API)
        $now = gmdate('Y-m-d H:i:s');
        $defs = json_decode((string)file_get_contents(ROOT . '/api/defaults.json'), true);
        $ins = $driver === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
        foreach (['billing', 'notif'] as $k) $pdo->prepare("$ins INTO enc_settings(k,v,updated_at) VALUES(?,?,?)")->execute([$k, json_encode($defs[$k], JSON_UNESCAPED_UNICODE), $now]);
        $pdo->prepare("$ins INTO enc_meta(k,v) VALUES('stamp','1')")->execute();
        $st = $pdo->prepare('SELECT id FROM enc_users WHERE email=?'); $st->execute([$email]); $uid = $st->fetchColumn();
        if ($uid) {
            if ($pass !== '') { if (strlen($pass) < 10) throw new RuntimeException('Senha do Superadmin: mínimo 10 caracteres.');
                $pdo->prepare('UPDATE enc_users SET is_admin=1, pass_hash=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $uid]); }
            else $pdo->prepare('UPDATE enc_users SET is_admin=1 WHERE id=?')->execute([$uid]);
        } else {
            if (strlen($pass) < 10) throw new RuntimeException('Senha do Superadmin: mínimo 10 caracteres.');
            $pdo->prepare('INSERT INTO enc_users(id,email,pass_hash,is_admin,created_at) VALUES(?,?,?,1,?)')->execute([uuid(), $email, password_hash($pass, PASSWORD_DEFAULT), $now]);
        }
        $pdo->prepare('INSERT INTO enc_audit_log(at,actor_email,action,detail) VALUES(?,?,?,?)')->execute([$now, $email, $existing ? 'sistema.atualizado' : 'sistema.instalado', json_encode(['versao' => APP_VERSION, 'banco' => $ver])]);
        file_put_contents(LOCK, gmdate('c') . "\n");
        $counts = [];
        foreach (['enc_companies' => 'empresas', 'enc_workers' => 'profissionais', 'enc_vacancies' => 'vagas', 'enc_users' => 'usuários'] as $t => $l) $counts[$l] = (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
        $done = ['ver' => $ver, 'tabelas' => $nT, 'added' => $added, 'counts' => $counts, 'cron' => $config['cron_key'], 'url' => $appUrl, 'update' => (bool)$existing];
    } catch (Throwable $e) { $err = $e->getMessage(); }
}
$E = $existing; $v = fn($k, $d = '') => $h($_POST[$k] ?? $d);
$guessUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . preg_replace('#/install/?.*$#', '', (string)($_SERVER['REQUEST_URI'] ?? ''));
?><!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Instalar Encaixa</title><link rel="icon" href="../icons/icon-192.png">
<style>
:root{--ink:#0F2236;--soft:#3A4F63;--paper:#F8F5EF;--line:#E4DDD0;--coral:#EE4F32;--teal:#0E8C72}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,Segoe UI,sans-serif;background:var(--paper);color:var(--ink)}
main{max-width:760px;margin:0 auto;padding:28px 18px 60px}.top{display:flex;gap:12px;align-items:center;margin-bottom:22px}
.mark{width:40px;height:40px;border-radius:11px;background:var(--coral);display:flex;align-items:center;justify-content:center;color:#fff;font-size:22px}
h1{font-size:22px;margin:0}h2{font-size:15px;margin:0 0 12px}.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px;margin-bottom:14px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.grid .w{grid-column:1/-1}label{display:block;font-size:11.5px;font-weight:700;color:var(--soft);text-transform:uppercase;letter-spacing:.04em;margin-bottom:5px}
input,select{width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:9px;font-size:14px;font-family:inherit}
.req{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--paper);font-size:14px}.ok{color:var(--teal);font-weight:700}.no{color:var(--coral);font-weight:700}
button{background:var(--teal);color:#fff;border:0;border-radius:10px;padding:13px 20px;font-weight:700;font-size:15px;cursor:pointer;width:100%}
.err{background:#FDF3F0;border:1px solid #E8A493;color:#8a2d18;border-radius:10px;padding:12px 14px;margin-bottom:14px}
.done{background:#D8EEE7;border:1px solid #9AD2C3;color:#0a5a49;border-radius:10px;padding:14px}
code{background:#F4F1EA;border-radius:6px;padding:2px 6px;font-size:12.5px;word-break:break-all}details summary{cursor:pointer;font-weight:700;font-size:14px}
@media(max-width:600px){.grid{grid-template-columns:1fr}}
</style></head><body><main>
<div class="top"><div class="mark">⚡</div><div><h1>Encaixa · instalação</h1><div style="font-size:13px;color:var(--soft)">versão <?= APP_VERSION ?><?= $E ? ' · atualização (dados preservados)' : '' ?></div></div></div>

<?php if ($done): ?>
  <div class="card done"><h2>✓ <?= $done['update'] ? 'Atualizado' : 'Instalado' ?></h2>
    <?= $h($done['ver']) ?> · <?= (int)$done['tabelas'] ?> tabelas verificadas<?= $done['added'] ? ' · ' . count($done['added']) . ' colunas novas' : '' ?> · <?php foreach ($done['counts'] as $k => $n) echo (int)$n . ' ' . $h($k) . ' · '; ?>Superadmin ativo</div>
  <div class="card"><h2>Falta pouco</h2>
    <div class="req"><span>Cron (a cada minuto)</span></div><p><code>php <?= $h(realpath(ROOT . '/api/cron.php')) ?></code><br><span style="font-size:13px;color:var(--soft)">sem cron: <code><?= $h($done['url']) ?>/api/cron.php?key=<?= $h($done['cron']) ?></code></span></p>
    <div class="req"><span>Webhook do Mercado Pago (evento Pagamentos)</span></div><p><code><?= $h($done['url']) ?>/api/?r=mp/webhook</code></p>
    <div class="req"><span>Segurança</span></div><p style="font-size:14px">Apague a pasta <code>install/</code> do servidor.</p>
    <p><a href="../" style="display:block;text-align:center;background:var(--coral);color:#fff;border-radius:10px;padding:13px;font-weight:700;text-decoration:none">Abrir o Encaixa</a></p></div>
<?php elseif ($locked): ?>
  <div class="card"><h2>Já instalado</h2><p style="font-size:14px">Para atualizar ou reinstalar, apague <code>api/install.lock</code> e recarregue esta página. Os dados existentes são preservados.</p><p><a href="../">Abrir o Encaixa</a></p></div>
<?php else: ?>
  <?php if ($err): ?><div class="err"><?= $h($err) ?></div><?php endif; ?>
  <div class="card"><h2>Requisitos</h2><?php foreach ($req as $r): ?><div class="req"><span><?= $h($r[0]) ?> <?= $r[2] ? '<span style="color:var(--soft)">(' . $h($r[2]) . ')</span>' : '' ?></span><span class="<?= $r[1] ? 'ok' : 'no' ?>"><?= $r[1] ? 'OK' : 'Falta' ?></span></div><?php endforeach; ?></div>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
    <?php if ($testMode): ?><input type="hidden" name="driver" value="<?= $v('driver') ?>"><input type="hidden" name="db_path" value="<?= $v('db_path') ?>"><?php endif; ?>
    <div class="card"><h2>Banco de dados MySQL</h2><div class="grid">
      <div><label>Servidor</label><input name="db_host" value="<?= $v('db_host', $E['db']['host'] ?? 'localhost') ?>"></div>
      <div><label>Porta</label><input name="db_port" value="<?= $v('db_port', (string)($E['db']['port'] ?? '3306')) ?>"></div>
      <div class="w"><label>Nome do banco</label><input name="db_name" value="<?= $v('db_name', $E['db']['name'] ?? '') ?>" placeholder="usuario_encaixa"></div>
      <div><label>Usuário</label><input name="db_user" value="<?= $v('db_user', $E['db']['user'] ?? '') ?>"></div>
      <div><label>Senha</label><input name="db_pass" type="password" placeholder="<?= !empty($E['db']['pass']) ? '(manter a atual)' : '' ?>"></div>
    </div></div>
    <div class="card"><h2>Superadmin e endereço</h2><div class="grid">
      <div class="w"><label>URL pública do app</label><input name="app_url" value="<?= $v('app_url', $E['app_url'] ?? $guessUrl) ?>"></div>
      <div><label>E-mail do Superadmin</label><input name="admin_email" type="email" value="<?= $v('admin_email') ?>"></div>
      <div><label>Senha (mín. 10)</label><input name="admin_pass" type="password" placeholder="<?= $E ? '(em branco = manter)' : '' ?>"></div>
    </div></div>
    <div class="card"><details><summary>Integrações (opcional — pode preencher depois no api/config.php)</summary><div class="grid" style="margin-top:14px">
      <div><label>Mercado Pago · Access Token</label><input name="mp_token" placeholder="<?= !empty($E['mercadopago']['access_token']) ? '(configurado)' : 'APP_USR-...' ?>"></div>
      <div><label>Mercado Pago · Assinatura secreta</label><input name="mp_secret" placeholder="<?= !empty($E['mercadopago']['webhook_secret']) ? '(configurado)' : '' ?>"></div>
      <div><label>WhatsApp</label><select name="wa_provider"><option value="">—</option><option value="zapi" <?= ($E['whatsapp']['provider'] ?? '') === 'zapi' ? 'selected' : '' ?>>Z-API</option><option value="meta" <?= ($E['whatsapp']['provider'] ?? '') === 'meta' ? 'selected' : '' ?>>Meta Cloud API</option></select></div>
      <div><label>Z-API · Instância</label><input name="zapi_instance"></div>
      <div><label>Z-API · Token</label><input name="zapi_token"></div>
      <div><label>Z-API · Client-Token</label><input name="zapi_client_token"></div>
      <div><label>Meta · Token</label><input name="meta_token"></div>
      <div><label>Meta · Phone Number ID</label><input name="meta_phone_id"></div>
      <div><label>Meta · Template</label><input name="meta_template" placeholder="encaixa_aviso"></div>
      <div><label>Resend · API Key</label><input name="resend_key"></div>
      <div class="w"><label>E-mail remetente</label><input name="email_from" placeholder="Encaixa &lt;avisos@seudominio.com.br&gt;"></div>
    </div></details></div>
    <button type="submit" <?= $reqOk ? '' : 'disabled' ?>><?= $E ? 'Atualizar banco' : 'Instalar' ?></button>
  </form>
<?php endif; ?>
</main></body></html>
