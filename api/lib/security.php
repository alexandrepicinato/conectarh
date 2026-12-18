<?php
declare(strict_types=1);

function password_validate(string $password): void {
  $r = ['valor'=>cfg_get('seguranca_json')];
  $cfg = json_decode((string)($r['valor'] ?? '{}'), true) ?: [];
  $min = max(6, min(128, (int)($cfg['min'] ?? 6)));
  if (strlen($password) < $min) json_error(400, 'A senha deve ter pelo menos ' . $min . ' caracteres.');
  if (strlen($password) > 72) json_error(400, 'A senha deve ter até 72 bytes.');
  if (!empty($cfg['letrasNumeros']) && (!preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password))) json_error(400, 'A senha deve conter letras e números.');
  if (!empty($cfg['especial']) && !preg_match('/[^a-zA-Z0-9]/', $password)) json_error(400, 'A senha deve conter um caractere especial.');
}

/** Contador por IP e conta, independente da sessão. Arquivos privados, fora da raiz pública. */
function auth_throttle(string $email): void {
  $dir = sys_get_temp_dir() . '/planora-login-' . substr(hash('sha256', dirname(__DIR__)), 0, 16);
  if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) json_error(503, 'Autenticação temporariamente indisponível.');
  $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'local');
  foreach (['ip:' . $ip => 60, 'conta:' . $email => 20] as $key => $limit) {
    $file = $dir . '/' . hash('sha256', $key) . '.json';
    $f = @fopen($file, 'c+');
    if (!$f || !flock($f, LOCK_EX)) { if ($f) fclose($f); json_error(503, 'Autenticação temporariamente indisponível.'); }
    @chmod($file, 0600);
    $data = json_decode(stream_get_contents($f), true) ?: ['since' => time(), 'count' => 0];
    if (time() - (int)$data['since'] >= 900) $data = ['since' => time(), 'count' => 0];
    $data['count']++;
    rewind($f); ftruncate($f, 0); fwrite($f, json_encode($data)); fflush($f); flock($f, LOCK_UN); fclose($f);
    if ($data['count'] > $limit) { header('Retry-After: ' . max(1, 900 - (time() - (int)$data['since']))); json_error(429, 'Muitas tentativas. Aguarde alguns minutos.'); }
  }
}
