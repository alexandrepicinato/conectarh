# Encaixa — armazenamento de imagens: hoje na pasta `storage`, amanhã no S3

## Como está implementado (4.5.0)
- **Uma camada só** (`api/lib/enc_storage.php`) faz gravar, ler, apagar e gerar o link. O resto do sistema só conhece a **chave** do arquivo: `encaixa/{perfil|logo|trabalho|projeto}/AAAA/MM/<32 hex>.jpg|png`.
- **Driver `local` (padrão):** a pasta `storage/` fica ao lado do `index.html`. Ela é fechada para acesso direto (`Require all denied`), e as imagens saem por `api/img.php` com link assinado (HMAC-SHA256), válido até o fim do dia seguinte. A chave da assinatura é criada sozinha em `storage/.chave`.
- **Driver `s3`:** já está escrito, para AWS S3, Cloudflare R2, Wasabi, MinIO e outros compatíveis. Grava e apaga com assinatura SigV4, e entrega por link pré-assinado de 2 dias, sem SDK e sem Composer, só com cURL.
- A assinatura foi conferida com 3 exemplos oficiais da documentação da AWS. O fluxo completo também foi testado contra um S3 simulado que confere a assinatura: cópia, conferência, envio, giro, remoção e link antigo redirecionando.
- **Privacidade:** quem não pode ver a foto de perfil ou o logo (antes do desbloqueio) não recebe link nenhum. A chave sozinha não abre o arquivo.
- **Ciclo de vida:** foto trocada, girada ou excluída é apagada do armazenamento. Imagens enviadas e nunca salvas no cadastro são apagadas depois de 2 dias, numa limpeza automática que roda em 1 de cada 10 envios.

## Quando migrar (gatilhos)
| Sinal | Limite sugerido |
|---|---|
| Espaço usado pela pasta `storage` | > 60% da cota de disco da hospedagem |
| Volume | > 20 GB ou > 100 mil imagens |
| Mais de um servidor ou balanceador | imediato (o disco local não é compartilhado) |
| Tráfego de imagens deixando o site lento | quando o PHP entregando imagens pesar na CPU |

**Estimativa de volume.** Por imagem: perfil ≈ 60 KB, trabalho ou projeto ≈ 350 KB (já reduzida no celular e no servidor). O limite é de 30 itens por profissional, ou seja, no máximo cerca de 10 MB por pessoa. Com uma média de 8 itens, **10 mil profissionais ≈ 29 GB**.

**Custo de referência (AWS São Paulo, S3 Standard):** US$ 0,0405 por GB/mês. 29 GB dariam **≈ US$ 1,20/mês** de armazenamento. O custo que mais pesa é a transferência para a internet. Se o tráfego crescer, coloque o CloudFront na frente ou use o Cloudflare R2, que não cobra saída. Confira os valores na calculadora da AWS antes de decidir.

## Passo a passo da migração (sem parar o app)
1. **Criar o bucket privado** (ex.: `encaixa-imagens`, região `sa-east-1`). Deixe "Block all public access" ligado.
2. **Criar um usuário IAM só para o app**, com a política abaixo, e gerar a chave de acesso:
```json
{ "Version": "2012-10-17", "Statement": [{ "Effect": "Allow",
  "Action": ["s3:PutObject","s3:GetObject","s3:DeleteObject"],
  "Resource": "arn:aws:s3:::encaixa-imagens/encaixa/*" }] }
```
3. **Preencher o `api/config.php`** ainda com `'driver' => 'local'` (veja `config.storage.exemplo.txt`).
4. **Copiar:** `php api/tools/storage-migrar.php para-s3`. As chaves são as mesmas, então nada muda no banco.
5. **Trocar** para `'driver' => 's3'` e rodar `php api/tools/storage-migrar.php conferir`. Tem que dar "faltando: 0".
6. Os links antigos de `api/img.php` que ainda estiverem abertos redirecionam sozinhos para o S3.
7. **Depois de 7 dias sem problema**, apague a pasta `storage/encaixa` (guarde um backup antes).

## Escala maior (próximos degraus)
- **CDN:** CloudFront com OAC na frente do bucket. Com `'cdn' => 'https://img.seudominio.com', 'publico' => true`, os links passam a ser diretos e ficam em cache na borda. Use isso só se aceitar que fotos de trabalho fiquem acessíveis por URL. Para manter a foto de perfil privada, siga com o link pré-assinado ou use "signed cookies" do CloudFront.
- **Regras de ciclo de vida do bucket:** apagar versões antigas depois de 30 dias e mover `encaixa/trabalho/*` para Standard-IA depois de 90 dias.
- **Envio direto do celular para o S3** (presigned PUT): tira o PHP do caminho do upload. A recodificação passa para uma Lambda, ou continua no celular, que já reduz a imagem.
- **Miniaturas** (ex.: 320 px) geradas no envio, para listas e cartões.
- **Antivírus/moderação:** fila (SQS) com verificação de conteúdo antes de publicar.
