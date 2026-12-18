> Histórico de correções anteriores. A regra vigente de interesse mútuo e as instruções atuais estão em `MATCH-RECIPROCO-R3.md`.

# Dados recíprocos após o pagamento — 19/11/2026

Após a confirmação do desbloqueio de contato, a empresa vê nome completo, função, cidade e telefone/WhatsApp do profissional. O profissional vê nome da empresa, responsável quando cadastrado, cidade e telefone/WhatsApp da empresa. Os números têm ações para ligar e abrir o WhatsApp, quando disponíveis.

A apresentação dos contatos foi padronizada:

- Cartões do profissional na tela da empresa.
- Cartões das vagas na tela do profissional.
- Perfil do profissional, perfil da empresa e detalhes da vaga.
- Tela do pedido de desbloqueio com pagamento confirmado.

Os dados permanecem disponíveis depois de proposta ou contratação e nas outras vagas da mesma empresa, seguindo a regra de vínculo entre empresa e profissional já aplicada pelo servidor. Mensagens usam uma vaga com contato efetivamente desbloqueado. O botão “Usar nesta vaga” reaproveita o desbloqueio anterior, sem nova cobrança.

## Pagamentos e acesso

Não há cobrança adicional do profissional. A compra avulsa do contato ou o consumo válido de plano/créditos libera os dados das duas partes. Uma compra de plano ou pacote apenas ativa o plano ou adiciona créditos; o usuário seleciona o profissional cujo contato deseja desbloquear.

Pedidos pendentes ou cancelados não liberam dados. A compra de garantia/destaque não equivale ao desbloqueio de contato. Outras empresas e outros profissionais continuam sem acesso a esse par. CPF, nascimento, saldo, pedidos e credenciais não foram adicionados aos cartões de contato.

A rotina de pagamento, a confirmação no servidor, o webhook e as regras de acesso da API foram mantidos. A correção concentra-se na exibição dos dados já autorizados pela API. Se um número não foi cadastrado, a tela informa “Não informado no cadastro”.

## Atualizar

Na instalação existente, substitua apenas `index.html`, `sw.js` e `ui/conecta.css`. Recarregue o app para atualizar os estilos e o cache. Não reinstale nem altere o banco.

O ZIP contém o app completo e mantém as correções de benefícios, a listagem de todas as vagas e as seções dos requisitos.

## Verificações executadas

33 verificações com as rotinas locais reais de cobrança e os geradores de HTML reais do aplicativo em Node VM: antes/depois da confirmação, pedido pendente/cancelado, pagamento avulso, créditos, plano, preservação de dados após proposta/contratação, outros usuários sem acesso, reutilização sem novo débito, campos ausentes, números de telefone e links de WhatsApp.

As 26 verificações anteriores de benefícios e listagem de vagas também passaram. Os 13 arquivos de backend/dados/configuração permanecem byte a byte iguais aos originais.

Não foram executados pagamentos reais, integração com o Mercado Pago, servidor PHP/MySQL ou revisão visual em navegador nesta execução.
