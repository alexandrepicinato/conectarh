<?php
declare(strict_types=1);

function saas_exec_file(PDO $pdo, string $file): void {
  $sql = file_get_contents($file);
  if ($sql === false) throw new RuntimeException('Arquivo de estrutura indisponível.');
  $sql = preg_replace('/^\s*--.*$/m', '', $sql);
  foreach (preg_split('/;\s*\R/', $sql) as $part) if (trim($part) !== '') $pdo->exec(trim($part));
}

/** Migração repetível: adiciona isolamento às raízes; os filhos continuam vinculados à obra. */
function saas_migrate(PDO $pdo, string $root): void {
  if (!(int)$pdo->query("SELECT GET_LOCK('planora_saas_migration', 15)")->fetchColumn()) throw new RuntimeException('Outra atualização está em andamento.');
  try {
    if (!$pdo->query("SHOW TABLES LIKE 'usuarios'")->fetchColumn()) saas_exec_file($pdo, $root . '/instalacao/01_schema.sql');
    saas_exec_file($pdo, $root . '/instalacao/03_saas.sql');
    $pdo->exec("INSERT IGNORE INTO saas_empresas (id,nome,slug,email,status,criado_em) VALUES (1,'Empresa principal','principal','', 'ativa',NOW())");
    $pdo->exec("INSERT IGNORE INTO saas_assinaturas (empresa_id,plano_id,status,inicio) VALUES (1,4,'ativa',NOW())");
    foreach (['usuarios','projetos','secoes','etiquetas','restricao_etapas','notificacoes','ideias','configuracoes'] as $table) {
      if (!$pdo->query("SHOW COLUMNS FROM `$table` LIKE 'empresa_id'")->fetch()) {
        $pdo->exec("ALTER TABLE `$table` ADD empresa_id BIGINT NOT NULL DEFAULT 1");
      }
      if (!$pdo->query("SHOW INDEX FROM `$table` WHERE Key_name='ix_empresa'")->fetch()) $pdo->exec("ALTER TABLE `$table` ADD INDEX ix_empresa (empresa_id)");
      $pdo->exec("ALTER TABLE `$table` MODIFY empresa_id BIGINT NOT NULL");
    }
    $index = $pdo->query("SHOW INDEX FROM usuarios WHERE Key_name='uk_usuarios_email'")->fetchAll(PDO::FETCH_ASSOC);
    if (count($index) === 1) $pdo->exec('ALTER TABLE usuarios DROP INDEX uk_usuarios_email, ADD UNIQUE KEY uk_usuarios_email (empresa_id,email)');
    $primary = $pdo->query("SHOW INDEX FROM configuracoes WHERE Key_name='PRIMARY'")->fetchAll(PDO::FETCH_ASSOC);
    if (count($primary) === 1) $pdo->exec('ALTER TABLE configuracoes DROP PRIMARY KEY, ADD PRIMARY KEY (empresa_id,chave)');
    require_once __DIR__.'/cronograma_schema.php';
    cronograma_schema_ensure($pdo);
    $pdo->exec("INSERT INTO saas_meta (chave,valor) VALUES ('schema_version','2.0.0') ON DUPLICATE KEY UPDATE valor=VALUES(valor)");
  } finally { $pdo->query("SELECT RELEASE_LOCK('planora_saas_migration')"); }
}
