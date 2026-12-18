# Encaixa 4.6.0: itens do perfil funcionando de verdade, sem marcar à mão (15/12/2026)

Inclui tudo da 4.5.0 (imagens + pasta storage).

## Como cada item fica ✓
| Item | Pontos | Como é conquistado | O que o profissional faz |
|---|---|---|---|
| CPF verificado | +20 | A equipe aprova o documento | Envia foto ou PDF do RG/CNH → "em análise" → aprovado ou recusado (com motivo) |
| Telefone confirmado | +10 | Código de 6 dígitos no WhatsApp | "confirmar" → recebe o código → digita. Se trocar o telefone, precisa confirmar de novo |
| Foto de perfil | +10 | Imagem enviada | "enviar foto" / "ver" |
| Currículo em PDF | +15 | PDF anexado (até 10 MB) | "anexar PDF" / "ver PDF" · "trocar" · "remover" |
| Vídeo de apresentação | +15 | Vídeo enviado (até 2 min, 80 MB; MP4, MOV ou WEBM) | "enviar vídeo" / "ver" · "trocar" · "remover" |
| Experiências preenchidas | +15 | Pelo menos 1 experiência no currículo | "preencher" abre o editor do currículo |
| Habilidades marcadas | +10 | Áreas ou conhecimentos no currículo | "preencher" |
| Apresentação (bio) | +5 | Resumo profissional com 30 caracteres ou mais | "preencher" |

- Os botões "adicionar/remover" que marcavam o item à mão **saíram**. A API também passou a **ignorar** essas marcações, então nenhum item pode ser forçado por fora da tela.
- Perfis antigos que tinham itens marcados sem arquivo **voltam a contar só o que existe de fato**, e a pontuação deles cai até o arquivo ser enviado.
- Fotos de exemplo, sem imagem, não contam mais pontos.

## Onde os anexos aparecem
- **Empresa com contato liberado:** no perfil do profissional, em "Anexos", aparecem o currículo em PDF e o vídeo (com player).
- **Superadmin › 🪪 Verificações:** fila de documentos. Mostra a imagem ou o PDF, o nome, o CPF, a data de nascimento e a cidade, com os botões **Aprovar** e **Recusar** (o motivo é obrigatório). **O documento é apagado do servidor** depois da decisão, e a decisão fica registrada na auditoria.

## Detalhes técnicos
- **Envio em partes de 1 MB:** funciona mesmo com `upload_max_filesize = 2M` na hospedagem e retoma a parte que falhou.
- **Tipo do arquivo:** é conferido pelo conteúdo, não pelo nome (`%PDF`, JPG, PNG, MP4/MOV, WEBM). Um "PDF" falso é recusado.
- **Vídeo:** `api/img.php` entrega em pedaços (Range). Assim dá para avançar o vídeo, e ele funciona no iPhone.
- **Código do WhatsApp:**
  - usa o provedor já configurado (Z-API ou Meta, em `config.php → whatsapp`);
  - vale 10 minutos, aceita 5 tentativas, 1 pedido por minuto e 5 por dia;
  - se o envio falhar, o profissional vê o aviso.
- **Armazenamento:** tudo na pasta `storage/`. Funciona também no S3 (envio em streaming, sem estourar a memória).

## Arquivos novos ou alterados desde a 4.5.0
`index.html`, `ui/anexos.js` (novo), `ui/imagens.js`, `ui/limpo.css`, `api/index.php`, `api/img.php`, `api/schema.sql`, `api/lib/anexos.php` (novo), `api/lib/enc_storage.php`, `api/lib/uploads.php`, `api/lib/notify.php`, `api/lib/migrate.php`, `api/lib/bootstrap.php`

## Instalar
1. Faça backup.
2. Descompacte na pasta do app, substituindo os arquivos (o pacote traz a 4.5.0 completa).
3. Abra `api/index.php?r=health`. Tem que aparecer `"version":"4.6.0"`, `"schema":"4.6.0"` e `"storage":{"driver":"local","ok":true}`. O banco ganha 6 colunas novas no cadastro do profissional e a tabela `enc_phone_codes`.
4. Para a confirmação do telefone funcionar, o WhatsApp precisa estar configurado (Superadmin › Sistema mostra o status). Se o provedor for Meta, o modelo de mensagem precisa ter um campo de texto.

## Testes feitos
- **API, sem marcação à mão:** enviar `foto/cv/video/skills/bio = 1` não muda nada, tudo continua 0.
- **API, arquivos e limites:** PDF falso recusado; acima do limite recusado; currículo de 2,6 MB enviado em 3 partes; vídeo MP4 enviado e reproduzido no navegador (6 s, com Range).
- **API, telefone:** código errado recusado e código certo aceito. Trocar o telefone zera a confirmação. A falha no envio pelo WhatsApp aparece para o profissional.
- **API, CPF e substituições:** documento → fila do Superadmin → aprovado → CPF ✓ e arquivo apagado. Trocar o currículo ou o vídeo apaga o arquivo anterior.
- **Navegador:** 1366 px (API local) e 390 px (demonstração), sem erros de JavaScript.
- **Não testado:** envio real pelo WhatsApp (o teste não alcança a Z-API), MySQL e Apache da hospedagem, vídeos grandes de iPhone.
