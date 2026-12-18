<?php
declare(strict_types=1);
// Fila de notificações. Cron (cPanel): * * * * * php /home/USUARIO/public_html/api/cron.php
// Sem acesso a cron de linha de comando: https://SEU-DOMINIO/api/cron.php?key=CHAVE_DO_CRON
define('ENCAIXA', true);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/billing.php';
require __DIR__ . '/lib/webpush.php';
require __DIR__ . '/lib/notify.php';
if (PHP_SAPI !== 'cli' && !hash_equals((string)cfg('cron_key', ''), (string)($_GET['key'] ?? '-'))) { http_response_code(403); exit; }
require_once __DIR__ . '/lib/migrate.php';
ensureSchema();
$n = runJobs(200, 50);
q('DELETE FROM enc_sessions WHERE expires_at<?', [now()]);
q('DELETE FROM enc_login_attempts WHERE at<?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
echo (PHP_SAPI === 'cli' ? '' : '') . "ok $n\n";
