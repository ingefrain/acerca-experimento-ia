const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const out=path.resolve(__dirname,'../../docs/asistencia/evidencias/503-ui'),delay=ms=>new Promise(r=>setTimeout(r,ms));
(async()=>{const pages=await(await fetch('http://127.0.0.1:9236/json/list')).json();const ws=new WebSocket(pages.find(p=>p.type==='page').webSocketDebuggerUrl);await new Promise(r=>ws.onopen=r);let id=0;const pending=new Map();
ws.onmessage=e=>{const m=JSON.parse(e.data);if(pending.has(m.id)){const p=pending.get(m.id);pending.delete(m.id);m.error?p.reject(Error(m.error.message)):p.resolve(m.result)}};
const call=(method,params={})=>new Promise((resolve,reject)=>{const n=++id;pending.set(n,{resolve,reject});ws.send(JSON.stringify({id:n,method,params}))});
const ev=async expression=>{const x=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(x.exceptionDetails)throw Error(JSON.stringify(x.exceptionDetails));return x.result.value};
await call('Page.enable');
const load=async url=>{await call('Page.navigate',{url});for(let i=0;i<100;i++){if(await ev('document.readyState==="complete" && location.href==='+JSON.stringify(url)))return;await delay(100)}throw Error('LOAD_TIMEOUT')};
const click=async label=>assert.equal(await ev("(()=>{const b=[...document.querySelectorAll('button')].find(b=>b.textContent==="+JSON.stringify(label)+");if(!b)return false;b.click();return true})()"),true);
const reports=[];
for(const width of [1440,390,320]){
 await call('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});
 await load('http://127.0.0.1:8793/docs/asistencia/ux/prototipo/index.html');
 for(const role of ['Trabajador','Residente','Administrador']){
  await ev("document.querySelector('#role').value="+JSON.stringify(role)+";document.querySelector('#role').dispatchEvent(new Event('change'))");
  const names=await ev('[...document.querySelectorAll("#nav a")].map(a=>a.textContent)');
  for(const name of names){await ev("document.querySelectorAll('#nav a')["+names.indexOf(name)+"].click()");const scroll=await ev('document.documentElement.scrollWidth');assert.ok(scroll<=width,role+' '+name+' overflow '+width+' '+await ev('JSON.stringify([...document.querySelectorAll("body *")].filter(e=>e.getBoundingClientRect().right>innerWidth+1).slice(0,8).map(e=>[e.tagName,e.className,e.getBoundingClientRect().width]))'));reports.push({role,name,width,scroll})}
  await ev("go("+JSON.stringify(role==='Trabajador'?'Checar':role==='Residente'?'Terminal':'Dashboard')+")");
  const shot=await call('Page.captureScreenshot',{format:'png'});fs.writeFileSync(path.join(out,role+'-'+width+'.png'),Buffer.from(shot.data,'base64'));
 }
 for(const name of ['inicio','pendiente','revocada','historico']){
  await load('http://127.0.0.1:8793/docs/asistencia/evidencias/503-ui/'+name+'.html');
  assert.ok(await ev('document.documentElement.scrollWidth<=innerWidth'),name+' overflow '+width);
  const shot=await call('Page.captureScreenshot',{format:'png'});fs.writeFileSync(path.join(out,name+'-'+width+'.png'),Buffer.from(shot.data,'base64'));reports.push({page:name,width,scroll:await ev('document.documentElement.scrollWidth')});
 }
}
await load('http://127.0.0.1:8793/docs/asistencia/ux/prototipo/index.html');
await click('Entrar como Persona Demo');await click('Horizonte');await click('Continuar a navegador');await click('Simular vinculación automática');await click('Ir a checar');
for(const kind of ['Entrada','Descanso','Regreso','Salida'])await click('Simular '+kind);
assert.equal(await ev('state.events.length'),4);await ev("event('Regreso')");assert.equal(await ev('state.events.length'),4);
await click('Ver comprobante');await click('Consultar historial');await click('Solicitar aclaración');
await ev("document.querySelector('#panel input').value='Salida para revisión ficticia';document.querySelector('#panel form').requestSubmit()");
assert.equal(await ev('state.clarifications.length'),1);await click('Revisar reporte');await click('Manifestar conformidad simulada');await click('Cancelar');assert.equal(await ev('state.manifestation'),'Sin manifestación');
await click('Manifestar conformidad simulada');await click('Confirmar simulación');assert.equal(await ev('state.manifestation'),'Conformidad simulada v1');
await ev("go('Empresas')");await click('Río Claro');await ev("go('Checar')");await click('Simular Entrada');assert.equal(await ev('state.events.length'),4);
await ev("document.querySelector('#role').value='Residente';document.querySelector('#role').dispatchEvent(new Event('change'));go('Captura local')");
await click('Simular Entrada');assert.equal(await ev('state.queue.length'),0);
await ev("go('Preparación offline')");await click('Simular preparación online');await click('Simular Entrada');assert.equal(await ev('state.queue.length'),1);
await ev("go('Sincronización')");await click('Simular sincronización');await click('Simular sincronización');assert.equal(await ev('state.queue.length'),0);assert.equal(await ev('state.events.length'),5);
await ev("go('QR dinámico')");await click('Alternar conexión simulada');assert.equal(await ev("document.querySelector('.qr-demo').textContent"),'QR no disponible sin conexión');
await click('Reiniciar');await click('Confirmar simulación');assert.equal(await ev('state.events.length'),0);
fs.writeFileSync(path.join(out,'navegacion-responsive.json'),JSON.stringify({reports,interaction_checks:11,passed:true},null,2));
await call('Browser.close');ws.close();console.log(JSON.stringify({responsive:reports.length,interaction_checks:11,passed:true}));process.exit(0);
})().catch(e=>{console.error(e);process.exit(1)});
