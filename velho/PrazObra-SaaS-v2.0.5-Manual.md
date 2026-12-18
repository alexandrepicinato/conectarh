# PrazObra SaaS 2.0.5

Entrega de 19/11/2026. Base: Planora Gestão de Custos 1.1.3. Identidade visual PrazObra em azul e branco.

## Cronograma — versão 2.0.5

### Novidades — abertura em hoje, nomes e rolagem contínua

Ao abrir uma obra, o **dia de hoje fica no centro da área de tempo**, considerando a largura ocupada pelo menu e pelos lotes. Hoje / tecla T retorna à mesma posição central. O cronograma também inclui hoje quando todas as atividades estão no passado ou no futuro. Início / Home mostra o início das atividades da obra.

**Todas as atividades recebidas da obra ficam disponíveis na mesma rolagem**, sem botão Carregar mais. Para manter o navegador leve, o desenho usa uma janela de linhas visíveis e uma margem de antecipação: ao rolar, novas linhas são desenhadas automaticamente. A seleção usa os índices da lista completa. Isso não é paginação manual nem exclui atividades da obra.

- As barras mostram o **nome próprio da atividade**; registros antigos sem nome próprio usam o nome do pacote existente como identificação.
- Em barras curtas, o nome também aparece ao lado, para manter a leitura. Nomes longos são abreviados visualmente e aparecem completos nos detalhes.
- Passar o mouse ou focar uma barra abre um **cartão separado** com nome, lote, pacote opcional, início/fim, duração, avanço e observações. O cartão permite editar, quando o perfil autoriza, e pode ser fechado.
- O cabeçalho tem três níveis: **mês, semana e dia**, com distinção de fins de semana e faixa escura do dia atual.
- Organizar permite alternar **Por lote** e **Por data**; a busca também encontra os nomes próprios.
- As transições de hover/cartão são curtas e respeitam a preferência de movimento reduzido. Posição/largura do zoom não recebem animação que altere o ponto de referência.

A referência visual enviada foi usada na leitura do calendário e das atividades; foram mantidos o tema, a lateral e os controles PrazObra. Esta entrega não é uma cópia integral de outra plataforma.

### Nome livre e pacote opcional

1. Abra Nova demanda, use N/Insert, arraste um período ou dê duplo clique na área de tempo.
2. Escolha o lote e **digite o nome da atividade**, com até 190 caracteres.
3. Conforme digita, a lista apresenta até oito pacotes correspondentes. Clique numa sugestão ou use ↓/↑ e Enter para aproveitá-la.
4. Também é possível continuar digitando e salvar diretamente **sem pacote**. Nenhum pacote oculto é criado para isso.
5. Desvincular pacote mantém o nome digitado. Alterar o nome por digitação também remove a seleção anterior do pacote.
6. Preencha início/fim e demais dados e clique em Salvar atividade. O nome é guardado numa coluna própria e usado na barra/cartão.

A vinculação de pacotes de outra obra/empresa é recusada pelo servidor. Perfis leitores não podem criar/editar. A atividade livre continua associada à obra e ao lote; pacotes são apenas um vínculo opcional. Os nomes próprios também são apresentados no planejamento semanal e na listagem/exportação de medições.

### Área inteira ao lado do menu — sem barra superior

O cronograma ocupa automaticamente **toda a altura disponível da janela ao lado do menu lateral**, desde o topo até a parte inferior. Nessa rota, a barra superior do workspace e a faixa azul de empresa/assinatura não são renderizadas. O comando Expandir/Reduzir área foi removido; a expansão é permanente enquanto o cronograma está aberto.

Um botão **Recolher menu** aparece junto ao título do cronograma. Ao clicar, a lateral fica oculta por completo e o gráfico passa a ocupar a largura liberada. O botão muda para **Mostrar menu**, permitindo reabrir a navegação a qualquer momento. A seta interna da lateral executa a mesma ação. No computador, a preferência é salva no navegador; no celular, o controle abre/fecha a navegação sobreposta conforme o tamanho da tela.

Os acessos **Minha conta** e **Assinatura e faturamento** ficam no rodapé da lateral. Faturamento só aparece para administradores da empresa e continua protegido pelo backend. O projeto pode ser trocado pelo seletor já existente na lateral ou por Voltar aos projetos.

A remoção da barra superior e da faixa é específica do cronograma. Outras páginas conservam seus acessos habituais. Ao sair do cronograma, o layout normal é restaurado.

Os lotes permanecem na faixa compacta de **56 px**, com opção Mostrar nomes (160 px). A área do tempo se recalcula quando a lateral é recolhida/reaberta; zoom, seleção, criação por período e faixa escura do dia atual são mantidos.

### Zoom no ponto do mouse

Os botões **+ / −**, as teclas + / − e o teclado numérico ampliam/reduzem a escala temporal. A referência é a **última posição do mouse dentro do cronograma**: ao mover o mouse para o lado desejado e clicar no botão +, o dia apontado permanece naquela posição enquanto o entorno é ampliado. Mover o mouse até a barra de ferramentas não apaga a referência.

O cálculo usa a largura atual dos rótulos e a rolagem horizontal, e acumula cliques rápidos. Antes de posicionar o mouse, a referência é o centro da área de tempo. Os limites de zoom são 2 a 64 px/dia. No início/fim da área, a rolagem respeita a borda disponível.

### Criar atividade/demanda

| Ação | Resultado |
|---|---|
| Arrastar um espaço vazio, no modo Criar período | Destaca um intervalo inclusivo e abre o cadastro ao soltar, com início/fim e lote/pacote da linha inicial. Arrastar para a esquerda também funciona. |
| Duplo clique na área de tempo, inclusive numa barra | Abre uma **nova** atividade/demanda no dia apontado. A área vazia à direita também recebe o gesto. |
| Clique simples no espaço vazio, depois Enter | Abre o cadastro no dia selecionado. |
| + Nova demanda, N ou Insert | Abre o cadastro; usa o período selecionado quando disponível. |
| Botão de lápis do lote ou Enter com uma barra selecionada | Edita a atividade existente. |
| Salvar atividade ou Ctrl+S no formulário | Confirma o cadastro/edição. Não grava apenas ao selecionar um período. |

Se não houver lotes, crie um pelo botão **+ Lote**. Nome da atividade e lote são obrigatórios; pacote é opcional. **+ Pacote** continua disponível para criar um pacote intencionalmente e usá-lo como sugestão.

### Selecionar e mover barras

- **Shift + arrastar**, ou o modo **Arrastar: selecionar atividades**, marca as barras atravessadas pelo retângulo.
- Clique numa barra a seleciona. Ctrl/Cmd amplia ou alterna a seleção.
- **Alt + arrastar uma barra** altera suas datas, preservando a duração em dias úteis.
- O modo padrão ao abrir é **Arrastar: criar período**. Um arraste que começa em uma barra seleciona barras; para criar um intervalo, comece no espaço vazio ou use duplo clique.

### Atalhos

| Atalho | Ação |
|---|---|
| + / − (também teclado numérico) | Zoom no último ponto do mouse |
| N / Insert | Nova atividade/demanda |
| Enter | Criar no período selecionado ou editar a única barra selecionada |
| Ctrl+S / Ctrl+Enter no cadastro | Validar e enviar o formulário |
| Delete, com uma barra selecionada | Solicitar exclusão com confirmação |
| ← / → | Deslocar o período em 7 dias |
| Shift + ← / → | Deslocar em 30 dias |
| Home | Voltar ao início do cronograma |
| T | Mostrar o período do dia atual |
| Esc | Cancelar gesto/período, limpar seleção ou fechar diálogo |

Os atalhos ficam ativos enquanto a rota do cronograma está aberta, sem depender de clicar no desenho antes. Não interceptam digitação em campos de formulário. Perfis leitores mantêm navegação/zoom/seleção; criar, editar e excluir continuam bloqueados.

### Dia atual

Uma **faixa vertical cinza escura translúcida**, com borda escura, destaca a coluna inteira do dia atual, inclusive no cabeçalho e na região vazia do gráfico. Sua largura acompanha o zoom e as barras continuam clicáveis. O botão Hoje ou a tecla T traz o dia para a área visível. A data é a do navegador do usuário e é reavaliada a cada minuto.

### Ressimular

Ressimular mantém a prévia **Antes / Depois** e o término proposto. Escolha toda a obra ou as barras selecionadas e confirme somente depois de revisar. Atividades iniciadas/concluídas/bloqueadas permanecem fixas; IDs, avanço, linha de base, medições e vínculos são preservados. Se o calendário ou dados mudarem após a prévia, o servidor exige uma nova simulação antes de aplicar.

### Atualizar PrazObra 2.0.x

1. Faça backup dos arquivos, banco e anexos/chave privada.
2. Extraia o **conteúdo** de `PrazObra-SaaS-v2.0.5-ATUALIZACAO-Atividades-Livres.zip` na mesma pasta da instalação. Sobrescreva os arquivos, incluindo `index.html`, `assets`, PHP e `.htaccess`.
3. Preserve `api/config.php` e `api/config.local.php`; eles não estão no ZIP de atualização.
4. Recarregue com **Ctrl+F5**. Se houver cache no painel da hospedagem/CDN, limpe-o.
5. Confira **v2.0.5** no cabeçalho do cronograma. O menu deve continuar acessível e a barra superior deve estar ausente; use Recolher menu / Mostrar menu.

**Esta versão atualiza a estrutura das atividades automaticamente.** No primeiro acesso autenticado aos dados, a migração idempotente adiciona `atividades.nome` e permite `pacote_id` nulo. A conexão do app precisa ter permissão ALTER nessa tabela. Faça backup do banco antes de extrair a atualização. Não execute novamente o instalador ou `atualizar-saas.php` para uma instalação que já está no SaaS 2.0.x. A instalação nova já inclui essas colunas. Para Planora 1.1.3, continua necessário seguir a migração SaaS abaixo.

## O que está incluído

| Área | Recursos |
|---|---|
| SaaS multiempresa | Cadastro público, acesso por identificador de empresa, administradores e membros, isolamento no servidor, painel separado do superadministrador |
| Planos | Mensalidade fixa ou base + obra ativa excedente, quantidade incluída, valor por excedente, limites de obras, usuários, módulos e armazenamento |
| Cobrança | Faturas por empresa, Checkout Pro Mercado Pago em janela dedicada, reabertura de checkout, confirmação por webhook/API, renovação do acesso e histórico |
| Cadastro fiscal | CPF/CNPJ numérico ou alfanumérico, razão social/nome, fantasia, IM/IE, endereço completo, município/IBGE, responsável, contatos financeiro e fiscal, orientação de retenção e observações |
| Qualidade | FVS e FVM, modelos próprios e versionados, itens críticos, checklists, justificativas, conclusão aprovada/reprovada e reabertura pelo administrador com histórico |
| Diário | Registro por obra/data, clima, atividades, ocorrências, equipe, equipamentos, visitantes, observações, rascunho, finalização e reabertura |
| Anexos | Fotos/documentos privados, acesso autenticado, limite de armazenamento por assinatura, indicador de utilização, exclusão e liberação de espaço |
| Financeiro | Contas a pagar/receber, categorias, favorecidos, documentos, vencimentos, baixas parciais, estornos, saldos e cancelamento |
| Entrada de dados | Lançamento manual, importação de XLSX/CSV com prévia e recebimento autenticado de títulos por API |
| Fechamento financeiro | Captura de custos reais, baixas das contas a pagar, saldos contratuais e orçamento de referência do próprio PrazObra |
| Operação | Auditoria, suspensão de empresas, bloqueio de módulos não contratados e rotina cron de mensalidades/notificações/limpeza |

## Instalação nova

Requisitos: PHP 8.1–8.4, PDO MySQL, mbstring, session, JSON, fileinfo e OpenSSL; MySQL 8 ou MariaDB 10.6+; Apache/LiteSpeed com `.htaccess`; HTTPS público para Mercado Pago. Não exige Node, Docker, Redis, Supervisor ou acesso root na hospedagem.

1. Crie um banco vazio e um usuário com permissões nesse banco.
2. Extraia o **conteúdo** de `PrazObra-SaaS-v2.0.5-COMPLETO-public_html.zip` na pasta desejada do domínio.
3. Preencha `api/config.php` com o acesso ao banco e uma `install_key` longa e exclusiva. Se existir `api/config.local.php`, ele tem prioridade.
4. Abra `instalar.php`. Informe a chave e os dados do dono da plataforma; a senha deve ter 10 a 72 bytes.
5. Acesse `/#/superadmin/login` com essas credenciais. Configure planos e Mercado Pago.
6. Acesse `/#/cadastro` para cadastrar empresas. O identificador informado nesse cadastro é usado para entrar em `/#/login`.
7. Remova `instalar.php` e `atualizar-saas.php` após concluir. O sistema também bloqueia a configuração inicial quando já existe dono da plataforma.

A instalação inicial cria a empresa **principal**. Numa instalação vazia, o primeiro administrador dessa empresa recebe o e-mail e a senha informados na configuração inicial. O dono da plataforma e o administrador da empresa usam cadastros e sessões separados.

## Atualizar o Planora existente

1. Faça backup dos arquivos e do banco.
2. Extraia `PrazObra-SaaS-v2.0.5-ATUALIZACAO-Atividades-Livres.zip` na mesma pasta da instalação, sobrescrevendo os arquivos e incluindo o `.htaccess`.
3. Preserve `api/config.php` e `api/config.local.php`. Eles não estão no ZIP de atualização.
4. Abra `atualizar-saas.php` e informe a `install_key` da instalação. Crie as credenciais do superadministrador.
5. Os registros anteriores ficam na empresa **principal**. Usuários existentes mantêm suas senhas. Eles devem entrar novamente, usando o identificador `principal`.
6. Recarregue com Ctrl+F5 para carregar a identidade PrazObra e os módulos novos.
7. Remova as páginas de configuração inicial após a migração.

**A migração de banco é necessária.** A aplicação adiciona `empresa_id` às tabelas raiz e torna configurações e e-mails únicos dentro de cada empresa. Os dados das obras continuam vinculados aos respectivos projetos. Não importe somente `03_saas.sql`: a página de atualização também executa a conversão das tabelas existentes.

A migração usa alterações DDL e deve ser feita com backup disponível. Ela pode ser executada novamente enquanto a configuração do dono não tiver sido concluída, verificando as colunas e índices já existentes. Depois da criação do dono, o formulário fica bloqueado.

## Rotas principais

| Endereço após a pasta de instalação | Finalidade |
|---|---|
| `/#/` | Apresentação pública e planos; área inicial para usuário autenticado |
| `/#/cadastro` | Empresa, acesso, faturamento/NFS-e, plano e checkout |
| `/#/login?empresa=identificador` | Entrada de uma empresa |
| `/#/assinatura` | Plano, estimativa mensal, dados fiscais, faturas e pagamentos |
| `/#/superadmin/login` | Entrada do dono da plataforma |
| `/#/superadmin` | Empresas, planos, faturas, Mercado Pago, emissor fiscal e auditoria |
| `/#/app/qualidade/fvs` | Fichas de verificação de serviços |
| `/#/app/qualidade/modelos-fvs` | Modelos de FVS |
| `/#/app/qualidade/fvm` | Fichas de verificação de materiais |
| `/#/app/qualidade/modelos-fvm` | Modelos de FVM |
| `/#/app/diario` | Diário de obra e anexos |
| `/#/app/financeiro` | Contas a pagar/receber, importação e baixas |
| `/#/app/custos/dados-app` | Gerar análise usando dados do próprio sistema |

A navegação usa `#`, mantendo compatibilidade com instalação em subpastas. O nome técnico `planora-api.php` foi preservado para compatibilidade com a API existente; as telas e mensagens usam PrazObra.

## Planos e preço por obra

O superadministrador pode criar e editar planos, preços e limites.

- **Fixo:** a cobrança é o valor base do plano.
- **Por obra:** `base + máximo(0, obras ativas − obras incluídas) × preço mensal por obra excedente`.
- A contagem faturável considera obras com `arquivado_em` vazio. Obras arquivadas continuam contando no limite de obras cadastradas, mas ficam fora do adicional de preço.
- `max_obras = 0` e `max_usuarios = 0` representam ausência desses limites de cadastro. `armazenamento_gb = 0` impede novos uploads.
- O valor é calculado no servidor. O navegador envia o plano ou a fatura, não o preço a cobrar.
- A fatura guarda a composição de preço no momento da geração. Alterar o plano ou a quantidade de obras modifica a estimativa da próxima fatura; não altera uma fatura já gerada.
- O ciclo pago tem 30 dias. Não há cálculo de pró-rata nem débito automático no cartão.
- O cron pode gerar a próxima mensalidade até três dias antes do vencimento. O pagamento é concluído pela empresa no Checkout Mercado Pago.

Os valores iniciais dos planos públicos são editáveis no superadministrador. O plano privado **Legado** mantém a empresa principal sem cobrança automática após a migração. Configure o plano comercial desejado para ela no painel.

Desmarcar **público** retira um plano do cadastro de novas empresas. Desmarcar **ativo** também bloqueia as assinaturas vinculadas a esse plano. Empresas suspensas ou assinaturas sem período válido acessam apenas a regularização, sem operar as obras.

## Mercado Pago

Em **Superadministrador → Mercado Pago e configurações**:

1. Informe a URL HTTPS pública da pasta do PrazObra, sem barra no final.
2. Informe o Access Token da conta recebedora e o segredo de assinatura do webhook.
3. Escolha sandbox ou produção e habilite o checkout.
4. No painel do Mercado Pago, configure o evento de pagamentos para:

```text
https://SEU-DOMINIO/PASTA/planora-api.php?r=pagamentos/webhook
```

O cadastro de empresa pode criar a fatura e abrir o checkout em janela dedicada. A tela **Minha assinatura** permite pagar, reabrir o checkout e usar **Já paguei · verificar**. Os meios disponíveis dependem da conta/configuração do Mercado Pago.

O sistema consulta a API oficial e valida referência, empresa, fatura, valor, moeda BRL, conta recebedora e ambiente antes de liberar o período pago. Retorno do navegador e parâmetros da URL não ativam a assinatura. Webhooks repetidos não duplicam dias de acesso. Estorno/chargeback da fatura que sustenta o acesso atual torna a assinatura pendente; pagamentos duplicados ficam registrados para conciliação.

As notificações são persistidas numa fila MySQL. Há processamento inicial na recepção e retomada pelo cron em falhas transitórias, com até dez tentativas. A assinatura HMAC e a janela de validade são verificadas antes de aceitar a notificação. **Já paguei** também permite reconciliação autenticada pelo servidor.

O token e o segredo podem ser fornecidos por variáveis `MERCADOPAGO_ACCESS_TOKEN` / `MERCADO_PAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET`. Credenciais salvas pelo painel são criptografadas. Preserve a chave privada e o banco nos backups; a chave não é enviada ao navegador.

A integração incluída cobra a **assinatura do SaaS**. O financeiro das obras registra seus próprios títulos e baixas, sem debitar valores de clientes automaticamente.

## Dados fiscais e NFS-e

O cadastro solicita os dados do tomador e o painel do superadministrador permite configurar os dados do emissor, serviço, CNAE, lista de serviço, regime e alíquota informada. O preenchimento inicial pode aproveitar nome e contato informados no próprio cadastro. Os dados podem ser atualizados em Minha assinatura.

**Está incluída a coleta e exportação dos dados para preparação fiscal. Não está incluída a emissão automática de NFS-e, autorização na prefeitura, assinatura de DPS ou emissão de DANFSe.** Para emissão real, é necessário integrar o emissor/prefeitura e configurar os dados e credenciais fiscais correspondentes.

A exportação por fatura contém `nota_emitida: false`. Ela não deve ser tratada como nota fiscal. A validação local de CPF/CNPJ não faz consulta cadastral à Receita Federal. Inscrições, enquadramento e retenções precisam refletir a situação fiscal real da empresa.

## FVS e FVM

1. Cadastre um modelo no menu correspondente. Digite um item por linha; prefixe com `!` para marcar item crítico.
2. Selecione uma obra e crie a ficha. O modelo é copiado para a ficha, preservando a versão usada.
3. Preencha os resultados: conforme, não conforme ou não aplicável. A finalização exige respostas e justificativas das não conformidades; item crítico não aplicável também precisa de justificativa.
4. Uma ficha finalizada recebe situação aprovada ou reprovada e registra o responsável autenticado. A ficha finalizada só volta a ser editável após reabertura pelo administrador.
5. Os anexos ficam disponíveis depois de salvar a ficha.

O registro do responsável é feito pelo usuário autenticado. Não há assinatura digital ICP-Brasil nesse fluxo.

## Diário e armazenamento

O diário tem um registro por obra/data. Salve o rascunho para anexar fotos e documentos. A finalização impede a edição até reabertura pelo administrador.

A cota corresponde ao total de anexos mantidos pela empresa, compartilhado entre diário, qualidade e financeiro. É definida por plano em **GB decimais**. A exclusão de um anexo libera espaço na cota. Reduzir o limite não apaga os arquivos existentes; novos uploads ficam bloqueados enquanto a utilização superar o limite.

Cada arquivo pode ter até **25 MiB**. Formatos permitidos: JPG/JPEG, PNG, WEBP, PDF, CSV e XLSX. A extensão e o tipo detectado são conferidos. O armazenamento é privado, fora da pasta pública, e o download exige autenticação e acesso à obra.

Na hospedagem, habilite `fileinfo` e configure `upload_max_filesize` e `post_max_size` para comportar o tamanho desejado, por exemplo `25M` e `30M`. Essas opções dependem do painel PHP da hospedagem.

## Financeiro e importação

- Crie contas do tipo **pagar** ou **receber**, com descrição, valor, emissão e vencimento.
- Registre pagamentos ou recebimentos por baixas parciais. Uma baixa não pode exceder o saldo.
- O estorno preserva o histórico. Para cancelar um título, estorne primeiro as baixas ativas.
- A importação aceita **XLSX e CSV**, apresenta prévia e cria títulos em aberto. As baixas são registradas separadamente.
- O modelo CSV disponível no painel pode ser aberto pelo Excel. As colunas obrigatórias são `tipo`, `descricao`, `vencimento`, `valor` e `referencia_externa`.
- Colunas adicionais: `projeto_id`, `categoria`, `favorecido`, `documento` e `emissao`. Sem `projeto_id`, usa-se a obra selecionada.
- A referência externa é obrigatória na importação e permite ignorar títulos já recebidos da mesma origem na mesma obra.
- Até 5.000 linhas por arquivo na interface, enviadas em lotes de até 1.000. Uma falha em lote posterior não desfaz lotes anteriores; as referências permitem repetir o envio sem duplicar os registros.
- A leitura de XLSX usa a primeira aba visível e os valores armazenados nas células. Fórmulas não são executadas. Planilhas com calendário de datas 1904 devem ser exportadas para CSV; arquivos antigos `.xls` devem ser salvos como `.xlsx` ou CSV.

## API financeira

A chave é configurada pela empresa em **Configurações → Integrações → Plataforma**. Use HTTPS e mantenha a chave em sistemas de integração autorizados.

```http
POST /PASTA/planora-api.php?r=financeiro/api_receber
Content-Type: application/json
X-Api-Key: SUA-CHAVE
X-PrazObra-Empresa: identificador-da-empresa
```

```json
{
  "projeto_id": 123,
  "linhas": [
    {
      "tipo": "pagar",
      "descricao": "Compra de materiais",
      "categoria": "Materiais",
      "favorecido": "Fornecedor",
      "documento": "NF-123",
      "emissao": "2026-11-18",
      "vencimento": "2026-12-18",
      "valor": 1250.50,
      "referencia_externa": "ERP-TITULO-123"
    }
  ]
}
```

O servidor valida empresa, chave, plano e obra. Títulos repetidos com a mesma referência/origem/obra são ignorados. O cabeçalho antigo `X-Planora-Empresa` continua aceito. A entrada de documentos de custos via `custos/api_receber` também foi preservada e recebe a identificação da empresa.

## Fechamento com os dados do próprio app

Em **Dados financeiros do app**, escolha mês e fontes:

- lançamentos de custos reais até o mês;
- baixas ativas de contas a pagar até o mês;
- saldos dos contratos não cancelados;
- orçamento principal como referência.

A operação cria uma nova revisão do fechamento. O orçamento não vira despesa; saldos contratuais ficam separados do custo realizado. Se o mesmo gasto tiver sido cadastrado em custos reais e no financeiro, escolha somente uma dessas fontes. Recebimentos de clientes não são somados como custo da obra.

## Cron e arquivos privados

Programe no painel da hospedagem, por exemplo a cada cinco minutos, usando o PHP CLI 8.1 ou superior:

```text
php /home/SEU_USUARIO/public_html/PASTA/api/lib/cron.php
```

A rotina gera mensalidades próximas do vencimento, retoma notificações de pagamento e remove arquivos privados já excluídos. Ela não pode ser executada pela web. Não envia e-mails ou WhatsApp.

A aplicação tenta criar pastas privadas fora do DocumentRoot para anexos e chave de criptografia. Se a hospedagem exigir caminhos explícitos, acrescente ao retorno da configuração PHP:

```php
'saas_storage_path' => '/home/SEU_USUARIO/prazobra-private/anexos',
'saas_key_file' => '/home/SEU_USUARIO/prazobra-private/segredo.key',
```

Essas pastas precisam ser graváveis pelo PHP e não devem ficar publicamente acessíveis. O caminho da chave não deve ser trocado sem mover/restaurar a chave original. Inclua o banco, os anexos e a chave privada nos backups.

## Diagnóstico e validação

`verificar-api.php` verifica os requisitos básicos. `planora-api.php?r=auth/me` responde JSON; sem login, o retorno é `{"usuario":null}`. Se houver HTML nesse endereço, confira envio dos arquivos, execução de PHP e regras de reescrita, inclusive na pasta superior.

Nesta versão foram aprovadas **158 verificações**: 104 casos reais de API/PHP/MariaDB, 25 de componentes/eventos, 17 do motor do cronograma e 12 do layout/navegação. Foram testadas a migração de uma tabela legada sem nome/com pacote obrigatório, a instalação vazia, nomes livres, pacotes opcionais, isolamento de empresas, leitores, sugestão/desvinculação na interface, nomes nas barras, cartão de detalhes, acesso à última linha em uma lista de mil atividades e centralização de hoje. Sintaxe e referências locais foram conferidas no pacote final.

Foram testados instalação nova e migração, preservação de obra anterior, isolamento entre empresas, modelos e fichas, cotas e anexos, baixas/estornos, importação, preço por obra, webhook, estorno da assinatura, credenciais criptografadas e geração mensal idempotente.

**Limites dos testes:** Mercado Pago foi simulado, sem transação real. A conta produtiva, a prefeitura/emissor fiscal e a hospedagem do usuário não foram acessados. Os testes HTTP usaram PHP 8.4.24 e MariaDB 11.8.6; Apache/LiteSpeed e PHP 8.1–8.3/MySQL 8 não foram executados. O navegador gráfico não pôde iniciar neste ambiente; os testes de componentes não substituem a revisão visual após instalar.

## Mapa para manutenção

| Arquivo / grupo | Função |
|---|---|
| `api/lib/tenancy.php` | Empresa autenticada, configurações isoladas, assinatura, limites, preço e geração mensal |
| `api/lib/cronograma_schema.php` | Atualização idempotente para nome livre e pacote opcional |
| `api/lib/access.php` | Acesso por empresa/obra e validação de relações |
| `api/lib/saas_migration.php` / `saas_setup.php` | Migração das raízes e configuração inicial do dono |
| `api/lib/mercadopago.php` | Preferências, validação de pagamentos, criptografia e fila |
| `api/lib/storage.php` | Caminhos privados, utilização, vínculos e limpeza de anexos |
| `api/lib/native_finance.php` | Captura financeira a partir dos dados do app |
| `api/lib/billing_profile.php` | Cadastro e validação local dos dados fiscais |
| `api/modules/saas.php` | Cadastro público, empresa, assinatura, fatura e exportação fiscal |
| `api/modules/plataforma.php` | Painel do superadministrador |
| `api/modules/pagamentos.php` | Checkout, reconciliação e webhook |
| `api/modules/qualidade.php` | Modelos e fichas FVS/FVM |
| `api/modules/diario.php` | Diário de obra |
| `api/modules/arquivos.php` | Envio, listagem, download e exclusão de anexos |
| `api/modules/financeiro.php` | Títulos, baixas, estornos e importações |
| `assets/saasUI-v205.js` | Apresentação, cadastro fiscal, assinatura e superadministrador |
| `assets/ObraModulos-v205.js` | Telas de qualidade, diário, financeiro e anexos |
| `assets/spreadsheet-v205.js` | Leitura local de XLSX/CSV |
| `api/lib/cron.php` | Manutenção CLI |

A interface original recebida estava compilada. Os módulos novos são JavaScript legível e o backend permanece PHP editável. Não há processo npm/build obrigatório na hospedagem.

## Referências técnicas consultadas

- [Mercado Pago — preferências do Checkout Pro](https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-preferences/create-payment-preference)
- [Mercado Pago — notificações de pagamento](https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-preferences/payment-notifications)
- [Mercado Pago — abertura do checkout em janela](https://www.mercadopago.com.br/developers/pt/docs/checkout-pro-preferences/additional-settings/opening-schema)
- [Receita Federal — cálculo do DV do CNPJ alfanumérico](https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/documentos-tecnicos/cnpj)
- [Portal NFS-e — documentação técnica atual](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/documentacao-atual)
