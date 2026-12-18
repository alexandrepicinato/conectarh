# Gestrix 4.4.113 — Replanejamento por IA que entrega no prazo + SQL da Incorporadora com diagnóstico e desfazer

Base: 4.4.112 (Incorporadora já virou a obra **Kimber Empreendimento**; o menu Incorporadora não existe mais no código).

## 1. Replanejamento por IA terminando no prazo

**Problema:** a IA só podia propor novo início e nova duração. Como o Gantt nunca deixa uma atividade começar antes
do que as predecessoras permitem, a única alavanca que funcionava era cortar duração — por isso ela "só encurtava prazos".

**Agora (Obra Ritmo › Cronograma › IA › Replanejamento terminando no prazo):**

| Antes | 4.4.113 |
|---|---|
| Só início/duração | + **sobreposição de serviços** (dependência TI → II com defasagem, ou redução de defasagem) |
| Corte de duração livre | Corte só com o **recurso declarado** (equipe, sábado, equipamento), máximo **40%** por atividade, recusado em atividade com folga |
| "Fim estimado" escrito pela IA | Término **conferido no motor do Gantt**: término hoje, término com o plano, se entrega no prazo e quantos dias úteis faltam |
| Uma chamada | Se a simulação não fecha, a IA recebe o resultado e faz **2ª rodada** (conta como 1 análise) |
| Lista de propostas | **Plano de entrega**: dependências, propostas com alavanca/recurso, **plano de ação** (responsável e data-limite), **recursos extras** (período e custo) e **decisões da gestão** quando não dá |
| Aplicar só atividades | Aplica atividades **e** dependências na mesma simulação do Gantt, com ponto de restauração e Desfazer |

- Alavancas, em ordem: sobrepor serviços › frentes paralelas › antecipar inícios presos por data e suprimentos (régua 6-3-2 semanas) › reforço/turno/sábado › resequenciar/dividir.
- Quando o Gantt confirma o prazo, o plano completo já vem marcado (dá para desmarcar item a item).
- Configuração opcional: `cronograma_ia_rodadas_prazo` (1 a 3; padrão 2).
- Análises antigas continuam abrindo normalmente.

Arquivos: `app/lib/CronogramaIA.php`, `app/lib/CronogramaIASimulacao.php` (novo), `app/rotas/api/cronograma_ia.php`,
`obraritmo/app/Planning.php`, `obraritmo/app/Domain.php`, `obraritmo/api.php` (replan e replan_preview aceitam
`dependency_changes`, opcional e retrocompatível), `obraritmo/assets/cronograma-ia.js/.css`, `obraritmo/assets/gantt-gestrix.js`,
`obraritmo/index.php`, `obraritmo/sw.js`, `sw.js`.

## 2. Migração da Incorporadora em SQL (phpMyAdmin)

| Ordem | Arquivo | O que faz |
|---|---|---|
| 1 | `database/08a_incorporadora_diagnostico.sql` | **Somente leitura.** 1º resultado: as 18 tabelas usadas (todas "ok"). 2º: contagens e travas (nenhuma "TRAVA"). |
| 2 | `database/08_incorporadora_para_obra.sql` | Migração (mesma da 4.4.112) + guarda quais lançamentos de pontos foram reapontados. Última linha: `MIGRAÇÃO CONCLUÍDA` e `demandas_na_obra` = `demandas_incorporadora`. |
| — | `database/08b_incorporadora_desfazer.sql` | Só se precisar voltar, logo após a migração e com os arquivos da 4.4.111. Trava se alguma demanda migrada já foi alterada (`@forcar := 1` para ignorar). |

## Instalação

1. Backup do banco (phpMyAdmin › Exportar).
2. Extrair o pacote de atualização por cima do `public_html`.
3. Se a migração ainda não foi feita: phpMyAdmin › SQL › rodar o **08a** › conferir › rodar o **08**.
4. Ctrl+F5.

## Testes

- PHP: 94 suítes OK (novas: `cronograma-ia-prazo.test.php` com o motor real do Gantt; migração com diagnóstico e desfazer: 41 verificações).
- Navegador: `cronograma-ia-prazo-tela.test.cjs` (17) e `cronograma-ia-tela.test.cjs` (14) OK; as falhas restantes são as mesmas da 4.4.112 sem alteração (ambiente).
- SQL testado em SQLite pelo tradutor de teste; execução real no MariaDB/MySQL não feita.
