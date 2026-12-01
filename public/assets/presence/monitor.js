(() => {
  'use strict';
  const root = document.querySelector('[data-monitor]');
  if (!root) return;
  let busy = false, lastSuccess = 0;
  const get = name => root.querySelector('[data-' + name + ']');
  const time = value => value ? new Date(value * 1000).toLocaleTimeString('es-MX') : 'Sin señal';
  function unknown() {
    get('state').textContent = 'Monitor sin datos confiables'; get('state').dataset.mode = 'unknown';
    get('health').textContent = 'No se pudo obtener información actual. No interprete los contadores como ausencia de actividad.';
    for (const key of ['total','identified','anonymous']) get(key).textContent = '—';
    get('users').replaceChildren();
  }
  async function refresh() {
    if (busy || document.hidden) return;
    busy = true; get('refresh').disabled = true; root.setAttribute('aria-busy','true');
    try {
      const response = await fetch(root.dataset.endpoint, {credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}, signal:AbortSignal.timeout(8000)});
      if (!response.ok || response.redirected) throw new Error('Unavailable');
      const data = await response.json();
      if (typeof data.reliable !== 'boolean' || !Array.isArray(data.users)) throw new Error('Invalid response');
      lastSuccess = Date.now();
      get('state').textContent = !data.reliable ? 'Monitor sin datos confiables' : data.total > 0 ? 'Actividad detectada' : 'Sin actividad reciente';
      get('state').dataset.mode = !data.reliable ? 'unknown' : data.total > 0 ? 'active' : 'quiet';
      get('health').textContent = data.reliable ? 'Almacenamiento disponible · Actualización cada 20 segundos.' : 'Observación inicial, saturación o almacenamiento no disponible. No decida mantenimiento sólo con estos datos.';
      for (const key of ['total','identified','anonymous']) get(key).textContent = data[key] ?? '—';
      get('signal').textContent = time(data.last_signal); get('updated').textContent = time(data.updated);
      const table = document.createElement('table'), head = document.createElement('thead'), hr = document.createElement('tr'), body = document.createElement('tbody');
      const columns = [['name','Nombre'],['organization','Organización'],['type','Cuenta'],['section','Sección'],['seen','Última señal']];
      for (const [,label] of columns) { const th=document.createElement('th');th.scope='col';th.textContent=label;hr.append(th); } head.append(hr);
      for (const user of data.users) {
        const row=document.createElement('tr');
        for (const [key,label] of columns) { const td=document.createElement('td');td.dataset.label=label;td.textContent=key==='seen'?time(user[key]):user[key];row.append(td); }
        body.append(row);
      }
      table.append(head,body); get('users').replaceChildren(table);
      if (!data.users.length) { const p=document.createElement('p');p.textContent='Sin usuarios identificados en esta ventana.';get('users').append(p); }
    } catch (_) { unknown(); }
    finally { busy=false;get('refresh').disabled=false;root.setAttribute('aria-busy','false'); }
  }
  get('refresh').addEventListener('click', refresh);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { if(Date.now()-lastSuccess>45000) unknown(); refresh(); } });
  setInterval(() => { if(Date.now()-lastSuccess>45000) unknown(); refresh(); },20000);
  refresh();
})();
