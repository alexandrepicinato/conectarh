/* Gestrix 3.0.6 — Gantt do cronograma (Planejamento de obras).
   1) Botão para ocultar o realce vermelho do caminho crítico (preferência deste navegador).
   2) Clique direito dentro do Gantt: "Criar atividade" com os dias selecionados (arraste na linha para
      selecionar) e "Agregar pacote de trabalho" (formulário nativo de pacotes).
   3) Mover linhas entre serviços/pacotes: muda o vínculo pela mesma API da tela de edição, com confirmação.
      (As linhas de serviço passam a gravar a ordem com o ID do serviço, formato aceito pelo servidor.)
   4) Opção "Replanejar sem simulação": aplica direto as mudanças de datas (Desfazer continua valendo).
   5) Nova atividade simplificada: nome; lote e data do clique já preenchidos; pacote (só os do lote) e serviço opcionais, com busca.
   Vale no Gantt e na Linha de balanço (linhas por lote).
   6) Cores das atividades: clique direito na barra (esta, mesmo serviço, mesmo pacote) e cor na nova atividade.
   7) Duplo clique numa linha (fora das barras) abre direto a nova atividade naquele dia.
   8) Nova dependência: a atividade de origem já vem escolhida; só pede a antecessora ou a sucessora (com busca).
   9) Simulação do replanejamento operacional (ajustar datas, filtrar, ponto de restauração) e Pontos de restauração.
   Não altera renderização, zoom nem medições; datas só mudam pelo recálculo nativo do cronograma. */
(()=>{'use strict';
const KEY='gx-gantt-hide-critical';
const core=()=>window.ObraCore;
const state=()=>{try{return core()?.st?.()||null}catch{return null}};
const isGantt=()=>{const s=state();return !!(s&&s.p&&s.module==='schedule'&&s.mode==='gantt')};
// Gantt e Linha de balanço (linhas por lote): seleção de dias e menu do botão direito valem nas duas visões
const isCron=()=>{const s=state();return !!(s&&s.p&&s.module==='schedule'&&(s.mode==='gantt'||s.mode==='lob'))};
const rowInfo=row=>({scope:row?.dataset?.pvScope||'',id:row?.dataset?.pvRow||''});
let hide=false;try{hide=localStorage.getItem(KEY)==='1'}catch{}

/* ---------- 1) realce vermelho ---------- */
function button(){
 const bar=document.querySelector('.pv-sb-right');if(!bar)return;
 let b=bar.querySelector('[data-gx-sb="critical-highlight"]');
 if(!b){
  b=document.createElement('button');b.type='button';b.className='pv-icon-btn';b.dataset.gxSb='critical-highlight';
  b.innerHTML='<i class="mdi mdi-vector-polyline-remove" aria-hidden="true"></i>';
  b.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();hide=!hide;try{localStorage.setItem(KEY,hide?'1':'0')}catch{}sync()});
  const anchor=bar.querySelector('[data-sb="critical"]');if(anchor)anchor.after(b);else bar.appendChild(b);
 }
 const title=hide?'Mostrar realce vermelho do caminho crítico':'Ocultar realce vermelho do caminho crítico';
 if(b.title!==title){b.title=title;b.setAttribute('aria-label',title)}
 b.setAttribute('aria-pressed',String(hide));b.classList.toggle('on',hide);
}
/* ---------- 4) replanejar sem simulação ---------- */
const KEY_SIM='gx-gantt-sem-simulacao';
let semSim=false;try{semSim=localStorage.getItem(KEY_SIM)==='1'}catch{}
function simButton(){
 const bar=document.querySelector('.pv-sb-right');if(!bar)return;
 let b=bar.querySelector('[data-gx-sb="sem-simulacao"]');
 if(!b){
  b=document.createElement('button');b.type='button';b.className='pv-icon-btn';b.dataset.gxSb='sem-simulacao';
  b.innerHTML='<i class="mdi mdi-flash-outline" aria-hidden="true"></i>';
  b.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();semSim=!semSim;try{localStorage.setItem(KEY_SIM,semSim?'1':'0')}catch{}
   core()?.toast(semSim?'Replanejamento sem simulação: as mudanças de datas são aplicadas direto (use Desfazer para voltar).':'Simulação do replanejamento ligada: cada mudança de datas mostra a prévia antes de aplicar.');sync()});
  (bar.querySelector('[data-gx-sb="critical-highlight"]')||bar.lastElementChild)?.after(b);
 }
 const title=semSim?'Replanejamento sem simulação (ligado) · clique para voltar a ver a prévia':'Replanejar sem simulação (aplicar as mudanças de datas direto)';
 if(b.title!==title){b.title=title;b.setAttribute('aria-label',title)}
 b.setAttribute('aria-pressed',String(semSim));b.classList.toggle('on',semSim);
}
function pontosButton(){
 const bar=document.querySelector('.pv-sb-right');if(!bar||bar.querySelector('[data-gx-sb="pontos"]'))return;
 const b=document.createElement('button');b.type='button';b.className='pv-icon-btn';b.dataset.gxSb='pontos';b.title='Pontos de restauração do cronograma';b.setAttribute('aria-label',b.title);
 b.innerHTML='<i class="mdi mdi-backup-restore" aria-hidden="true"></i>';b.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();pontosRestauracao()});
 (bar.querySelector('[data-gx-sb="sem-simulacao"]')||bar.lastElementChild)?.after(b);
}
function sync(){
 const g=isGantt(),root=document.documentElement;
 root.classList.toggle('gx-gantt',g);root.classList.toggle('gx-gantt-hide-critical',g&&hide);root.classList.toggle('gx-cron',isCron());
 if(g)button();else document.querySelector('[data-gx-sb="critical-highlight"]')?.remove();
 if(isCron()){simButton();pontosButton()}else{document.querySelector('[data-gx-sb="sem-simulacao"]')?.remove();document.querySelector('[data-gx-sb="pontos"]')?.remove()}
 if(sel&&!sel.lane.isConnected)sel=null;
}
let frame=0;
const schedule=()=>{if(frame)return;frame=requestAnimationFrame(()=>{frame=0;sync()})};

const PALETA=['#2563eb','#0ea5e9','#14b8a6','#16a34a','#84cc16','#eab308','#f59e0b','#F85D16','#dc2626','#db2777','#9333ea','#6366f1','#64748b','#1f2937'];
const hex=v=>/^#[0-9a-f]{6}$/i.test(String(v||''))?String(v).toLowerCase():'';
/* ---------- 2) menu de contexto ---------- */
let menu=null;
function closeMenu(){if(!menu)return;menu.remove();menu=null;document.removeEventListener('pointerdown',outside,true);document.removeEventListener('keydown',esc,true);window.removeEventListener('scroll',closeMenu,true);window.removeEventListener('resize',closeMenu);window.removeEventListener('blur',closeMenu)}
function outside(e){if(menu&&!menu.contains(e.target))closeMenu()}
function esc(e){if(e.key==='Escape'){e.preventDefault();closeMenu()}}
function openMenu(x,y,faixa){
 closeMenu();const s=state(),allowed=!!s?.perms?.plan;
 menu=document.createElement('div');menu.className='gx-gantt-menu';menu.setAttribute('role','menu');
 const dis=allowed?'':' disabled title="Seu perfil não permite criar atividades."';
 menu.innerHTML=(faixa?'<button type="button" role="menuitem" data-gx-gantt-act="activity"'+dis+'><i class="mdi mdi-plus-box-outline" aria-hidden="true"></i><span>Criar atividade<small>'+core().dateFmt(faixa.start)+(faixa.end!==faixa.start?' a '+core().dateFmt(faixa.end):'')+' · '+faixa.dias+' dia'+(faixa.dias===1?'':'s')+' út'+(faixa.dias===1?'il':'eis')+'</small></span></button>':'')
  +'<button type="button" role="menuitem" data-gx-gantt-act="package"'+(allowed?'':' disabled title="Seu perfil não permite criar pacotes de trabalho."')+'><i class="mdi mdi-package-variant-plus" aria-hidden="true"></i><span>Agregar pacote de trabalho</span></button>'
  +(faixa?'<button type="button" role="menuitem" data-gx-gantt-act="clear"><i class="mdi mdi-selection-remove" aria-hidden="true"></i><span>Limpar seleção</span></button>':'');
 menu.querySelector('[data-gx-gantt-act="activity"]')?.addEventListener('click',()=>{closeMenu();novaAtividade(faixa.pref)});
 menu.querySelector('[data-gx-gantt-act="clear"]')?.addEventListener('click',()=>{closeMenu();sel=null;paint()});
 document.body.appendChild(menu);
 const w=menu.offsetWidth,h=menu.offsetHeight;
 menu.style.left=Math.max(6,Math.min(x,innerWidth-w-6))+'px';menu.style.top=Math.max(6,Math.min(y,innerHeight-h-6))+'px';
 menu.querySelector('[data-gx-gantt-act="package"]').addEventListener('click',()=>{
  closeMenu();const c=core();if(!c)return;const before=new Set((state()?.p?.packages||[]).map(x=>x.id));
  c.editRecord?.('packages');
  // O Gantt agrupa por atividades: avisa onde o pacote novo passa a aparecer.
  document.getElementById('dialog')?.addEventListener('close',()=>setTimeout(()=>{const pk=(state()?.p?.packages||[]).find(x=>!before.has(x.id));if(pk)c.toast('Pacote "'+pk.name+'" criado. Ele aparece no Gantt quando receber serviços e atividades.')},400),{once:true});
 });
 document.addEventListener('pointerdown',outside,true);document.addEventListener('keydown',esc,true);
 window.addEventListener('scroll',closeMenu,true);window.addEventListener('resize',closeMenu);window.addEventListener('blur',closeMenu);
 menu.querySelector('button:not([disabled])')?.focus();
}
document.addEventListener('contextmenu',e=>{
 if(!isCron()||!e.target.closest?.('#schedule-view .schedule, .schedule[data-timeline-start]'))return;
 e.preventDefault();
 const bar=e.target.closest('[data-bar]');if(bar){openCorMenu(e.clientX,e.clientY,bar.dataset.bar);return}
 const lane=e.target.closest('.lane');let faixa=null;
 if(lane){const d=dayAt(lane,e.clientX);
  // fora da seleção atual: seleciona o dia clicado nesta linha
  if(!sel||sel.lane!==lane||d<Math.min(sel.a,sel.b)||d>Math.max(sel.a,sel.b)){sel={lane,a:d,b:d};paint()}
  faixa=faixaSel()}
 openMenu(e.clientX,e.clientY,faixa);
});

/* ---------- 6) cor da atividade: clique direito na barra ---------- */
function openCorMenu(x,y,id){
 closeMenu();const c=core(),s=state(),p=s?.p,a=p?.activities.find(t=>String(t.id)===String(id));if(!a)return;
 const pode=!!s?.perms?.plan,pkgId=a.package_id||p.services.find(v=>v.id===a.service_id)?.package_id||'',pkg=p.packages.find(k=>k.id===pkgId);
 const atual=hex(a.color)||hex(pkg?.color)||'#2563eb';
 const mesmoSvc=a.service_id?p.activities.filter(t=>t.service_id===a.service_id):[],mesmoPkg=pkgId?p.activities.filter(t=>(t.package_id||p.services.find(v=>v.id===t.service_id)?.package_id||'')===pkgId):[];
 menu=document.createElement('div');menu.className='gx-gantt-menu gx-cor-menu';menu.setAttribute('role','dialog');menu.setAttribute('aria-label','Cor da atividade');
 menu.innerHTML=`<div class="gx-cor-t"><i class="mdi mdi-palette-outline" aria-hidden="true"></i><span>Cor da atividade<small>${c.esc(a.name)}</small></span></div>
  <div class="gx-cor-pal">${PALETA.map(cor=>`<button type="button" class="gx-cor-sw ${cor.toLowerCase()===atual?'on':''}" data-cor="${cor}" style="background:${cor}" title="${cor}" aria-label="Cor ${cor}" ${pode?'':'disabled'}></button>`).join('')}<label class="gx-cor-sw gx-cor-custom" title="Escolher outra cor"><input type="color" value="${atual}" ${pode?'':'disabled'} aria-label="Outra cor"><i class="mdi mdi-eyedropper-variant" aria-hidden="true"></i></label></div>
  <div class="gx-cor-esc"><label><input type="radio" name="gx-cor-esc" value="uma" checked> Só esta atividade</label>${mesmoSvc.length>1?`<label><input type="radio" name="gx-cor-esc" value="svc"> Todas do serviço “${c.esc(p.services.find(v=>v.id===a.service_id)?.name||'')}” (${mesmoSvc.length})</label>`:''}${mesmoPkg.length>1?`<label><input type="radio" name="gx-cor-esc" value="pkg"> Todas do pacote “${c.esc(pkg?.name||'')}” (${mesmoPkg.length})</label>`:''}</div>
  ${pkg&&hex(pkg.color)&&hex(pkg.color)!==atual?`<button type="button" role="menuitem" data-cor="${hex(pkg.color)}" ${pode?'':'disabled'}><i class="mdi mdi-format-color-fill" aria-hidden="true"></i><span>Usar a cor do pacote</span></button>`:''}
  ${pode?'':'<p class="gx-cor-aviso">Seu perfil não permite alterar o cronograma.</p>'}
  <div class="gx-cor-dep"><button type="button" role="menuitem" data-dep="pre" ${pode?'':'disabled'}><i class="mdi mdi-arrow-collapse-left" aria-hidden="true"></i><span>Adicionar antecessora</span></button><button type="button" role="menuitem" data-dep="suc" ${pode?'':'disabled'}><i class="mdi mdi-arrow-collapse-right" aria-hidden="true"></i><span>Adicionar sucessora</span></button></div>`;
 document.body.appendChild(menu);
 const w=menu.offsetWidth,h=menu.offsetHeight;menu.style.left=Math.max(6,Math.min(x,innerWidth-w-6))+'px';menu.style.top=Math.max(6,Math.min(y,innerHeight-h-6))+'px';
 const aplica=async cor=>{cor=hex(cor);if(!cor||!pode)return;const esc=menu.querySelector('[name="gx-cor-esc"]:checked')?.value||'uma';
  const ids=(esc==='svc'?mesmoSvc:esc==='pkg'?mesmoPkg:[a]).map(t=>t.id);closeMenu();
  await c.mutate('bulk_activities',{ids,patch:{color:cor}},ids.length>1?`Cor aplicada a ${ids.length} atividades`:'Cor da atividade alterada')};
 menu.querySelectorAll('[data-cor]').forEach(b=>b.addEventListener('click',()=>aplica(b.dataset.cor)));
 menu.querySelectorAll('[data-dep]').forEach(b=>b.addEventListener('click',()=>{closeMenu();novaDependencia(a.id,b.dataset.dep)}));
 menu.querySelector('.gx-cor-custom input')?.addEventListener('change',ev=>aplica(ev.target.value));
 document.addEventListener('pointerdown',outside,true);document.addEventListener('keydown',esc,true);
 window.addEventListener('scroll',closeMenu,true);window.addEventListener('resize',closeMenu);
 menu.querySelector('.gx-cor-sw:not([disabled])')?.focus();
}

/* ---------- 8) nova dependência: a atividade já vem escolhida; pede só a antecessora ou a sucessora ---------- */
// campo de busca genérico: sugere enquanto digita (sem acento, qualquer parte); guarda o id escolhido em data-id
function comboBusca(inp,itens,aoEscolher){
 const c=core(),e_=c.esc,norm=t=>String(t||'').normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase().trim();
 const box=document.createElement('div');box.className='gx-na-sug';box.setAttribute('role','listbox');box.hidden=true;inp.insertAdjacentElement('afterend',box);inp.parentElement.classList.add('gx-na-cb');
 let idx=0,vis=[];
 const mostra=()=>{const q=norm(inp.value),todos=itens();vis=todos.filter(x=>!q||norm(x.t+' '+(x.h||'')).includes(q)).slice(0,40);idx=0;
  box.innerHTML=vis.length?vis.map((x,i)=>`<div role="option" class="${i===idx?'on':''}" data-i="${i}"><b>${e_(x.t)}</b>${x.h?`<small>${e_(x.h)}</small>`:''}</div>`).join(''):`<div class="vazio">Nenhum resultado para “${e_(inp.value)}”</div>`;
  box.style.top=(inp.offsetTop+inp.offsetHeight+2)+'px';box.hidden=false};
 const escolhe=i=>{const x=vis[i];if(!x)return;inp.value=x.t+(x.h?' · '+x.h:'');inp.dataset.id=x.id;box.hidden=true;aoEscolher?.(x)};
 inp.addEventListener('focus',mostra);inp.addEventListener('input',()=>{inp.dataset.id='';mostra()});
 inp.addEventListener('keydown',ev=>{if(box.hidden&&ev.key==='ArrowDown'){mostra();ev.preventDefault();return}if(box.hidden)return;
  if(ev.key==='ArrowDown'||ev.key==='ArrowUp'){ev.preventDefault();idx=(idx+(ev.key==='ArrowDown'?1:-1)+vis.length)%Math.max(1,vis.length);box.querySelectorAll('[data-i]').forEach(o=>o.classList.toggle('on',+o.dataset.i===idx));box.querySelector('.on')?.scrollIntoView({block:'nearest'})}
  else if(ev.key==='Enter'){ev.preventDefault();escolhe(idx)}else if(ev.key==='Escape'){ev.preventDefault();ev.stopPropagation();box.hidden=true}});
 box.addEventListener('pointerdown',ev=>{const o=ev.target.closest('[data-i]');if(!o)return;ev.preventDefault();escolhe(+o.dataset.i)});
 inp.addEventListener('blur',()=>setTimeout(()=>{box.hidden=true},150));
}
function novaDependencia(id,lado){
 const c=core(),s=state(),p=s?.p;if(!c||!p)return;
 if(!allowedToEdit(c,s))return;
 const e_=c.esc,fmt=d=>d?c.dateFmt(d).slice(0,5):'',lot=a=>p.locations.find(l=>l.id===a.location_id)?.name||'';
 const item=a=>({id:a.id,t:a.name||'(sem nome)',h:[lot(a),a.start?fmt(a.start)+'–'+fmt(a.end||a.start):''].filter(Boolean).join(' · ')});
 const acts=[...p.activities].sort((x,y)=>String(x.start||'').localeCompare(String(y.start||''))||String(x.name).localeCompare(String(y.name),'pt-BR'));
 const base=id?p.activities.find(a=>String(a.id)===String(id)):null;
 const st={lado:lado==='suc'?'suc':'pre'};
 const jaLig=a=>p.dependencies.some(d=>(d.from===a&&d.to===base?.id)||(d.to===a&&d.from===base?.id));
 c.openDialog('Nova dependência',`<form id="gx-dep" class="gx-na gx-dep" novalidate>
  ${base?`<div class="gx-na-periodo"><i class="mdi mdi-link-variant" aria-hidden="true"></i><span><b>${e_(base.name)}</b>${item(base).h?` · ${e_(item(base).h)}`:''}</span></div>`
   :`<label>Atividade<input name="base" placeholder="Digite para buscar a atividade" autocomplete="off"></label>`}
  <div class="gx-dep-lado" role="radiogroup" aria-label="O que adicionar"><label><input type="radio" name="lado" value="pre" ${st.lado==='pre'?'checked':''}> <span><b>Antecessora</b><small>vem antes desta</small></span></label><label><input type="radio" name="lado" value="suc" ${st.lado==='suc'?'checked':''}> <span><b>Sucessora</b><small>vem depois desta</small></span></label></div>
  <label><span data-rot>${st.lado==='pre'?'Antecessora':'Sucessora'}</span><input name="outra" placeholder="Digite para buscar a atividade" autocomplete="off" required></label>
  <p class="gx-dep-res" data-res></p>
  <details class="gx-na-mais"><summary>Tipo e latência</summary><div class="gx-na-grid">
   <label>Tipo<select name="type"><option value="FS">Término → início</option><option value="SS">Início → início</option><option value="FF">Término → término</option></select></label>
   <label>Latência (dias úteis)<input type="number" name="lag" step="1" value="0"></label></div></details>
  <div class="form-actions"><button type="button" id="gx-dep-cancel">Cancelar</button><button class="primary" id="gx-dep-ok">Adicionar dependência</button></div></form>`);
 const f=document.getElementById('gx-dep');if(!f)return;
 const baseId=()=>base?base.id:(f.base?.dataset.id||'');
 const resumo=()=>{const a=p.activities.find(x=>x.id===baseId()),b=p.activities.find(x=>x.id===f.outra.dataset.id),r=f.querySelector('[data-res]');
  if(!a||!b){r.textContent='';return}const [de,para]=st.lado==='pre'?[b,a]:[a,b];const tipo={FS:'termina antes de começar',SS:'começa junto com o início de',FF:'termina junto com'}[f.type.value];
  r.innerHTML=`<b>${e_(para.name)}</b> ${f.type.value==='FS'?'começa depois que':'acompanha'} <b>${e_(de.name)}</b>${f.type.value==='FS'?' terminar':''}${Number(f.lag.value)?` (+${Number(f.lag.value)} dia${Math.abs(Number(f.lag.value))===1?'':'s'} útil${Math.abs(Number(f.lag.value))===1?'':'eis'})`:''}.`};
 if(f.base)comboBusca(f.base,()=>acts.map(item),()=>{f.outra.value='';f.outra.dataset.id='';resumo()});
 comboBusca(f.outra,()=>acts.filter(a=>a.id!==baseId()&&!jaLig(a.id)).map(item),resumo);
 f.querySelectorAll('[name=lado]').forEach(r=>r.addEventListener('change',()=>{st.lado=r.value;f.querySelector('[data-rot]').textContent=st.lado==='pre'?'Antecessora':'Sucessora';resumo()}));
 f.type.addEventListener('change',resumo);f.lag.addEventListener('input',resumo);
 document.getElementById('gx-dep-cancel').onclick=()=>document.getElementById('dialog')?.close();
 f.onsubmit=async ev=>{ev.preventDefault();const a=baseId(),b=f.outra.dataset.id;
  if(!a){f.base?.focus();c.toast('Escolha a atividade (digite e selecione).',true);return}
  if(!b){f.outra.focus();c.toast(`Escolha a ${st.lado==='pre'?'antecessora':'sucessora'} da lista (digite e selecione).`,true);return}
  const [from,to]=st.lado==='pre'?[b,a]:[a,b];const ok=document.getElementById('gx-dep-ok');ok.disabled=true;
  try{const j=await c.mutate('upsert',{collection:'dependencies',record:{from,to,type:f.type.value,lag:parseInt(f.lag.value)||0}},'Dependência adicionada');if(j)document.getElementById('dialog')?.close()}finally{ok.disabled=false}};
 setTimeout(()=>(f.base||f.outra).focus(),30);
}

/* ---------- 9) simulação do replanejamento (operacional) e pontos de restauração ---------- */
const agoraTxt=()=>{const d=new Date();return d.toLocaleDateString('pt-BR')+' '+d.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'})};
function dlgClasse(cls){const d=document.getElementById('dialog');if(!d)return;d.classList.add(cls);d.addEventListener('close',()=>d.classList.remove(cls),{once:true})}
async function simulacao(changes,opts={}){
 const c=core(),s=state(),p=s?.p;if(!c||!p)return false;
 let ch=changes.map(x=>({...x})),v=null,filtro='',soAlteradas=true,ordem='data';
 // 4.4.113: o replanejamento da IA também troca tipo/defasagem de dependências (sobreposição de serviços); vão juntas na prévia e na gravação
 const deps=(opts.dependencias||[]).map(x=>({...x})),comDeps=b=>deps.length?{...b,dependency_changes:deps}:b,TIPO={FS:'TI',SS:'II',FF:'TT',FS_LATENCY:'TI'};
 const e_=c.esc,f5=d=>d?c.dateFmt(d):'—',lot=a=>p.locations.find(l=>l.id===a?.location_id)?.name||'';
 const fimDe=list=>(list||[]).reduce((m,a)=>a.end&&a.end>m?a.end:m,'');
 const roda=async()=>{try{const j=await c.api('replan_preview',comDeps({project_id:p.id,revision:p.revision,changes:ch}));v=j.preview||{};return true}catch(x){c.toast(x.message,true);return false}};
 if(!await roda())return false;
 const linhas=()=>{const antes=new Map(p.activities.map(a=>[a.id,a]));return (v.activities||[]).map(a=>{const b=antes.get(a.id);return {a,b,dir:ch.some(x=>String(x.id)===String(a.id)),mud:!b||b.start!==a.start||b.end!==a.end,dl:b&&a.end&&b.end?c.diff(a.end,b.end):0,di:b&&a.start&&b.start?c.diff(a.start,b.start):0}})};
 const desenha=()=>{
  const L=linhas(),alt=L.filter(x=>x.mud),fimA=fimDe(p.activities),fimN=v.finish||fimDe(v.activities),dFim=fimA&&fimN?c.diff(fimN,fimA):0;
  const norm=t=>String(t||'').normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase();
  let vis=(soAlteradas?alt:L).filter(x=>!filtro||norm(x.a.name+' '+lot(x.a)).includes(norm(filtro)));
  vis=[...vis].sort(ordem==='desl'?(x,y)=>Math.abs(y.dl)-Math.abs(x.dl):(x,y)=>(y.dir-x.dir)||String(x.a.start).localeCompare(String(y.a.start)));
  const maior=alt.reduce((m,x)=>Math.max(m,Math.abs(x.dl)),0);
  const tag=d=>d===0?'<span class="gx-sim-d0">sem mudança</span>':`<span class="gx-sim-d ${d>0?'mais':'menos'}">${d>0?'+':''}${d} dia${Math.abs(d)===1?'':'s'}</span>`;
  const dlg=document.getElementById('gx-sim');if(!dlg)return;
  dlg.querySelector('[data-kpis]').innerHTML=`<div><small>Atividades afetadas</small><b>${alt.length}</b></div><div><small>Término da obra</small><b>${f5(fimA)} → ${f5(fimN)}</b>${tag(dFim)}</div><div><small>Maior deslocamento</small><b>${maior} dia${maior===1?'':'s'}</b></div><div><small>Restrições com prazo novo</small><b>${(v.restriction_impacts||[]).length}</b></div>`;
  const nomeA=id=>e_(p.activities.find(t=>String(t.id)===String(id))?.name||'Atividade'),lagT=l=>l?(l>0?'+':'')+l:'';
  dlg.querySelector('[data-deps]').innerHTML=deps.map(x=>{const d=(p.dependencies||[]).find(o=>String(o.id)===String(x.id));return `<div class="gx-sim-dir"><span><b>${d?nomeA(d.from):'Dependência'}</b> → <b>${d?nomeA(d.to):''}</b></span><span>${d?(TIPO[d.type]||d.type)+lagT(d.lag):''} → <b>${(TIPO[x.type]||x.type)+lagT(x.lag)}</b></span></div>`}).join('');
  dlg.querySelector('[data-diretas]').innerHTML=ch.map((x,i)=>{const a=p.activities.find(t=>String(t.id)===String(x.id));return `<div class="gx-sim-dir"><span><b>${e_(a?.name||'Atividade')}</b>${lot(a)?` · ${e_(lot(a))}`:''}</span><label>Início<input type="date" data-ch="${i}" data-k="start" value="${e_(x.start??a?.start??'')}"></label><label>Dias úteis<input type="number" min="1" step="1" data-ch="${i}" data-k="duration" value="${e_(x.duration??a?.duration??'')}"></label></div>`}).join('');
  dlg.querySelector('[data-tab]').innerHTML=vis.length?vis.map(x=>`<tr class="${x.dir?'dir':''}"><td>${x.dir?'<span class="tag">Edição direta</span>':'<span class="tag dep">Dependente</span>'}</td><td><b>${e_(x.a.name)}</b>${lot(x.a)?`<small>${e_(lot(x.a))}</small>`:''}</td><td>${f5(x.b?.start)} → <b>${f5(x.a.start)}</b></td><td>${f5(x.b?.end)} → <b>${f5(x.a.end)}</b></td><td>${tag(x.dl)}</td></tr>`).join(''):`<tr><td colspan="5" class="gx-sim-vazio">${filtro?'Nenhuma atividade encontrada.':'Nenhuma atividade muda de data.'}</td></tr>`;
  dlg.querySelector('[data-cont]').textContent=`${vis.length} de ${soAlteradas?alt.length:L.length}`;
  const ri=v.restriction_impacts||[];dlg.querySelector('[data-restr]').innerHTML=ri.length?`<h3>Restrições com prazo recalculado</h3><table class="gx-sim-tab"><thead><tr><th>Restrição</th><th>Prazo anterior</th><th>Novo prazo</th></tr></thead><tbody>${ri.map(r=>`<tr><td>${e_(r.title)}</td><td>${f5(r.before)}</td><td><b>${f5(r.after)}</b></td></tr>`).join('')}</tbody></table>`:'';
 };
 c.openDialog('Simulação do replanejamento',`<div id="gx-sim" class="gx-sim">
  <div class="gx-sim-kpis" data-kpis></div>
  <div class="gx-sim-bloco"><div class="gx-sim-bt"><b>Alteração feita</b><small>ajuste aqui e clique em Recalcular para ver o novo impacto</small></div><div data-diretas></div><div data-deps></div><button type="button" class="gx-sim-recalc" data-recalc><i class="mdi mdi-refresh" aria-hidden="true"></i> Recalcular</button></div>
  <div class="gx-sim-filtros"><input type="search" data-busca placeholder="Buscar atividade ou lote" aria-label="Buscar atividade ou lote"><label><input type="checkbox" data-todas> Mostrar também as que não mudam</label><select data-ordem aria-label="Ordenar"><option value="data">Ordenar por data</option><option value="desl">Maior deslocamento primeiro</option></select><span class="gx-sim-cont" data-cont></span></div>
  <div class="gx-sim-scroll"><table class="gx-sim-tab"><thead><tr><th>Impacto</th><th>Atividade</th><th>Início</th><th>Término</th><th>Deslocamento</th></tr></thead><tbody data-tab></tbody></table><div data-restr></div></div>
  <div class="gx-sim-opc"><label><input type="checkbox" data-ponto checked> Criar ponto de restauração antes de aplicar <small>(volta ao cronograma de agora em Pontos de restauração)</small></label><label><input type="checkbox" data-semsim> Não mostrar a simulação nas próximas mudanças de datas</label></div>
  <div class="form-actions"><button type="button" data-cancel>Cancelar</button><button type="button" class="primary" data-ok>Confirmar replanejamento</button></div></div>`);
 dlgClasse('gx-sim-dlg');desenha();
 const dlg=document.getElementById('gx-sim');
 dlg.querySelector('[data-busca]').addEventListener('input',ev=>{filtro=ev.target.value;desenha()});
 dlg.querySelector('[data-todas]').addEventListener('change',ev=>{soAlteradas=!ev.target.checked;desenha()});
 dlg.querySelector('[data-ordem]').addEventListener('change',ev=>{ordem=ev.target.value;desenha()});
 dlg.querySelector('[data-diretas]').addEventListener('change',ev=>{const i=ev.target.dataset.ch;if(i==null)return;const k=ev.target.dataset.k;ch[i]={...ch[i],[k]:k==='duration'?Math.max(1,parseInt(ev.target.value)||1):ev.target.value};dlg.querySelector('[data-recalc]').classList.add('pend')});
 dlg.querySelector('[data-recalc]').addEventListener('click',async ev=>{const b=ev.currentTarget;b.disabled=true;if(await roda()){b.classList.remove('pend');desenha()}b.disabled=false});
 dlg.querySelector('[data-cancel]').onclick=()=>document.getElementById('dialog')?.close();
 let feito=false;
 return new Promise(res=>{
  const D=document.getElementById('dialog'),fim=()=>{if(D.open||!document.getElementById('gx-sim')&&!feito){if(D.open)D.addEventListener('close',fim,{once:true});else res(false);return}res(feito)};D?.addEventListener('close',fim,{once:true});   // ignora um fechamento antigo ainda na fila
  dlg.querySelector('[data-ok]').onclick=async ev=>{const b=ev.currentTarget;
   if(dlg.querySelector('[data-recalc]').classList.contains('pend')&&!await roda()){return}desenha();
   if(dlg.querySelector('[data-semsim]').checked){semSim=true;try{localStorage.setItem(KEY_SIM,'1')}catch{}sync()}
   b.disabled=true;const body=comDeps({changes:ch,compare_revision:p.revision});if(dlg.querySelector('[data-ponto]').checked)body.restore_point='Antes do replanejamento de '+agoraTxt();
   const r=await c.mutate('replan',body,'Replanejamento aplicado'+(body.restore_point?' · ponto de restauração criado':''));b.disabled=false;
   if(r){feito=true;document.getElementById('dialog')?.close();opts.onDone?.();res(true)}};
 });
}
function pontosRestauracao(){
 const c=core(),s=state(),p=s?.p;if(!c||!p)return;
 const e_=c.esc,pode=!!s?.perms?.plan;
 const fimDe=list=>(list||[]).reduce((m,a)=>a.end&&a.end>m?a.end:m,'');
 const quando=iso=>{try{const d=new Date(iso);return d.toLocaleDateString('pt-BR')+' '+d.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'})}catch{return iso||''}};
 const desenha=()=>{const pp=state().p,pts=(pp.snapshots||[]).filter(x=>x.kind==='backup').sort((a,b)=>String(b.created_at).localeCompare(String(a.created_at))),fimAtual=fimDe(pp.activities);
  document.getElementById('gx-pts').querySelector('[data-lista]').innerHTML=pts.length?pts.map(x=>{const fim=fimDe(x.activities),d=fim&&fimAtual?c.diff(fim,fimAtual):0;return `<div class="gx-pt"><div class="gx-pt-i"><b>${e_(x.name)}</b><small>${quando(x.created_at)}${x.author?' · '+e_(x.author):''} · ${(x.activities||[]).length} atividades · término ${fim?c.dateFmt(fim):'—'}${d?` <span class="gx-sim-d ${d>0?'mais':'menos'}">${d>0?'+':''}${d} dias em relação a hoje</span>`:''}</small></div><div class="gx-pt-a"><button type="button" data-rest="${e_(x.id)}" ${pode?'':'disabled'}>Restaurar</button><button type="button" class="gx-pt-del" data-del="${e_(x.id)}" ${pode?'':'disabled'} title="Excluir ponto" aria-label="Excluir ponto"><i class="mdi mdi-delete-outline" aria-hidden="true"></i></button></div></div>`}).join(''):'<p class="gx-sim-vazio">Nenhum ponto de restauração ainda. Crie um antes de mudanças grandes no cronograma.</p>';
 };
 c.openDialog('Pontos de restauração',`<div id="gx-pts" class="gx-na gx-pts">
  <p class="gx-pts-help">Um ponto guarda as datas, durações e dependências do cronograma. Restaurar volta o cronograma àquele momento; as medições e o avanço realizado não mudam, e um ponto do estado atual é criado antes, por segurança.</p>
  <form class="gx-pts-novo" data-novo><input name="nome" maxlength="190" placeholder="Nome do ponto (ex.: Antes de replanejar a estrutura)" ${pode?'':'disabled'}><button class="primary" ${pode?'':'disabled'}><i class="mdi mdi-content-save-outline" aria-hidden="true"></i> Criar ponto agora</button></form>
  <div class="gx-pts-lista" data-lista></div>
  <div class="form-actions"><button type="button" data-fechar>Fechar</button></div></div>`);
 dlgClasse('gx-pts-dlg');desenha();
 const box=document.getElementById('gx-pts');
 box.querySelector('[data-fechar]').onclick=()=>document.getElementById('dialog')?.close();
 box.querySelector('[data-novo]').onsubmit=async ev=>{ev.preventDefault();const nome=ev.target.nome.value.trim()||'Ponto de '+agoraTxt();const r=await c.mutate('snapshot',{name:nome,kind:'backup',description:'Ponto de restauração criado manualmente.'},'Ponto de restauração criado');if(r){ev.target.nome.value='';desenha()}};
 box.querySelector('[data-lista]').addEventListener('click',ev=>{
  const r=ev.target.closest('[data-rest]'),d=ev.target.closest('[data-del]');const pts=state().p.snapshots||[];
  if(r){const x=pts.find(t=>t.id===r.dataset.rest);if(!x||!allowedToEdit(c,state()))return;
   c.confirmDialog('Restaurar este ponto?',`O cronograma volta a "${x.name}" (${quando(x.created_at)}). As medições e o avanço realizado continuam. Antes, um ponto do estado atual é criado automaticamente.`,async()=>{const j=await c.mutate('restore',{snapshot_id:x.id},'Cronograma restaurado');return !!j})}
  if(d){const x=pts.find(t=>t.id===d.dataset.del);if(!x)return;
   c.confirmDialog('Excluir ponto de restauração?',`"${x.name}" será excluído. Isso não muda o cronograma atual.`,async()=>{const j=await c.mutate('snapshot_remove',{snapshot_id:x.id},'Ponto de restauração excluído');if(j)setTimeout(pontosRestauracao,50);return !!j})}
 });
 setTimeout(()=>box.querySelector('[name=nome]')?.focus(),30);
}

/* ---------- seleção de dias: arraste na linha do Gantt (fora das barras) ---------- */
let sel=null;
const dayW=sc=>Number(sc?.dataset.timelineZoom)||16;
function dayAt(lane,x){const r=lane.getBoundingClientRect();return Math.max(0,Math.floor((x-r.left)/dayW(lane.closest('.schedule'))))}
function paint(){
 document.querySelectorAll('.gx-day-sel').forEach(x=>x.remove());if(!sel||!sel.lane.isConnected)return;
 const sc=sel.lane.closest('.schedule'),w=dayW(sc),a=Math.min(sel.a,sel.b),b=Math.max(sel.a,sel.b),c=core();
 const d=document.createElement('div');d.className='gx-day-sel';d.style.left=a*w+'px';d.style.width=(b-a+1)*w+'px';
 const ini=c.add(sc.dataset.timelineStart,a),fim=c.add(sc.dataset.timelineStart,b);
 d.innerHTML='<span>'+c.dateFmt(ini).slice(0,5)+(b>a?' – '+c.dateFmt(fim).slice(0,5):'')+'</span>';d.title='Clique com o botão direito para criar uma atividade nestes dias';sel.lane.appendChild(d);
}
/** Faixa selecionada: início no 1º dia útil, término no último dia útil, duração em dias úteis; contexto da linha (lote, pacote, serviço). */
function faixaSel(){
 if(!sel||!sel.lane.isConnected)return null;
 const c=core(),p=state()?.p,sc=sel.lane.closest('.schedule'),cal=p?.calendar||{};
 const a=Math.min(sel.a,sel.b),b=Math.max(sel.a,sel.b),dias=[];
 for(let i=a;i<=b;i++){const d=c.add(sc.dataset.timelineStart,i);if(c.isWorkday(d,cal))dias.push(d)}
 const start=dias[0]||c.add(sc.dataset.timelineStart,a),end=dias[dias.length-1]||start;
 return {start,end,dias:Math.max(1,dias.length),pref:{start,end,duration:Math.max(1,dias.length),...contexto(sel.lane.closest('.schedule-row'))}};
}
function contexto(row){
 const p=state()?.p,o={};if(!p||!row)return o;const {scope,id}=rowInfo(row);
 const pkgOf=a=>a.package_id||p.services.find(x=>x.id===a.service_id)?.package_id||'';
 if(scope.startsWith('gantt:act:')){const a=p.activities.find(x=>x.id===id);if(a){o.service_id=a.service_id||'';o.package_id=pkgOf(a);o.location_id=a.location_id||''}else{const svc=scope.slice(10);if(svc&&!svc.startsWith('pkg:')){o.service_id=svc;o.package_id=p.services.find(x=>x.id===svc)?.package_id||''}else if(svc.startsWith('pkg:'))o.package_id=svc.slice(4)}}
 else if(scope.startsWith('gantt:svc:')&&id.startsWith('service:')){o.service_id=id.slice(8);o.package_id=p.services.find(x=>x.id===o.service_id)?.package_id||scope.slice(10)}
 else if(scope==='gantt:pkg')o.package_id=id;
 else if(scope.startsWith('lob:')&&p.locations.some(l=>l.id===id))o.location_id=id;
 return o;
}
document.addEventListener('pointerdown',e=>{
 if(menu&&menu.contains(e.target))return;
 const lane=isCron()&&e.button===0?e.target.closest?.('.schedule[data-timeline-start] .lane'):null;
 if(!lane||e.target.closest('[data-bar],.bar,button,a,input,select,.milestone-marker,.gx-gantt-menu')){if(sel&&e.button===0&&!e.target.closest?.('.gx-day-sel')){sel=null;paint()}return}
 const d0=dayAt(lane,e.clientX),x0=e.clientX;sel={lane,a:d0,b:d0};paint();
 const move=ev=>{if(Math.abs(ev.clientX-x0)>3)ev.preventDefault();const d=dayAt(lane,ev.clientX);if(d!==sel.b){sel.b=d;paint()}};
 const up=()=>{document.removeEventListener('pointermove',move);document.removeEventListener('pointerup',up);document.removeEventListener('pointercancel',up)};
 document.addEventListener('pointermove',move);document.addEventListener('pointerup',up);document.addEventListener('pointercancel',up);
});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&sel&&!document.querySelector('dialog[open]')){sel=null;paint()}});
// duplo clique numa linha (fora das barras): abre direto a nova atividade no dia clicado (ou na faixa selecionada)
document.addEventListener('dblclick',e=>{
 if(!isCron()||e.button!==0)return;const lane=e.target.closest?.('.schedule[data-timeline-start] .lane');
 if(!lane||e.target.closest('[data-bar],.bar,button,a,input,select,.milestone-marker'))return;
 e.preventDefault();const d=dayAt(lane,e.clientX);
 if(!sel||sel.lane!==lane||d<Math.min(sel.a,sel.b)||d>Math.max(sel.a,sel.b)){sel={lane,a:d,b:d};paint()}
 const fx=faixaSel();if(!fx)return;
 if(!state()?.perms?.plan){core()?.toast('Seu perfil não permite criar atividades.',true);return}
 novaAtividade(fx.pref);
});

/* ---------- 5) nova atividade (modo simplificado): lote → pacote do lote → serviço, com busca ao digitar ---------- */
function novaAtividade(pref={}){
 // Como no Prevision: o clique abre "Criar atividades" (pacote → lotes), sem digitar o nome da atividade.
 if(window.ObraCriarAtividades){const lane=sel?.lane||null;window.ObraCriarAtividades({...pref});return}
 const c=core(),s=state(),p=s?.p;if(!c||!p)return;
 if(!allowedToEdit(c,s))return;
 const e_=c.esc,cal=p.calendar||{},def=c.defaults?.('activities')||{};
 const svcPkg=Object.fromEntries((p.services||[]).map(x=>[x.id,x.package_id||'']));
 const lots=[...(p.locations||[])].sort((a,b)=>(a.order||0)-(b.order||0)),pkgs=[...(p.packages||[])].sort((a,b)=>String(a.name).localeCompare(String(b.name),'pt-BR'));
 const svcs=[...(p.services||[])].sort((a,b)=>(a.order??0)-(b.order??0)||String(a.name).localeCompare(String(b.name),'pt-BR'));
 const nomeL=l=>l.name+(l.group?' · '+l.group:''),nomeK=k=>k.name,nomeS=x=>x.name;
 const st={loc:pref.location_id||'',pkg:pref.package_id||'',svc:pref.service_id||'',todos:false};
 const pacotesDoLote=loc=>new Set(p.activities.filter(a=>a.location_id===loc).map(a=>a.package_id||svcPkg[a.service_id]).filter(Boolean));
 const uteis=(ini,fim)=>{let n=0;for(let d=ini;d<=fim&&n<4000;d=c.add(d,1))if(c.isWorkday(d,cal))n++;return Math.max(1,n)};
 const fimDe=(ini,dur)=>{let d=ini,n=0;for(let i=0;i<4000;i++){if(c.isWorkday(d,cal)&&++n>=dur)return d;d=c.add(d,1)}return ini};
 const start=pref.start||c.today(),dur=pref.duration||1,end=pref.end||fimDe(start,dur);
 const lbl=(id,lista,nome)=>{const x=lista.find(y=>y.id===id);return x?nome(x):''};
 c.openDialog('Nova atividade',`<form id="gx-na" class="gx-na" novalidate>
  <div class="gx-na-periodo"><i class="mdi mdi-calendar-range" aria-hidden="true"></i><span data-periodo></span><button type="button" class="gx-na-link" data-alt>Alterar</button></div>
  <div class="gx-na-datas" hidden><label>Início<input type="date" name="start" value="${e_(start)}"></label><label>Término<input type="date" name="end" value="${e_(end)}"></label><label>Dias úteis<input type="number" name="duration" min="1" step="1" value="${e_(uteis(start,end))}"></label></div>
  <label>Nome da atividade<input name="name" maxlength="200" required placeholder="Ex.: Alvenaria do bloco A" autocomplete="off"></label>
  <label>Lote<input name="lote" role="combobox" aria-autocomplete="list" value="${e_(lbl(st.loc,lots,nomeL))}" placeholder="Digite para buscar o lote" autocomplete="off"></label>
  <div class="gx-na-opc"><div class="gx-na-opc-t">Opcional</div>
  <div class="gx-na-cor"><span>Cor</span><div class="gx-cor-pal">${PALETA.map(cor=>`<button type="button" class="gx-cor-sw" data-cor="${cor}" style="background:${cor}" aria-label="Cor ${cor}"></button>`).join('')}<label class="gx-cor-sw gx-cor-custom" title="Escolher outra cor"><input type="color" name="cor" value="#2563eb" aria-label="Outra cor"><i class="mdi mdi-eyedropper-variant" aria-hidden="true"></i></label></div></div>
  <label>Pacote de trabalho<input name="pacote" role="combobox" aria-autocomplete="list" value="${e_(lbl(st.pkg,pkgs,nomeK))}" placeholder="Digite para buscar o pacote" autocomplete="off"><small class="gx-na-dica" data-dica></small></label>
  <label>Serviço<input name="servico" role="combobox" aria-autocomplete="list" value="${e_(lbl(st.svc,svcs,nomeS))}" placeholder="Digite para buscar o serviço" autocomplete="off"></label></div>
  <details class="gx-na-mais"><summary>Mais opções</summary><div class="gx-na-grid">
   <label>Quantidade<input type="number" name="quantity" step="any" value="${e_(def.quantity??1)}"></label><label>Unidade<input name="unit" value="${e_(def.unit||'un')}" maxlength="20"></label>
   <label class="gx-na-wide">Responsável<input name="responsible" autocomplete="off"></label><label class="gx-na-chk gx-na-wide"><input type="checkbox" name="fixed_start"> Início fixo (não move com as dependências)</label></div></details>
  <div class="form-actions"><button type="button" id="gx-na-cancel">Cancelar</button><button class="primary" id="gx-na-ok">Criar atividade</button></div></form>`);
 const f=document.getElementById('gx-na');if(!f)return;
 const L={lote:[],pacote:[],servico:[]};   // listas atuais de cada campo (a busca é feita sobre elas)
 const acha=(txt,lista,nome)=>{const t=String(txt||'').trim().toLowerCase();if(!t)return '';const x=lista.find(y=>nome(y).toLowerCase()===t)||lista.find(y=>y.name.toLowerCase()===t);return x?x.id:null};
 const periodo=()=>{const a=f.start.value,b=f.end.value,n=parseInt(f.duration.value)||1;f.querySelector('[data-periodo]').innerHTML=`<b>${e_(c.dateFmt(a))}${b&&b!==a?' a '+e_(c.dateFmt(b)):''}</b> · ${n} dia${n===1?'':'s'} út${n===1?'il':'eis'}`};
 const listas=()=>{
  L.lote=lots.map(x=>({id:x.id,t:nomeL(x)}));
  const doLote=st.loc?pacotesDoLote(st.loc):null,filtra=doLote&&doLote.size&&!st.todos,vis=pkgs.filter(k=>!filtra||doLote.has(k.id));
  L.pacote=vis.map(x=>({id:x.id,t:nomeK(x),h:x.group||''}));
  const dica=f.querySelector('[data-dica]');
  dica.innerHTML=!st.loc?'Escolha o lote para ver só os pacotes dele.':doLote.size?(st.todos?`Todos os pacotes · <a href="#" data-todos="0">só os ${doLote.size} do lote</a>`:`${doLote.size} pacote${doLote.size===1?'':'s'} deste lote · <a href="#" data-todos="1">ver todos</a>`):'Lote ainda sem pacotes: mostrando todos.';
  L.servico=svcs.filter(x=>!st.pkg||x.package_id===st.pkg).map(x=>({id:x.id,t:nomeS(x),h:st.pkg?'':(p.packages.find(k=>k.id===x.package_id)?.name||'')}));
 };
 periodo();listas();
 // cor: a do pacote escolhido até a pessoa escolher outra
 let corManual=false;const pintaCor=()=>{const cor=hex(f.cor.value);f.querySelectorAll('.gx-na-cor [data-cor]').forEach(b=>b.classList.toggle('on',b.dataset.cor.toLowerCase()===cor));f.querySelector('.gx-na-cor .gx-cor-custom').style.background=PALETA.some(x=>x.toLowerCase()===cor)?'':cor};
 const corDoPacote=()=>{if(corManual)return;const k=p.packages.find(x=>x.id===(st.pkg||svcPkg[st.svc]));f.cor.value=hex(k?.color)||'#2563eb';pintaCor()};
 f.querySelectorAll('.gx-na-cor [data-cor]').forEach(b=>b.addEventListener('click',()=>{corManual=true;f.cor.value=b.dataset.cor.toLowerCase();pintaCor()}));
 f.cor.addEventListener('input',()=>{corManual=true;pintaCor()});
 corDoPacote();
 // busca ao digitar: lista de sugestões sob o campo (sem acento, qualquer parte do nome); ↑ ↓ Enter para escolher
 const norm=t=>String(t||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
 ['lote','pacote','servico'].forEach(campo=>{const inp=f[campo],box=document.createElement('div');box.className='gx-na-sug';box.setAttribute('role','listbox');box.hidden=true;inp.insertAdjacentElement('afterend',box);inp.parentElement.classList.add('gx-na-cb');
  let idx=0,vis=[];
  const mostra=()=>{const q=norm(inp.value),cheio=L[campo].find(x=>norm(x.t)===q);vis=L[campo].filter(x=>!q||cheio||norm(x.t).includes(q)||norm(x.h).includes(q)).slice(0,12);idx=Math.max(0,vis.findIndex(x=>cheio&&x.id===cheio.id));
   box.innerHTML=vis.length?vis.map((x,i)=>`<div role="option" class="${i===idx?'on':''}" data-i="${i}"><b>${e_(x.t)}</b>${x.h?`<small>${e_(x.h)}</small>`:''}</div>`).join('')+(L[campo].length>vis.length&&!q?`<div class="mais">Digite para buscar entre ${L[campo].length}</div>`:''):`<div class="vazio">Nenhum resultado para “${e_(inp.value)}”</div>`;box.style.top=(inp.offsetTop+inp.offsetHeight+2)+'px';box.hidden=false};
  const escolhe=i=>{const x=vis[i];if(!x)return;inp.value=x.t;box.hidden=true;inp.dispatchEvent(new Event('change',{bubbles:true}))};
  inp.addEventListener('focus',mostra);inp.addEventListener('input',mostra);
  inp.addEventListener('keydown',ev=>{if(box.hidden&&ev.key==='ArrowDown'){mostra();ev.preventDefault();return}if(box.hidden)return;
   if(ev.key==='ArrowDown'||ev.key==='ArrowUp'){ev.preventDefault();idx=(idx+(ev.key==='ArrowDown'?1:-1)+vis.length)%Math.max(1,vis.length);box.querySelectorAll('[data-i]').forEach(o=>o.classList.toggle('on',+o.dataset.i===idx));box.querySelector('.on')?.scrollIntoView({block:'nearest'})}
   else if(ev.key==='Enter'){ev.preventDefault();escolhe(idx)}else if(ev.key==='Escape'){ev.preventDefault();ev.stopPropagation();box.hidden=true}});
  box.addEventListener('pointerdown',ev=>{const o=ev.target.closest('[data-i]');if(!o)return;ev.preventDefault();escolhe(+o.dataset.i)});
  inp.addEventListener('blur',()=>setTimeout(()=>{box.hidden=true;inp.dispatchEvent(new Event('change',{bubbles:true}))},120));
 });
 f.querySelector('[data-dica]').addEventListener('click',ev=>{const a=ev.target.closest('[data-todos]');if(!a)return;ev.preventDefault();st.todos=a.dataset.todos==='1';listas()});
 f.querySelector('[data-alt]').onclick=()=>{const d=f.querySelector('.gx-na-datas');d.hidden=!d.hidden;if(!d.hidden)f.start.focus()};
 f.start.addEventListener('change',()=>{f.end.value=fimDe(f.start.value,Math.max(1,parseInt(f.duration.value)||1));periodo()});
 f.end.addEventListener('change',()=>{if(f.end.value<f.start.value)f.end.value=f.start.value;f.duration.value=uteis(f.start.value,f.end.value);periodo()});
 f.duration.addEventListener('input',()=>{const n=parseInt(f.duration.value);if(n>0){f.end.value=fimDe(f.start.value,n);periodo()}});
 // ao escolher um item, os campos seguintes se ajustam (pacotes do lote, serviços do pacote)
 f.lote.addEventListener('change',()=>{const id=acha(f.lote.value,lots,nomeL)||'';if(id===st.loc)return;st.loc=id;st.todos=false;const doL=st.loc?pacotesDoLote(st.loc):null;
  if(st.pkg&&doL&&doL.size&&!doL.has(st.pkg)){st.pkg='';f.pacote.value='';if(st.svc&&!doL.has(svcPkg[st.svc])){st.svc='';f.servico.value=''}}listas()});
 f.pacote.addEventListener('change',()=>{const id=acha(f.pacote.value,pkgs,nomeK)||'';if(id===st.pkg)return;st.pkg=id;if(st.svc&&st.pkg&&svcPkg[st.svc]!==st.pkg){st.svc='';f.servico.value=''}listas();corDoPacote()});
 f.servico.addEventListener('change',()=>{const id=acha(f.servico.value,svcs,nomeS)||'';if(id===st.svc)return;st.svc=id;if(st.svc&&!st.pkg){st.pkg=svcPkg[st.svc]||'';f.pacote.value=lbl(st.pkg,pkgs,nomeK)}const sv=p.services.find(x=>x.id===st.svc);if(sv?.unit&&f.unit.value===(def.unit||'un'))f.unit.value=sv.unit;listas();corDoPacote()});
 document.getElementById('gx-na-cancel').onclick=()=>document.getElementById('dialog')?.close();
 f.onsubmit=async ev=>{ev.preventDefault();
  for(const [campo,lista,nome,chave,rot] of [['lote',lots,nomeL,'loc','lote'],['pacote',pkgs,nomeK,'pkg','pacote'],['servico',svcs,nomeS,'svc','serviço']]){const id=acha(f[campo].value,lista,nome);
   if(id===null){f[campo].focus();c.toast(`Escolha um ${rot} da lista (digite e selecione).`,true);return}st[chave]=id}
  const nome=f.name.value.trim()||p.services.find(x=>x.id===st.svc)?.name||'';
  if(!nome){f.name.focus();c.toast('Informe o nome da atividade.',true);return}
  const ok=document.getElementById('gx-na-ok');ok.disabled=true;
  const record={...def,name:nome,location_id:st.loc,package_id:st.pkg||svcPkg[st.svc]||'',service_id:st.svc,start:f.start.value,duration:Math.max(1,parseInt(f.duration.value)||1),
   quantity:f.quantity.value===''?def.quantity??1:Number(f.quantity.value),unit:f.unit.value.trim()||'un',responsible:f.responsible.value.trim(),fixed_start:f.fixed_start.checked,progress:0,color:hex(f.cor.value)||'#2563eb'};
  try{const j=await c.mutate('upsert',{collection:'activities',record},'Atividade criada');if(j){document.getElementById('dialog')?.close();sel=null;paint()}}finally{ok.disabled=false}};
 setTimeout(()=>f.name.focus(),30);
}
// "+ Atividade" das barras também usa o formulário simplificado
document.addEventListener('click',e=>{const b=e.target.closest?.('[data-action="dependency"]');if(!b||b.disabled||!core()||!state()?.p)return;e.preventDefault();e.stopImmediatePropagation();novaDependencia(null)},true);
document.addEventListener('click',e=>{const b=e.target.closest?.('[data-action="new_activity"]');if(!b||b.disabled||!core()||!state()?.p)return;e.preventDefault();e.stopImmediatePropagation();novaAtividade({})},true);

/* ---------- 3) mover linha para outro serviço/pacote ---------- */
// Destino aceito: atividade → linha de atividade ou cabeçalho de outro serviço; serviço → serviço ou cabeçalho de outro pacote.
function target(origin,dest){
 const o=rowInfo(origin),t=rowInfo(dest);
 if(!isGantt()||!o.scope||!t.scope||o.scope===t.scope)return null;
 if(o.scope.startsWith('gantt:act:')){
  if(t.scope.startsWith('gantt:act:')){const svc=t.scope.slice(10);return svc&&!svc.startsWith('pkg:')?{kind:'activity',id:o.id,svc,anchor:t.id}:null}
  if(t.scope.startsWith('gantt:svc:')&&t.id.startsWith('service:')){const svc=t.id.slice(8);return svc!==o.scope.slice(10)?{kind:'activity',id:o.id,svc,anchor:null}:null}
  return null;
 }
 if(o.scope.startsWith('gantt:svc:')&&o.id.startsWith('service:')){
  if(t.scope.startsWith('gantt:svc:')&&t.id.startsWith('service:'))return {kind:'service',id:o.id.slice(8),pkg:t.scope.slice(10),anchor:t.id.slice(8)};
  if(t.scope==='gantt:pkg'&&t.id!==o.scope.slice(10))return {kind:'service',id:o.id.slice(8),pkg:t.id,anchor:null};
 }
 return null;
}
function visualOrder(scope,fallback){
 const dom=[...document.querySelectorAll('.schedule-row[data-pv-row]')].filter(r=>r.dataset.pvScope===scope).map(r=>r.dataset.pvRow);
 return dom.length?dom:fallback;
}
function place(scope,id,anchor,after,fallback){
 const prefs=window.ObraUIPrefs;if(!prefs)return;
 const list=visualOrder(scope,fallback).map(x=>x.replace(/^service:/,'')).filter(x=>x!==id);
 const i=anchor?list.indexOf(anchor):-1;
 list.splice(i<0?0:i+(after?1:0),0,id);
 prefs.setOrder(scope,list);core()?.render?.();
}
function allowedToEdit(c,s){
 if(!s?.perms?.plan){c.toast('Seu perfil não permite alterar o cronograma.',true);return false}
 if(s.p?.schedule_locked||document.querySelector('.content-schedule.pv-sched-locked')){c.toast('Cronograma bloqueado. Clique no cadeado da barra do cronograma para habilitar a edição e mover a linha para outro serviço.',true);return false}
 return true;
}
function moveActivity(c,p,m,after,extra){
 const act=p.activities.find(a=>a.id===m.id),svc=p.services.find(x=>x.id===m.svc);if(!act||!svc)return false;
 const from=p.services.find(x=>x.id===act.service_id)?.name||'sem serviço';
 const place_=p.locations.find(l=>l.id===act.location_id)?.name;
 const label=act.name+(place_?' · '+place_:'');
 const pkgFrom=p.packages.find(x=>x.id===(act.package_id||''))?.name,pkgTo=p.packages.find(x=>x.id===svc.package_id)?.name;
 const pkgText=pkgTo&&pkgFrom!==pkgTo?' (pacote "'+pkgTo+'")':'';
 const novoInicio=extra?.start&&extra.start!==act.start?extra.start:null;  // 4.4.94: arraste em diagonal (serviço + data)
 c.confirmDialog('Mover atividade para outro serviço?','"'+label+'" passa do serviço "'+from+'" para "'+svc.name+'"'+pkgText+(novoInicio?' e passa a começar em '+c.dateFmt(novoInicio):'')+'. O cronograma é recalculado pelas dependências, como na edição da atividade. Use Desfazer para reverter.',async()=>{
  const record={...act,service_id:svc.id,package_id:svc.package_id||act.package_id||'',...(novoInicio?{start:novoInicio}:{})};
  const j=await c.mutate('upsert',{collection:'activities',record},'Atividade movida para '+svc.name);
  if(!j)return false;
  const now=c.st().p;place('gantt:act:'+svc.id,act.id,m.anchor,after,now.activities.filter(a=>a.service_id===svc.id).map(a=>a.id));
  return true;
 });
 return true;
}
function moveService(c,p,m,after){
 const svc=p.services.find(x=>x.id===m.id),pkg=p.packages.find(x=>x.id===m.pkg);if(!svc||!pkg||svc.package_id===pkg.id)return false;
 const from=p.packages.find(x=>x.id===svc.package_id)?.name||'sem pacote';
 const count=p.activities.filter(a=>a.service_id===svc.id).length;
 c.confirmDialog('Mover serviço para outro pacote?','"'+svc.name+'" e suas '+count+' atividade(s) passam do pacote "'+from+'" para "'+pkg.name+'". O cronograma é recalculado pelas dependências. Use Desfazer para reverter.',async()=>{
  const j=await c.mutate('upsert',{collection:'services',record:{...svc,package_id:pkg.id}},null);
  if(!j)return false;
  const ids=c.st().p.activities.filter(a=>a.service_id===svc.id&&a.package_id&&a.package_id!==pkg.id).map(a=>a.id);
  if(ids.length&&!await c.mutate('bulk_activities',{ids,patch:{package_id:pkg.id}},null)){c.toast('O serviço mudou de pacote, mas as atividades não foram atualizadas. Use Desfazer para reverter.',true);return true}
  c.toast('Serviço movido para '+pkg.name);
  const now=c.st().p;place('gantt:svc:'+pkg.id,svc.id,m.anchor,after,now.services.filter(x=>x.package_id===pkg.id).map(x=>x.id));
  return true;
 });
 return true;
}
window.GxGantt=Object.freeze({
 semSimulacao:()=>semSim,
 novaAtividade,
 novaDependencia,
 simulacao,
 simulacaoDependencias:true,
 pontosRestauracao,
 canCross:(origin,dest)=>!!target(origin,dest),
 crossMove:(origin,dest,after,extra)=>{
  const m=target(origin,dest);if(!m)return false;
  const c=core(),s=state();if(!c||!s?.p)return false;
  if(!allowedToEdit(c,s))return true;
  return m.kind==='activity'?moveActivity(c,s.p,m,after,extra):moveService(c,s.p,m,after);
 }
});

const start=()=>{new MutationObserver(schedule).observe(document.body,{childList:true,subtree:true});sync()};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();
