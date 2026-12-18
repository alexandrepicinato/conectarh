<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/bootstrap.php';require __DIR__.'/mercadopago.php';
require __DIR__.'/storage.php';
try {saas_generate_due_invoices(100); storage_cleanup(200); echo 'Notificações conciliadas: '.mp_process_queue(20).PHP_EOL;}catch(Throwable $e){error_log('PrazObra cron: '.$e->getMessage());exit(1);}
