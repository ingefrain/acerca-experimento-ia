(() => {
 'use strict';if(window.AcercaWizard)return;window.AcercaWizard=true;
 const root=()=>document.querySelector('[data-wizard]');const key=r=>'acerca-wizard:'+r.dataset.user+':'+r.dataset.org;
 const valid=(r,url)=>{const u=new URL(url,location.href),base=new URL(r.dataset.base,location.href);return u.origin===location.origin&&(u.pathname===base.pathname||u.pathname.startsWith(base.pathname+'/')&&/^\d+$/.test(u.pathname.slice(base.pathname.length+1)))?u:null};
 function remember(){const r=root();if(!r)return;try{if(r.dataset.center)localStorage.setItem(key(r),location.pathname+location.search)}catch{}r.querySelector('[data-wizard-main] h3')?.setAttribute('tabindex','-1');}
 async function navigate(url){const r=root();if(!r||!valid(r,url))return;if(!await window.AcercaNavigation.confirm())return;try{await AcercaAdmin.refresh(url);root().querySelector('[data-wizard-main] h3')?.focus()}catch{r.querySelector('[data-wizard-feedback]').textContent='No se pudo actualizar el paso. Conserva esta pantalla y vuelve a consultar.'}}
 const assets=new Set();async function script(name,repeat=false){if(assets.has(name)&&!repeat)return;await new Promise((resolve,reject)=>{const s=document.createElement('script');s.src='/assets/employee/'+name;s.onload=resolve;s.onerror=reject;document.head.append(s)});assets.add(name)}
 async function task(button){const r=root();if(!await AcercaNavigation.confirm())return;const url=new URL(button.dataset.taskUrl,location.href);if(url.origin!==location.origin||!(url.pathname.startsWith('/laboral/'+r.dataset.org+'/')||(button.dataset.wizardTask==='employee'&&/^\/admin\/labor\/employees\/\d+$/.test(url.pathname))))return;
  const feedback=r.querySelector('[data-wizard-feedback]');feedback.textContent='Abriendo el formulario autorizado…';
  try{const response=await fetch(url,{credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});if(!response.ok||new URL(response.url).pathname==='/login')throw Error();const doc=new DOMParser().parseFromString(await response.text(),'text/html'),source=doc.querySelector('[data-labor-management]');if(!source)throw Error();
   if(button.dataset.wizardTask==='employee'){const sections=[...source.querySelectorAll('section')].filter(s=>['Relaciones laborales','Agregar relación laboral'].includes(s.querySelector('h2')?.textContent));source.replaceChildren(...sections);source.querySelectorAll('form').forEach(f=>{f.dataset.adminAsync='';f.dataset.idempotent='true';f.dataset.submitLocal=''});}
   source.querySelectorAll('script,.labor-context,.labor-section-nav').forEach(n=>n.remove());source.querySelectorAll('[data-admin-region]').forEach(n=>n.removeAttribute('data-admin-region'));
   const host=r.querySelector('[data-wizard-task-content]');host.replaceChildren(...source.childNodes);r.querySelector('[data-wizard-main]').hidden=true;r.querySelector('[data-wizard-task-host]').hidden=false;
   if(button.dataset.wizardTask==='geo'){host.querySelectorAll('form').forEach(f=>{f.dataset.adminAsync='';f.dataset.submitLocal=''});const select=host.querySelector('[name=center_id]');if(select){for(const option of [...select.options])if(option.value!==r.dataset.center)option.remove();select.value=r.dataset.center;}await script('geolocation.js',true);}
   else if(button.dataset.wizardTask==='schedules'){for(const name of ['flow.css','schedules.css'])if(!document.querySelector('link[data-wizard-css="'+name+'"]')){const l=document.createElement('link');l.rel='stylesheet';l.href='/assets/employee/'+name;l.dataset.wizardCss=name;document.head.append(l)}await script('schedules.js');}
   AcercaAdmin.enhance(host);feedback.textContent='Formulario existente dentro del asistente. Guardar vuelve a comprobar el avance; volver sin guardar conserva sólo lo ya persistido.';r.querySelector('[data-wizard-back]').focus();
  }catch{feedback.textContent='No se pudo abrir el formulario con estas facultades. Revisa la sesión o solicita ayuda al responsable.'}
 }
 document.addEventListener('acerca:admin-confirmed',e=>{const r=root();if(!r)return;let url=new URL(location.href);const op=e.detail.form.elements.operation?.value;if(op==='center'){const destination=new URL(e.detail.result.redirect,location.href);const parts=destination.pathname.split('/');const m=parts.length===5&&parts[1]==='laboral'&&parts[2]===r.dataset.org&&parts[3]==='centros'&&/^[0-9]+$/.test(parts[4])?[null,parts[4]]:null;if(m){url=new URL(r.dataset.base+'/'+m[1],location.href);url.searchParams.set('step','2');}}
  e.detail.refreshUrl=url.href;
 });
 document.addEventListener('click',e=>{const r=root();if(!r)return;const nav=e.target.closest('[data-wizard-nav]');if(nav){e.preventDefault();navigate(nav.href);return}const t=e.target.closest('[data-wizard-task]');if(t){e.preventDefault();task(t);return}if(e.target.closest('[data-wizard-back]'))navigate(location.href);
  if(e.target.closest('[data-dialog-open=assign-plate]')&&r.dataset.point){const select=document.querySelector('#assign-plate [name=point_id]');if(select)select.value=r.dataset.point;}
  const choice=e.target.closest('[data-employment]');if(choice){const select=document.getElementById(choice.dataset.dialogOpen)?.querySelector('[name=employment_id]');if(select)select.value=choice.dataset.employment;}
 });
 document.addEventListener('submit',e=>{if(!e.target.matches('[data-wizard-choice]'))return;e.preventDefault();const u=new URL(e.target.action);u.search=new URLSearchParams(new FormData(e.target));navigate(u.href)});
 window.addEventListener('acerca:admin-updated',remember);
 // Only the cursor is remembered. Every resumed page derives completion from authorized server data.
 const r=root();if(r&&!r.dataset.center&&!location.search){try{const stored=localStorage.getItem(key(r));if(stored&&valid(r,stored)&&new URL(stored,location.href).pathname!==location.pathname){const a=document.createElement('a');a.className='btn btn-secondary';a.dataset.wizardNav='';a.href=stored;a.textContent='Continuar mi última configuración';r.querySelector('[data-wizard-main]').prepend(a)}}catch{}}
 remember();
})();
