"use strict";
window.acercaLocation=async function(context){
 if(!context)return null;
 return new Promise(resolve=>{
  let completed=false;const timer=setTimeout(()=>finish({status:'timeout',token:context.token}),context.timeout*1000+1000);
  const finish=value=>{if(completed)return;completed=true;clearTimeout(timer);resolve(value);};
  if(!navigator.geolocation){finish({status:'unavailable',token:context.token});return;}
  navigator.geolocation.getCurrentPosition(p=>finish({status:'ok',token:context.token,latitude:p.coords.latitude,longitude:p.coords.longitude,accuracy:p.coords.accuracy,acquired_at:new Date(p.timestamp).toISOString()}),e=>finish({status:e.code===1?'denied':e.code===3?'timeout':'unavailable',token:context.token}),{enableHighAccuracy:true,maximumAge:0,timeout:context.timeout*1000});
 });
};

(() => {
 const root=document.querySelector('[data-geo-preview]');if(!root)return;
 const form=document.querySelector('#geo-fence'),mark=document.querySelector('#labor-mark');
 const status=root.querySelector('[data-geo-status]'),metrics=root.querySelector('[data-geo-metrics]'),svg=root.querySelector('svg'),consult=root.querySelector('[data-geo-consult]');
 let context=mark?JSON.parse(mark.dataset.geolocation||'null'):null,sample=null,locked=false,expiry;
 const numeric=v=>v!==null&&v!==undefined&&v!==''&&Number.isFinite(Number(v));
 const radians=n=>n*Math.PI/180;
 const distance=(a,b)=>{const x=Math.sin(radians(b.latitude-a.latitude)/2)**2+Math.cos(radians(a.latitude))*Math.cos(radians(b.latitude))*Math.sin(radians(b.longitude-a.longitude)/2)**2;return 6371008.8*2*Math.asin(Math.sqrt(Math.max(0,Math.min(1,x))));};
 const render=()=>{
  clearTimeout(expiry);svg.setAttribute('hidden','');root.dataset.evaluation='indeterminate';status.textContent='◇ Sin determinar';
  const c=context,f=c?.fence;
  if(!f||!numeric(f.latitude)||!numeric(f.longitude)||!numeric(f.radius)){metrics.textContent='Falta configurar el punto autorizado. Solicita ayuda al responsable.';return;}
  if(!sample||sample.status!=='ok'){metrics.textContent=sample?.status==='denied'?'Permiso denegado. No se conoce la ubicación; puedes declarar el hecho para revisión.':'Sin ubicación del dispositivo. Consulta cuando lo necesites.';return;}
  if(!['latitude','longitude','accuracy'].every(k=>numeric(sample[k]))){metrics.textContent='Muestra incompleta; no se puede evaluar.';return;}
  const d=distance(f,sample),a=Number(sample.accuracy),radius=Number(f.radius),age=Date.now()-Date.parse(sample.acquired_at),fresh=Number.isFinite(age)&&age>=-5000&&age<=(c.max_age||60)*1000;
  let evaluation=f.valid!==false&&fresh&&a<=(c.max_accuracy||50)?(d+a<=radius?'interior':d-a>radius?'exterior':'indeterminate'):'indeterminate';
  root.dataset.evaluation=evaluation;status.textContent={interior:'✓ Compatible con el interior (estimación)',exterior:'× Compatible con el exterior (estimación)',indeterminate:'◇ Ubicación indeterminada'}[evaluation];
  const why=!fresh?'Muestra vencida: vuelve a consultar. ':f.valid===false?'Radio pendiente de revisión. ':a>(c.max_accuracy||50)?'Precisión insuficiente. ':evaluation==='indeterminate'?'La precisión puede cruzar el límite. ':'';
  metrics.textContent=why+'Radio: '+Math.round(radius)+' m · Distancia al punto: ≈ '+Math.round(d)+' m · Al límite: ≈ '+Math.round(Math.abs(radius-d))+' m '+(d<=radius?'hacia dentro':'hacia fuera')+' · Precisión: ± '+Math.round(a)+' m. Consulta de '+new Date(sample.acquired_at).toLocaleTimeString()+'. El servidor decide al registrar.';
  const scale=100/Math.max(radius,d+a,1),dl=radians(sample.longitude-f.longitude),lat1=radians(f.latitude),lat2=radians(sample.latitude),bearing=Math.atan2(Math.sin(dl)*Math.cos(lat2),Math.cos(lat1)*Math.sin(lat2)-Math.sin(lat1)*Math.cos(lat2)*Math.cos(dl));
  const x=150+Math.sin(bearing)*d*scale,y=120-Math.cos(bearing)*d*scale;
  svg.querySelector('[data-geo-fence]').setAttribute('r',radius*scale);
  for(const name of ['device','accuracy']){const node=svg.querySelector('[data-geo-'+name+']');node.setAttribute('cx',x);node.setAttribute('cy',y);if(name==='accuracy')node.setAttribute('r',a*scale);}
  svg.removeAttribute('hidden');if(fresh)expiry=setTimeout(render,Math.max(20,(c.max_age||60)*1000-age+10));
 };
 const setContext=c=>{context=c;sample=null;root.hidden=!c;render();};
 window.acercaGeoPreview={lock:value=>{locked=value;consult.disabled=value;},context:setContext,show:(c,s)=>{context=c;sample=s;root.hidden=!c;render();}};
 consult.addEventListener('click',async()=>{if(locked||!context)return;consult.disabled=true;status.textContent='Consultando una vez…';const c=context;const result=await window.acercaLocation(c);if(c===context){sample=result;render();}consult.disabled=locked;});
 if(form){
  consult.hidden=true;const use=document.querySelector('#geo-use-location'),feedback=document.querySelector('#geo-feedback');
  const update=()=>{context={timeout:10,max_age:60,max_accuracy:50,fence:{latitude:form.elements.latitude.value,longitude:form.elements.longitude.value,radius:form.elements.radius.value,valid:form.elements.radius.validity.valid}};render();};
  const filter=()=>{for(const o of form.elements.point_id.options)if(o.dataset.center)o.hidden=o.dataset.center!==form.elements.center_id.value;form.elements.point_id.value='';};form.elements.center_id.addEventListener('change',filter);filter();
  for(const name of ['latitude','longitude','radius'])form.elements[name].addEventListener('input',update);
  form.addEventListener('invalid',e=>{if(['latitude','longitude'].includes(e.target.name))form.querySelector('.geo-manual').open=true;},true);
  use.addEventListener('click',async()=>{use.disabled=true;feedback.textContent='Consultando ubicación puntual…';const s=await window.acercaLocation({timeout:10});sample=s;
   if(s.status==='ok'){form.elements.latitude.value=s.latitude;form.elements.longitude.value=s.longitude;feedback.textContent='Ubicación obtenida. Precisión declarada: '+Math.round(s.accuracy)+' m. Revisa el radio antes de guardar.';}else{feedback.textContent='No se obtuvo ubicación. Abre configuración avanzada para coordenadas verificadas o solicita ayuda.';}
   update();use.disabled=false;
  });update();
 }else setContext(context);
})();
