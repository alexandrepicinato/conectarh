import { r as React, u as usePrazObra, c as api, m as makeCalendar, useNavigationV204 } from './index-v205.js';
const h = React.createElement;
import {day, iso, zoomAnchor, hitActivities, resimulate, LABEL_WIDTH, ROW_HEIGHT, HEADER_HEIGHT, pointerPeriod, viewportRows, centerDayScroll, calendarBands, barTextColor} from './cronograma-engine-v205.js';
const dateLabel = value => value ? value.slice(8, 10) + '/' + value.slice(5, 7) + '/' + value.slice(0, 4) : '—';
const localToday = () => { const d = new Date(); return [d.getFullYear(), String(d.getMonth()+1).padStart(2,'0'), String(d.getDate()).padStart(2,'0')].join('-'); };
const textInput = (label, props) => h('label', {className:'pg-field'}, h('span', null, label), h('input', props));

export default function Cronograma() {
  const {bundle, projectId, podeEditar, save, remove, reloadBundle, confirm, toast, cal} = usePrazObra();
  const [query, setQuery] = React.useState('');
  const [scale, setScale] = React.useState(12);
  const [offset, setOffset] = React.useState(0);
  const [order,setOrder]=React.useState('lotes');
  const [viewport,setViewport]=React.useState({top:0,left:0,height:600});
  const [hover,setHover]=React.useState(null);
  const [suggest,setSuggest]=React.useState(false);
  const [suggestIndex,setSuggestIndex]=React.useState(-1);
  const [draft, setDraft] = React.useState(null);
  const [busy, setBusy] = React.useState(false);
  const fullscreen = true;
  const navigation=useNavigationV204();
  const [selected, setSelected] = React.useState([]);
  const [mode, setMode] = React.useState('period');
  const [period, setPeriod] = React.useState(null);
  const [canvasWidth, setCanvasWidth] = React.useState(0);
  const [todayDate, setTodayDate] = React.useState(localToday());
  const [showNames, setShowNames] = React.useState(false);
  const labelWidth = showNames ? LABEL_WIDTH : 56;
  const [marquee, setMarquee] = React.useState(null);
  const [lotFilter, setLotFilter] = React.useState('');
  const [lotPage, setLotPage] = React.useState(0);
  const [sim, setSim] = React.useState(null);
  const [proposal, setProposal] = React.useState(null);
  const scrollRef = React.useRef(null), gridRef = React.useRef(null), pointer = React.useRef(null), gesture = React.useRef(null), pendingScroll = React.useRef(null), zoomState = React.useRef(null), suppressDouble = React.useRef(0);
  const focusRef = React.useRef(null), initialCenter=React.useRef(null), scrollFrame=React.useRef(null), hoverTimer=React.useRef(null), hoverSuspend=React.useRef(0);
  React.useEffect(()=>{focusRef.current?.focus({preventScroll:true});},[]);
  React.useEffect(()=>{const timer=window.setInterval(()=>setTodayDate(localToday()),60000);return ()=>window.clearInterval(timer);},[]);
  React.useLayoutEffect(()=>{
    if(!fullscreen)return;
    const previous=document.body.style.overflow;document.body.style.overflow='hidden';
    document.body.classList.add('prazobra-gantt-workspace');
    return ()=>{document.body.style.overflow=previous;document.body.classList.remove('prazobra-gantt-workspace');};
  },[fullscreen]);
  React.useLayoutEffect(()=>{
    const el=scrollRef.current;if(!el)return;
    const measure=()=>{setCanvasWidth(el.clientWidth);setViewport(v=>v.height!==el.clientHeight?{...v,height:el.clientHeight}:v);};
    measure();window.addEventListener('resize',measure);
    const observer=typeof ResizeObserver!=='undefined'?new ResizeObserver(measure):null;observer?.observe(el);
    return ()=>{observer?.disconnect();window.removeEventListener('resize',measure);};
  },[fullscreen]);
  React.useLayoutEffect(()=>{
    const el=scrollRef.current;
    if(pendingScroll.current!==null&&el){el.scrollLeft=pendingScroll.current;pendingScroll.current=null;setViewport(v=>({...v,left:el.scrollLeft,top:el.scrollTop}));}
  },[scale,canvasWidth,showNames,offset]);
  React.useEffect(()=>{if(draft||sim)(focusRef.current?.querySelector('#pg-activity-name')||focusRef.current?.querySelector('[role=dialog] input,[role=dialog] select'))?.focus();},[!!draft,!!sim]);
  const lots = bundle?.lotes || [], packages = bundle?.pacotes || [], activities = bundle?.atividades || [];
  const lotMap = React.useMemo(()=>new Map(lots.map(x=>[Number(x.id), x])), [lots]);
  const packageMap = React.useMemo(()=>new Map(packages.map(x=>[Number(x.id), x])), [packages]);
  React.useLayoutEffect(()=>{setOffset(0); setDraft(null); setQuery(''); initialCenter.current=null;setSelected([]);setLotFilter('');setLotPage(0);setSim(null);setProposal(null);setPeriod(null);zoomState.current=null;if(scrollRef.current)scrollRef.current.scrollLeft=0;}, [projectId]);
  const titleOf = a => a?.nome?.trim() || packageMap.get(Number(a?.pacote_id))?.nome || 'Atividade sem nome';
  const nameOf = a => (lotMap.get(Number(a.lote_id))?.nome || 'Lote') + ' · ' + titleOf(a);
  const filtered = React.useMemo(()=>activities.filter(a=>(!lotFilter||Number(a.lote_id)===Number(lotFilter))&&(nameOf(a)+' '+(packageMap.get(Number(a.pacote_id))?.nome||'')).toLocaleLowerCase('pt-BR').includes(query.toLocaleLowerCase('pt-BR'))).sort((a,b)=>{
    if(order==='lotes'){const la=lotMap.get(Number(a.lote_id)),lb=lotMap.get(Number(b.lote_id));const group=(Number(la?.posicao)||0)-(Number(lb?.posicao)||0)||Number(a.lote_id)-Number(b.lote_id);if(group)return group;}
    return (a.inicio||'').localeCompare(b.inicio||'')||Number(a.id)-Number(b.id);
  }),[activities,lots,packages,query,lotFilter,order]);
  const dated=activities.filter(a=>Number.isFinite(day(a.inicio))&&Number.isFinite(day(a.fim)));
  const today=day(todayDate);
  const first=dated.length?dated.reduce((m,a)=>Math.min(m,day(a.inicio)),Infinity):today;
  const last=dated.length?dated.reduce((m,a)=>Math.max(m,day(a.fim)),-Infinity):today+60;
  const baseStart=Math.min(first-3,today-366),baseEnd=Math.max(last+4,today+366);
  const start=baseStart+offset,days=Math.max(30,baseEnd-baseStart+1,Math.ceil(Math.max(0,canvasWidth-labelWidth)/scale));
  const width=days*scale,visible=filtered,windowRows=viewportRows(filtered.length,viewport.top,viewport.height),renderRows=filtered.slice(windowRows.first,windowRows.last);
  const calendar=React.useMemo(()=>calendarBands(start,days),[start,days]);
  function centerDate(target){
    const el=scrollRef.current;if(!el?.clientWidth)return;
    const desiredStart=Math.min(baseStart,target-Math.ceil(Math.max(0,el.clientWidth-labelWidth)/(2*scale))-7),nextOffset=desiredStart-baseStart;
    const targetScroll=centerDayScroll(target,desiredStart,scale,el.clientWidth,labelWidth);
    hideHover();setOffset(nextOffset);
    if(nextOffset===offset){el.scrollLeft=targetScroll;setViewport(v=>({...v,left:el.scrollLeft,top:el.scrollTop}));}
    else pendingScroll.current=targetScroll;
  }
  const showStart=()=>{setOffset(0);pendingScroll.current=Math.max(0,(first-baseStart-3)*scale);if(offset===0&&scrollRef.current){scrollRef.current.scrollLeft=pendingScroll.current;pendingScroll.current=null;setViewport(v=>({...v,left:scrollRef.current.scrollLeft}));}};
  React.useLayoutEffect(()=>{if(canvasWidth>0&&initialCenter.current!==projectId){initialCenter.current=projectId;centerDate(today);}},[projectId,canvasWidth]);
  const suggestions=packages.filter(p=>(p.nome||'').toLocaleLowerCase('pt-BR').includes((draft?.nome||'').toLocaleLowerCase('pt-BR'))).slice(0,8);
  function choosePackage(p){setDraft(a=>({...a,nome:p.nome,pacote_id:p.id}));setSuggest(false);setSuggestIndex(-1);}
  function hideHover(){if(hoverTimer.current!==null)window.clearTimeout(hoverTimer.current);hoverTimer.current=null;setHover(null);}
  function scheduleHide(){if(hoverTimer.current!==null)window.clearTimeout(hoverTimer.current);hoverTimer.current=window.setTimeout(()=>{hoverTimer.current=null;setHover(null);},180);}
  function showDetails(a,event){
    if(draft||sim||gesture.current||event.pointerType==='touch'||Date.now()<hoverSuspend.current)return;
    if(hoverTimer.current!==null)window.clearTimeout(hoverTimer.current);hoverTimer.current=null;
    const r=event.currentTarget.getBoundingClientRect(),w=Math.min(320,(window.innerWidth||1200)-24),height=Math.min(410,(window.innerHeight||800)*.8);
    setHover({a,left:Math.max(12,Math.min(r.left,(window.innerWidth||1200)-w-12)),top:r.bottom+height<(window.innerHeight||800)?r.bottom+8:Math.max(12,r.top-height-8),width:w});
  }
  React.useEffect(()=>{if(draft||sim)hideHover();},[!!draft,!!sim]);
  React.useEffect(()=>()=>{if(hoverTimer.current!==null)window.clearTimeout(hoverTimer.current);if(scrollFrame.current!==null)window.cancelAnimationFrame(scrollFrame.current);},[]);
  function handleScroll(event){
    const el=event.currentTarget;hoverSuspend.current=Date.now()+180;hideHover();
    if(scrollFrame.current!==null)return;
    scrollFrame.current=window.requestAnimationFrame(()=>{scrollFrame.current=null;setViewport({top:el.scrollTop,left:el.scrollLeft,height:el.clientHeight});});
  }
  const put = (key,value) => setDraft(x=>({...x,[key]:value}));
  const edit = (a, defaults={}) => {if(!podeEditar||busy)return;setSuggest(false);setSuggestIndex(-1);hideHover();setDraft(a ? {...a,nome:titleOf(a)} : {projeto_id:projectId,lote_id:lotFilter||lots[0]?.id||'',nome:'',pacote_id:null,inicio:localToday(),fim:localToday(),duracao:1,linha:1,perc_realizado:0,observacao:'',...defaults});};
  async function persist(event) {
    event.preventDefault();
    if (!draft.lote_id || !draft.nome?.trim()) { toast('Selecione o lote e digite o nome da atividade. O pacote é opcional.','erro'); return; }
    if (!Number.isFinite(day(draft.inicio)) || !Number.isFinite(day(draft.fim)) || draft.fim < draft.inicio || day(draft.fim)-day(draft.inicio)>3660) { toast('Confira as datas da atividade (máximo de 10 anos).','erro'); return; }
    setBusy(true);
    try {
      await save('atividades', {...draft,projeto_id:projectId,lote_id:Number(draft.lote_id),nome:draft.nome.trim(),pacote_id:draft.pacote_id?Number(draft.pacote_id):null,duracao:Math.max(1,cal.workdaysBetween(draft.inicio,draft.fim)),linha:Number(draft.linha)||1,perc_realizado:Number(draft.perc_realizado)||0});
      setDraft(null);setPeriod(null);focusRef.current?.focus({preventScroll:true}); toast('Atividade salva.','ok');
    } catch {} finally { setBusy(false); }
  }
  async function erase(a) {
    if (!await confirm('Excluir atividade', 'Excluir '+nameOf(a)+' e seus vínculos? Os itens de medição desta atividade também serão removidos.', {perigo:true,ok:'EXCLUIR'})) return;
    setBusy(true);
    try { await remove('atividades',a.id); await reloadBundle(); setDraft(null); toast('Atividade excluída.','ok'); } catch {} finally {setBusy(false);}
  }
  async function addCatalog(table) {
    const label = table==='lotes'?'lote':'pacote';
    const name = window.prompt('Nome do novo '+label+':');
    if (!name?.trim()) return;
    setBusy(true);
    try {
      const created = await save(table,{projeto_id:projectId,nome:name.trim(),posicao:table==='lotes'?lots.length:packages.length,...(table==='pacotes'?{cor:'#1565C0'}:{})});
      if(table==='pacotes')choosePackage(created);else put('lote_id',created.id);
    } catch {} finally {setBusy(false);}
  }
  function zoom(next) {
    const old=zoomState.current?.scale??scale;
    const value=Math.max(2,Math.min(64,Math.round(next*10)/10));
    const el=scrollRef.current;
    const x=Math.max(labelWidth,Math.min((el?.clientWidth||canvasWidth)-1,pointer.current??(labelWidth+Math.max(0,(el?.clientWidth||canvasWidth)-labelWidth)/2)));
    // Apply against the latest requested scale, including rapid consecutive clicks.
    if(el){const previous=pendingScroll.current??el.scrollLeft;pendingScroll.current=zoomAnchor(previous,x,old,value,labelWidth);}
    zoomState.current={scale:value};setScale(value);
  }
  const currentScale=()=>zoomState.current?.scale??scale;
  const coordinates = event => {const r=gridRef.current.getBoundingClientRect();return {x:event.clientX-r.left,y:event.clientY-r.top};};
  const defaultsFor = p => {const row=visible[p.rowIndex];return {inicio:p.inicio,fim:p.fim,lote_id:row?.lote_id||lotFilter||lots[0]?.id||'',nome:'',pacote_id:null};};
  function beginSelection(event) {
    if(event.button!==0||busy||draft||sim||event.target.closest('.pg-left'))return;
    focusRef.current?.focus({preventScroll:true});hideHover();
    const point=coordinates(event),bar=event.target.closest('[data-activity]');
    const a=bar&&activities.find(a=>Number(a.id)===Number(bar.dataset.activity));
    const kind=a&&event.altKey&&podeEditar?'move':!a&&mode==='period'&&podeEditar&&!event.shiftKey&&!event.ctrlKey&&!event.metaKey?'period':'select';
    setMarquee(null);if(kind==='period')setPeriod(null);
    gesture.current={...point,clientX:event.clientX,pointerId:event.pointerId,kind,a,base:event.ctrlKey||event.metaKey?selected:[],bar:a,moved:false};
    event.currentTarget.setPointerCapture(event.pointerId);
  }
  function moveSelection(event) {
    const el=scrollRef.current;if(el)pointer.current=event.clientX-el.getBoundingClientRect().left;
    const g=gesture.current;if(!g)return;
    const point=coordinates(event);if(!g.moved&&Math.hypot(point.x-g.x,point.y-g.y)<4)return;
    g.moved=true;event.preventDefault();
    if(!event.currentTarget.hasPointerCapture(event.pointerId))event.currentTarget.setPointerCapture(event.pointerId);
    if(g.kind==='move')return;
    if(g.kind==='period'){setPeriod(pointerPeriod(g,point,start,scale,labelWidth,days));return;}
    const rect={left:Math.min(g.x,point.x),right:Math.max(g.x,point.x),top:Math.min(g.y,point.y),bottom:Math.max(g.y,point.y)};
    setMarquee(rect);setSelected([...new Set([...g.base,...hitActivities(rect,visible,start,scale,labelWidth)])]);
  }
  async function endSelection(event) {
    const g=gesture.current;if(!g)return;gesture.current=null;setMarquee(null);
    if(event.currentTarget.hasPointerCapture(event.pointerId))event.currentTarget.releasePointerCapture(event.pointerId);
    if(!g.moved){if(g.bar)setSelected(g.base.includes(Number(g.bar.id))?g.base.filter(id=>id!==Number(g.bar.id)):[...g.base,Number(g.bar.id)]);else{setSelected(g.base);setPeriod(pointerPeriod(g,g,start,scale,labelWidth,days));}return;}
    suppressDouble.current=Date.now()+250;
    if(g.kind==='period'){const p=pointerPeriod(g,coordinates(event),start,scale,labelWidth,days);setPeriod(p);edit(null,defaultsFor(p));return;}
    if(g.kind!=='move')return;
    const delta=Math.round((event.clientX-g.clientX)/scale);if(!delta)return;
    const inicio=cal.nextWorkday(iso(day(g.a.inicio)+delta)),fim=cal.endFrom(inicio,Math.max(1,Number(g.a.duracao)||1));
    setBusy(true);try{await save('atividades',{id:g.a.id,projeto_id:projectId,inicio,fim});toast('Datas atualizadas.','ok');}catch{}finally{setBusy(false);}
  }
  function createAt(event) {
    if(!podeEditar||busy||draft||sim||Date.now()<suppressDouble.current||event.target.closest('.pg-left'))return;
    const point=coordinates(event);if(point.x<labelWidth)return;
    const p=pointerPeriod(point,point,start,scale,labelWidth,days);setPeriod(p);edit(null,defaultsFor(p));
  }
  function cancelInteraction(){const active=gesture.current,el=scrollRef.current;if(active&&el?.hasPointerCapture?.(active.pointerId))el.releasePointerCapture(active.pointerId);gesture.current=null;setMarquee(null);setPeriod(null);}
  // Window listener works after clicking the menu, toolbar or an empty portion of the chart.
  React.useEffect(()=>{
    const onKey = e => {
      if(e.defaultPrevented||e.isComposing)return;
      const typing=e.target?.closest?.('input,select,textarea,[contenteditable=true]');
      if(e.key==='Escape'){
        if(busy)return;
        if(hover){hideHover();e.preventDefault();return;}
        if(draft){setDraft(null);setPeriod(null);}else if(sim){setSim(null);setProposal(null);}else{cancelInteraction();setSelected([]);}
        e.preventDefault();return;
      }
      if(draft||sim){
        if(draft&&(e.ctrlKey||e.metaKey)&&(e.key.toLowerCase()==='s'||e.key==='Enter')){e.preventDefault();focusRef.current?.querySelector('form')?.requestSubmit();}
        return;
      }
      if(typing||busy||e.ctrlKey||e.metaKey||e.altKey||document.querySelector('.overlay:not(.pg-overlay)'))return;
      if(e.key==='+'||e.key==='='||e.code==='NumpadAdd'){e.preventDefault();zoom(currentScale()*1.25);}
      else if(e.key==='-'||e.code==='NumpadSubtract'){e.preventDefault();zoom(currentScale()/1.25);}
      else if(e.key.toLowerCase()==='n'||e.key==='Insert'){if(podeEditar){e.preventDefault();edit(null,period?defaultsFor(period):{});}}
      else if(e.key==='Enter'&&podeEditar){if(period){e.preventDefault();edit(null,defaultsFor(period));}else if(selected.length===1){e.preventDefault();edit(activities.find(a=>Number(a.id)===selected[0]));}}
      else if(e.key==='Delete'&&podeEditar&&selected.length===1){e.preventDefault();const a=activities.find(a=>Number(a.id)===selected[0]);if(a)erase(a);}
      else if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();setOffset(x=>x+(e.key==='ArrowLeft'?-1:1)*(e.shiftKey?30:7));}
      else if(e.key==='Home'){e.preventDefault();showStart();}
      else if(e.key.toLowerCase()==='t'){e.preventDefault();centerDate(today);}
    };
    window.addEventListener('keydown',onKey);return ()=>window.removeEventListener('keydown',onKey);
  });
  function openSimulation(){const pending=activities.filter(a=>!Number(a.bloqueada)&&!Number(a.perc_realizado)&&!a.real_inicio&&!a.real_fim&&(!selected.length||selected.includes(Number(a.id))));setSim({inicio:pending.length?iso(Math.min(...pending.map(a=>day(a.inicio)))):iso(first),scope:selected.length?'selected':'all'});setProposal(null);}
  async function previewSimulation(event){
    event.preventDefault();setProposal(null);setBusy(true);
    try{
      const fresh=await api('dados/projeto',{query:{id:projectId}});
      const result=resimulate(fresh.atividades,fresh.dependencias||[],sim.inicio,makeCalendar(fresh.calendario),sim.scope==='selected'?selected:[]);
      setProposal({...result,revision:fresh.cronograma_revisao});
    }catch(e){toast(e.message,'erro');}finally{setBusy(false);}
  }
  async function applySimulation(){
    if(!proposal?.changes.length||busy)return;
    setBusy(true);
    try{await api('dados/ressimular',{body:{projeto_id:projectId,revisao:proposal.revision,alteracoes:proposal.changes.map(({id,inicio,fim})=>({id,inicio,fim}))}});setSim(null);setProposal(null);await reloadBundle();toast('Ressimulação aplicada. Histórico e medições preservados.','ok');}
    catch(e){setProposal(null);toast(e.message,'erro');await reloadBundle();}
    finally{setBusy(false);}
  }
  const step=scale>=20?1:scale>=10?7:30;
  const ticks=[],fromDay=Math.max(0,Math.floor(viewport.left/scale)-2),toDay=Math.min(days,Math.ceil((viewport.left+Math.max(1,canvasWidth-labelWidth))/scale)+2);
  for(let i=fromDay;i<toDay;i++){const d=new Date((start+i)*86400000),weekend=[0,6].includes(d.getUTCDay());ticks.push(h('span',{key:i,className:'pg-day'+(weekend?' pg-weekend':''),style:{left:i*scale,width:scale},title:dateLabel(iso(start+i))},scale>=10?String(d.getUTCDate()):null));}
  const bands=(items,kind)=>items.filter(x=>(x.offset+x.length)*scale>=viewport.left&&x.offset*scale<=viewport.left+canvasWidth).map(x=>h('span',{key:x.offset,className:'pg-band '+kind,style:{left:x.offset*scale,width:x.length*scale}},x.label));
  const todayLeft = (today-start)*scale;
  const button = (label,onClick,extra={})=>h('button',{type:'button',className:'btn',onClick,disabled:busy,...extra},label);
  const content = h('div',{className:'page pg-page'+(fullscreen?' pg-fullscreen':''),ref:focusRef,style:{'--pg-label-width':labelWidth+'px'},'data-prazobra-version':'2.0.5',tabIndex:0},
    h('style',null,styles),
    h('div',{className:'pg-title'},h('div',{className:'pg-heading'},button(navigation.collapsed?'Mostrar menu':'Recolher menu',navigation.toggle,{'aria-controls':'workspace-menu','aria-expanded':!navigation.collapsed,className:'btn pg-nav-toggle'}),h('div',null,h('h1',null,'Cronograma · Gantt'),h('p',null,bundle.projeto.nome+' · '+activities.length+' demandas · v2.0.5'))),
      h('div',{className:'pg-actions'},podeEditar&&button('+ Nova demanda',()=>edit(null),{className:'btn btn-primary'}),
        button('Voltar aos projetos',()=>{window.location.hash='/app/projetos';}))),
    h('div',{className:'pg-tools'},h('input',{'aria-label':'Buscar atividade',placeholder:'Buscar lote ou pacote…',value:query,onChange:e=>{setQuery(e.target.value);if(scrollRef.current)scrollRef.current.scrollTop=0;setViewport(v=>({...v,top:0}));}}),
      button(showNames?'Recolher nomes':'Mostrar nomes',()=>setShowNames(x=>!x),{'aria-expanded':showNames}),
      button('−',()=>zoom(currentScale()/1.25),{'aria-label':'Diminuir zoom',disabled:busy||scale<=2}),
      h('span',{className:'pg-scale'},Math.round(scale/12*100)+'%'),button('+',()=>zoom(currentScale()*1.25),{'aria-label':'Aumentar zoom',disabled:busy||scale>=64}),
      h('label',null,'Escala ',h('select',{value:[26,12,5].includes(scale)?scale:'custom',onChange:e=>zoom(Number(e.target.value))},h('option',{value:'custom',disabled:true},'Personalizada'),h('option',{value:26},'Dias'),h('option',{value:12},'Semanas'),h('option',{value:5},'Meses'))),
      button('←',()=>setOffset(x=>x-90),{'aria-label':'Período anterior'}),button('Hoje',()=>centerDate(today)),button('→',()=>setOffset(x=>x+90),{'aria-label':'Próximo período'}),button('Início',showStart),
      h('label',null,'Organizar ',h('select',{value:order,onChange:e=>{setOrder(e.target.value);if(scrollRef.current)scrollRef.current.scrollTop=0;setViewport(v=>({...v,top:0}));}},h('option',{value:'lotes'},'Por lote'),h('option',{value:'datas'},'Por data'))),
      podeEditar&&button(mode==='period'?'Arrastar: criar período':'Arrastar: selecionar atividades',()=>{setMode(x=>x==='period'?'select':'period');cancelInteraction();},{'aria-pressed':mode==='select'}),
      podeEditar&&button('Ressimular',openSimulation,{disabled:busy||!activities.length}),
      h('span',{className:'small','aria-live':'polite'},selected.length+' selecionada(s)'),selected.length>0&&button('Limpar seleção',()=>setSelected([]))),
    h('p',{className:'pg-help'},'Arraste um espaço vazio para escolher o período e criar atividade. Duplo clique cria no dia apontado. Shift + arrastar seleciona barras. + / −: zoom no mouse; N: nova; Enter: abrir; Esc: cancelar.'),
    h('div',{className:'pg-canvas'},
      h('details',{className:'pg-lots'},h('summary',null,'Lotes'+(lotFilter?' •':'')),
        h('div',{className:'pg-lot-menu'},button('Todos os lotes',()=>{setLotFilter('');if(scrollRef.current)scrollRef.current.scrollTop=0;setViewport(v=>({...v,top:0}));}),
          lots.slice(lotPage*10,lotPage*10+10).map(l=>button(l.nome,()=>{setLotFilter(String(l.id));if(scrollRef.current)scrollRef.current.scrollTop=0;setViewport(v=>({...v,top:0}));},{key:l.id,'aria-pressed':Number(lotFilter)===Number(l.id)})),
          lots.length>10&&h('div',{className:'pg-actions'},button('‹',()=>setLotPage(p=>Math.max(0,p-1)),{disabled:lotPage===0}),h('span',null,(lotPage+1)+' / '+Math.ceil(lots.length/10)),button('›',()=>setLotPage(p=>Math.min(Math.ceil(lots.length/10)-1,p+1)),{disabled:(lotPage+1)*10>=lots.length})))),
      h('div',{className:'pg-scroll',ref:scrollRef,'aria-busy':busy,onPointerDown:beginSelection,onPointerMove:moveSelection,onPointerUp:endSelection,onPointerCancel:cancelInteraction,onDoubleClick:createAt,onScroll:handleScroll},
        h('div',{className:'pg-grid',ref:gridRef,'data-start':iso(start),style:{width:labelWidth+width,height:HEADER_HEIGHT+filtered.length*ROW_HEIGHT}},
          todayLeft>=0&&todayLeft<width&&h('div',{className:'pg-current-day','aria-label':'Dia atual '+dateLabel(todayDate),style:{left:labelWidth+todayLeft,width:scale}}),
          h('div',{className:'pg-row pg-head'},h('div',{className:'pg-left'},showNames?'Lote / atividade':'Lote'),h('div',{className:'pg-time',style:{width}},bands(calendar.months,'pg-month'),bands(calendar.weeks,'pg-week'),ticks,todayLeft>=0&&todayLeft<width&&h('div',{className:'pg-today-head',style:{left:todayLeft,width:scale},title:'Hoje · '+dateLabel(todayDate)},scale>=20?'Hoje':null))),
          renderRows.map((a,localIndex)=>{
            const rowIndex=windowRows.first+localIndex;
            const left=(day(a.inicio)-start)*scale,barWidth=Math.max(scale,(day(a.fim)-day(a.inicio)+1)*scale);
            const color=packageMap.get(Number(a.pacote_id))?.cor||'#2563eb',textOffset=Math.max(0,viewport.left-left),contentWidth=Math.max(0,Math.min(barWidth-textOffset,Math.max(1,canvasWidth-labelWidth)));
            const groupStart=rowIndex===0||Number(filtered[rowIndex-1]?.lote_id)!==Number(a.lote_id);
            return h('div',{key:a.id,className:'pg-row'+(groupStart?' pg-group-start':'')+(selected.includes(Number(a.id))?' pg-selected':''),'data-row-index':rowIndex,style:{position:'absolute',top:HEADER_HEIGHT+rowIndex*ROW_HEIGHT,left:0}},
              h('div',{className:'pg-left'},h('div',{className:'pg-label',title:nameOf(a)+' · '+dateLabel(a.inicio)+' – '+dateLabel(a.fim)},h('strong',null,showNames?(lotMap.get(Number(a.lote_id))?.nome||'Lote'):'L'+(lots.findIndex(l=>Number(l.id)===Number(a.lote_id))+1)),h('small',null,showNames?titleOf(a):(a.pacote_id?'P'+(packages.findIndex(p=>Number(p.id)===Number(a.pacote_id))+1):'Avulsa'))),
                podeEditar&&button('✎',()=>edit(a),{className:'btn btn-text','aria-label':'Editar atividade '+a.id})),
              h('div',{className:'pg-time pg-track',style:{width,backgroundSize:scale*step+'px 100%'}},
                todayLeft>=0&&todayLeft<=width&&h('i',{className:'pg-today',style:{left:todayLeft}}),
                Number.isFinite(left)&&Number.isFinite(barWidth)&&h('button',{type:'button','data-activity':a.id,className:'pg-bar',style:{left,width:barWidth,background:color,color:barTextColor(color)},onPointerEnter:e=>showDetails(a,e),onPointerLeave:scheduleHide,onFocus:e=>showDetails(a,e),onBlur:e=>{if(!e.relatedTarget?.closest?.('.pg-hover-card'))scheduleHide();},'aria-describedby':hover?.a.id===a.id?'pg-hover-card':undefined,'aria-label':'Atividade '+a.id,'aria-pressed':selected.includes(Number(a.id)),disabled:busy,
                  onDoubleClick:e=>{e.stopPropagation();createAt(e);},onKeyDown:e=>{if(e.key==='Enter'&&podeEditar){e.stopPropagation();edit(a);}}},
                  h('span',{className:'pg-progress',style:{width:Math.max(0,Math.min(100,Number(a.perc_realizado)||0))+'%'}}),h('span',{className:'pg-bar-content',style:{left:textOffset,width:contentWidth}},h('span',{className:'pg-bar-name'},titleOf(a)),barWidth>=45&&h('span',{className:'pg-bar-percent'},Number(a.perc_realizado||0).toFixed(0)+'%'))),barWidth<90&&h('span',{className:'pg-bar-outside',style:{left:left+barWidth+5,maxWidth:Math.max(0,Math.min(260,width-left-barWidth-8))}},titleOf(a))));
          }),
          period&&h('div',{className:'pg-period',style:{left:period.left,top:period.top,width:period.width,height:ROW_HEIGHT}},h('span',null,dateLabel(period.inicio)+' → '+dateLabel(period.fim))),
          marquee&&h('div',{className:'pg-marquee',style:{left:marquee.left,top:marquee.top,width:marquee.right-marquee.left,height:marquee.bottom-marquee.top}})))),
    !filtered.length&&h('div',{className:'pg-empty'},query||lotFilter?'Nenhuma demanda corresponde ao filtro.':'Duplo clique na área do cronograma ou use + Nova demanda para começar.'),
    h('div',{className:'pg-status','aria-live':'polite'},filtered.length+' de '+activities.length+' atividades disponíveis · rolagem contínua'),
    hover&&!draft&&!sim&&h('div',{id:'pg-hover-card',className:'pg-hover-card',role:'dialog','aria-label':'Detalhes da atividade',style:{left:hover.left,top:hover.top,width:hover.width},onPointerEnter:()=>{if(hoverTimer.current!==null)window.clearTimeout(hoverTimer.current);},onPointerLeave:scheduleHide},
      h('h3',null,titleOf(hover.a)),h('p',{className:'pg-card-lot'},lotMap.get(Number(hover.a.lote_id))?.nome||'Lote'),
      h('dl',null,h('dt',null,'Pacote'),h('dd',null,packageMap.get(Number(hover.a.pacote_id))?.nome||'Sem pacote · atividade avulsa'),h('dt',null,'Período'),h('dd',null,dateLabel(hover.a.inicio)+' → '+dateLabel(hover.a.fim)),h('dt',null,'Duração'),h('dd',null,Number(hover.a.duracao||1)+' dias úteis'),h('dt',null,'Avanço'),h('dd',null,Number(hover.a.perc_realizado||0).toFixed(1)+'%')),
      h('div',{className:'pg-card-progress'},h('i',{style:{width:Math.max(0,Math.min(100,Number(hover.a.perc_realizado||0)))+'%'}})),
      hover.a.observacao&&h('p',{className:'pg-card-notes'},hover.a.observacao),
      h('div',{className:'pg-actions'},podeEditar&&button('Editar atividade',()=>edit(hover.a),{className:'btn btn-primary'}),button('Fechar',hideHover))),
    sim&&h('div',{className:'overlay pg-overlay'},h('form',{className:'dialog pg-dialog pg-simulation',role:'dialog','aria-modal':true,'aria-labelledby':'pg-sim-title',onSubmit:previewSimulation,onKeyDown:e=>{if(e.key==='Escape'&&!busy){e.stopPropagation();setSim(null);}}},
      h('h2',{id:'pg-sim-title'},'Ressimular cronograma'),
      h('p',null,'Reposiciona as demandas pendentes a partir da nova data, mantendo os intervalos originais e ajustando os vínculos de precedência pelo calendário útil da obra.'),
      h('p',null,'Demandas iniciadas, concluídas ou bloqueadas permanecem nas datas atuais. Durações, avanço, medições, linha de base e vínculos serão preservados.'),
      textInput('Novo início das demandas pendentes',{type:'date',required:true,disabled:busy,value:sim.inicio,onChange:e=>{setSim({...sim,inicio:e.target.value});setProposal(null);}}),
      h('label',{className:'pg-field'},'Escopo',h('select',{disabled:busy,value:sim.scope,onChange:e=>{setSim({...sim,scope:e.target.value});setProposal(null);}},h('option',{value:'all'},'Toda a obra'),selected.length>0&&h('option',{value:'selected'},'Somente '+selected.length+' selecionada(s)'))),
      proposal&&h('div',{'aria-live':'polite'},h('h3',null,proposal.changes.length+' demanda(s) terão novas datas'),
        h('p',null,'Término da obra: '+dateLabel(proposal.oldEnd)+' → '+dateLabel(proposal.newEnd)+'. '+proposal.fixedCount+' demanda(s) iniciada(s) ou bloqueada(s) preservada(s).'),
        proposal.changes.length>0&&h('div',{className:'pg-preview'},h('table',null,h('thead',null,h('tr',null,['Demanda','Antes','Depois'].map(x=>h('th',{key:x},x)))),h('tbody',null,proposal.changes.map(a=>h('tr',{key:a.id},h('td',null,nameOf(a.antes)),h('td',null,dateLabel(a.antes.inicio)+' – '+dateLabel(a.antes.fim)),h('td',null,dateLabel(a.inicio)+' – '+dateLabel(a.fim)))))))),
      h('div',{className:'pg-footer'},button('Cancelar',()=>{setSim(null);setProposal(null);}),h('button',{type:'submit',className:'btn',disabled:busy},'Prévia das mudanças'),proposal?.changes.length>0&&button('Confirmar ressimulação',applySimulation,{className:'btn btn-primary'})))),
    draft&&h('div',{className:'overlay pg-overlay',onKeyDown:e=>{if(e.key==='Escape'&&!busy){e.stopPropagation();setDraft(null);setPeriod(null);}}},h('form',{className:'dialog pg-dialog',onSubmit:persist,role:'dialog','aria-modal':true,'aria-labelledby':'pg-dialog-title'},
      h('h2',{id:'pg-dialog-title'},draft.id?'Editar demanda':'Nova demanda'),
      h('div',{className:'pg-fields'},
        h('label',{className:'pg-field'},'Lote',h('select',{value:draft.lote_id,required:true,onChange:e=>put('lote_id',e.target.value)},h('option',{value:''},'Selecione'),lots.map(x=>h('option',{key:x.id,value:x.id},x.nome)))),
        h('div',{className:'pg-field pg-combobox'},h('label',{htmlFor:'pg-activity-name'},'Nome da atividade'),h('input',{id:'pg-activity-name',role:'combobox','aria-autocomplete':'list','aria-expanded':suggest&&suggestions.length>0,'aria-controls':'pg-package-suggestions','aria-activedescendant':suggest&&suggestIndex>=0?'pg-suggestion-'+suggestIndex:undefined,autoComplete:'off',required:true,maxLength:190,value:draft.nome||'',placeholder:'Digite uma atividade ou escolha uma sugestão',onFocus:()=>setSuggest(true),onBlur:e=>{if(!e.relatedTarget?.closest?.('#pg-package-suggestions'))setSuggest(false);},onChange:e=>{setDraft(a=>({...a,nome:e.target.value,pacote_id:null}));setSuggest(true);setSuggestIndex(-1);},onKeyDown:e=>{if(e.key==='Escape'&&suggest){e.preventDefault();e.stopPropagation();setSuggest(false);return;}if(suggest&&suggestions.length&&(e.key==='ArrowDown'||e.key==='ArrowUp')){e.preventDefault();setSuggestIndex(i=>e.key==='ArrowDown'?Math.min(suggestions.length-1,i+1):Math.max(0,i-1));}if(e.key==='Enter'&&suggest&&suggestIndex>=0){e.preventDefault();choosePackage(suggestions[suggestIndex]);}}}),
          suggest&&suggestions.length>0&&h('div',{id:'pg-package-suggestions',role:'listbox',className:'pg-suggestions'},suggestions.map((p,i)=>h('button',{key:p.id,id:'pg-suggestion-'+i,type:'button',role:'option','aria-selected':i===suggestIndex,onMouseDown:e=>e.preventDefault(),onClick:()=>choosePackage(p)},h('strong',null,p.nome),h('small',null,'Usar pacote existente')))),
          h('small',null,draft.pacote_id?'Vinculada ao pacote selecionado.':'Nome livre. O pacote é opcional.'),draft.pacote_id&&button('Desvincular pacote',()=>{put('pacote_id',null);setSuggest(false);}, {className:'btn btn-text'})),
        textInput('Início',{type:'date',required:true,value:draft.inicio,onChange:e=>put('inicio',e.target.value)}),textInput('Fim',{type:'date',required:true,value:draft.fim,min:draft.inicio,onChange:e=>put('fim',e.target.value)}),
        textInput('Avanço realizado (%)',{type:'number',min:0,max:100,step:0.1,required:true,value:draft.perc_realizado,onChange:e=>put('perc_realizado',e.target.value)}),textInput('Linha do lote',{type:'number',min:1,max:1000,required:true,value:draft.linha,onChange:e=>put('linha',e.target.value)})),
      h('div',{className:'pg-tools'},button('+ Lote',()=>addCatalog('lotes')),button('+ Pacote',()=>addCatalog('pacotes'))),
      h('label',{className:'pg-field'},'Descrição da demanda / observação',h('textarea',{value:draft.observacao||'',onChange:e=>put('observacao',e.target.value),rows:3})),
      h('div',{className:'pg-footer'},draft.id&&button('Excluir',()=>erase(draft),{className:'btn btn-danger'}),button('Cancelar',()=>{setDraft(null);setPeriod(null);focusRef.current?.focus({preventScroll:true});}),h('button',{type:'submit',className:'btn btn-primary',disabled:busy},busy?'Salvando…':'Salvar atividade')))));
  return content;
}
const styles=`
.pg-band,.pg-day{position:absolute;box-sizing:border-box;border-left:1px solid var(--border,#dde3ec);text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:10px}.pg-month{top:0;height:26px;line-height:26px;background:var(--card,#fff);font-weight:700;text-transform:capitalize;border-bottom:1px solid var(--border,#ddd)}.pg-week{top:26px;height:26px;line-height:26px;background:#f3f6fa;color:#526175;border-bottom:1px solid var(--border,#ddd)}.pg-day{top:52px;height:26px;line-height:26px}.pg-day.pg-weekend{background:#64748b16;color:#64748b}.pg-group-start{box-shadow:inset 0 1px 0 #b7c8dc}.pg-row:hover .pg-track{background-color:#2563eb06}.pg-bar{transition:filter .12s ease,box-shadow .12s ease;box-shadow:0 1px 3px #0002}.pg-bar:hover,.pg-bar:focus-visible{filter:brightness(1.08);box-shadow:0 2px 8px #1e40af44;outline:2px solid #60a5fa;outline-offset:1px}.pg-status{font-size:11px;color:#64748b;padding:4px 2px}.pg-hover-card{position:fixed;z-index:650;background:var(--card,#fff);color:var(--text,#172033);border:1px solid var(--border,#dce4ef);border-radius:12px;padding:16px;box-shadow:0 10px 35px #0f172a26;box-sizing:border-box;max-height:min(410px,80vh);overflow:auto;animation:pg-card-enter .12s ease-out}.pg-hover-card h3{font-size:15px;margin:0 0 5px;line-height:1.4;overflow-wrap:anywhere}.pg-card-lot{font-size:12px;color:#64748b;margin:0 0 12px}.pg-hover-card dl{display:grid;grid-template-columns:70px minmax(0,1fr);gap:6px;font-size:12px;margin:0 0 12px}.pg-hover-card dt{color:#64748b}.pg-hover-card dd{margin:0;overflow-wrap:anywhere}.pg-card-progress{height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden}.pg-card-progress i{display:block;height:100%;background:#2563eb}.pg-card-notes{font-size:12px;white-space:pre-wrap;overflow-wrap:anywhere;max-height:90px;overflow:auto}.pg-hover-card .pg-actions{margin-top:14px}.pg-suggestions{position:absolute;left:0;right:0;top:65px;z-index:10;max-height:190px;overflow:auto;border:1px solid var(--border,#dbe3ee);border-radius:8px;background:var(--card,#fff);box-shadow:0 8px 25px #0f172a20}.pg-suggestions button{display:flex;flex-direction:column;gap:3px;width:100%;padding:9px 11px;border:0;background:transparent;text-align:left;color:inherit;cursor:pointer}.pg-suggestions button:hover,.pg-suggestions [aria-selected=true]{background:#2563eb12}.pg-suggestions small{font-size:10px;color:#64748b}@keyframes pg-card-enter{from{opacity:0;transform:translateY(3px)}to{opacity:1;transform:none}}@media(prefers-reduced-motion:reduce){.pg-hover-card{animation:none}.pg-bar{transition:none}}

body.prazobra-gantt-workspace .app{display:flex!important;height:100vh;height:100dvh;overflow:hidden}
body.prazobra-gantt-workspace .app>.main{height:100%;min-height:0;min-width:0;overflow:hidden!important;display:flex;flex-direction:column;flex:1}
body.prazobra-gantt-workspace .workspace-bar{flex-shrink:0}
.pg-page{background:var(--card,#fff);color:var(--text,#24243b);outline:none;display:flex;flex-direction:column;min-width:0}
.pg-page.pg-fullscreen{position:relative!important;inset:auto!important;flex:1 1 0;min-height:0;width:100%;max-width:none;margin:0;padding:6px;box-sizing:border-box;height:auto;overflow:hidden!important}
.pg-heading{display:flex;align-items:center;gap:9px;min-width:0}.pg-nav-toggle{flex-shrink:0;border:1px solid var(--border,#ddd)!important;min-width:100px}.pg-title{display:flex;align-items:center;justify-content:space-between;gap:12px}.pg-title h1{margin:0;font-size:18px}.pg-title p{margin:3px 0;font-size:12px;opacity:.7}.pg-actions{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.pg-tools{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:5px 0}.pg-tools input,.pg-tools select,.pg-field input,.pg-field select,.pg-field textarea{max-width:100%;box-sizing:border-box;min-width:0;border:1px solid var(--border,#dce0e8);border-radius:6px;padding:7px;background:var(--card,#fff);color:inherit}.pg-tools input{width:190px;min-width:100px}.pg-tools .btn{min-width:32px;padding:6px 9px}.pg-scale{font-size:12px;min-width:36px;text-align:center}.pg-help{font-size:11px;opacity:.75;margin:0 0 8px}
.pg-canvas{position:relative;min-height:0;flex:1;display:flex;min-width:0}.pg-scroll{touch-action:none;overflow:auto;flex:1;min-width:0;min-height:0;height:65vh;border:1px solid var(--border,#dce0e8);border-radius:6px;background:var(--card,#fff);overscroll-behavior:contain}.pg-fullscreen .pg-scroll{height:auto}.pg-grid{min-width:100%;position:relative;min-height:100%;user-select:none;touch-action:none}.pg-row{display:flex;height:34px;box-sizing:border-box;border-bottom:1px solid var(--border,#e8eaf0)}
.pg-head{height:78px;position:sticky;top:0;background:var(--card,#fff);z-index:4;font-size:12px;font-weight:600}.pg-left{width:var(--pg-label-width,56px);flex-shrink:0;position:sticky;left:0;background:var(--card,#fff);z-index:2;padding:2px 6px;box-sizing:border-box;border-right:1px solid var(--border,#ddd);display:flex;align-items:center;justify-content:space-between;gap:3px}.pg-left .btn{padding:2px 4px;min-width:22px}.pg-label{min-width:0;overflow:hidden;display:flex;flex-direction:column;gap:0}.pg-label strong,.pg-label small{font-size:11px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:14px}.pg-label small{opacity:.7}.pg-time{position:relative;flex-shrink:0;overflow:hidden}.pg-tick{position:absolute;top:0;height:34px;line-height:34px;padding-left:4px;box-sizing:border-box;border-left:1px solid var(--border,#eee);white-space:nowrap;font-size:10px}.pg-track{background-image:linear-gradient(to right,var(--border,#e8eaf0) 1px,transparent 1px)}
.pg-bar{z-index:2;position:absolute;top:5px;height:22px;border:0;border-radius:4px;color:white;cursor:crosshair;touch-action:none;min-width:2px;overflow:hidden;padding:0;box-shadow:0 1px 3px #0002}.pg-bar-content{position:absolute;top:0;bottom:0;z-index:1;display:flex;align-items:center;gap:7px;padding:0 5px;box-sizing:border-box;pointer-events:none}.pg-bar-name{font-size:11px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;flex:1;min-width:0}.pg-bar-percent{font-size:10px;flex:none}.pg-bar-outside{position:absolute;top:6px;line-height:22px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:11px;color:var(--text,#172033);pointer-events:none}.pg-progress{position:absolute;inset:0 auto 0 0;background:#0003;pointer-events:none}.pg-today{position:absolute;top:0;bottom:0;border-left:2px solid #334155;z-index:1;pointer-events:none}.pg-selected .pg-bar{outline:2px solid #0ea5e9;outline-offset:1px}.pg-selected .pg-left{background:#e8f3ff;color:#17365d}.pg-current-day{position:absolute;top:0;bottom:0;z-index:1;background:rgba(15,23,42,.12);border-left:2px solid #334155;border-right:1px solid #33415555;box-sizing:border-box;pointer-events:none}.pg-today-head{position:absolute;top:0;bottom:0;z-index:1;box-sizing:border-box;background:rgba(15,23,42,.2);border-left:2px solid #334155;color:#0f172a;font-size:10px;line-height:78px;text-align:center;pointer-events:none}.pg-period{position:absolute;border:2px solid #1565c0;background:#1565c022;pointer-events:none;z-index:3;box-sizing:border-box}.pg-period span{position:absolute;top:2px;left:3px;white-space:nowrap;background:#1565c0;color:white;font-size:10px;padding:1px 4px;border-radius:3px}.pg-marquee{position:absolute;border:1px solid #1565c0;background:#1565c026;pointer-events:none;z-index:3;box-sizing:border-box}
.pg-lots{position:absolute;bottom:4px;left:0;z-index:6;max-width:210px;font-size:12px;background:var(--card,#fff);border:1px solid var(--border,#dce0e8);border-radius:7px;box-shadow:0 3px 12px #0002}.pg-lots summary{cursor:pointer;padding:6px}.pg-lot-menu{display:flex;flex-direction:column;gap:3px;padding:6px;max-height:40vh;overflow:auto}.pg-lot-menu>.btn{text-align:left;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-height:28px;padding:4px 8px}.pg-lot-menu [aria-pressed=true]{background:#e8f3ff;color:#1565c0}.pg-empty{font-size:12px;margin-top:4px}
.overlay:not(.pg-overlay){z-index:1200}.pg-overlay{z-index:1000;display:flex;align-items:center;justify-content:center;background:#0007;position:fixed;inset:0;padding:16px}.pg-dialog{width:min(600px,100%);max-height:90vh;overflow:auto;background:var(--card,#fff);color:var(--text,#24243b);padding:22px;border-radius:12px;box-sizing:border-box}.pg-dialog h2{margin-top:0}.pg-fields{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.pg-field{min-width:0;position:relative;display:flex;flex-direction:column;gap:6px;font-size:13px;margin:8px 0}.pg-footer{display:flex;gap:8px;justify-content:flex-end;margin-top:18px;flex-wrap:wrap}.pg-simulation{width:min(840px,100%)}.pg-preview{max-height:35vh;overflow:auto}.pg-preview table{width:100%;font-size:12px;border-collapse:collapse}.pg-preview th,.pg-preview td{padding:7px;border-bottom:1px solid var(--border,#ddd);text-align:left}.pg-page .small{opacity:.75}
@media(max-width:650px){.pg-fields{grid-template-columns:1fr}.pg-title{align-items:flex-start}.pg-title h1{font-size:18px}.pg-title .btn{font-size:10px;padding:5px 7px}.pg-tools{gap:4px}.pg-tools input{width:125px}.pg-help{font-size:10px}.pg-page.pg-fullscreen{padding:4px}.pg-dialog{padding:16px}}
`;
