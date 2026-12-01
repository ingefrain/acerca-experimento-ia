# ACERCA — 5.09: propuesta técnica de horarios y descansos

> **Estado actualizado — 29/11/2026:** propuesta y §13 aprobados por el propietario, incluida fecha operativa. Implementación local en [informe 5.09](509_IMPLEMENTACION_HORARIOS_DESCANSOS.md). Las referencias «propuesto», «pendiente» y «no ejecutado» del cuerpo conservan el estado histórico de la entrega de diseño; no describen el cierre de implementación. Las precisiones posteriores añaden entrada anticipada, incertidumbre explícita y selección opcional de horario al incorporar. DEMO continúa sin 5.09.


**Fecha:** 29-11-2026, Ciudad de México. **Estado:** diseño para aprobación, no implementado. Entrega exclusivamente documental local; no crea migraciones ni modifica código, bases persistentes, DEMO o producción.

## 1. Alcance y trazabilidad

Se adelanta **5.09, Horarios y asignaciones versionadas**, cuya dependencia principal es 5.02. El resumen informativo se integra con 5.06 existente; no exige desarrollar antes 5.07/5.08 ni el cálculo definitivo 5.10. Último estado documentado de DEMO: SHA `0f19259e386c0b4a9955e9b6404926fa4e98f8e4`, esquema 80. No se realizó otra inspección remota.

Fuentes: [Plan Maestro](00_PLAN_MAESTRO.md), [registro de decisiones](REGISTRO_DECISIONES.md), [D-051–054](DECISIONES_D051_D054.md), [D-056](DECISIONES_D055_D056_POLITICAS_OFFLINE_UX.md), [requisitos](01_ESPECIFICACION_REQUISITOS.md), [permisos](01_MATRIZ_PERMISOS.md), [wireframes](02_WIREFRAMES_HORARIOS_JORNADAS.md), [mockups de personal y horarios](03_MOCKUPS_PERSONAL_HORARIOS.md), sus SVG y [lámina de horarios — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Se conservan originales e IDs. Los cortes históricos de esos documentos no describen por sí solos la disponibilidad actual.

Verificación focalizada del código local: `employments` ya conserva organización, empleado, patronal, vigencia y zona IANA; `LaborAttendance` conserva originales y serializa por relación; `LaborAttendanceState` resuelve tres estados independientemente de la obra; `LaborControl`/`LaborAuthorities` exigen facultades, ámbito y revocación. Se reutilizan estos contratos; no se repitió la auditoría general.

| Fuente | Concreción en 5.09 | Exclusión |
|---|---|---|
| D-020 / RF-HOR-001 | Semana reutilizable, horas distintas por día, turno nocturno | Rotaciones complejas y múltiples turnos programados en un día |
| D-032 / RF-HOR-003 | Fijo, flexible acumulativo o sin descanso programado | Computabilidad remunerada y deducción automática |
| D-051 | Plantillas, asignación por relación, excepciones y vigencias | Gestión manual de versiones por el usuario |
| D-052 / RF-HOR-002 | Tolerancias empresariales o propias, avanzadas | Clasificación definitiva, sanciones o cambio de hora real |
| D-053 | Separar previsto, registrado y estimado; conservar hechos | Horas extraordinarias reconocidas, nómina y jornada definitiva |
| D-054 / RF-JOR-002 | Continuidad de contexto y bolsa entre obras | Nuevo evento de traslado o inferencia de su duración |
| D-056 | Operación cotidiana breve; complejidad progresiva | Ocultar errores, excepciones, política efectiva o incertidumbre |
| RF-DES-001/002 | Cerrado, abierto, consumo, saldo, exceso y regreso | Bloquear el registro por agotar tiempo o cantidad de pausas |
| RF-NOT-001/002 | Aviso visual en la pantalla abierta, previo opcional | Push, correo, Telegram, jobs y entrega en segundo plano |

RF-HOR-003 se cubre parcialmente: modalidad, bolsa y cantidad orientativa; la clasificación remunerada queda pendiente. Un contador no satisface el motor RF-JOR ni toda la entrega de RF-NOT.

## 2. Decisiones propuestas para aprobar juntas

No son nuevas decisiones D ya aprobadas: concretan las cuestiones pendientes de los mockups.

1. **Horario general explícito:** plantilla de una organización, reutilizable entre sus patronales mediante selección autorizada de relaciones. No asignación implícita por pertenencia ni plantilla global entre tenants. Una cuenta multiempresa conserva reglas independientes por relación.
2. **Guardar y asignar:** una operación transaccional crea la versión interna y las asignaciones elegidas. Guardar horario sin empleados y guardar borrador son alternativas; editar no reasigna automáticamente a quienes no se incluyen en la revisión.
3. **Precedencia:** excepción individual vigente > asignación habitual vigente > sin horario. Los defaults empresariales sólo aportan tolerancias, no jornadas ni permisos.
4. **Cambios prospectivos:** mañana como fecha inicial sugerida; hoy sólo sin entrada registrada para el día afectado ni jornada abierta que lo use. Sin retroactividad ordinaria ni cambios de política de una jornada/bolsa ya fijada. Recalcular historia requerirá otra autorización.
5. **Bolsa diaria:** clave organización + relación + fecha operativa; no centro, navegador, versión, sesión ni cada par entrada/salida. Varias sesiones del mismo día operativo comparten consumo. Sin arrastre al siguiente día operativo ni reinicio dentro de jornada abierta, aunque dure varios días.
6. **Captura independiente:** no tener horario, excederlo, exceder la bolsa o el número previsto de pausas no añade rechazos a 5.06. Se mantienen autenticación, centros autorizados y máquina de estados. Secuencia incompatible conserva incidencia; no inventa el evento faltante.
7. **Alcance simple:** un intervalo previsto de trabajo por día; una pausa fija, una bolsa flexible o ninguna pausa prevista. Siempre se permiten múltiples descansos reales; no modalidad mixta fija+flexible ni turnos rotativos complejos.
8. **Fijar contexto:** una entrada aplicada nueva conserva programación y política para la jornada; los siguientes eventos no las recalculan por obra o fecha. Una jornada anterior sin contexto no recibe programación retroactiva.

## 3. Sección Horarios y experiencia de usuario

### 3.1 Navegación y flujo cotidiano

Añadir **Horarios** a la navegación interna de Control de asistencia, entre Empleados y Obras y centros; conservar sidebar exterior y layout responsive compartido. Listado UI-HOR-001: nombre, días/horas, modalidad, personas asignadas y próximo cambio. Estados: Sin asignar, En uso, Cambio programado, Archivado. Acciones: Crear horario, Asignar empleados, Editar, Ver cambios. No columnas de IDs o v1/v2.

Flujo sencillo para una empresa pequeña:

1. **Horario:** nombre, días, entrada y salida. «Mismo horario en días seleccionados» por defecto; «Cambiar por día» revela siete filas. Un día desmarcado queda sin programación, no como ausencia.
2. **Descanso:** elegir modalidad; sólo aparecen sus campos.
3. **Empleados:** buscar y seleccionar varias relaciones, con filtro de patronal. Mostrar nombre, número laboral, patronal y periodo, nunca el ID técnico. Dos relaciones de una persona requieren elección explícita. «Seleccionar todos» fija un conjunto autorizado y un número exacto, no una selección que cambie después del preview.
4. **Desde cuándo:** Desde y Hasta opcional (último día incluido). Zona y «termina al día siguiente» visibles junto a las horas; no escondidos entre opciones técnicas.
5. **Revisión breve:** «Desde el 01/12 aplicará a 8 relaciones; 2 conservarán una excepción hasta el 03/12. Los checados anteriores no cambian». Botón **Guardar y asignar**; sin seleccionados, **Guardar horario**.

No imponer checkbox genérico de conformidad jurídica ni pasos manuales guardar/publicar/asignar/republicar. El backend versiona y valida. Error conserva formulario y presenta personas/fechas conflictivas autorizadas. Un empleado no debe conocer revisiones, claves ni hashes.

```mermaid
flowchart LR
 A[Horario y semana] --> B[Modalidad de descanso]
 B --> C[Relaciones y fecha]
 C --> D[Revisar impacto]
 D --> E[Guardar y asignar]
 D --> F[Corregir conflictos]
 F --> C
```

| Modalidad | Mostrar y exigir | Ocultar, deshabilitar y no enviar |
|---|---|---|
| Fijo | Inicio y regreso; mismo día/día siguiente. Resumen «14:00–16:00 · 120 min previstos» | Bolsa flexible y cantidad de pausas flexible |
| Flexible acumulativo | Minutos diarios positivos, ejemplo 60. Texto «Se suman las pausas de este día operativo» | Inicio y regreso fijos |
| Sin programar | «Sin descanso programado. Se pueden registrar descansos reales» | Todos los campos de horas y bolsa de descanso |

Cambiar por día permite distintas horas y modalidades; copiar una fila a días elegidos facilita edición. El servidor rechaza payloads contradictorios aunque el cliente los oculte. Cambiar modalidad limpia los campos incompatibles enviados; no persistir valores invisibles. Las horas sólo son obligatorias en días programados.

### 3.2 Excepciones, historial y opciones avanzadas

**Cambiar sólo para esta persona:** fechas, motivo, valores afectados y comparación antes/después. El backend materializa la regla completa sin modificar la plantilla. Una excepción puede dejar un día sin horario; registrar hechos sigue permitido. Al finalizar vuelve la asignación habitual vigente, sin evento laboral automático.

**Ver cambios:** fecha de aplicación, autor, motivo, personas afectadas y antes/después. Versiones internas sólo en diagnóstico autorizado. Archivar impide nuevas asignaciones pero conserva las existentes. Quitar un horario desde una fecha requiere revisión explícita del periodo que quedará sin programación.

**Configuración avanzada:** tolerancias de entrada/salida (heredar empresa o especificar), cantidad orientativa de pausas flexibles y aviso visual previo opcional. No incluir parámetros de nómina, computabilidad, sanciones o canales inexistentes. Sin límite bloqueante de pausas. Mostrar siempre el resumen efectivo, cambios futuros, excepciones, errores y falta de datos. Zona IANA preseleccionada; incompatibilidades entre zonas se explican antes de guardar.

### 3.3 Reutilización visual

Conservar componentes reales de Acerca, tokens, tarjetas y estructura de `ux/mockups/personal_horarios/`:

| Referencia existente | Adaptación prevista |
|---|---|
| `UI-HOR-001_v01_mockup_lista.svg` | Vigencia/impacto en lugar de versiones como tarea habitual |
| `UI-HOR-001_v01_mockup_editor_fijo.svg` | Editor y vista previa; integración con selección múltiple y «sin programar» |
| `UI-HOR-001_v01_mockup_editor_nocturno.svg` | Día siguiente, fecha de inicio y zona visibles |
| `UI-HOR-001_v01_mockup_descansos.svg` | Campos condicionales; aviso sólo dentro de pantalla |
| `UI-HOR-001_v01_mockup_tolerancias.svg` | Herencia/valores propios en avanzado; sin clasificación definitiva |
| `UI-HOR-001_v01_mockup_asignar.svg` / `UI-HOR-001_v01_mockup_asignaciones.svg` | Lotes por relación, vigencias e historial legible |
| `UI-HOR-001_v01_mockup_excepcion.svg` | Comparación individual y retorno al habitual |
| `UI-HOR-001_v01_mockup_publicacion.svg` | Comparador dentro de Guardar y asignar; eliminar publicación manual de versión |
| `UI-HOR-001_v01_mockup_mi_horario_movil.svg` | Consulta propia y próxima excepción, sin IDs |
| `UI-DES-001_v01_mockup_agotado.svg` | Saldo/exceso; regreso real disponible |

Los SVG y sus manifiestos permanecen como antecedentes estáticos, sin sustituir sus sellos ni afirmar que ya incluyen estas adaptaciones. UI-JOR-001/002 aporta la separación previsto/registrado/calculado/reconocido; no se implementan sus cálculos ni conformidades en esta fase.

## 4. Modelo de datos

**Siete tablas aditivas**, con organización explícita. No usar avisos de privacidad como horarios. Reutilizar `employments`, `employees`, facultades, auditoría y eventos/streams existentes.

| Tabla propuesta | Datos principales y propósito |
|---|---|
| `labor_schedule_templates` | ID, organización, nombre, revisión, borrador JSON validado opcional, archivado, creador/actualizador. Identidad estable; borrador nunca efectivo |
| `labor_schedule_versions` | Organización, kind template/exception, plantilla o relación propietaria (excluyentes), revisión interna, origen opcional, zona IANA, herencia/valores de tolerancias, cantidad orientativa/aviso previo, hash, creador, comando, created_at/sealed_at. Regla materializada |
| `labor_schedule_days` | Organización/versión, weekday ISO 1–7, día programado, entrada/salida en minutos de reloj y offsets 0/1, modo none/fixed/flexible, inicio/regreso fijo con offsets, bolsa flexible. Siete filas por versión sellada |
| `labor_schedule_policy_versions` | Organización, tolerancias empresariales, fecha de inicio, autor, motivo, hash/revisión interna y supersesión futura. Defaults, nunca una asignación implícita |
| `labor_schedule_assignments` | Organización/empleado/relación, layer base/exception, versión, valid_from/valid_until exclusiva nullable, comando, motivo y superseded_at/by_command. Tramos originales conservados |
| `labor_schedule_changes` | Organización/actor, UUID idempotente, hash de payload normalizado, acción, relaciones afectadas, referencias antes/después, resultado y fecha. Evidencia inmutable del lote, sin secretos |
| `labor_attendance_schedule_contexts` | Organización/empleado/relación, entrada original, fecha operativa, versión/asignación/excepción/default o razón de ausencia, zona/offsets, instantes previstos, snapshot/hash efectivo, entrada origen de bolsa y versión de algoritmo. Inmutable, uno por entrada aplicada nueva |

```mermaid
erDiagram
 ORGANIZATION ||--o{ SCHEDULE_TEMPLATE : owns
 SCHEDULE_TEMPLATE ||--o{ SCHEDULE_VERSION : keeps
 SCHEDULE_VERSION ||--|{ SCHEDULE_DAY : contains
 EMPLOYMENT ||--o{ SCHEDULE_ASSIGNMENT : receives
 SCHEDULE_VERSION ||--o{ SCHEDULE_ASSIGNMENT : fixes
 ATTENDANCE_ENTRY ||--o| SCHEDULE_CONTEXT : freezes
 SCHEDULE_ASSIGNMENT o|--o{ SCHEDULE_CONTEXT : explains
```

### 4.1 Restricciones e integridad

- `UNIQUE(organization_id,id)` y FK compuestas con tenant, empleado y relación según la referencia. Ningún ID sustituye autorización. `ON DELETE RESTRICT` en historia y referencias. Índices por tenant/relación/capa/vigencia/supersesión y tenant/relación/fecha operativa/entrada.
- Cambios: único `(organization_id,actor_user_id,command_id)`; mismo UUID y cuerpo normalizado recupera resultado tras revalidar acceso, cuerpo distinto devuelve 409. Contextos: único `(organization_id,entry_command_id)`; origen de bolsa debe pertenecer al mismo tenant/relación/fecha operativa. Primer contexto se referencia a sí mismo y los posteriores a ese origen.
- Versión template: plantilla del mismo tenant, sin propietario individual. Versión exception: relación propietaria, sin plantilla reutilizable; puede conservar referencia a regla de origen. Impedir asignarla a otra relación mediante claves compuestas y validación de propietario. No compartir excepciones privadas.
- Día no programado: horas y bolsa NULL, modalidad none. Día programado: entrada/salida obligatorias. Minutos 0–1439; entrada en día de anclaje, salida con offset 0/1; intervalo nominal positivo y menor de 24 h. Son cotas técnicas, no límites jurídicos.
- Fijo: extremos obligatorios, bolsa NULL; intervalo positivo dentro del turno previsto considerando offsets. Flexible: bolsa entera 1–1440, extremos fijos NULL. None: todos NULL. Tolerancias NULL (sin configurar) o 0–1440; cantidad orientativa NULL o positiva; aviso previo positivo y menor a la bolsa cuando corresponda. No imponer dos pausas por defecto.
- Validar solapamientos de turnos previstos consecutivos, incluidos domingo/lunes, frontera de versiones y excepciones de días vecinos. Se rechaza programación ambigua, nunca captura real. La interfaz sugiere el día siguiente, pero lo muestra y confirma; no inferirlo silenciosamente.
- Construcción y sellado de versión en una transacción. El sellado verifica siete días y hash. Después bloquear UPDATE/DELETE del contenido y modificación/inserción de hijos mediante triggers. Las APIs nunca usan versiones sin sellar; un fallo revierte toda la construcción. Los borradores editables viven en la plantilla, con revisión optimista.
- Asignaciones conservan fechas/contenido originales. Único UPDATE permitido: pasar una vez a sustituida con comando/actor/fecha; insertar los tramos nuevos. Triggers restringen esa transición. Contextos y comandos de cambio son inmutables. Registrar también `labor_control_events` dentro de la misma transacción.
- No solapamiento también en base: trigger sobre tramos no sustituidos, misma relación/capa y rangos semiabiertos. PostgreSQL bloquea Employment antes del chequeo; SQLite usa transacción de escritura serializada y reintento acotado. Sin extensión btree_gist ni dependencia nueva. Mantener orden de bloqueo compatible con 5.06: empleado y después relación, lotes ordenados. Evitar inversión con permisos/plantillas/defaults y verificar carreras reales. Una comprobación sólo de formulario no es suficiente.

### 4.2 Defaults y tolerancias

Precedencia de programación: excepción completa > versión habitual. Dentro de ella: tolerancia propia > default empresarial vigente > sin configurar. Entrada/salida tienen valores independientes. Guardar procedencia y valores efectivos en el contexto. No redondear instantes ni decidir si tiempo adicional constituye hora extra reconocida.

Defaults empresariales efectivos desde una fecha: elegir la última fecha de inicio no sustituida que sea ≤ fecha operativa; unicidad de inicio no sustituido por organización. Corregir un futuro reemplaza la fila mediante metadatos de supersesión y agrega otra con auditoría, sin editar su contenido. Jornadas y bolsas ya fijadas conservan sus valores. UI muestra el valor efectivo y de dónde proviene, no un selector de versiones empresariales.

## 5. Vigencias, versiones y asignación masiva

Fechas civiles en zona IANA de la relación. Almacenar `[desde,hasta_exclusiva)`; UI acepta Hasta incluido y convierte al día siguiente, validando el límite de fecha. NULL significa sin fin. El rango debe estar dentro de la relación confirmada, incluida una alta futura; no extender sobre baja conocida. Recontratación crea otra relación y exige asignación explícita.

Plantilla con zona explícita: en esta fase sólo asignarla a relaciones con igual zona. Mostrar incompatibles como conflicto; no cambiar la zona de la relación. Para otra zona se copia y revisa la plantilla. Viajar o cambiar de obra no cambia la zona de la jornada abierta.

Sin solapamiento dentro de base ni dentro de excepciones. Excepción sí se superpone a base por diseño; requiere base para todo el rango y materializa las reglas al guardarse. Un cambio posterior de base conserva la excepción, resaltada en el impacto. Quitar base exige resolver explícitamente una excepción dependiente. No combinar excepciones campo por campo. Si el intervalo elegido cruza distintas reglas base ya programadas, dividirlo internamente en tramos y materializar cada regla con los cambios solicitados; presentar el conjunto en una sola revisión/operación. No copiar silenciosamente la regla del primer día a todo el intervalo.

Ejemplo: Ana tiene General desde 01/12 sin final. Cambiar desde 10/12 conserva el tramo original como sustituido e inserta 01/12–10/12 con regla anterior y 10/12–∞ con nueva. Ana ve «Hasta 09/12: 09–18; desde 10/12: 08–17». Excepción del 12/12 se conserva; habitual nuevo reaparece el 13/12. Contextos previos siguen apuntando a sus originales sustituidos. Esto no modifica checados.

**Límite técnico inicial: 200 relaciones por operación**, sin cola ni aplicación parcial. Revalidar en transacción permisos, relación, fecha, zona, conflictos y revisión esperada, con bloqueos estables. Si falla una fila, no cambiar ninguna; presentar sólo conflictos autorizados. Lotes mayores se dividen antes de confirmar, cada uno con comprobante propio, sin prometer atomicidad conjunta.

Preview de sólo lectura: payload normalizado, conjunto autorizado exacto, revisiones e impacto. Token ligado al actor/tenant, caducidad propuesta de diez minutos; no es autorización. POST final recalcula bajo bloqueo: cambios de alcance/datos generan 409 y revisión actualizada sin escribir. Reintentar mismo UUID antes de otro ante respuesta perdida. GET no crea cambios ni marcajes.

Desde hoy sólo si no hay entrada del día afectado ni jornada abierta que lo use. Si hay, rechazar esa fecha y proponer fecha futura; no truncar jornada ni eludirlo con excepción. Una regla futura no cierra la jornada cuando llega su fecha: seguirá con contexto anterior hasta una salida real. La revisión muestra relaciones afectadas, excluidas, excepciones conservadas, futuro que sustituye y datos que no cambian.

## 6. Día operativo, nocturnos e integración con 5.06

**Fecha operativa es una clave informativa de programación/bolsa, no una jornada legal calculada.** Convención propuesta para aprobación:

1. Jornada abierta: usar siempre su entrada y contexto; no elegir de nuevo día/regla por fecha, centro o navegador.
2. Entrada nueva: resolver programación efectiva de fechas locales `d−1` y `d`. Si el instante cae dentro de exactamente un intervalo previsto `[inicio,fin)`, usar su fecha de inicio. Entrada martes 02:00 dentro de lunes 22:00–martes 06:00 usa lunes y sus vigencias.
3. Si no coincide con ninguno, usar fecha civil local de entrada y mostrar «Entrada fuera del intervalo previsto» o «Sin horario previsto». No atribuir por proximidad/tolerancia a un turno anterior. Ambigüedad o resolución temporal inválida: «Programación no determinable», sin bloquear el hecho.
4. **Caso que requiere aceptación expresa:** entrada martes 07:00 después de turno terminado 06:00 no se atribuye automáticamente al lunes. La interpretación posterior requerirá aclaración, conservando la hora original. Esta convención está incluida en el prompt único.
5. Salida 23:50 y reentrada 00:10 dentro del mismo nocturno comparten fecha de inicio y bolsa. Varias sesiones de la misma fecha operativa suman sus pausas. Jornada abierta de varios días conserva una bolsa única; no recarga a medianoche. No hay arrastre al siguiente día operativo ni mezcla de relaciones.

Resolver vigencia por día de inicio del turno, no fecha de retorno. No sobrescribir `labor_attendance_streams.local_date`: actualmente puede representar fecha civil de recepción; la fecha operativa nueva va en el contexto y tiene etiqueta distinta.

Al aceptar entrada, conservar instantes previstos UTC, zona IANA, offsets UTC, fecha operativa, hash/regla y versión del algoritmo. Validar zona contra runtime. Para cambios de reloj IANA, detectar horas inexistentes o dobles; no normalizar silenciosamente. Una ocurrencia ambigua se muestra indeterminada, admitiendo los hechos reales; vista futura advierte el conflicto. Duraciones registradas se restan en UTC, no entre HH:mm. No se implementa arbitraje automático de horas ambiguas.

La primera entrada del día operativo fija origen y política de bolsa; posteriores contextos del mismo día la referencian y conservan presupuesto/consumo, aun con distinta versión visible. El trigger de inserción de contexto bloquea la relación, busca el origen existente para esa fecha y exige referenciarlo; sólo permite autorreferencia si aún no existe ninguno. Las FK compuestas prueban tenant/relación/fecha. Así no basta crear dos autorreferencias distintas para duplicar la bolsa; probarlo también por SQL directo concurrente. Consultar por tenant/relación/fecha, nunca por centro.

Integración mínima: insertar contexto sólo para `entry/applied`, en transacción de `LaborAttendance` bajo bloqueo existente. Un comando ya recibido devuelve su comprobante sin nuevo contexto. La regla presentada antes de Entrada es provisional: la confirmación muestra la realmente fijada. No añadir horario/política al hash del comando ni invalidar reintentos antiguos.

Sin horario es resultado válido persistido, no error técnico. Inconsistencia conocida de programación permite contexto de información insuficiente con diagnóstico, sin denegar por horario. Un fallo DB/commit sigue el protocolo técnico de resultado desconocido: no prometer éxito ni escritura parcial. No convertir excepciones de autenticación/DB en «sin programación».

**Datos anteriores:** sin backfill ni inferencia retroactiva. Jornada abierta antes de 5.09 sigue sin política fijada hasta cierre real; mostrar duración conocida con saldo no disponible. Si el día de una entrada nueva contiene sesiones anteriores sin contexto, indicar cobertura parcial y no presentar bolsa completa o saldo cierto. Reconciliación histórica/calculada queda para otra fase.

## 7. Descanso registrado, previsto y estimado

### 7.1 Cálculos informativos

Usar sólo comandos applied, en orden serializado de persistencia (`id` en el stream), delimitados por entradas reales. Emparejar break_start/break_end según estado. Pending_review permanece visible aparte y no altera el acumulado confirmado. `received_at` es hora autoritativa online; `declared_at` nunca la sustituye. Regreso anterior al inicio o secuencia temporal inconsistente da información insuficiente, no compensación ni minutos negativos.

- `C`: segundos exactos de pausas cerradas conocidas de las sesiones del día operativo.
- `O`: segundos desde inicio registrado de la pausa abierta hasta `server_now`; duración transcurrida **estimada**, no retorno registrado.
- `T=C+O`; `B`: bolsa flexible en segundos. Restante `max(B−T,0)`; exceso `max(T−B,0)`.
- Flexible con pausa abierta: regreso estimado al agotar = inicio de esa pausa + `max(B−C,0)`. El instante permanece estable si no cambia evidencia; no desplazarlo sumando saldo decreciente a la hora actual.
- Agotado: «Tiempo previsto agotado. Registra tu regreso real»; saldo cero, exceso separado, Finalizar descanso disponible. Sin sanción, retorno o salida automática.
- Fijo: regreso **previsto** = fin de ventana, por ejemplo 16:00. Durante pausa abierta, tiempo hasta regreso = `max(fin_ventana−ahora,0)`; después «Regreso previsto hace 10 min». Separar exceso de duración frente a los 120 min programados de retraso respecto de las 16:00. Pausa 15:50–16:10 consume 20 min y vuelve 10 min después del previsto; no significa 10 min de exceso de bolsa.
- Fijo sin pausa abierta: mostrar ventana y consumo cerrado, sin afirmar que descansó de 14 a 16. No convertir la ventana en bolsa gastable a cualquier hora; comparación de duración no concede ni descuenta tiempo.
- Sin pausa programada/sin horario: duración real conocida; bolsa, saldo, exceso y regreso previsto son **no aplicables/no disponibles**, nunca cero como límite. Descansos reales permitidos.

No redondear cada pausa antes de sumar. Calcular segundos, mostrar minutos/segundos o aproximación explícita. No anunciar agotamiento antes de T≥B. El contador se deriva de originales/contextos, no de incrementos persistidos por un timer.

### 7.2 Interfaz del trabajador

Estado y botones de 5.06 siguen prioritarios en 320/390 px. Línea breve: «Previsto hoy: 08:00–17:00 · Flexible 60 min»; durante pausa: «Registrado: 20 min cerrados · En curso: ~30 min · Quedan ~10 min». Detalle en Ver horario y descansos. Exceso, incertidumbre y último comando desconocido permanecen visibles.

| Dato | Presentación y fuente |
|---|---|
| Entrada/salida y ventana fija/bolsa | Previsto / Programado; regla efectiva |
| Pausas cerradas | Registrado; originales emparejados |
| Pausa abierta | En curso · estimado hasta…; inicio real + reloj servidor |
| Restante/exceso | Informativo; estimado cuando incluye pausa abierta; no descuento |
| Regreso fijo | Regreso previsto 16:00 |
| Regreso flexible | Regreso estimado al agotar 15:10 |
| Datos parciales/desactualizados | No se puede determinar el saldo / Última actualización… |

Mi horario requiere sesión y asociación propia; respeta acceso histórico. Cookie laboral sólo obtiene contexto mínimo de su relación al checar, no listas, expedientes ni otros horarios. Mantener selección automática de relación única; si hay varias, calcular exclusivamente para la elegida.

Snapshot servidor: server_now, instante observado, revisión del stream, inicio abierto, consumo cerrado, fecha operativa, procedencia y certeza. Refrescar tras comprobante, al recuperar foco y cada 30 s con pantalla visible. El reloj visual puede avanzar con tiempo monotónico local desde respuesta, nunca con la hora editable del teléfono. Tras suspensión, red perdida o más de 60 s sin respuesta, marcar desactualizado y no presentar saldo actual confirmado. No implementar captura offline ni sustituir recuperación del mismo comando.

Avisos visuales previo/agotado: un anuncio accesible por umbral y descanso; no cada segundo, no permiso push, no promesa con aplicación cerrada. Revalidar al reconectar. No enviar correo/Telegram ni programar jobs en 5.09.

## 8. Permisos y rutas propuestas

Flag `attendance.schedules_enabled=false` por defecto más frontera laboral/allowlist actuales. Fixtures sólo habilitan sus dos tenants. Añadir capacidades a la lista no concede nada a cuentas reales ni a roles existentes.

| Capacidad | Alcance |
|---|---|
| `schedules.view` | Consultar programación/asignaciones expresamente autorizadas |
| `schedules.manage` | Plantillas; concesión organizacional completa, pues se reutilizan entre patronales |
| `schedules.assign` | Cada relación/empleado/patronal del lote y lectura autorizada de su plantilla; incluye excepciones |
| `schedules.policy` | Defaults de organización; no implícitos para residente |

La lectura acotada muestra sólo versiones usadas o seleccionables para relaciones dentro del ámbito; no nombres, contadores globales ni asignados ajenos. En selección de plantilla no se muestran excepciones privadas como opciones reutilizables.

Titular: `LaborControl::own`, sin capacidad administrativa. Crear y asignar exige manage+assign para todo el conjunto. Delegar exige capacidad y authority.delegate, cadena vigente, sin autoasignación. Superadmin, plataforma y rol comercial sin bypass.

Admitir view/assign limitados a patronal o empleado. **Autoridad sólo por centro no habilita horarios en 5.09:** afecta la relación completa incluso fuera de esa obra. Rechazar grants con center_id para estas operaciones hasta diseñar política específica; no convertirlos en globales ni reinterpretar binding.manage. La arquitectura conserva delegación futura sin inventar su alcance.

| Ruta candidata | Operación |
|---|---|
| `/laboral/{org}/horarios` | GET listado; POST crear/guardar/asignar según permisos |
| `/laboral/{org}/horarios/{template}` | GET detalle, PATCH con revisión; POST `/archivar` |
| `/laboral/{org}/horarios/revisar` | POST preview sin escritura, CSRF; declarar antes de ruta dinámica |
| `/laboral/{org}/horarios/asignaciones` | GET autorizado; POST lote idempotente |
| `/laboral/{org}/horarios/excepciones` | POST cambio individual; cancelación prospectiva por comando, sin DELETE de historia |
| `/laboral/{org}/horarios/politica` | GET/PATCH defaults con revisión/idempotencia |
| `/laboral/{org}/mi-horario` | GET propio, sesión y relación autorizada |
| `/laboral/{org}/checar/{plate}/estado` | GET mínimo con credencial, punto y relación autorizados; sin escritura |

Reutilizar CSRF, rate limiting, sesión, permisos tenant y binding. UUID/revisiones son metadatos ocultos. El preview no autoriza ID arbitrario. Errores 403/404/409/422 no filtran identidades ajenas. Contadores/horarios jamás sustituyen validación de servidor.

## 9. Migraciones e implementación local posterior

Propuesta de **dos migraciones nuevas**, sin editar las 19 existentes:

- `2026_11_29_000020_create_labor_schedules`: seis tablas de programación —plantillas, versiones, días, defaults, asignaciones y cambios—, índices, FK y guardas de historia/sellado.
- `2026_11_29_000021_create_labor_attendance_schedule_contexts`: contextos, índices/FK y únicos compuestos de soporte sobre IDs inmutables de comandos existentes cuando sean necesarios para comprobar tenant/empleado/relación. No cambiar enum ni significado de entry/break_start/break_end/exit.

**Contrato local previsto 80→82**, condicionado a que los identificadores sigan libres al implementar. No aplicar ni preparar ahora una operación remota. Si se necesitan otros nombres o más DDL, explicar el inventario antes de ejecutarlo; no reciclar migraciones aplicadas. Sin extensiones ni dependencias nuevas. Ejecutar sólo tras autorización, en SQLite memoria y PostgreSQL 18.7 desechable aislado, con guardas del harness vigente e identificación previa del destino.

Sin backfill, seeds persistentes, concesiones reales, cambio de APP_KEY/credenciales o contratación. Flag apagado conserva 5.06. Una publicación futura requiere paquete, SHA del propietario, ensayo 80→82, contrato y recuperación revisados y autorización separada. **Los sellos 61→80 no validan este código futuro.** No modificar ahora ejecutores ni manifiestos publicados.

Superficies previsibles: servicios de horarios, resolvedor y proyección informativa; rutas/controladores; flag/capacidades; listado/editor; consulta propia y resumen de checador; integración mínima en entrada aplicada de LaborAttendance; fixtures/pruebas/manual. No rediseñar privacidad, autenticación o Billing. El marcador local se actualizará al modificar aplicación en la implementación futura; no en esta entrega documental.

`down()` debe rechazar retirada si existen versiones selladas/asignaciones/contextos/evidencia. No es mecanismo de recuperación de negocio. Probar actualización con fixtures equivalentes al esquema 80, comprobantes y originales anteriores, sin copiarlos de servidores ni usar datos reales. Conservar todos los hashes y comprobar ausencia de nuevos contextos retroactivos. No migrar una base de desarrollo activa para probar.

## 10. Casos de aceptación ficticios

Glop y Grupo Talento identifican las modalidades aportadas por el propietario; no se conectarán sus sistemas. Fixtures **Organización Glop Ficticia** y **Organización Talento Ficticia**, patronales/empleados ficticios separados, mismo modelo y servicios. Entrada/salida, días y fechas siguientes son ejemplos de prueba, no horarios reales confirmados.

| Caso | Configuración / acción | Resultado esperado |
|---|---|---|
| GLOP-01 | Ana y Bruno; Lun–Vie 09–18; fijo 14–16; asignar desde 01/12/2026 | Una operación; sólo campos fijos; ventana de 120 min prevista |
| GLOP-02 | Ana descansa 14:10–16:10 | 120 min registrados; regreso 10 min después del previsto, sin exceso de duración; ninguna corrección a 14–16 |
| GLOP-03 | Inicio 15:50; consulta 16:10 | ~20 min consumidos; regreso previsto hace 10 min; no confundir con bolsa agotada; finalizar disponible |
| GLOP-04 | No inicia pausa y sale 18:05 | No inventar dos horas de descanso ni regreso; salida real conservada |
| TAL-01 | Carla y Diego; Lun–Vie 08–17; flexible 60 min; cantidad sin configurar | Sólo minutos diarios, sin hora fija; asignación conjunta |
| TAL-02 | Carla: cerrado 11:00–11:20; abierto desde 14:30; consulta 15:00 | 20 cerrados + ~30 abiertos = ~50; quedan ~10; regreso estimado 15:10 |
| TAL-03 | La pausa anterior termina 15:20 | 70 min registrados, saldo cero, exceso 10; retorno aceptado |
| TAL-04 | Diego toma tres pausas, cantidad orientativa 2 | Todas conservadas; advertencia sin bloqueo ni sanción |
| VAR-01 | Viernes 08–15 sin pausa prevista; demás días flexible | Viernes sin campos de descanso; pausa real 12:00–12:15 admitida, saldo/exceso no aplicables |
| NOC-01 | Lunes 22–martes 06; fijo martes 02:00–02:30 | +1 visible; fecha operativa lunes; medianoche no reinicia nada |
| NOC-02 | Flexible nocturno, salida 23:50/reentrada 00:10 | Misma fecha operativa, bolsa y consumo anterior |
| MOV-01 | Pausa en Norte y regreso en Sur autorizada | Jornada/consumo continuos, contexto histórico de cada marcaje conservado |
| VER-01 | Cambio a 45 min desde 10/12, excepción 12/12, jornada abierta desde 09/12 | Contexto abierto intacto; nueva regla sólo donde corresponde; excepción no desaparece |
| ISO-01 | Una cuenta ficticia con relaciones en ambas organizaciones | Horarios y consumos separados; ningún cruce de defaults, versiones o permisos |

## 11. Matriz de pruebas prevista — no ejecutada en esta entrega

| ID | Escenario | Nivel / aceptación |
|---|---|---|
| H509-01 | Tres modalidades y campos por día | Unitario, HTTP y navegador: campos/payload correctos; mezcla oculta rechazada |
| H509-02 | GLOP-01–04 y TAL-01–04 | Dos tenants; cifras y horas exactas de §10 |
| H509-03 | Semana variable, sin días, día libre, horas iguales/offsets | Siete filas válidas; errores claros; captura fuera de horario independiente |
| H509-04 | Nocturno, domingo/lunes, salida/reentrada NOC-02 | Día y bolsa estables; sin reset a medianoche |
| H509-05 | Entrada fuera de ventana nocturna | Convención civil explícita; no atribución por proximidad; hecho admitido |
| H509-06 | Hora IANA inexistente/doble y reloj local alterado | Incertidumbre visible, UTC intacto; no normalización silenciosa |
| H509-07 | Turnos solapados en semana/versión/excepción | Rechazo de configuración ambigua; no del marcaje real |
| H509-08 | Lote 1/200/>200, una fila inválida/no autorizada | Atomicidad, selección exacta y cero filtración; nada aplicado si falla una |
| H509-09 | Excepción, día libre, cancelar futuro y volver al habitual | Precedencia única, contexto/historia intactos |
| H509-10 | Baja/recontratación, dos patronales, relaciones simultáneas, zonas | Sin herencia por usuario ni extensión fuera del periodo |
| H509-11 | Borrador, editar/archivar, cambiar defaults | Sin reasignación implícita; valores efectivos y propios correctos |
| H509-12 | Dos sesiones diarias, dos navegadores, logout | Un origen diario; no reset por sesión/dispositivo/versión |
| H509-13 | Traslado a centro autorizado/no autorizado | Acumulado continuo; controles de centros intactos |
| H509-14 | Agotado, descanso extra/omitido y evento incompatible | Registrar hechos válidos; conservar pending_review; no automatismos |
| H509-15 | Segundos/fracciones, umbral exacto, reloj servidor inconsistente | Sin redondeo acumulativo; información insuficiente ante duración imposible |
| H509-16 | Dos ediciones y preview caducado | 409 recuperable; ninguna mezcla de versiones |
| H509-17 | Asignaciones/excepciones concurrentes; SQL directo de fixture | PostgreSQL real: sólo una configuración efectiva; triggers/FK protegen |
| H509-18 | Asignar hoy contra entrada concurrente | Serialización por relación, contexto determinista, bolsa fijada intacta |
| H509-19 | Entry/reintentos/breaks concurrentes | Un contexto por entrada y origen por fecha; estados/idempotencia intactos |
| H509-20 | Respuesta perdida del lote o marcaje | Mismo UUID recupera; cuerpo distinto 409; sin duplicados |
| H509-21 | IDOR: plantilla, versión, excepción o default ajenos | HTTP y FK rechazan; ninguna fuga entre tenants |
| H509-22 | Revocación durante preview/commit, padre revocado o actor inactivo | Revalidación transaccional, sin aplicación parcial |
| H509-23 | Admin-empleado, rol comercial/plataforma y residente | Capacidades expresas; centro/binding no concede horarios globales |
| H509-24 | Cookie laboral en rutas privadas, sesión propia/histórica | Resumen mínimo al checar; expediente sólo con sesión; GET sin efectos |
| H509-25 | Flag apagado, sin horario, programación inconsistente | 5.06 continúa; no denegar por presupuesto ni ocultar resultado desconocido |
| H509-26 | 80→82 con originales y jornada abierta; día parcialmente sin contexto | Sin backfill, hashes intactos, saldo parcial no presentado como completo |
| H509-27 | Inmutabilidad/FK, sellado con días faltantes, cambio de tramos | SQLite y PG: restricción en DB, transacción incompleta revertida |
| H509-28 | Red perdida, pestaña suspendida, retorno y avisos | Obsolescencia/revalidación; sin spam ni promesa de entrega externa |
| H509-29 | 320/390/768/1440, zoom, teclado/lector/táctil | Sin overflow; campos ocultos fuera de foco/árbol; acciones por estado y dos botones horizontales |
| H509-30 | Regresión identidad, privacidad, binding, centros, historial/admin | Suites afectadas; sin cambios en auth/Billing/facultades previas |

Capturas futuras: listado; fijo 14–16; flexible 60; sin descanso; horas por día; nocturno; selección masiva/impacto; excepción; checador 20+30/60, agotado y regreso fijo vencido sin agotamiento. Distinguirlas de SVG históricos. Ejecutar restricciones/carreras en PostgreSQL 18.7 real desechable, no sólo mocks ni SQLite. Las pruebas de esta tabla son obligaciones futuras, no resultados aprobados.

## 12. Estado de esta entrega y decisiones pendientes

Realizado: lectura documental y focalizada de contratos locales, revisión de los SVG y de la lámina de horarios, diseño y actualización del Plan Maestro/manual. No corresponde ejecutar suites de aplicación, crear fixtures, consultar servidores ni correr migraciones para esta entrega documental. Verificación documental de cierre: nueve enlaces relativos resueltos, referencias SVG existentes, 30 casos H509 consecutivos y un único prompt de autorización. Se compararon 1.383 archivos de la línea base local (archivos versionados ajenos a esta entrega y mockups originales): todos conservaron su SHA-256. Código, configuración y migraciones permanecieron intactos respecto del inicio; se preservaron los cambios pendientes ajenos. HEAD continúa en 0f19259e386c0b4a9955e9b6404926fa4e98f8e4. No se ejecutaron pruebas de aplicación ni DDL.

Pendiente de aprobación conjunta: decisiones §2, día operativo/fallback nocturno §6, modelo y DDL, atomicidad de lotes, vigencias prospectivas, permisos y límites del resumen/avisos. No se presume horario real adicional de Glop/Talento. El único prompt siguiente reúne una autorización concreta de implementación local; no autoriza publicación.

## 13. Único prompt posterior de autorización

> **ACERCA — Autorización de implementación local de 5.09**
>
> Apruebo `docs/asistencia/509_PROPUESTA_TECNICA_HORARIOS_DESCANSOS.md`, incluidas las decisiones de §2, la convención de fecha operativa y bolsa diaria de §6, los permisos y las exclusiones. Implementa localmente desde `C:\xampp\htdocs\acerca\site`, preservando cambios ajenos y el worktree auxiliar. Reutiliza los componentes/diseños existentes con la simplificación propuesta; no repitas auditorías generales.
>
> Autorizo las siete tablas aditivas y las dos migraciones nuevas 000020/000021 propuestas, índices, FK, triggers y únicos compuestos de soporte necesarios, sin editar migraciones anteriores. Si los identificadores siguen libres, el contrato local será 80→82. Ejecuta exclusivamente en SQLite memoria y PostgreSQL 18.7 desechable aislado tras verificar las guardas del laboratorio; nunca en bases persistentes, DEMO o producción. Si cambia sustancialmente el inventario o una decisión aprobada, presenta la diferencia concreta antes de ejecutar ese alcance.
>
> Implementa plantillas semanales, horas por día, nocturnos, descansos fijos/flexibles/sin programar, versiones automáticas, asignación masiva atómica por relación, excepciones y vigencias prospectivas. Guardar y asignar será un flujo sencillo con revisión de impacto; no pedir versiones ni IDs al usuario. Tolerancias/parámetros especializados en Configuración avanzada, con herencia y conservación histórica. No concedas capacidades a cuentas reales ni implícitamente a roles administrativos o residentes.
>
> Integra resumen mínimo de checador y consulta propia con sesión, fijando contexto por entrada aplicada y bolsa por relación/fecha operativa. Distingue previsto, registrado y estimado. Conserva acciones válidas, dos botones horizontales, relación única automática, originales, comprobantes, auditoría e idempotencia. No reinicies consumo por traslado, logout, medianoche dentro de jornada abierta ni salida/reentrada del mismo día operativo. Exceder horario/bolsa o carecer de programación no bloquea hechos válidos. No fabriques eventos ni cierres automáticos.
>
> No implementes cálculo definitivo de jornadas, horas extra reconocidas, descuentos, sanciones, nómina, computabilidad remunerada, retroactividad/reconciliación histórica, rotaciones complejas, delegación de horarios por centro sin política específica, 5.07/5.08, Web Push, envíos externos ni offline. Avisos sólo visuales en pantalla abierta. No rediseñes privacidad, autenticación, Billing ni módulos ajenos.
>
> Usa fixtures Glop y Grupo Talento ficticios, separados por organización. Ejecuta H509-01–30 y regresiones afectadas, carreras/restricciones en PostgreSQL, ensayo 80→82 con originales conservados, revisión 320/390/768/1440 y capturas reales. Actualiza Plan Maestro/manual distinguiendo implementación local de disponibilidad DEMO. Actualiza marcador local conforme a AGENTS.md al modificar aplicación; no reutilices sellos previos como evidencia del nuevo código.
>
> Entrega implementación, migraciones, pruebas realmente ejecutadas, capturas, pendientes y siguiente paso. No modifiques bases persistentes, producción, DEMO, ejecutores/manifiestos publicados, notificaciones productivas ni respaldos. No hagas commits, push o despliegues. Detente al concluir implementación y validación local; publicación requiere autorización separada.
