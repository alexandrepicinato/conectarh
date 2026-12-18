# Conecta RH — atualização visual sobre Encaixa 4.4.0

O mesmo aplicativo PHP/MySQL do pacote original, com interface clara inspirada nas referências do Conecta RH: roxo e branco, navegação lateral no desktop, navegação horizontal em telas pequenas, cartões, formulários e janelas de perfil com a mesma identidade.

## Aplicar em uma instalação existente

Envie os seguintes itens da pasta `encaixa/` para a pasta onde o app já está instalado, substituindo os equivalentes:

- `index.html`
- `sw.js`
- `manifest.webmanifest`
- `icons/`
- `ui/` (pasta nova, obrigatória)

Mantenha `api/config.php`, `api/install.lock` e os demais arquivos da instalação. Esta atualização visual não requer reinstalação nem alteração do banco. Recarregue o aplicativo após o envio para atualizar a interface e o cache da PWA.

O ZIP também contém o aplicativo completo. Para instalar do zero, siga `LEIAME.md`.

## Escopo

A navegação lateral aciona os botões das abas já existentes. Os nomes e os textos de apresentação acompanham a nova identidade, mantendo as ações de cada tela. Não foram acrescentados módulos de entrevistas, testes ou pipeline que não existiam no aplicativo original.

O JavaScript original foi preservado, com a correção de estado das abas descrita em `CORRECAO-BENEFICIOS.md` e o ajuste da listagem descrito em `AJUSTE-TODAS-AS-VAGAS.md` e a organização visual descrita em `AJUSTE-SECOES-DA-VAGA.md` e a exibição recíproca de dados descrita em `AJUSTE-CONTATOS-APOS-PAGAMENTO.md`. Todos os arquivos de API, instalador, schema, dados padrão, cidades e regras de acesso foram mantidos byte a byte. Endereços, chaves locais, tokens, eventos, endpoints, tabelas e integrações conservam seus identificadores originais para compatibilidade.

As alterações no service worker se limitam à versão do cache e à inclusão dos novos arquivos visuais no cache offline. Os ícones e os metadados visuais da PWA foram atualizados.

## Verificação desta atualização

- JavaScript preservado, exceto a correção das abas, a remoção do corte de compatibilidade na lista do profissional a organização visual dos requisitos, benefícios e áreas de atuação, e a exibição dos dados de contato já autorizados após pagamento.
- Comparação integral: 13 arquivos de backend/dados/configuração idênticos ao ZIP original.
- Sintaxe JavaScript verificada para o núcleo e para a camada visual.
- Referências locais de CSS, JavaScript e imagens verificadas; sem IDs estáticos duplicados.
- Não foi possível executar a revisão visual no navegador por restrição do ambiente de teste. As regras responsivas foram implementadas, mas não foram verificadas em um navegador nesta execução.
- PHP/MySQL e integrações externas não foram executados nesta atualização. Os resultados históricos de testes em `LEIAME.md` pertencem ao pacote original.

## Reverter somente o visual

Restaure `index.html`, `sw.js`, `manifest.webmanifest` e `icons/` do pacote original. Remova a pasta `ui/` se desejar. O banco não precisa ser restaurado para reverter esta mudança visual.
