-- =====================================================================================================================
-- Gestrix 4.4.113 · DIAGNÓSTICO antes da migração da Incorporadora para a obra "Kimber Empreendimento"
--
-- SOMENTE LEITURA: não grava, não cria e não apaga nada. Rode ANTES do 08_incorporadora_para_obra.sql.
-- phpMyAdmin › banco do Gestrix › aba SQL › colar tudo › Executar. Aparecem 2 resultados:
--   1º) as tabelas que a migração usa: todas precisam estar "ok";
--   2º) a conferência dos dados: a coluna "situacao" precisa estar "ok" ou "info" em todas as linhas.
-- Se aparecer erro "Table '...' doesn't exist" no 2º resultado, alguma tabela do 1º está "FALTA" — veja a coluna "o_que_fazer".
-- =====================================================================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET @obra_nome := 'Kimber Empreendimento';
SET @obra_codigo := 'KIM';

-- ---------------------------------------------------------------------------------------------------------------------
-- 1) Tabelas necessárias
-- ---------------------------------------------------------------------------------------------------------------------
SELECT 'inc_demanda' AS tabela, 'origem: demandas da Incorporadora' AS papel, IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inc_demanda'), 'ok', 'FALTA') AS situacao, 'Sem esta tabela não há o que migrar (a Incorporadora nunca foi usada neste banco).' AS o_que_fazer
UNION ALL SELECT 'inc_obra', 'origem: obras digitadas', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inc_obra'), 'ok', 'FALTA'), 'Abra a 4.4.111 uma vez na aba Incorporadora ou me envie o print.'
UNION ALL SELECT 'inc_empresa', 'origem: empresas', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inc_empresa'), 'ok', 'FALTA'), 'Abra a 4.4.111 uma vez na aba Incorporadora ou me envie o print.'
UNION ALL SELECT 'inc_notificacao', 'origem: notificações', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inc_notificacao'), 'ok', 'FALTA'), 'Abra a 4.4.111 uma vez na aba Incorporadora ou me envie o print.'
UNION ALL SELECT 'inc_notificacao_lida', 'origem: leituras', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inc_notificacao_lida'), 'ok', 'FALTA'), 'Abra a 4.4.111 uma vez na aba Incorporadora ou me envie o print.'
UNION ALL SELECT 'inc_anexo', 'origem: anexos', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inc_anexo'), 'ok', 'FALTA'), 'Abra a 4.4.111 uma vez na aba Incorporadora ou me envie o print.'
UNION ALL SELECT 'inc_demanda_recorrencia', 'origem: recorrências', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inc_demanda_recorrencia'), 'ok', 'FALTA'), 'Pode faltar: o 08 cria vazia sozinho (desde que demanda_recorrencia exista).'
UNION ALL SELECT 'obra', 'destino: obras', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'obra'), 'ok', 'FALTA'), 'Banco errado? Confira se o phpMyAdmin está no banco do Gestrix.'
UNION ALL SELECT 'demanda', 'destino: demandas do ObraOS', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'demanda'), 'ok', 'FALTA'), 'Banco errado? Confira se o phpMyAdmin está no banco do Gestrix.'
UNION ALL SELECT 'notificacao', 'destino: notificações', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificacao'), 'ok', 'FALTA'), 'Banco errado? Confira se o phpMyAdmin está no banco do Gestrix.'
UNION ALL SELECT 'notificacao_lida', 'destino: leituras', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificacao_lida'), 'ok', 'FALTA'), 'Banco errado? Confira se o phpMyAdmin está no banco do Gestrix.'
UNION ALL SELECT 'evento_ponto', 'destino: pontos', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'evento_ponto'), 'ok', 'FALTA'), 'Banco errado? Confira se o phpMyAdmin está no banco do Gestrix.'
UNION ALL SELECT 'app_meta', 'controle', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_meta'), 'ok', 'FALTA'), 'Banco errado? Confira se o phpMyAdmin está no banco do Gestrix.'
UNION ALL SELECT 'demanda_recorrencia', 'destino: recorrências', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'demanda_recorrencia'), 'ok', 'FALTA'), 'Rode antes o database/07_demanda_recorrencia.sql (cria a tabela vazia).'
UNION ALL SELECT 'gx_projects', 'destino: projeto interno da obra', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gx_projects'), 'ok', 'FALTA'), 'Entre uma vez no Gestrix como administrador (ele cria) e rode este diagnóstico de novo.'
UNION ALL SELECT 'gx_project_links', 'destino: vínculo obra × projeto', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gx_project_links'), 'ok', 'FALTA'), 'Entre uma vez no Gestrix como administrador (ele cria) e rode este diagnóstico de novo.'
UNION ALL SELECT 'gx_manage_files', 'destino: anexos', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gx_manage_files'), 'ok', 'FALTA'), 'Abra uma vez a tela de anexos de qualquer demanda (ele cria) e rode de novo.'
UNION ALL SELECT 'gx_file_refs', 'destino: vínculo anexo × demanda', IF(EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gx_file_refs'), 'ok', 'FALTA'), 'Abra uma vez a tela de anexos de qualquer demanda (ele cria) e rode de novo.';

-- ---------------------------------------------------------------------------------------------------------------------
-- 2) Conferência dos dados (o que o 08 vai encontrar)
-- ---------------------------------------------------------------------------------------------------------------------
SELECT 1 AS ordem, 'Versão do banco' AS item, VERSION() AS valor, 'info' AS situacao, 'Feito para MariaDB 10.4+ / MySQL 8.' AS observacao
UNION ALL SELECT 2, 'Migração já executada?', COALESCE((SELECT valor FROM app_meta WHERE chave = 'inc_migrada_para_obra'), 'não'),
       IF(EXISTS (SELECT 1 FROM app_meta WHERE chave = 'inc_migrada_para_obra'), 'JÁ FEITA', 'ok'), 'Se já foi feita, o 08 não faz nada de novo.'
UNION ALL SELECT 3, 'Demandas da Incorporadora', (SELECT COUNT(*) FROM inc_demanda), 'info', 'Devem aparecer depois na obra Kimber.'
UNION ALL SELECT 4, 'Demandas com dados inválidos (JSON)', (SELECT COUNT(*) FROM inc_demanda WHERE JSON_VALID(dados) = 0),
       IF((SELECT COUNT(*) FROM inc_demanda WHERE JSON_VALID(dados) = 0) = 0, 'ok', 'TRAVA'), 'Se maior que zero, o 08 não faz nada: me envie os ids.'
UNION ALL SELECT 5, 'Ids repetidos com demandas do ObraOS', (SELECT COUNT(*) FROM inc_demanda i JOIN demanda d ON d.id = i.id),
       IF((SELECT COUNT(*) FROM inc_demanda i JOIN demanda d ON d.id = i.id) = 0, 'ok', 'TRAVA'), 'Se maior que zero, o 08 não faz nada: me envie o print.'
UNION ALL SELECT 6, 'Obra com o nome Kimber Empreendimento', COALESCE((SELECT CONCAT(codigo, IF(ativo = 1, ' (ativa)', ' (inativa — será reativada)')) FROM obra WHERE nome = @obra_nome COLLATE utf8mb4_unicode_ci ORDER BY ativo DESC, id LIMIT 1), 'não existe — será criada'),
       'info', 'Se já existir, o 08 usa a mesma obra e o código dela.'
UNION ALL SELECT 7, 'Código KIM usado por outra obra', COALESCE((SELECT nome FROM obra WHERE codigo = @obra_codigo COLLATE utf8mb4_unicode_ci AND nome <> @obra_nome COLLATE utf8mb4_unicode_ci LIMIT 1), 'não'),
       IF(EXISTS (SELECT 1 FROM obra WHERE codigo = @obra_codigo COLLATE utf8mb4_unicode_ci AND nome <> @obra_nome COLLATE utf8mb4_unicode_ci) AND NOT EXISTS (SELECT 1 FROM obra WHERE nome = @obra_nome COLLATE utf8mb4_unicode_ci), 'TRAVA', 'ok'),
       'Se TRAVA, troque @obra_codigo no início do 08 (ex.: KIMB).'
UNION ALL SELECT 8, 'Demandas sem histórico ($.hist)', (SELECT COUNT(*) FROM inc_demanda WHERE JSON_VALID(dados) = 1 AND JSON_EXTRACT(dados, '$.hist') IS NULL),
       'info', 'Migram normalmente, só sem a linha "Migrada da aba Incorporadora".'
UNION ALL SELECT 9, 'Notificações da Incorporadora', (SELECT COUNT(*) FROM inc_notificacao), 'info', ''
UNION ALL SELECT 10, 'Notificações que já existem no ObraOS (mesmo id ou chave)', (SELECT COUNT(*) FROM inc_notificacao n WHERE EXISTS (SELECT 1 FROM notificacao x WHERE x.id = n.id OR x.chave = n.chave)),
       IF((SELECT COUNT(*) FROM inc_notificacao n WHERE EXISTS (SELECT 1 FROM notificacao x WHERE x.id = n.id OR x.chave = n.chave)) = 0, 'ok', 'atenção'),
       'Estas são puladas (não duplica). Se não for 0, me envie o número.'
UNION ALL SELECT 11, 'Leituras de notificações', (SELECT COUNT(*) FROM inc_notificacao_lida), 'info', ''
UNION ALL SELECT 12, 'Anexos da Incorporadora', (SELECT COUNT(*) FROM inc_anexo a JOIN inc_demanda i ON i.id = a.demanda_id), 'info', 'De demandas existentes. Os arquivos ficam onde estão (storage/manage); só o vínculo muda.'
UNION ALL SELECT 13, 'Anexos com id já usado no ObraOS', (SELECT COUNT(*) FROM inc_anexo a WHERE EXISTS (SELECT 1 FROM gx_manage_files f WHERE f.id = a.id)),
       IF((SELECT COUNT(*) FROM inc_anexo a WHERE EXISTS (SELECT 1 FROM gx_manage_files f WHERE f.id = a.id)) = 0, 'ok', 'atenção'), 'Estes são pulados. Se não for 0, me envie o número.'
UNION ALL SELECT 14, 'Pontos lançados na Incorporadora', (SELECT CONCAT(COUNT(*), ' lançamentos · ', COALESCE(SUM(pts), 0), ' pts') FROM evento_ponto WHERE dem LIKE 'inc:%'), 'info', 'Continuam valendo; só a referência muda.'
UNION ALL SELECT 15, 'Empresas / obras digitadas', (SELECT CONCAT((SELECT COUNT(*) FROM inc_empresa), ' / ', (SELECT COUNT(*) FROM inc_obra))), 'info', 'Viram texto no histórico de cada demanda.'
UNION ALL SELECT 16, 'Versão do estado do ObraOS', COALESCE((SELECT valor FROM app_meta WHERE chave = 'versao'), '—'), 'info', 'Sobe 1 na migração (as telas abertas recarregam).'
ORDER BY ordem;
