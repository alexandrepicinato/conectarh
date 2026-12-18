<?php
// Diagnóstico sem conexão com o banco e sem exposição de credenciais ou caminhos internos.
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$checks = [
  'php_compativel' => PHP_VERSION_ID >= 80100,
  'pdo_mysql' => extension_loaded('pdo_mysql'),
  'mbstring' => extension_loaded('mbstring'),
  'session' => extension_loaded('session'),
  'fileinfo' => extension_loaded('fileinfo'),
  'openssl' => extension_loaded('openssl'),
  'arquivos_api' => true,
];
foreach (['planora-api.php', 'api/index.php', 'api/config.php', 'api/lib/bootstrap.php', 'api/lib/routes.php', 'api/lib/access.php'] as $file) {
  if (!is_file(__DIR__ . '/' . $file)) $checks['arquivos_api'] = false;
}
$ok = !in_array(false, $checks, true);
http_response_code($ok ? 200 : 503);
echo json_encode(['sistema' => 'PrazObra', 'versao' => '2.0.5', 'ok' => $ok, 'verificacoes' => $checks,
  'proximo_passo' => $ok ? 'Abra planora-api.php?r=auth/me. A resposta deve ser JSON; sem login, usuario deve ser null.' : 'Confira os arquivos enviados e as extensões PHP no painel da hospedagem.',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
