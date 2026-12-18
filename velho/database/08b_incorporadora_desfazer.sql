-- =====================================================================================================================
-- Gestrix 4.4.113 · DESFAZER a migração da Incorporadora (08_incorporadora_para_obra.sql)
--
-- Use SÓ se precisar voltar atrás logo depois de rodar o 08 — e junto com a volta dos arquivos da 4.4.111
-- (da 4.4.112 em diante não existe mais a aba Incorporadora: os dados voltam para as tabelas inc_*, mas só a 4.4.111 os mostra).
--
-- O que faz: tira da obra Kimber as demandas, notificações, leituras, anexos e recorrências que vieram da Incorporadora
-- (as tabelas inc_* continuam intactas com tudo), devolve aos pontos a referência "inc:" e apaga a marca da migração.
-- O que NÃO faz: não apaga a obra Kimber nem demandas criadas nela depois da migração; não mexe no resto do ObraOS.
--
-- Trava de segurança: se alguém já alterou alguma demanda migrada depois da migração, NÃO faz nada (a alteração se
-- perderia, porque a cópia das tabelas inc_* é a de antes). Para desfazer mesmo assim, troque @forcar para 1.
-- Tudo numa transação; o resultado aparece na última consulta.
-- =====================================================================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET @forcar := 0;

SET @cod := (SELECT valor FROM app_meta WHERE chave = 'inc_migrada_para_obra');
SET @migrada_em := (SELECT atualizado_em FROM app_meta WHERE chave = 'inc_migrada_para_obra');
SET @pontos := (SELECT valor FROM app_meta WHERE chave = 'inc_migrada_pontos');
SET @pid := (SELECT project_id FROM gx_project_links WHERE obra_codigo = @cod COLLATE utf8mb4_unicode_ci LIMIT 1);
SET @alteradas := (SELECT COUNT(*) FROM demanda d JOIN inc_demanda i ON i.id = d.id WHERE d.obra = @cod COLLATE utf8mb4_unicode_ci AND d.atualizado_em > @migrada_em);
SET @ok := IF(@cod IS NOT NULL AND (@alteradas = 0 OR @forcar = 1), 1, 0);

START TRANSACTION;

DELETE FROM notificacao_lida
WHERE @ok = 1 AND notif_id IN (SELECT n.id FROM inc_notificacao n JOIN notificacao x ON x.id = n.id AND x.chave = n.chave);

DELETE FROM notificacao
WHERE @ok = 1 AND EXISTS (SELECT 1 FROM inc_notificacao n WHERE n.id = notificacao.id AND n.chave = notificacao.chave);

DELETE FROM gx_file_refs
WHERE @ok = 1 AND kind = 'demanda' AND file_id IN (SELECT a.id FROM inc_anexo a);

DELETE FROM gx_manage_files
WHERE @ok = 1 AND project_id = @pid COLLATE utf8mb4_unicode_ci AND id IN (SELECT a.id FROM inc_anexo a);

DELETE FROM demanda_recorrencia
WHERE @ok = 1 AND obra = @cod COLLATE utf8mb4_unicode_ci AND id IN (SELECT r.id FROM inc_demanda_recorrencia r);

-- pontos: exatamente os lançamentos que o 08 reapontou (lista guardada a partir da 4.4.113);
-- migração feita pelo 08 da 4.4.112 (sem a lista): os lançamentos das demandas que vieram da Incorporadora
UPDATE evento_ponto SET dem = CONCAT('inc:', dem)
WHERE @ok = 1 AND dem NOT LIKE 'inc:%' AND (
    (@pontos IS NOT NULL AND CONCAT(',', @pontos, ',') LIKE CONCAT('%,', id, ',%'))
    OR (@pontos IS NULL AND dem COLLATE utf8mb4_bin IN (SELECT i.id FROM inc_demanda i)));

DELETE FROM demanda
WHERE @ok = 1 AND obra = @cod COLLATE utf8mb4_unicode_ci AND id IN (SELECT i.id FROM inc_demanda i);

UPDATE app_meta SET valor = CAST(valor AS UNSIGNED) + 1, atualizado_em = UTC_TIMESTAMP() WHERE @ok = 1 AND chave = 'versao';

DELETE FROM app_meta WHERE @ok = 1 AND chave IN ('inc_migrada_para_obra', 'inc_migrada_pontos');

COMMIT;

SELECT
    CASE
        WHEN @ok = 1 THEN CONCAT('DESFEITO: as demandas da Incorporadora saíram da obra ', @cod, ' e continuam nas tabelas inc_*. Volte os arquivos da 4.4.111.')
        WHEN @cod IS NULL THEN 'NADA FEITO: a migração não está registrada neste banco (não há o que desfazer)'
        ELSE CONCAT('NADA FEITO: ', @alteradas, ' demanda(s) migrada(s) já foram alteradas depois da migração. Para desfazer mesmo assim (perdendo essas alterações), troque @forcar para 1.')
    END AS resultado,
    (SELECT COUNT(*) FROM demanda d JOIN inc_demanda i ON i.id = d.id) AS demandas_migradas_ainda_no_obraos,
    (SELECT COUNT(*) FROM evento_ponto WHERE dem LIKE 'inc:%') AS pontos_com_referencia_inc;
