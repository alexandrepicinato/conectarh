// Cálculos puros compartilhados pelo cronograma e suas verificações.
export const DAY = 86400000;
export const day = value => {if(!/^\d{4}-\d{2}-\d{2}$/.test(value||''))return NaN;const n=Math.floor(Date.parse(value+'T00:00:00Z')/DAY);return Number.isFinite(n)&&iso(n)===value?n:NaN;};
export const iso = value => new Date(value*DAY).toISOString().slice(0,10);
export const LABEL_WIDTH = 160;
export const ROW_HEIGHT = 34;
export const HEADER_HEIGHT = 78;
export function zoomAnchor(scrollLeft, mouseX, oldScale, newScale, labelWidth = LABEL_WIDTH) {
  const x = Math.max(labelWidth, mouseX);
  return Math.max(0, (scrollLeft+x-labelWidth)/oldScale*newScale-x+labelWidth);
}
export function hitActivities(rect, activities, start, scale, labelWidth = LABEL_WIDTH) {
  return activities.filter((a,i)=>{
    const left=labelWidth+(day(a.inicio)-start)*scale;
    const right=left+Math.max(scale,(day(a.fim)-day(a.inicio)+1)*scale);
    const top=HEADER_HEIGHT+i*ROW_HEIGHT+6;
    return right>=rect.left&&left<=rect.right&&top+22>=rect.top&&top<=rect.bottom;
  }).map(a=>Number(a.id));
}
export const fixed = a => Number(a.bloqueada)===1 || Number(a.perc_realizado)>0 || !!a.real_inicio || !!a.real_fim;
export function resimulate(activities, dependencies, newStart, cal, selected = []) {
  if (!Number.isFinite(day(newStart))) throw Error('Escolha uma data válida.');
  if (!activities.length) throw Error('Cadastre uma demanda antes de ressimular.');
  if (!activities.every(a=>Number.isFinite(day(a.inicio))&&Number.isFinite(day(a.fim)))) throw Error('Corrija as demandas sem datas antes de ressimular.');
  const eligible=new Set(activities.filter(a=>(!selected.length||selected.includes(Number(a.id)))&&!fixed(a)).map(a=>Number(a.id)));
  if (!eligible.size) throw Error('Não há demandas pendentes e desbloqueadas no escopo escolhido.');
  const workday=cal.nextWorkday(newStart);
  if(cal.isWorkday&&!cal.isWorkday(workday))throw Error('O calendário não possui dia útil próximo à data informada.');
  const original=new Map(activities.map(a=>[Number(a.id),a]));
  const first=Math.min(...activities.filter(a=>eligible.has(Number(a.id))).map(a=>day(a.inicio)));
  const shift=day(newStart)-first, map=new Map(activities.map(a=>[Number(a.id),{...a}]));
  const incoming=new Map(activities.map(a=>[Number(a.id),[]])), outgoing=new Map(activities.map(a=>[Number(a.id),[]]));
  for (const d of dependencies) {
    const id=Number(d.atividade_id), pred=Number(d.predecessora_id);
    if(!map.has(id)||!map.has(pred)) throw Error('Há uma dependência sem demanda correspondente.');
    if(!['start','start_at','end','end_at'].includes(d.atributo_precedencia)||!['start','start_at','end','end_at'].includes(d.atributo_base)||!['after','before'].includes(d.operacao)||!Number.isFinite(Number(d.atraso))||Math.abs(Number(d.atraso))>3660) throw Error('Revise os atributos e o atraso das dependências antes de ressimular.');
    incoming.get(id).push(d);outgoing.get(pred).push(id);
  }
  const degrees=new Map([...incoming].map(([id,edges])=>[id,edges.length])), queue=[...degrees].filter(([,n])=>!n).map(([id])=>id);
  let processed=0;
  for(let q=0;q<queue.length;q++) {
    const id=queue[q], a=map.get(id);processed++;
    if(eligible.has(id)) {
      const duration=Math.max(1,Math.round(Number(a.duracao)||cal.workdaysBetween(a.inicio,a.fim)));
      let inicio=cal.nextWorkday(iso(day(a.inicio)+shift));
      for(const d of incoming.get(id)) {
        const pred=map.get(Number(d.predecessora_id));
        const base=d.atributo_base.startsWith('start')?pred.inicio:pred.fim;
        const anchor=cal.addWorkdays(base,Number(d.atraso)*(d.operacao==='before'?-1:1));
        if(cal.isWorkday&&!cal.isWorkday(anchor))throw Error('Revise os dias úteis do calendário.');
        const bound=d.atributo_precedencia.startsWith('start')?anchor:cal.addWorkdays(anchor,-(duration-1));
        if(bound>inicio) inicio=bound;
      }
      a.inicio=inicio;a.fim=cal.endFrom(inicio,duration);
    }
    for(const next of outgoing.get(id)) {degrees.set(next,degrees.get(next)-1);if(!degrees.get(next))queue.push(next);}
  }
  if(processed!==activities.length)throw Error('Há um ciclo nas dependências. Corrija-o antes de ressimular.');
  // Uma sucessora fixa ou fora da seleção nunca é alterada silenciosamente.
  for(const d of dependencies) {
    const a=map.get(Number(d.atividade_id)), pred=map.get(Number(d.predecessora_id));
    const before=original.get(Number(a.id));
    const oldPred=original.get(Number(pred.id));
    const required=cal.addWorkdays(d.atributo_base.startsWith('start')?pred.inicio:pred.fim,Number(d.atraso)*(d.operacao==='before'?-1:1));
    if((d.atributo_precedencia.startsWith('start')?a.inicio:a.fim)<required && (a.inicio!==before.inicio||a.fim!==before.fim||pred.inicio!==oldPred.inicio||pred.fim!==oldPred.fim)) throw Error('A proposta conflita com uma sucessora em andamento, bloqueada ou fora da seleção. Amplie a seleção ou revise os vínculos.');
  }
  const changes=activities.flatMap(a=>{const n=map.get(Number(a.id));return a.inicio!==n.inicio||a.fim!==n.fim?[{id:Number(a.id),inicio:n.inicio,fim:n.fim,antes:a}]:[];});
  return {changes,fixedCount:activities.filter(fixed).length,oldEnd:iso(Math.max(...activities.map(a=>day(a.fim)))),newEnd:iso(Math.max(...[...map.values()].map(a=>day(a.fim))))};
}

// Período inclusivo; o lote/pacote é o da linha onde o gesto começou.
export function pointerPeriod(from,to,start,scale,labelWidth,days){
  const cell=x=>Math.max(0,Math.min(days-1,Math.floor((x-labelWidth)/scale)));
  const a=cell(from.x),b=cell(to.x),first=Math.min(a,b),last=Math.max(a,b);
  const rowIndex=Math.max(0,Math.floor((from.y-HEADER_HEIGHT)/ROW_HEIGHT));
  return {inicio:iso(start+first),fim:iso(start+last),rowIndex,left:labelWidth+first*scale,top:from.y<HEADER_HEIGHT?0:HEADER_HEIGHT+rowIndex*ROW_HEIGHT,width:(last-first+1)*scale};
}

export function viewportRows(count,top,height,overscan=12){
  const first=Math.max(0,Math.min(Math.max(0,count-1),Math.floor(Math.max(0,top-HEADER_HEIGHT)/ROW_HEIGHT)-overscan));
  return {first,last:Math.min(count,first+Math.ceil(Math.max(1,height)/ROW_HEIGHT)+overscan*2+2)};
}
export function centerDayScroll(target,start,scale,viewportWidth,labelWidth){return Math.max(0,(target-start+.5)*scale-Math.max(0,viewportWidth-labelWidth)/2);}
export function calendarBands(start,days){
  const months=[],weeks=[];let n=0;
  while(n<days){const d=new Date((start+n)*DAY),end=Math.floor(Date.UTC(d.getUTCFullYear(),d.getUTCMonth()+1,1)/DAY),length=Math.min(days-n,end-start-n);months.push({offset:n,length,label:d.toLocaleDateString('pt-BR',{month:'short',year:'numeric',timeZone:'UTC'})});n+=length;}
  n=0;while(n<days){const d=new Date((start+n)*DAY),length=Math.min(days-n,7-(d.getUTCDay()+6)%7);weeks.push({offset:n,length,label:iso(start+n).slice(8)+'–'+iso(start+n+length-1).slice(8)});n+=length;}
  return {months,weeks};
}
export function barTextColor(color){const m=/^#([0-9a-f]{6})$/i.exec(color||'');if(!m)return '#fff';const c=m[1],l=(parseInt(c.slice(0,2),16)*299+parseInt(c.slice(2,4),16)*587+parseInt(c.slice(4),16)*114)/1000;return l>165?'#172033':'#fff';}
