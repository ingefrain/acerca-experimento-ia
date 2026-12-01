'use strict';
(() => {
 const selection=document.querySelector('#labor-period');
 if(selection)selection.elements.employment_id.addEventListener('change',()=>{if(selection.elements.employment_id.value)selection.requestSubmit();});
 const form=document.querySelector('#labor-mark');if(!form)return;
 const state=document.querySelector('#mark-state'),retry=document.querySelector('#mark-retry');
 const fresh=document.querySelector('#mark-new');
 const key='acerca-online-command:'+form.dataset.context;
 let pending=null,busy=false;
 try{pending=JSON.parse(sessionStorage.getItem(key)||'null');}catch(_){}
 const save=()=>{try{pending?sessionStorage.setItem(key,JSON.stringify(pending)):sessionStorage.removeItem(key);}catch(_){}};
 const lock=()=>{window.AcercaNavigation?.set('personal-mark',busy?'Hay un checado en curso; espera el comprobante.':pending?'Hay un checado con respuesta desconocida; conserva el comando para recuperarlo.':null);for(const b of form.querySelectorAll('button'))b.disabled=busy||!!pending;if(selection)for(const field of selection.elements)field.disabled=busy||!!pending;retry.hidden=!pending;retry.disabled=busy;window.acercaGeoPreview?.lock(busy||!!pending);};
 const send=async()=>{
  if(!pending||busy)return;busy=true;fresh.hidden=true;lock();state.dataset.result='sending';state.textContent='Enviando; todavía no hay comprobante.';
  try{
   const payload={...pending,_token:form.elements._token.value};
   const result=await fetch(form.action,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':form.elements._token.value},body:JSON.stringify(payload),signal:AbortSignal.timeout(15000)});
   const data=await result.json();
   if(result.ok&&data.receipt_url){pending=null;save();form.elements.command_id.value=crypto.randomUUID();const wrap=form.querySelector('.attendance-actions');wrap.replaceChildren();wrap.dataset.actionCount=data.attendance.actions.length;for(const kind of data.attendance.actions){const b=document.createElement('button');b.name='kind';b.value=kind;b.textContent=({entry:'Registrar entrada',break_start:'Iniciar descanso',break_end:'Finalizar descanso',exit:'Registrar salida'})[kind];wrap.append(b);}const current=document.querySelector('[data-attendance-state]');current.dataset.attendanceState=data.attendance.name;current.querySelector('strong').textContent=data.attendance.label;let since=current.querySelector('span');if(data.attendance.since){if(!since){since=document.createElement('span');current.append(since);}since.textContent=data.attendance.time_label+': '+data.attendance.since;}else since?.remove();document.querySelector('[data-receipt-command]')?.remove();state.dataset.result=data.result;state.textContent=data.event_label+' · '+(data.result==='applied'?'Registro confirmado':'Declaración recibida, pendiente de revisión');const link=document.createElement('a');link.href=data.receipt_url;link.className='attendance-receipt-link';link.textContent='Ver comprobante';state.append(link);window.dispatchEvent(new Event('acerca:mark-confirmed'));return;}
   if(result.ok||result.status>=500)throw Error('unknown');
   state.dataset.result='rejected';state.textContent='Rechazo técnico: '+(data.message||'No se pudo registrar. Solicita revisión al responsable.')+' No representa una ausencia.';
   fresh.hidden=false;
   // Keep the exact command on authorization failures; never silently issue a new UUID after an uncertain result.
  }catch(_){state.dataset.result='unknown';state.textContent='Resultado desconocido: no recibimos un comprobante. Conservamos el mismo comando para consultar o reintentar. No se confirma ni se considera una ausencia.';}
  finally{busy=false;lock();}
 };
 form.addEventListener('submit',async event=>{
  event.preventDefault();if(busy||pending||!event.submitter||event.submitter.name!=='kind')return;
  pending=Object.fromEntries(new FormData(form));delete pending._token;
  pending.kind=event.submitter.value;pending.declared_at=new Date().toISOString();
  const context=JSON.parse(form.dataset.geolocation||'null');
  if(context){busy=true;lock();state.textContent='Consultando ubicación puntual…';pending.geo=await window.acercaLocation(context);window.acercaGeoPreview?.show(context,pending.geo);busy=false;}
  save();send();
 });
 retry.addEventListener('click',send);
 fresh.addEventListener('click',()=>{if(busy)return;if(!confirm('Esto sólo descarta el intento local rechazado. No borra ningún registro del servidor. ¿Revisar el lugar y continuar?'))return;pending=null;save();lock();location.reload();});
 if(pending){state.dataset.result='unknown';state.textContent='Hay un checado sin respuesta confirmada. Consulta o reintenta el mismo comando.';}
 window.addEventListener('acerca:navigation-ready',lock);lock();
})();
