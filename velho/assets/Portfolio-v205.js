import {r as React,j as jsx,u as usePrazObra,c as api} from './index-v205.js';
const h=React.createElement;
const money=v=>Number(v||0).toLocaleString('pt-BR',{style:'currency',currency:'BRL'});
const types={realizado:'Realizado',previsao:'Previsão',estoque:'Estoque',contrato:'Contratos',pedido:'Pedidos',caucao:'Caução'};
export default function Portfolio({mode='resumo'}) {
 const {me}=usePrazObra();const [data,setData]=React.useState(null),[error,setError]=React.useState(''),[month,setMonth]=React.useState('');
 React.useEffect(()=>{let active=true;api('custos/portfolio').then(x=>{if(active){setData(x);setMonth(x.analises.at(-1)?.mes||'');}}).catch(e=>active&&setError(e.message));return()=>{active=false;};},[me?.id]);
 if(error)return h('div',{className:'page'},h('div',{role:'alert',className:'empty-card'},error));
 if(!data)return h('div',{className:'page'},'Carregando custos consolidados…');
 const months=[...new Set(data.analises.map(x=>x.mes))].sort();
 const title=mode==='tendencia'?'Tendência consolidada':mode==='desembolso'?'Desembolso consolidado':'Dashboard consolidada';
 const source=mode==='desembolso'?data.vencimentos:mode==='resumo'?data.analises.filter(x=>x.mes===month):data.analises;
 const groups=new Map();for(const row of source){const key=mode==='resumo'?String(row.projeto_id):row.mes;let g=groups.get(key);if(!g){g={label:mode==='resumo'?row.nome:(row.mes?.slice(0,7)||'Sem data'),values:{}};groups.set(key,g);}if(row.tipo)g.values[row.tipo]=(g.values[row.tipo]||0)+Number(row.valor);}
 const total={};for(const g of groups.values())for(const [k,v] of Object.entries(g.values))total[k]=(total[k]||0)+v;
 return h('div',{className:'page'},h('h1',null,title),h('p',{className:'small'},mode==='desembolso'?'Documentos não pagos por vencimento, usando somente o último fechamento ativo de cada obra. Os tipos são apresentados separadamente.':'Documentos considerados das revisões ativas. Realizado, previsão, estoque, contratos e pedidos são categorias separadas; não devem ser somados como um único custo.'),
 mode==='resumo'&&h('label',null,'Mês do fechamento ',h('select',{value:month,onChange:e=>setMonth(e.target.value)},months.map(m=>h('option',{key:m,value:m},m.slice(0,7))))),
 !source.length?h('div',{className:'empty-card'},'Nenhum documento de custo disponível para este período.'):h('div',{style:{overflowX:'auto',marginTop:20}},h('table',{className:'table',style:{width:'100%',borderCollapse:'collapse'}},
 h('thead',null,h('tr',null,h('th',{style:{textAlign:'left',padding:12}},mode==='resumo'?'Obra':'Mês'),Object.values(types).map(t=>h('th',{key:t,style:{padding:12,textAlign:'right'}},t)))),
 h('tbody',null,[...groups.entries()].map(([key,g])=>h('tr',{key},h('td',{style:{padding:12}},g.label),Object.keys(types).map(t=>h('td',{key:t,style:{padding:12,textAlign:'right',borderBottom:'1px solid #ddd'}},money(g.values[t])))))),
 h('tfoot',null,h('tr',null,h('th',{style:{padding:12,textAlign:'left'}},mode==='tendencia'?'Soma dos períodos (não representa saldo acumulado)':'Total por categoria'),Object.keys(types).map(t=>h('th',{key:t,style:{padding:12,textAlign:'right'}},money(total[t]))))))));
}
