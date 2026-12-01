const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const source=fs.readFileSync('public/assets/loyalty-sound.js','utf8');
const tick=()=>new Promise(r=>setImmediate(r));
function fixture(saved=false,available=true,blocked=false,preview=false){
 const events={},button={attrs:{},hasAttribute(){return preview},setAttribute(k,v){this.attrs[k]=v},addEventListener(n,f){this.click=f}},status={};const peaks=[],notes=[];let sounds=0,contexts=0,clock=0,stored=saved?'1':'0';
 class Audio {constructor(){contexts++;this.state='suspended';this.currentTime=0;}resume(){if(blocked)return Promise.reject(new Error('blocked'));this.state='running';return Promise.resolve()}suspend(){this.state='suspended';return Promise.resolve()}close(){return Promise.resolve()}createOscillator(){return{frequency:{setValueAtTime(v){notes.push(v)}},connect(){},disconnect(){},start(){sounds++},stop(){}}}createGain(){return{gain:{setValueAtTime(){},linearRampToValueAtTime(v){peaks.push(v)}},connect(){},disconnect(){}}}}
 const document={hidden:false,currentScript:{dataset:{soundScope:'admin:1'}},querySelectorAll:s=>s==='[data-loyalty-sound]'?[button]:[status],addEventListener:(n,f)=>events[n]=f};
 const window={AudioContext:available?Audio:undefined,addEventListener:(n,f)=>events[n]=f};
 vm.runInNewContext(source,{document,window,localStorage:{getItem:()=>stored,setItem:(k,v)=>stored=v},Date:{now:()=>clock}});
 return{document,window,button,status,events,peaks,notes,sounds:()=>sounds,contexts:()=>contexts,advance(){clock+=6000},stored:()=>stored};
}
(async()=>{
 const h=fixture();assert.equal(h.contexts(),0);h.window.LoyaltySound.notify();assert.equal(h.sounds(),0);await h.button.click({isTrusted:false});assert.equal(h.contexts(),0);
 await h.button.click({isTrusted:true});assert.equal(h.stored(),'1');assert.equal(h.sounds(),1);assert.deepEqual(h.notes,[784,1046.5]);assert.deepEqual(h.peaks,[.22,0,.22,0]);h.window.LoyaltySound.notify();assert.equal(h.sounds(),1);h.advance();h.window.LoyaltySound.notify();assert.equal(h.sounds(),2);
 h.advance();h.document.hidden=true;h.window.LoyaltySound.notify();assert.equal(h.sounds(),2);h.document.hidden=false;await h.button.click({isTrusted:true});h.window.LoyaltySound.notify();assert.equal(h.sounds(),2);assert.equal(h.stored(),'0');
 const restored=fixture(true);assert.equal(restored.sounds(),0);restored.window.LoyaltySound.notify();assert.equal(restored.sounds(),0);restored.events.pointerdown({isTrusted:true,target:{closest:()=>null}});await tick();restored.window.LoyaltySound.notify();assert.equal(restored.sounds(),1);restored.events.pagehide();restored.advance();restored.window.LoyaltySound.notify();assert.equal(restored.sounds(),1);
 restored.events.pageshow({persisted:true});restored.events.pointerdown({isTrusted:true,target:{closest:()=>null}});await tick();restored.window.LoyaltySound.notify();assert.equal(restored.sounds(),2);
 const demo=fixture(false,true,false,true);await demo.button.click({isTrusted:true});await demo.button.click({isTrusted:true});assert.equal(demo.sounds(),1);assert.equal(demo.stored(),'0');assert.equal(demo.button.attrs['aria-pressed'],'false');assert.equal(demo.button.attrs['aria-label'],'Activar y probar sonido');await demo.button.click({isTrusted:true});assert.equal(demo.sounds(),2);assert.equal(demo.stored(),'1');assert.equal(demo.button.attrs['aria-label'],'Desactivar sonido');
 const blocked=fixture(false,true,true);await blocked.button.click({isTrusted:true});assert.equal(blocked.stored(),'0');assert.equal(blocked.button.attrs['aria-checked'],'false');assert.equal(blocked.sounds(),0);
 const no=fixture(true,false);assert.equal(no.button.disabled,true);assert.match(no.status.textContent,/no permite/);
 console.log('OK: sound opt-in, trusted gesture, per-browser preference, suspended context, throttling, hidden page, disable and disposal.');
})().catch(e=>{console.error(e);process.exitCode=1});
