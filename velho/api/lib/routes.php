<?php
// Somente estas ações podem ser chamadas por HTTP. Funções auxiliares ficam internas.
return [
 'qualidade'=>['GET'=>['modelos','listar','detalhe'],'POST'=>['modelo_salvar','salvar','reabrir']],
 'diario'=>['GET'=>['listar','detalhe'],'POST'=>['salvar','reabrir']],
 'arquivos'=>['GET'=>['uso','listar','baixar'],'POST'=>['enviar','excluir']],
 'financeiro'=>['GET'=>['listar','resumo','detalhe'],'POST'=>['salvar','baixar','estornar','cancelar','importar','api_receber']],
 'saas'=>['GET'=>['planos','contexto','assinatura','auditoria','fiscal_exportar'],'POST'=>['cadastrar','empresa_salvar','fatura_criar']],
 'plataforma'=>['GET'=>['me','resumo','empresas','planos','faturas','auditoria','configuracoes'],'POST'=>['login','logout','empresa_salvar','plano_salvar','config_salvar']],
 'pagamentos'=>['POST'=>['checkout','verificar','webhook']],
 'auth' => ['GET' => ['me'], 'POST' => ['login', 'verificar_email', 'logout', 'perfil']],
 'dados' => ['GET' => ['bootstrap', 'projeto', 'versao', 'listar'], 'POST' => ['salvar', 'lote', 'excluir', 'substituir_cronograma', 'ressimular', 'visita', 'membros']],
 'usuarios' => ['GET' => ['listar'], 'POST' => ['salvar', 'excluir']],
 'medicoes' => ['GET' => ['itens'], 'POST' => ['salvar']],
 'orcamento' => ['GET' => ['listar', 'itens', 'principal'], 'POST' => ['importar']],
 'restricoes' => ['GET' => ['listar', 'detalhe'], 'POST' => ['salvar', 'mover', 'comentar', 'excluir']],
 'dash' => ['GET' => ['motivos']],
 'gestao' => ['GET' => ['ideias'], 'POST' => ['contrato_salvar', 'contrato_excluir', 'contrato_medir', 'orcamento_duplicar', 'ideia_salvar', 'ideia_excluir', 'ideia_votar', 'notificacoes_salvar', 'usuario_dashboard']],
 'custos' => ['GET' => ['analises', 'dados', 'api_lote', 'portfolio', 'fontes_app'], 'POST' => ['criar', 'documentos_lote', 'ativar', 'excluir', 'parametros', 'considerar', 'distribuir', 'ajuste_salvar', 'ajuste_excluir', 'motivo_salvar', 'comentario_salvar', 'comentario_excluir', 'config_salvar', 'api_receber', 'importar_app']],
];
