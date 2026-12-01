const assert=require('node:assert/strict'), fs=require('node:fs'), vm=require('node:vm');
const source=fs.readFileSync('public/assets/admin/loyalty-portal-qr.js','utf8');
function setup(supported=true) {
 const events=[], handlers={}, close={focus(){events.push('focus-close');}},opener={hidden:true,addEventListener(k,fn){handlers[k]=fn;},focus(){events.push('focus-opener');}},fallback={hidden:false};
 const root={dispatchEvent(e){events.push(e.type);}};
 const dialog={dataset:{},open:false,scrollTop:90,showModal:supported?function(){this.open=true;events.push('show');}:undefined,closest(){return root;},querySelector(){return close;},addEventListener(k,fn){handlers['dialog-'+k]=fn;}};
 const document={documentElement:{style:{overflow:'auto'}},querySelector(s){return s==='[data-portal-qr-dialog]'?dialog:s==='[data-portal-qr-open]'?opener:fallback;}};
 const context={document,window:{scrollX:0,scrollY:120,scrollTo(x,y){assert.equal(x,0);assert.equal(y,120);}},CustomEvent:class {constructor(type){this.type=type;}}};vm.runInNewContext(source,context);return {events,handlers,dialog,document,opener,fallback,context};
}
const h=setup();assert.equal(h.opener.hidden,false);assert.equal(h.fallback.hidden,true);h.handlers.click();assert.equal(h.dialog.open,true);assert.equal(h.dialog.scrollTop,0);assert.equal(h.document.documentElement.style.overflow,'hidden');assert.deepEqual(h.events,['show','focus-close','loyalty:qr-open']);h.handlers.click();assert.equal(h.events.length,3);h.dialog.open=false;h.handlers['dialog-close']();assert.equal(h.document.documentElement.style.overflow,'auto');assert.deepEqual(h.events.slice(-2),['focus-opener','loyalty:qr-close']);vm.runInNewContext(source,h.context);assert.equal(h.events.length,5);
const unsupported=setup(false);assert.equal(unsupported.opener.hidden,true);assert.equal(unsupported.fallback.hidden,false);
console.log('OK: QR modal opens once, scroll lock/restoration, focus return, polling events and direct-page fallback.');

const first={closest:()=>null,getClientRects:()=>[1],focus(){h.document.activeElement=this;}},last={closest:()=>null,getClientRects:()=>[1],focus(){h.document.activeElement=this;}};
h.dialog.querySelectorAll=()=>[first,last];h.document.activeElement=last;let prevented=false;h.handlers['dialog-keydown']({key:'Tab',shiftKey:false,preventDefault(){prevented=true;}});assert.equal(prevented,true);assert.equal(h.document.activeElement,first);
h.handlers['dialog-keydown']({key:'Tab',shiftKey:true,preventDefault(){}});assert.equal(h.document.activeElement,last);
