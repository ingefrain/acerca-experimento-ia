# ACERCA Asistencia — Escenarios de referencia CPQ Concreto

**Versión:** 0.2 · **Fecha:** 28-11-2026 · **Estado:** escenarios de diseño y prueba, no autorización de piloto real. Datos D-035 declarados por propietario, no verificados en sitio. No registrar CPQ ni empleados reales en DEMO por este documento.

## 1. Operación reportada

| Dato | Referencia |
|---|---|
| Plantilla | ~6, hasta 30 trabajadores |
| Obras | 2 actualmente, hasta 6; cambian en la semana |
| Residente | 1 |
| Horario habitual | 07:00–17:00 |
| Comida | Usual 13:00–14:00; excepcionalmente cambia o se omite |
| Red | Escasa o inexistente en obra |
| Asistencia actual | Lista en libreta |
| Movilidad | Desplazamientos frecuentes entre obras |

Datos pendientes: razón social/RFC, días laborados y descansos semanales, duración de cortes, dispositivos disponibles (incluido residente), uso personal o compartido, acceso a correo y PIN/credencial, geografía y extensión de obras, forma de registrar traslados, condiciones de comida (libertad de salir, disponibilidad), quién administra/revisa y confirma jornadas, forma actual de entrega de reportes. No convertir ejemplos en reglas de nómina.

## 2. Casos candidatos de aceptación

| ID | Escenario ficticio | Resultado esperado |
|---|---|---|
| CPQ-01 | 07:00 entra, 13:00 inicia comida, 14:00 vuelve, 17:00 sale | 10 h de intervalo; 9 h efectivas sólo si pausa no computable. Clasificar conforme a reglas aprobadas; no asumir 9 h ordinarias. |
| CPQ-02 | Comida se mueve de horario por operación | Registrar tiempos reales sin forzar 13:00–14:00; preservar anomalía si aplica. |
| CPQ-03 | No toma comida | No inventar pausa; jornada incompleta sólo si hay datos faltantes, o incidencia si se confirma omisión. Revisar descanso legal y tiempo efectivo. |
| CPQ-04 | Trabajador entra en A y sale en B | Una jornada y dos centros; permitir por política D-031. No generar salida y entrada artificiales ni descanso por traslado. |
| CPQ-05 | Obra fuera de asignación | Incidencia o alternativa supervisada según política vigente, no ausencia automática. |
| CPQ-06 | Olvida teléfono | Terminal compartida, PIN/credencial disponible o captura asistida con motivo y actor; trabajador conserva acceso posterior. |
| CPQ-07 | Sin teléfono ni correo personal | Alta/invitación QR online supervisada; terminal como alternativa, recuperación según D-030; no inventar correo. |
| CPQ-08 | Residente prepara terminal y llega sin red | Offline aprobado como capacidad (D-046), protocolo técnico por validar: guarda entradas localmente con UUID y hora declarada; no muestra confirmación de servidor. |
| CPQ-09 | Recupera señal, luego la pierde | Sincroniza por lote; mismo UUID, acuse por registro, no duplica al reintentar. |
| CPQ-10 | Reloj incoherente, dispositivo revocado o cola perdida | Conciliación trazable; libreta de contingencia; no modificar hora de recepción ni dar permiso silencioso. |
| CPQ-11 | Evento tardío tras cierre semanal | Revisión y nueva versión si afecta jornada; ambos lados confirman explícitamente versión exacta. |
| CPQ-12 | Hasta 30 trabajadores, 6 obras, un residente | Ensayar uso rápido de terminal, cambio de obra, roles, cola local y captura sin depender de un residente presente simultáneamente en todos los centros. Definir suplentes autorizados y contingencia. |
| CPQ-13 | Trabajador de otro tenant con mismo número | Denegar acceso y no exponer datos; código corto empresa y contexto laboral inequívocos. |
| CPQ-14 | Se agota descanso y olvida regreso | Aviso si canal disponible y estado conocido (Web Push en MVP, D-044); nunca cerrar por aviso; si sin red, no prometer entrega ni inferir ausencia. |
| CPQ-15 | Residente recibe una obra nueva | Admin autorizado la crea y fija límites/delegación; residente configura placa y ubicación sólo de esa obra. Intento de crear obra o ampliar límites denegado. |
| CPQ-16 | Placa de obra concluida se instala en otra | Retirar asignación anterior, configurar nueva; QR conserva URL. Eventos anteriores siguen en obra original, nueva captura requiere versión vigente; reintento viejo no se reatribuye. |
| CPQ-17 | Residente propone radio mayor al permitido o política cambia durante edición | Servidor rechaza guardado, explica límites vigentes y conserva configuración previa; ofrecer resolución/contingencia, sin mutación histórica. |
| CPQ-18 | Empleado sin correo activa push, otro lo rechaza, tercero no tiene red | Suscripción voluntaria si compatible; alternativas para los demás. Avisos no acreditan lectura, marcaje o falta. No exigir permiso para checar. |

Referencia legal de cálculo: LFT arts. 58–68, incluyendo arts. 63/64; texto oficial disponible en https://www.diputados.gob.mx/LeyesBiblio/pdf/LFT.pdf. Revisión de calendario, distribución, descansos efectivos y lineamientos STPS antes de declarar cumplimiento. No se realizó nueva búsqueda exhaustiva de lineamientos para esta actualización.

## 3. Estrategia del piloto

Primero ensayos local/DEMO con datos ficticios, incluyendo dos tenants y simulaciones de modo avión/almacenamiento; luego piloto real paralelo a libreta, autorizado por CPQ y con aviso laboral, retención, reglas y controles aprobados. La libreta permanece como respaldo hasta demostrar continuidad y conciliación. Medir éxito, latencia, eventos pendientes, duración sin red, pérdidas, tiempo de sincronización, ajustes, facilidad de uso y confirmaciones bilaterales. No abandonar el control existente por disponibilidad teórica de PWA. No asumir que un único teléfono del residente cubre todas las obras: decidir suplentes, dispositivos y rutas alternativas después de observar operación.
