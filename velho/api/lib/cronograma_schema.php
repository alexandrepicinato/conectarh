<?php
declare(strict_types=1);
/** Migração idempotente: atividades têm nome próprio e pacote de trabalho opcional. */
function cronograma_schema_ensure(PDO $pdo): void {
  $version=$pdo->query("SELECT valor FROM saas_meta WHERE chave='cronograma_schema_version'")->fetchColumn();
  if ($version==='2.0.5') return;
  if (!(int)$pdo->query("SELECT GET_LOCK('prazobra_cronograma_schema',10)")->fetchColumn()) throw new RuntimeException('Atualização de atividades em andamento.');
  try {
    if (!$pdo->query("SHOW COLUMNS FROM atividades LIKE 'nome'")->fetch(PDO::FETCH_ASSOC)) $pdo->exec('ALTER TABLE atividades ADD COLUMN nome VARCHAR(190) NULL AFTER pacote_id');
    $package=$pdo->query("SHOW COLUMNS FROM atividades LIKE 'pacote_id'")->fetch(PDO::FETCH_ASSOC);
    if ($package && $package['Null']!=='YES') $pdo->exec('ALTER TABLE atividades MODIFY pacote_id BIGINT NULL');
    $pdo->exec("INSERT INTO saas_meta (chave,valor) VALUES ('cronograma_schema_version','2.0.5') ON DUPLICATE KEY UPDATE valor=VALUES(valor)");
  } finally { $pdo->query("SELECT RELEASE_LOCK('prazobra_cronograma_schema')"); }
}
