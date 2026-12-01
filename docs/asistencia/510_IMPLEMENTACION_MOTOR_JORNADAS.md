# 5.10 — Implementación local del motor técnico de jornadas

29/11/2026. **Implementado y probado localmente; apagado por defecto.** Base Git `31dc175023d6ce4b535638fba525810ae59e524c`; cambios UX anteriores aceptados y conservados. Marcador local **#0F766E ⏳**. No publicación preparada, commits, push, despliegues ni intervención en DEMO/producción. DEMO conserva esquema 84 y #0891B2 🧭. PostgreSQL disponible en el equipo: **18.6**; no se instalaron motores/dependencias ni se usó el VPS.

## 1. Modelo y migraciones

Dos migraciones aditivas: `2026_11_29_000024_create_labor_journey_results.php` y `2026_11_29_000025_guard_labor_journey_results.php`. Contrato local **84→86**, probado exclusivamente en SQLite memoria y clúster PostgreSQL local propio desechable. Ninguna migración anterior fue editada.

| Tabla | Responsabilidad |
|---|---|
| labor_calculation_policy_versions | Política técnica inmutable: algoritmo, definición exacta, digest, autor y creación. Inicialización idempotente por organización/definición; no configurador jurídico. |
| labor_journey_result_versions | Resultado por episodio o día; organización, patronal, empleado, relación, fecha operativa/zona, versión interna, entradas/salida JSON, hashes, estado, política y sello. |
| labor_journey_result_inputs | Referencias a originales exactos, digest de su snapshot y disposición applied/pending_review; FK compuestas impiden cruzar organización, empleado o relación. |
| labor_journey_findings | Hallazgos ordenados e inmutables vinculados a una versión. No equivalen a resoluciones 5.11. |

Nuevo índice compuesto de identidad de relación; sin alterar datos existentes. Los resultados se construyen dentro de una transacción y sólo se sellan cuando existen todas las entradas y hallazgos declarados. UPDATE posterior, DELETE y anexos a resultados sellados se rechazan en ambos motores. En PostgreSQL la inserción de hijos bloquea la fila padre para serializarla con el sello. Las funciones de triggers son recreables durante `migrate:fresh` del laboratorio; esto no permite quitar guardas ni hacer rollback. `down()` de ambas migraciones rechaza la eliminación de evidencia.

Únicos: organización/relación/sujeto/versión y organización/relación/sujeto/input_digest. Referencia preparada para fases futuras: `(organization_id, employment_id, id, input_digest)`. Los contratos reservan listas vacías de ajustes/acuerdos; no se admiten ajustes arbitrarios desde HTTP.

## 2. Servicios y reglas definitivas de este incremento

`JourneyCalculator` autoriza y bloquea la relación mediante el mismo punto de serialización que el marcaje. Obtiene originales ordenados por ID persistido, recibos, contexto 5.09 y evidencias geográfica/terminal; calcula y sella versiones/referencias/auditoría atómicamente. No modifica `labor_attendance_streams`, comandos, comprobantes ni contextos. Una versión por digest; repetir sin cambios devuelve los mismos IDs. Un nuevo hecho produce versión nueva sólo en los sujetos afectados.

`JourneyAlgorithm` es una proyección pura, identificada como `journey-510-v1`. `JourneyPresentation` presenta segundos y zonas; no recalcula reglas. El contrato conserva la política técnica aprobada, hashes de originales/recibos, snapshot y versión 5.09, política heredada, algoritmos y secuencia. `reproduce()` verifica también los bytes del output almacenado y la política reconocida; no basta con comparar un digest aislado.

- Tiempo transcurrido de episodio cerrado: salida UTC − entrada UTC. Descansos cerrados: suma de pares válidos. Resta técnica: transcurrido − descansos registrados, únicamente cuando puede determinarse. No se descuenta el descanso previsto ni se atribuye remuneración.
- Unidad persistida y cálculo: **segundos enteros de los instantes almacenados**. No se inventa precisión inferior a la del original ni se suman minutos redondeados. Presentación en zona histórica del contexto o recibo; la zona actual de la relación no reescribe historia.
- Intervalos semiabiertos `[inicio, fin)`. Coincidir exactamente con un límite no genera tiempo fuera del horario. Diferencias firmadas: real − previsto. Tolerancia inclusiva: `abs(diferencia) <= minutos * 60`; exactamente 300 s está dentro de cinco minutos, 301 s fuera. No modifica horas originales.
- Fuera de horario: porciones del intervalo transcurrido anteriores/posteriores al intervalo previsto, con extremos UTC y origen. Es una comparación de intervalos brutos, no horas extra reconocidas ni saldo compensatorio; puede contener un descanso registrado y no se presenta como tiempo remunerado.
- El resumen diario suma episodios de la misma fecha operativa; no usa la diferencia entre primera entrada y última salida cuando hay interrupciones entre episodios. Un traslado no abre otro episodio ni renueva bolsa.
- 5.09 sigue resolviendo programación y fecha operativa. 5.10 consume su snapshot y reutiliza `ScheduleProjection::breakBalance`; no resuelve horarios actuales retroactivamente. La bolsa procede de `budget_origin`, se comparte y conserva cobertura/indeterminación. Sin contexto antiguo: clasificación legacy, tiempo registrado conservado y bolsa/programación no determinadas.
- Jornada abierta: sin salida ni total definitivo. Un descanso abierto no recibe regreso inventado. Estimación ampliable a `observed_at` fuera del digest persistido; avanzar el reloj no crea versiones. Medianoche, duración, fin previsto y traslado nunca cierran.
- `pending_review` se conserva en timeline/hallazgos e input_digest, pero no se suma como hecho aplicado. Una secuencia aplicada con extremos faltantes se marca incompleta; orden UTC imposible se marca conflicto y no produce un total fiable. No se eliminan declaraciones para obtener un resultado completo.
- Los rechazos técnicos previos a un original siguen en su canal existente; no se atribuyen arbitrariamente a una relación cuando su evidencia no la identifica. No son horas ni ausencias. La pantalla distingue la declaración recibida de los hechos aplicados.

Los originales, modalidad y autoría personal/PIN/asistida, geografía y comprobantes se conservan. Reconocido permanece `null`; permiso, ajuste o acuerdo no se deducen de una diferencia positiva/negativa.

## 3. Acceso e interfaces

Flag `ATTENDANCE_JOURNEYS_ENABLED`, **false por defecto**, más las guardas organizacionales existentes. No se editó `.env` ni se otorgaron facultades en bases persistentes. Facultades nuevas `journeys.view` y `journeys.calculate`; no derivan de administración comercial o superadministración. No se delegan por centro: una jornada multiobra completa sigue restringida hasta definir política específica.

| Método/ruta | Función y autorización |
|---|---|
| GET /laboral/{org}/jornadas | Lista autorizada de relaciones/resultados, filtro de trabajador y fecha, paginación |
| POST /laboral/{org}/jornadas/calcular | Facultad expresa, sesión, protección de origen/CSRF y límite 10/min; actualiza cálculo sin marcar |
| GET /laboral/{org}/jornadas/{result} | Detalle completo dentro del alcance de relación |
| GET /laboral/{org}/mis-jornadas | Sesión personal, concesión aceptada y asociación propia; no cookie de terminal/PIN |
| GET /laboral/{org}/mis-jornadas/{result} | Sólo resultados de la persona autorizada y organización exacta |

Sección Jornadas en Control de asistencia y enlace propio en expediente/organización. Lista simple; detalle con episodios, estado, métricas, bolsa, línea temporal de obra/modalidad/autor. Diferencias, estimaciones, comprobantes y versiones bajo detalle progresivo. El administrador no gestiona IDs/versiones ni publicaciones manuales. Un hecho en otra fecha ya cerrada no marca falsamente como obsoleto el resultado actual; la comparación se limita a entradas del sujeto calculado.

Se reutilizan layout personal, hamburguesa, controles sólidos y tokens semánticos; hoja `journeys.css` acotada, sin colores de marca nuevos. No se modifican botones/estado del checador, mapas, paletas persistentes ni menú comercial. Referencias visuales: mockups `jornadas_aclaraciones` y wireframes de horarios/jornadas. Sus acciones 5.11/5.12 no se presentan como disponibles.

## 4. Validación y evidencia

| Ejecución | Resultado | Tiempo PHPUnit |
|---|---|---|
| SQLite memoria, 124 casos focalizados y regresión de contratos | 998 aserciones, sin fallos/errores/omisiones | 49,242 s |
| PostgreSQL local 18.6, mismos 124 casos | 770 aserciones, sin fallos/errores/omisiones | 3 min 21,160 s |
| PostgreSQL: tres carreras entre procesos independientes | 31 aserciones, correctas | 21,388 s |
| SQLite: cinco comprobaciones finales afectadas | 32 aserciones, correctas | 2,386 s |
| PostgreSQL: cinco comprobaciones finales afectadas | 24 aserciones, correctas | 7,205 s |
| SQLite: dos comprobaciones finales de vistas | 23 aserciones, correctas | 2,030 s |

Los cinco casos de cierre incluyen tres añadidos y dos regresiones ya presentes; no sumar las filas como casos únicos. Se conservaron los resultados diagnósticos intermedios. Los errores encontrados fueron fixtures con firma/estado incorrectos, recreación de funciones PostgreSQL durante reset de laboratorio, nombre reservado de método PHPUnit y codificación de formato. Se corrigieron sin eliminar pruebas, rebajar seguridad, permitir rollback destructivo ni modificar originales.

Cobertura: Glop fijo 08–18, descanso 14:10–16:05 (10 h / 115 min / resta 8 h 05 min / regreso +5 min); Grupo Talento 20+50 de bolsa 60; Horizonte ficticia con traslado, nocturnos, varios episodios, pendientes geográficos e incompatibles, jornada abierta >24 h, historial sin horario, entrada anticipada y nueva entrada fuera del nocturno previo, UTC/DST, segundos cortos y límites exactos. Incluye PIN/asistida/personal, rechazo de otro empleado/tenant y revocación, integridad de FK/sello, reproducción, salida/estado conservados y 84→86 con originales/recibos/contextos idénticos.

Carreras: dos recálculos concurrentes producen una versión por entradas; un marcaje y recálculo conservan versiones coherentes y permiten actualizar la última; revocar facultad mientras espera el lock impide calcular. Los clústeres son nuevos, con rol restringido y manifiesto; se verificó su identidad antes de crear/retirar datos y se conservaron los mensajes de limpieza. No se reutilizó una base habitual.

Los cuatro ensayos históricos de migración mantienen sus conteos originales. El ejecutor antiguo 80→84 **rechaza** las dos migraciones nuevas; se prueba después su artefacto histórico en un directorio temporal de laboratorio. No se modificó el ejecutor ni se preparó contrato de publicación nuevo.

No se repitió la suite integral general: la validación es focalizada en 5.10 y contratos afectados. Su ejecución completa queda para un cierre de publicación autorizado. Los resultados previos de UX no se reutilizan como sello del código nuevo.

Comandos (PowerShell, repositorio original):

```powershell
$env:ACERCA_OFFLINE_AUDIT='1'
& C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --filter 'JourneyAlgorithmTest|LaborJourneys510|LaborBreakMigrationTest|LaborSchedules509MigrationTest|LaborGeoTerminalMigrationTest|LaborGroupedUpgradeTest|LaborSchedules509Test|LaborSchedules509AdditionalTest|LaborTerminalsSchedulesIntegrationTest|LaborGeolocation507Test|LaborTerminals508Test|LaborBreaks506Test|LaborUxStabilityTest'
$env:JOURNEY_TEST_MODE='focused'
& C:\xampp\php\php.exe tests/Support/run-journeys510-postgres.php
# Sólo carreras o comprobaciones finales, cuando corresponda:
$env:JOURNEY_TEST_MODE='races' # o 'acceptance'
& C:\xampp\php\php.exe tests/Support/run-journeys510-postgres.php
```

El filtro ahora incluye los tres casos de cierre añadidos; los JUnit conservan el conteo exacto de cada ejecución efectivamente realizada. Evidencias: [carpeta local — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), `sqlite-final.xml`, `postgres-focused.xml`, `postgres-races.xml`, `sqlite-acceptance-final.xml`, `postgres-acceptance.xml` y logs de cada runner.

## 5. Capturas, manual y prototipo

[Galería permanente](GALERIA_UX.html): 196 interfaces, conservando históricos, mockups y versiones DEMO. **48 capturas de jornadas** (12 estados/vistas × cuatro anchos 320/390/768/1440) y cuatro del prototipo sintético. Se verificaron ancho real, ausencia de overflow, login/consulta propia, denegación de consulta de equipo, menú con Enter/Escape y reproducción indicada. Los fallos intermedios del capturador se conservaron y corrigieron (espera responsive y pestaña headless en segundo plano); no eran aceptación fallida de datos.

- [Glop fijo, 390 px — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Nocturna y bolsa, 390 px — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Jornada incompleta propia — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Línea temporal — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Manual ilustrado](manual/JORNADAS_510.md) y [tutoriales](manual/TUTORIALES_JORNADAS_510.md).

La prueba opcional [IndexedDB](prototipos/offline510/index.html) está fuera de la aplicación. Verificó transacciones durables, UUID/payload tras recarga, exclusión entre pestañas, respuesta perdida/reintento, acuse por elemento y aborto de almacenamiento inyectado, con registros sólo sintéticos. No acredita cuota física, expulsión móvil, permiso offline ni sincronización real. No se almacenaron credenciales/PIN/padrones ni se instaló service worker. Vigencia de autorización offline sigue pendiente.

## 6. Diseños y límites

[5.11 incidencias/ajustes](511_PROPUESTA_TECNICA_INCIDENCIAS_AJUSTES.md) y [permisos/compensación](PROPUESTA_PERMISOS_COMPENSACION_TIEMPO.md) son sólo diseños. Definen overlays admitidos, corrección operativa explícita, revisión posterior, libro independiente en segundos, reservas/aplicaciones/rectificaciones y prevención de doble uso por relación/patronal. No hay migraciones ni API de bolsa, aceptación bilateral o resolución jurídica.

Persistencia de paletas, modo oscuro global, cartografía externa, nómina, sanciones, descuentos y clasificación remunerada continúan fuera del alcance. PostgreSQL exacto 18.7, pruebas físicas móviles/lector de pantalla y carga de historiales extensos quedan pendientes antes de una futura publicación. El cálculo recorre una relación completa bajo lock; evita bloqueo global, pero debe medirse/segmentarse conservando revisión coherente antes de historiales grandes. No se promete capacidad ilimitada ni compatibilidad automática de publicación.

Repositorio original y cambios previos preservados; worktree auxiliar sin intervención. Sin cambios de Telegram, respaldos, precios o datos reales. Herramientas de laboratorio reutilizables en `scripts/journeys-review/` y `tests/Support/run-journeys510-postgres.php`; no son un paquete de despliegue.

Cierre verificado: [final-validation.json — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) coteja 3.242 archivos previos y confirma cambios ajenos preservados, índice vacío y HEAD intacto. [browser-cleanup.json — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) confirma la retirada de los servidores de laboratorio, navegador, perfil y fixture privado propios. Los logs PostgreSQL documentan la retirada de sus clústeres desechables. Las dos últimas comprobaciones de vistas también pasaron; no constituyen una repetición de la suite completa.

## 7. Único prompt posterior de continuación

> ACERCA — Revisión y autorización local de 5.11. Revisa los resultados de 510_IMPLEMENTACION_MOTOR_JORNADAS.md, 511_PROPUESTA_TECNICA_INCIDENCIAS_AJUSTES.md y PROPUESTA_PERMISOS_COMPENSACION_TIEMPO.md. Completa primero una propuesta concreta de facultades para proponer/resolver ajustes y corregir estado, separación de regularización y manifestación personal, conflictos/versiones, evidencia y política multiobra. Identifica expresamente las decisiones del propietario y jurídicas pendientes; no las asumas aprobadas. Tras su aprobación específica, implementa sólo el alcance local autorizado de incidencias y ajustes con migraciones aditivas y laboratorios desechables, conservando el calculador v1, originales y comprobantes. Mantén permisos/compensación y offline operativo como diseño hasta autorizaciones propias; no crees su bolsa ni fijes vigencia offline por inferencia. Actualiza manual, pruebas y galería. No prepares publicación, no modifiques DEMO/producción/bases persistentes ni Telegram y no realices commits, push o despliegues.
