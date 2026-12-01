'use strict';
const fresh=()=>({company:'Horizonte',role:'Trabajador',bound:{},phase:'Sin entrada',events:[],queue:[],prepared:{},online:true,report:1,manifestation:'Sin manifestación',clarifications:[],records:[]});
let state=fresh();
const routes={
Trabajador:['Inicio simulado','Empresas','Expediente','Navegador','Checar','Comprobante','Historial','Aclaración','Reporte'],
Residente:['Obras','Terminal','QR dinámico','Captura asistida','Preparación offline','Captura local','Sincronización','Conciliación'],
Administrador:['Dashboard','Empleados','Entidades patronales','Obras','Placas reutilizables','Horarios','Descansos','Jornadas','Incidencias','Ajustes','Reportes','Privacidad','Auditoría','Permisos','Capacidades comerciales']};
let screen='Inicio simulado';
const $=s=>document.querySelector(s);
function node(tag,text,props={}){const e=document.createElement(tag);if(text!==null)e.textContent=text;Object.assign(e,props);return e}
function button(text,fn){const b=node('button',text,{type:'button',className:'btn'});b.onclick=fn;return b}
function card(title,...children){const c=node('section',null,{className:'card'});c.append(node('h2',title),...children);return c}
function note(text){return node('p',text,{className:'muted'})}
function announce(text){$('#status').textContent='SIMULACIÓN: '+text}
function go(name){screen=name;render();$('#title').focus()}
function confirmAction(message,fn){const d=$('#confirm');$('#confirm-text').textContent=message;d.showModal();$('#confirm-yes').onclick=()=>{d.close();fn()}}
function field(label,type='text',value=''){const wrap=node('label',label);const input=node(type==='select'?'select':'input',null,{value});if(type!=='select')input.type=type;wrap.append(input);return {wrap,input}}
function select(label,values,current,change){const f=field(label,'select');values.forEach(v=>f.input.append(node('option',v,{value:v})));f.input.value=current;f.input.onchange=()=>change(f.input.value);return f.wrap}
function form(title,label,save){const f=node('form');const input=field(label);input.input.required=true;input.input.maxLength=200;f.append(input.wrap,node('button','Guardar borrador simulado',{type:'submit',className:'btn'}));f.onsubmit=e=>{e.preventDefault();save(input.input.value);render();announce('Borrador guardado sólo en memoria')};return card(title,f)}
function table(headers,rows){const wrap=node('div',null,{className:'table-wrap',tabIndex:0});wrap.setAttribute('aria-label','Tabla desplazable');const t=node('table');const head=node('thead');const tr=node('tr');headers.forEach(h=>tr.append(node('th',h,{scope:'col'})));head.append(tr);const body=node('tbody');rows.forEach(row=>{const tr=node('tr');row.forEach(v=>tr.append(node('td',String(v))));body.append(tr)});t.append(head,body);wrap.append(t);return wrap}
function advanced(...children){const d=node('details');d.append(node('summary','Configuración avanzada'),...children);return d}
function event(kind,local=false){
 const allowed={'Sin entrada':'Entrada','Entrada':'Descanso','Descanso':'Regreso','Regreso':'Salida','Salida':'Entrada'};
 if(!state.bound[state.company]&&!local&&state.role==='Trabajador'){announce('Vincula el navegador simulado antes de checar');return}
 if(local&&!state.prepared[state.company]){announce('Primero prepara el alcance offline simulado');return}
 if(kind!==allowed[state.phase]){announce('Transición incompatible con esta jornada simulada');return}
 state.phase=kind;const e={company:state.company,kind,time:new Date().toLocaleTimeString('es-MX'),status:local?'Pendiente local':'Confirmación simulada',id:'SIM-'+(state.events.length+1)};
 state.events.push(e);if(local)state.queue.push(e);render();announce(local?'Captura local ficticia. No existe recepción de servidor':'Evento ficticio; no registrado oficialmente')
}
function events(){return state.events.filter(e=>e.company===state.company)}
function render(){
 $('#role').value=state.role;$('#company').textContent=state.company+' · Datos ficticios · Persona Demo / 001';
 $('#title').textContent=screen;const nav=$('#nav');nav.replaceChildren();routes[state.role].forEach(name=>{const a=node('a',name,{href:'#'+encodeURIComponent(name)});if(name===screen)a.setAttribute('aria-current','page');a.onclick=e=>{e.preventDefault();go(name)};nav.append(a)});
 const main=$('#panel');main.replaceChildren();
 const add=(...els)=>main.append(...els);
 if(screen==='Inicio simulado')add(card('Tu jornada, en un solo lugar',note('No introduzcas credenciales reales. El botón sólo abre el recorrido ficticio.'),button('Entrar como Persona Demo',()=>go('Empresas'))));
 else if(screen==='Empresas')add(card('Selecciona tu organización',...['Horizonte','Río Claro'].map(name=>button(name,()=>{state.company=name;state.phase=events().at(-1)?.kind||'Sin entrada';go('Expediente')}))));
 else if(screen==='Expediente')add(card('Identidad laboral',note('Persona Demo · Número 001 · '+state.company),table(['Relación','Estado','Periodo'],[['Patronal de ejemplo','Vigente','2026 — actual'],['Patronal anterior','Finalizada','2025 — 2025']]),note('Asociación aceptada. Variante revocada: sin expediente ni reactivación automática.'),button('Continuar a navegador',()=>go('Navegador'))));
 else if(screen==='Navegador')add(card('Vinculación simulada',note(state.bound[state.company]?'Navegador ficticio vinculado':'Sin credencial laboral real'),button('Simular vinculación automática',()=>{state.bound[state.company]=true;render()}),advanced(note('Modalidad supervisada: coincidencia visual 42. No es un desafío de seguridad ni implementa D-057.'),button('Simular comprobación supervisada',()=>{state.bound[state.company]=true;render()})),button('Revocar simulación',()=>confirmAction('¿Revocar sólo la vinculación ficticia?',()=>{state.bound[state.company]=false;render()})),button('Ir a checar',()=>go('Checar'))));
 else if(['Checar','Captura asistida','Captura local'].includes(screen)){
 const local=screen==='Captura local';const next={'Sin entrada':'Entrada','Entrada':'Descanso','Descanso':'Regreso','Regreso':'Salida','Salida':'Entrada'}[state.phase];
 add(card('Jornada · '+state.phase,note(local?'Pendiente local ≠ recibido por servidor':'Ubicación y validaciones son ilustrativas; no se solicita GPS'),button('Simular '+next,()=>event(next,local)),button('Ver comprobante',()=>go(state.role==='Trabajador'?'Comprobante':'Conciliación'))));
 }
 else if(['Comprobante','Historial','Jornadas','Dashboard'].includes(screen)){
 add(card(screen,events().length?table(['Referencia ficticia','Evento','Hora ilustrativa','Estado'],events().map(e=>[e.id,e.kind,e.time,e.status])):note('No hay eventos simulados en esta organización')));
 if(screen==='Historial')add(button('Solicitar aclaración',()=>go('Aclaración')));
 if(screen==='Comprobante')add(note('SIMULACIÓN · Sin valor de comprobante oficial'),button('Consultar historial',()=>go('Historial')));
 }
 else if(screen==='Aclaración')add(form('Solicitud ficticia','Describe la discrepancia (sin datos reales)',text=>state.clarifications.push({company:state.company,text})),table(['Solicitud','Estado'],state.clarifications.filter(x=>x.company===state.company).map(x=>[x.text,'Pendiente simulada'])),button('Revisar reporte',()=>go('Reporte')));
 else if(['Reporte','Reportes'].includes(screen)){
 add(card('Reporte ficticio · versión '+state.report,table(['Versión previa','Versión actual'],[['v'+Math.max(1,state.report-1),'v'+state.report]]),note('Recepción, consentimiento y conformidad laboral son actos distintos.'),note(state.manifestation),button('Manifestar conformidad simulada',()=>confirmAction('Se asociará únicamente a la versión ficticia '+state.report,()=>{state.manifestation='Conformidad simulada v'+state.report;render()})),form('Desacuerdo simulado','Motivo',text=>state.manifestation='Desacuerdo simulado v'+state.report+': '+text),advanced(button('Crear nueva versión ficticia',()=>{state.report++;state.manifestation='Versión nueva pendiente; la anterior no cubre esta versión';render()}))));
 }
 else if(screen==='Obras')add(card('Centros autorizados de ejemplo',select('Obra',['Obra Norte','Obra Sur'],'Obra Norte',v=>announce('Centro ficticio: '+v)),note('La selección no concede facultades reales.'),button('Configurar terminal',()=>go(state.role==='Residente'?'Terminal':'Placas reutilizables'))));
 else if(screen==='Terminal')add(card('Terminal ficticia',select('Modalidad',['QR dinámico','Asistida'],'QR dinámico',()=>{}),button('Abrir QR simulado',()=>go('QR dinámico')),button('Captura asistida',()=>go('Captura asistida')),button('Preparar offline',()=>go('Preparación offline'))));
 else if(screen==='QR dinámico')add(card('QR ilustrativo, no escaneable',node('div',state.online?'▦ SIMULACIÓN ▦':'QR no disponible sin conexión',{className:'qr-demo'}),note(state.online?'Vigencia ilustrativa: 18 s; no es token válido':'Sin conexión: no se emite QR dinámico'),button('Alternar conexión simulada',()=>{state.online=!state.online;render()})));
 else if(screen==='Preparación offline')add(card('Alcance offline ficticio',note('Sólo Persona Demo y Obra Norte. Vigencia 24 h ilustrativa, no política definitiva.'),button('Simular preparación online',()=>{state.prepared[state.company]=true;announce('Alcance ficticio preparado');go('Captura local')})));
 else if(screen==='Sincronización')add(card('Cola local simulada',note(state.queue.filter(e=>e.company===state.company).length+' pendientes; no hay envío de red'),button('Simular sincronización',()=>{state.queue.filter(e=>e.company===state.company).forEach(e=>e.status='Recibido en simulación · por conciliar');state.queue=state.queue.filter(e=>e.company!==state.company);render();announce('No se contactó ningún servidor')}),button('Abrir conciliación',()=>go('Conciliación'))));
 else if(screen==='Conciliación')add(card('Revisión de resultados ficticios',table(['Referencia','Estado'],events().map(e=>[e.id,e.status])),note('Sincronizar no acredita conformidad ni elimina incertidumbre laboral.'),button('Revisar cola',()=>go('Sincronización'))));
 else if(screen==='Privacidad')add(card('Privacidad · maqueta sin texto jurídico',note('Versión ilustrativa v1; sin documento legal publicado.'),button('Simular recepción de v1',()=>announce('Recepción ficticia v1; no consentimiento ni confirmación laboral')),advanced(note('Retención, finalidades, canal de derechos y autoridad de publicación pendientes de aprobación.'))));
 else if(screen==='Permisos')add(card('Facultades · simulación',note('No se conceden permisos a cuentas reales.'),select('Alcance',['Obra Norte','Persona Demo'],'Obra Norte',v=>announce('Alcance ilustrativo '+v)),advanced(button('Simular revocación',()=>confirmAction('¿Mostrar la revocación ficticia?',()=>announce('Permiso ficticio revocado; no cambia otras facultades'))))));
 else if(screen==='Capacidades comerciales')add(card('Capacidades ilustrativas',table(['Concepto','Ejemplo'],[['Empleados','2 / 10'],['Obras','1 / 2']]),note('Sin precios aprobados, contratación ni Mercado Pago.')));
 else {
 const rows=state.records.filter(r=>r.company===state.company&&r.screen===screen);
 const filter=field('Filtrar registros');const list=table(['Nombre ficticio','Estado'],rows.map(r=>[r.name,'Borrador local']));
 filter.input.oninput=()=>{list.querySelectorAll('tbody tr').forEach(tr=>tr.hidden=!tr.textContent.toLowerCase().includes(filter.input.value.toLowerCase()))};
 add(card(screen,filter.wrap,list,rows.length?note('Cambios únicamente en memoria'):note('Estado vacío: añade un borrador ficticio.')),form('Nuevo borrador de '+screen,'Nombre o referencia ficticia',name=>state.records.push({company:state.company,screen,name})),advanced(note('Las políticas, cálculos, delegaciones y decisiones especializadas no están implementados.')));
 }
}
$('#role').onchange=e=>{state.role=e.target.value;go(routes[state.role][0])};
$('#reset').onclick=()=>confirmAction('¿Reiniciar todos los datos ficticios? No afecta Acerca.',()=>{state=fresh();screen='Inicio simulado';render();announce('Estado inicial restaurado')});
$('#confirm-no').onclick=()=>$('#confirm').close();
render();
