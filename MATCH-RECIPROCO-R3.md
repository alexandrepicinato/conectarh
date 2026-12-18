> Atualização R4: a confirmação da empresa agora acontece no próprio botão “Desbloquear contato”. O botão separado “Tenho interesse / Confirmar match” foi removido. As instruções atuais estão em `DESBLOQUEAR-COM-INTERESSE-R4.md`.

# Conecta RH — Match recíproco R3

## Regra implementada

O interesse explícito dos dois lados na mesma vaga libera automaticamente nome completo e telefone/WhatsApp da empresa e do candidato, sem pagamento nem consumo de créditos. Pode confirmar primeiro a empresa ou o candidato. A porcentagem de compatibilidade e a estrela de favorito não substituem essas confirmações.

1. O candidato clica em “Tenho interesse” na vaga.
2. A empresa clica em “Confirmar match” no cartão do candidato. Se ela confirmar primeiro, o botão aparece como “Tenho interesse” e depois aguarda o candidato.
3. A segunda confirmação grava `match` e `contact` no servidor. O JSON da empresa passa a trazer o nome completo, `oculto: false`, `contatoLiberado: true` e o telefone. A empresa também recebe nome e telefone do profissional.
4. Os contatos ficam nos cartões e perfis, com ações para ligar, abrir WhatsApp e usar mensagens no aplicativo. A outra aba recebe a atualização automaticamente; voltar à aba também atualiza os dados.

O interesse do candidato já gravado antes da atualização é aproveitado. A empresa precisa usar o novo botão “Confirmar match”. Favoritos antigos não são convertidos em consentimento. O match não contrata o candidato nem fecha a vaga. Dados já compartilhados permanecem liberados para aquele par de empresa/profissional.

As opções anteriores de desbloqueio por pagamento, plano e créditos continuam disponíveis separadamente. O interesse mútuo independe dessas opções, inclusive quando a cobrança está ativa.

## Atualizar a instalação

Use os arquivos da pasta `encaixa/` deste ZIP nos caminhos correspondentes da raiz do aplicativo. A pasta `encaixa/` é o conteúdo do pacote; não crie outra instalação dentro dela se o site atual já está na raiz.

- `index.html`
- `api/index.php`
- `api/lib/bootstrap.php`
- `api/lib/billing.php`
- `sw.js`

Não execute o instalador nem substitua `api/config.php`. Não há alteração de estrutura no banco, exclusão de registros ou conversão de favoritos. Depois do envio, recarregue a página com Ctrl+F5.

Abra `/api/?r=health` na instalação: o JSON desta correção contém `"build":"match-reciproco-r3"`. O mesmo identificador aparece no JSON de `/api/?r=data` e no cabeçalho `X-Conecta-Build`. Se ele não aparecer, confirme o diretório enviado e atualize o cache OPcache da hospedagem pelo painel; limpar o cache do navegador não troca o PHP executado no servidor.

## Verificação

- 61 verificações na API PHP 8.4 com SQLite: pagamento anterior, interesses nas duas ordens, um lado sozinho, favoritos, pares em vagas distintas, propriedade dos perfis, tentativas de confirmar pelo outro usuário, duplicidade, ausência de débito/cobrança, exposição recíproca, mensagens, vaga fechada e candidato inexistente.
- 58 verificações JavaScript: cartões e perfis com respostas reais da API, estados de interesse e match, nomes, telefones, cabeçalhos de sessão e fluxo local de demonstração.
- 9 verificações integradas das ações reais `app.companyInterest` e `app.toggleInterest`, consultando a API PHP por HTTP e renderizando os dados autorizados dos dois lados.
- Sintaxe dos oito arquivos PHP validada.

As confirmações são idempotentes e serializadas por vaga dentro da transação. Somente o dono da vaga confirma pela empresa; somente o dono do perfil confirma pelo candidato. O acesso público e os demais usuários continuam sem acesso aos contatos desse par.

Não foram executados pagamentos reais, testes em MySQL/MariaDB ou publicação no site hospedado. O Chromium não pôde iniciar neste ambiente; os testes de interface usaram os geradores e ações reais em Node VM, além das chamadas HTTP à API PHP.
