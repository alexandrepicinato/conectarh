CREATE TABLE IF NOT EXISTS saas_planos (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, codigo VARCHAR(40) NOT NULL UNIQUE, nome VARCHAR(100) NOT NULL,
 valor_centavos INT NOT NULL DEFAULT 0, modelo_cobranca VARCHAR(20) NOT NULL DEFAULT 'fixo', obras_incluidas INT NOT NULL DEFAULT 1, valor_obra_extra_centavos INT NOT NULL DEFAULT 0, max_obras INT NOT NULL DEFAULT 1, max_usuarios INT NOT NULL DEFAULT 3,
 custos TINYINT NOT NULL DEFAULT 0, qualidade TINYINT NOT NULL DEFAULT 1, diario TINYINT NOT NULL DEFAULT 1, financeiro TINYINT NOT NULL DEFAULT 1, armazenamento_gb DECIMAL(10,3) NOT NULL DEFAULT 1, dias_trial INT NOT NULL DEFAULT 14, ativo TINYINT NOT NULL DEFAULT 1,
 publico TINYINT NOT NULL DEFAULT 1, posicao INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS saas_empresas (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(160) NOT NULL, slug VARCHAR(60) NOT NULL UNIQUE,
 email VARCHAR(190) NOT NULL, documento VARCHAR(30) NULL, telefone VARCHAR(40) NULL, faturamento_json TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'ativa',
 criado_em DATETIME NOT NULL, atualizado_em DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS saas_assinaturas (
 empresa_id BIGINT NOT NULL PRIMARY KEY, plano_id BIGINT NOT NULL, status VARCHAR(20) NOT NULL,
 inicio DATETIME NOT NULL, fatura_ativa_id BIGINT NULL, trial_fim DATETIME NULL, vencimento DATETIME NULL, atualizado_em DATETIME NULL,
 CONSTRAINT fk_ass_empresa FOREIGN KEY (empresa_id) REFERENCES saas_empresas(id),
 CONSTRAINT fk_ass_plano FOREIGN KEY (plano_id) REFERENCES saas_planos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS saas_administradores (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(160) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
 senha_hash VARCHAR(255) NOT NULL, ativo TINYINT NOT NULL DEFAULT 1, criado_em DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS saas_faturas (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, empresa_id BIGINT NOT NULL, plano_id BIGINT NOT NULL,
 referencia CHAR(32) NOT NULL UNIQUE, valor_centavos INT NOT NULL, periodo_dias INT NOT NULL DEFAULT 30,
 status VARCHAR(20) NOT NULL DEFAULT 'pendente', criado_em DATETIME NOT NULL, pago_em DATETIME NULL,
 confirmado_por BIGINT NULL, calculo_json TEXT NULL, mp_preferencia VARCHAR(150) NULL, mp_checkout_url TEXT NULL, mp_payment_id VARCHAR(80) NULL, checkout_iniciado_em DATETIME NULL, observacao VARCHAR(500) NULL,
 CONSTRAINT fk_fatura_empresa FOREIGN KEY (empresa_id) REFERENCES saas_empresas(id),
 CONSTRAINT fk_fatura_plano FOREIGN KEY (plano_id) REFERENCES saas_planos(id),
 KEY ix_faturas_empresa (empresa_id, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS saas_auditoria (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, empresa_id BIGINT NULL, ator_tipo VARCHAR(20) NOT NULL,
 ator_id BIGINT NULL, acao VARCHAR(80) NOT NULL, dados_json TEXT NULL, ip_hash CHAR(64) NULL,
 criado_em DATETIME NOT NULL, KEY ix_audit_empresa (empresa_id, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS saas_meta (
 chave VARCHAR(120) NOT NULL PRIMARY KEY, valor LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS saas_signup_limites (
 chave CHAR(64) NOT NULL PRIMARY KEY, janela DATETIME NOT NULL, tentativas INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO saas_planos (id,codigo,nome,valor_centavos,max_obras,max_usuarios,custos,dias_trial,publico,posicao) VALUES
(1,'essencial','Essencial',0,1,3,0,0,1,1),
(2,'profissional','Profissional',9900,20,10,1,14,1,2),
(3,'empresarial','Empresarial',24900,100,50,1,14,1,3),
(4,'legado','Legado',0,0,0,1,0,0,4);
INSERT IGNORE INTO saas_meta (chave,valor) VALUES
('cadastros_abertos','1'), ('instrucoes_pagamento','Solicite os dados de pagamento ao suporte. Informe a referência da fatura ao pagar.'),
('contato_suporte',''),('nome_plataforma','PrazObra');

CREATE TABLE IF NOT EXISTS saas_pagamentos (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, mp_payment_id VARCHAR(80) NOT NULL UNIQUE,
 fatura_id BIGINT NOT NULL, status VARCHAR(30) NOT NULL, valor_centavos INT NOT NULL,
 criado_em DATETIME NOT NULL, atualizado_em DATETIME NOT NULL,
 KEY ix_pag_fatura (fatura_id), FOREIGN KEY (fatura_id) REFERENCES saas_faturas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO saas_meta (chave,valor) VALUES ('mp_habilitado','0'),('mp_ambiente','sandbox'),('mp_base_url','');
CREATE TABLE IF NOT EXISTS saas_webhook_fila (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, chave CHAR(64) NOT NULL UNIQUE,
 mp_payment_id VARCHAR(80) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pendente',
 tentativas INT NOT NULL DEFAULT 0, erro VARCHAR(300) NULL, criado_em DATETIME NOT NULL,
 proxima_tentativa DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS qualidade_modelos (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, empresa_id BIGINT NOT NULL, tipo VARCHAR(3) NOT NULL,
 nome VARCHAR(160) NOT NULL, versao INT NOT NULL DEFAULT 1, itens_json MEDIUMTEXT NOT NULL,
 ativo TINYINT NOT NULL DEFAULT 1, criado_por BIGINT NULL, criado_em DATETIME NOT NULL,
 KEY ix_modelos_empresa (empresa_id,tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qualidade_fichas (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, projeto_id BIGINT NOT NULL, tipo VARCHAR(3) NOT NULL,
 modelo_id BIGINT NOT NULL, modelo_snapshot MEDIUMTEXT NOT NULL, codigo VARCHAR(80) NOT NULL,
 descricao VARCHAR(300) NOT NULL, local_aplicacao VARCHAR(200) NULL, fornecedor VARCHAR(190) NULL,
 lote_material VARCHAR(100) NULL, quantidade DECIMAL(14,3) NULL, unidade VARCHAR(30) NULL,
 data DATE NOT NULL, itens_json MEDIUMTEXT NOT NULL, observacao TEXT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'rascunho', criado_por BIGINT NOT NULL, responsavel_id BIGINT NULL,
 finalizado_em DATETIME NULL, criado_em DATETIME NOT NULL, atualizado_em DATETIME NULL,
 KEY ix_fichas_projeto (projeto_id,tipo,data)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qualidade_historico (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, ficha_id BIGINT NOT NULL, usuario_id BIGINT NOT NULL,
 acao VARCHAR(40) NOT NULL, dados_json MEDIUMTEXT NULL, criado_em DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS diarios_obra (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, projeto_id BIGINT NOT NULL, data DATE NOT NULL,
 clima VARCHAR(40) NULL, atividades TEXT NULL, ocorrencias TEXT NULL, equipe_json TEXT NULL,
 equipamentos TEXT NULL, visitantes TEXT NULL, observacao TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'rascunho',
 criado_por BIGINT NOT NULL, criado_em DATETIME NOT NULL, atualizado_em DATETIME NULL,
 UNIQUE KEY uk_diario_data (projeto_id,data)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS app_arquivos (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, empresa_id BIGINT NOT NULL, projeto_id BIGINT NOT NULL,
 entidade VARCHAR(30) NOT NULL, registro_id BIGINT NOT NULL, nome_original VARCHAR(200) NOT NULL,
 nome_interno CHAR(64) NOT NULL UNIQUE, mime VARCHAR(100) NOT NULL, tamanho BIGINT NOT NULL,
 criado_por BIGINT NOT NULL, criado_em DATETIME NOT NULL, excluido_em DATETIME NULL,
 KEY ix_arquivos_empresa (empresa_id,excluido_em), KEY ix_arquivo_vinculo (projeto_id,entidade,registro_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS financeiro_lancamentos (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, projeto_id BIGINT NOT NULL, tipo VARCHAR(10) NOT NULL,
 descricao VARCHAR(300) NOT NULL, categoria VARCHAR(100) NULL, favorecido VARCHAR(190) NULL,
 documento VARCHAR(100) NULL, emissao DATE NOT NULL, vencimento DATE NOT NULL, valor DECIMAL(16,2) NOT NULL,
 cancelado TINYINT NOT NULL DEFAULT 0, origem VARCHAR(20) NOT NULL DEFAULT 'manual', referencia_externa VARCHAR(100) NULL,
 criado_por BIGINT NULL, criado_em DATETIME NOT NULL, atualizado_em DATETIME NULL,
 UNIQUE KEY uk_fin_referencia (projeto_id,origem,referencia_externa), KEY ix_fin_data (projeto_id,vencimento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS financeiro_baixas (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, lancamento_id BIGINT NOT NULL, valor DECIMAL(16,2) NOT NULL,
 data DATE NOT NULL, forma VARCHAR(50) NULL, observacao VARCHAR(500) NULL,
 criado_por BIGINT NOT NULL, criado_em DATETIME NOT NULL, estornado_em DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
