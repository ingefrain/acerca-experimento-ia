# Contrato de datos 5.03–5.06
Fecha: 29-11-2026. Fuente ejecutable: migraciones aditivas 2026_11_29_000015 a 000019. Las migraciones 000001–000018 se conservan sin cambios en esta ampliación. Ejecución autorizada sólo SQLite :memory: y PostgreSQL temporal protegido.

## Tipos y restricciones comunes
PK bigint/bigserial en PostgreSQL, INTEGER AUTOINCREMENT en SQLite; referencias bigint. Instantes timestamp with time zone en PostgreSQL y datetime normalizado UTC en SQLite. Fechas laborales date según timezone del periodo. UUID varchar(36); SHA-256 varchar(64). HTML/source_text/JSON de evidencia como text; el comprobante JSON se serializa antes de insertarse. Todas las tablas llevan organization_id con FK restrictiva; las relaciones entre recursos laborales usan claves compuestas de organización. No hay cascadas destructivas.

| Tabla | Campos y clave relevantes | Control |
|---|---|---|
| labor_onboarding_operators | organization_id, user_id, expires_at, revoked_at | único organización/operador; sin aprovisionamiento automático |
| labor_authorities | user_id, capability, employer_entity_id, center_id, employee_id, parent_id, granted_by, verified_reference, expires_at, revoked_at/by | no autoasignación; FK padre/tenant y ámbitos; índice actor/capacidad |
| labor_control_events | actor_user_id, action, subject_id, detail, created_at | append-only por trigger; no secretos |
| labor_privacy_drafts | employer_entity_id, revision, title, source_text, content_html, effective_at, updated_by/at | único tenant/patronal; revisión optimista |
| labor_privacy_versions | patronal, version, título, fuente, HTML, hash, published_at/by, effective_at | único tenant/patronal/versión; inmutable |
| labor_privacy_receipts | employee_id, user_id, link_id, notice_id, hash, received_at | único tenant/empleado/cuenta/asociación/aviso; FK a asociación exacta; inmutable |
| labor_binding_policies | mode, request_minutes, attempts, browser_limit, credential_days, revision | una por organización; rangos CHECK |
| labor_binding_requests | empleado/cuenta/asociación/periodo/centro, mode, nonce_hash, number_hash, attempts/max, browser_label, created/expires, status, approved_by, authority_id, consumed_at, replace_credential_id | FK de titular/periodo; índice pendientes; consumo una vez |
| labor_browser_credentials | titular/asociación, request_id, secret_hash, issued/expires, revoked_at/by | request único, hash único; índice de cupo; nunca secreto recuperable |
| labor_centers | patronal, kind, name, status, revision, created/closed | tenant/patronal/centro compuesto |
| labor_points | patronal, center_id, name, status, created_at | FK tenant/patronal/centro |
| labor_plates | public_id, created_at | identificador opaco global único; no autoridad |
| labor_plate_assignments | patronal/centro/punto/placa, starts_at, closed_at | índice parcial un destino actual; identidad histórica inmutable |
| labor_center_policies | patronal/empleado/periodo, mode, created_at, closed_at | índice parcial una política actual; no reescritura histórica |
| labor_center_assignments | patronal/empleado/periodo/centro, starts_on, ends_on, revoked_at, created_at | FK patronal y periodo; índice vigencia; sólo revocación, no reasignación de identidad |
| labor_geofence_versions | center_id, version, definition_json, created_at | único centro/versión; inmutable; sin motor geográfico |
| labor_attendance_commands | titular/periodo/asociación/credencial, command_id, payload_hash, kind, result/reason, centro/punto/asignación de placa/política/asignación individual, tres tiempos, receipt_json | único tenant/empleado/comando; FK compuestas; original inmutable |
| labor_attendance_streams | empleado, periodo, open_command_id, break_command_id, center_id, local_date, revision | PK tenant/periodo; consistencia de estado abierto/cerrado |
| labor_attendance_rejections | empleado opcional, command_id, http_status, reason, received_at | evidencia técnica independiente; inmutable |

En SQLite, las referencias de centro agregadas a tablas de incrementos anteriores se validan con triggers equivalentes; PostgreSQL usa FK compuestas. La limpieza de laboratorios desechables elimina únicamente su base/cluster privado verificado. No se ejecuta down de 000019 ni rollback sobre evidencia laboral.

## Servicios y límites
LaborControl aplica flags, tenant, cuenta, facultad y asociación; LaborAuthorities concede/delega/revoca; LaborPrivacy guarda/publica/recibe/entrega asistida; LaborBinding separa solicitud/decisión/consumo/reemplazo/revocación; LaborCenters administra contexto físico y autorización; LaborAttendance registra originales y estado en una sola transacción. No se cambia la contraseña ni roles comerciales desde estos servicios.

Todos los flags attendance.enabled/labor_enabled/portal_enabled/privacy_enabled/binding_enabled/centers_enabled/marking_enabled permanecen false y organization_ids vacío en el código entregado. El laboratorio los activa sólo en memoria para sus organizaciones ficticias.

## Ampliación 000019: estado de descanso
Los campos open_command_id y break_command_id definen los tres estados persistidos sin duplicar un enum: ambos NULL = sin jornada; entrada no NULL/descanso NULL = jornada activa; ambos no NULL = descanso activo. Un CHECK impide descanso sin entrada. La FK (organization_id, employment_id, break_command_id) referencia el índice único (organization_id, employment_id, id) del original, evitando cruzar organizaciones o relaciones.

kind se amplía de varchar(8) a varchar(16), con CHECK entry/break_start/break_end/exit. Los nuevos motivos de incompatibilidad incluyen break_without_entry, break_end_without_start, duplicate_break y exit_during_break. duplicate_entry y exit_without_entry se conservan. Las declaraciones pending_review no alteran el estado aplicado; los motivos históricos anteriores siguen legibles.

Estado, original y comprobante se registran atómicamente con los bloqueos existentes. entry fija entrada/centro/fecha originales; break_start fija sólo el descanso; break_end lo limpia; exit limpia el estado abierto. center_id/local_date del estado son contexto de la entrada, no una partición del estado. Los originales siguientes conservan su contexto físico propio. No se descartan ni cierran jornadas por fecha, duración, horario o cambio autorizado de obra. Las horas se presentan en calendar_timezone de la relación a partir de received_at del servidor.

En PostgreSQL 18.7, 000019 usa ALTER y valida CHECK/FK dentro de su propia transacción. En SQLite reconstruye atómicamente las dos tablas porque CHECK/FK no se alteran in situ: copia todas las columnas originales e IDs, conserva índices/triggers, agrega el puntero y verifica foreign_key_check antes de commit. Guarda y restaura el valor de foreign_keys fuera de esa transacción; rechaza ejecutarse anidada. La prueba con originales/estado anteriores comprueba conservación e inmutabilidad en ambos motores.

000019 es una migración nueva de ampliación; no se editaron 000001–000018. Su down está prohibido para evitar destruir evidencia de descansos. Recuperación mediante el mismo código candidato con funciones laborales apagadas e identidad conservada; nunca retirar el esquema ni restaurar automáticamente la base. Objetivo pendiente de publicación: 61→80.
