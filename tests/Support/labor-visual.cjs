// Visual QA of exported fictitious responses only. No live Laravel application or database.
const fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'docs/asistencia/evidencias/'+(process.env.LABOR502_UI_VARIANT==='identity'?'502-ui-identidad':'502-ui'));
const pause=ms=>new Promise(r=>setTimeout(r,ms));
(async()=>{
  const targets=await (await fetch('http://127.0.0.1:9228/json/list')).json();
  const target=targets.find(t=>t.type==='page' && (t.url==='about:blank'||t.url.startsWith('http://127.0.0.1:8786/')));
  if(!target)throw Error('No isolated preview target.');
  const ws=new WebSocket(target.webSocketDebuggerUrl),pending=new Map();let sequence=0;
  await new Promise((resolve,reject)=>{ws.onopen=resolve;ws.onerror=reject});
  ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id&&pending.has(m.id)){const p=pending.get(m.id);pending.delete(m.id);m.error?p.reject(Error(m.error.message)):p.resolve(m.result)}};
  const call=(method,params={})=>new Promise((resolve,reject)=>{const id=++sequence;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}))});
  const evaluate=async expression=>(await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true})).result.value;
  await call('Page.enable');await call('Page.bringToFront');await call('Emulation.setFocusEmulationEnabled',{enabled:true});const reports=[];
  for(const width of [1440,390,320])for(const page of ['empleados','patronales','patronal','ficha','historial','asociacion','personal']){
    await call('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});
    await call('Page.navigate',{url:'http://127.0.0.1:8786/'+page});
    for(let i=0;i<80;i++){if(await evaluate("document.readyState==='complete' && location.pathname==='/"+page+"'"))break;await pause(100)}
    await evaluate('document.fonts.ready.then(()=>true)');
    let numberModes=null;
    if(page==='empleados' && process.env.LABOR502_UI_VARIANT==='identity'){
      numberModes=[];
      for(const mode of ['automatic','manual','reservation','automatic']){
        const state=await evaluate(`(()=>{const f=document.querySelector('[data-labor-number-form]'),s=f.querySelector('[name="number_mode"]');s.value=${JSON.stringify(mode)};s.dispatchEvent(new Event('change',{bubbles:true}));return {mode:s.value,fields:[...f.querySelectorAll('[data-number-field]')].map(g=>({mode:g.dataset.numberField,hidden:g.hidden,disabled:g.querySelector('input,select').disabled,required:g.querySelector('input,select').required})),sent:[...new FormData(f).keys()]}})()`);
        numberModes.push(state);
        if(state.fields.some(f=>f.hidden!==(f.mode!==mode)||f.disabled!==(f.mode!==mode)||f.required!==(f.mode===mode)))throw Error('Incorrect number field visibility or submission');
        if(mode!=='automatic'){
          const height=await evaluate('document.documentElement.scrollHeight');
          const shot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip:{x:0,y:0,width,height:Math.min(height,6000),scale:1}});
          fs.writeFileSync(path.join(out,'alta-'+mode+'-'+width+'.png'),Buffer.from(shot.data,'base64'));
        }
      }
    }
    const metrics=await evaluate(`({width:innerWidth,scroll:document.documentElement.scrollWidth,height:document.documentElement.scrollHeight,
      overflowing:[...document.querySelectorAll('main *,header *')].filter(e=>e.getBoundingClientRect().width>0&&e.getBoundingClientRect().right>innerWidth+1).slice(0,8).map(e=>({tag:e.tagName,class:e.className}))})`);
    const summary=await evaluate("(()=>{let s=document.querySelector('.labor-page details summary');if(!s)return false;s.focus();return true})()");
    let keyboard=null;
    if(summary){
      const enter=async()=>{await call('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',text:'\r',unmodifiedText:'\r',windowsVirtualKeyCode:13,nativeVirtualKeyCode:13});await call('Input.dispatchKeyEvent',{type:'keyUp',key:'Enter',code:'Enter',windowsVirtualKeyCode:13})};
      await enter();await pause(100);const opened=await evaluate("document.querySelector('.labor-page details').open");
      await enter();await pause(100);const closed=await evaluate("!document.querySelector('.labor-page details').open");keyboard={opened,closed};
    }
    await evaluate('window.scrollTo(0,0)');
    const capture=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip:{x:0,y:0,width,height:Math.min(metrics.height,6000),scale:1}});
    const label=width===1440?'escritorio':width===390?'movil':'movil-320';
    fs.writeFileSync(path.join(out,page+'-'+label+'.png'),Buffer.from(capture.data,'base64'));
    reports.push({page,viewport:width,...metrics,keyboard,numberModes});console.log(page+' '+width+' scroll='+metrics.scroll);
  }
  fs.writeFileSync(path.join(out,'validacion-visual.json'),JSON.stringify(reports,null,2));
  ws.close();
  if(reports.some(r=>r.width!==r.viewport||r.scroll>r.viewport||(r.keyboard&&(!r.keyboard.opened||!r.keyboard.closed))))process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1});
