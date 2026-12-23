const {test} = require('node:test');
const assert = require('node:assert/strict');
const {matches,readCategories} = require('../plugins/poloniitsm/public/js/poloni-categories-v1.js');
test('nome, acentos e caminho em qualquer ordem',()=>{
  assert.ok(matches('TI > Impressão e Digitalização','digitalizacao TI IMPRESSAO'));
  assert.ok(!matches('TI > Impressão','ti rede'));
});
test('Self-Service somente opções válidas',async()=>{
  const options = [{value:''},{value:'2',disabled:true},{value:'3',hidden:true},{value:'4',text:'Rede'}];
  assert.deepEqual((await readCategories({options})).map(o=>o.id),['4']);
});
test('técnico consulta páginas e grupos sem tocar na requisição do seletor',async()=>{
  const adapter={ajaxOptions:{},_request:42,query({page},done){
    assert.notEqual(this,adapter);
    done({results:[{children:[{id:0},{id:page,text:'Rede'}]}],pagination:{more:page<3}});
  }};
  assert.deepEqual((await readCategories({isConnected:true},adapter)).map(o=>o.id),[1,2,3]);
  assert.equal(adapter._request,42);
});
