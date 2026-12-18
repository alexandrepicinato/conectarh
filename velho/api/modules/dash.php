<?php
// Dashboards: consultas agregadas auxiliares (somente leitura).

/** Motivos de atraso registrados nas medições (medicao_itens) e no planejamento semanal (tarefas_semanais) de um projeto. */
function dash_motivos(): void {
  require_login();
  $pid = (int)($_GET['projeto_id'] ?? 0);
  require_project($pid);
  $med = rows("SELECT i.motivo_atraso AS motivo, m.data AS data, i.atividade_id, 'medicao' AS origem
    FROM medicao_itens i JOIN medicoes m ON m.id = i.medicao_id
    WHERE m.projeto_id = ? AND i.motivo_atraso IS NOT NULL AND i.motivo_atraso <> ''", [$pid]);
  $sem = rows("SELECT motivo_atraso AS motivo, semana_inicio AS data, atividade_id, 'semanal' AS origem
    FROM tarefas_semanais
    WHERE projeto_id = ? AND motivo_atraso IS NOT NULL AND motivo_atraso <> ''", [$pid]);
  json_out(cast_rows(array_merge($med, $sem)));
}
