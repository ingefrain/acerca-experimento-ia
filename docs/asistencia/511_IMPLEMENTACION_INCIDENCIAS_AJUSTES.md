# 5.11 — Implementación local de incidencias, aclaraciones y regularización

29/11/2026. **Implementado localmente y deshabilitado por defecto. Sin publicación preparada.** Repositorio original `C:\xampp\htdocs\acerca\site`, base Git `31dc175023d6ce4b535638fba525810ae59e524c`. Marcador local **#7C3AED 📝**. DEMO conserva esquema 84 / #0891B2 🧭; no se consultó ni intervino ningún servidor remoto. Producción, bases persistentes, notificaciones, precios y respaldos fuera del alcance. Se preserva el worktree auxiliar.

## 1. Modelo y contrato local 86→88

Migraciones aditivas `2026_11_29_000026_create_labor_incidents.php` y `2026_11_29_000027_guard_labor_incidents.php`. Ninguna anterior editada. Ejecutadas sólo en SQLite memoria y PostgreSQL local propio desechable. `down()` rechaza eliminar evidencia: recuperación futura hacia delante, nunca rollback destructivo automático.

| Tabla | Contenido |
|---|---|
| `labor_incidents` | Caso por organización, patronal, empleado y relación; centro opcional, origen estable, descripción, autor y referencias compuestas a originales/resultados. |
| `labor_incident_actions` | Historial inmutable de apertura, detección, propuesta, resolución, observación, desacuerdo y corrección. UUID, digest, autor y resultado. |
| `labor_adjustment_proposals` | Eventos propuestos, instantes explícitos, evidencia textual/referencias existentes, motivo y huella. |
| `labor_adjustment_decisions` | Una decisión por propuesta exacta; admisión/rechazo motivados, revisión esperada y snapshot interpretativo sellado. |
| `labor_attendance_corrections` | Comando operativo separado: decisión admitida, revisión previa, corte de originales, estados antes/después, hechos efectivos, motivo y autor. |

Estas filas rechazan UPDATE/DELETE mediante triggers en ambos motores. FK compuestas impiden cruzar relación/organización. UUID único por organización en actuaciones; otro payload con el mismo comando se rechaza. Decisión única por propuesta y corrección única por decisión. Guarda SQL exige decisión admitida para corregir. Los estados visibles se proyectan desde actuaciones; resolver no elimina el caso.

Evidencia: IDs de comandos originales vinculados a comprobantes, contexto, captura y geografía existentes. No hay carga general de archivos adjuntos. Extensión futura: objetos privados tipados por organización/caso, hash, metadatos, análisis y descarga autorizada; sin URLs públicas ni plazos de conservación inferidos.

## 2. Servicios y facultades

`IncidentAccess`: `incidents.view`, `adjustments.propose`, `adjustments.resolve`, `attendance.state.correct`. Reutiliza delegación vigente, revocación transitiva y límites por organización/patronal/empleado/centro. Ninguna facultad deriva de comercio, suscripción, superadministración, PIN o terminal.

- Titular: sesión personal, asociación y concesión aceptadas; consulta/aclaración/propuesta/observación/desacuerdo propios. La credencial de checado sola no habilita la bandeja.
- Residente: consulta y propuesta en ámbito delegado; originales/evaluación geográfica del centro autorizado. No recibe cálculo completo, eventos de otras obras, antecedentes resolutivos libres ni enlace a jornadas multiobra. No se permite conceder resolución/corrección por centro.
- Responsable: puede proponer y resolver el mismo caso ordinario de otra persona; no se exige un segundo administrador.
- Relación propia: resolución/corrección bloqueadas aunque tenga facultades. La asociación de su cuenta con el empleado basta para impedirlas; sin otro responsable el caso permanece pendiente.
- Regularizar no es aceptación del trabajador. **5.12 no implementada.**

`IncidentService` conserva cada actuación. «Revisar hallazgos» usa clave estable de causa/origen, independiente de la versión recalculada: repetir no duplica casos. Hallazgo técnico, caso, propuesta, decisión y desacuerdo son conceptos distintos. No clasifica faltas, ausencias definitivas ni sanciones.

## 3. Vista previa, admisión e interpretación versionada

Flujo: caso → originales → hora/fecha/motivo → impacto → admisión/rechazo. La vista previa es lectura; no modifica datos laborales. Servicio admite hasta ocho extremos por propuesta, formulario cuatro. Fecha/hora local y zona visibles; servidor rechaza horas ambiguas/inexistentes, fechas inválidas y hechos futuros. No precarga horas programadas. Admitir una declaración online conserva su instante original de recepción; no convierte el campo declarado libre del navegador en hora aplicada.

El token de revisión incluye originales, periodo, horarios/políticas/asignaciones, admisiones, stream, correcciones, última propuesta y última actuación. Marcaje, cambio de contexto u observación nuevos exigen revisar otra vez. Comprobación/admisión bajo el mismo lock de relación que el checador; autoridad revisada dentro de la transacción.

**`JourneyAlgorithm` v1 permanece byte a byte intacto.** `AdjustedJourney`, **`journey-511-v2`**, interpreta originales y ajustes admitidos en una capa independiente; reutiliza aritmética v1 sin cambiar su semántica/identificador. Orden UTC y desempate explícito; conflictos de reloj originales conservados. Un evento virtual referencia propuesta/decisión en memoria, nunca una fila inventada en `labor_attendance_commands`.

La admisión sella contexto de entrada regularizada usando 5.09, heredando bolsa histórica si existe. Timeline identifica ajuste, autor y original pendiente. Resultados v2 guardan originales, decisiones, contexto, política, algoritmo y hashes; inputs relacionales apuntan sólo a originales reales. Reproducción v1/v2 sin configuración actual. Recálculo idéntico devuelve IDs existentes; nueva admisión crea versión sin sobrescribir anterior ni cambiar el estado original de la declaración.

En este corte v2 incluye historial completo y admisiones de la relación en el digest. Dependencia conservadora: un hecho nuevo puede crear versiones de otros días aunque no cambien sus totales. No duplica entradas idénticas. Medir/delimitar esa dependencia antes de historiales grandes preservando reproducibilidad.

## 4. Corrección explícita del checador

Admitir un ajuste histórico no cambia el estado online. Acción separada exige `attendance.state.correct`, motivo y revisión vigente; muestra antes/después. `EffectiveAttendance` lee última corrección sellada más originales posteriores. Admisiones posteriores no cambian estado sin otra corrección explícita.

`labor_attendance_streams` conserva referencias originales históricas, sin IDs ficticios. El servicio autorizado incrementa su revisión; después de una corrección los consumidores operativos leen secuencia efectiva y los nuevos marcajes sólo avanzan esa revisión. Checador, botones, contexto/consumo 5.09 y guarda de cambio de horario usan ese estado. Deshabilitar la interfaz de incidencias no olvida correcciones ejecutadas.

Comprobado: salida omitida ayer → corrección → entrada real hoy; entrada omitida + salida pendiente admitida; descanso abierto → regreso regularizado → salida real; declaración geográfica admitida; entrada pendiente de hoy tras cierre propuesto de ayer; entrada virtual seguida de varios episodios con misma bolsa; marcaje que espera el lock de corrección. Originales, recibos y contextos inmutables.

Hechos posteriores al extremo del ajuste, otra admisión posterior o secuencia contradictoria impiden sobrescribir estado y mantienen revisión pendiente. Entrada de hoy pendiente requiere admisión explícita, no aplicación automática al cerrar ayer. Solicitudes anteriores al último extremo efectivo se conservan como `pending_review/effective_clock_review`. Reintentar comando devuelve una corrección, sin duplicarla.

## 5. Rutas e interfaces

Sesión `auth`, `auth.session`, `LaborRequest`, flag **`ATTENDANCE_INCIDENTS_ENABLED=false`**. Escrituras con origen exacto/CSRF y límites de frecuencia. Sin modificar `.env` ni facultades persistentes.

| Método y ruta bajo `/laboral/{org}` | Uso |
|---|---|
| GET `incidencias` / `mis-aclaraciones` | Bandeja por ámbito / propia |
| GET `incidencias/{case}` | Caso autorizado |
| POST `incidencias` | Aclaración/reporte |
| POST `incidencias/revisar-hallazgos` | Detectar sin duplicar |
| POST `incidencias/{case}/proponer` | Propuesta y referencias |
| POST `ajustes/{proposal}/resolver` | Admisión/rechazo revisados |
| POST `resoluciones/{decision}/corregir-estado` | Corrección independiente |
| POST `incidencias/{case}/observacion` | Observación/desacuerdo |

Layout/hamburguesa, tokens semánticos y botones sólidos reutilizados. No se cambian botones principales del checador. Evidencia, originales, propuestas anteriores y metadatos plegados; resumen/impacto prioritarios. El layout aplica `same-origin`, ya usado en otros formularios laborales, también a jornadas/incidencias: evita Origin nulo en POST nativo sin relajar su validación exacta.

## 6. Validación y evidencia

| Ejecución | Pruebas | Aserciones | Resultado | Evidencia |
|---|---|---|---|---|
| SQLite memoria: cierre focalizado y regresiones | 150 | 1184 | Correctas | [JUnit — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| PostgreSQL 18.6: focalizadas y regresiones | 147 | 894 | Correctas | [JUnit — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| PostgreSQL: carreras independientes | 5 | 40 | Correctas | [JUnit — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| PostgreSQL: comprobaciones finales afectadas | 7 | 53 | Correctas | [JUnit — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |

Los siete casos finales incluyen tres añadidos y cuatro regresiones ya presentes; no sumar las filas como pruebas únicas. SQLite terminó en 51,477 s; PostgreSQL focalizado en 2 min 29,376 s, carreras 56,698 s y cierre focal 19,583 s. No son mediciones de publicación ni producción.

Cobertura: 86→88 con originales/recibos/contextos/resultados/inputs/hallazgos/política idénticos; continuación de descanso abierto; restricciones/FK/inmutabilidad; permisos propios/residente/responsable; resolución propia prohibida; revocación; aislamiento; observaciones concurrentes; idempotencia; reproducción histórica y orden temporal.

Cinco carreras entre procesos PostgreSQL independientes: dos admisiones idénticas, marcaje antes de corrección, revocación durante espera, dos reintentos de corrección, marcaje que continúa con estado corregido. No se rebajaron pruebas ni guardas.

Diagnósticos conservados: Origin nulo por meta heredada; aserción del capturador sobre texto plegado; etiqueta UTF-8; pérdida de frontera temporal al salir; separación de directivas Blade. Corregidos y verificaciones afectadas repetidas. No se repitió suite integral general: filtros 5.11, 5.10 y contratos 5.06–5.09 afectados. Suite general antes de futura publicación autorizada.

```powershell
# Repositorio original; sólo laboratorios autorizados
$env:ACERCA_OFFLINE_AUDIT='1'
& C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --filter 'LaborIncidents511|JourneyAlgorithmTest|LaborJourneys510|LaborSchedules509Test|LaborSchedules509AdditionalTest|LaborTerminalsSchedulesIntegrationTest|LaborGeolocation507Test|LaborTerminals508Test|LaborBreaks506Test|LaborUxStabilityTest'
$env:INCIDENT_TEST_MODE='focused' # o races / acceptance, según el cambio
& C:\xampp\php\php.exe tests/Support/run-incidents511-postgres.php
```

Runner verifica directorio/sistema/rol/base del clúster nuevo, puerto dedicado y rol restringido; retira sólo recursos propios. No reutiliza `.env`. PostgreSQL disponible **18.6**, no 18.7; sin instalaciones. Conteos y limpieza en [evidencias — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

## 7. Manual, galería y límites

[Manual ilustrado](manual/INCIDENCIAS_511.md), [tutoriales](manual/TUTORIALES_INCIDENCIAS_511.md), [galería permanente](GALERIA_UX.html). **72 capturas DOM reales** a 320/390/768/1440 px, HTTP local/SQLite memoria/personas ficticias. Navegador ejecutó admisión, corrección y desacuerdo, comprobó anchos/overflow y hamburguesa con teclado. No acredita móviles físicos ni accesibilidad completa.

5.11B permisos/compensación sólo diseñado: sin bolsa, tablas o movimientos; maestría semanal distingue horario especial 5.09 de permiso ocasional. 5.12, nómina, sanciones, descuentos, clasificación remunerada y offline operativo fuera del alcance. Adjuntos generales, rectificar una admisión ya utilizada, política de desacuerdo posterior y retención requieren autorización adicional; desacuerdos se conservan, sin resolver conflictos por sobrescritura.

Antes de publicación: PostgreSQL exacto 18.7, cierre integral justificado, dispositivos/lector de pantalla, carga de historiales largos bajo lock y autorización/contrato nuevos. No hay paquete de publicación; 80→84 no sirve para 88.

Cierre de preservación: [final-validation.json — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) coteja **3.371 archivos previos**, confirma cambios ajenos intactos, índice vacío, HEAD sin cambios y hash idéntico de JourneyAlgorithm v1. [browser-cleanup.json — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) confirma retirada del servidor, navegador, perfil y fixture privados propios; logs PostgreSQL acreditan retirada de cada clúster desechable. `git diff --check` terminó correctamente; avisos CRLF no modificaron archivos.

Galería: **214 interfaces**, 72 capturas nuevas y cinco comparaciones antes/después con datos ficticios distintos. [Comprobación de galería — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): enlaces, filtros y cuatro anchos correctos. Paletas previas conservadas sin cambios.

## 8. Único prompt posterior: preparación offline

> ACERCA — Continuación local de offline con conciliación 5.11. Revisa 511_IMPLEMENTACION_INCIDENCIAS_AJUSTES.md y AT_OFF_01_PROPUESTA_TECNICA.md. Prepara primero el contrato concreto de recepción de declaraciones offline: UUID/payload inmutable, hora declarada y recepción real separadas, autorización histórica, revocación, reloj incierto, acuses individuales, recuperación y conflictos online. Reutiliza casos/propuestas/admisiones y recálculo v2, originales y reproducción v1; corrección operativa siempre separada, motivada y revisada. Presenta decisiones pendientes de vigencia, facultades y datos mínimos antes de implementar autorización offline operativa; no asumas 24 horas ni otra duración aprobada. Conserva IndexedDB sólo sintético hasta autorización expresa de ampliar. No implementes 5.11B, 5.12, pagos ni nómina. Trabaja en el repositorio original, preserva cambios y worktree; no prepares publicación, no toques DEMO/producción/bases persistentes/Telegram/respaldos, no instales dependencias ni realices commits/push/despliegues. Entrega alcance local concreto y pruebas de contratos antes de habilitar una cola operativa.
