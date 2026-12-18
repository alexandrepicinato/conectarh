<?php
// Entrada pública da API fora de /api para evitar colisões com rotas da hospedagem.
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Planora-API: 2.0.5');
try {
  foreach (['api/index.php', 'api/lib/bootstrap.php', 'api/lib/routes.php', 'api/config.php'] as $file) {
    if (!is_file(__DIR__ . '/' . $file)) {
      http_response_code(503);
      echo json_encode(['erro' => 'Arquivos da API incompletos. Reenvie a pasta api/ e planora-api.php do pacote completo.'], JSON_UNESCAPED_UNICODE);
      exit;
    }
  }
  require __DIR__ . '/api/index.php';
} catch (Throwable $e) {
  error_log('Planora entrada API: ' . $e->getMessage());
  http_response_code(503);
  echo json_encode(['erro' => 'Não foi possível iniciar a API. Confira a configuração do PHP e os registros da hospedagem.'], JSON_UNESCAPED_UNICODE);
}
