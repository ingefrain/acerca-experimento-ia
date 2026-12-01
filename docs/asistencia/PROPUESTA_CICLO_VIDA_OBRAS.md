# Ciclo de vida de obras y centros — propuesta para aprobación

29/11/2026 · Diseño, no implementado. Elaborado en copia física de revisión UX, esquema existente 91. Ninguna migración creada o ejecutada. La instancia del propietario en 8810 continúa usando sus fuentes originales.

## Punto de partida comprobado

`LaborCenters` ya crea centros, finaliza con `status=closed`, conserva `closed_at` y audita `center.closed`; autoriza sólo centros activos. Las placas conservan sus asignaciones históricas. Las políticas admiten centros específicos o cualquier centro activo de la misma patronal. No hay actualmente archivo visual, reapertura ni periodos intermitentes. El diseño siguiente amplía esa capacidad; sus controles no se presentan como botones disponibles.

## Operaciones independientes

| Operación | Efecto operativo | Efecto visual | Evidencia |
|---|---|---|---|
| Crear | Nuevo centro de una patronal y primer periodo activo | Aparece en activos | Identidad, autor y fecha |
| Finalizar trabajos | Cierra el periodo; rechaza nuevos checados ordinarios desde el cierre | Estado Finalizada, consultable | Motivo y momento efectivo del servidor |
| Archivar | Ninguno: no cambia permisos, periodos ni jornadas | Sale de la lista predeterminada; visible con filtro | Actor, motivo opcional y fecha |
| Desarchivar | Ninguno: no abre un periodo | Regresa a su lista según estado operativo | Evento de organización visual |
| Reactivar | Abre un nuevo periodo después de revisión autorizada | Activa; si estaba archivada ofrece desarchivar explícitamente | Nuevo periodo y comprobante de revisión |

Un centro activo archivado sigue permitiendo hechos según sus permisos vigentes. La confirmación de archivo debe decirlo expresamente. Finalizar no genera salidas ni regresos, no cierra jornadas o descansos abiertos y no altera la bolsa de descanso. Una persona puede continuar su jornada real en otro centro autorizado. No se desbloquea el centro terminado para resolver una jornada: se ofrecen otro punto autorizado o la aclaración existente.

## Identidad y periodos intermitentes

Conservar el mismo `center_id` cuando se trate de la misma ubicación y patronal; cada regreso abre un periodo diferente. Un cambio de patronal/organización exige otra identidad, aunque comparta dirección. Los periodos son intervalos UTC semiabiertos `[inicio, fin)`, con zona horaria y descripción local conservadas. No hay solapamientos ni dos periodos abiertos del mismo centro. No inferir periodos por fechas de marcajes.

Caso ficticio: Mantenimiento Horizonte regresa al Centro Nave Norte en 2026, 2027 y 2029. Un expediente agrupa tres periodos y conserva placas, ubicaciones y hechos por su contexto histórico. Una placa reasignada entre visitas no se considera disponible automáticamente al reabrir.

## Propuesta mínima de datos y migraciones

Reservar nombres/números definitivos sólo al autorizar implementación; no ocupar silenciosamente la siguiente migración.

1. Migración aditiva de estructura: `labor_center_activity_periods`, `labor_center_lifecycle_events` y columnas nullable `archived_at`, `archived_by`, `current_activity_period_id` en `labor_centers`. Añadir referencia nullable a periodo en el contexto de nuevos comandos cuando el contrato de evidencia lo permita; nunca actualizar originales anteriores para simular una referencia que no existió.
2. Migración de compatibilidad revisable: representar centros existentes mediante un periodo legado con `provenance=legacy_state`, límite conocido y marca de incertidumbre. `created_at` no prueba inicio real de trabajos. Si no puede determinarse un límite, conservarlo desconocido y resolver en la recepción tardía; no inventar un evento. El número final de migraciones depende de la aprobación del backfill, sin proponer aquí un contrato de publicación.

Periodos: organización, patronal, centro, número correlativo, inicio, fin nullable, zona, procedencia, actor de apertura/cierre y snapshot de revisión. FK compuestas para impedir cruces de organización/patronal, UNIQUE centro/número e índice único parcial centro con fin nulo en PostgreSQL y SQLite. CHECK fin > inicio si ambos conocidos. Los límites se cierran una vez; el resto de datos es inmutable. No se permite borrar un periodo referenciado.

Eventos: organización, centro, periodo nullable, actor, acción, `command_uuid`, digest de solicitud, instante del servidor, motivo y recibo. UNIQUE organización/comando; originales append-only con guardas DB según el patrón del proyecto. Archivar/desarchivar quedan aquí; los campos del centro son proyecciones, no reemplazan el historial. No crear un sistema de auditoría paralelo: enlazar con `labor_control_events` para la navegación y correlación.

Bloquear centro y periodo en orden estable antes de cerrar/abrir; exigir `expected_revision`, comprobar autoridad vigente dentro de transacción y rechazar 409 ante versión obsoleta. El mismo UUID/digest devuelve el recibo anterior; UUID con contenido diferente conserva conflicto. La exclusión de solapamientos se valida bajo ese bloqueo y en PostgreSQL mediante restricción de rango cuando no requiera extensiones nuevas no autorizadas. SQLite debe tener prueba equivalente de servicio y guardas; no afirmar que un CHECK aislado impide todos los solapamientos.

## Reactivación segura

Facultades separadas propuestas: `centers.archive`, `centers.reopen`; no concederlas por un rol comercial o por antigüedad. Reutilizar `LaborAuthorities`, alcance por patronal/centro y revocación actual. La UI muestra qué se conserva y qué necesita una decisión:

- Trabajadores: relaciones vigentes y política; confirmar elegibilidad del nuevo periodo. Una política `any_active` no debe rehabilitar silenciosamente al reabrir: usar compuerta de habilitación del periodo y snapshot explícito de las políticas aprobadas.
- Placas/puntos: identidad y destino actuales, vigencia y revocación; confirmar sólo los seleccionados. No reactivar QR, secretos o credenciales revocados.
- Responsables/residentes: facultades efectivas actuales, vencimientos y ámbitos; autorizar mediante el servicio existente, nunca copiar filas revocadas.
- Geocerca: revisar ubicación, radio, incertidumbre y vigencia; conservar versiones antiguas.
- Terminales: comprobar asignación/credencial actual. Reabrir no renueva sesiones, browser bindings, PIN ni autorizaciones offline.

El snapshot no es una concesión perpetua: cada checado sigue verificando los permisos y revocaciones en tiempo real. Toda selección omitida queda sin habilitación nueva. Mostrar alcance e impacto antes de confirmar; no usar casillas premarcadas para restaurar facultades revocadas.

## Declaraciones offline tardías

Separar recepción, autorización de recuperación y admisión. Una finalización posterior no elimina una declaración de un periodo anterior. Conservar `declared_at`, `received_at`, identidad del dispositivo, digest, incertidumbre del reloj y autoridad histórica disponible. Recibir no incorpora ni confirma el hecho. Si el origen está revocado, reutilizar recuperación autorizada; no permitirle nuevas operaciones ordinarias.

Resolver pertenencia al periodo por evidencia, no sólo por hora declarada manipulable. Los casos fuera de intervalo, con límite legado desconocido o autorización dudosa quedan pendientes/conflicto en AT-OFF-02/5.11. Una admisión produce ajuste y nueva interpretación histórica; jamás modifica el original o abre el centro. No cambiar retrospectivamente la geocerca aplicada.

## Diseño visual preparado

Ver [bocetos navegables](ux/refinamiento-20261129/disenos.html), etiquetados como diseño sin backend. Lista: buscador, estado Activas/Finalizadas/Todas, Archivo Visible/Archivadas/Todas y periodo. Columnas Obra, Patronal, Estado operativo, Periodo, Archivo y acciones. En móvil, tarjetas con las mismas etiquetas y menú de acciones.

Ficha: identidad y ubicación estables; estado operativo separado de etiqueta Archivada; pestañas Resumen, Periodos, Personas y permisos, Placas, Historial. Acciones secundarias Archivar/Desarchivar; Finalizar trabajos con explicación de jornadas abiertas; Reactivar abre revisión en pasos, sin botón que restablezca todo.

## Matriz de aceptación futura

| Caso | Resultado requerido |
|---|---|
| Alta, cierre y reapertura | Dos periodos y misma identidad; sólo uno abierto |
| Archivo activo / desarchivo finalizado | No cambia permisos ni estado operativo |
| Doble reactivación concurrente | Un periodo; segundo conflicto o recibo idempotente |
| Finalización concurrente con checado | Orden serial comprobable; hecho aceptado conserva contexto |
| Permiso revocado durante revisión | Confirmación rechazada sin concesiones nuevas |
| Cambio de placa durante revisión | Conflicto de revisión; destino histórico intacto |
| Política any_active al reabrir | Compuerta explícita y autoridad vigente, sin rehabilitación silenciosa |
| Jornada/descanso abiertos | Ningún evento automático ni reinicio de acumulado |
| Offline de periodo cerrado | Recepción separada, revisión e incertidumbre visibles |
| Offline con credencial revocada | Sólo recuperación autorizada; original conservado |
| Centros de dos organizaciones | Sin lecturas/acciones cruzadas por ID o placa |
| Periodos nocturnos / cambio horario | Intervalos UTC y presentación local sin solapamiento |
| Centro legado sin fechas confiables | Incertidumbre explícita, sin backfill ficticio |
| Archivo y consulta histórica | Comprobantes y asignaciones permanecen accesibles según permisos |

Validar SQLite en memoria y PostgreSQL desechable, carreras reales y reproducción de históricos. Pendiente de aprobar: alcance del backfill legado, granularidad de habilitación de políticas en nuevos periodos y facultades de archivo/reapertura. Ninguna de estas operaciones está implementada por esta entrega.
