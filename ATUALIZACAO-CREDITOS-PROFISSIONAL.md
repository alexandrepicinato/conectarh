# Conecta RH / Encaixa — 4.4.1 — créditos dos profissionais

## Instalação em produção
1. Faça backup integral dos arquivos e do banco MySQL/MariaDB.
2. Extraia o pacote de atualização na mesma pasta em que estão `index.html` e `api/`, substituindo apenas os arquivos presentes no pacote.
3. Mantenha `api/config.php` e `api/install.lock` existentes. Não reinstale e não apague o banco. Ambos foram omitidos propositalmente do pacote completo por conterem configuração local.
4. Abra `api/index.php?r=health` no navegador. A API aplica a migração aditiva automaticamente, inclusive em instalações existentes; o cron também a executa. Confira `schema: 4.4.1`, `build: creditos-profissional-r6` e `installed: true`. Se a migração falhar, confirme se o usuário MySQL possui permissões CREATE, ALTER e INDEX e consulte o log de erros PHP.
5. Recarregue a aplicação (Ctrl+F5). Faça os testes abaixo primeiro em homologação.

## Configuração
- Superadmin > Formas aceitas > Créditos dos profissionais: ativar/desativar, custo inteiro por desbloqueio e saldo de boas-vindas de novos profissionais. Padrão: habilitado, custo de 1 crédito e zero de boas-vindas. A chave global de créditos também deve estar ligada. Com cobranças globais desligadas, o contato é liberado sem custo.
- Superadmin > Pacotes: mesmos pacotes, bônus e preços configuráveis já utilizados pelas empresas; os saldos de cada perfil são independentes. Somente créditos, sem mensalidade do profissional nesta versão.
- Superadmin > Profissionais & créditos: consultar saldo, adicionar ou retirar créditos com justificativa e consultar extrato. Não permite saldo negativo.
- Superadmin > Pedidos: identifica o pagador, permite confirmação manual ou cancelamento. Mercado Pago mantém o webhook já configurado. A quantidade adquirida pelo profissional é gravada no pedido, preservando-a se o pacote for editado depois.
- Profissional > Carteira e extrato: saldo, compra, pedidos e extrato. Na lista de vagas e nos detalhes, o botão Desbloquear contato mostra o custo. O usuário confirma explicitamente o gasto. A candidatura continua independente e gratuita; o match recíproco existente permanece gratuito. Um desbloqueio libera os dados dos dois lados. Contatos já liberados não exigem novo débito na mesma empresa.

## Dados e segurança
Migração aditiva: `enc_workers.creditos`, `enc_credit_ledger.payer_worker_id`, `enc_payment_orders.payer_worker_id` e `enc_payment_orders.credit_quantity`; índices por pagador. Os saldos empresariais e pedidos existentes são preservados. Profissionais existentes começam com zero, não recebem retroativamente os créditos iniciais. O servidor verifica titularidade, disponibilidade da vaga e custo; utiliza transações e bloqueio de registros no MySQL. Confirmação de pedido é idempotente. O histórico e saldo são retornados apenas ao titular e ao superadmin. A carteira do profissional está habilitada somente no modo autenticado com API, não na demonstração local.

## Testes recomendados
- Candidato A com 2 créditos: desbloquear uma vaga de empresa nova a custo 1; saldo 1 e nome/telefone disponíveis para ambas as partes; repetir o pedido e verificar que o saldo não muda. Em outra vaga da mesma empresa o contato já está disponível.
- Candidato B: sem créditos, tentar desbloquear outra empresa; verificar ausência de débito e contato mascarado. Tentar usar o ID do candidato A e receber 403.
- Confirmar interesse recíproco e conferir liberação sem gasto. Desativar cobrança global e conferir liberação gratuita.
- Criar pacote como candidato, confirmar manualmente uma vez e repetir a confirmação; conferir crédito único e pedido correto. Em homologação, conferir também checkout e webhook Mercado Pago.
- Consultar a conta de outro candidato; seu saldo, pedidos e extrato não devem aparecer. Testar concessão/remoção de créditos pelo superadmin, saldo negativo recusado e fluxo original da empresa.

## Validação executada
Lint PHP 8.4 dos arquivos modificados, verificação sintática JavaScript com Node e teste da estrutura nova/migração e dos INSERTs da carteira em SQLite via Python. O ambiente de execução não tem PDO MySQL/SQLite nem credenciais de teste de Mercado Pago; integração PHP/MySQL, concorrência real, checkout e testes ponta a ponta ainda precisam ser validados em homologação. Não foi realizada alteração direta no seu servidor.
