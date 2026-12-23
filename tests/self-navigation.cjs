const { test } = require('node:test');
const assert = require('node:assert/strict');
const script = require.resolve('../plugins/poloniitsm/public/js/poloni-self-v7.js');
function run(pathname, search='', profile='Self-Service',custom=false,fields={}) {
  const events=[], origin='https://glpi.example';
  const nav={querySelector:s=>s.includes('ticket.php')?{href:origin+'/front/ticket.php'}:s.includes('ServiceCatalog')?{href:origin+'/ServiceCatalog'}:custom,
    replaceChildren:li=>events.push(li.list.links)};
  global.document={body:{classList:{contains:c=>c==='helpdesk'}},readyState:'loading',addEventListener:(_,fn)=>fn(),
    querySelector:s=>s.includes('home-container') && pathname==='/Helpdesk' ? {classList:{contains:()=>true},dataset:{},before:panel=>global.cards=panel.list.links} : ({previousElementSibling:{textContent:profile}}),querySelectorAll:()=>[nav],
    createElement:()=>({setAttribute(){},list:{links:[],append(a){this.links.push(a.textContent || a.href)}},querySelector(){return this.list}}),
    getElementById:id=>fields[id] ?? (id==='poloni-print' && pathname.includes('meus-relatorios')?{addEventListener:(event,fn)=>{assert.equal(event,'click');fn()}}:null)};
  global.location={origin,pathname,search,replace:href=>events.push(href)};
  global.window={print:()=>events.push('print')};
  delete require.cache[script];require(script);return events;
}
const links=['Chamados','+ Criar Chamado','Relatórios Poloni'];
const url='https://glpi.example/front/ticket.php';
test('substitui menu padrão do print e mantém abertura',()=>assert.deepEqual(run('/Helpdesk'),[links]));
test('preserva links diretos',()=>assert.deepEqual(run('/Helpdesk','?id=5'),[links]));
test('preserva outros perfis',()=>assert.deepEqual(run('/Helpdesk','','Technician'),[]));
test('sem ciclo de redirecionamento',()=>assert.deepEqual(run('/front/ticket.php'),[links]));
test('relatório sem impressão',()=>assert.deepEqual(run('/plugins/poloniitsm/front/meus-relatorios'),[links]));
test('não duplica menu nativo',()=>assert.deepEqual(run('/Helpdesk','','Self-Service',true),[]));
test('catálogo leva direto ao formulário',()=>assert.deepEqual(run('/ServiceCatalog'),[links,'https://glpi.example/plugins/poloniitsm/front/novo-chamado']));
test('técnico mantém catálogo',()=>assert.deepEqual(run('/ServiceCatalog','','Technician'),[]));
test('central Poloni com três destinos sem catálogo',()=>{
  global.cards=null;
  run('/Helpdesk');
  assert.deepEqual(global.cards,[url,'https://glpi.example/plugins/poloniitsm/front/novo-chamado','https://glpi.example/plugins/poloniitsm/front/meus-relatorios']);
});

test('prévia acompanha seleção, troca de tipo e limpeza',()=>{
  const events={},tech={};
  const type={value:'1',addEventListener:(_,fn)=>events.type=fn};
  const options=['Isis','Thais','Jonatha'].map((tech,i)=>({value:String(i+1),dataset:{tech,types:'1'}}));
  const category={options,value:'1',get selectedOptions(){return options.filter(o=>o.value===this.value)},addEventListener:(_,fn)=>events.cat=fn};
  run('/novo-chamado','','Self-Service',false,{'p-tech':tech,'p-type':type,'p-cat':category});
  assert.equal(tech.value,'Isis');
  for(const o of options){category.value=o.value;events.cat();assert.equal(tech.value,o.dataset.tech)}
  options[2].selected=true;type.value='2';events.type();assert.equal(tech.value,'');
});
