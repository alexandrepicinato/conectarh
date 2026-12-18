# Encaixa — Mapeamento de profissões com sugestões (autocomplete)

## O que muda
Todo campo de **função** passa a sugerir profissões enquanto a pessoa digita:
cadastro do profissional (wizard e formulário), edição de perfil, experiência do currículo,
nova vaga, edição de vaga e vagas em lote.

As sugestões vêm de um catálogo **Setor → profissões-base + derivações automáticas**
(função transversal × setor). Ex.: Construção Civil → Mestre de Construção Civil,
Compras para Construção Civil; Farmacêutico → Compras de Farmacêutico.

- 24 setores, 12 funções transversais, ~570 profissões/derivações
- Busca sem acento, ignora plural/gênero (enfermeira → Enfermeiro, pedreiros → Pedreiro)
- Entende sinônimos do setor ("comprador de ração" → Compras para Agronegócio;
  "tst frigorifico" → Segurança do Trabalho para Frigorífico)
- Teclado: ↑ ↓ Enter Esc; clique seleciona
- O parser de vagas em lote ("5 pedreiros, 2 enfermeiras") também reconhece o catálogo

## Tela "Qual é o seu trabalho?" (wizard)
Os chips fixos (Pedreiro, Servente…) foram ocultados. A pessoa digita no campo e os
chips vão aparecendo abaixo conforme o texto (a partir de 2 letras). Clicar no chip
seleciona e avança; Enter com texto livre também avança.

## Arquivos
- `ui/profissoes.js` — NOVO (catálogo + busca + autocomplete)
- `index.html` — inclui o script e consulta o catálogo em `fnCanon()`

## Instalar
1. Suba `ui/profissoes.js`.
2. Suba o `index.html` (ou aplique as 2 linhas abaixo no seu):
   - antes de `<script src="ui/conecta.js?v=1" defer></script>` → `<script src="ui/profissoes.js?v=1"></script>`
   - em `fnCanon()`, após a linha `var f=FUNCOES.find(...)` → `if(window.PROF){var pf=PROF.encontrar(n);if(pf)return pf;}`
3. Limpe o cache do navegador/PWA (sw.js) se as sugestões não aparecerem.

## Para estender
Edite `SETORES` (novo setor: nome, prep, tags, base) ou `TRANSVERSAIS` em `ui/profissoes.js`.
Para ligar em outro campo, adicione `data-prof` ao `<input>`.
Sem banco: `window.PROF.sugerir(q)` / `PROF.lista()` / `PROF.encontrar(nome)` ficam disponíveis para a API se quiser gravar o setor junto da vaga.
