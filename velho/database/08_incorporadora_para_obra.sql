-- =====================================================================================================================
-- Gestrix 4.4.112 · Migração da aba "Incorporadora" (tabelas inc_*) para uma obra comum do ObraOS
-- (revisado na 4.4.113: guarda quais lançamentos de pontos foram reapontados, para o 08b poder desfazer com exatidão)
--
-- ANTES: rode o database/08a_incorporadora_diagnostico.sql (somente leitura) e confira se está tudo "ok".
-- SE PRECISAR VOLTAR: database/08b_incorporadora_desfazer.sql (só logo após a migração, junto com os arquivos da 4.4.111).
--
-- O que faz (MariaDB / MySQL · phpMyAdmin › aba SQL › colar tudo e executar de uma vez):
--   1. cria a obra "Kimber Empreendimento" (código KIM), se ainda não existir;
--   2. copia as demandas da Incorporadora para a obra, com o histórico, o checklist e os comentários;
--   3. copia as notificações e o que cada pessoa já leu;
--   4. liga os anexos às demandas migradas (os arquivos continuam na mesma pasta do servidor: storage/manage);
--   5. copia as demandas recorrentes;
--   6. aponta os pontos já lançados para as demandas migradas (o ranking não muda);
--
-- O que NÃO faz:
--   - não apaga nem altera nenhuma tabela inc_* (ficam como cópia de segurança);
--   - não mexe nas demandas, pontos e anexos que já são do ObraOS.
--
-- Segurança:
--   - tudo dentro de uma transação: se algum comando falhar, nada fica pela metade;
--   - pode ser executado mais de uma vez: na segunda vez não faz nada e avisa no resultado;
--   - se o código da obra já for de outra obra, ou algum id de demanda já existir, não faz nada e avisa no resultado.
--
-- Ordem: 1º subir os arquivos da 4.4.112; 2º executar este SQL. O resultado aparece na última consulta ("resultado").
-- =====================================================================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET SESSION group_concat_max_len = 1000000;

-- ---------------------------------------------------------------------------------------------------------------------
-- 1) Parâmetros — altere aqui se quiser outro nome, código (até 10 letras/números) ou cidade
-- ---------------------------------------------------------------------------------------------------------------------
SET @obra_nome := 'Kimber Empreendimento';
SET @obra_codigo := 'KIM';
SET @obra_cidade := '';
SET @obra_uf := '';

-- ---------------------------------------------------------------------------------------------------------------------
-- 2) Preparação e conferências (nada é gravado nas tabelas do ObraOS aqui)
-- ---------------------------------------------------------------------------------------------------------------------
-- instalação em que ninguém usou recorrência na Incorporadora: garante a tabela para a cópia do passo 5 não falhar
CREATE TABLE IF NOT EXISTS inc_demanda_recorrencia LIKE demanda_recorrencia;

-- se já existe uma obra com este nome, usa o código dela
SET @cod := COALESCE((SELECT codigo FROM obra WHERE nome = @obra_nome COLLATE utf8mb4_unicode_ci ORDER BY ativo DESC, id LIMIT 1), @obra_codigo);
SET @agora := UTC_TIMESTAMP();
SET @hoje := DATE(CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '-03:00'));
SET @ja_migrada := (SELECT COUNT(*) FROM app_meta WHERE chave = 'inc_migrada_para_obra');
SET @codigo_ocupado := (SELECT COUNT(*) FROM obra WHERE codigo = @cod COLLATE utf8mb4_unicode_ci AND nome <> @obra_nome COLLATE utf8mb4_unicode_ci);
SET @ids_em_conflito := (SELECT COUNT(*) FROM inc_demanda i JOIN demanda d ON d.id = i.id);
SET @json_invalido := (SELECT COUNT(*) FROM inc_demanda WHERE JSON_VALID(dados) = 0);
SET @ok := IF(@ja_migrada = 0 AND @codigo_ocupado = 0 AND @ids_em_conflito = 0 AND @json_invalido = 0, 1, 0);
-- projeto interno da obra (é o que liga os anexos à obra): usa o que existir ou cria um identificador fixo
SET @pid := COALESCE((SELECT project_id FROM gx_project_links WHERE obra_codigo = @cod COLLATE utf8mb4_unicode_ci LIMIT 1), LOWER(MD5(CONCAT('gestrix:obra:', @cod))));

START TRANSACTION;

-- ---------------------------------------------------------------------------------------------------------------------
-- 3) Obra
-- ---------------------------------------------------------------------------------------------------------------------
INSERT INTO obra (codigo, nome, cidade, uf, tipo, ativo, criado_em)
SELECT @cod, @obra_nome, @obra_cidade, @obra_uf, 'obra', 1, @agora FROM DUAL
WHERE @ok = 1 AND NOT EXISTS (SELECT 1 FROM obra WHERE codigo = @cod COLLATE utf8mb4_unicode_ci);

UPDATE obra SET ativo = 1 WHERE @ok = 1 AND codigo = @cod COLLATE utf8mb4_unicode_ci AND ativo = 0;

INSERT INTO gx_projects (id, code, name, city, state, status, calendar, created_at, updated_at)
SELECT @pid, @cod, @obra_nome, NULLIF(@obra_cidade, ''), NULLIF(@obra_uf, ''), 'Planejamento', '5', @agora, @agora FROM DUAL
WHERE @ok = 1 AND NOT EXISTS (SELECT 1 FROM gx_projects WHERE id = @pid COLLATE utf8mb4_unicode_ci);

INSERT INTO gx_project_links (project_id, obra_codigo)
SELECT @pid, @cod FROM DUAL
WHERE @ok = 1 AND NOT EXISTS (SELECT 1 FROM gx_project_links WHERE obra_codigo = @cod COLLATE utf8mb4_unicode_ci);

-- ---------------------------------------------------------------------------------------------------------------------
-- 4) Demandas: mesmo id; o código passa de "E1-1001" para "KIM-1001"; o histórico ganha a linha da migração
-- ---------------------------------------------------------------------------------------------------------------------
INSERT INTO demanda (id, cod, responsavel, solicitante, criado_por, obra, status, prazo, dados, versao, criado_em, atualizado_em, atualizado_por)
SELECT i.id,
       CONCAT(@cod, '-', SUBSTRING_INDEX(i.cod, '-', -1)),
       i.responsavel, i.solicitante, i.criado_por, @cod, i.status, i.prazo,
       JSON_ARRAY_APPEND(
           JSON_SET(i.dados, '$.obra', @cod, '$.cod', CONCAT(@cod, '-', SUBSTRING_INDEX(i.cod, '-', -1))),
           '$.hist',
           JSON_OBJECT('t', CONCAT('Migrada da aba Incorporadora (era ', i.cod, ' · obra ', COALESCE(o.nome, i.obra, '—'), ' · empresa ', COALESCE(e.nome, 'sem empresa'), ')'), 'q', @hoje)),
       i.versao + 1, i.criado_em, i.atualizado_em, i.atualizado_por
FROM inc_demanda i
LEFT JOIN inc_obra o ON o.codigo = i.obra
LEFT JOIN inc_empresa e ON e.id = o.empresa_id
WHERE @ok = 1;

-- ---------------------------------------------------------------------------------------------------------------------
-- 5) Notificações, leituras, anexos e recorrências
-- ---------------------------------------------------------------------------------------------------------------------
INSERT INTO notificacao (id, chave, tipo, texto, dem, nivel, q, para, criado_por, criado_em)
SELECT n.id, n.chave, n.tipo, n.texto, n.dem, n.nivel, n.q, n.para, n.criado_por, n.criado_em
FROM inc_notificacao n
WHERE @ok = 1 AND NOT EXISTS (SELECT 1 FROM notificacao x WHERE x.id = n.id OR x.chave = n.chave);

INSERT INTO notificacao_lida (notif_id, login, lida_em)
SELECT l.notif_id, l.login, l.lida_em
FROM inc_notificacao_lida l
JOIN inc_notificacao i ON i.id = l.notif_id
JOIN notificacao n ON n.id = i.id AND n.chave = i.chave
WHERE @ok = 1 AND NOT EXISTS (SELECT 1 FROM notificacao_lida x WHERE x.notif_id = l.notif_id AND x.login = l.login);

INSERT INTO gx_manage_files (id, project_id, record_id, name, mime, size, sha256, created_by, created_at)
SELECT a.id, @pid, NULL, a.name, a.mime, a.size, a.sha256, a.created_by, a.created_at
FROM inc_anexo a
JOIN inc_demanda i ON i.id = a.demanda_id
WHERE @ok = 1 AND NOT EXISTS (SELECT 1 FROM gx_manage_files f WHERE f.id = a.id);

INSERT INTO gx_file_refs (file_id, kind, ref)
SELECT a.id, 'demanda', a.demanda_id
FROM inc_anexo a
JOIN inc_demanda i ON i.id = a.demanda_id
WHERE @ok = 1 AND NOT EXISTS (SELECT 1 FROM gx_file_refs r WHERE r.file_id = a.id);

INSERT INTO demanda_recorrencia (id, obra, titulo, responsavel, solicitante, modelo, regra, descricao_regra, antecedencia, inicio, proximo, gerar_em, fim, max_vezes, geradas, ultima_demanda, ativa, situacao, criado_por, criado_em, atualizado_em, encerrada_por)
SELECT r.id, @cod, r.titulo, r.responsavel, r.solicitante, JSON_SET(r.modelo, '$.obra', @cod), r.regra, r.descricao_regra, r.antecedencia, r.inicio, r.proximo, r.gerar_em, r.fim, r.max_vezes, r.geradas, r.ultima_demanda, r.ativa, r.situacao, r.criado_por, r.criado_em, r.atualizado_em, r.encerrada_por
FROM inc_demanda_recorrencia r
WHERE @ok = 1 AND NOT EXISTS (SELECT 1 FROM demanda_recorrencia x WHERE x.id = r.id);

-- ---------------------------------------------------------------------------------------------------------------------
-- 6) Pontos: a referência "inc:d1001" passa a ser o id da demanda ("d1001"). Os pontos e o ranking não mudam.
-- ---------------------------------------------------------------------------------------------------------------------
-- guarda os lançamentos reapontados (o 08b usa para desfazer, inclusive pontos de demandas que já não existem)
INSERT INTO app_meta (chave, valor, atualizado_em)
SELECT 'inc_migrada_pontos', x.ids, @agora FROM (SELECT COALESCE(GROUP_CONCAT(id), '') AS ids FROM evento_ponto WHERE dem LIKE 'inc:%') x
WHERE @ok = 1;

UPDATE evento_ponto SET dem = SUBSTRING(dem, 5) WHERE @ok = 1 AND dem LIKE 'inc:%';

-- ---------------------------------------------------------------------------------------------------------------------
-- 7) Fecha: telas abertas recarregam as demandas; marca a migração para não repetir
-- ---------------------------------------------------------------------------------------------------------------------
UPDATE app_meta SET valor = CAST(valor AS UNSIGNED) + 1, atualizado_em = @agora WHERE @ok = 1 AND chave = 'versao';

INSERT INTO app_meta (chave, valor, atualizado_em)
SELECT 'inc_migrada_para_obra', @cod, @agora FROM DUAL
WHERE @ok = 1;

COMMIT;

-- ---------------------------------------------------------------------------------------------------------------------
-- 8) Resultado — confira: demandas_na_obra deve ser igual a demandas_incorporadora (ou maior, se a obra já tinha demandas)
-- ---------------------------------------------------------------------------------------------------------------------
SELECT
    CASE
        WHEN @ok = 1 THEN CONCAT('MIGRAÇÃO CONCLUÍDA: Incorporadora -> obra ', @obra_nome, ' (', @cod, ')')
        WHEN @ja_migrada > 0 THEN 'NADA FEITO: a migração já tinha sido executada'
        WHEN @codigo_ocupado > 0 THEN CONCAT('NADA FEITO: o código ', @cod, ' já é de outra obra. Troque @obra_codigo no início do script')
        WHEN @ids_em_conflito > 0 THEN CONCAT('NADA FEITO: ', @ids_em_conflito, ' demanda(s) da Incorporadora têm o mesmo id de demandas do ObraOS')
        ELSE CONCAT('NADA FEITO: ', @json_invalido, ' demanda(s) da Incorporadora com dados inválidos')
    END AS resultado,
    (SELECT COUNT(*) FROM inc_demanda) AS demandas_incorporadora,
    (SELECT COUNT(*) FROM demanda WHERE obra = @cod COLLATE utf8mb4_unicode_ci) AS demandas_na_obra,
    (SELECT COUNT(*) FROM inc_anexo) AS anexos_incorporadora,
    (SELECT COUNT(*) FROM gx_manage_files WHERE project_id = @pid COLLATE utf8mb4_unicode_ci) AS anexos_na_obra,
    (SELECT COUNT(*) FROM inc_notificacao) AS notificacoes_incorporadora,
    (SELECT COUNT(*) FROM notificacao n JOIN demanda d ON d.id = n.dem WHERE d.obra = @cod COLLATE utf8mb4_unicode_ci) AS notificacoes_na_obra,
    (SELECT COUNT(*) FROM inc_demanda_recorrencia) AS recorrencias_incorporadora,
    (SELECT COUNT(*) FROM demanda_recorrencia WHERE obra = @cod COLLATE utf8mb4_unicode_ci) AS recorrencias_na_obra,
    (SELECT COUNT(*) FROM evento_ponto WHERE dem LIKE 'inc:%') AS pontos_ainda_com_referencia_antiga;
