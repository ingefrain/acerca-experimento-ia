const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const source=fs.readFileSync('public/assets/admin/loyalty-request-dialog.js','utf8');
const tick=()=>new Promise(r=>setImmediate(r));
function harness(){
 const events=new Map(),timers=new Map(),calls=[];let serial=0,blocked=false,busy=false;
 const target=()=>({addEventListener(n,f){if(!events.has(this))events.set(this,{});events.get(this)[n]=f;}});
 const close=Object.assign(target(),{focus(){}}),next=Object.assign(target(),{hidden:true}),message={},content={innerHTML:'',replaceChildren(){this.innerHTML='';}};
 const dialog=Object.assign(target(),{dataset:{visitsUrl:'/admin/loyalty/requests?organization_id=1',bindingsUrl:'/admin/loyalty/bindings?organization_id=1'},open:false,showModal(){this.open=true;},close(){this.open=false;emit(this,'close');},querySelector(s){return s==='[data-request-content]'?content:s==='[data-request-message]'?message:s==='[data-request-next]'?next:s==='[data-request-close]'?close:busy?{}:null;},querySelectorAll(){return []}});
 const document=Object.assign(target(),{hidden:false,documentElement:{style:{}},activeElement:{matches:()=>false,isConnected:true,focus(){}},querySelector:s=>s==='[data-request-dialog]'?dialog:blocked?{}:null,dispatchEvent(){}});
 const window=target(); const emit=(t,n,e={})=>events.get(t)?.[n]?.(e);
 vm.runInNewContext(source,{document,window,location:{href:'http://localhost/admin/loyalty',origin:'http://localhost'},URL,AbortController,CustomEvent:class{},setTimeout(f,ms){timers.set(++serial,{f,ms});return serial;},clearTimeout(i){timers.delete(i)},fetch(url,options){return new Promise(resolve=>calls.push({url:String(url),options,resolve}));}});
 return {dialog,message,content,close,next,document,window,calls,emit,timers,block(v){blocked=v},busy(v){busy=v},arrive(items){emit(document,'loyalty:requests-arrived',{detail:items})},respond(i,html='server form'){calls[i].resolve({ok:true,status:200,redirected:false,json:async()=>({html})})},fire(ms){const [id,t]=[...timers].find(([,t])=>t.ms===ms);timers.delete(id);t.f();}};
}
(async()=>{
 const h=harness();h.arrive([{kind:'visits',id:1}]);assert.equal(h.dialog.open,true);assert.equal(h.calls.length,1);assert.match(h.calls[0].url,/_detail=1/);assert.equal(h.calls[0].options.method,undefined);h.respond(0);await tick();assert.equal(h.content.innerHTML,'server form');
 h.arrive([{kind:'visits',id:1},{kind:'bindings',id:2}]);assert.equal(h.calls.length,1);assert.equal(h.next.hidden,false);h.busy(true);h.emit(h.next,'click');h.emit(h.close,'click');assert.equal(h.dialog.open,true);assert.equal(h.calls.length,1);h.busy(false);h.emit(h.next,'click');assert.equal(h.calls.length,2);h.emit(h.close,'click');h.respond(1,'late');await tick();assert.equal(h.content.innerHTML,'');assert.equal(h.dialog.open,false);
 const q=harness();q.block(true);q.arrive([{kind:'visits',id:3}]);assert.equal(q.dialog.open,false);q.block(false);q.fire(1000);assert.equal(q.dialog.open,true);q.emit(q.window,'pagehide');assert.equal(q.calls[0].options.signal.aborted,true);
 const v=harness();v.document.hidden=true;v.arrive([{kind:'visits',id:4}]);assert.equal(v.calls.length,0);v.document.hidden=false;v.emit(v.document,'visibilitychange');assert.equal(v.calls.length,1);
 console.log('OK: automatic modal, scoped GET, duplicate suppression, queued requests, busy protection, QR/confirmation deferral, visibility, abort and stale-response protection.');
})().catch(e=>{console.error(e);process.exitCode=1});
