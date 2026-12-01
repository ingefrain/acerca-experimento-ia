const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync('public/assets/loyalty-qr.js','utf8');
async function test(mode,hidden=false){
 const calls=[],events={};let selected=null,focused=false;
 const manual={hidden:true,focus(){focused=true}};
 const link={hidden,href:'https://example.test/fidelizacion/negocio/012345678901234567890123456789012345678901234567',focus(){focused=true}};
 const button={hidden:true,disabled:false,addEventListener:(n,f)=>events[n]=f},status={textContent:''};
 const document={querySelector:s=>({'[data-copy-loyalty-url]':button,'#loyalty-public-url':link,'#qr-copy-status':status,'[data-qr-manual]':manual}[s]),createRange:()=>({selectNodeContents:n=>selected=n})};
 const navigator= mode==='absent'?{}:{clipboard:{writeText:async value=>{calls.push(value);if(mode==='denied')throw Error('denied')}}};
 vm.runInNewContext(source,{document,navigator,window:{getSelection:()=>({removeAllRanges(){},addRange(){}})}});
 assert.equal(button.hidden,false);await events.click();assert.equal(button.disabled,false);
 if(mode==='ok'){assert.deepEqual(calls,[link.href]);assert.equal(status.textContent,'Enlace copiado.');assert.equal(focused,false)}
 else if(hidden){assert.equal(link.hidden,true);assert.equal(manual.hidden,false);assert.equal(focused,true);assert.equal(selected,null);assert.match(status.textContent,/manualmente/)}
 else {assert.equal(focused,true);assert.equal(selected,link);assert.match(status.textContent,/seleccionado/)}
}
(async()=>{for(const mode of ['ok','denied','absent']){await test(mode);await test(mode,true);}console.log('OK: copies exact public URL; accessible manual fallback on denied or missing Clipboard API.');})().catch(e=>{console.error(e);process.exitCode=1});
