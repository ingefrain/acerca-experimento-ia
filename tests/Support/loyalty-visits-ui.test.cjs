const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync('public/assets/loyalty-visits.js', 'utf8');
function fixture(online=true){
 const events={}, network={hidden:true}, sending={hidden:true}, button={disabled:false}, navigations=[];
 const form={attributes:{},addEventListener:(n,f)=>events[n]=f,setAttribute(n,v){this.attributes[n]=v},querySelector:()=>button};
 const document={querySelector:s=>({'[data-public-visit-form]':form,'[data-visit-network]':network,'[data-visit-sending]':sending}[s])};
 const navigator={onLine:online};
 vm.runInNewContext(source,{document,navigator,window:{addEventListener:(n,f)=>events[n]=f},location:{href:'/visitas',replace:x=>navigations.push(x)}});
 return {events,network,sending,button,form,navigator,navigations};
}
let f=fixture(false),blocked=0;
f.events.submit({preventDefault(){blocked++}});assert.equal(blocked,1);assert.equal(f.button.disabled,false);assert.equal(f.network.hidden,false);
f=fixture();blocked=0;f.events.submit({preventDefault(){blocked++}});assert.equal(blocked,0);assert.equal(f.button.disabled,true);assert.equal(f.form.attributes['aria-busy'],'true');assert.equal(f.sending.hidden,false);
f.events.submit({preventDefault(){blocked++}});assert.equal(blocked,1);
f.navigator.onLine=false;f.events.offline();f.navigator.onLine=true;f.events.online();assert.equal(f.button.disabled,true);
f.events.pageshow({persisted:true});assert.deepEqual(f.navigations,['/visitas']);
console.log('OK: offline prevents POST; one submission; busy state; reconnect never unlocks unknown result; BFcache recovers by GET.');
