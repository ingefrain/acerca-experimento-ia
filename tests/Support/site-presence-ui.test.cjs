const {chromium}=require('playwright');
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const directory=process.env.PRESENCE_PREVIEW_DIRECTORY;
const publicRoot=path.resolve(__dirname,'../../public');

async function timerTests() {
 const vm=require('node:vm');let now=1800000000000,calls=0,status=200,timer,period;
 const events={},store=new Map();const document={hidden:false,querySelector:()=>({dataset:{endpoint:'/presence/heartbeat',ticket:'fixture',csrf:'fixture'}}),addEventListener:(name,fn)=>{events[name]=fn;}};
 vm.runInNewContext(fs.readFileSync(path.join(publicRoot,'assets/presence/heartbeat.js'),'utf8'),{
  document,window:{addEventListener:()=>{}},navigator:{},Date:{now:()=>now},AbortSignal:{timeout:()=>undefined},
  localStorage:{getItem:key=>store.get(key)??null,setItem:(key,value)=>store.set(key,value),removeItem:key=>store.delete(key)},
  setInterval:(fn,ms)=>{timer=fn;period=ms;},
  fetch:async(url,options)=>{calls++;assert.equal(options.headers['X-CSRF-TOKEN'],'fixture');assert.deepEqual(Object.keys(JSON.parse(options.body)),['ticket']);return {status,ok:status===200,redirected:false,json:async()=>({ticket:'renewed'})};}
 });
 await new Promise(resolve=>setImmediate(resolve));assert.equal(calls,1);assert.equal(period,30000);
 now+=31000;await timer();assert.equal(calls,2);
 document.hidden=true;now+=31000;await timer();assert.equal(calls,2);
 document.hidden=false;now+=300001;await timer();assert.equal(calls,2);
 events.pointerdown();await timer();assert.equal(calls,3);
 status=503;now+=31000;await timer();assert.equal(calls,4);
 status=403;now+=31000;await timer();assert.equal(calls,5);
 events.pointerdown();now+=31000;await timer();assert.equal(calls,5);
 console.log('PASS deterministic timer: 30s, hidden, 5min idle, interaction, storage error, invalid session stop');
}

(async()=>{
 await timerTests();
 const browser=await chromium.launch({channel:'msedge',headless:true});
 try {
  for(const width of [320,360,390]){
   const context=await browser.newContext({viewport:{width,height:850},userAgent:'Mozilla/5.0 Presence UI fixture'});
   const page=await context.newPage();let fail=false,malicious=false,calls=0;
   await page.route('**/*',async route=>{
    const url=new URL(route.request().url());
    if(url.pathname.startsWith('/assets/'))return route.fulfill({path:path.join(publicRoot,url.pathname)});
    if(url.pathname==='/admin/activity/status'){
     calls++;if(fail)return route.fulfill({status:503,body:'unavailable'});
     return route.fulfill({json:{reliable:true,total:3,identified:2,anonymous:1,last_signal:1800000000,updated:1800000005,users:[
      {name:'Personal ficticio',organization:'Negocio de demostración',type:'Organizacional',section:'Fidelización',seen:1800000000},
      {name:malicious?'<script>fixture</script>':'Personal interno ficticio',organization:'ACERCA',type:'Interno',section:'Administración',seen:1800000000}]}});
    }
    if(url.pathname==='/admin/activity')return route.fulfill({contentType:'text/html',body:fs.readFileSync(directory+'/monitor.html','utf8')});
    return route.fulfill({status:204,body:''});
   });
   await page.goto('http://localhost/admin/activity',{waitUntil:'domcontentloaded',timeout:60000});await page.getByText('Actividad detectada',{exact:true}).waitFor();
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,`overflow ${width}`);
   assert.equal(await page.locator('[data-total]').textContent(),'3');assert.equal(await page.locator('[data-users] script').count(),0);
   const button=await page.locator('[data-refresh]').boundingBox();assert(button.height>=44);
   await page.screenshot({path:directory+`/presence-${width}.png`,fullPage:true});
   malicious=true;await page.locator('[data-refresh]').click();await page.getByText('<script>fixture</script>',{exact:true}).waitFor();assert.equal(await page.locator('[data-users] script').count(),0);
   fail=true;await page.locator('[data-refresh]').click();await page.getByText('Monitor sin datos confiables',{exact:true}).waitFor();
   assert.equal(await page.locator('[data-total]').textContent(),'—');assert.equal(await page.locator('[data-users] tr').count(),0);
   assert(calls>=2);await context.close();console.log(`PASS monitor ${width}px: layout, touch, escaped names, failed refresh`);
  }
  const context=await browser.newContext({userAgent:'Mozilla/5.0 Presence fixture'});let calls=0,csrf=true;
  await context.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/heartbeat.js')return route.fulfill({path:path.join(publicRoot,'assets/presence/heartbeat.js')});
   if(u.pathname==='/presence/heartbeat'){calls++;csrf&&=route.request().headers()['x-csrf-token']==='fixture';assert.deepEqual(Object.keys(route.request().postDataJSON()),['ticket']);return route.fulfill({json:{ticket:'renewed-fixture'}});}
   return route.fulfill({contentType:'text/html',body:'<!doctype html><html><body><script defer src="/heartbeat.js" data-presence data-endpoint="/presence/heartbeat" data-ticket="fixture" data-csrf="fixture"></script></body></html>'});
  });
  const a=await context.newPage();await a.goto('http://localhost/fixture');await a.waitForFunction(()=>localStorage.getItem('acerca-presence:/presence/heartbeat')!==null);assert.equal(calls,1);
  const b=await context.newPage();await b.goto('http://localhost/fixture');await b.waitForLoadState('networkidle');assert.equal(calls,1,'second tab suppresses immediate duplicate');
  await b.evaluate(()=>{Object.defineProperty(document,'hidden',{configurable:true,get:()=>true});localStorage.removeItem('acerca-presence:/presence/heartbeat');document.dispatchEvent(new Event('visibilitychange'));});
  await b.waitForLoadState('networkidle');assert.equal(calls,1,'hidden page sends nothing');
  await b.evaluate(()=>{Object.defineProperty(document,'hidden',{configurable:true,get:()=>false});document.dispatchEvent(new Event('visibilitychange'));});
  await b.waitForFunction(()=>localStorage.getItem('acerca-presence:/presence/heartbeat')!==null);assert.equal(calls,2);assert(csrf);await b.close();
  await context.close();console.log('PASS heartbeat: cross-tab dedup, hidden/resume, no arbitrary identity, CSRF header');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1)});
