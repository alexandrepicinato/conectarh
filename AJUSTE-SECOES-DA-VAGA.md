# Informações da vaga em seções — 18/11/2026

Os cartões da lista de vagas agora separam e identificam os dados com divisórias e títulos:

- Contratação: regime informado pela empresa.
- Requisitos: lista do texto cadastrado, com separação por quebras de linha, ponto e vírgula ou marcadores. Vírgulas dentro de um requisito são preservadas. A experiência mínima, quando cadastrada, é identificada nesse grupo.
- Benefícios: todos os benefícios com seus nomes, sem o resumo “+N”.
- Áreas de atuação: grupo próprio, separado dos benefícios.

O grupo Requisitos mostra “Não informados pela empresa” quando não há texto cadastrado. Os demais grupos aparecem quando possuem dados. Os detalhes da vaga também apresentam os requisitos em lista.

Não há nova classificação automática de requisitos obrigatórios ou desejáveis. O conteúdo e o significado dos dados cadastrados são preservados.

## Atualizar uma instalação com Conecta RH

Substitua `index.html`, `sw.js` e `ui/conecta.css`. Recarregue o app. Não é necessário reinstalar nem alterar o banco. O pacote mantém as correções anteriores de benefícios e de exibição de todas as vagas.

## Verificação

O HTML gerado foi inspecionado para confirmar os quatro grupos, a exibição de todos os benefícios, a separação de requisitos, o escape de conteúdo e a preservação da máscara do nome da empresa. As 26 verificações anteriores de listagem e formulário continuaram passando.

Os arquivos da API e do banco permanecem idênticos aos originais. A renderização em navegador não foi executada neste ambiente.
