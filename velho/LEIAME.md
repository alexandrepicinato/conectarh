> Atualização R4: o botão “Desbloquear contato” também confirma o interesse da empresa. Não há botão separado. Se o candidato já tiver interesse, o mesmo clique libera o match sem cobrança. Veja `DESBLOQUEAR-COM-INTERESSE-R4.md`.

> Atualização R3: o interesse explícito dos dois lados na mesma vaga agora libera nome e telefone automaticamente, sem cobrança. A empresa usa “Tenho interesse / Confirmar match”; a estrela continua sendo apenas um favorito. Consulte `MATCH-RECIPROCO-R3.md` para atualização e verificações.

# Encaixa 4.4 — PHP + MySQL

Requisitos: PHP 8.2–8.4 (pdo_mysql, openssl, curl, mbstring) · MySQL 5.7+/8 ou MariaDB 10.3+ · Apache/LiteSpeed · HTTPS.
Funciona em hospedagem compartilhada (`public_html`), sem Docker, Redis ou root.

## Instalação (5 minutos)
1. No painel da hospedagem, crie um banco MySQL e um usuário com todas as permissões nele.
2. Envie o conteúdo do ZIP para `public_html` (ou uma subpasta).
3. Abra `https://SEU-DOMINIO/` — o app detecta que não está instalado e abre o **instalador**.
4. Preencha banco, URL pública, e-mail e senha do Superadmin. Integrações são opcionais.
5. Clique **Instalar**. O instalador:
   - cria as 21 tabelas (`enc_*`), grava as configurações padrão de cobrança e notificações;
   - cria o Superadmin;
   - gera as chaves de push (VAPID) e a chave do cron;
   - grava `api/config.php` e trava a instalação (`api/install.lock`).
6. Configure o cron mostrado na tela final (a cada minuto). Sem cron, a fila também roda a cada requisição do app.
7. Apague a pasta `install/`.

**Atualizar:** substitua os arquivos (mantendo `api/config.php` e `api/install.lock`). Na primeira requisição a API cria as tabelas e colunas novas sozinha, sem apagar nada. Se preferir, apague `api/install.lock` e rode `/install/` → *Atualizar banco*.

## Integrações (`api/config.php` ou instalador)
| Chave | Uso |
|---|---|
| `mercadopago.access_token`, `mercadopago.webhook_secret` | Checkout Pro + confirmação automática |
| `whatsapp.provider` = `zapi` ou `meta` + credenciais | Avisos por WhatsApp |
| `email.resend_key`, `email.from` | Avisos por e-mail |

Webhook do Mercado Pago (evento *Pagamentos*): `https://SEU-DOMINIO/api/?r=mp/webhook`

## Estrutura
| Caminho | Função |
|---|---|
| `index.html`, `sw.js`, `manifest.webmanifest`, `icons/` | App PWA (instalável pelo Chrome) |
| `install/index.php` | Instalador web que gera o banco |
| `api/index.php` | API JSON (`/api/?r=rota`, token Bearer) |
| `api/schema.sql` | Schema MySQL |
| `api/lib/billing.php` | Cobrança estrita (transações + `SELECT … FOR UPDATE`) |
| `api/lib/notify.php` | Fila MySQL, push, WhatsApp, e-mail, webhooks HMAC, Mercado Pago |
| `api/lib/webpush.php` | Web Push nativo (VAPID + aes128gcm, só OpenSSL) |
| `api/cron.php` | Processa a fila |
| `termos.html`, `privacidade.html` | Rascunhos — revisar com o jurídico |

## Novidades da 4.4
- Cadastro do profissional com disponibilidade de mudança, data de nascimento (16+) e CPF validado e único. CPF, nascimento e e-mail só chegam à empresa depois do contato liberado (R5); a idade não entra no match. Cadastros antigos completam esses dados no próximo acesso.
- Vaga com abas Vaga · Benefícios · Detalhes (regime, nº de vagas, jornada, início, preencher até, duração, experiência mínima, descrição).
- Vagas em lote: várias funções numa tela, cada uma com quantidade e salário, ou texto rápido ("5 pedreiros, 38 carpinteiros"). Cada função vira uma vaga com N posições, que só fecha quando todas forem contratadas. No lote, o mesmo profissional recebe um aviso só.
- Banco de currículos da empresa com filtros e comparação com uma vaga aberta, seguindo o mesmo desbloqueio pago.
- Propostas: a empresa envia salário, início e mensagem; o profissional aceita (o aceite gera a contratação) ou recusa com motivo.
- Cancelamento de vaga com motivo; vagas preenchidas e canceladas registram a data de fechamento.
- Painel gerencial · Recrutamento: tempo médio de fechamento, tempo médio de contratação, % de vagas fechadas no prazo, % de aceitação de propostas, vagas em aberto e posições, abertas por obra e por função, canceladas e motivos, candidatos por vaga. Filtros de período e de obra, e prazo padrão da empresa.
- Superadmin: chave Cobrança ativa/desativada (auditada). Desativada, contato, garantia e destaque saem sem custo; a empresa ainda toca em "Ver contato" para liberar, e novos pedidos ou pagamentos ficam bloqueados.
- Administração → Sistema: versão, schema, migrações pendentes, "Atualizar banco agora" e backup JSON. Ver `ATUALIZAR.md`.

## Indicadores — como são calculados
| Indicador | Fórmula |
|---|---|
| Tempo médio de fechamento | Σ(dias entre abertura da vaga e o aceite que completa as posições) ÷ vagas preenchidas no período |
| Tempo médio de contratação | Σ(dias entre o 1º contato do candidato com a vaga — candidatura, desbloqueio ou proposta — e o aceite) ÷ contratações |
| Vagas fechadas no prazo | (preenchidas até o prazo ÷ preenchidas) × 100. Prazo = "Preencher até"; senão "Início previsto"; senão abertura + prazo padrão da empresa (15 dias, ajustável) |
| Aceitação de propostas | (aceitas ÷ propostas realizadas no período, exceto as desfeitas pela empresa) × 100 |
| Candidatos por vaga | candidaturas ÷ vagas abertas no período |

Contratações registradas pelo botão "Contratar" (fora do app) entram nos tempos, mas não no índice de aceitação, que conta só propostas enviadas pelo app.

## Novidades da 4.2
- Cadastro em uma pergunta por tela (profissional: nome, função, cidade, WhatsApp · empresa: nome, cidade, WhatsApp), com retomada se o app fechar.
- Currículo da empresa, do responsável (empregador), histórico, obras e currículo completo do profissional.
- Antes do desbloqueio, só as duas iniciais de cada lado; site, registro e o nome dentro dos textos também ficam ocultos.
- Avaliações: empresa → profissional visível só para empresas; profissional → empresa visível só para profissionais, autor anônimo.
- Áreas de atuação e conhecimentos entram no match e nos avisos; aviso de obra nova no raio configurado (padrão 100 km).

## Regras aplicadas no servidor
- A API só devolve nome completo e telefone do profissional (e o contato da empresa) depois do desbloqueio pago; saldo e plano só para a própria empresa.
- Contato, garantia e destaque só são liberados por plano vigente, créditos ou pedido pago. Pedido pago é liberado uma única vez.
- Mensagens entre empresa e profissional só depois do desbloqueio.
- Senhas com `password_hash`; limite de tentativas de login; consultas preparadas; `api/lib` e `config.php` bloqueados por `.htaccess`.

## Testes executados (4.4)
- 207/207 em 9 suítes: modo demonstração 27 + 4; API/instalador 37; avisos de vaga 8; perfis 29; iniciais 7; cadastro 25; recursos 4.4 54 (cobrança on/off, lote, propostas, cancelamento, indicadores, banco de currículos, Sistema); atualização 4.2 → 4.4 com dados 16.
- App + API PHP + instalador no Chrome (4.2): 37/37 (instalação, cadastro, privacidade, tentativas de burlar pagamento, pedido, confirmação, notificações entre os lados, mensagens, créditos, formas aceitas, fila, auditoria, atualização preservando dados).
- Web Push: payload criptografado em PHP decifrado corretamente e assinatura VAPID validada.
- Modo demonstração (sem servidor): 27/27.
- **Não testado aqui:** servidor MySQL real (indisponível neste ambiente — os testes rodaram a mesma API sobre SQLite), Mercado Pago, entrega de push, Z-API/Meta, Resend.
