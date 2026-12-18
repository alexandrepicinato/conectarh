> Histórico de correções anteriores. A regra vigente de interesse mútuo e as instruções atuais estão em `MATCH-RECIPROCO-R3.md`.

# Correção R2 — Nome da empresa para o colaborador

## Atualizar o site existente

Envie os CINCO arquivos abaixo da pasta `encaixa/` do ZIP para os caminhos correspondentes na raiz do aplicativo. Atualizar somente o HTML não aplica a correção do servidor.

- `index.html`
- `api/index.php`
- `api/lib/bootstrap.php`
- `api/lib/billing.php`
- `sw.js`

Depois, feche e abra a aba ou pressione Ctrl+F5. Se a sessão tiver expirado, entre novamente. Não execute o instalador e não substitua `api/config.php`. Não há mudança de estrutura no banco de dados.

## O que foi corrigido

1. A sessão é enviada em `Authorization` e no cabeçalho alternativo `X-Encaixa-Token`, que o PHP passa a verificar mesmo quando a hospedagem coloca outro valor em Authorization.
2. Uma consulta com sessão inválida recebe erro de autenticação. Não retorna silenciosamente um cadastro público com iniciais.
3. O servidor reconhece também pedidos de desbloqueio de contato confirmados para o par empresa/profissional quando o registro antigo de contato estiver ausente. Esse reconhecimento vale para os dois lados e pode ser reaproveitado sem nova cobrança.
4. A lista de vagas, os detalhes e o perfil usam o nome completo recebido do servidor. O aplicativo atualiza os dados ao voltar à janela e mantém a consulta de alterações com a aba aberta.

Pedidos pendentes/cancelados, planos ou pacotes sem desbloqueio do profissional e pagamentos de destaque/garantia não concedem a identidade por esse mecanismo. Outros profissionais continuam vendo apenas as iniciais.

## Validação executada

- 27 verificações contra a API PHP 8.4 com banco SQLite de teste: antes/depois da confirmação, reciprocidade, outros usuários, sessão alternativa, sessão inválida, pedido cancelado, vínculo ausente e reaproveitamento sem cobrança.
- 41 verificações JavaScript, incluindo renderização dos cartões, detalhes e perfil com as respostas reais obtidas nesses testes PHP, além dos cabeçalhos enviados pelo aplicativo.
- Sintaxe válida nos oito arquivos PHP e no JavaScript modificado.

Não foram executados pagamentos reais, teste em MySQL/MariaDB ou alteração no site hospedado. Sem acesso ao servidor da instalação, esses cenários corrigidos não confirmam qual deles causou o sintoma específico no ambiente publicado.
