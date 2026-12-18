/* Encaixa — Mapeamento de profissões e derivações + autocomplete
 * Modelo: Setor → profissões-base do setor + derivações automáticas
 * (função transversal × setor, ex.: "Compras para Construção Civil").
 * Expõe window.PROF = { setores, lista(), sugerir(q,limit), encontrar(nome) }
 * e liga um autocomplete em todos os campos de função do app. */
(function(){
'use strict';

/* ===== 1. Catálogo ===== */
/* prep: preposição usada nas derivações ("Compras para X" / "Compras de X") */
var SETORES=[
 {nome:'Construção Civil',prep:'para',tags:['obra','construcao','construtora','engenharia civil','canteiro'],
  base:['Engenheiro Civil','Mestre de Obras','Mestre de Construção Civil','Encarregado de Obras','Pedreiro','Servente','Carpinteiro','Armador','Eletricista de Obras','Encanador','Pintor','Gesseiro','Azulejista','Soldador','Operador de Máquinas','Operador de Betoneira','Montador de Andaimes','Apontador de Obras','Almoxarife de Obra','Orçamentista de Obras','Planejamento e Controle de Obras','Técnico em Edificações','Técnico em Segurança do Trabalho','Estagiário de Engenharia Civil','Auxiliar de Engenharia']},
 {nome:'Farmacêutico',prep:'de',tags:['farmacia','drogaria','medicamentos','farma'],
  base:['Farmacêutico','Farmacêutico Responsável Técnico','Farmacêutico Hospitalar','Farmacêutico Industrial','Farmacêutico Clínico','Atendente de Farmácia','Balconista de Farmácia','Estoquista de Farmácia','Gerente de Farmácia','Auxiliar de Farmácia']},
 {nome:'Agronegócio',prep:'para',tags:['agro','agricola','rural','fazenda','campo','cooperativa','lavoura','pecuaria','racao','fabrica de racao','graos','silo'],
  base:['Engenheiro Agrônomo','Técnico Agrícola','Técnico Agropecuário','Médico Veterinário','Zootecnista','Operador de Máquinas Agrícolas','Tratorista','Trabalhador Rural','Vendedor de Insumos Agrícolas','Classificador de Grãos','Operador de Secador de Grãos','Encarregado de Armazém de Grãos','Inseminador','Gerente de Fazenda']},
 {nome:'Indústria',prep:'para',tags:['industrial','fabrica','producao','chao de fabrica'],
  base:['Operador de Produção','Auxiliar de Produção','Supervisor de Produção','Líder de Produção','Gerente Industrial','Engenheiro de Produção','Mecânico de Manutenção Industrial','Eletricista Industrial','Técnico em Automação Industrial','Operador de Empilhadeira','Técnico de Qualidade','Analista de PCP','Inspetor de Qualidade','Caldeireiro','Torneiro Mecânico','Fresador']},
 {nome:'Frigorífico',prep:'para',tags:['frigorifico','abatedouro','carnes','aves','suinos','alimentos','desossa'],
  base:['Magarefe','Desossador','Auxiliar de Frigorífico','Operador de Abate','Operador de Evisceração','Operador de Embalagem','Inspetor de Controle de Qualidade','Técnico em Alimentos','Engenheiro de Alimentos','Operador de Câmara Fria','Operador de Refrigeração (Amônia)','Supervisor de Frigorífico']},
 {nome:'Saúde',prep:'para',tags:['hospital','clinica','enfermagem','medico','saude'],
  base:['Enfermeiro','Técnico de Enfermagem','Auxiliar de Enfermagem','Médico','Fisioterapeuta','Nutricionista','Psicólogo','Dentista','Auxiliar de Saúde Bucal','Recepcionista de Clínica','Faturista Hospitalar','Cuidador de Idosos','Biomédico','Técnico em Radiologia']},
 {nome:'Varejo',prep:'para',tags:['loja','comercio','supermercado','mercado','atacado','vendas'],
  base:['Vendedor','Vendedor Interno','Vendedor Externo','Gerente de Loja','Supervisor de Loja','Operador de Caixa','Repositor','Estoquista','Fiscal de Loja','Promotor de Vendas','Atendente de Loja','Açougueiro','Padeiro','Empacotador']},
 {nome:'Transporte e Logística',prep:'de',tags:['logistica','transporte','caminhao','entrega','frete','armazem','deposito'],
  base:['Motorista Categoria B','Motorista Categoria C','Motorista Categoria D','Motorista Categoria E','Motorista Carreteiro','Motorista Entregador','Ajudante de Carga e Descarga','Conferente','Operador de Empilhadeira','Auxiliar de Logística','Analista de Logística','Supervisor de Logística','Expedidor','Auxiliar de Expedição','Motoboy']},
 {nome:'Administrativo',prep:'',tags:['escritorio','administracao','secretaria','recepcao'],
  base:['Assistente Administrativo','Auxiliar Administrativo','Analista Administrativo','Recepcionista','Secretária','Assistente de Compras','Assistente Financeiro','Contas a Pagar','Contas a Receber','Auxiliar de Departamento Pessoal','Analista de Departamento Pessoal','Analista de RH','Assistente de RH','Recrutador','Gerente Administrativo','Office Boy']},
 {nome:'Financeiro e Contábil',prep:'',tags:['contabilidade','contador','fiscal','financas','tesouraria'],
  base:['Contador','Auxiliar Contábil','Analista Contábil','Analista Fiscal','Auxiliar Fiscal','Analista Financeiro','Tesoureiro','Controller','Auditor','Analista de Custos','Faturista']},
 {nome:'Tecnologia',prep:'para',tags:['ti','informatica','software','sistemas','programacao','dados'],
  base:['Desenvolvedor','Desenvolvedor Front-end','Desenvolvedor Back-end','Desenvolvedor Full Stack','Analista de Sistemas','Analista de Suporte','Técnico de Informática','Analista de Dados','Cientista de Dados','Analista de Infraestrutura','Administrador de Redes','Product Owner','Scrum Master','Designer UX/UI','Analista de Segurança da Informação']},
 {nome:'Educação',prep:'para',tags:['escola','ensino','professor','pedagogia','creche'],
  base:['Professor','Professor de Educação Infantil','Professor de Ensino Fundamental','Professor de Ensino Médio','Pedagogo','Coordenador Pedagógico','Auxiliar de Sala','Monitor Escolar','Instrutor de Treinamento','Diretor Escolar','Bibliotecário']},
 {nome:'Hotelaria e Alimentação',prep:'para',tags:['restaurante','hotel','cozinha','bar','lanchonete','padaria','gastronomia'],
  base:['Cozinheiro','Auxiliar de Cozinha','Chef de Cozinha','Garçom','Barman','Atendente de Lanchonete','Pizzaiolo','Confeiteiro','Padeiro','Camareira','Recepcionista de Hotel','Gerente de Restaurante','Copeiro','Churrasqueiro']},
 {nome:'Metalurgia e Serralheria',prep:'para',tags:['metalurgica','serralheria','solda','metal','estrutura metalica'],
  base:['Soldador','Soldador MIG/MAG','Soldador TIG','Serralheiro','Montador de Estruturas Metálicas','Caldeireiro','Torneiro Mecânico','Operador de Corte a Laser','Operador de Dobradeira','Pintor Industrial','Jateador']},
 {nome:'Elétrica e Refrigeração',prep:'para',tags:['eletrica','eletricista','ar condicionado','refrigeracao','instalacoes'],
  base:['Eletricista','Eletricista Predial','Eletricista Industrial','Eletricista de Manutenção','Técnico em Eletrotécnica','Instalador de Ar Condicionado','Mecânico de Refrigeração','Técnico em Refrigeração','Instalador de Energia Solar','Auxiliar de Eletricista']},
 {nome:'Automotivo',prep:'para',tags:['oficina','mecanica','carro','veiculo','concessionaria','auto'],
  base:['Mecânico de Automóveis','Mecânico de Caminhões','Mecânico de Máquinas Pesadas','Eletricista Automotivo','Funileiro','Pintor Automotivo','Lavador de Veículos','Borracheiro','Lubrificador','Consultor de Vendas Automotivo','Auxiliar de Mecânico']},
 {nome:'Limpeza e Conservação',prep:'de',tags:['limpeza','faxina','zeladoria','jardinagem','portaria'],
  base:['Auxiliar de Limpeza','Auxiliar de Serviços Gerais','Zelador','Jardineiro','Porteiro','Encarregado de Limpeza','Lavador de Vidros','Piscineiro']},
 {nome:'Segurança',prep:'',tags:['vigilancia','vigilante','seguranca patrimonial','monitoramento'],
  base:['Vigilante','Vigia','Porteiro','Controlador de Acesso','Operador de Monitoramento','Supervisor de Segurança','Bombeiro Civil','Técnico em Segurança do Trabalho','Engenheiro de Segurança do Trabalho']},
 {nome:'Marketing e Comunicação',prep:'para',tags:['marketing','publicidade','design','redes sociais','comunicacao'],
  base:['Analista de Marketing','Designer Gráfico','Social Media','Redator','Videomaker','Fotógrafo','Analista de Mídias Pagas','Gerente de Marketing','Assistente de Marketing']},
 {nome:'Jurídico',prep:'',tags:['advocacia','advogado','direito','escritorio de advocacia'],
  base:['Advogado','Estagiário de Direito','Assistente Jurídico','Analista Jurídico','Paralegal']},
 {nome:'Imobiliário',prep:'',tags:['imobiliaria','imoveis','corretor','incorporadora'],
  base:['Corretor de Imóveis','Gerente de Imobiliária','Assistente Imobiliário','Captador de Imóveis','Avaliador de Imóveis','Síndico Profissional']},
 {nome:'Beleza e Estética',prep:'',tags:['salao','cabeleireiro','estetica','barbearia','manicure'],
  base:['Cabeleireiro','Barbeiro','Manicure','Esteticista','Maquiador','Designer de Sobrancelhas','Massagista','Recepcionista de Salão']},
 {nome:'Têxtil e Confecção',prep:'para',tags:['costura','confeccao','textil','malharia','roupas'],
  base:['Costureira','Cortador de Tecidos','Modelista','Passadeira','Auxiliar de Confecção','Revisor de Confecção','Operador de Máquina de Costura']},
 {nome:'Móveis e Marcenaria',prep:'para',tags:['marcenaria','moveis','madeira','marceneiro','planejados'],
  base:['Marceneiro','Auxiliar de Marcenaria','Montador de Móveis','Operador de Seccionadora','Operador de Coladeira de Borda','Projetista de Móveis','Lustrador']}
];

/* Funções transversais → geram derivações para todos os setores */
var TRANSVERSAIS=[
 {nome:'Compras',tags:['comprador','suprimentos','aquisicao']},
 {nome:'Vendas',tags:['vendedor','comercial']},
 {nome:'Qualidade',tags:['controle de qualidade','inspetor']},
 {nome:'Manutenção',tags:['manutencao','mecanico']},
 {nome:'Segurança do Trabalho',tags:['tst','sst','seguranca']},
 {nome:'Financeiro',tags:['financas','contas']},
 {nome:'Logística',tags:['logistica','estoque','almoxarifado']},
 {nome:'RH',tags:['recursos humanos','pessoal','recrutamento']},
 {nome:'Gerente',tags:['gerencia','gestor']},
 {nome:'Supervisor',tags:['supervisao','lider']},
 {nome:'Auxiliar',tags:['ajudante','assistente']},
 {nome:'Estagiário',tags:['estagio']}
];

function norm(x){return String(x||'').normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase().replace(/\s+/g,' ').trim();}
function derivNome(t,s){var p=s.prep;if(!p)p=/^(Gerente|Supervisor|Auxiliar|Estagi)/.test(t.nome)?'de':'para';return t.nome+' '+p+' '+s.nome;}

/* Catálogo plano: [{nome, setor, tipo, n(normalizado), tags}] */
var CAT=[],SEEN={};
SETORES.forEach(function(s,si){
  var stags=[norm(s.nome)].concat(s.tags.map(norm));
  s.base.forEach(function(b){var k=norm(b)+'|'+norm(s.nome);if(SEEN[k])return;SEEN[k]=1;CAT.push({nome:b,setor:s.nome,tipo:'base',n:norm(b),tags:stags,ord:si});});
  TRANSVERSAIS.forEach(function(t){var nm=derivNome(t,s),k=norm(nm)+'|'+norm(s.nome);if(SEEN[k])return;SEEN[k]=1;
    CAT.push({nome:nm,setor:s.nome,tipo:'derivada',n:norm(nm),tags:stags.concat([norm(t.nome)],t.tags.map(norm)),ord:si});});
});

/* ===== 2. Busca ===== */
function sing(p){if(p.length<4)return p;p=p.replace(/oes$/,'ao').replace(/s$/,'');return p.length>5?p.replace(/[ao]$/,''):p;}
var STOP={de:1,da:1,do:1,das:1,dos:1,para:1,em:1,e:1,o:1,a:1,na:1,no:1};
function tokens(q){return norm(q).split(' ').filter(function(t){return t&&!STOP[t];}).map(sing);}
function score(item,q,toks){
  var n=item.n,sc=0;
  if(n===q){item._nh=true;return 1000;}
  if(n.indexOf(q)===0)sc+=400;
  else if(n.indexOf(' '+q)>=0)sc+=300;
  else if(n.indexOf(q)>=0)sc+=200;
  var words=n.split(' ').map(sing),hit=0,pts=0;item._nh=false;
  toks.forEach(function(t){
    if(words.some(function(w){return w.indexOf(t)===0;})){hit++;pts+=60;item._nh=true;}
    else if(item.tags.some(function(g){return g.split(' ').some(function(w){return sing(w).indexOf(t)===0;});})){hit++;pts+=35;}
  });
  if(hit<toks.length&&sc===0)return 0;        /* todos os termos precisam bater em algo */
  sc+=pts;
  if(item.tipo==='base')sc+=15;               /* base vem antes da derivada em empate */
  sc-=Math.min(n.length,60)/10;               /* nomes curtos primeiro */
  sc-=item.ord*0.5;                           /* empate: ordem dos setores do catálogo */
  return sc;
}
function sugerir(q,limit){
  limit=limit||12;var qn=norm(q),toks=tokens(q);if(!qn)return [];
  var out=[];
  var anyName=false;
  for(var i=0;i<CAT.length;i++){var s=score(CAT[i],qn,toks);if(s>0){out.push({it:CAT[i],s:s,nh:CAT[i]._nh||s>=200});if(CAT[i]._nh||s>=200)anyName=true;}}
  if(anyName)out=out.filter(function(x){return x.nh;});   /* se algum nome bate, esconde os que batem só por setor */
  out.sort(function(a,b){return b.s-a.s||a.it.nome.localeCompare(b.it.nome,'pt-BR');});
  return out.slice(0,limit).map(function(x){return {nome:x.it.nome,setor:x.it.setor,tipo:x.it.tipo};});
}
function encontrar(nome){var n=norm(nome);if(!n)return null;var ns=n.split(' ').map(sing).join(' ');
  for(var i=0;i<CAT.length;i++){var c=CAT[i];if(c.n===n||c.n.split(' ').map(sing).join(' ')===ns)return c.nome;}return null;}
function lista(){return CAT.map(function(c){return c.nome;});}

window.PROF={setores:SETORES,transversais:TRANSVERSAIS,catalogo:CAT,sugerir:sugerir,encontrar:encontrar,lista:lista,norm:norm};

/* ===== 3. Autocomplete (delegado — sobrevive aos re-renders do app) ===== */
var css='#prof-sug{position:absolute;z-index:9999;background:#fff;border:1px solid var(--line,#EAE5F3);border-radius:12px;box-shadow:0 10px 30px rgba(53,30,94,.14);max-height:300px;overflow:auto;padding:6px;min-width:240px;font-family:inherit}'+
 '#prof-sug .ps-it{display:flex;justify-content:space-between;align-items:center;gap:12px;width:100%;text-align:left;background:none;border:0;border-radius:8px;padding:9px 10px;font-size:14px;color:var(--ink,#211739);cursor:pointer;font-family:inherit}'+
 '#prof-sug .ps-it:hover,#prof-sug .ps-it.on{background:var(--coral-soft,#F0E9FF);color:var(--coral,#7434E8)}'+
 '#prof-sug .ps-it small{font-size:11px;color:var(--ink-soft,#736985);white-space:nowrap}#prof-sug .ps-it.on small{color:inherit;opacity:.8}'+
 '#prof-sug .ps-it b{font-weight:600}#prof-sug .ps-it mark{background:none;color:inherit;font-weight:800;padding:0}'+
 '#wz-opts mark{background:none;color:inherit;font-weight:800;padding:0}'+
 '#prof-sug .ps-hd{font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-soft,#736985);padding:6px 10px 2px}';
var st=document.createElement('style');st.textContent=css;document.head.appendChild(st);

var box=null,cur=null,idx=-1,items=[],skip=false;
function isProfInput(el){
  if(!el||el.tagName!=='INPUT')return false;var id=el.id||'';
  if(/^(nw|ew|nv|ev|ex)-funcao$/.test(id)||/^lt-f-/.test(id))return true;
  if(id==='wz-in'){try{var W=window.curWiz(),L=window.curSteps();return L[W.step]&&L[W.step].k==='funcao';}catch(e){return false;}}
  return el.hasAttribute('data-prof');
}
function esc(s){return String(s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
function hi(nome,q){var n=norm(nome),qn=norm(q);if(!qn)return esc(nome);var i=n.indexOf(qn);if(i<0)return esc(nome);
  return esc(nome.slice(0,i))+'<mark>'+esc(nome.slice(i,i+qn.length))+'</mark>'+esc(nome.slice(i+qn.length));}
function close(){if(box){box.remove();box=null;}cur=null;idx=-1;items=[];}
function place(){if(!box||!cur)return;var r=cur.getBoundingClientRect();box.style.left=(r.left+window.scrollX)+'px';box.style.top=(r.bottom+window.scrollY+4)+'px';box.style.width=Math.max(r.width,260)+'px';}
function wizOpts(){return document.getElementById('wz-opts');}
function openWiz(el,wo){
  var q=el.value,list=q.length>=2?sugerir(q,10):[];cur=el;
  wo.innerHTML=list.map(function(it){return '<button type="button" class="chipbtn" style="font-size:14px;padding:10px 14px" title="'+esc(it.setor)+'" onclick="app.wizPick(this.getAttribute(\'data-v\'))" data-v="'+esc(it.nome)+'">'+hi(it.nome,q)+'</button>';}).join('');
  close();cur=el;}
function open(el){
  var wo=el.id==='wz-in'&&wizOpts();if(wo){openWiz(el,wo);return;}
  var q=el.value;items=sugerir(q,12);
  if(!items.length){close();return;}
  if(!box){box=document.createElement('div');box.id='prof-sug';box.setAttribute('role','listbox');document.body.appendChild(box);}
  cur=el;idx=-1;
  var h='',last='';
  items.forEach(function(it,i){if(it.setor!==last){h+='<div class="ps-hd">'+esc(it.setor)+'</div>';last=it.setor;}
    h+='<button type="button" class="ps-it" data-i="'+i+'" role="option"><b>'+hi(it.nome,q)+'</b><small>'+(it.tipo==='derivada'?'derivação':'')+'</small></button>';});
  box.innerHTML=h;place();
}
function pick(i){if(!cur||!items[i])return;var el=cur;el.value=items[i].nome;close();skip=true;
  el.dispatchEvent(new Event('input',{bubbles:true}));skip=false;el.dispatchEvent(new Event('change',{bubbles:true}));el.focus();}
function mark(){if(!box)return;var b=box.querySelectorAll('.ps-it');b.forEach(function(x,i){x.classList.toggle('on',i===idx);});if(b[idx])b[idx].scrollIntoView({block:'nearest'});}

document.addEventListener('focusin',function(e){var el=e.target;if(!isProfInput(el))return;el.setAttribute('autocomplete','off');if(el.getAttribute('list'))el.removeAttribute('list');if(el.value.length>=2)open(el);});
document.addEventListener('input',function(e){var el=e.target;if(skip||!isProfInput(el))return;if(el.value.length>=2)open(el);else{close();var wo=el.id==='wz-in'&&wizOpts();if(wo)wo.innerHTML='';}});
document.addEventListener('keydown',function(e){
  if(!box||e.target!==cur)return;
  if(e.key==='ArrowDown'){e.preventDefault();idx=Math.min(idx+1,items.length-1);mark();}
  else if(e.key==='ArrowUp'){e.preventDefault();idx=Math.max(idx-1,0);mark();}
  else if(e.key==='Enter'){if(idx>=0){e.preventDefault();e.stopImmediatePropagation();pick(idx);}else close();}
  else if(e.key==='Escape'){close();}
  else if(e.key==='Tab'){close();}
},true);
document.addEventListener('mousedown',function(e){
  if(!box)return;var b=e.target.closest&&e.target.closest('#prof-sug .ps-it');
  if(b){e.preventDefault();pick(parseInt(b.getAttribute('data-i'),10));return;}
  if(!box.contains(e.target)&&e.target!==cur)close();
});
window.addEventListener('scroll',place,true);window.addEventListener('resize',place);
document.addEventListener('focusout',function(e){if(e.target===cur)setTimeout(function(){if(document.activeElement!==cur)close();},150);});
})();
