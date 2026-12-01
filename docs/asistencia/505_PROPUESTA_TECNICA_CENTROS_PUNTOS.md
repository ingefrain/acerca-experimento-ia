# 5.05 — Centros y puntos de asistencia
Diseño candidato sin implementación. Reutiliza entidades/empleados/periodos 5.02 y depende de delegación aprobada; vinculación 5.04 para consumir puntos. D-041/043 restringen residentes; D-054 no convierte traslado en cierre de jornada.

## Persistencia propuesta
labor_centers: UUID, tenant, employer_entity_id, tipo(permanent/temporary), nombre, timezone IANA, opens_on, closes_on, status, revision. FK compuesta y CHECK cierre>=apertura.
labor_center_assignments: tenant, center_id, employment_id, starts_at/ends_at, revision; FK tenant y patronal coherente; asignaciones temporales no cambian patrón/relación.
labor_plates: tenant, UUID público opaco, tipo NFC/QR, status, revision. El identificador no concede permiso ni contiene persona.
labor_plate_assignments: tenant, plate_id, center_id, starts_at/ends_at, assigned_by, reason, revision. Intervalos semiabiertos; una placa no puede tener dos destinos simultáneos. PostgreSQL exclusion/rango o serialización con lock por placa; comparar ambas alternativas en laboratorio antes de elegir.
labor_center_authorities: tenant, center_id, manager_user, capacidades explícitas, employer_entity_id, empleado/alcance permitido, vigencia, época, revocación. No heredar permiso organizacional amplio.
labor_center_events: evento inmutable con tenant/sujeto/revisión/actor/command_id/digest.
Geometría/política en versión separada futura: lat/lon/radio/precisión/versionado; no exigir PostGIS ni capturar GPS aquí.

Migraciones previstas: seis tablas más futura política geográfica; índices compuestos, FK/uniqueness/fechas y exclusión. No creadas. Aprobación específica de esquema, delegación y requisitos de backup necesaria.

## Servicios y rutas candidatas
CenterService administra centros con facultad explícita; AssignmentService revalida relación/entidad; PlateAssignmentService cierra origen y abre destino en una transacción. Lock por placa y orden estable para múltiples locks, no lock general de organización para checar.
GET /admin/labor/centers y /plates: tenant + permisos/scopes; POST crear; PATCH con revision; POST /plates/{id}/reassign con destination, effective_at, reason, UUID.
GET público /p/{opaque}: sólo intención/contexto mínimo y estado, nunca marcaje ni padrón.
POST /admin/labor/centers/{id}/assignments: relación del mismo tenant, solapamiento y vigencia revisados; residentes sólo lista acotada.
Resultados: 404 recurso ajeno, 403 facultad ausente, 409 revisión/reasignación concurrente o UUID con payload distinto, 422 calendario/relación inválida. Reintento idéntico devuelve mismo resultado.

## Invariantes
No reasignar evidencia histórica cuando una placa cambia de centro: cada evento guarda assignment/version originales. Centro cerrado no borra jornadas; QR fijo copiable no acredita ubicación. Residente configura sólo coordenadas dentro de límites autorizados; no publica nuevas políticas. Fecha y zona explícitas; cierre de obra no revoca cuenta global. Lectura de listado no revela empleados fuera de alcance. Historial no concede edición.

## Decisiones y pruebas
Pendientes: uso de placas entre organizaciones (recomendado prohibir traslado entre tenants en primera versión), aprobación de scopes, múltiples centros por periodo, calendario efectivo y geocercas, conservación de coordenadas.
Matriz: dos tenants/IDOR; permiso organización vs centro; centro cerrado; periodo terminado; asignación futura; dos reasignaciones simultáneas; intervalos adyacentes; historial anterior inmutable; placa robada/revocada; GET nunca escribe; reintentos; zona/medianoche; responsable revocado durante lock. Probar PostgreSQL real antes de aprobación operativa.

## Contrato autorizado para implementación integrada (2026-11-29)
Entidades distintas: labor_centers (permanente/obra), labor_points físicos, labor_plates públicas opacas, labor_plate_assignments históricas, labor_center_policies por relación laboral y labor_center_assignments vigentes. Geocercas sólo versiones de definición, sin validación.
FK de organización y entidad patronal, más claves compuestas de centro/punto/periodo. Una placa tiene un destino actual; cerrar asignación y agregar otra en transacción bloqueando placa. Nunca reasignación entre organizaciones ni borrado histórico. D-031: política específica requiere asignación vigente; política any_active autoriza cualquier centro activo de la misma patronal sin asignación redundante. Varias asignaciones explícitas permitidas. La evidencia del checado conserva política/asignación/placa exactas.
Facultades: centros y puntos por responsable autorizado; residente limitado a centros/empleados y vigencia delegados. QR público no revela personas ni muta en GET. Pruebas compuestas, cierre, reasignación, residentes, vigencia y ambos modos.

## Modelo final implementado y validación
La candidatura anterior queda concretada por [MODELO_503_A_506.md](MODELO_503_A_506.md), las migraciones aditivas 000015–000018 y los servicios LaborControl/Authorities/Privacy/Binding/Centers/Attendance. Allí se documentan tipos, claves, FK, índices, invariantes, transacciones y límites efectivos. La recepción incluye la asociación exacta; la vinculación tiene tres modos con simple predeterminado; el punto es independiente de la placa; la idempotencia pertenece a tenant/empleado/comando y los casos incompatibles conservan declaración pendiente.

El orden de bloqueo definitivo está en [informe 506](506_IMPLEMENTACION_MARCAJES.md); sustituye el orden candidato de esta propuesta. La entrega asistida usa labor_control_events con acción separada, nunca labor_privacy_receipts. Geocercas son sólo estructura de versiones. Se permite down únicamente sobre tablas nuevas vacías para validar round-trips del laboratorio, no sobre evidencia existente.

[Implementación, pruebas y continuación única](IMPLEMENTACION_503_A_506_PRIMER_CHECADO.md). Sin autorización implícita de piloto, publicación, migraciones persistentes ni fases posteriores.
