const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const source=fs.readFileSync('public/assets/loyalty-consumer-poll.js','utf8'),tick=()=>new Promise(r=>setImmediate(r));
function fixture(kind='visit'){
 const timers=new Map(),events={},calls=[],navigations=[];let n=0,active=0,max=0;
 const notice={hidden:true,textContent:''},wait={hidden:false},retry={hidden:true};
 const root={dataset:{pollKind:kind,pollId:'7',pollUrl:'http://localhost/status'},querySelector:s=>s==='[data-consumer-notice]'?notice:retry,querySelectorAll:()=>[wait]};
 const document={hidden:false,querySelector:()=>root,addEventListener:(k,f)=>events[k]=f};
 const context={document,window:{addEventListener:(k,f)=>events[k]=f},location:{href:'http://localhost/status',replace:u=>navigations.push(u)},URL,AbortController,setTimeout(f,ms){timers.set(++n,{f,ms});return n;},clearTimeout(id){timers.delete(id)},fetch(u,o){active++;max=Math.max(max,active);return new Promise((resolve,reject)=>{calls.push({u,o,resolve:v=>{active--;resolve(v)},reject:e=>{active--;reject(e)}});o.signal.addEventListener('abort',()=>{active--;reject(new Error('abort'))},{once:true});});}};
 vm.runInNewContext(source,context);
 return {timers,events,calls,navigations,notice,wait,retry,root,document,context,max:()=>max,fire(ms){let x=[...timers].find(([,t])=>t.ms===ms);assert.ok(x,'timer '+ms);timers.delete(x[0]);x[1].f()},ok(i,status='pending',id=7){calls[i].resolve({ok:true,status:200,redirected:false,json:async()=>({id,status})})}};
}
(async()=>{
 for(const kind of ['visit','binding'])for(const state of (kind==='visit'?['approved','rejected','expired']:['authorized','rejected','expired'])){
  const h=fixture(kind);assert.equal(h.calls.length,0);h.fire(15000);h.ok(0);await tick();assert.equal(h.notice.hidden,true);h.fire(15000);h.ok(1,state);await tick();assert.equal(h.wait.hidden,true);assert.equal(h.notice.hidden,false);
  if(['approved','authorized'].includes(state)){h.fire(1200);assert.equal(h.navigations.length,1);}else{assert.equal(h.navigations.length,0);assert.equal(h.retry.hidden,false);}
  h.events.online();assert.equal(h.calls.length,2);assert.equal(h.timers.size,0);
 }
 const h=fixture();h.document.hidden=true;h.events.visibilitychange();assert.equal(h.timers.size,0);h.document.hidden=false;h.events.visibilitychange();h.events.online();assert.equal(h.calls.length,1);h.ok(0);await tick();h.ok(1);await tick();assert.equal(h.max(),1);
 h.fire(15000);h.calls[2].reject(new Error());await tick();h.fire(30000);h.calls[3].reject(new Error());await tick();h.fire(60000);h.ok(4);await tick();vm.runInNewContext(source,h.context);assert.equal(h.timers.size,1);h.fire(15000);h.document.hidden=true;h.events.visibilitychange();await tick();assert.equal(h.timers.size,0);h.document.hidden=false;h.events.visibilitychange();h.ok(6);await tick();h.events.pagehide();assert.equal(h.timers.size,0);
 const wrong=fixture();wrong.fire(15000);wrong.ok(0,'approved',99);await tick();assert.equal(wrong.navigations.length,0);assert.ok([...wrong.timers.values()].some(t=>t.ms===30000));
 const lost=fixture();lost.fire(15000);lost.fire(10000);await tick();assert.ok([...lost.timers.values()].some(t=>t.ms===30000));
 const denied=fixture();denied.fire(15000);denied.calls[0].resolve({ok:false,status:403});await tick();assert.equal(denied.timers.size,0);assert.equal(denied.navigations.length,0);
 const css=fs.readFileSync('public/assets/loyalty-notices.css','utf8');assert.match(css,/prefers-reduced-motion:reduce/);assert.match(css,/min-height:48px/);
 console.log('OK: six terminal transitions, one approval navigation, no rejection celebration, retry options, visibility, single flight, backoff, timeout, wrong identity, permissions, teardown and reduced motion.');
})().catch(e=>{console.error(e);process.exitCode=1});
