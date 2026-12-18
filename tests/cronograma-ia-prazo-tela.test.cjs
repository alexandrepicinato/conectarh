'use strict';
/* 4.4.113 · Replanejamento terminando no prazo (tela): plano de entrega com dependências (sobreposição de serviços),
   alavanca/recurso, plano de ação, recursos, decisões e término conferido no Gantt; o plano completo vem marcado e a
   confirmação leva atividades + dependências para a simulação do Gantt (gantt-gestrix.js real) e para a gravação.
   Uso: node tests/cronograma-ia-prazo-tela.test.cjs */
const { chromium } = require('playwright');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '..');
const idx = fs.readFileSync(path.join(root, 'obraritmo/index.php'), 'utf8');
const css = [...idx.matchAll(/href="(assets\/[^"?]+\.css)/g)].map(m => m[1]);
const html = `<!doctype html><meta charset="utf-8"><title>Cronograma</title>${css.map(h => `<link rel="stylesheet" href="${h}">`).join('')}
<div class="shell"><aside class="sidebar"></aside><main class="main"><div class="content content-schedule"><div class="pv-schedbar"><div class="pv-sb-left"><b>OBRA TESTE</b></div><div class="pv-sb-right" id="bar"></div></div></div></main></div><dialog id="dialog"></dialog>
<script>window.ObraExt={scheduleBar:()=>''};
(() => { const calls = window.__CALLS = [], toasts = window.__TOASTS = [];
 const p = { id: 'proj-1', name: 'OBRA TESTE', revision: 7, locations: [], packages: [], services: [],
  activities: [{ id: 'est', name: 'Estrutura', start: '2026-11-16', end: '2026-12-11', duration: 20 }, { id: 'alv', name: 'Alvenaria', start: '2026-12-14', end: '2027-01-01', duration: 15 }, { id: 'reb', name: 'Reboco', start: '2027-01-04', end: '2027-01-22', duration: 15 }],
  dependencies: [{ id: 'd1', from: 'est', to: 'alv', type: 'FS', lag: 0 }, { id: 'd2', from: 'alv', to: 'reb', type: 'FS', lag: 0 }] };
 const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
 window.ObraCore = { st: () => ({ p, module: 'schedule', mode: 'gantt', metrics: { baseline_finish: '2027-01-08' }, perms: { plan: true } }), esc, dateFmt: d => d ? d.slice(8, 10) + '/' + d.slice(5, 7) + '/' + d.slice(0, 4) : '—',
  diff: (a, b) => Math.round((new Date(a) - new Date(b)) / 864e5),
  toast: (m, e) => toasts.push([m, !!e]), table: (h, rows) => '<table>' + rows.map(r => '<tr>' + r.map(c => '<td>' + c + '</td>').join('') + '</tr>').join('') + '</table>',
  openDialog: (t, b) => { const d = document.getElementById('dialog'); d.className = ''; d.innerHTML = '<div class="dialog-head"><h2>' + t + '</h2></div><div class="dialog-body">' + b + '</div>'; if (!d.open) d.showModal(); },
  api: async (a, body) => { calls.push({ a, body }); return { preview: { finish: '2027-01-08', impacts: [1, 2], activities: [{ id: 'alv', name: 'Alvenaria', start: '2026-11-30', end: '2026-12-18' }, { id: 'reb', name: 'Reboco', start: '2026-12-21', end: '2027-01-08' }] } }; },
  mutate: async (a, body) => { calls.push({ a, body }); return { ok: true }; } };
})();</script><script src="assets/gantt-gestrix.js"></script><script src="assets/cronograma-ia.js"></script><script>document.getElementById('bar').innerHTML = ObraExt.scheduleBar();</script>`;

const analise = {
  id: 77, tipo: 'prazo', titulo: 'Replanejamento terminando no prazo', origem: 'nova', criado_em: '2026-12-01 14:00:00', usuario: 'Vinicius', modelo: 'gpt-4.1',
  tokens: { entrada: 2000, saida: 1000 }, prazo: '2027-01-08', limite_dia: 5, usadas_hoje: 1,
  resumo_cronograma: { fim_atual: '2027-01-22', fim_linha_de_base: '2027-01-08', criticas: 3, atrasadas: 0, prazo_alvo: '2027-01-08' },
  atividades: { A1: { id: 'est', nome: 'Estrutura', local: 'Bloco A', inicio: '2026-11-16', fim: '2026-12-11', duracao: 20 }, A2: { id: 'alv', nome: 'Alvenaria', local: 'Bloco A', inicio: '2026-12-14', fim: '2027-01-01', duracao: 15 }, A3: { id: 'reb', nome: 'Reboco', local: 'Bloco A', inicio: '2027-01-04', fim: '2027-01-22', duracao: 15 } },
  resultado: { resumo: 'Sobrepor alvenaria à estrutura e reforçar o reboco.', achados: [], caminho: [], monitorar: [], fim_estimado: '2027-01-08', atinge_prazo: 'sim', rodadas: 2,
    propostas: [{ id: 'reb', apelido: 'A3', novo_inicio: '', nova_duracao: 9, alavanca: 'reforco_equipe', recurso: '+2 rebocadores e sábado', justificativa: 'Reforço no crítico.' }],
    dependencias: [{ id: 'd1', de: 'A1', para: 'A2', tipo_atual: 'FS', defasagem_atual: 0, novo_tipo: 'SS', nova_defasagem: 10, justificativa: 'Alvenaria nos pavimentos desformados.' }],
    plano_acao: [{ acao: 'Programar entrega de blocos', responsavel: 'Suprimentos', ate: '2026-11-20', alavanca: 'suprimentos' }, { acao: 'Mobilizar 2ª equipe', responsavel: 'Engenheiro', ate: '2026-11-27', alavanca: 'frente_paralela' }],
    recursos: [{ descricao: '2 rebocadores', periodo: '4 semanas', custo: 'medio' }], decisoes: ['Aprovar sábados em janeiro'],
    avisos: ['A3: corte limitado a 40% (15 → 9 dias úteis; a IA propôs 5).'], descartes: ['A5: corte de duração em atividade com folga não antecipa o término'],
    simulacao: { ok: true, fim_antes: '2027-01-22', fim: '2027-01-07', atinge: true, dias_alem: 0, dias_alem_antes: 10, criticas_ids: ['est'] } }
};

(async () => {
  const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
  let ok = 0;
  const conferir = (c, m) => { assert.ok(c, m); ok++; };
  try {
    const page = await browser.newPage({ viewport: { width: 1366, height: 900 } });
    const erros = [], posts = [];
    let resp = analise;
    page.on('pageerror', e => erros.push(e.message));
    await page.route('https://gx.local/**', async r => {
      const u = new URL(r.request().url());
      const json = b => r.fulfill({ contentType: 'application/json', body: JSON.stringify(b) });
      if (u.pathname === '/obraritmo/index.html') return r.fulfill({ contentType: 'text/html', body: html });
      if (u.pathname === '/api/index.php') {
        if (u.searchParams.get('r') === 'sessao') return json({ logado: true, csrf: 'tk' });
        if (r.request().method() === 'POST') {
          const b = JSON.parse(r.request().postData());
          posts.push(b);
          return json(b.acao === 'aplicada' ? { ok: true } : resp);
        }
        return json({ analises: [], limite_dia: 5, usadas_hoje: 1, tipos: {}, configurado: true, provedor: 'OpenAI · gpt-4.1' });
      }
      const f = path.resolve(root, decodeURIComponent(u.pathname).replace(/^\//, ''));
      if (!f.startsWith(root) || !fs.existsSync(f)) return r.fulfill({ status: 404, body: '' });
      return r.fulfill({ contentType: { '.css': 'text/css', '.js': 'text/javascript' }[path.extname(f)] || 'application/octet-stream', body: fs.readFileSync(f) });
    });
    await page.goto('https://gx.local/obraritmo/index.html');
    await page.waitForSelector('[data-gx-ia]');
    conferir(await page.evaluate(() => window.GxGantt?.simulacaoDependencias === true), 'Gantt anuncia simulação com dependências');
    await page.click('[data-gx-ia]');
    conferir((await page.textContent('[data-gx-ia-tipo="prazo"]')).includes('sobreposição de serviços'), 'menu descreve o prazo como plano de entrega');
    await page.click('[data-gx-ia-tipo="prazo"]');
    await page.waitForSelector('#gx-ia-prazo');
    conferir((await page.textContent('#dialog')).includes('rodada de ajuste'), 'pedido avisa da rodada de ajuste');
    await page.fill('#gx-ia-prazo', '2027-01-08');
    await page.click('#gx-ia-go');
    await page.waitForSelector('.gx-ia-rel');
    conferir(posts[0].tipo === 'prazo' && posts[0].prazo === '2027-01-08', 'pedido leva o prazo solicitado');
    const txt = await page.textContent('.gx-ia-rel');
    conferir(txt.includes('Término com o plano (Gantt)') && txt.includes('07/01/2027') && txt.includes('recupera 10 dia'), 'término conferido no Gantt e dias recuperados');
    conferir(txt.includes('Sobreposição de serviços') && txt.includes('II+10') && txt.includes('Reforço de equipe') && txt.includes('+2 rebocadores'), 'dependência proposta e alavanca/recurso na atividade');
    conferir(txt.includes('Plano de ação') && txt.indexOf('Programar entrega') < txt.indexOf('Mobilizar') && txt.includes('Recursos extras') && txt.includes('Decisões da gestão'), 'plano de ação, recursos e decisões');
    conferir(txt.includes('Ajustes e recusas na validação (2)') && txt.includes('2 rodadas da IA'), 'ajustes/recusas e rodadas visíveis');
    conferir(await page.$eval('#gx-ia-todas', c => c.checked) && (await page.textContent('#gx-ia-aplicar')).includes('1 atividade(s) + 1 dependência(s)'), 'plano completo vem marcado quando o Gantt confirma o prazo');
    await page.screenshot({ path: '/tmp/ia-prazo-relatorio.png', fullPage: true });
    await page.uncheck('[data-gx-ia-dep="0"]');
    conferir(!(await page.$eval('#gx-ia-todas', c => c.checked)) && (await page.textContent('#gx-ia-aplicar')).includes('1 atividade(s)') && !(await page.textContent('#gx-ia-aplicar')).includes('dependência'), 'desmarcar atualiza o botão');
    await page.check('#gx-ia-todas');
    await page.click('#gx-ia-aplicar');
    await page.waitForSelector('#gx-ia-sim');
    conferir((await page.textContent('#dialog')).includes('1 dependência(s) (sobreposição de serviços)'), 'confirmação cita as dependências');
    await page.click('#gx-ia-sim');
    await page.waitForSelector('#gx-sim [data-deps] .gx-sim-dir');
    const prev = await page.evaluate(() => window.__CALLS[0]);
    conferir(prev.a === 'replan_preview' && JSON.stringify(prev.body.changes) === '[{"id":"reb","duration":9}]' && JSON.stringify(prev.body.dependency_changes) === '[{"id":"d1","type":"SS","lag":10}]', 'simulação do Gantt recebe atividades e dependências');
    const dep = await page.textContent('#gx-sim [data-deps]');
    conferir(dep.includes('Estrutura') && dep.includes('Alvenaria') && dep.includes('TI') && dep.includes('II+10'), 'simulação mostra a dependência alterada');
    await page.screenshot({ path: '/tmp/ia-prazo-simulacao.png', fullPage: true });
    await page.click('#gx-sim [data-ok]');
    await page.waitForFunction(() => window.__CALLS.some(c => c.a === 'replan'));
    await page.waitForTimeout(200);
    const rep = await page.evaluate(() => window.__CALLS.find(c => c.a === 'replan'));
    conferir(JSON.stringify(rep.body.dependency_changes) === '[{"id":"d1","type":"SS","lag":10}]' && rep.body.changes.length === 1 && !!rep.body.restore_point, 'gravação leva as dependências, com ponto de restauração');
    conferir(posts.some(p => p.acao === 'aplicada' && p.atividades[0] === 'reb' && p.dependencias[0] === 'd1'), 'aplicação registrada com atividades e dependências');

    // análise antiga (sem os campos novos) continua abrindo
    resp = { ...analise, tipo: 'melhorias', titulo: 'Sugestões de melhoria', prazo: null, resultado: { resumo: 'ok', achados: [], caminho: [], monitorar: [], fim_estimado: '', atinge_prazo: 'nao_se_aplica', propostas: [{ id: 'alv', apelido: 'A2', novo_inicio: '2026-12-21', nova_duracao: 0, justificativa: 'x' }] } };
    await page.click('[data-gx-ia]');
    await page.click('[data-gx-ia-tipo="melhorias"]');
    await page.click('#gx-ia-go');
    await page.waitForSelector('[data-gx-ia-prop="0"]');
    conferir(!(await page.$('[data-gx-ia-dep]')) && !(await page.$eval('[data-gx-ia-prop="0"]', c => c.checked)), 'análise sem dependências abre como antes, sem marcar nada');
    conferir(erros.length === 0, 'sem erro de JavaScript: ' + erros.join(' | '));
    console.log(`OK: ${ok} verificações — plano de entrega, Gantt, dependências na simulação/gravação e compatibilidade.`);
  } catch (e) {
    console.error('FALHOU:', e.message);
    process.exitCode = 1;
  } finally {
    await browser.close();
  }
})();
