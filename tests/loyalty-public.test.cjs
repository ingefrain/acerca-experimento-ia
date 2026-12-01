const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/assets/admin/loyalty-public.js', 'utf8');
function view(events, reduced=false) {
 const timeouts=[],pieces=[],listeners={};
 const trigger={hidden:true,isConnected:true,focus(){document.activeElement=this;},addEventListener(name,fn){this[name]=fn;}};
 const close={focus(){document.activeElement=this;},addEventListener(name,fn){this[name]=fn;}};
 const notice={dataset:{},open:false,querySelector:()=>close,classList:{add(){},remove(){}},showModal(){this.open=true;},close(){this.open=false;listeners.close();},addEventListener(name,fn){listeners[name]=fn;},appendChild(x){this.confetti=x;}};
 const document={activeElement:null,body:{},getElementById:()=>({textContent:JSON.stringify({events})}),querySelector:s=>s==='[data-open-rewards]'?trigger:notice,createElement:()=>({style:{setProperty(){}},setAttribute(){},appendChild(x){pieces.push(x);},remove(){this.removed=true;}})};
 document.activeElement=document.body;
 const context={document,window:{matchMedia:()=>({matches:reduced}),setTimeout:(fn,delay)=>timeouts.push({fn,delay})}};
 vm.runInNewContext(source,context);
 return {notice,trigger,close,document,timeouts,pieces,context};
}
test('first visit and reload open dialog; confetti ends without dismissing information',()=>{
 for(let i=0;i<2;i++) { const v=view([{description:'Premio'}]);assert.equal(v.notice.open,true);assert.equal(v.document.activeElement,v.close);assert.equal(v.pieces.length,36);assert.equal(v.timeouts[0].delay,2500);v.timeouts[0].fn();assert.equal(v.notice.open,true);assert.equal(v.notice.confetti.removed,true); }
});
test('close restores focus and manual reopen never repeats confetti',()=>{
 const v=view([{description:'Premio'}]);v.close.click();assert.equal(v.notice.open,false);assert.equal(v.document.activeElement,v.trigger);v.trigger.click();assert.equal(v.notice.open,true);v.notice.close();assert.equal(v.document.activeElement,v.trigger);assert.equal(v.timeouts.length,1);
 vm.runInNewContext(source,v.context);assert.equal(v.timeouts.length,1);
});
test('multiple rewards use one dialog and one animation',()=>{
 const v=view([{description:'Uno'},{description:'Dos'}]);assert.equal(v.notice.open,true);assert.equal(v.timeouts.length,1);
});
test('no available rewards do not open or expose trigger',()=>{
 const v=view([]);assert.equal(v.notice.open,false);assert.equal(v.trigger.hidden,true);assert.equal(v.pieces.length,0);
});
test('reduced motion opens accessible dialog without confetti',()=>{
 const v=view([{description:'Premio'}],true);assert.equal(v.notice.open,true);assert.equal(v.document.activeElement,v.close);assert.equal(v.pieces.length,0);assert.equal(v.timeouts.length,0);
});
