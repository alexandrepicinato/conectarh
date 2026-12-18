# Todas as vagas disponíveis — 18/11/2026

Na área do profissional, a lista exibe todas as vagas disponíveis, inclusive as de baixa compatibilidade. O corte automático de 35% foi removido dessa lista.

A pontuação continua sendo exibida e usada na ordenação por melhor match. Busca, filtro de cidade, prioridade de urgência e ordenações por salário ou data continuam disponíveis. Vagas canceladas ou preenchidas para outros profissionais continuam fora da lista, e o histórico de contratação do próprio profissional permanece visível.

A mudança se limita à lista de vagas do profissional. Os filtros e indicadores das telas da empresa, as notificações, as permissões, os pagamentos e o backend não foram alterados.

## Atualizar

Substitua somente `index.html` e `sw.js` na instalação existente e recarregue o aplicativo. Não é necessário reinstalar nem alterar o banco. O pacote inclui a correção anterior de seleção dos benefícios.

## Verificação

12 verificações com as funções e o HTML reais do aplicativo em Node VM cobriram exibição de vagas de baixa compatibilidade, vagas abertas/fechadas, histórico próprio, urgência, busca, cidade, ordenações e mensagens de lista vazia. As 14 verificações anteriores de benefícios também passaram novamente.

Os 13 arquivos de backend/dados/configuração foram comparados com o pacote original e permanecem idênticos. A renderização em navegador e as integrações externas não foram executadas neste ambiente.
