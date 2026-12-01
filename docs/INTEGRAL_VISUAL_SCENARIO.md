# Escenario visual integral pre-MVP

Actualización posterior: [UX Polish operativo](UX_POLISH_OPERATIVO.md) implementa ajustes de Clientes, Cobranza y Planes. El escenario actual incluye 43 vistas. Los hallazgos y cifras siguientes conservan la auditoría inicial como referencia.

Fecha de auditoría: 26/09/2026. Reloj del escenario: 28/09/2026, 08:00, America/Mexico_City.

Abrir el [índice local](http://127.0.0.1:18771/). Son renders de las vistas actuales, con datos ficticios compartidos, para revisión previa a cambios UX. Esta tarea no modifica la aplicación.

## A. Arquitectura de fixtures

`IntegralVisualScenarioTest` construye el esquema existente mediante `RefreshDatabase`, exclusivamente en SQLite `:memory:` y entorno `testing`. La guarda se ejecuta antes del refresco y rechaza otras conexiones, archivos de base de datos y URLs de conexión. El constructor del escenario tiene una segunda guarda.

`IntegralVisualScenario` crea el catálogo real mediante `CommercialCatalogInitializer` y `PrelaunchPlanCatalog`. Contrata mediante `BillingService`, conservando snapshots y límites reales. Crea los recursos relacionados y consulta los servicios actuales de progreso, disponibilidad y resumen comercial. No sustituye porcentajes ni resultados de controladores por números ficticios.

El test ejecuta 40 GET internos, registra el número de consultas y exporta HTML, índice y manifiesto. La base desaparece al finalizar el proceso. `VisualPageExporter` elimina scripts, tokens ocultos, manejadores de eventos, acciones de formularios y enlaces externos; conserva enlaces entre capturas conocidas. `billing_visual_preview.py --pages` sirve únicamente las capturas y assets locales en loopback, sin arrancar Laravel, conectarse a una base o aceptar escrituras. La política CSP impide scripts, envíos de formularios y conexiones desde el navegador.

Mail, Notification, Queue y Bus están simulados; HTTP prohíbe solicitudes inesperadas. Los canales y Mercado Pago están deshabilitados para esta ejecución. No hay ruta, comando ni seeder de fixtures registrado en la aplicación, ni acceso a este escenario desde producción.

Los botones de escritura y filtros dinámicos del visor están deshabilitados. Los filtros disponibles se revisan mediante variantes del índice; los desplegables HTML nativos conservan su comportamiento. No equivale a un E2E interactivo de formularios ni de JavaScript. La búsqueda global no ejecuta consultas desde este visor. Estas limitaciones no se contabilizan como defectos del producto.

Archivos de esta tarea:

- `tests/Fixtures/IntegralVisualScenario.php`: nuevo constructor del escenario.
- `tests/Fixtures/VisualPageExporter.php`: nuevo exportador seguro.
- `tests/Feature/IntegralVisualScenarioTest.php`: nuevas pruebas de infraestructura y generación.
- `scripts/billing_visual_preview.py`: ampliación con directorio de páginas; conserva el modo de fixture individual de Cobranza.
- `docs/INTEGRAL_VISUAL_SCENARIO.md`: este informe.

Los demás cambios ya presentes en el árbol de trabajo se conservaron.

## B. Clientes ficticios creados

| Cliente | Plan / estado efectivo | Progreso real | Contexto compartido |
|---|---|---:|---|
| Café Acerca | Pro / trial | 93% | Seis soluciones, Smart Link, micrositio, menú, agenda, leads, 12 eventos QR/NFC; cargo pagado en dos abonos; seguimiento próximo; dos verificaciones pendientes |
| Barber Shop | Agenda / active | 73% | Servicio, profesional y horario; citas futuras; saldo parcial $199; seguimiento hoy; invitación regenerada; renovación 02/10 |
| Barbería Acerca | Agenda / expired | 20% | Servicio sin profesional; cargo vencido $349; invitación expirada; seguimiento atrasado |
| Emiliano | Presencia / active | 57% | Reseñas/Smart Link y micrositio incompleto; sin Agenda; actividad de hace 45 días; cargo pagado; sin seguimiento |
| Restaurante Demo | Conversión / active | 100% | Menú, Agenda y Leads; configuración terminada; cargo pendiente $449 y otro cancelado; seguimiento próximo y uno completado |
| Negocio sin completar | Menú Esencial / trial | 27% | Sin recursos ni cargos; invitación nueva; sin uso registrado |

Se agregan 23 clientes sintéticos con los seis planes y estados existentes, más un borrador sin contrato: **30 organizaciones**. Permiten ver 20 filas y una segunda página de 10. Los registros sintéticos no inventan actividad: no tienen recursos ni cargos. Estado contractual y saldo son dimensiones independientes; un contrato `past_due` no fabrica un cargo.

Todos los contactos usan identidades ficticias y `example.test`. No se incorporaron datos personales reales.

## C. Estados cubiertos

| Área | Cobertura |
|---|---|
| Suscripciones | trial, active, past_due, expired, cancelled y borrador sin contrato |
| Configuración | 10% mínimo, 20/27% bajos, 57% intermedio, 73% parcial, 93% casi completo, 100% terminado |
| Actividad | Reciente, antigua y sin uso |
| Seguimientos | Pendiente próximo, hoy, atrasado, completado y cliente sin seguimiento |
| Invitaciones | Nueva vigente, expirada, usada y regeneración real: anterior revocada más nueva vigente |
| Cobranza | Pendiente, parcial, vencido, pagado, cancelado; dos pagos para un cargo |
| Leads | new, contacted y closed; resultado vacío y detalle |
| Agenda | pending, confirmed y cancelled; día completo, día parcial, bloqueo y configuración incompleta |
| Notificaciones | Estado real de canales deshabilitados; no se fabricaron estados de entrega |

No se forzó un 0%: el nombre del negocio ya aporta progreso y el borrador mínimo queda en 10%. Los porcentajes aproximados solicitados se representan mediante requisitos reales. El modelo de seguimiento registra autor y quién completó; no existe una asignación independiente de responsable, por lo que no se inventó ese campo. Tampoco se inventaron estados de leads adicionales.

## D. Pantallas disponibles para revisión

El índice enlaza las **40 capturas**. Cada una incluye un enlace para volver al índice. Todas proceden de un único grafo de datos.

| Grupo | Vistas y variantes |
|---|---|
| Dashboard | Operación con actividad y alertas |
| Clientes | Páginas 1 y 2; vencidos; sin actividad; vencen en siete días |
| Seguimientos | Pendientes, hoy/atrasados, completados |
| Invitaciones | Todas y no usadas; acceso de Barbería Acerca |
| Cobranza | Global, vencidos y ficha de Barber Shop |
| Catálogo | Seis planes y seis soluciones |
| Onboarding | Los seis perfiles, más seguimiento en ficha de Café Acerca |
| Leads | Listado, sin resultados y detalle |
| Agenda | Listado global y de Barber Shop; calendario global y de Barber Shop; entrada de configuración; configuración completa/incompleta; día lleno; horas/bloqueo; disponibilidad parcial; Emiliano sin citas |
| Notificaciones | Configuración y estado de canales |

Las rutas capturadas se conservan en `manifest.json`. En Agenda se comprobó un clic desde Configuración a Citas conservando Barber Shop. Las capturas canónicas permiten navegar entre las tres pestañas; los enlaces de fechas o detalles no capturados quedan deshabilitados, sin redirigir a la base normal.

## E. Dashboard con actividad

Muestra 1 cliente próximo a vencer, 6 vencidos, 1 cargo vencido, 25 clientes sin actividad reciente, 3 invitaciones no usadas y 2 seguimientos de hoy/atrasados. Cobrado: $1,028; pendiente: $997; vencido: $349; tres cargos con saldo. Se mantienen CTA Crear cliente, atención primero y tarjetas para métricas.

La frase «30 negocios habilitados para operar» cuenta organizaciones `is_active`, aunque incluye contratos vencidos y cancelados. Conviene precisar el copy. El bloque inferior «Seguimientos para hoy» también contiene el atrasado del 25/09. Ver prioridades en Q.

## F. Clientes

La tabla permite comparar plan, estado, configuración, actividad, próxima acción, saldo y renovación. Los seis negocios mantienen el mismo contexto que en las fichas y Cobranza. Los filtros se presentan compactos y los saldos vencidos se distinguen.

La paginación revela un defecto real al superar 20 registros: `pagination.previous`, `pagination.next`, texto en inglés y SVG demasiado grandes, con mucho espacio vertical. La vista usa `links()` y no hay plantilla personalizada de paginación; los estilos locales no cubren las clases de la plantilla predeterminada. No es consecuencia de deshabilitar scripts. Debe corregirse de forma compartida tras aprobar la propuesta.

Se revisó también a 390 px: la tabla queda en un contenedor horizontal de 345 px, con contenido de 1,030 px; no desborda el documento. Es una comprobación básica de CSS, no una validación de menú móvil con JavaScript.

## G. Seguimientos

Cuatro pendientes: Café +3 días, Barber hoy, Barbería -3 días, Restaurante +2 días; uno completado en Restaurante. La tabla conserva fecha, nota, cliente, autor, estado y acciones. Mantener tabla; no regresar a cards por registro. La columna de estado concentra acciones y puede compactarse si aumenta el volumen. La variante completada muestra el cierre sin simular nuevas ejecuciones.

## H. Activaciones / Invitaciones

Cinco registros: dos vigentes, una expirada, una usada y una revocada por regeneración. Tres son no usados y no revocados. El historial de Barber Shop muestra correctamente el enlace anterior y el actual. No se exportan tokens ni se envían correos.

La tabla y sus avisos distinguen validez de fecha y acceso efectivo. En el historial completo, «Generar nuevo enlace» se repite tanto en la fila vigente como en la revocada del mismo usuario: conviene concentrar la acción por usuario o aclarar cuál es el enlace actual. Mantener tabla e historial.

## I. Cobranza

Seis cargos y cuatro pagos. Dos cargos pagados, uno parcial, uno vencido, uno pendiente y uno cancelado. Café tiene dos abonos ($300 + $349); Barber un abono de $150 sobre $349; Emiliano un pago de $229.

| Métrica real | MXN |
|---|---:|
| Cobrado este mes | $1,028 |
| Cargos emitidos, excluyendo cancelado | $2,025 |
| Saldo pendiente | $997 |
| Saldo vencido | $349 |

Las tablas Cargos/Pagos son adecuadas. Importes, abonos y saldo se comparan con claridad. Se conservan cards para los seis indicadores. El filtro de vencidos mantiene los pagos, con explicación de que estado/saldo sólo filtran cargos; no es un error. El resumen global está identificado como global. No se alteraron fórmulas, cancelación ni aplicación de pagos.

## J. Planes

Se usa `PrelaunchPlanCatalog::OFFERS`, sin catálogo alternativo:

| Plan mensual | MXN | Límites explícitos del catálogo |
|---|---:|---|
| Presencia | 229 | Reseñas, Smart Links y Micrositio; sin nuevos límites inventados |
| Menú Esencial | 129 | 1 sucursal; 1,000 vistas de menú/mes |
| Menú Negocio | 229 | 1 sucursal; 5,000 vistas de menú/mes |
| Agenda | 349 | 3 profesionales |
| Conversión | 449 | 1 sucursal; 5,000 vistas de menú/mes; 5 profesionales; Leads |
| Pro | 649 | Seis soluciones; 3 sucursales; 20,000 vistas de menú/mes; 10 profesionales |

Las seis ofertas están activas, como en la fuente aprobada. Los formularios reflejan esos valores. No se simulan sincronizaciones ni planes remotos de Mercado Pago.

La pantalla supera 11,000 px de altura a 1440 px de ancho porque repite editor, soluciones y sección Mercado Pago en cada plan. Es difícil comparar ofertas. Propuesta: tabla resumen con precio, soluciones, límites y estado; edición y detalle Mercado Pago por plan, bajo demanda. No cambiar semántica ni snapshots.

## K. Soluciones

Seis soluciones reales, agrupadas por capa: Adquisición y Conversión. Descripciones, estado y «Editar solución» contextual funcionan bien para un catálogo pequeño. Mantener cards con edición plegada; una tabla no aporta suficiente beneficio aquí. Compactar márgenes o evaluar dos columnas es prioridad baja. Los límites permanecen en Planes.

## L. Onboarding

El avance usa `OnboardingProgressService`. Restaurante tiene las verificaciones y la finalización; Café conserva dos comprobaciones pendientes. Barbería expone la falta de profesional; Emiliano no incorpora Agenda; Negocio sin completar no tiene recursos.

El siguiente paso recomendado y los pasos completos/pendientes son claros. En Café, la lista de comprobaciones aparece dos veces: resumen con marcas y formulario de checkboxes. Propuesta: unificar en una sola lista editable con contexto de autor/fecha. El 93% junto a «5 de 6 pasos» es un cálculo por requisitos, no una división simple; una ayuda breve evitaría confusión. Mantener paneles por paso, no convertir el asistente en tabla.

## M. Leads

Ocho leads, cuatro por Café y Restaurante, con nuevos/contactados/cerrados. El listado ya es tabla; filtros por texto, servicio y estado y acción Ver resultan adecuados. Hay captura vacía y detalle.

Dos puntos para corregir después: la columna «Negocio» usa `business_name` del prospecto y no identifica inequívocamente la organización propietaria en una vista global; además, las fechas muestran 14:00 mientras otras superficies usan 08:00 CDMX. Las vistas de Leads formatean `created_at` sin conversión de zona. Proponer contexto de organización y presentación de fecha consistente; no cambiar filtros, permisos ni tenancy en esta tarea.

## N. Agenda

Hay tres agendas completas, un servicio incompleto, tres profesionales y 18 citas (3 pendientes, 12 confirmadas, 3 canceladas). Se generaron horarios de lunes a viernes y un bloqueo por profesional. Barber Shop tiene lunes 28/09 de 09–11 totalmente ocupado; martes 29/09 de 09–12 parcialmente ocupado y bloqueo de 11–12. La consulta real devuelve cero slots el lunes y disponibilidad el martes; la cancelada libera su horario.

La tabla de citas conserva organización, profesional, servicio, estado y origen. Las tres pestañas y el sidebar Agenda son coherentes. Mantener tabla para el listado y paneles de configuración para los cuatro pasos.

El calendario global distribuye siete días en filas de tres columnas a 1440 px. Doce citas del lunes hacen que los días vacíos de esa fila queden muy altos y jueves-domingo aparezcan mucho más abajo. Proponer agenda diaria compacta, resumen de ocupación y detalle por día; conservar una alternativa semanal. Configuración distingue correctamente «Lista para recibir citas» de «No hay horarios libres para esta fecha»: preparación del servicio y ocupación son conceptos distintos.

## O. Notificaciones

La superficie existente informa únicamente Email, Avisos internos y Telegram habilitados/deshabilitados; avisa que configuración no confirma entrega. Se mantiene esa card. En el escenario los tres canales están deshabilitados deliberadamente.

Existe la tabla estándar `notifications` con `read_at`, pero no es un registro de entrega SMTP con estados pendiente/enviado/fallido. No se introdujo una pantalla ni un pipeline artificial. Para revisar entregas haría falta una tarea posterior de observabilidad. No se ejecutaron workers, jobs ni mensajes de prueba.

## P. Performance / queries

Consultas de cada GET con logging de Laravel, excluyendo construcción del fixture. No se exporta SQL ni bindings. Son conteos de SQLite en memoria, no mediciones de latencia ni planes de ejecución MySQL.

| Pantalla | Consultas |
|---|---:|
| Dashboard | 22 |
| Clientes, página 1 / 2 | 13 / 11 |
| Clientes vencidos / inactivos / próxima renovación | 11 / 11 / 13 |
| Seguimientos pendientes / hoy-atrasados / completados | 6 / 6 / 7 |
| Invitaciones todas / no usadas | 6 / 6 |
| Cobranza global / vencidos | 13 / 13 |
| Planes / Soluciones | 5 / 2 |
| Leads listado / vacío / detalle | 3 / 2 / 2 |
| Agenda listado / calendario | 10 / 9 |
| Agenda configuración / disponibilidad | 17 / 25 |
| Agenda incompleta / Emiliano sin citas | 11 / 6 |
| Onboarding Café / Barber / Barbería | 51 / 40 / 36 |
| Onboarding Emiliano / Restaurante / vacío | 39 / 43 / 32 |
| Notificaciones y configuración | 1 |

Clientes usa relaciones y agregaciones, y la segunda página no multiplica consultas por fila; tiene menos relaciones pobladas. Esto no demuestra rendimiento ilimitado. El detalle de organización merece revisión: carga historial, privacidad, seguimientos, cobros, pagos y contratos incluso cuando sólo se muestra Resumen. Proponer carga por sección; no se optimizó el backend ahora. El manifiesto contiene todos los conteos.

## Q. Auditoría UX priorizada

Prioridad ALTA: afecta lectura o decisión principal. MEDIA: fricción operativa o escalabilidad. BAJA: mejora de claridad/densidad sin bloqueo observado.

| Pantalla | Hallazgo | Prioridad | Recomendación |
|---|---|---|---|
| Clientes | Paginación sin traducir, flechas enormes y hueco vertical al superar 20 filas | ALTA | Plantilla compartida de paginación compatible con CSS y traducciones españolas |
| Dashboard | «30 habilitados para operar» incluye contratos vencidos/cancelados | ALTA | Diferenciar organización habilitada de estado efectivo de acceso; revisar copy antes de cambiar métricas |
| Planes | Editores completos repetidos impiden comparar seis ofertas | ALTA | Tabla resumen y edición/detalle por plan |
| Calendario | Día cargado estira columnas vacías; segunda mitad de la semana muy abajo | ALTA | Vista compacta por día y resumen de ocupación; conservar calendario como alternativa |
| Leads | «Negocio» es el del prospecto, no identifica propietario del lead global | MEDIA | Mostrar organización propietaria de forma explícita |
| Leads | Hora sin conversión a la zona usada por Agenda/Seguimientos | MEDIA | Usar presentación horaria común y zona configurada |
| Onboarding | Verificaciones duplicadas en resumen y formulario | MEDIA | Una lista con controles y metadatos de verificación |
| Dashboard | «Seguimientos para hoy» incluye atrasados; «activaciones» difiere de Invitaciones | MEDIA | Homogeneizar títulos: hoy y atrasados / invitaciones no usadas |
| Invitaciones | Acción de regenerar repetida en histórica revocada y vigente del mismo usuario | MEDIA | Destacar enlace vigente y concentrar acción por usuario |
| Ficha de cliente | 32–51 consultas y carga de secciones no visibles | MEDIA | Cargar datos según sección; medir después con motor habitual |
| Notificaciones | No permite comprobar estado de entrega | MEDIA | Proponer registro operativo en otra tarea; no inferir entrega de la configuración |
| Seguimientos | Estado y acciones comparten columna y altura | BAJA | Compactar acciones si aumenta el volumen; mantener tabla |
| Onboarding/Clientes | Porcentaje ponderado junto a cantidad de pasos puede parecer inconsistente | BAJA | Aclarar cálculo por requisitos con ayuda discreta |
| Soluciones | Cards de una columna consumen espacio, pero sólo son seis conceptos | BAJA | Mantener cards; evaluar densidad/columnas sin convertir a tabla automáticamente |
| Cobranza | Resumen global y filtros tienen alcances distintos, ya explicados | BAJA | Conservar explicación visible y separación Cargos/Pagos; no rediseño necesario ahora |
| Agenda configuración | Preparación y disponibilidad son estados distintos, correctamente mostrados | BAJA | Conservar jerarquía; no tratar un día lleno como configuración incompleta |

Inspección desktop de las once áreas, con capturas reales guardadas en `%TEMP%/acerca-integral-visual`. Evidencias: `dashboard.png`, `dashboard-top.png`, `clients.png`, `followups.png`, `invitations.png`, `billing.png`, `plans.png`, `onboarding.png`, `leads.png`, `appointments.png`, `calendar.png`, `agenda-full.png`, `notifications.png` y comprobación básica `clients-mobile.png`. El visor es estático; acciones atenuadas, búsquedas y formularios inactivos son parte del aislamiento.

## R. Tests y reproducción

Resultado: **2 tests, 99 assertions, OK**, con exportación de 40 páginas. Pint: passed para los tres archivos PHP nuevos. Se comprueban respuestas 200, escenario compartido, día lleno/parcial, sanitización y ausencia de envíos/despachos/HTTP/jobs. No se añadió una batería extensa de asserts sobre textos ficticios ni se ejecutó la suite completa.

El servidor local respondió 200 para índice/captura, 404 para salida del directorio mediante traversal y 501 para POST; se comprobó CSP con `form-action 'none'`. Sintaxis Python y `git diff --check` sin errores.

Desde la raíz del proyecto, PowerShell sin codificación:

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
$env:VIEW_COMPILED_PATH=Join-Path $env:TEMP 'acerca-integral-views'
$env:INTEGRAL_VISUAL_EXPORT=Join-Path $env:TEMP 'acerca-integral-visual'
& C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit tests/Feature/IntegralVisualScenarioTest.php
```

Las variables sólo afectan a esa sesión; no se modifica `.env`. Para servir las capturas si el visor ya no está activo, en otra terminal:

```powershell
& C:\Users\ing_e\AppData\Local\Programs\Python\Python311\python.exe scripts/billing_visual_preview.py --pages "$env:TEMP/acerca-integral-visual" --assets "C:/xampp/htdocs/acerca/site/public/assets" --port 18771
```

Abrir `http://127.0.0.1:18771/`. La salida es temporal y se puede regenerar; detener el servidor con Ctrl+C. No repetir el arranque si el puerto ya está ocupado por este visor.

## S. Base de datos y alcance

- **Sin migraciones nuevas ni migraciones ejecutadas contra la base real.** El esquema existente sólo se recreó en SQLite en memoria para las pruebas.
- **Sin datos demo en acerca_dev.** No se usó `migrate:fresh` contra ella.
- **Sin correos reales.** Sin notificaciones reales, jobs despachados ni workers ejecutados.
- **Sin Mercado Pago remoto.** Ninguna solicitud HTTP saliente del escenario.
- Sin modificar efra.biz ni acerca.mx.
- Sin cambios de billing semantics, catálogo, contratos, enforcement o lógica de Agenda.
- **Sin commit, push ni deploy.**

Las propuestas UX quedan documentadas para la revisión visual del usuario; no están implementadas.
