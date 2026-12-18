# Correção — seleção de benefícios (18/11/2026)

Ao adicionar ou selecionar um benefício, incluindo “Bonificação por Assiduidade”, o formulário era redesenhado e voltava para a aba “Vaga”. A aba ativa existia apenas no HTML anterior e não era mantida no próximo desenho.

A aba selecionada agora é mantida no estado temporário do formulário. Cadastro individual, cadastro em lote e edição permanecem em “Benefícios” ao adicionar, marcar ou desmarcar opções. A aba “Detalhes” também é preservada durante atualizações da tela. Ao iniciar um novo cadastro ou abrir outra edição, o formulário começa normalmente pela aba “Vaga”.

A correção não altera API, banco, cobrança, permissões, salvamento de benefícios ou a rotina existente de preservação dos campos digitados.

## Aplicar

Para uma instalação que já está com a interface Conecta RH, substitua apenas `index.html` e `sw.js` pelos arquivos desta versão e recarregue o aplicativo. Não reinstale nem altere o banco.

O ZIP contém o aplicativo completo. Para aplicar também o novo visual, siga `INTERFACE-CONECTA-RH.md`.

## Verificação

14 verificações automatizadas executaram as funções e os geradores de HTML reais do app em Node: inclusão do benefício personalizado, seleção/desmarcação, persistência da aba ativa em cadastro, lote e edição, preservação no objeto enviado ao salvamento e reinicialização das abas ao abrir outro formulário.

O teste reproduziu seis falhas na versão anterior e passou nas 14 verificações após a correção. A rotina `paint`, que conserva os valores dos campos, permaneceu integralmente igual à versão anterior. Todos os 13 arquivos de backend/dados/configuração permanecem idênticos aos do pacote original.

A renderização em navegador e as integrações externas não foram executadas neste ambiente.
