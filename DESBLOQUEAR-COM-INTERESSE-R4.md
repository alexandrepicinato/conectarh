# Desbloquear contato também confirma interesse — R4

O botão separado de interesse da empresa foi removido. O próprio botão **Desbloquear contato** registra `company_interest` para o candidato e a vaga selecionados.

- Se o candidato já marcou “Tenho interesse”, o mesmo clique confirma o match e libera nome e telefone dos dois lados, sem consumir plano/créditos nem gerar cobrança.
- Se o candidato ainda não confirmou, o interesse da empresa fica registrado. O desbloqueio continua seguindo o fluxo de pagamento/plano/créditos configurado; se ele não for concluído por esse caminho, a confirmação posterior do candidato pode liberar o match gratuitamente.
- Se já houver um pedido pendente e ainda não houver match, o aplicativo abre o mesmo pedido. O botão permanece disponível para reconhecer um match confirmado depois.
- Um contato já liberado é reaproveitado sem novo débito. Cliques simultâneos/repetidos não criam operações duplicadas.

A alteração vale para os cartões de candidatos e para o banco de currículos. A estrela continua sendo apenas um favorito. Os interesses dos candidatos e desbloqueios anteriores são preservados.

## Atualizar

Os arquivos estão dentro da pasta `encaixa/` do ZIP. Copie-os para os caminhos correspondentes da raiz da instalação existente.

Se já instalou a R3, atualize:

1. `index.html`
2. `api/index.php`
3. `sw.js`

Se estiver em uma versão anterior, envie também `api/lib/bootstrap.php` e `api/lib/billing.php` deste pacote. Não substitua `api/config.php` nem execute o instalador. Não há alteração de estrutura no banco.

Recarregue a página após enviar os arquivos. `/api/?r=health` deve retornar `"build":"desbloquear-com-interesse-r4"`; a mesma identificação aparece no JSON de `/api/?r=data`.

## Validação

- 61 verificações da API PHP com SQLite.
- 58 verificações da interface, incluindo HTML gerado com as respostas reais da API e fluxo local.
- 25 verificações integradas do próprio `app.contato`: registro do interesse, match no mesmo clique, nomes/telefones, ausência de débito de créditos/plano no match, clique repetido, empresa primeiro, confirmação posterior do candidato e reutilização de pedido pendente.
- Sintaxe dos oito arquivos PHP validada.

Não houve publicação no site hospedado, pagamento real ou teste em MySQL/MariaDB. A interface foi verificada por seus geradores e ações reais em Node VM, com chamadas HTTP à API PHP.
