const { test } = require('node:test');
const assert = require('node:assert/strict');
const script = require.resolve('../plugins/poloniitsm/public/js/poloni-self-v1.js');
function run(pathname, search='', self=true) {
  const events=[];
  const reports={closest:selector=>selector==='.dropdown-menu' ? {querySelector:s=>s.includes('ticket.php')?{href:'/front/ticket.php'}:null}:null};
  global.document={readyState:'loading',addEventListener:(event,fn)=>{assert.equal(event,'DOMContentLoaded');fn()},
    querySelector:s=>self && s.includes('meus-relatorios') && s.includes('body.helpdesk')?reports:null,
    getElementById:id=>id==='poloni-print' && pathname.includes('meus-relatorios')?{addEventListener:(event,fn)=>{assert.equal(event,'click');fn()}}:null};
  global.location={pathname,search,replace:href=>events.push(href)};
  global.window={print:()=>events.push('print')};
  delete require.cache[script];
  require(script);
  return events;
}
test('Self-Service abre chamados',()=>assert.deepEqual(run('/Helpdesk'),['/front/ticket.php']));
test('preserva link com parâmetros',()=>assert.deepEqual(run('/Helpdesk','?id=5'),[]));
test('não redireciona outros perfis',()=>assert.deepEqual(run('/Helpdesk','',false),[]));
test('sem ciclo de redirecionamento',()=>assert.deepEqual(run('/front/ticket.php'),[]));
test('relatório aciona impressão',()=>assert.deepEqual(run('/plugins/poloniitsm/front/meus-relatorios'),['print']));
