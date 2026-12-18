# Encaixa 4.5.0 — imagens funcionando de verdade + pasta storage (pronto para S3) — 14/12/2026

## O que passa a funcionar
| Onde | O que dá para fazer |
|---|---|
| Meu perfil › Editar meus dados | Enviar, **ver em tela cheia**, **girar**, trocar e remover a foto de perfil |
| Fotos do trabalho | Enviar **várias de uma vez** (no computador também **arrastando**), com **barra de progresso**. Ao tocar numa foto: ver em tela cheia (deslizar ou setas), **legenda**, **girar**, **trocar**, **mudar a ordem** e **excluir** |
| Projetos em destaque | Criar e **editar** (título, descrição e foto), ver a foto em tela cheia e excluir |
| Perfil da empresa | Enviar, girar, trocar e remover o logo |
| Empresa vendo o profissional | Galeria de projetos e fotos com visualizador. A foto de perfil abre em tela cheia (só depois do desbloqueio) |
| Fotos de exemplo antigas (gradientes sem imagem) | Aparecem como "Sem foto · enviar" só para o dono. **Não aparecem mais para as empresas**, nem na contagem 📷 |

## Onde as imagens ficam
- Na pasta **`storage/`** da hospedagem, ao lado do `index.html`, **fechada para acesso direto**. As imagens saem por `api/img.php` com link assinado e com validade.
- Já preparado para **S3** (AWS, R2, Wasabi, MinIO): basta configurar e rodar a cópia. Veja `PLANO-ARMAZENAMENTO-S3.md`.
- Foto trocada, girada ou excluída é apagada. Envios nunca salvos são apagados depois de 2 dias.

## Arquivos
- Tela: `index.html`, `ui/imagens.js` (novo), `ui/limpo.css`, `ui/limpo.js`, `ui/conecta.*`, `ui/profissoes.js`, `ui/brand.svg`
- API: `api/index.php`, `api/img.php` (novo), `api/schema.sql`, `api/lib/enc_storage.php` (novo), `api/lib/uploads.php`, `api/lib/migrate.php`, `api/lib/bootstrap.php`, `api/tools/storage-migrar.php` (novo), `api/config.storage.exemplo.txt`
- `storage/.htaccess` e `storage/index.html` (pasta já protegida)
- `api/config.php` e `api/install.lock` **não** vêm no pacote.

## Instalar
1. Backup dos arquivos e do banco.
2. Descompacte na pasta do app, substituindo.
3. Confira que a pasta `storage/` foi criada ao lado do `index.html`, com permissão 755.
4. Abra `api/index.php?r=health`. Tem que aparecer `"version":"4.5.0"`, `"schema":"4.5.0"` e `"storage":{"driver":"local","ok":true}`. O banco é atualizado sozinho, só com acréscimos.
5. **Só se a 4.4.2 chegou a ser instalada e alguém enviou fotos:** rode `php api/tools/storage-migrar.php legado` (pelo SSH ou por uma tarefa cron única). As imagens de `uploads/encaixa` vão para `storage/`. Enquanto isso não for feito, as fotos antigas continuam aparecendo.
6. Teste: abra `https://seu-dominio/storage/` → deve dar **403 (proibido)**.

## Testes feitos
- **Assinatura S3 (SigV4):** confere com os 3 exemplos oficiais da AWS (GET pré-assinado, PUT e GET com cabeçalho).
- **API (PHP 8.3 + banco de teste):**
  - envio e recodificação;
  - giro no sentido horário (conferido pela posição da faixa vermelha);
  - link assinado: 200 com link válido, 403 com assinatura errada, 410 com link vencido;
  - outro usuário não consegue girar nem usar a imagem;
  - empresa sem desbloqueio não recebe a foto de perfil;
  - troca e exclusão apagam o arquivo;
  - ferramenta `legado` (4.4.2 → storage) e `conferir`.
- **S3:** contra um S3 simulado que confere a assinatura de cada pedido: `para-s3` copiou 9 de 9, `conferir` não encontrou nada faltando, e envio, giro, remoção (404 depois) e link antigo redirecionando funcionaram.
- **Navegador (Chrome 390 px) contra a API local:** foto de perfil enviada e girada; 3 fotos de uma vez; no visualizador, legenda, girar, mover, trocar e excluir; projeto criado e editado. Nenhuma imagem quebrada. No modo demonstração, testado em 390 e 1366 px, sem erros de JavaScript.
- **Não testado:** MySQL e Apache reais da hospedagem, AWS de verdade e fotos HEIC de iPhone.
