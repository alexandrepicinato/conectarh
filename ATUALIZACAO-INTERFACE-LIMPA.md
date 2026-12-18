# Conecta RH — Interface limpa (v1.2) — 11/12/2026

**v1.2:** barra superior com créditos (pílula que abre Carteira/Planos), sino e foto do perfil (círculo com a foto, se houver no cadastro, ou as iniciais; toque abre o perfil). A faixa de créditos saiu do corpo da página — para a empresa ela só aparece quando há aviso (sem saldo ou pagamento pendente). Na barra inferior saíram Avisos e Perfil (agora no topo).
Foto: o app lê `fotoUrl`, `fotoPerfil`, `avatar`, `logoUrl` ou `logo` do cadastro. Hoje o banco não tem campo de foto de perfil (só a marcação `foto` 0/1), então aparecem as iniciais até o upload ser criado.

**v1.1:** status da candidatura, "Dados liberados", Mensagens e Avaliar empresa passaram para dentro do cartão da vaga (antes ficavam numa faixa solta embaixo, cortando o cartão). A faixa repetida "Dados liberados" virou só o botão Mensagens quando o cartão verde de contato já aparece. No computador, a coluna de vagas fica centralizada.

Visual inspirado em apps de vagas por turno: fundo cinza-claro, cartões brancos arredondados, valor em destaque e barra inferior com botão central no celular.

## Arquivos
- `index.html` (sobre a versão com sugestões de profissões)
- `ui/limpo.css` (novo)
- `ui/limpo.js` (novo)

`conecta.css`, `conecta.js`, `profissoes.js`, API e banco não mudam.

## Instalar
Suba os 3 arquivos para a pasta do app e recarregue a página. Não precisa reinstalar nem mexer no banco.

## O que muda
- **Celular:** menu lateral e faixa de apresentação saem; entra uma barra inferior com Avisos, Vagas (botão central), Painel, Currículos e Perfil. Para o profissional: Avisos, Vagas e Perfil. No Superadmin, a barra rola na horizontal.
- **Cartão da vaga (profissional):** iniciais da empresa, função, nome da empresa e nota, cidade e distância, salário em destaque à direita, etiquetas (compatibilidade, sua função, urgente, nova) e o botão Tenho interesse. Requisitos, benefícios e áreas ficam em **Ver detalhes**.
- **Filtros:** busca em formato de pílula + cidade e ordenação lado a lado.
- **Computador:** menu lateral branco, sem ilustração, título curto e lista de vagas com largura de leitura.
- Cartões, indicadores e barra de créditos ficam sem borda e com sombra leve em todas as telas.

## Trocar a cor de destaque
Em `ui/limpo.css`, altere `--lc-accent` e `--lc-accent-soft` (ex.: rosa `#E0428E` / `#FDE8F2`).

## Reverter
Remova as duas linhas `limpo` do `index.html` (CSS e JS). O cartão da vaga continua com o layout novo; para voltar tudo, restaure o `index.html` anterior.

## Testes (Chrome, 390 e 1366 px, modo demonstração)
Tenho interesse → "Interesse enviado" · Ver detalhes abre a vaga · barra inferior troca de aba (profissional, empresa, Superadmin) · Avisos abre as notificações · barra some na tela de login · zero erros de JavaScript.
