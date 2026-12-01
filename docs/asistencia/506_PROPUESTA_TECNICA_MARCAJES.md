# 5.06 — Motor de marcajes y comprobantes
Diseño candidato sin backend/migraciones. Dependencias bloqueantes: credenciales 5.04, centros/asignaciones 5.05, política de relación laboral y privacidad 5.03 aprobadas. No reutilizar eventos de auditoría de acceso como marcajes.

## Modelo y restricciones propuestas
labor_attendance_events: UUID, organization_id, employee_id, employment_id, center_assignment_id, plate_assignment_id nullable, credential_id, kind(entry/exit; futuras break_start/break_end), declared_at nullable, received_at timestamptz servidor, source, command_id UUID, request_digest, policy_version, predecessor_id. FK compuestas tenant, datos originales inmutables; UNIQUE(tenant,credential_id,command_id). No almacenar secreto/cookie en payload.
labor_attendance_receipts: UUID/folio opaco, tenant, event_id UNIQUE, issued_at, receipt_version, content_hash; sujeto de acceso privado. Confirmación después de commit, nunca por timeout o emisión de petición.
labor_attendance_streams: tenant, employment_id UNIQUE compuesto, revision, last_event_id/estado mínimo. Coordina concurrencia por relación, no por organización.
labor_attendance_rejections: tenant/sujeto minimizado, razón técnica, received_at, command_id/digest, sin convertir rechazo técnico en ausencia laboral.
Migraciones previstas: cuatro tablas, índices de consulta por empleado/fecha, FK, uniques y checks; ninguna creada. Evaluar si rechazo debe usar auditoría existente sin tabla antes de aprobar.

## Protocolo candidato
GET /labor/check-in/context: sólo consulta contexto mínimo con credencial, no mutación.
POST /labor/attendance-events: kind, command_id, stream_revision, referencia de centro/punto y declared_at opcional. El servidor deriva tenant/empleado de credencial; no confiar en user_id o tenant enviados. Validar CSRF/Origin según modalidad, sesión no sustituye credencial. Actor asistido requiere delegación acotada y evidencia separada.
GET /labor/attendance-events/by-command/{uuid}: consulta del resultado de esa credencial/titular, minimizada; sesión personal para historial amplio.
GET /mi-espacio/comprobantes/{id}: sesión, grant y asociación propia; scoped 404.

AttendanceWriter: validar contexto; comenzar transacción; lock stream de relación; revalidar revocación, vigencia, relación, centro y versión; buscar UUID; mismo digest devuelve resultado, distinto 409; validar transición; insertar original+receipt+actualizar stream; commit; responder 201. Replay 200 con mismo comprobante. Outbox futura sólo después de commit; no notificar en esta fase.
Para dos entradas concurrentes distintas, una gana y otra conflicto explícito; nunca inventar dos jornadas. Salida sin entrada/periodo concurrente requiere decisión de política y resolución explícita, no descartar tiempo trabajado silenciosamente.

## Hora, idempotencia y evidencia
received_at es reloj de servidor; declared_at se conserva separado, con fuente y precisión. No reemplazar hora real por tolerancia ni por autorización previa de extra. No confiar en reloj del teléfono para caducidad. Reintentar después de pérdida de respuesta con el mismo UUID; estado desconocido no produce folio inventado.
Concurrencia entre offline/online exige command_id durable por intento lógico y protocolo de reconciliación; “cercanía temporal” no equivale a duplicado. Los originales no se editan: futuros ajustes/versiones referencian evento original y motivo. Comprobante ≠ recepción aviso ≠ conformidad con reporte.

## Pendientes y matriz de pruebas
Aprobar máquina de estados, relación seleccionada con periodos simultáneos, salida sin entrada, conflictos, precisión/reloj, regla de revocación offline e incorporación posterior de descansos. Recomendación: primer corte online entrada/salida, resultado desconocido recuperable, sin cálculo laboral o clasificación jurídica.
Pruebas: dos tenants, cookie sólo marcaje y acceso privado denegado; credencial/centro/relación revocados mientras esperan lock; entrada/salida concurrentes; dos UUID vs replay UUID; payload distinto 409; fallo antes/tras commit; referencia receipt estable; fecha nocturna y DST; hora declarada futura sin alterar received_at; cola offline simulada no confirmada; permiso de residente restringido; baja/grant/cuenta separados; originales preservados tras ajustes futuros; carga de cambio de turno sin lock global.
Laboratorio PG desechable debe probar locks, unicidad y recuperación; SQLite no certifica esas carreras. Revisar cobertura/restauración de respaldo y permisos del rol antes de piloto. No marcajes, QR, cookie, horarios ni notificaciones operativos en esta entrega.

## Contrato autorizado para implementación integrada (2026-11-29)
Tablas: labor_attendance_commands (original inmutable y comprobante persistido), labor_attendance_streams (estado operativo por relación), labor_attendance_rejections (fallos técnicos sin ausencia laboral).
Unicidad organización+empleado+command_id, independiente de credencial. Digest incluye declaración, periodo, punto/placa y contexto presentado; mismo UUID distinto contenido =>409. Repetición sólo con autorización vigente, sin volver a aplicar. Comprobante después del commit; resultado aplicado o recibido pendiente de revisión; errores técnicos no son ausencias.
Entrada válida abre estado, salida compatible cierra. Segunda entrada, salida sin entrada, cambio de día/centro con jornada abierta conservan original pendiente sin cambiar estado válido ni cerrar automáticamente. Periodos simultáneos exigen elección explícita. Tiempos declarado/recibido/persistido separados; recibido servidor manda en online.
Orden de bloqueo compatible con 5.02: titular, concesión/identificador/vínculo, empleado, periodo, centro, punto, placa/asignación, política/asignación y estado. No bloqueo organizacional global en marcajes ordinarios. Operaciones administrativas correspondientes toman las mismas filas; revalidación dentro de transacción. Los ciclos residuales de comandos administrativos se resuelven con retry transaccional, sin ejecutar efectos externos dentro de transacción.
Pruebas secuencias, conflictos, revocación/cierre/reasignación y comandos concurrentes en PostgreSQL real; SQLite no acredita concurrencia. Ningún cálculo final, pausa, geocerca, offline o reset.

## Modelo final implementado y validación
La candidatura anterior queda concretada por [MODELO_503_A_506.md](MODELO_503_A_506.md), las migraciones aditivas 000015–000018 y los servicios LaborControl/Authorities/Privacy/Binding/Centers/Attendance. Allí se documentan tipos, claves, FK, índices, invariantes, transacciones y límites efectivos. La recepción incluye la asociación exacta; la vinculación tiene tres modos con simple predeterminado; el punto es independiente de la placa; la idempotencia pertenece a tenant/empleado/comando y los casos incompatibles conservan declaración pendiente.

El orden de bloqueo definitivo está en [informe 506](506_IMPLEMENTACION_MARCAJES.md); sustituye el orden candidato de esta propuesta. La entrega asistida usa labor_control_events con acción separada, nunca labor_privacy_receipts. Geocercas son sólo estructura de versiones. Se permite down únicamente sobre tablas nuevas vacías para validar round-trips del laboratorio, no sobre evidencia existente.

[Implementación, pruebas y continuación única](IMPLEMENTACION_503_A_506_PRIMER_CHECADO.md). Sin autorización implícita de piloto, publicación, migraciones persistentes ni fases posteriores.
