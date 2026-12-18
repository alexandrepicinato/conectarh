-- Encaixa 4.0 — schema MySQL 5.7+/8.x · MariaDB 10.3+
-- Executado pelo instalador (install/). Idempotente: CREATE TABLE IF NOT EXISTS.
-- Cada comando termina em ";" no fim da linha (o instalador separa por isso).

CREATE TABLE IF NOT EXISTS enc_users (
  id CHAR(36) NOT NULL PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  pass_hash VARCHAR(255) NOT NULL,
  is_admin TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_sessions (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_sessions_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(64) NOT NULL,
  at DATETIME NOT NULL,
  KEY ix_attempts (email, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_companies (
  id CHAR(36) NOT NULL PRIMARY KEY,
  user_id CHAR(36) NULL,
  nome VARCHAR(160) NOT NULL,
  cidade VARCHAR(120) NOT NULL,
  tel VARCHAR(40) NULL,
  rating DECIMAL(3,1) NOT NULL DEFAULT 5.0,
  n_aval INT NOT NULL DEFAULT 0,
  plano VARCHAR(40) NULL,
  plano_ate DATETIME NULL,
  plano_saldo INT NOT NULL DEFAULT 0,
  creditos INT NOT NULL DEFAULT 0,
  segmento VARCHAR(120) NULL,
  porte VARCHAR(40) NULL,
  fundacao INT NULL,
  site VARCHAR(200) NULL,
  sobre TEXT NULL,
  areas LONGTEXT NULL,
  certificacoes LONGTEXT NULL,
  marcos LONGTEXT NULL,
  resp_nome VARCHAR(160) NULL,
  resp_cargo VARCHAR(120) NULL,
  resp_formacao VARCHAR(200) NULL,
  resp_registro VARCHAR(80) NULL,
  meta_dias INT NULL,
  resp_exp INT NULL,
  resp_sobre TEXT NULL,
  logo_url VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_companies_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_workers (
  id CHAR(36) NOT NULL PRIMARY KEY,
  user_id CHAR(36) NULL,
  creditos INT NOT NULL DEFAULT 0,
  nome VARCHAR(160) NOT NULL,
  funcao VARCHAR(120) NOT NULL,
  cidade VARCHAR(120) NOT NULL,
  exp INT NOT NULL DEFAULT 0,
  disponibilidade VARCHAR(40) NOT NULL DEFAULT 'Imediata',
  pretensao DECIMAL(12,2) NOT NULL DEFAULT 0,
  tel VARCHAR(40) NULL,
  cpf TINYINT(1) NOT NULL DEFAULT 0,
  tel_verif TINYINT(1) NOT NULL DEFAULT 0,
  foto TINYINT(1) NOT NULL DEFAULT 0,
  cv TINYINT(1) NOT NULL DEFAULT 0,
  video TINYINT(1) NOT NULL DEFAULT 0,
  skills TINYINT(1) NOT NULL DEFAULT 0,
  bio TINYINT(1) NOT NULL DEFAULT 0,
  rating DECIMAL(3,1) NOT NULL DEFAULT 0,
  n_aval INT NOT NULL DEFAULT 0,
  compar INT NOT NULL DEFAULT 0,
  concl INT NOT NULL DEFAULT 0,
  fotos LONGTEXT NULL,
  endossos LONGTEXT NULL,
  indicado_por VARCHAR(160) NULL,
  documento CHAR(11) NULL,
  nascimento DATE NULL,
  mudanca VARCHAR(20) NULL,
  resumo TEXT NULL,
  areas LONGTEXT NULL,
  conhecimentos LONGTEXT NULL,
  experiencias LONGTEXT NULL,
  cursos LONGTEXT NULL,
  foto_url VARCHAR(255) NULL,
  cv_key VARCHAR(255) NULL,
  video_key VARCHAR(255) NULL,
  doc_key VARCHAR(255) NULL,
  doc_status VARCHAR(12) NULL,
  doc_motivo VARCHAR(200) NULL,
  doc_em DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY ix_workers_user (user_id),
  KEY ix_workers_funcao (funcao),
  KEY ix_workers_documento (documento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_vacancies (
  id CHAR(36) NOT NULL PRIMARY KEY,
  company_id CHAR(36) NOT NULL,
  funcao VARCHAR(120) NOT NULL,
  cidade VARCHAR(120) NOT NULL,
  salario DECIMAL(12,2) NOT NULL DEFAULT 0,
  req VARCHAR(500) NULL,
  guarantee TINYINT(1) NOT NULL DEFAULT 0,
  urgente TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'aberta',
  areas LONGTEXT NULL,
  obra_id CHAR(36) NULL,
  beneficios LONGTEXT NULL,
  regime VARCHAR(30) NULL,
  jornada VARCHAR(120) NULL,
  qtd INT NULL,
  inicio_prev DATE NULL,
  duracao VARCHAR(60) NULL,
  exp_min INT NULL,
  descricao TEXT NULL,
  prazo DATE NULL,
  fechada_em DATETIME NULL,
  motivo_cancel VARCHAR(200) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_vacancies_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_interests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(20) NOT NULL,
  worker_id CHAR(36) NOT NULL,
  vacancy_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_interest (type, worker_id, vacancy_id),
  KEY ix_interest_vac (vacancy_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_favorites (
  company_id CHAR(36) NOT NULL,
  worker_id CHAR(36) NOT NULL,
  PRIMARY KEY (company_id, worker_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_settings (
  k VARCHAR(40) NOT NULL PRIMARY KEY,
  v LONGTEXT NOT NULL,
  updated_at DATETIME NOT NULL,
  updated_by CHAR(36) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_meta (
  k VARCHAR(40) NOT NULL PRIMARY KEY,
  v VARCHAR(190) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL,
  actor_id CHAR(36) NULL,
  actor_email VARCHAR(190) NULL,
  action VARCHAR(60) NOT NULL,
  detail LONGTEXT NULL,
  KEY ix_audit_at (at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_credit_ledger (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  company_id CHAR(36) NOT NULL,
  payer_worker_id CHAR(36) NOT NULL DEFAULT '',
  fonte VARCHAR(20) NOT NULL,
  delta INT NOT NULL DEFAULT 0,
  saldo INT NULL,
  motivo VARCHAR(255) NULL,
  ref LONGTEXT NULL,
  actor_id CHAR(36) NULL,
  actor_email VARCHAR(190) NULL,
  at DATETIME NOT NULL,
  KEY ix_ledger_company (company_id, at),
  KEY ix_ledger_worker (payer_worker_id, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_payment_orders (
  id CHAR(36) NOT NULL PRIMARY KEY,
  code VARCHAR(12) NOT NULL,
  company_id CHAR(36) NOT NULL,
  payer_worker_id CHAR(36) NOT NULL DEFAULT '',
  credit_quantity INT NOT NULL DEFAULT 0,
  tipo VARCHAR(20) NOT NULL,
  item VARCHAR(60) NOT NULL,
  ref_vacancy CHAR(36) NOT NULL DEFAULT '',
  ref_worker CHAR(36) NOT NULL DEFAULT '',
  valor DECIMAL(12,2) NOT NULL,
  descricao VARCHAR(255) NULL,
  meio VARCHAR(40) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  external_ref VARCHAR(120) NULL,
  motivo VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  confirmed_at DATETIME NULL,
  confirmed_by_email VARCHAR(190) NULL,
  canceled_at DATETIME NULL,
  UNIQUE KEY uq_orders_code (code),
  KEY ix_orders_company (company_id, status),
  KEY ix_orders_worker (payer_worker_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_payment_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(20) NOT NULL,
  payment_id VARCHAR(60) NOT NULL,
  order_id CHAR(36) NULL,
  status VARCHAR(30) NULL,
  amount DECIMAL(12,2) NULL,
  raw LONGTEXT NULL,
  at DATETIME NOT NULL,
  UNIQUE KEY uq_payment_event (provider, payment_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_messages (
  id CHAR(36) NOT NULL PRIMARY KEY,
  company_id CHAR(36) NOT NULL,
  worker_id CHAR(36) NOT NULL,
  vacancy_id CHAR(36) NOT NULL,
  from_role VARCHAR(20) NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_messages_thread (vacancy_id, worker_id, created_at),
  KEY ix_messages_company (company_id),
  KEY ix_messages_worker (worker_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_webhook_endpoints (
  id CHAR(36) NOT NULL PRIMARY KEY,
  url VARCHAR(500) NOT NULL,
  eventos LONGTEXT NOT NULL,
  secret VARCHAR(100) NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_webhook_deliveries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL,
  endpoint_id CHAR(36) NULL,
  url VARCHAR(500) NULL,
  evento VARCHAR(60) NULL,
  status_code INT NULL,
  ok TINYINT(1) NOT NULL DEFAULT 0,
  erro VARCHAR(255) NULL,
  KEY ix_deliveries_at (at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_push_subscriptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  endpoint VARCHAR(700) NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  p256dh VARCHAR(200) NOT NULL,
  auth VARCHAR(100) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_push_endpoint (endpoint_hash),
  KEY ix_push_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_jobs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(40) NOT NULL,
  payload LONGTEXT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  attempts INT NOT NULL DEFAULT 0,
  run_after DATETIME NOT NULL,
  locked_until DATETIME NULL,
  last_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_jobs_run (status, run_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_obras (
  id CHAR(36) NOT NULL PRIMARY KEY,
  company_id CHAR(36) NOT NULL,
  nome VARCHAR(160) NOT NULL,
  cidade VARCHAR(120) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'andamento',
  inicio DATE NULL,
  fim DATE NULL,
  areas LONGTEXT NULL,
  descricao TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_obras_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enc_reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  alvo_tipo VARCHAR(10) NOT NULL,
  alvo_id CHAR(36) NOT NULL,
  autor_tipo VARCHAR(10) NOT NULL,
  autor_id CHAR(36) NOT NULL,
  vacancy_id CHAR(36) NOT NULL,
  nota TINYINT NOT NULL,
  tags LONGTEXT NULL,
  comentario TEXT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_review (alvo_tipo, alvo_id, autor_id, vacancy_id),
  KEY ix_reviews_alvo (alvo_tipo, alvo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4.4: propostas (base do índice de aceitação e do tempo de contratação)
CREATE TABLE IF NOT EXISTS enc_proposals (
  id CHAR(36) NOT NULL PRIMARY KEY,
  company_id CHAR(36) NOT NULL,
  vacancy_id CHAR(36) NOT NULL,
  worker_id CHAR(36) NOT NULL,
  salario DECIMAL(12,2) NOT NULL DEFAULT 0,
  inicio DATE NULL,
  mensagem VARCHAR(1000) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'enviada',
  motivo VARCHAR(200) NULL,
  created_at DATETIME NOT NULL,
  respondida_em DATETIME NULL,
  KEY ix_proposals_company (company_id),
  KEY ix_proposals_worker (worker_id),
  KEY ix_proposals_vacancy (vacancy_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4.4.2/4.5.0: imagens enviadas (foto de perfil, logo, fotos do trabalho e projetos); path = chave no armazenamento
CREATE TABLE IF NOT EXISTS enc_uploads (
  id CHAR(36) NOT NULL PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  path VARCHAR(255) NOT NULL,
  kind VARCHAR(20) NOT NULL,
  bytes INT NOT NULL DEFAULT 0,
  driver VARCHAR(10) NOT NULL DEFAULT 'local',
  w INT NOT NULL DEFAULT 0,
  h INT NOT NULL DEFAULT 0,
  attached TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY ux_uploads_path (path),
  KEY ix_uploads_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4.6.0: códigos de confirmação do telefone (WhatsApp)
CREATE TABLE IF NOT EXISTS enc_phone_codes (
  id CHAR(36) NOT NULL PRIMARY KEY,
  worker_id CHAR(36) NOT NULL,
  tel VARCHAR(20) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  tentativas INT NOT NULL DEFAULT 0,
  expira_em DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_phone_worker (worker_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
