# 5.09 — Implementación local de horarios y descansos

Fecha de cierre: 29/11/2026, Ciudad de México. Alcance autorizado: propuesta 5.09, §13, y precisiones posteriores del propietario. **Implementado y validado localmente; no publicado.** DEMO conserva el commit 0f19259e386c0b4a9955e9b6404926fa4e98f8e4 y el esquema 80 documentados en su publicación anterior; no se conectó a su aplicación/base para esta tarea. Producción tampoco se intervino.

## Resultado funcional

- Sección Horarios: plantillas reutilizables, semana variable, días libres, nocturnos, fijo/flexible/sin descanso programado; campos condicionales, copia a días laborales y detalle progresivo.
- Guardar y asignar con revisión de personas, fechas e impacto; búsqueda por nombre/número, filtro patronal, selección visible explícita y lotes atómicos de hasta 200 relaciones. Preview ligado a actor, organización y contenido; caduca en diez minutos. La confirmación revalida permisos y concurrencia. Reenvío del mismo comando recupera el resultado; otro cuerpo con el mismo UUID produce conflicto.
- Versiones internas selladas, vigencias prospectivas, archivo y consulta histórica. Editar una plantilla no reasigna silenciosamente. Las excepciones conservan automáticamente cada tramo futuro del horario habitual y sólo aplican las diferencias solicitadas. Cancelar una excepción futura no borra su historia.
- Selección **opcional** de horario al incorporar empleado con relación o agregar relación desde su ficha. Usa el mismo servicio de asignación dentro de la transacción; si falla, no deja incorporación parcial. Efectiva desde mañana o desde el inicio posterior. Una ficha existente enlaza a Horarios con su relación seleccionada.
- Tolerancias heredadas o propias y parámetros informativos en Configuración avanzada. No se calculan descuentos, sanciones, nómina ni jornadas definitivas.
- Resumen compacto del trabajador después de los botones: previsto/programado, registrado, estimado, restante, exceso y regreso. Detalle desplegable y consulta propia con sesión. Menú personal, selección única automática, estados, dos botones horizontales e idempotencia de marcajes conservados.

## Fecha operativa y bolsa

El contexto se crea en la misma transacción de una **entry/applied** nueva, bajo el bloqueo de la relación existente. No modifica el comando, hash, comprobante, estado civil `local_date` ni originales de 5.06. Las entradas repetidas por UUID no crean otro contexto. Breaks incompatibles siguen siendo declaraciones pendientes de revisión.

Una jornada abierta conserva contexto hasta la salida real, sin cierres por duración, medianoche, calendario o traslado. Para una nueva entrada se comparan las ocurrencias efectivas del día civil y anterior: coincidencia única usa fecha inicial; fuera de intervalo usa fecha civil y conserva la programación de ese día. No hay atribución por cercanía al nocturno anterior. Entrada anticipada del mismo día muestra previsto y fuera de intervalo.

Hora IANA inexistente/doble o configuración indeterminable conserva el hecho y marca incertidumbre. Un contexto incierto o parcial no promete saldo. Los registros anteriores no reciben backfill; una jornada anterior abierta sigue sin programación fijada. Se conserva la evidencia para una resolución futura sin reescribir eventos.

La primera entrada de relación/fecha operativa fija el origen de la bolsa. Salida/reentrada del mismo día operativo comparte origen y consumo, incluso tras cambio de navegador/obra. Sólo eventos applied participan; pausas cerradas se suman en segundos antes de presentar minutos. Pausa abierta es estimada con reloj del servidor. Flexible: restante/exceso respecto de la bolsa; regreso estimado estable desde inicio de pausa y consumo anterior. Fijo: ventana/regreso previsto y comparación de duración son conceptos distintos. Sin programa no se transforma la ausencia de bolsa en límite cero.

Se revalida cada 30 s visible, al recuperar foco y conexión. Red perdida, suspensión o antigüedad superior a 60 s marca obsolescencia. No hay offline, push, jobs ni notificaciones externas. Agotar bolsa nunca quita Finalizar descanso.

## Tablas y migraciones

| Tabla | Función |
|---|---|
| labor_schedule_templates | Identidad reutilizable, revisión, borrador y archivo |
| labor_schedule_versions | Copia interna sellada, zona, parámetros, origen y hash |
| labor_schedule_days | Siete días, horas/offsets y modalidad coherente |
| labor_schedule_policy_versions | Defaults organizacionales con vigencia e historial |
| labor_schedule_assignments | Tramos base/excepción por relación; supersesión conservada |
| labor_schedule_changes | Comando de gestión, actor, hash y resultado idempotente |
| labor_attendance_schedule_contexts | Entrada, fecha operativa, programación y origen diario inmutables |

- `2026_11_29_000020_create_labor_schedules.php`: seis tablas de gestión, FK compuestas, únicos, restricciones e inmutabilidad/sellado/solapamientos.
- `2026_11_29_000021_create_labor_schedule_contexts.php`: contexto, FK de tenant/empleado/relación, único de origen por fecha e índice compuesto de soporte sobre comandos.
- Contrato **80→82**. Ninguna migración anterior editada. Down rechaza retirar historia; no es recuperación de negocio. Sólo laboratorios desechables; no DDL en bases persistentes.
- Las funciones de trigger admiten recreación tras `migrate:fresh` en el laboratorio PostgreSQL. Se corrigió y probó esa condición durante la validación.

## Permisos, rutas y configuración

Flag `attendance.schedules_enabled`, variable `ATTENDANCE_SCHEDULES_ENABLED`, **false por defecto**; no se editó `.env` ni se habilitaron cuentas reales. Requiere además los límites laborales/organizaciones vigentes. Capacidades explícitas: schedules.view, schedules.manage, schedules.assign, schedules.policy. Manage/policy son organizacionales; view/assign admiten alcance patronal/empleado. Se rechaza delegación por centro. Cadenas revocadas, actores inactivos y roles comerciales/plataforma no obtienen bypass.

| Ruta | Uso |
|---|---|
| GET /laboral/{org}/horarios | Listado, edición, selección, historial y parámetros según facultades |
| POST /laboral/{org}/horarios/revisar | Revisión de impacto sin escritura |
| POST /laboral/{org}/horarios | Confirmación de guardar/asignar/excepción/cancelación/archivo/defaults |
| GET /laboral/{org}/mi-horario | Consulta de relaciones propias, con sesión y asociación aceptada |
| GET /laboral/{org}/checar/{plate}/estado | Estado mínimo con credencial, punto y relación autorizados |

Las rutas candidatas de la propuesta se consolidan en un formulario y un controlador de comandos; no hay endpoints que eludan permisos por usar otra acción. Todas las mutaciones conservan CSRF y origen exacto. El layout personal incluye estas rutas en su política same-origin para que formularios nativos no envíen Origin:null. El endpoint de credencial omite IDs de versiones/asignaciones/defaults y no entrega listas administrativas.

Marcador local en fuente: **#7C3AED 🗓️**. No es marcador publicado ni se modificó en servidor.

## Pruebas y evidencias

| Conjunto | Resultado |
|---|---|
| Regresión SQLite en memoria | 243 pruebas, 3.108 aserciones; incluye identidad, acceso, privacidad, vinculación, centros, marcajes y horarios a ese punto del cierre |
| Focalizadas SQLite finales | 49 pruebas, 311 aserciones: H509-01–30, 18 complementarias y ensayo 80→82 |
| Regresión PostgreSQL 18.7 | 197 pruebas, 2.598 aserciones, 61,928 s |
| Focalizadas PostgreSQL finales | 48 pruebas, 202 aserciones; 36,798 s |
| Concurrencia PostgreSQL | 7 pruebas, 58 aserciones, 14,761 s; procesos independientes y esperas de bloqueo comprobadas |
| Actualización PostgreSQL 80→82 | 1 prueba, 16 aserciones; 3,260 s; originales, comprobantes, stream abierto y reintento conservados |
| Navegador Edge real, HTTP local | Formularios, confirmación, excepción, varios descansos, agotado, pérdida de red/revalidación, sesión propia y menú; 320/390/768/1440 px |

Los conjuntos se solapan; no sumar sus cifras como casos únicos. Las regresiones generales no se repitieron por cambios exclusivamente documentales. Tras los últimos ajustes se reejecutaron las pruebas focalizadas afectadas. La ejecución visual usa kernel de pruebas Laravel, datos ficticios y un único proceso con SQLite `:memory:`; no archivo SQLite. La CSRF de producción no se valida con ese harness: se conserva el middleware y la revisión HTTP comprueba origen; la aceptación HTTPS posterior es una puerta separada.

Matriz trazable de los 30 casos:

| Casos | Evidencia ejecutada |
|---|---|
| H509-01–03 | Modalidades/campos incompatibles, fijo frente a flexible, días libres, semana/duración; vistas reales |
| H509-04–06 | Nocturno/reentrada, anticipada y fuera del nocturno anterior, gap/fold IANA, indeterminación persistida sin saldo |
| H509-07–11 | Solapamientos semanales y entre tramos, lote inválido/200/>200, excepción/cancelación, zonas/periodos/relaciones simultáneas, borrador/archivo/defaults |
| H509-12–15 | Origen compartido, cambio de centro, agotado y pending_review, segundos/umbral/reloj inconsistente; corto 20+40 s sin redondear cada pausa |
| H509-16–20 | Preview vencido/obsoleto, SQL directo, carreras asignación/entrada en ambos órdenes, reintentos concurrentes y respuesta perdida |
| H509-21–24 | Dos organizaciones ficticias, IDOR, revocación propia/padre, actor inactivo, alcance por empleado, centro no permitido, cookie mínima/sesión propia |
| H509-25–27 | Flag apagado, sin programa, legacy parcial, 80→82, hash de originales, FK/inmutabilidad y sellado incompleto |
| H509-28–30 | Red y revalidación reales, cuatro anchos sin overflow, botones iguales y en la primera pantalla móvil, teclado/toque/árbol accesible y regresiones |

Suites: `LaborSchedules509Test`, `LaborSchedules509AdditionalTest`, `LaborSchedules509MigrationTest`, `LaborSchedules509PostgresTest`. La prueba histórica `LaborBreakMigrationTest` ahora delimita correctamente el esquema anterior a 000019 y verifica el total actualizado; conserva comprobación de originales y triggers. Los demás cambios pendientes de pruebas y Telegram se preservan.

Evidencias: [galería](509_GALERIA_HORARIOS.html), [recorrido visual y mediciones — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [PostgreSQL funcional — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [regresión PG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [carreras PG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [80→82 PG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [integridad y hashes — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [SQLite focalizadas — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [regresión SQLite — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

## Herramientas reproducibles y cierre de laboratorios

`scripts/schedules-review/browser-server.php` inicia sólo en 127.0.0.1:8799, usa las guardas de pruebas y SQLite en memoria; no carga la base de desarrollo. La configuración privada temporal contiene exclusivamente credenciales ficticias y no se incorpora a evidencias públicas. `browser-journey.cjs` usa un perfil Edge headless separado, puerto de depuración 9249. El paso `menu` completa teclado/toque sin repetir el ciclo laboral.

El adaptador PostgreSQL reutiliza las guardas comprobadas: clúster nuevo propio de esta tarea, socket privado, sin TCP, versión exacta 180007, rol sin privilegios globales, identidad diferente de comerciales, pruebas en namespace de red aislado. No registra servicios ni reinicia procesos compartidos. Sólo se usa el laboratorio identificado en su manifiesto privado; no hay fallback a DEMO/producción. El cierre y eliminación del laboratorio propio quedan en evidencias stop/purge; no se eliminan laboratorios anteriores ni respaldos.

## Límites y siguiente puerta

- 5.09 aún no está en DEMO. No hubo commits, push, despliegues, modificaciones de su paquete/ejecutores ni migraciones persistentes. El worktree auxiliar se conserva.
- No hay 5.10, nómina, sanciones, descuentos, clasificación remunerada, automatismos de marcaje, geocercas, terminales ni reconciliación retroactiva. Un horario admite un intervalo por día; no rotaciones complejas.
- Falta revisión del propietario, teléfono físico y lector de pantalla humano. El árbol accesible y toque emulado no sustituyen esas comprobaciones.
- La aceptación visual usa un laboratorio; no acredita HTTPS, cookies y despliegue del nuevo código en DEMO. Requiere autorización separada y un nuevo paquete/manifiesto, revisión de esquema 80→82 y recuperación compatible. No reutilizar los sellos del paquete de 137 archivos de la publicación anterior.
- No se conceden permisos ni se deciden políticas reales de Glop o Grupo Talento. Sus escenarios son ficticios de aceptación.

La tarea se detiene después de la implementación y validación local.
