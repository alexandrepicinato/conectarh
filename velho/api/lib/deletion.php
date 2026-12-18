<?php
declare(strict_types=1);

/** Limpa filhos antes dos pais. Deve ser chamada dentro da transação do chamador. */
function delete_relations(string $table, $id): void {
  if ($table === 'projetos') {
    foreach (['qualidade_historico'=>'qualidade_fichas','financeiro_baixas'=>'financeiro_lancamentos'] as $child=>$parent) {
      $column=$child==='qualidade_historico'?'ficha_id':'lancamento_id';
      q("DELETE FROM `$child` WHERE `$column` IN (SELECT id FROM `$parent` WHERE projeto_id=?)",[$id]);
    }
    foreach (['qualidade_fichas','diarios_obra','financeiro_lancamentos'] as $child) q("DELETE FROM `$child` WHERE projeto_id=?",[$id]);
    q('UPDATE app_arquivos SET excluido_em=? WHERE projeto_id=? AND excluido_em IS NULL',[now(),$id]);
    foreach (['restricoes', 'medicoes', 'orcamentos', 'pacotes', 'lotes', 'atividades'] as $child) {
      foreach (rows("SELECT id FROM `$child` WHERE projeto_id = ?", [$id]) as $r) {
        delete_relations($child, $r['id']);
        q("DELETE FROM `$child` WHERE id = ?", [$r['id']]);
      }
    }
    if (row("SHOW TABLES LIKE 'custos_analises'")) {
      foreach (['custos_documentos', 'custos_ajustes', 'custos_comentarios'] as $child) q("DELETE FROM `$child` WHERE analise_id IN (SELECT id FROM custos_analises WHERE projeto_id = ?)", [$id]);
      foreach (['custos_analises', 'custos_motivos', 'custos_api_lotes'] as $child) q("DELETE FROM `$child` WHERE projeto_id = ?", [$id]);
    }
    foreach (['dependencias', 'grupos_lotes', 'calendarios', 'datas_marco', 'versoes', 'metas', 'recursos', 'responsaveis', 'macrofluxos', 'tarefas_semanais', 'planos_acao', 'orcamento_categorias', 'contratos', 'custos_reais', 'projeto_membros', 'projeto_visitas', 'notificacoes'] as $child) q("DELETE FROM `$child` WHERE projeto_id = ?", [$id]);
  }
  if ($table === 'restricoes') foreach (['restricao_etiquetas', 'restricao_responsaveis', 'restricao_checklist', 'restricao_comentarios', 'restricao_historico'] as $child) q("DELETE FROM `$child` WHERE restricao_id = ?", [$id]);
  if ($table === 'medicoes') q('DELETE FROM medicao_itens WHERE medicao_id = ?', [$id]);
  if ($table === 'orcamentos') q('DELETE FROM orcamento_itens WHERE orcamento_id = ?', [$id]);
  if ($table === 'grupos_lotes') q('UPDATE lotes SET grupo_id = NULL WHERE grupo_id = ?', [$id]);
  if ($table === 'secoes') q('UPDATE projetos SET secao_id = NULL WHERE secao_id = ?', [$id]);
  if ($table === 'etiquetas') q('DELETE FROM restricao_etiquetas WHERE etiqueta_id = ?', [$id]);
  if ($table === 'recursos') q('DELETE FROM equipe_basica WHERE recurso_id = ?', [$id]);
  if ($table === 'responsaveis') q('UPDATE atividades SET responsavel_id = NULL WHERE responsavel_id = ?', [$id]);
  if ($table === 'orcamento_categorias') q('UPDATE orcamentos SET categoria_id = NULL WHERE categoria_id = ?', [$id]);
  if (in_array($table, ['lotes', 'pacotes'], true)) {
    $col = $table === 'lotes' ? 'lote_id' : 'pacote_id';
    foreach (rows("SELECT id FROM atividades WHERE `$col` = ?", [$id]) as $a) { delete_relations('atividades', $a['id']); q('DELETE FROM atividades WHERE id = ?', [$a['id']]); }
    q("UPDATE restricoes SET `$col` = NULL WHERE `$col` = ?", [$id]);
    if ($table === 'lotes') q('UPDATE tarefas_semanais SET lote_id = NULL WHERE lote_id = ?', [$id]);
    if ($table === 'pacotes') {
      q('DELETE FROM equipe_basica WHERE pacote_id = ?', [$id]);
      q('UPDATE contratos SET pacote_id = NULL WHERE pacote_id = ?', [$id]);
      q('UPDATE custos_reais SET pacote_id = NULL WHERE pacote_id = ?', [$id]);
    }
  }
  if ($table === 'atividades') {
    q('DELETE FROM dependencias WHERE atividade_id = ? OR predecessora_id = ?', [$id, $id]);
    q('DELETE FROM medicao_itens WHERE atividade_id = ?', [$id]);
    foreach (['restricoes', 'datas_marco', 'tarefas_semanais'] as $child) q("UPDATE `$child` SET atividade_id = NULL WHERE atividade_id = ?", [$id]);
  }
}
