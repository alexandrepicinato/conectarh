/* =====================================================================
 * Gestrix 4.4.88 · ObraRitmo › Cronograma › Análise com IA
 *
 * Botão na barra do cronograma com três análises:
 *   1. Sugestões de melhoria          2. Replanejamento terminando no prazo          3. Relatório de caminho crítico
 * A análise roda no Gestrix (api/index.php?r=cronograma_ia), que lê o cronograma SEM alterar nada e grava
 * cada análise no banco (ia_cronograma). As propostas de data/duração só mudam o cronograma depois que o
 * usuário marca quais quer, confirma e passa pela simulação do próprio Gantt.
 * Economia de tokens: cronograma igual ao da última análise → abre a análise salva; passou do limite do
 * dia → mostra a última análise salva daquele tipo.
 * 4.4.98 · "Criar cronograma com IA": a pessoa escreve o prompt (o que quer que a IA construa) e a IA monta
 * pacotes, locais, atividades e dependências. Com "Criar automaticamente" marcado (padrão), o cronograma é criado
 * assim que a IA termina e a prévia aparece como relatório (Desfazer volta tudo); desmarcado, a pessoa revisa a
 * prévia e confirma antes. A criação é a importação de cronograma do Obra Ritmo (com cópia de segurança quando já há atividades).
 * 4.4.113 · Replanejamento no prazo = plano de entrega: além de datas/durações, a IA propõe sobreposição de serviços
 * (dependências TI→II com defasagem), frentes paralelas, reforço com recurso declarado, plano de ação, recursos extras
 * e decisões da gestão. O término é conferido no motor do Gantt (e, se não fechar, a IA faz uma 2ª rodada). A
 * confirmação leva atividades + dependências para a mesma simulação/gravação do Obra Ritmo (Desfazer volta tudo).
 * Carregado depois de prevision-schedule.js (encadeia window.ObraExt.scheduleBar).
 * ===================================================================== */
(() => {
  'use strict';
  const ext = window.ObraExt;
  if (!ext || !window.ObraCore) return;
  const C = () => window.ObraCore;
  const P = () => C().st().p;
  const e = s => C().esc(s);
  const fmt = d => (d ? C().dateFmt(d) : '—');
  const $ = s => document.querySelector(s);
  const TIPOS = {
    melhorias: { titulo: 'Sugestões de melhoria', icone: 'lightbulb-on-outline', texto: 'Sequência, paralelismo, folgas, gargalos e riscos do planejamento, com propostas de reprogramação.' },
    prazo: { titulo: 'Replanejamento terminando no prazo', icone: 'calendar-check-outline', texto: 'Plano para entregar até a data-alvo: sobreposição de serviços, frentes paralelas, reforço com recurso e plano de ação — conferido no Gantt.' },
    caminho_critico: { titulo: 'Relatório de caminho crítico', icone: 'vector-polyline', texto: 'Sequência crítica, riscos, o que monitorar e como ganhar folga.' }
  };
  const ORIGEM = {
    mesmo_cronograma: a => `O cronograma não mudou desde a análise de ${dataHora(a.criado_em)}: esta é a análise salva, <b>sem novo consumo de IA</b>.`,
    limite_diario: a => `Você já usou as ${a.limite_dia} análises com IA de hoje. Exibindo a <b>última análise salva</b> deste tipo (${dataHora(a.criado_em)}). As propostas podem estar desatualizadas: a simulação do Gantt mostra o efeito real antes de gravar.`,
    salva: a => `Análise salva de ${dataHora(a.criado_em)}${a.usuario ? ' · ' + e(a.usuario) : ''}.`
  };
  const dataHora = s => (s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) + ' ' + String(s).slice(11, 16) : '');
  const DEP = { FS: 'TI', SS: 'II', FF: 'TT', FS_LATENCY: 'TI' };
  const depTxt = (t, l) => (DEP[t] || t) + (l ? (l > 0 ? '+' : '') + l : '');
  const ALAVANCA = { sobrepor: 'Sobrepor serviços', frente_paralela: 'Frente paralela', antecipar_inicio: 'Antecipar início', reforco_equipe: 'Reforço de equipe', hora_extra_sabado: 'Hora extra / sábado', dividir: 'Dividir atividade', resequenciar: 'Resequenciar', suprimentos: 'Antecipar suprimentos', outro: 'Outro' };
  const CUSTO = { baixo: 'Baixo', medio: 'Médio', alto: 'Alto' };

  /* ---------------- API do Gestrix (sessão e CSRF do Gestrix) ---------------- */
  let csrf = null;
  const url = q => {
    const u = new URL('../api/index.php', location.href);
    u.searchParams.set('r', 'cronograma_ia');
    Object.entries(q || {}).forEach(([k, v]) => u.searchParams.set(k, v));
    return u;
  };
  async function sessao() {
    const r = await fetch(new URL('../api/index.php?r=sessao', location.href), { credentials: 'same-origin', cache: 'no-store' });
    const j = await r.json().catch(() => ({}));
    csrf = j.csrf || null;
  }
  async function gx(dados, query, repetir = true) {
    if (dados && !csrf) await sessao();
    const r = await fetch(url(query), {
      method: dados ? 'POST' : 'GET',
      headers: dados ? { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf || '' } : {},
      body: dados ? JSON.stringify(dados) : undefined,
      credentials: 'same-origin',
      cache: 'no-store'
    });
    const j = await r.json().catch(() => ({}));
    if (r.status === 403 && j.csrf && repetir) {
      await sessao();
      return gx(dados, query, false);
    }
    if (!r.ok) throw new Error(j.erro || j.error || 'Falha na análise (' + r.status + ').');
    return j;
  }

  /* ---------------- barra do cronograma ---------------- */
  const anterior = ext.scheduleBar;
  ext.scheduleBar = () =>
    (anterior ? anterior() : '') +
    `<span class="gx-ia-wrap"><button type="button" class="pv-icon-btn gx-ia-btn" data-gx-ia title="Análise com IA" aria-label="Análise com IA" aria-haspopup="menu"><i class="mdi mdi-robot-outline"></i></button></span>`;

  document.addEventListener('click', ev => {
    const b = ev.target.closest('[data-gx-ia]');
    const menu = $('#gx-ia-menu');
    if (b) {
      ev.preventDefault();
      menu ? menu.remove() : abrirMenu(b);
      return;
    }
    const item = ev.target.closest('[data-gx-ia-tipo]');
    if (item) {
      menu?.remove();
      const t = item.dataset.gxIaTipo;
      t === 'historico' ? historico() : t === 'criar' ? criar() : pedir(t);
      return;
    }
    if (menu && !ev.target.closest('#gx-ia-menu')) menu.remove();
  });

  function abrirMenu(b) {
    const r = b.getBoundingClientRect();
    document.body.insertAdjacentHTML(
      'beforeend',
      `<div id="gx-ia-menu" class="gx-ia-menu" role="menu" style="top:${Math.round(r.bottom + 6)}px;left:${Math.round(Math.max(8, r.right - 320))}px">
        <div class="gx-ia-menu-h">IA no cronograma</div>
        <button type="button" role="menuitem" data-gx-ia-tipo="criar"><i class="mdi mdi-creation"></i><span><b>Criar cronograma com IA</b><small>Descreva a obra: a IA monta etapas, locais, atividades e dependências. Você revisa antes de criar.</small></span></button>
        <div class="gx-ia-menu-h">Análise com IA</div>
        ${Object.entries(TIPOS)
          .map(([k, t]) => `<button type="button" role="menuitem" data-gx-ia-tipo="${k}"><i class="mdi mdi-${t.icone}"></i><span><b>${t.titulo}</b><small>${t.texto}</small></span></button>`)
          .join('')}
        <button type="button" role="menuitem" data-gx-ia-tipo="historico"><i class="mdi mdi-history"></i><span><b>Análises salvas</b><small>Abrir análises anteriores sem gastar IA.</small></span></button>
      </div>`
    );
  }

  /* ---------------- pedido da análise ---------------- */
  async function pedir(tipo) {
    const p = P();
    if (!p) return;
    let info = {};
    try {
      info = await gx(null, { projeto: p.id });
    } catch (x) {
      return C().toast(x.message, true);
    }
    const t = TIPOS[tipo];
    const base = C().st().metrics?.baseline_finish || '';
    const prazo = tipo === 'prazo' ? `<label class="gx-ia-campo">Entregar até (prazo solicitado)<input type="date" id="gx-ia-prazo" value="${e(base)}" required></label><p class="subtitle">Sugestão: término da linha de base ativa${base ? ' (' + fmt(base) + ')' : ''}. A IA monta o plano para entregar nessa data (sobreposição de serviços, frentes paralelas, reforço com recurso, plano de ação) e o Gantt confere o término. Se a simulação ainda não fechar, a IA faz uma rodada de ajuste — conta como uma análise.</p>` : '';
    C().openDialog(
      t.titulo,
      `<div class="note">Os dados do cronograma (atividades em aberto, datas, folgas, predecessoras e responsáveis) serão enviados à IA configurada (${e(info.provedor || '—')}). <b>Nada é alterado no cronograma</b> sem a sua confirmação.</div>
      ${prazo}
      <p class="subtitle">Hoje: ${info.usadas_hoje ?? 0} de ${info.limite_dia ?? '—'} análises novas. Se o cronograma não mudou desde a última análise deste tipo, a análise salva é aberta sem custo.</p>
      ${info.configurado === false ? '<div class="note warn">A IA não está configurada (Administração › Configurações de IA).</div>' : ''}
      <div class="form-actions"><button type="button" id="gx-ia-cancel">Cancelar</button><button type="button" id="gx-ia-go" class="primary" ${info.configurado === false ? 'disabled' : ''}>Analisar</button></div>`
    );
    $('#gx-ia-cancel').onclick = () => $('#dialog').close();
    $('#gx-ia-go').onclick = () => executar(tipo, false);
  }

  async function executar(tipo, forcar) {
    const p = P();
    const b = $('#gx-ia-go');
    const prazo = $('#gx-ia-prazo')?.value || '';
    if (tipo === 'prazo' && !prazo) return C().toast('Informe a data-alvo de término.', true);
    if (b) {
      b.disabled = true;
      b.textContent = 'Analisando… (pode levar até 1 min)';
    }
    try {
      const a = await gx({ acao: 'analisar', projeto: p.id, tipo, prazo, forcar: forcar ? 1 : 0 });
      mostrar(a);
    } catch (x) {
      C().toast(x.message, true);
      if (b) {
        b.disabled = false;
        b.textContent = 'Analisar';
      }
    }
  }

  async function historico() {
    const p = P();
    try {
      const h = await gx(null, { projeto: p.id });
      C().openDialog(
        'Análises salvas do cronograma',
        h.analises.length
          ? `<p class="subtitle">Abrir uma análise salva não consome IA. Hoje: ${h.usadas_hoje} de ${h.limite_dia} análises novas.</p><div class="preview-table">${C().table(
              ['Quando', 'Análise', 'Por', 'Modelo · tokens', 'Aplicada', ''],
              h.analises.map(a => [
                dataHora(a.criado_em),
                e(h.tipos[a.tipo] || a.tipo) + (a.prazo ? ' · até ' + fmt(a.prazo) : ''),
                e(a.usuario_nome || ''),
                e(a.modelo || '') + (a.tokens_in ? ` · ${a.tokens_in}+${a.tokens_out}` : ''),
                a.aplicado_em ? dataHora(a.aplicado_em) + ' · ' + e(a.aplicado_por || '') : '—',
                `<button type="button" class="btn" data-gx-ia-abrir="${a.id}">Abrir</button>`
              ])
            )}</div>`
          : '<p>Nenhuma análise salva para este cronograma.</p>'
      );
      document.querySelectorAll('[data-gx-ia-abrir]').forEach(x => {
        x.onclick = async () => {
          try {
            const a = await gx(null, { acao: 'abrir', id: x.dataset.gxIaAbrir });
            a.tipo === 'criar' ? mostrarPlano(a) : mostrar(a);
          } catch (err) {
            C().toast(err.message, true);
          }
        };
      });
    } catch (x) {
      C().toast(x.message, true);
    }
  }

  /* ---------------- resultado ---------------- */
  function relatorioHtml(a, comControles) {
    const r = a.resultado || {};
    const at = a.atividades || {};
    const nome = ap => (at[ap] ? `<b>${e(ap)}</b> ${e(at[ap].nome)}${at[ap].local ? ' · ' + e(at[ap].local) : ''}` : e(ap));
    const rc = a.resumo_cronograma || {};
    const sim = r.simulacao && r.simulacao.ok ? r.simulacao : null;
    const atinge = sim && a.prazo
      ? sim.atinge ? '<span class="tag ok">Sim</span>' : `<span class="tag warn">Não · faltam ${sim.dias_alem} dia(s) útil(eis)</span>`
      : { sim: 'Sim', nao: 'Não', nao_se_aplica: '—' }[r.atinge_prazo] || '—';
    const kpis = [
      ['Término hoje' + (sim ? ' (Gantt)' : ''), fmt(sim ? sim.fim_antes : rc.fim_atual)],
      ['Linha de base', fmt(rc.fim_linha_de_base)],
      a.prazo ? ['Prazo solicitado', fmt(a.prazo)] : null,
      sim && (r.propostas?.length || r.dependencias?.length) ? ['Término com o plano (Gantt)', fmt(sim.fim)] : r.fim_estimado ? ['Fim estimado pela IA', fmt(r.fim_estimado)] : null,
      a.tipo === 'prazo' ? ['Entrega no prazo?' + (sim ? '' : ' (estimativa da IA)'), atinge] : null,
      ['Atividades críticas / atrasadas', `${rc.criticas ?? 0} / ${rc.atrasadas ?? 0}`]
    ].filter(Boolean);
    const imp = { alto: 'Alto', medio: 'Médio', baixo: 'Baixo' };
    const deps = r.dependencias || [];
    const plano = r.plano_acao || [];
    const recursos = r.recursos || [];
    const ajustes = [...(r.avisos || []), ...(r.descartes || [])];
    return `<div class="gx-ia-rel">
      <div class="gx-ia-kpis">${kpis.map(([k, v]) => `<div><span>${k}</span><b>${v}</b></div>`).join('')}</div>
      ${sim && a.prazo && !sim.atinge ? `<div class="note warn">Mesmo com todas as propostas, o Gantt termina em <b>${fmt(sim.fim)}</b>: faltam <b>${sim.dias_alem}</b> dia(s) útil(eis) para o prazo. Veja as decisões da gestão abaixo.</div>` : ''}
      ${sim && a.prazo && sim.atinge && (r.propostas?.length || deps.length) ? `<div class="note ok">Com o plano completo o Gantt termina em <b>${fmt(sim.fim)}</b> — dentro do prazo de ${fmt(a.prazo)}${sim.dias_alem_antes ? ` (recupera ${sim.dias_alem_antes} dia(s) útil(eis))` : ''}.</div>` : ''}
      ${r.simulacao && !r.simulacao.ok ? `<div class="note warn">O Gantt não conseguiu simular as propostas (${e(r.simulacao.erro || 'erro')}); as datas são estimativa da IA. A simulação na confirmação mostra o efeito real.</div>` : ''}
      ${r.resumo ? `<h3>Resumo</h3><p>${e(r.resumo).replace(/\n/g, '<br>')}</p>` : ''}
      ${r.decisoes?.length ? `<h3>Decisões da gestão</h3><ul class="gx-ia-decisoes">${r.decisoes.map(x => `<li>${e(x)}</li>`).join('')}</ul>` : ''}
      ${r.caminho?.length ? `<h3>Caminho crítico</h3><ol class="gx-ia-cam">${r.caminho.map(c => `<li>${nome(c.apelido)} <small>${fmt(at[c.apelido]?.inicio)} → ${fmt(at[c.apelido]?.fim)}</small>${c.observacao ? `<div>${e(c.observacao)}</div>` : ''}</li>`).join('')}</ol>` : ''}
      ${r.achados?.length ? `<h3>Achados</h3>${r.achados.map(x => `<div class="gx-ia-achado ${x.impacto}"><b>${e(x.titulo)}</b> <span class="tag">${imp[x.impacto] || ''}</span><p>${e(x.detalhe)}</p>${x.atividades?.length ? `<small>${x.atividades.map(nome).join(' · ')}</small>` : ''}</div>`).join('')}` : ''}
      ${r.monitorar?.length ? `<h3>Monitorar</h3><ul>${r.monitorar.map(x => `<li>${e(x)}</li>`).join('')}</ul>` : ''}
      ${comControles && (r.propostas?.length || deps.length) ? `<div class="gx-ia-selall"><label><input type="checkbox" id="gx-ia-todas"> <b>Selecionar o plano completo</b></label><small>Marque o que quer aplicar. Nada muda no cronograma até você confirmar e ver a simulação.</small></div>` : ''}
      ${
        deps.length
          ? `<h3>Sobreposição de serviços — dependências (${deps.length})</h3>
        <table class="gx-ia-prop"><thead><tr>${comControles ? '<th></th>' : ''}<th>Predecessora → sucessora</th><th>Hoje</th><th>Proposta</th><th>Por quê</th></tr></thead><tbody>
        ${deps
          .map((x, i) => `<tr>${comControles ? `<td><input type="checkbox" data-gx-ia-dep="${i}" aria-label="Aplicar dependência ${i + 1}"></td>` : ''}<td>${nome(x.de)}<br>→ ${nome(x.para)}</td><td>${depTxt(x.tipo_atual, x.defasagem_atual)}</td><td><b>${depTxt(x.novo_tipo, x.nova_defasagem)}</b></td><td>${e(x.justificativa)}</td></tr>`)
          .join('')}</tbody></table><p class="subtitle">TI = término-início · II = início-início · TT = término-término · +n = defasagem em dias úteis.</p>`
          : ''
      }
      ${
        r.propostas?.length
          ? `<h3>Propostas nas atividades (${r.propostas.length})</h3>
        <table class="gx-ia-prop"><thead><tr>${comControles ? '<th></th>' : ''}<th>Atividade</th><th>Início</th><th>Duração</th><th>Alavanca · recurso</th><th>Por quê</th></tr></thead><tbody>
        ${r.propostas
          .map((x, i) => {
            const y = at[x.apelido] || {};
            return `<tr>${comControles ? `<td><input type="checkbox" data-gx-ia-prop="${i}" aria-label="Aplicar proposta ${i + 1}"></td>` : ''}<td>${nome(x.apelido)}</td>
            <td>${x.novo_inicio ? `${fmt(y.inicio)} → <b>${fmt(x.novo_inicio)}</b>` : fmt(y.inicio)}</td>
            <td>${x.nova_duracao ? `${y.duracao ?? '—'} → <b>${x.nova_duracao}</b> d` : (y.duracao ?? '—') + ' d'}</td>
            <td>${x.alavanca ? `<span class="tag">${e(ALAVANCA[x.alavanca] || x.alavanca)}</span>` : ''}${x.recurso ? `<div>${e(x.recurso)}</div>` : ''}</td><td>${e(x.justificativa)}</td></tr>`;
          })
          .join('')}</tbody></table>`
          : deps.length ? '' : '<p class="subtitle">Sem propostas de reprogramação nesta análise.</p>'
      }
      ${plano.length ? `<h3>Plano de ação</h3><table class="gx-ia-prop"><thead><tr><th>Ação</th><th>Responsável</th><th>Até</th><th>Alavanca</th></tr></thead><tbody>${plano.map(x => `<tr><td>${e(x.acao)}</td><td>${e(x.responsavel || '—')}</td><td>${fmt(x.ate)}</td><td>${e(ALAVANCA[x.alavanca] || '')}</td></tr>`).join('')}</tbody></table>` : ''}
      ${recursos.length ? `<h3>Recursos extras</h3><table class="gx-ia-prop"><thead><tr><th>Recurso</th><th>Período</th><th>Custo</th></tr></thead><tbody>${recursos.map(x => `<tr><td>${e(x.descricao)}</td><td>${e(x.periodo || '—')}</td><td>${CUSTO[x.custo] || '—'}</td></tr>`).join('')}</tbody></table>` : ''}
      ${ajustes.length ? `<details class="gx-ia-ajustes"><summary>Ajustes e recusas na validação (${ajustes.length})</summary><ul>${ajustes.map(x => `<li>${e(x)}</li>`).join('')}</ul></details>` : ''}
      <p class="gx-ia-rodape">${e(a.titulo)} · ${dataHora(a.criado_em)} · ${e(a.usuario || '')} · ${e(a.modelo || '')}${a.tokens?.entrada ? ` · ${a.tokens.entrada}+${a.tokens.saida} tokens` : ''}${r.rodadas > 1 ? ` · ${r.rodadas} rodadas da IA` : ''}${a.aplicado_em ? ` · aplicada em ${dataHora(a.aplicado_em)} por ${e(a.aplicado_por || '')}` : ''}</p>
    </div>`;
  }

  function mostrar(a) {
    const aviso = ORIGEM[a.origem] ? `<div class="note ${a.origem === 'limite_diario' ? 'warn' : ''}">${ORIGEM[a.origem](a)}</div>` : '';
    const novo = a.origem === 'mesmo_cronograma' && a.usadas_hoje < a.limite_dia ? '<button type="button" id="gx-ia-nova">Gerar nova análise</button>' : '';
    const temProp = (a.resultado?.propostas || []).length + (a.resultado?.dependencias || []).length > 0;
    C().openDialog(
      a.titulo,
      `${aviso}${relatorioHtml(a, temProp)}
      <div class="form-actions"><button type="button" id="gx-ia-fechar">Fechar</button><button type="button" id="gx-ia-print">Imprimir / PDF</button>${novo}
      ${temProp ? '<button type="button" id="gx-ia-aplicar" class="primary" disabled>Revisar e replanejar selecionadas</button>' : ''}</div>`
    );
    $('#dialog')?.classList.add('gx-ia-dialog');
    $('#gx-ia-fechar').onclick = () => $('#dialog').close();
    $('#gx-ia-print').onclick = () => imprimir(a);
    if ($('#gx-ia-nova')) $('#gx-ia-nova').onclick = () => executar(a.tipo, true).catch(() => {});
    if (!temProp) return;
    const caixas = () => [...document.querySelectorAll('[data-gx-ia-prop],[data-gx-ia-dep]')];
    const marcadas = () => [...document.querySelectorAll('[data-gx-ia-prop]:checked')].map(c => a.resultado.propostas[+c.dataset.gxIaProp]);
    const marcadasDep = () => [...document.querySelectorAll('[data-gx-ia-dep]:checked')].map(c => a.resultado.dependencias[+c.dataset.gxIaDep]);
    const atualizar = () => {
      const n = marcadas().length;
      const d = marcadasDep().length;
      const bt = $('#gx-ia-aplicar');
      bt.disabled = !(n + d);
      bt.textContent = n + d ? `Revisar e replanejar (${[n ? n + ' atividade(s)' : '', d ? d + ' dependência(s)' : ''].filter(Boolean).join(' + ')})` : 'Revisar e replanejar selecionadas';
      const todas = $('#gx-ia-todas');
      if (todas) todas.checked = caixas().every(c => c.checked);
    };
    caixas().forEach(c => (c.onchange = atualizar));
    $('#gx-ia-todas').onchange = ev => {
      caixas().forEach(c => (c.checked = ev.target.checked));
      atualizar();
    };
    // no prazo, o plano que o Gantt confirmou como suficiente já vem marcado inteiro (dá para desmarcar)
    if (a.tipo === 'prazo' && a.resultado?.simulacao?.ok && a.resultado.simulacao.atinge && !a.aplicado_em) caixas().forEach(c => (c.checked = true));
    atualizar();
    $('#gx-ia-aplicar').onclick = () => confirmar(a, marcadas(), marcadasDep());
  }

  /** Confirmação explícita + simulação do Gantt antes de gravar. */
  function confirmar(a, props, depsSel = []) {
    const p = P();
    const existe = new Set(p.activities.map(x => String(x.id)));
    const existeDep = Array.isArray(p.dependencies) ? new Set(p.dependencies.map(x => String(x.id))) : null;
    const changes = props
      .filter(x => existe.has(String(x.id)))
      .map(x => Object.assign({ id: x.id }, x.novo_inicio ? { start: x.novo_inicio } : {}, x.nova_duracao ? { duration: x.nova_duracao } : {}));
    const depChanges = depsSel.filter(x => !existeDep || existeDep.has(String(x.id))).map(x => ({ id: x.id, type: x.novo_tipo, lag: x.nova_defasagem }));
    if (!changes.length && !depChanges.length) return C().toast('As atividades e dependências propostas não existem mais no cronograma.', true);
    const oQue = [changes.length ? `<b>${changes.length}</b> atividade(s)` : '', depChanges.length ? `<b>${depChanges.length}</b> dependência(s) (sobreposição de serviços)` : ''].filter(Boolean).join(' e ');
    C().openDialog(
      'Confirmar replanejamento',
      `<div class="note warn">Você vai replanejar ${oQue} sugerida(s) pela IA. Dependências, dias úteis e restrições serão recalculados e as atividades dependentes podem mudar.</div>
       <p class="subtitle">Em seguida o Gantt mostra a simulação; o cronograma só é gravado quando você aceitar. Depois, use Desfazer se precisar voltar.</p>
       <div class="form-actions"><button type="button" id="gx-ia-nao">Voltar</button><button type="button" id="gx-ia-sim" class="primary">Confirmo: simular e replanejar</button></div>`
    );
    $('#gx-ia-nao').onclick = () => mostrar(a);
    $('#gx-ia-sim').onclick = async () => {
      $('#gx-ia-sim').disabled = true;
      const registrar = () => gx({ acao: 'aplicada', id: a.id, atividades: changes.map(c => c.id), dependencias: depChanges.map(d => d.id) }).catch(() => {});
      const extra = depChanges.length ? { dependency_changes: depChanges } : {};
      try {
        if (window.GxGantt?.simulacao && !window.GxGantt?.semSimulacao?.() && (!depChanges.length || window.GxGantt.simulacaoDependencias)) {
          $('#dialog').close();
          await window.GxGantt.simulacao(changes, { onDone: registrar, dependencias: depChanges });
          return;
        }
        const prev = await C().api('replan_preview', { project_id: p.id, revision: p.revision, changes, ...extra });
        const v = prev.preview || {};
        const linhas = (v.activities || []).filter(x => {
          const b = p.activities.find(y => y.id === x.id);
          return !b || b.start !== x.start || b.end !== x.end;
        });
        C().openDialog(
          'Simulação do replanejamento',
          `<div class="note">O cronograma só será alterado após sua confirmação.</div><div class="preview-table">${C().table(
            ['Impacto', 'Atividade', 'Início anterior', 'Novo início', 'Novo término'],
            linhas.map(x => [changes.some(c => c.id === x.id) ? '<span class="tag">Proposta da IA</span>' : '<span class="tag">Dependente</span>', e(x.name || ''), fmt(p.activities.find(y => y.id === x.id)?.start), fmt(x.start), fmt(x.end)])
          )}</div><p class="subtitle">Término previsto: ${fmt(v.finish)} · ${(v.impacts || []).length} atividades afetadas.</p><div class="form-actions"><button type="button" id="gx-ia-sim-nao">Cancelar</button><button type="button" id="gx-ia-sim-ok" class="primary">Aplicar replanejamento</button></div>`
        );
        $('#gx-ia-sim-nao').onclick = () => $('#dialog').close();
        $('#gx-ia-sim-ok').onclick = async () => {
          const r = await C().mutate('replan', { changes, ...extra, compare_revision: p.revision }, 'Replanejamento da IA aplicado · use Desfazer para voltar');
          if (r) {
            await registrar();
            $('#dialog').close();
          }
        };
      } catch (x) {
        C().toast(x.message, true);
      }
    };
  }

  function imprimir(a) {
    const w = window.open('', '_blank');
    if (!w) return C().toast('Libere pop-ups para imprimir.', true);
    w.document.write(
      `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>${e(a.titulo)} · ${e(P()?.name || '')}</title><style>
      body{font:13px/1.45 system-ui,Segoe UI,Arial,sans-serif;color:#1d2433;margin:24px}h1{font-size:18px;margin:0 0 4px}h3{font-size:14px;margin:18px 0 6px;border-bottom:1px solid #ddd;padding-bottom:3px}
      .gx-ia-kpis{display:flex;flex-wrap:wrap;gap:8px}.gx-ia-kpis div{border:1px solid #ddd;border-radius:6px;padding:6px 10px}.gx-ia-kpis span{display:block;font-size:11px;color:#667}
      table{border-collapse:collapse;width:100%}td,th{border:1px solid #ddd;padding:4px 6px;text-align:left;vertical-align:top}.gx-ia-achado{margin:6px 0}.gx-ia-achado p{margin:2px 0}.tag{font-size:11px;color:#667}.gx-ia-rodape{color:#667;font-size:11px;margin-top:16px}
      </style></head><body><h1>${e(a.titulo)}</h1><div>${e(P()?.name || '')}</div>${relatorioHtml(a, false)}<script>window.onload=()=>window.print()<\/script></body></html>`
    );
    w.document.close();
  }

  /* ---------------- 4.4.98 · criar o cronograma a partir da descrição ---------------- */
  let rascunho = null;
  const EXEMPLO = 'Ex.: Fábrica de ração em Sidrolândia/MS, galpão industrial de 3.200 m² em estrutura pré-moldada de concreto, cobertura metálica com telha sanduíche, '
    + 'piso industrial de alta resistência, anexo administrativo de 2 pavimentos (400 m²) em alvenaria estrutural, subestação de 500 kVA, pavimentação externa em PAV. '
    + 'Fundações em estaca hélice contínua. Executar o galpão em 4 módulos de 800 m². Prazo de 10 meses. Trabalho de segunda a sexta.';

  async function criar(r = rascunho) {
    const p = P();
    if (!p) return;
    let info = {};
    try {
      info = await gx(null, { projeto: p.id });
    } catch (x) {
      return C().toast(x.message, true);
    }
    const v = r || { descricao: '', inicio: p.start_date || '', prazo: '', detalhe: 'normal', auto: lerAuto() };
    const n = (p.activities || []).length;
    C().openDialog(
      'Criar cronograma com IA',
      `<div class="note">Escreva o que você quer que a IA construa. A IA (${e(info.provedor || '—')}) monta sozinha os pacotes (etapas), os locais (blocos, pavimentos, módulos), as atividades com duração em dias úteis e as dependências.</div>
      ${n ? `<div class="note warn">Este cronograma já tem <b>${n}</b> atividade(s). As novas serão <b>acrescentadas</b>, e o Obra Ritmo guarda uma cópia de segurança antes.</div>` : ''}
      <label class="gx-ia-campo">Prompt: o que a IA deve construir<textarea id="gx-ia-desc" rows="9" maxlength="8000" placeholder="${e(EXEMPLO)}">${e(v.descricao)}</textarea></label>
      <p class="subtitle">Quanto mais detalhes, melhor: tipo e porte da obra, área, blocos ou pavimentos, sistema construtivo, fundações, cobertura, instalações, áreas externas, prazo, restrições do cliente e o que já está pronto.</p>
      <div class="gx-ia-linha">
        <label class="gx-ia-campo">Início<input type="date" id="gx-ia-ini" value="${e(v.inicio)}" required></label>
        <label class="gx-ia-campo">Prazo de término (opcional)<input type="date" id="gx-ia-fim" value="${e(v.prazo)}"></label>
        <label class="gx-ia-campo">Nível de detalhe<select id="gx-ia-det">${[['resumido', 'Resumido (até ~60 atividades)'], ['normal', 'Normal (até ~150)'], ['detalhado', 'Detalhado (até ~300)']].map(([k, t]) => `<option value="${k}" ${v.detalhe === k ? 'selected' : ''}>${t}</option>`).join('')}</select></label>
      </div>
      <label class="gx-ia-check"><input type="checkbox" id="gx-ia-auto" ${v.auto ? 'checked' : ''}> <span><b>Criar no cronograma automaticamente</b> assim que a IA terminar (a prévia aparece depois, como relatório; Desfazer volta tudo). Desmarque para revisar antes de criar.</span></label>
      <p class="subtitle">Hoje: ${info.usadas_hoje ?? 0} de ${info.limite_dia ?? '—'} chamadas de IA. O mesmo prompt com os mesmos dados reabre a proposta salva, sem custo.</p>
      ${info.configurado === false ? '<div class="note warn">A IA não está configurada (Administração › Configurações de IA).</div>' : ''}
      <div class="form-actions"><button type="button" id="gx-ia-cancel">Cancelar</button><button type="button" id="gx-ia-gerar" class="primary" ${info.configurado === false ? 'disabled' : ''}>Gerar proposta</button></div>`
    );
    $('#dialog')?.classList.add('gx-ia-dialog');
    $('#gx-ia-cancel').onclick = () => $('#dialog').close();
    $('#gx-ia-gerar').onclick = () => gerar(false);
  }

  async function gerar(forcar, base) {
    const p = P();
    const r = base || { descricao: $('#gx-ia-desc')?.value.trim() || '', inicio: $('#gx-ia-ini')?.value || '', prazo: $('#gx-ia-fim')?.value || '', detalhe: $('#gx-ia-det')?.value || 'normal', auto: !!$('#gx-ia-auto')?.checked };
    if (r.descricao.length < 30) return C().toast('Escreva o prompt com mais detalhes (pelo menos 30 caracteres).', true);
    if (!base) gravarAuto(r.auto);
    if (!r.inicio) return C().toast('Informe a data de início.', true);
    if (r.prazo && r.prazo <= r.inicio) return C().toast('O prazo precisa ser depois do início.', true);
    rascunho = r;
    const b = $('#gx-ia-gerar') || $('#gx-ia-regerar');
    if (b) {
      b.disabled = true;
      b.textContent = 'A IA está montando o cronograma… (pode levar até 3 min)';
    }
    try {
      const { auto, ...pedido } = r;
      const a = await gx({ acao: 'criar', projeto: p.id, ...pedido, forcar: forcar ? 1 : 0 });
      if (auto && (a.tarefas || []).length && !a.aplicado_em) {
        if (b) b.textContent = 'Criando no cronograma…';
        const criado = await criarNoCronograma(a);
        return mostrarPlano(a, criado);
      }
      mostrarPlano(a);
    } catch (x) {
      C().toast(x.message, true);
      if (b) {
        b.disabled = false;
        b.textContent = 'Gerar proposta';
      }
    }
  }

  function planoHtml(a) {
    const pl = a.plano || {};
    const at = pl.atividades || [];
    const porA = Object.fromEntries(at.map(x => [x.a, x]));
    const prazoTxt = pl.prazo ? (pl.atende_prazo ? '<span class="tag ok">Cabe no prazo</span>' : '<span class="tag warn">Passa do prazo</span>') : '';
    const kpis = [
      ['Atividades', at.length],
      ['Pacotes / locais', `${(pl.pacotes || []).length} / ${(pl.locais || []).length}`],
      ['Dependências', pl.dependencias ?? 0],
      ['Início', fmt(pl.inicio)],
      ['Término estimado', fmt(pl.fim_estimado) + (pl.dias_uteis ? ` · ${pl.dias_uteis} dias úteis` : '')],
      pl.prazo ? ['Prazo', fmt(pl.prazo) + ' ' + prazoTxt] : null
    ].filter(Boolean);
    const grupos = [];
    at.forEach(x => {
      const g = x.pacote || 'Sem pacote';
      let k = grupos.find(y => y.nome === g);
      if (!k) grupos.push((k = { nome: g, itens: [] }));
      k.itens.push(x);
    });
    const tipoTxt = { FS: 'TI', SS: 'II', FF: 'TT' };
    return `<div class="gx-ia-rel">
      <div class="gx-ia-kpis">${kpis.map(([k, v]) => `<div><span>${k}</span><b>${v}</b></div>`).join('')}</div>
      ${pl.resumo ? `<h3>Resumo</h3><p>${e(pl.resumo).replace(/\n/g, '<br>')}</p>` : ''}
      ${pl.premissas?.length ? `<h3>Premissas</h3><ul>${pl.premissas.map(x => `<li>${e(x)}</li>`).join('')}</ul>` : ''}
      ${pl.riscos?.length ? `<h3>Riscos</h3><ul>${pl.riscos.map(x => `<li>${e(x)}</li>`).join('')}</ul>` : ''}
      ${pl.avisos?.length ? `<div class="note warn"><b>Ajustes feitos na resposta da IA:</b><ul>${pl.avisos.map(x => `<li>${e(x)}</li>`).join('')}</ul></div>` : ''}
      <h3>Atividades (${at.length})</h3>
      <p class="subtitle">Datas estimadas no calendário da obra (dias úteis e feriados). Ao criar, o Gantt recalcula tudo com as regras completas do Obra Ritmo.</p>
      ${grupos
        .map(
          g => `<details class="gx-ia-grupo" open><summary><b>${e(g.nome)}</b> <small>${g.itens.length} atividade(s)</small></summary>
        <table class="gx-ia-prop gx-ia-plano"><thead><tr><th>#</th><th>Atividade</th><th>Local</th><th>Duração</th><th>Início</th><th>Término</th><th>Predecessoras</th></tr></thead><tbody>
        ${g.itens
          .map(
            x => `<tr><td>${e(x.a)}</td><td>${x.marco ? '◆ ' : ''}${e(x.nome)}</td><td>${e(x.local || '—')}</td><td>${x.marco ? 'marco' : x.duracao + ' d'}</td><td>${fmt(x.inicio)}</td><td>${fmt(x.fim)}</td>
            <td>${x.pred.map(q => `<span title="${e(porA[q.de]?.nome || '')}${porA[q.de]?.local ? ' · ' + e(porA[q.de].local) : ''}">${e(q.de)} ${tipoTxt[q.tipo] || q.tipo}${q.lag ? (q.lag > 0 ? '+' : '') + q.lag : ''}</span>`).join(', ') || '—'}</td></tr>`
          )
          .join('')}</tbody></table></details>`
        )
        .join('')}
      <p class="gx-ia-rodape">${e(a.titulo)} · ${dataHora(a.criado_em)} · ${e(a.usuario || '')} · ${e(a.modelo || '')}${a.tokens?.entrada ? ` · ${a.tokens.entrada}+${a.tokens.saida} tokens` : ''}${a.aplicado_em ? ` · criado no cronograma em ${dataHora(a.aplicado_em)} por ${e(a.aplicado_por || '')}` : ''}</p>
    </div>`;
  }

  const lerAuto = () => { try { return localStorage.getItem('gx-ia-criar-auto') !== '0'; } catch (x) { return true; } };
  const gravarAuto = v => { try { localStorage.setItem('gx-ia-criar-auto', v ? '1' : '0'); } catch (x) { /* sem storage */ } };

  /** Cria no Obra Ritmo (import_schedule) e registra no histórico da IA. Devolve true se gravou. */
  async function criarNoCronograma(a) {
    const r = await C().mutate('import_schedule', { tasks: a.tarefas, package_level: 0, location_level: 0 }, `Cronograma criado pela IA: ${(a.tarefas || []).length} atividade(s) · use Desfazer para voltar`);
    if (!r) return false;
    a.aplicado_em = new Date().toISOString().slice(0, 19).replace('T', ' ');
    await gx({ acao: 'aplicada', id: a.id, atividades: [] }).catch(() => {});
    return true;
  }

  function mostrarPlano(a, criadoAgora = false) {
    const ent = a.entrada || {};
    rascunho = { descricao: ent.descricao || '', inicio: ent.inicio || '', prazo: ent.prazo || '', detalhe: ent.detalhe || 'normal', auto: lerAuto() };
    const aviso =
      a.origem === 'mesma_descricao'
        ? `<div class="note">Esta descrição já foi enviada em ${dataHora(a.criado_em)}: esta é a proposta salva, <b>sem novo consumo de IA</b>.</div>`
        : a.origem === 'salva'
          ? `<div class="note">Proposta salva de ${dataHora(a.criado_em)}${a.usuario ? ' · ' + e(a.usuario) : ''}.</div>`
          : '';
    const n = (a.tarefas || []).length;
    const feito = criadoAgora ? `<div class="note ok">Pronto: <b>${n}</b> atividade(s) criada(s) no cronograma. Confira no Gantt; se não gostar, use <b>Desfazer</b> na barra do cronograma.</div>` : '';
    C().openDialog(
      criadoAgora ? 'Cronograma criado pela IA' : 'Prévia do cronograma criado pela IA',
      `${feito}${aviso}${planoHtml(a)}
      <div class="form-actions"><button type="button" id="gx-ia-voltar">Ajustar a descrição</button>${a.usadas_hoje < a.limite_dia ? '<button type="button" id="gx-ia-regerar">Gerar outra proposta</button>' : ''}<button type="button" id="gx-ia-print">Imprimir / PDF</button>
      ${criadoAgora ? '<button type="button" id="gx-ia-ok" class="primary">Ver no Gantt</button>' : `<button type="button" id="gx-ia-criar" class="primary" ${n ? '' : 'disabled'}>Criar ${n} atividade(s) no cronograma</button>`}</div>`
    );
    $('#dialog')?.classList.add('gx-ia-dialog');
    $('#gx-ia-voltar').onclick = () => criar(rascunho);
    if ($('#gx-ia-regerar')) $('#gx-ia-regerar').onclick = () => gerar(true, { ...rascunho, auto: false });   // outra proposta sempre passa pela prévia (evita criar em dobro)
    $('#gx-ia-print').onclick = () => imprimirPlano(a);
    if ($('#gx-ia-ok')) $('#gx-ia-ok').onclick = () => $('#dialog').close();
    if ($('#gx-ia-criar')) $('#gx-ia-criar').onclick = () => confirmarCriacao(a);
  }

  function confirmarCriacao(a) {
    const p = P();
    const pl = a.plano || {};
    const existentes = (p.activities || []).length;
    C().openDialog(
      'Confirmar criação do cronograma',
      `<div class="note warn">Serão criados <b>${(a.tarefas || []).length}</b> atividade(s), ${(pl.pacotes || []).length} pacote(s), ${(pl.locais || []).length} local(is) e ${pl.dependencias ?? 0} dependência(s) em <b>${e(p.name || '')}</b>.
      ${existentes ? `<br>O cronograma já tem ${existentes} atividade(s): as novas serão acrescentadas e o Obra Ritmo guarda uma cópia de segurança antes.` : ''}</div>
      <p class="subtitle">Pacotes e locais com o mesmo nome dos que já existem são reaproveitados. Depois de criar, use Desfazer se precisar voltar.</p>
      <div class="form-actions"><button type="button" id="gx-ia-nao">Voltar à prévia</button><button type="button" id="gx-ia-sim" class="primary">Confirmo: criar no cronograma</button></div>`
    );
    $('#gx-ia-nao').onclick = () => mostrarPlano(a);
    $('#gx-ia-sim').onclick = async () => {
      $('#gx-ia-sim').disabled = true;
      $('#gx-ia-sim').textContent = 'Criando…';
      try {
        if (await criarNoCronograma(a)) {
          $('#dialog')?.close();
        } else if ($('#gx-ia-sim')) {
          $('#gx-ia-sim').disabled = false;
          $('#gx-ia-sim').textContent = 'Confirmo: criar no cronograma';
        }
      } catch (x) {
        C().toast(x.message, true);
      }
    };
  }

  function imprimirPlano(a) {
    const w = window.open('', '_blank');
    if (!w) return C().toast('Libere pop-ups para imprimir.', true);
    w.document.write(
      `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>${e(a.titulo)} · ${e(P()?.name || '')}</title><style>
      body{font:12px/1.45 system-ui,Segoe UI,Arial,sans-serif;color:#1d2433;margin:24px}h1{font-size:18px;margin:0 0 4px}h3{font-size:14px;margin:16px 0 6px;border-bottom:1px solid #ddd;padding-bottom:3px}
      .gx-ia-kpis{display:flex;flex-wrap:wrap;gap:8px}.gx-ia-kpis div{border:1px solid #ddd;border-radius:6px;padding:6px 10px}.gx-ia-kpis span{display:block;font-size:11px;color:#667}
      table{border-collapse:collapse;width:100%;margin-bottom:8px}td,th{border:1px solid #ddd;padding:3px 5px;text-align:left;vertical-align:top}summary{font-size:13px;margin-top:8px}.tag{font-size:11px;color:#667}.gx-ia-rodape{color:#667;font-size:11px;margin-top:16px}
      </style></head><body><h1>${e(a.titulo)}</h1><div>${e(P()?.name || '')}</div><h3>Descrição</h3><p>${e(a.entrada?.descricao || '').replace(/\n/g, '<br>')}</p>${planoHtml(a)}<script>window.onload=()=>window.print()<\/script></body></html>`
    );
    w.document.close();
  }

  window.GxCronogramaIA = { pedir, historico, mostrar, criar, mostrarPlano };
})();
