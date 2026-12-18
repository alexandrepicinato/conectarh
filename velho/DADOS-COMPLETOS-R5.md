# Dados completos do candidato após liberação — R5

Quando o contato é liberado (interesse mútuo ou desbloqueio pago/plano/créditos), o cartão **Dados do profissional** passa a mostrar também:

- CPF (formatado)
- Data de nascimento e idade
- E-mail da conta

Continuam: nome completo, função, cidade, telefone/WhatsApp, Ligar e Abrir WhatsApp. Layout, cores e CSS **não foram alterados** — são linhas a mais no mesmo cartão. Cadastro antigo sem CPF/nascimento mostra "Não informado no cadastro"; o e-mail só aparece quando existe.

Regra no servidor: CPF, nascimento e e-mail só saem na API para o próprio profissional, o admin e empresas com contato liberado com ele. Outras empresas e visitantes continuam recebendo `null`.

Textos atualizados: aviso do cadastro (CPF/nascimento), Política de Privacidade e LEIAME.

## Atualizar
Substitua `index.html`, `api/index.php`, `sw.js` e `privacidade.html`. Não substitua `api/config.php`, não rode o instalador, sem alteração no banco.
`/api/index.php?r=health` deve retornar `"build":"dados-completos-r5"`.

## Testes
- API PHP + SQLite: 11/11 (antes/depois do match, outra empresa, visitante, próprio profissional).
- Cartão gerado pelo gerador real do app: completo, cadastro antigo sem CPF e cartão bloqueado (vazio).
- Não testado: MySQL real, navegador, pagamento real.

## R5.1 — correção do login (19/11/2026)
No servidor, o endereço `/api/` (sem `index.php`) responde **403 Forbidden** (LiteSpeed), enquanto `/api/index.php` responde normalmente. Como o app checa `/api/?r=health` para decidir se usa o servidor, ele caía no modo local de demonstração ("Conta não encontrada. Cadastre-se.").
- `index.html`: `API_BASE` passou de `api/` para `api/index.php`.
- `api/lib/notify.php`: webhook do Mercado Pago gerado como `/api/index.php?r=mp/webhook`.
- `sw.js`: nova versão de cache.

Enviar: `index.html`, `sw.js`, `api/lib/notify.php`.
No painel do Mercado Pago, se o webhook estiver cadastrado manualmente, troque para `https://encaixa.civilobras.com/api/index.php?r=mp/webhook`.
