(() => {
 'use strict';
 const setVisible=(el,show)=>{el.hidden=!show;el.querySelectorAll('input,select,button').forEach(x=>x.disabled=!show);};
 function initialize(){document.querySelectorAll('[data-schedule-form]').forEach(form=>{
  if(form.dataset.scheduleReady)return;form.dataset.scheduleReady='1';
  const action=form.querySelector('[data-field="action"]');
  const refresh=()=>{
   form.querySelectorAll('[data-for]').forEach(el=>setVisible(el,el.dataset.for.split(' ').includes(action.value==='save_unassigned'?'save':action.value)&&!(action.value==='save_unassigned'&&el.dataset.for==='save assign exception cancel')));
   form.querySelectorAll('[data-day]').forEach(day=>{
    const active=day.querySelector('[data-day-field="working_day"]').checked&&!day.closest('[data-for]').hidden;
    setVisible(day.querySelector('.schedule-day-fields'),active);
    day.querySelectorAll('[data-mode]').forEach(el=>setVisible(el,active&&el.dataset.mode===day.querySelector('[data-day-field="break_mode"]').value));
   });
   const own=form.querySelector('[data-definition="tolerance_mode"]');if(own)setVisible(form.querySelector('[data-tolerances]'),own.value==='own'&&!own.disabled);
  };
  const count=()=>{const el=form.querySelector('[data-selection-count]');if(el)el.textContent=`${form.querySelectorAll('[data-period]:checked').length} trabajadores seleccionados`;};
  const filter=()=>{const search=(form.querySelector('[data-worker-search]')?.value||'').toLocaleLowerCase('es');const employer=form.querySelector('[data-employer-filter]')?.value||'';form.querySelectorAll('[data-worker-row]').forEach(row=>{row.hidden=(!row.textContent.toLocaleLowerCase('es').includes(search))||(employer&&row.dataset.employer!==employer);});count();};
  form.querySelector('[data-worker-search]')?.addEventListener('input',filter);form.querySelector('[data-employer-filter]')?.addEventListener('change',filter);
  form.querySelector('[data-select-visible]')?.addEventListener('click',()=>{form.querySelectorAll('[data-worker-row]:not([hidden]) [data-period]').forEach(x=>x.checked=true);count();});
  form.querySelector('[data-clear-selection]')?.addEventListener('click',()=>{form.querySelectorAll('[data-period]').forEach(x=>x.checked=false);count();});
  const restore=document.querySelector('#schedule-restore');
  if(restore&&form.querySelector('[data-day]')){try{const d=JSON.parse(JSON.parse(restore.textContent));form.querySelectorAll('[data-field]').forEach(x=>{if(!['command_id','expected_revision','template_id'].includes(x.dataset.field)&&d[x.dataset.field]!==undefined)x.value=d[x.dataset.field];});form.querySelectorAll('[data-period]').forEach(x=>x.checked=(d.employment_ids||[]).includes(Number(x.value)));
   if(d.valid_until){const date=new Date(d.valid_until+'T12:00:00Z');date.setUTCDate(date.getUTCDate()-1);form.querySelector('[data-until-inclusive]').value=date.toISOString().slice(0,10);}
   if(d.definition){form.querySelectorAll('[data-definition]').forEach(x=>x.value=d.definition[x.dataset.definition]??'');d.definition.days.forEach(day=>{const el=form.querySelector(`[data-day="${day.weekday}"]`);if(!el)return;el.querySelectorAll('[data-day-field]').forEach(x=>{const key=x.dataset.dayField,v=day[key];if(key==='working_day')x.checked=!!v;else if(v!==null&&v!==undefined)x.value=['start_minute','end_minute','break_start','break_end'].includes(key)?String(Math.floor(v/60)).padStart(2,'0')+':'+String(v%60).padStart(2,'0'):v;});});}
  }catch{ /* Keep the safe server defaults if old input cannot be read. */ }}
  const general=form.querySelector('[data-general-editor]'),uniform=form.querySelector('[data-uniform]'),daysDialog=form.querySelector('[data-days-dialog]');
  let refreshGeneral=()=>{};
  if(general){
   const dayFields=day=>Array.from(day.querySelectorAll('[data-day-field]')).filter(x=>x.dataset.dayField!=='working_day').map(x=>[x.dataset.dayField,x.value]);
   const working=()=>Array.from(form.querySelectorAll('[data-day]')).filter(d=>d.querySelector('[data-day-field="working_day"]').checked);
   const source=working()[0]||form.querySelector('[data-day]');
   general.querySelectorAll('[data-general-field]').forEach(x=>{const from=source.querySelector(`[data-day-field="${x.dataset.generalField}"]`);if(from)x.value=from.value});
   uniform.checked=working().every(d=>JSON.stringify(dayFields(d))===JSON.stringify(dayFields(source)));
   const night=general.querySelector('[data-general-night]');night.checked=source.querySelector('[data-day-field="end_offset"]').value==='1';
   refreshGeneral=()=>{
    const enabled=uniform.checked&&!general.closest('[data-for]').hidden,mode=general.querySelector('[data-general-field="break_mode"]').value;
    general.querySelectorAll('input,select').forEach(x=>{x.disabled=!enabled||(x.closest('[data-general-mode]')&&x.closest('[data-general-mode]').dataset.generalMode!==mode)});
    general.querySelectorAll('[data-general-mode]').forEach(x=>x.hidden=x.dataset.generalMode!==mode);
    general.querySelectorAll('[data-general-offset]').forEach(x=>x.hidden=!night.checked);
    form.querySelector('[data-uniform-hint]').hidden=uniform.checked;
    form.querySelector('[data-week-description]').textContent=uniform.checked?'Horario general para los días seleccionados':'Personalizado por día · se conservan las diferencias';
    form.querySelectorAll('[data-day]').forEach(d=>{d.querySelectorAll('[data-offset-label]').forEach(x=>x.hidden=!d.querySelector('[data-day-night]').checked)});
   };
   const apply=()=>{if(!uniform.checked)return;working().forEach(day=>{general.querySelectorAll('[data-general-field]').forEach(x=>{day.querySelector(`[data-day-field="${x.dataset.generalField}"]`).value=x.value});day.querySelector('[data-day-night]').checked=night.checked})};
   form.addEventListener('change',e=>{
    if(e.target.matches('[data-general-day]')){form.querySelector(`[data-day="${e.target.dataset.generalDay}"] [data-day-field="working_day"]`).checked=e.target.checked;apply()}
    if(e.target===uniform)apply();
    if(general.contains(e.target)){
     if(e.target===night){general.querySelector('[data-general-field="end_offset"]').value=night.checked?'1':'0';if(!night.checked)general.querySelectorAll('[data-general-field$="_offset"]').forEach(x=>x.value='0')}
     apply();
    }
    const day=e.target.closest('[data-day]');if(day){uniform.checked=false;form.querySelector(`[data-general-day="${day.dataset.day}"]`).checked=day.querySelector('[data-day-field="working_day"]').checked;if(e.target.matches('[data-day-night]')){day.querySelector('[data-day-field="end_offset"]').value=e.target.checked?'1':'0';if(!e.target.checked)day.querySelectorAll('[data-day-field$="_offset"]').forEach(x=>x.value='0')}}
    refresh();refreshGeneral();
   });
   general.addEventListener('input',()=>{apply();refresh();refreshGeneral()});
   form.querySelector('[data-open-days]').addEventListener('click',()=>daysDialog.showModal());
   form.querySelector('[data-close-days]').addEventListener('click',()=>daysDialog.close());
   daysDialog.addEventListener('close',()=>form.querySelector('[data-open-days]').focus());
  }
  form.addEventListener('change',()=>{refresh();refreshGeneral();count();});refresh();refreshGeneral();count();
  form.noValidate=true;
  document.querySelectorAll('[data-schedule-review-dialog]').forEach(d=>{if(!d.__scheduleForm?.isConnected)d.remove()});
  const reviewDialog=document.createElement('dialog');reviewDialog.dataset.scheduleReviewDialog='';reviewDialog.__scheduleForm=form;reviewDialog.className='agenda-week-dialog';reviewDialog.setAttribute('aria-labelledby','schedule-review-title');document.body.append(reviewDialog);
  reviewDialog.addEventListener('click',e=>{if(e.target.closest('[data-review-cancel]'))reviewDialog.close()});
  reviewDialog.addEventListener('close',()=>form.querySelector('button[type="submit"],button:not([type])')?.focus());
  reviewDialog.addEventListener('submit',e=>{if(!window.AcercaAdmin)window.AcercaNavigation?.allowNext()});
  const feedback=document.createElement('p');feedback.setAttribute('role','alert');form.append(feedback);

  form.querySelectorAll('[data-copy-day]').forEach(btn=>btn.addEventListener('click',()=>{
   const source=btn.closest('[data-day]');form.querySelectorAll('[data-day]').forEach(day=>{if(day===source||!day.querySelector('[data-day-field="working_day"]').checked)return;source.querySelectorAll('[data-day-field]').forEach(x=>{if(x.dataset.dayField!=='working_day')day.querySelector(`[data-day-field="${x.dataset.dayField}"]`).value=x.value;});});refresh();
  }));
  form.addEventListener('submit',async event=>{
   event.preventDefault();
   const invalid=form.querySelector('input:invalid,select:invalid,textarea:invalid');if(invalid){const dialog=invalid.closest('dialog');if(dialog&&!dialog.open)dialog.showModal();invalid.reportValidity();return;}
   const data={};form.querySelectorAll('[data-field]').forEach(x=>{if(!x.disabled&&x.value!=='')data[x.dataset.field]=['template_id','expected_revision','version_id','entry_tolerance','exit_tolerance'].includes(x.dataset.field)?Number(x.value):x.value;});
   if(data.action==='save_unassigned')data.action='save';
   data.employment_ids=Array.from(form.querySelectorAll('[data-period]:checked')).filter(x=>!x.disabled).map(x=>Number(x.value));
   const until=form.querySelector('[data-until-inclusive]');if(until&&!until.disabled&&until.value){const d=new Date(until.value+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+1);data.valid_until=d.toISOString().slice(0,10);}
   if(['save','draft','exception'].includes(data.action)){
    data.definition={};form.querySelectorAll('[data-definition]').forEach(x=>{if(!x.disabled)data.definition[x.dataset.definition]=x.value===''?null:(['entry_tolerance','exit_tolerance','warning_minutes','expected_breaks'].includes(x.dataset.definition)?Number(x.value):x.value);});
    data.definition.days=Array.from(form.querySelectorAll('[data-day]')).map(day=>{
     const d={weekday:Number(day.dataset.day),working_day:day.querySelector('[data-day-field="working_day"]').checked?1:0,break_mode:'none'};
     day.querySelectorAll('[data-day-field]').forEach(x=>{const key=x.dataset.dayField;if(x.disabled||key==='working_day')return;d[key]=['start_minute','end_minute','break_start','break_end'].includes(key)?x.value.split(':').reduce((h,m)=>Number(h)*60+Number(m)):(key==='break_mode'?x.value:Number(x.value));});return d;
    });
   }
   if(['exception','cancel'].includes(data.action)&&data.employment_ids.length!==1){event.preventDefault();alert('Selecciona una sola relación para la excepción.');return;}
   form.querySelector('[name="payload"]').value=JSON.stringify(data);
   feedback.textContent='Revisando con el servidor…';const submit=event.submitter;if(submit)submit.disabled=true;
   try{const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});const result=await response.json();
    if(!response.ok){feedback.textContent=Object.values(result.errors||{}).flat().join(' ')||result.message||'No se pudo revisar. Conservamos el formulario.';return;}
    reviewDialog.innerHTML=result.html;reviewDialog.querySelector('[data-review-fallback]')?.remove();feedback.textContent='';reviewDialog.showModal();reviewDialog.querySelector('[data-review-cancel]').focus();
   }catch{feedback.textContent='No se recibió la revisión. Conservamos tu formulario; vuelve a revisar antes de guardar.';}finally{if(submit)submit.disabled=false;}

  });
 });}
 initialize();window.addEventListener('acerca:admin-updated',initialize);
})();
