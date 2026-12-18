-- Planora - Gestão Visual de Obras
-- Esquema MySQL 5.7+ / MariaDB 10.3+ (utf8mb4). Importe este arquivo primeiro.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS usuarios (
  id BIGINT NOT NULL AUTO_INCREMENT,
  nome VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL,
  senha_hash VARCHAR(255) NULL,
  cargo VARCHAR(120) NULL,
  setor VARCHAR(120) NULL,
  telefone VARCHAR(40) NULL,
  foto_url VARCHAR(500) NULL,
  permissao VARCHAR(30) NOT NULL DEFAULT 'normal',
  permissao_incorporacao VARCHAR(30) NOT NULL DEFAULT 'no_access',
  permissao_custos VARCHAR(30) NOT NULL DEFAULT 'no_access',
  permissao_dashboard VARCHAR(255) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS secoes (
  id BIGINT NOT NULL AUTO_INCREMENT,
  nome VARCHAR(120) NOT NULL,
  posicao INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS projetos (
  id BIGINT NOT NULL AUTO_INCREMENT,
  secao_id BIGINT NULL,
  nome VARCHAR(190) NOT NULL,
  descricao TEXT NULL,
  etapa VARCHAR(30) NOT NULL DEFAULT 'construction',
  tipo_cronograma VARCHAR(20) NOT NULL DEFAULT 'lob',
  tipologia VARCHAR(60) NULL,
  categoria VARCHAR(60) NULL,
  area_total DECIMAL(14,2) NULL,
  endereco VARCHAR(400) NULL,
  latitude DECIMAL(12,8) NULL,
  longitude DECIMAL(12,8) NULL,
  imagem_url VARCHAR(600) NULL,
  linhas_por_lote INT NOT NULL DEFAULT 1,
  inicio DATE NULL,
  fim DATE NULL,
  tipo_entrega VARCHAR(60) NULL,
  data_entrega DATE NULL,
  arquivado_em DATETIME NULL,
  criado_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_projetos_secao (secao_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS projeto_membros (
  projeto_id BIGINT NOT NULL,
  usuario_id BIGINT NOT NULL,
  PRIMARY KEY (projeto_id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS projeto_visitas (
  usuario_id BIGINT NOT NULL,
  projeto_id BIGINT NOT NULL,
  visitado_em DATETIME NOT NULL,
  PRIMARY KEY (usuario_id, projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS grupos_lotes (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  nome VARCHAR(160) NOT NULL,
  posicao INT NOT NULL DEFAULT 0,
  linhas_por_lote INT NOT NULL DEFAULT 1,
  cor VARCHAR(20) NULL,
  PRIMARY KEY (id),
  KEY ix_grupos_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lotes (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  grupo_id BIGINT NULL,
  nome VARCHAR(190) NOT NULL,
  posicao INT NOT NULL DEFAULT 0,
  area DECIMAL(14,2) NULL,
  tag VARCHAR(60) NULL,
  PRIMARY KEY (id),
  KEY ix_lotes_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pacotes (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  nome VARCHAR(190) NOT NULL,
  cor VARCHAR(20) NULL,
  posicao INT NOT NULL DEFAULT 0,
  unidade VARCHAR(30) NULL,
  servicos_json LONGTEXT NULL,
  dependencias_servicos_json LONGTEXT NULL,
  PRIMARY KEY (id),
  KEY ix_pacotes_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS atividades (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  lote_id BIGINT NOT NULL,
  pacote_id BIGINT NULL,
  nome VARCHAR(190) NULL,
  linha INT NOT NULL DEFAULT 1,
  inicio DATE NOT NULL,
  fim DATE NOT NULL,
  duracao DECIMAL(10,3) NOT NULL DEFAULT 1,
  perc_realizado DECIMAL(7,3) NOT NULL DEFAULT 0,
  perc_previsto DECIMAL(7,3) NOT NULL DEFAULT 0,
  perc_base DECIMAL(7,3) NOT NULL DEFAULT 0,
  base_inicio DATE NULL,
  base_fim DATE NULL,
  base_duracao DECIMAL(10,3) NULL,
  real_inicio DATE NULL,
  real_fim DATE NULL,
  real_duracao DECIMAL(10,3) NULL,
  parte INT NULL,
  partes_json TEXT NULL,
  quantidade_total DECIMAL(14,3) NULL,
  quantidade_realizada DECIMAL(14,3) NULL,
  unidade VARCHAR(20) NULL,
  peso_orcamento TINYINT(1) NOT NULL DEFAULT 1,
  responsavel_id BIGINT NULL,
  bloqueada TINYINT(1) NOT NULL DEFAULT 0,
  observacao TEXT NULL,
  PRIMARY KEY (id),
  KEY ix_atividades_projeto (projeto_id),
  KEY ix_atividades_lote (lote_id),
  KEY ix_atividades_pacote (pacote_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dependencias (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  atividade_id BIGINT NOT NULL,
  predecessora_id BIGINT NOT NULL,
  atributo_precedencia VARCHAR(10) NOT NULL DEFAULT 'end',
  atributo_base VARCHAR(10) NOT NULL DEFAULT 'start_at',
  operacao VARCHAR(10) NOT NULL DEFAULT 'after',
  atraso INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY ix_dep_projeto (projeto_id),
  KEY ix_dep_atividade (atividade_id),
  KEY ix_dep_predecessora (predecessora_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS calendarios (
  projeto_id BIGINT NOT NULL,
  inicio_mes INT NULL,
  inicio_ano INT NULL,
  fim_mes INT NULL,
  fim_ano INT NULL,
  seg TINYINT(1) NOT NULL DEFAULT 1,
  ter TINYINT(1) NOT NULL DEFAULT 1,
  qua TINYINT(1) NOT NULL DEFAULT 1,
  qui TINYINT(1) NOT NULL DEFAULT 1,
  sex TINYINT(1) NOT NULL DEFAULT 1,
  sab TINYINT(1) NOT NULL DEFAULT 0,
  dom TINYINT(1) NOT NULL DEFAULT 0,
  feriados_json LONGTEXT NULL,
  dias_uteis_extras_json LONGTEXT NULL,
  PRIMARY KEY (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicoes (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  data DATE NOT NULL,
  avanco_realizado DECIMAL(7,3) NULL,
  avanco_previsto DECIMAL(7,3) NULL,
  avanco_base DECIMAL(7,3) NULL,
  criado_por BIGINT NULL,
  criado_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_medicoes_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicao_itens (
  id BIGINT NOT NULL AUTO_INCREMENT,
  medicao_id BIGINT NOT NULL,
  atividade_id BIGINT NOT NULL,
  perc_realizado DECIMAL(7,3) NOT NULL DEFAULT 0,
  real_inicio DATE NULL,
  real_fim DATE NULL,
  motivo_atraso VARCHAR(190) NULL,
  observacao TEXT NULL,
  PRIMARY KEY (id),
  KEY ix_medicao_itens_medicao (medicao_id),
  KEY ix_medicao_itens_atividade (atividade_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS datas_marco (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  nome VARCHAR(190) NOT NULL,
  data DATE NOT NULL,
  cor VARCHAR(20) NULL,
  atividade_id BIGINT NULL,
  visivel TINYINT(1) NOT NULL DEFAULT 1,
  da_incorporacao TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY ix_marcos_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS versoes (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  tipo VARCHAR(20) NOT NULL DEFAULT 'backup',
  nome VARCHAR(190) NOT NULL,
  descricao TEXT NULL,
  ativa TINYINT(1) NOT NULL DEFAULT 0,
  criado_por BIGINT NULL,
  criado_em DATETIME NULL,
  snapshot LONGTEXT NULL,
  PRIMARY KEY (id),
  KEY ix_versoes_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS metas (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  mes DATE NOT NULL,
  meta_perc DECIMAL(7,3) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY ix_metas_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recursos (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  nome VARCHAR(160) NOT NULL,
  unidade VARCHAR(30) NULL,
  PRIMARY KEY (id),
  KEY ix_recursos_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS equipe_basica (
  id BIGINT NOT NULL AUTO_INCREMENT,
  pacote_id BIGINT NOT NULL,
  recurso_id BIGINT NOT NULL,
  quantidade DECIMAL(10,2) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY ix_equipe_pacote (pacote_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS responsaveis (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  nome VARCHAR(160) NOT NULL,
  empresa VARCHAR(160) NULL,
  usuario_id BIGINT NULL,
  PRIMARY KEY (id),
  KEY ix_resp_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS macrofluxos (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  nome VARCHAR(190) NOT NULL,
  metodo VARCHAR(20) NOT NULL DEFAULT 'zero',
  etapas_json LONGTEXT NULL,
  criado_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_macro_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tarefas_semanais (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  semana_inicio DATE NOT NULL,
  atividade_id BIGINT NULL,
  nome VARCHAR(255) NULL,
  lote_id BIGINT NULL,
  responsaveis_json TEXT NULL,
  inicio DATE NULL,
  fim DATE NULL,
  previsto_semana DECIMAL(7,3) NULL,
  realizado_semana DECIMAL(7,3) NULL,
  concluida TINYINT(1) NOT NULL DEFAULT 0,
  motivo_atraso VARCHAR(190) NULL,
  observacao TEXT NULL,
  PRIMARY KEY (id),
  KEY ix_tarefas_projeto_semana (projeto_id, semana_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS planos_acao (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  semana_inicio DATE NOT NULL,
  texto TEXT NULL,
  atualizado_em DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_plano_semana (projeto_id, semana_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restricao_etapas (
  id BIGINT NOT NULL AUTO_INCREMENT,
  nome VARCHAR(80) NOT NULL,
  fase VARCHAR(20) NOT NULL DEFAULT 'unstarted',
  posicao INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS etiquetas (
  id BIGINT NOT NULL AUTO_INCREMENT,
  nome VARCHAR(120) NOT NULL,
  cor VARCHAR(20) NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restricoes (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  etapa_id BIGINT NOT NULL,
  titulo VARCHAR(400) NOT NULL,
  descricao TEXT NULL,
  prazo DATE NULL,
  concluido_em DATE NULL,
  atividade_id BIGINT NULL,
  pacote_id BIGINT NULL,
  lote_id BIGINT NULL,
  qtd_comentarios INT NOT NULL DEFAULT 0,
  criado_por BIGINT NULL,
  criado_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_restricoes_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restricao_etiquetas (
  restricao_id BIGINT NOT NULL,
  etiqueta_id BIGINT NOT NULL,
  PRIMARY KEY (restricao_id, etiqueta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restricao_responsaveis (
  restricao_id BIGINT NOT NULL,
  usuario_id BIGINT NOT NULL,
  PRIMARY KEY (restricao_id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restricao_checklist (
  id BIGINT NOT NULL AUTO_INCREMENT,
  restricao_id BIGINT NOT NULL,
  texto VARCHAR(400) NOT NULL,
  feito TINYINT(1) NOT NULL DEFAULT 0,
  posicao INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY ix_check_restricao (restricao_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restricao_comentarios (
  id BIGINT NOT NULL AUTO_INCREMENT,
  restricao_id BIGINT NOT NULL,
  usuario_id BIGINT NULL,
  texto TEXT NOT NULL,
  criado_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_coment_restricao (restricao_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restricao_historico (
  id BIGINT NOT NULL AUTO_INCREMENT,
  restricao_id BIGINT NOT NULL,
  usuario_id BIGINT NULL,
  texto VARCHAR(400) NOT NULL,
  criado_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_hist_restricao (restricao_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orcamento_categorias (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  nome VARCHAR(160) NOT NULL,
  tipo VARCHAR(20) NOT NULL DEFAULT 'orcamento',
  principal TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY ix_orccat_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orcamentos (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  categoria_id BIGINT NULL,
  nome VARCHAR(255) NOT NULL,
  origem_erp TINYINT(1) NOT NULL DEFAULT 0,
  criado_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_orc_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orcamento_itens (
  id BIGINT NOT NULL AUTO_INCREMENT,
  orcamento_id BIGINT NOT NULL,
  codigo VARCHAR(60) NULL,
  descricao VARCHAR(400) NOT NULL,
  nivel INT NOT NULL DEFAULT 1,
  tipo_grupo VARCHAR(40) NULL,
  material DECIMAL(16,2) NOT NULL DEFAULT 0,
  mao_obra DECIMAL(16,2) NOT NULL DEFAULT 0,
  total DECIMAL(16,2) NOT NULL DEFAULT 0,
  nivel_peso VARCHAR(20) NULL,
  vinculos_json TEXT NULL,
  atualizado_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_orcitens_orcamento (orcamento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contratos (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  numero VARCHAR(60) NULL,
  fornecedor VARCHAR(190) NOT NULL,
  objeto VARCHAR(400) NULL,
  pacote_id BIGINT NULL,
  valor DECIMAL(16,2) NOT NULL DEFAULT 0,
  medido DECIMAL(16,2) NOT NULL DEFAULT 0,
  inicio DATE NULL,
  fim DATE NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'ativo',
  PRIMARY KEY (id),
  KEY ix_contratos_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custos_reais (
  id BIGINT NOT NULL AUTO_INCREMENT,
  projeto_id BIGINT NOT NULL,
  mes DATE NOT NULL,
  pacote_id BIGINT NULL,
  descricao VARCHAR(255) NULL,
  valor DECIMAL(16,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY ix_custos_projeto (projeto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notificacoes (
  id BIGINT NOT NULL AUTO_INCREMENT,
  usuario_id BIGINT NULL,
  projeto_id BIGINT NULL,
  modulo VARCHAR(80) NULL,
  texto VARCHAR(400) NOT NULL,
  lida TINYINT(1) NOT NULL DEFAULT 0,
  criado_em DATETIME NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ideias (
  id BIGINT NOT NULL AUTO_INCREMENT,
  titulo VARCHAR(255) NOT NULL,
  descricao TEXT NULL,
  votos INT NOT NULL DEFAULT 0,
  autor_id BIGINT NULL,
  criado_em DATETIME NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS configuracoes (
  chave VARCHAR(120) NOT NULL,
  valor LONGTEXT NULL,
  PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Gestão de custos (fechamentos mensais, documentos do ERP, ajustes, motivos de desvio)
CREATE TABLE IF NOT EXISTS custos_analises (id BIGINT NOT NULL AUTO_INCREMENT, projeto_id BIGINT NOT NULL, mes DATE NOT NULL, revisao INT NOT NULL DEFAULT 1, ativa TINYINT(1) NOT NULL DEFAULT 1, tipo_importacao VARCHAR(10) NOT NULL DEFAULT 'xlsx', parametros_json TEXT NULL, unidades_json TEXT NULL, arquivo VARCHAR(255) NULL, criado_por BIGINT NULL, criado_em DATETIME NULL, PRIMARY KEY (id), KEY ix_custos_analises_projeto (projeto_id, mes)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS custos_documentos (id BIGINT NOT NULL AUTO_INCREMENT, analise_id BIGINT NOT NULL, unidade VARCHAR(160) NOT NULL DEFAULT '', eap VARCHAR(60) NOT NULL DEFAULT '', descricao VARCHAR(400) NULL, tipo VARCHAR(12) NOT NULL DEFAULT 'realizado', data_emissao DATE NULL, data_vencimento DATE NULL, data_pagamento DATE NULL, documento VARCHAR(80) NULL, titulo VARCHAR(80) NULL, credor VARCHAR(200) NULL, valor DECIMAL(16,2) NOT NULL DEFAULT 0, pago TINYINT(1) NOT NULL DEFAULT 0, considerar TINYINT(1) NOT NULL DEFAULT 1, PRIMARY KEY (id), KEY ix_custos_documentos_analise (analise_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS custos_ajustes (id BIGINT NOT NULL AUTO_INCREMENT, analise_id BIGINT NOT NULL, unidade VARCHAR(160) NOT NULL DEFAULT '', eap VARCHAR(60) NOT NULL DEFAULT '', descricao VARCHAR(400) NULL, valor DECIMAL(16,2) NOT NULL DEFAULT 0, criado_por BIGINT NULL, criado_em DATETIME NULL, PRIMARY KEY (id), KEY ix_custos_ajustes_analise (analise_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS custos_motivos (id BIGINT NOT NULL AUTO_INCREMENT, projeto_id BIGINT NOT NULL, unidade VARCHAR(160) NOT NULL DEFAULT '', eap VARCHAR(60) NOT NULL DEFAULT '', motivo VARCHAR(60) NULL, descricao VARCHAR(400) NULL, atualizado_por BIGINT NULL, atualizado_em DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY ux_custos_motivos (projeto_id, unidade, eap)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS custos_comentarios (id BIGINT NOT NULL AUTO_INCREMENT, analise_id BIGINT NOT NULL, unidade VARCHAR(160) NOT NULL DEFAULT '', eap VARCHAR(60) NOT NULL DEFAULT '', texto TEXT NOT NULL, usuario_id BIGINT NULL, criado_em DATETIME NULL, PRIMARY KEY (id), KEY ix_custos_comentarios_analise (analise_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS custos_api_lotes (id BIGINT NOT NULL AUTO_INCREMENT, projeto_id BIGINT NOT NULL, recebido_em DATETIME NULL, qtd INT NOT NULL DEFAULT 0, origem VARCHAR(120) NULL, dados LONGTEXT NULL, PRIMARY KEY (id), KEY ix_custos_api_lotes_projeto (projeto_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO restricao_etapas (id, nome, fase, posicao) VALUES
 (1, 'A Fazer', 'unstarted', 1), (2, 'Fazendo', 'started', 2), (3, 'Stand By', 'started', 3), (4, 'Completa', 'done', 4);

INSERT IGNORE INTO configuracoes (chave, valor) VALUES
 ('empresa_nome', 'Minha Construtora'),
 ('perm_contratos_visualizacao', '0'),
 ('perm_macrofluxo_normal', '0'),
 ('notificacoes_json', '{}'),
 ('integracao_json', '{}'),
 ('custos_schema_versao', '1'),
 ('custos_formula', 'prevision');

SET FOREIGN_KEY_CHECKS = 1;
