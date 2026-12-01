(() => {
 'use strict';const box=document.querySelector('[data-schedule-summary]');if(!box)return;
 let last=performance.now(),busy=false,stale=false;
 const duration=v=>v===null?'No disponible':`${Math.floor(v/60)} min ${String(Math.floor(v%60)).padStart(2,'0')} s`;
 const put=(key,text)=>{const el=box.querySelector(`[data-${key}]`);if(el&&el.textContent!==text)el.textContent=text;};
 const old=()=>{stale=true;put('balance','Saldo desactualizado. Requiere conexión para actualizar.');put('return','Regreso estimado no actualizado.');put('warning','Información desactualizada. Conserva o reintenta el mismo comando si no tienes comprobante.');};
 async function refresh(){if(busy||document.hidden)return;busy=true;try{
  const response=await fetch(box.dataset.url,{credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store'});if(!response.ok)throw new Error('unavailable');const {schedule:s,attendance:a}=await response.json();
  // An external browser may have changed the stream. Reload only with no unknown command in this browser.
  const displayed=document.querySelector('[data-attendance-state]');if(displayed&&displayed.dataset.attendanceState!==a.name){const retry=document.querySelector('#mark-retry');if(retry&&!retry.hidden){old();return;}location.reload();return;}
  const time=v=>v?new Intl.DateTimeFormat('es-MX',{timeZone:s.timezone,day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit',hour12:false}).format(new Date(v)):'';
  const effective=s.budget_origin||s;put('planned',`Previsto: ${s.planned_start&&s.planned_end?time(s.planned_start)+' — '+time(s.planned_end):'Sin horario determinado'}`);put('programmed',`Descanso programado: ${['indeterminate','legacy'].includes(effective.resolution)?'No determinable':effective.mode==='flexible'?'Flexible · '+effective.budget_seconds/60+' min':effective.mode==='fixed'?'Fijo · '+time(effective.break_start)+' — '+time(effective.break_end):'Sin descanso programado'}`);put('operational',s.resolution==='legacy'?'No determinada para este registro anterior':s.operational_date);
  put('consumed',`Registrado: ${duration(s.closed_seconds)}${s.active_break?' · En curso: ~'+duration(s.open_seconds):''}`);
  put('balance',!s.complete?'No se puede determinar el saldo.':s.remaining_seconds===null?'Saldo no aplicable.':`Quedan ${s.active_break?'~':''}${duration(s.remaining_seconds)}${s.excess_seconds>0?' · Exceso: '+duration(s.excess_seconds):''}`);
  const ret=box.querySelector('[data-return]');ret.hidden=!s.return_at;put('return',`Regreso ${s.return_kind}: ${time(s.return_at)}${s.fixed_return_late_seconds>0?' · Previsto hace '+duration(s.fixed_return_late_seconds):''}`);put('observed',time(s.server_now));
  const budget=s.budget_origin||s;put('warning',!s.complete?'Información parcial o programación indeterminada.':s.remaining_seconds===0?'Tiempo previsto agotado. Registra tu regreso real.':s.remaining_seconds!==null&&budget.warning_minutes&&s.remaining_seconds<=budget.warning_minutes*60?'El tiempo previsto de descanso está por agotarse.':s.resolution==='outside'?'Entrada fuera del intervalo previsto.':'');
  last=performance.now();stale=false;
 }catch{old();}finally{busy=false;}}
 document.addEventListener('visibilitychange',()=>{old();if(!document.hidden)refresh();});window.addEventListener('focus',()=>{old();refresh();});window.addEventListener('online',refresh);window.addEventListener('acerca:mark-confirmed',refresh);window.addEventListener('offline',old);
 setInterval(()=>{if(performance.now()-last>60000&&!stale)old();if(!document.hidden)refresh();},30000);
})();
