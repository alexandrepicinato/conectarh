# Atualização R4 — Desbloquear contato confirma interesse

Consulte `DESBLOQUEAR-COM-INTERESSE-R4.md`. Para quem já instalou a R3, substitua `index.html`, `api/index.php` e `sw.js`. A partir de versões anteriores, envie também `api/lib/bootstrap.php` e `api/lib/billing.php`. Preserve `api/config.php`; não reinstale.

# Atualização R3 — Match recíproco

Substitua `index.html`, `api/index.php`, `api/lib/bootstrap.php`, `api/lib/billing.php` e `sw.js` usando os arquivos da pasta `encaixa/` deste ZIP. Não reinstale nem sobrescreva `api/config.php`. Não há alteração na estrutura do banco. Veja `MATCH-RECIPROCO-R3.md`.

# Atualizar o Encaixa para a 4.4.0

Vale para quem já roda a 4.1 ou a 4.2. Leva uns 5 minutos e não apaga dados.

## 1. Backup
- **Administração → ⚙️ Sistema → Baixar backup** (JSON com todas as tabelas, sem sessões), **e**
- backup do banco no painel da hospedagem (phpMyAdmin → Exportar), que é o que se restaura em caso de problema.

## 2. Enviar os arquivos
Suba o conteúdo do zip por cima da instalação atual (FTP ou Gerenciador de Arquivos), **mantendo**:
- `api/config.php` (credenciais do banco e das integrações)
- `api/install.lock` (trava do instalador)

O zip não traz esses dois arquivos, então nada é sobrescrito.

## 3. Banco de dados
Automático: a primeira chamada à API depois do envio compara a versão do banco e aplica o que falta. Na 4.4 entram:
- profissionais: `documento` (CPF), `nascimento`, `mudanca`
- vagas: `beneficios`, `regime`, `jornada`, `qtd`, `inicio_prev`, `duracao`, `exp_min`, `descricao`, `prazo`, `fechada_em`, `motivo_cancel`
- empresas: `meta_dias`
- nova tabela `enc_proposals`

Só se acrescentam colunas e tabelas: nada é apagado nem renomeado. Para forçar, use **Administração → ⚙️ Sistema → Atualizar banco agora** (pode repetir sem risco).

## 4. Conferir
- Abra `https://SEU-DOMINIO/api/?r=health`: deve mostrar `"version":"4.4.0"` e `"schema":"4.4.0"`. Se ainda aparecer a versão anterior, espere alguns segundos (cache do PHP) e recarregue.
- **Sistema** deve mostrar "Nenhuma migração pendente".
- No navegador, Ctrl+F5. Quem tem o app instalado no celular recebe a versão nova ao reabrir.

## O que muda para quem já usa
- Profissionais antigos respondem 3 perguntas no próximo acesso (mudança, nascimento e CPF) e seguem para as vagas.
- Vagas antigas continuam valendo com 1 posição. Os indicadores usam a data da última contratação como fechamento das vagas preenchidas antes da 4.4.

## Voltar à versão anterior
Os arquivos antigos funcionam com o banco já migrado, porque as colunas novas são ignoradas. Basta reenviá-los. Se algo der errado no banco, restaure o backup do phpMyAdmin.
