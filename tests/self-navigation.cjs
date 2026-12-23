const { test } = require('node:test');
const assert = require('node:assert/strict');
const script = require.resolve('../plugins/poloniitsm/public/js/poloni-self-v3.js');
function run(pathname, search='', profile='Self-Service',custom=false) {
  const events=[], origin='https://glpi.example';
  const nav={querySelector:s=>s.includes('ticket.php')?{href:origin+'/front/ticket.php'}:s.includes('ServiceCatalog')?{href:origin+'/ServiceCatalog'}:custom,
    replaceChildren:li=>events.push(li.list.links)};
  global.document={body:{classList:{contains:c=>c==='helpdesk'}},readyState:'loading',addEventListener:(_,fn)=>fn(),
    querySelector:()=>({previousElementSibling:{textContent:profile}}),querySelectorAll:()=>[nav],
    createElement:()=>({list:{links:[],append(a){this.links.push(a.textContent)}},querySelector(){return this.list}}),
    getElementById:id=>id==='poloni-print' && pathname.includes('meus-relatorios')?{addEventListener:(event,fn)=>{assert.equal(event,'click');fn()}}:null};
  global.location={origin,pathname,search,replace:href=>events.push(href)};
  global.window={print:()=>events.push('print')};
  delete require.cache[script];require(script);return events;
}
const links=['Chamados','+ Criar Chamado','Relatórios Poloni'];
const url='https://glpi.example/front/ticket.php';
test('substitui menu padrão do print e abre chamados',()=>assert.deepEqual(run('/Helpdesk'),[links,url]));
test('preserva links diretos',()=>assert.deepEqual(run('/Helpdesk','?id=5'),[links]));
test('preserva outros perfis',()=>assert.deepEqual(run('/Helpdesk','','Technician'),[]));
test('sem ciclo de redirecionamento',()=>assert.deepEqual(run('/front/ticket.php'),[links]));
test('impressão',()=>assert.deepEqual(run('/plugins/poloniitsm/front/meus-relatorios'),[links,'print']));
test('não duplica menu nativo',()=>assert.deepEqual(run('/Helpdesk','','Self-Service',true),[url]));
test('catálogo leva direto ao formulário',()=>assert.deepEqual(run('/ServiceCatalog'),[links,'https://glpi.example/plugins/poloniitsm/front/novo-chamado']));
test('técnico mantém catálogo',()=>assert.deepEqual(run('/ServiceCatalog','','Technician'),[]));
