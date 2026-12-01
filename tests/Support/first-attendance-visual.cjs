const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const out=path.resolve(__dirname,'../../docs/asistencia/evidencias/506-ui'),delay=ms=>new Promise(r=>setTimeout(r,ms));
(async()=>{
 const pages=await(await fetch('http://127.0.0.1:9238/json/list')).json();const ws=new WebSocket(pages.find(p=>p.type==='page').webSocketDebuggerUrl);await new Promise(r=>ws.onopen=r);
 let id=0;const pending=new Map();ws.onmessage=e=>{const m=JSON.parse(e.data);if(pending.has(m.id)){const p=pending.get(m.id);pending.delete(m.id);m.error?p.reject(Error(m.error.message)):p.resolve(m.result)}};
 const call=(method,params={})=>new Promise((resolve,reject)=>{const n=++id;pending.set(n,{resolve,reject});ws.send(JSON.stringify({id:n,method,params}))});
 const ev=async expression=>{const x=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(x.exceptionDetails)throw Error(JSON.stringify(x.exceptionDetails));return x.result.value};
 await call('Page.enable');
 const load=async name=>{const url='http://127.0.0.1:8796/docs/asistencia/evidencias/506-ui/'+name+'.html';await call('Page.navigate',{url});for(let i=0;i<80;i++){if(await ev('document.readyState==="complete" && location.href==='+JSON.stringify(url)))return;await delay(100)}throw Error('LOAD_TIMEOUT')};
 const names=fs.readdirSync(out).filter(f=>f.endsWith('.html')).map(f=>f.slice(0,-5)),reports=[];
 for(const width of [1440,390,320]){
  await call('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});
  for(const name of names){
   await load(name);
   assert.ok(await ev('document.documentElement.scrollWidth<=innerWidth'),name+' overflow '+width);
   assert.equal(await ev('[...document.images].every(i=>i.complete&&i.naturalWidth>0)'),true,name+' missing image');
   assert.equal(await ev('document.body.innerText.includes("@include")||document.body.innerText.includes("@endif")'),false,name+' raw Blade');
   if(name==='privacidad-editor')await ev('document.querySelector("#editor").scrollIntoView()');
   if(name==='vinculacion-configuracion')await ev('document.querySelector("details").open=true');
   if(name==='privacidad-administracion'){await ev('document.querySelector("#historial").open=true');await ev('document.querySelector("#historial").scrollIntoView()');}
   const shot=await call('Page.captureScreenshot',{format:'png'});fs.writeFileSync(path.join(out,name+'-'+width+'.png'),Buffer.from(shot.data,'base64'));
   reports.push({name,width,overflow:false,images:true});
  }
 }
 await load('checador');
 // Transport loss exercise: application source keeps one UUID/payload. No synthetic acceptance or backend replacement.
 await ev('window.requests=[];window.fetch=async(u,o)=>{window.requests.push(JSON.parse(o.body));throw new Error("Controlled transport loss")};document.querySelector("select").selectedIndex=1;document.querySelector("button[value=entry]").click()');
 await delay(150);assert.equal(await ev('requests.length'),1);assert.ok(await ev('document.querySelector("#mark-state").textContent.includes("Resultado desconocido")'));
 await ev('document.querySelector("#mark-retry").click()');await delay(150);
 assert.equal(await ev('requests.length'),2);assert.equal(await ev('JSON.stringify(requests[0])===JSON.stringify(requests[1])'),true);
 await load('checador');assert.ok(await ev('document.querySelector("#mark-state").textContent.includes("sin respuesta confirmada")'));
 fs.writeFileSync(path.join(out,'responsive-y-reintentos.json'),JSON.stringify({rendered_laravel_responses:true,reports,transport_loss_retry_same_command:true,pending_survives_reload:true,backend_flow:'FirstAttendanceViewsTest'},null,2));
 await call('Browser.close');ws.close();console.log(JSON.stringify({screenshots:reports.length,transport_checks:3,passed:true}));process.exit(0);
})().catch(e=>{console.error(e);process.exit(1)});
