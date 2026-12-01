const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/assets/admin/loyalty-inbox.js','utf8');
const tick = () => new Promise(resolve => setImmediate(resolve));
function harness(countsOnly=false) {
    const listeners=new Map(), timers=new Map(), calls=[]; let id=0, locked=false, active=0,max=0;
    const target=() => ({addEventListener(type,fn){if(!listeners.has(this))listeners.set(this,new Map());const m=listeners.get(this);if(!m.has(type))m.set(type,[]);m.get(type).push(fn);},removeEventListener(type,fn){const m=listeners.get(this);if(m)m.set(type,(m.get(type)||[]).filter(x=>x!==fn));}});
    const manual=Object.assign(target(),{setAttribute(){},removeAttribute(){}}), message={textContent:''},count={textContent:''},list={innerHTML:'original',contains(){return false;}};
    const dialog={open:false}, modalMessage={textContent:''};
    const noteText={textContent:''}, visitLink={}, bindingLink={};
    const notice={hidden:true,dataset:{pendingIds:JSON.stringify({visits:[1],bindings:[]})},classList:{add(){},remove(){}},querySelector:s=>s==='[data-notice-message]'?noteText:s==='[data-notice-visits]'?visitLink:bindingLink};
    const root=Object.assign(target(),{dataset:countsOnly?{inboxMode:'counts',inboxUrl:'http://localhost/admin/loyalty/qr/pending?organization_id=1'}:{},querySelectorAll(s){return s==='[data-inbox-notice]'?[notice]:[message,modalMessage];},querySelector(s){if(s==='[data-portal-qr-dialog]')return dialog;return s==='[data-inbox-list]'?list:s==='[data-inbox-refresh]'?manual:s==='[data-inbox-status]'?message:s==='[data-inbox-count]'?count:locked?{}:null;}});
    const badges=['visits','bindings'].map(kind=>({dataset:{loyaltyBadge:kind},classList:{toggle(k,v){this.zero=v;}},setAttribute(){}}));
    const document=Object.assign(target(),{hidden:false,activeElement:{},querySelector(s){return s==='[data-loyalty-inbox]'?root:null;},querySelectorAll(){return badges;},dispatchEvent(){}});
    const window=Object.assign(target(),{scrollX:0,scrollY:200,scrollTo(){}});
    const context={document,window,location:{href:'http://localhost/admin/loyalty/requests?organization_id=1&history_page=2',replace(){}},URL,AbortController,CustomEvent:class{},setTimeout(fn,ms){timers.set(++id,{fn,ms});return id;},clearTimeout(i){timers.delete(i);},fetch(url,options){active++;max=Math.max(max,active);return new Promise((resolve,reject)=>{const end=fn=>value=>{active--;fn(value);};calls.push({url:String(url),options,resolve:end(resolve),reject:end(reject)});options.signal.addEventListener('abort',end(reject),{once:true});});}};
    vm.runInNewContext(source,context);
    const emit=(t,e,data={})=>(listeners.get(t)?.get(e)||[]).slice().forEach(fn=>fn(data));
    return {badges,notice,noteText,dialog,modalMessage,calls,timers,list,message,document,window,root,manual,context,lock(v){locked=v;},max:()=>max,emit,manualClick(){emit(manual,'click',{preventDefault(){}});},fire(ms){const entry=[...timers].find(([,t])=>t.ms===ms);assert.ok(entry,`timer ${ms}`);timers.delete(entry[0]);entry[1].fn();},ok(i,html='new',ids={visits:[1],bindings:[]}){calls[i].resolve({status:200,ok:true,redirected:false,json:async()=>countsOnly?{visits:1,bindings:2,count:3,pending_ids:ids}:({html,count:1,pending_ids:ids})});}};
}
(async()=>{
 const h=harness(); h.fire(15000); h.manualClick(); assert.equal(h.calls.length,1); h.ok(0); await tick(); h.ok(1); await tick(); assert.equal(h.notice.hidden,true); assert.equal(h.badges[0].textContent,'1'); assert.equal(h.badges[1].textContent,'0'); assert.equal(h.badges[1].classList.zero,true); assert.equal(h.max(),1); assert.match(h.calls[0].url,/history_page=2/);
 h.fire(15000); h.ok(2,'new',{visits:[1,2],bindings:[]}); await tick(); assert.equal(h.notice.hidden,false); assert.match(h.noteText.textContent,/Nueva solicitud/); h.fire(8000); h.fire(200); assert.equal(h.notice.hidden,true);
 h.fire(15000); h.ok(3,'new',{visits:[1,2],bindings:[]}); await tick(); assert.equal(h.notice.hidden,true);
 h.lock(true); h.fire(15000); h.ok(4,'do not replace',{visits:[1,2],bindings:[8]}); await tick(); assert.equal(h.list.innerHTML,'new'); assert.match(h.noteText.textContent,/Nuevo cliente/); h.lock(false);
 h.document.hidden=true; h.emit(h.document,'visibilitychange'); h.document.hidden=false; h.emit(h.document,'visibilitychange'); h.ok(5); await tick(); assert.equal(h.max(),1);
 h.fire(15000); h.calls[6].reject(new Error()); await tick(); h.fire(30000); h.calls[7].reject(new Error()); await tick(); h.fire(60000); h.ok(8); await tick();
 vm.runInNewContext(source,h.context); h.emit(h.window,'pagehide'); assert.equal(h.timers.size,0);
 const c=harness(true); c.fire(15000); assert.equal(c.message.textContent,''); c.ok(0); await tick(); c.dialog.open=true; c.emit(c.root,'loyalty:qr-open'); c.ok(1,'',{visits:[1,3],bindings:[4]}); await tick(); assert.equal(c.dialog.open,true); assert.equal(c.list.innerHTML,'original'); assert.equal(c.notice.hidden,false); assert.equal(c.message.textContent,''); c.dialog.open=false; c.emit(c.root,'loyalty:qr-close'); c.fire(15000); c.ok(2); await tick();
 const session=harness();session.manualClick();session.calls[0].resolve({status:401,ok:false});await tick();assert.equal(session.timers.size,0);
 const timeout=harness();timeout.manualClick();timeout.fire(10000);await tick();assert.ok([...timeout.timers.values()].some(t=>t.ms===30000));
 console.log('OK: baseline IDs, new IDs, no repeated notices, QR open/closed polling, preserved confirmation, context, single flight, visibility, backoff, teardown and expired session.');
})().catch(error=>{console.error(error);process.exitCode=1;});
