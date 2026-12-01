# ACERCA — 5.02: Propuesta técnica del dominio laboral mínimo

**Versión:** 1.0 · **Fecha:** 28-11-2026 · **Estado actualizado:** paquete aprobado e implementado localmente; ver informe de implementación.  
**Ámbito:** especificación técnica v1.0 aprobada. Su entrega original fue exclusivamente documental; la implementación local posterior se autorizó expresamente. No autoriza bases persistentes, datos reales o publicación.

> **Actualización posterior, 28-11-2026:** el propietario aprobó expresamente P502-01–08 v1.0 para implementación local y laboratorios aislados. Paquete implementado; resultados y límites en [502_IMPLEMENTACION.md](502_IMPLEMENTACION.md). El texto de diseño siguiente se conserva como antecedente; las menciones a aprobación pendiente describen su entrega original. No se autorizan bases habituales, publicación ni fases posteriores.

## 1. Resumen ejecutivo

Se propone incorporar siete tablas aditivas para entidades patronales, versiones de su identidad, empleados, periodos laborales, asociaciones comprobadas con cuentas, facultades explícitas y auditoría del dominio. Se reutilizan la autenticación global, numeración, invitaciones, concesiones, responsables y evidencias de DA-01A/B. No se convierte un identificador de acceso en un expediente automáticamente.

Un empleado pertenece a una organización y conserva un único número histórico. Puede existir sin cuenta, correo, teléfono, invitación, navegador o relación vigente. Una cuenta global puede asociarse con empleados de varias organizaciones. Cada periodo laboral pertenece a un empleado y a una entidad patronal del mismo tenant. La recontratación crea otro periodo; la baja no cambia la cuenta global ni sus concesiones. Dos entidades patronales distintas pueden mantener periodos simultáneos; dos periodos del mismo empleado con la misma entidad no pueden solaparse en este corte.

La aceptación de una invitación B da acceso al portal conforme a D-050; **no prueba por sí sola que una cuenta sea titular de un expediente preexistente**. La lectura de ese expediente requiere una asociación específica, comprobación del responsable y aceptación autenticada del titular. Si una referencia ya se ligó a una cuenta equivocada, se bloquea la asociación laboral y se conserva el número: 5.02 no reasigna el alias ni inventa un segundo empleado para corregirlo. El procedimiento excepcional de reparación de identidades queda pendiente de un paquete separado.

DA-01A y DA-01B están aceptados localmente por el propietario. Sus pendientes operativos siguen vigentes. D-055/056 se consolidan como decisiones de producto aprobadas; D-057/058 son propuestas futuras. Esta propuesta no adelanta 5.03–5.16 ni amplía el Plan Maestro.

## 2. Componentes existentes reutilizables

Fuentes revisadas: [Plan Maestro](00_PLAN_MAESTRO.md), [cierre A](DA01A_IMPLEMENTACION.md), [cierre B](DA01B_IMPLEMENTACION.md), [registro](REGISTRO_DECISIONES.md), [requisitos](01_ESPECIFICACION_REQUISITOS.md), [permisos](01_MATRIZ_PERMISOS.md), [flujos](01_DIAGRAMAS_FLUJO.md), [adenda D-055/056](DECISIONES_D055_D056_POLITICAS_OFFLINE_UX.md), [dominio y respuestas](02_WIREFRAMES_DOMINIO_LABORAL_Y_RESPUESTAS.md) y apartados de identidad, permisos e historia de la [auditoría de integración](../AUDITORIA_INTEGRACION_CONTROL_ASISTENCIA.md). No se repitió la auditoría general.

| Componente comprobado en código | Reutilización / límite |
|---|---|
| `users`, guard web, sesiones/versiones y `AccountCredentials` | Una sola cuenta global y contraseña; el dominio no cambia email, roles ni factores de recuperación. |
| `EmployeeAccessPolicy`, `EmployeeAccess`, `employee_access_managers` | Frontera explícita de gestión. Hoy exige cuenta/organización activas, módulo permitido, membresía vigente admin/editor/viewer y responsable no revocado; excluye superadmin y `internal_role`. La membresía por sí sola no basta. |
| `employee_access_grants`, `employee_access_events` | Concesión por organización y cuenta, aceptación/revisión e historia de acceso. No son empleo ni asistencia. |
| `employee_access_identifiers`, `EmployeeNumbers` | Reserva textual por organización; generación automática o manual existente, ceros y reservas históricas. `024` y `24` son distintos. Un identificador ligado conserva su `user_id`. |
| `EmployeeInvitations` y `account_security_events` | Activación y evidencias de seguridad B. El destinatario de un token no se convierte automáticamente en titular de una ficha. |
| `IdentitySupport::transaction/manager`, locks organizacionales A/B | Composición transaccional; no duplicar generador ni introducir secuencias laborales independientes. |
| `EmployeeContext`, contexto administrativo y `/mi-espacio` | Selección personal separada de la administrativa; revalidar ambos contextos, sin asumir tenant del payload. |
| Layouts Blade, sidebar y `EmployeePortalBranding` | Reutilizar interfaz real y marca del mismo tenant. Sin dependencia funcional de consumidores, tarjetas o visitas. |
| Pruebas A/B y laboratorio PostgreSQL desechable | Ampliar sólo tras autorización; conservar guardas de nonce, loopback, base/rol/clúster propios y limpieza verificada. |

La política A y el middleware administrativo se revisaron específicamente: las nuevas rutas no pueden caer en un bypass comercial o `TenantResourcePolicy`. La futura integración necesitará una rama laboral delimitada en `AuthorizeAdmin`, con autorización por operación antes del fallback general. No cambia hoy ese middleware.

## 3. Modelo conceptual

| Concepto | Identidad y responsabilidad |
|---|---|
| Organización (`Organization`) | Tenant y cliente comercial de Acerca. Su nombre/marca no determina la razón social del empleador. |
| Entidad patronal (`EmployerEntity`) | Empleador dentro de una organización. Varias por tenant; el piloto puede limitarse a una. No equivale a RFC, sucursal ni cuenta. |
| Versión patronal (`EmployerIdentityVersion`) | Nombre patronal confirmado, fecha efectiva y fecha de registro. Conserva qué identidad se conocía y usó al registrar un hecho. |
| Empleado (`Employee`) | Persona laboral estable dentro de un tenant, con nombre mínimo y número reservado de B. No es `User` ni contrato. No se fusiona entre organizaciones por nombre/email. |
| Relación (`Employment`) | Periodo entre empleado y entidad patronal. Conserva fechas, causa operativa de cierre y referencias de identidad; no es un expediente de RH completo. |
| Asociación (`EmployeeAccountLink`) | Evidencia de que una cuenta determinada corresponde al empleado. Nunca concede roles, cambia credenciales o sustituye la concesión A. |
| `Branch` existente | Sucursal comercial. No será FK obligatoria de ninguna de las siete tablas. |
| Centro de trabajo / obra temporal | Entidades futuras distintas de sucursal y empleador; podrán referenciar `Branch` opcionalmente y asignarse por vigencia a una relación. No se crean ahora. |

**Cardinalidades:** organización 1:N entidades y empleados; empleado 1:1 identificador, pero identificador 0:1 empleado; empleado 1:N periodos; entidad 1:N periodos; empleado 0:N intentos/versiones de asociación, a lo sumo uno pendiente o aceptado; cuenta 0:N asociaciones entre organizaciones y a lo sumo una pendiente/aceptada por organización. No se crea una tabla global de personas ni se recopilan CURP, NSS, RFC, biometría, salario, domicilio, documentos de identidad o expediente médico en 5.02.

**Límite deliberado:** se propone una persona laboral por cuenta y organización, coherente con el alias B único `(organization_id, user_id)`. Duplicados de personas o un cambio de cuenta no se resuelven fusionando registros. Se detectan y se remiten a revisión excepcional sin revelar otros tenants.

## 4. Modelo físico propuesto

### 4.1 Convenciones comunes y garantías

- `id`: PK `bigint` autogenerada en PostgreSQL y `INTEGER PRIMARY KEY` en SQLite mediante la abstracción Laravel existente. `organization_id`: obligatorio, FK a organización. Tablas del dominio con `UNIQUE(organization_id, id)` para referencias compuestas.
- IDs de usuarios: FK a `users.id`; **no** implican pertenencia al tenant. Actores y titulares se autorizan en servicio. Todas las FK nuevas usan `ON DELETE RESTRICT`, sin `ON UPDATE CASCADE`. No hay rutas DELETE ni borrados lógicos que oculten historia por defecto.
- `revision`: entero obligatorio, inicial 1, `CHECK(revision > 0)`. Mutaciones con revisión esperada; historial y cambios de hijos no alteran silenciosamente la revisión de otros agregados.
- Instantes `timestamp with time zone` en PostgreSQL; SQLite guarda UTC normalizado con precisión consistente. Fechas civiles `date` en PostgreSQL y texto canónico `YYYY-MM-DD` en SQLite. Validación estricta de calendario en aplicación, formato/longitud y orden en CHECK SQLite; no afirmar equivalencia de tipos por afinidad SQLite.
- Cada tabla mutable tiene `created_at`, `updated_at`, `created_by`, `updated_by`, obligatorios; usuarios por FK. Tablas append-only de versiones/eventos sólo `created_at` y su actor. Todas las cadenas limitan longitud en validación y CHECK portable, pues SQLite no aplica el límite de `varchar(n)`.
- `status`, `action`, `capability`, métodos y motivos usan `varchar` con CHECK, no enums nativos PostgreSQL. Motivos de negocio son códigos y observación opcional de hasta 240 caracteres, sin documentos ni secretos. `NULL` se comprueba explícitamente: no confiar en que un CHECK que resulte desconocido rechace el registro.
- Las invariantes de una fila, identidad de tenant y unicidad se refuerzan en DB. Autorización, transiciones, coherencia entre estados de distintas tablas, no solapamiento temporal e inmutabilidad funcional se aplican bajo locks en servicio y se prueban. No se presenta esto como defensa contra un DBA con escritura directa. Rol runtime, inmutabilidad adicional en DB/RLS y operación remota requieren validación posterior, sin nueva infraestructura en este paquete.

### 4.2 `employer_entities`

| Columnas | Tipo / regla |
|---|---|
| `id`, `organization_id`, `revision`, autoría e instantes | Convenciones anteriores. |
| `status` | `varchar(12)`, `active` / `archived`. |
| `archived_at` | Instante nullable; obligatorio sólo si `archived`, nulo si `active`. |

No guarda nombre comercial ni copia datos de Organization. La identidad se obtiene de sus versiones. Índice `(organization_id, status, id)`. Archivar requiere permiso y que no existan periodos vigentes, abiertos sin cierre o programados; restaurar genera evento. No equivale a cerrar periodos en cascada. No se admite alta sin crear su primera versión en la misma transacción.

### 4.3 `employer_identity_versions`

| Columnas | Tipo / regla |
|---|---|
| `id`, `organization_id`, `employer_entity_id` | FK compuesta `(organization_id, employer_entity_id)` a entidad. |
| `version` | Entero positivo, secuencia por entidad bajo lock. |
| `legal_name` | `varchar(200)`, 1–200 caracteres después de trim; nombre patronal confirmado, sin autocompletar desde marca comercial. |
| `effective_on` | Fecha civil obligatoria. |
| `change_kind` | `varchar(16)`: `initial`, `name_change`, `correction`. |
| `reason_code`, `note` | Código obligatorio (`initial_identity`, `same_employer_rename`, `data_correction`); nota nullable acotada. |
| `created_by`, `created_at` | Actor/registro obligatorios. Sin `updated_at`. |

`UNIQUE(organization_id, employer_entity_id, version)` y `UNIQUE(organization_id, employer_entity_id, id)`; índice `(organization_id, employer_entity_id, effective_on, version)`. No se sobrescribe una versión. Una corrección puede añadir otra versión para la misma fecha efectiva; resuelve la de mayor `version` conocida en el instante de consulta. Una consulta histórica usa `effective_on <= fecha` y `created_at <= corte_de_conocimiento`, ordenando fecha y versión descendentes; si no existe, informa identidad no disponible. El siguiente cambio efectivo limita el intervalo, sin editar la fila anterior.

Los periodos y eventos fijan IDs de versión usados al alta/cierre. La ficha puede mostrar nombre actual junto al registrado; nunca sustituye la identidad histórica de un comprobante ya emitido. Un **empleador jurídicamente distinto exige otra entidad**, aunque conserve marca. Decidir si hubo continuidad jurídica es responsabilidad humana autorizada; el sistema no la deduce de nombres ni RFC.

### 4.4 `employees`

| Columnas | Tipo / regla |
|---|---|
| `id`, `organization_id`, `revision`, autoría e instantes | Comunes. |
| `identifier_id` | Obligatorio; FK `(organization_id, identifier_id)` a `employee_access_identifiers(organization_id,id)`. Inmutable por servicio. |
| `display_name` | `varchar(160)`, nombre laboral confirmado de 1–160 caracteres, sin inferirlo de `User.name`. |
| `status`, `archived_at` | `open` / `archived`, misma consistencia de nulos que entidad. Es organización del padrón, no estado de empleo. |

`UNIQUE(organization_id, identifier_id)` y `UNIQUE(organization_id, id, identifier_id)`; índices `(organization_id, status, id)` y `(organization_id, display_name, id)` para búsqueda paginada acotada. No columna `user_id`, email, puesto, centro u horario. El número se presenta mediante join, sin duplicarlo como fuente de verdad. Su reserva precede al expediente o se realiza en la misma transacción con `EmployeeNumbers::reserve`.

Crear desde reserva `reserved` es válido. Desde `linked` requiere comprobar al titular de la reserva y dejar constancia, pero no acepta automáticamente la asociación. Una referencia `disabled` no sirve para crear otra persona; si ya tiene empleado, se consulta su ficha y se evalúa recontratación del mismo titular. No hay backfill de empleados desde aliases, usuarios o invitaciones. Archivar sólo sin periodos vigentes/programados; conserva nombre histórico, links y consultas autorizadas.

### 4.5 `employments`

| Columnas | Tipo / regla |
|---|---|
| `id`, `organization_id`, `revision`, autoría e instantes | Comunes. |
| `employee_id`, `employer_entity_id` | Obligatorios; cada uno con FK compuesta del tenant. Inmutables tras creación. |
| `hire_identity_version_id` | Obligatorio; FK triple `(organization_id, employer_entity_id, hire_identity_version_id)` a versión patronal. Seleccionada por fecha de inicio y conocimiento al registrar. |
| `end_identity_version_id` | Nullable; misma FK triple, obligatoria cuando se registra `ends_on`. |
| `starts_on`, `ends_on` | Inicio obligatorio y último día incluido nullable; CHECK `ends_on IS NULL OR ends_on >= starts_on`. |
| `calendar_timezone` | `varchar(64)`, zona IANA validada por runtime PHP disponible, obligatoria. Se fija al crear; no usar zona del navegador. |
| `status` | `confirmed` / `cancelled`. Programada/vigente/finalizada son proyecciones de fechas, no estados persistidos que exijan cron. |
| `end_reason_code` | Nullable; `period_end`, `employer_change`, `other` cuando hay fin. No determina causal jurídica ni sanción. |
| `predecessor_id`, `entry_kind` | Predecesor nullable; `hire`, `rehire`, `employer_transfer`. FK triple `(organization_id, employee_id, predecessor_id)` a periodo del mismo empleado. |
| `concurrency_reason` | `varchar(240)` nullable: razón explícita de simultaneidad con otro empleador, sin información de terceros. |
| `cancelled_at`, `cancelled_by`, `cancellation_reason` | Null salvo `cancelled`, donde los tres son obligatorios. Actor FK; motivo `scheduled_error`. |

`UNIQUE(organization_id, employee_id, id)` y `(organization_id,id)`; índices `(organization_id, employee_id, starts_on, ends_on)` y `(organization_id, employer_entity_id, status, starts_on)`. CHECK: `entry_kind=hire` implica predecesor nulo; las otras variantes exigen predecesor distinto de `id`. Predecesor y tipo de entrada se fijan al crear y no se editan; el servicio exige predecesor existente, misma persona y secuencia temporal coherente, evitando ciclos. Fin, versión de cierre y motivo son conjuntamente nulos o conjuntamente no nulos. Cancelación requiere sus tres campos y sólo la transición admitida abajo. Datos de autoría no se usan para decidir parentesco laboral.

No solapamiento **del mismo empleado y entidad** entre periodos `confirmed`: intervalos inclusivos se cruzan cuando `nuevo_inicio <= fin_existente` y `inicio_existente <= nuevo_fin`, con fin nulo tratado como infinito. Se serializa bajo organización/empleado y se consulta antes de insertar/corregir; no hay CHECK subquery ni se promete que un índice UNIQUE resuelva rangos. No se requiere `btree_gist`, exclusión PostgreSQL, extensión o trigger con lógica diferente de SQLite. Pruebas SQL directas cubren constraints; pruebas de carrera cubren esta invariante de servicio.

Entre entidades diferentes se admite simultaneidad sólo con confirmación expresa del responsable y motivo guardado. No existe prioridad ni acumulador de jornada entre esas relaciones en 5.02. Una transferencia secuencial cierra la anterior el día previo al inicio de la nueva; si requiere solapamiento, se registra como nueva relación simultánea y no se oculta bajo “traslado”. Movilidad entre obras no es transferencia patronal.

### 4.6 `employee_account_links`

| Columnas | Tipo / regla |
|---|---|
| `id`, `organization_id`, `revision`, autoría e instantes | Comunes. |
| `employee_id`, `identifier_id` | FK triple a `employees(organization_id,id,identifier_id)`: el alias es el de esa persona. |
| `user_id`, `grant_id` | User obligatorio y concesión A del mismo tenant/titular mediante FK triple. No modificables. |
| `status` | `pending`, `accepted`, `rejected`, `revoked`. |
| `verified_by`, `verified_at`, `verification_method` | Responsable/instante obligatorios; método `in_person` / `existing_labor_record`. Comprobación específica de identidad, no mera posesión de enlace. No adjuntar documentos. |
| `proposed_at`, `expires_at` | Obligatorios; propuesta válida 7 días desde emisión según reloj servidor, CHECK `expires_at > proposed_at`. No token adicional ni correo nuevo. |
| `accepted_at`, `accepted_grant_revision` | Null antes de aceptación; ambos obligatorios al aceptar. Revisión positiva de la concesión aceptada en ese momento, conservada aunque luego cambie A. |
| `closed_at`, `closed_by`, `close_reason` | Null en pending/accepted; obligatorios en rejected/revoked. Motivos `holder_rejected`, `manager_revoked`, `holder_revoked`, `proposal_expired`, `identity_conflict`. |

FK `(organization_id, identifier_id, user_id)` a identificadores B; FK `(organization_id, grant_id, user_id)` a concesiones A. Requieren dos índices UNIQUE aditivos en las tablas existentes: `(organization_id,id,user_id)` en cada una. No cambian su lógica ni rellenan datos. Sujeto, comprobador y `created_by` deben ser distintos para la comprobación: `verified_by=created_by`, `verified_by <> user_id`; autor de actualización podrá ser el titular al aceptar/rechazar. Evita que un administrador-empleado se certifique a sí mismo; puede seguir sus funciones administrativas y pedir comprobación a otro responsable habilitado.

CHECK de estados: pending/rejected tienen aceptación nula; accepted la exige; revoked conserva ambos datos de aceptación si la hubo o ambos nulos si no. `accepted_at` dentro de `[proposed_at, expires_at)`; aceptación sólo por User propio, contraseña actual, CSRF y revisión vigente. En accepted los campos de cierre son nulos, en rejected/revoked no. Expiración se comprueba al leer/actuar; una propuesta vencida se cierra auditadamente al revocar o reproponer, sin cron.

Índices únicos parciales `(organization_id, employee_id)` y `(organization_id, user_id)` donde `status IN ('pending','accepted')`. Índice `(organization_id,user_id,status)` y `(organization_id,employee_id,created_at)`. La unicidad también retiene una pending vencida hasta cerrar su estado dentro de transacción. Nunca se recicla una fila revocada: una nueva comprobación crea otro link para **la misma cuenta compatible con el alias**.

Antes de proponer y aceptar se revalidan alias `linked`, User y organización activos, concesión propia `active` o `historical` aceptada, y comprobador actualmente habilitado para asociar. La revocación posterior del responsable no anula asociaciones ya aceptadas, pero impide aceptar pendientes. La revocación de concesión niega lectura inmediatamente aunque el link conserve su evidencia. Restablecer concesión A no restablece un link revocado; exige nueva comprobación/aceptación.

### 4.7 `labor_management_permissions`

| Columnas | Tipo / regla |
|---|---|
| `id`, `organization_id`, `revision`, autoría e instantes | Comunes. |
| `manager_user_id` | FK compuesta `(organization_id,manager_user_id)` a responsables A `(organization_id,user_id)`, UNIQUE ya existente. |
| `capability` | `varchar(48)`, uno de los códigos cerrados de sección 8. |
| `scope_type` | `varchar(16)`, CHECK `scope_type='organization'` en 5.02. No comodín ni IDs de obras ficticias. |
| `manager_authorized_at` | Instante de autorización A al emitir; comparado con valor vigente para evitar revivir permisos tras nueva autorización. |
| `granted_by`, `granted_at` | User e instante obligatorios, no autoconcesión. |
| `revoked_by`, `revoked_at` | Ambos nulos o ambos presentes; fecha no anterior a concesión. |

Índice único parcial `(organization_id,manager_user_id,capability)` donde `revoked_at IS NULL`; índice `(organization_id,manager_user_id,revoked_at)`. Reautorizar exige cerrar el permiso antiguo y crear otro; no basta limpiar un timestamp. Permiso vigente exige además la frontera A vigente y coincidencia del periodo de autorización del manager. No se asignan capacidades masivamente a responsables existentes.

**Aprovisionamiento del incremento local:** sólo factories/fixtures de dos organizaciones ficticias, por un actor habilitado y con registro de concesión/revocación en auditoría. No comando público, seeder automático, ruta de autoasignación o pantalla de delegación en este paquete. El aprovisionamiento real y quién puede delegar requerirán su puerta técnica; no se concede a superadmin/comercial por esta tabla. Esto conserva la limitación actual de A, cuyos responsables se aprovisionaron sólo en pruebas.

### 4.8 `labor_domain_events`

| Columnas | Tipo / regla |
|---|---|
| `id`, `organization_id`, `actor_user_id`, `created_at` | Obligatorios; FK de tenant/actor. Sólo append mediante servicio, sin UI de edición/borrado. |
| `employer_entity_id`, `employee_id`, `employment_id`, `account_link_id`, `permission_id` | Nullable, **exactamente uno no nulo** por CHECK de suma de CASE; cada referencia tiene FK compuesta del tenant a su tabla. Sin asociación polimórfica sin FK. |
| `subject_revision` | Entero positivo; versión resultante del agregado afectado. |
| `action` | `varchar(48)` con CHECK del catálogo de abajo. |
| `reason_code`, `note` | Motivo obligatorio por acción y nota nullable de hasta 240 caracteres. |
| `command_id`, `event_index`, `request_digest` | UUID normalizado generado por formulario, índice entero >=0, hash SHA-256 de petición canónica sin contraseñas. UUID PostgreSQL / texto con formato verificado SQLite. |
| `before_data`, `after_data` | JSON nullable/obligatorio respectivamente; allowlist de campos del dominio y referencias de versión. PostgreSQL jsonb / SQLite TEXT con validación JSON en aplicación. No confiar en JSON1 disponible sin comprobarlo; contenido no sustituye FK. |

Catálogo inicial: `employer_created`, `employer_identity_added`, `employer_archived`, `employer_restored`, `employee_created`, `employee_updated`, `employee_archived`, `employee_restored`, `employment_started`, `employment_ended`, `employment_dates_corrected`, `employment_cancelled`, `account_link_proposed`, `account_link_accepted`, `account_link_rejected`, `account_link_revoked`, `permission_granted`, `permission_revoked`. CHECK relaciona cada familia con su sujeto tipado; recontratación/transferencia se distinguen por `entry_kind` en `employment_started`.

`UNIQUE(organization_id,command_id,event_index)` y UNIQUE de `(organization_id,<sujeto>,subject_revision)` para cada uno de los cinco tipos, admitiendo NULL en los otros. Índices `(organization_id,created_at,id)` y cada `(organization_id,<sujeto>,created_at)`. Primera fila de un comando lleva `event_index=0`; varias filas permiten alta conjunta o transferencia atómica. Todas comparten digest y actor; no se escriben resultados parciales. Replay autorizado devuelve las mismas referencias/revisiones, sin nueva mutación; UUID igual con otro contenido/actor/operación se rechaza con 409. No reutilizar UUID de marcajes futuros ni emitir folios de asistencia.

Snapshots sólo de nombre, estado, fechas, IDs y versiones definidos aquí; nunca password, token, email de recuperación, otros tenants o documentos. En creación `before_data` es nulo; en cambio de agregado existente el servicio exige valores anteriores y posteriores. No serializar modelos completos ni valores de request indiscriminados. El historial laboral se presenta por proyección permitida, sin exponer los snapshots administrativos o comprobaciones a quien sólo tiene lectura propia. Eventos A y B mantienen su finalidad y tablas; no se duplican como periodos ni se reinterpretan como marcajes.

### 4.9 Transacciones, concurrencia y compatibilidad

1. Resolver contexto y verificar feature sin consultar tablas nuevas cuando esté deshabilitada. Toda mutación laboral inicia transacción y bloquea Organization, igual que A/B. No operación entre dos tenants en una transacción; si llega un ID ajeno, negar antes de mutar.
2. Bloquear actor User; para gestión, membresía, responsable A y capacidades requeridas; revalidar actividad y permisos. Las acciones propias no exigen membresía administrativa: usan concesión/link propios. Al aceptar, bloquear también comprobador y sus membresía/manager/capacidad para revalidar que siga autorizado; revocar un link propio no depende de que siga habilitado el comprobador. Si hay titular distinto, bloquear ese User después del actor. Operaciones multiusuario existentes A/B conservan su orden; si se necesita más de un sujeto adicional, ordenar sus IDs. No llamar a una operación laboral desde dentro de un servicio que ya tomó User antes de Organization.
3. Reserva nueva: invocar `EmployeeNumbers::reserve` dentro de esta transacción, antes de tomar locks del dominio. Reserva existente: bloquear identificador. Leer/bloquear concesión requerida para asociación. **No invocar consume de invitación ni rotación global de credenciales desde el dominio.** La activación B es una operación independiente previa.
4. Bloquear entidades patronales por ID, empleados por ID, periodos por ID y links por ID, siempre en ese orden; tomar sólo los necesarios. Comprobar revisiones, vigencias, unicidad, identidad patronal y rangos de periodos. El lock organizacional serializa operaciones del mismo tenant con numeración/invitaciones A/B; índices/FK son la última defensa de integridad.
5. Escribir estado y eventos en la misma transacción. Cualquier fallo revierte reserva recién creada, ficha, periodo y auditoría juntos; una reserva previa permanece. No correo ni red dentro de locks. Respuesta de éxito sólo después de commit.
6. Transacciones con hasta tres intentos por deadlock como A/B; no reintentar validaciones funcionales ni duplicar efectos. El digest no incluye contraseña; aun un replay debe revalidar titular, password cuando corresponde, tenant y permiso. Respuestas sin payload sensible tras pérdida de acceso. Agotamiento devuelve conflicto/reintento controlado, no éxito falso.

PostgreSQL 14 y 18 son objetivos de compatibilidad, no resultados ensayados aquí. No usar `NULLS NOT DISTINCT`, tipos multirrango, extensiones ni sintaxis posterior a 14. Índices parciales y FK compuestas forman parte del diseño portable; se verificarán realmente en los motores disponibles. SQLite se limita a `:memory:` con FK activas, CHECK y tests de servicio: `lockForUpdate` no demuestra exclusión concurrente allí. Las carreras se ensayarán con conexiones/procesos independientes en el laboratorio PostgreSQL desechable, nunca usando SQLite como evidencia de bloqueo de filas.

## 5. Diagramas de relaciones

```mermaid
erDiagram
    ORGANIZATIONS ||--o{ EMPLOYER_ENTITIES : contiene
    EMPLOYER_ENTITIES ||--|{ EMPLOYER_IDENTITY_VERSIONS : conserva
    ORGANIZATIONS ||--o{ EMPLOYEES : contiene
    EMPLOYEE_ACCESS_IDENTIFIERS ||--o| EMPLOYEES : identifica
    EMPLOYEES ||--o{ EMPLOYMENTS : periodos
    EMPLOYER_ENTITIES ||--o{ EMPLOYMENTS : emplea
    EMPLOYER_IDENTITY_VERSIONS ||--o{ EMPLOYMENTS : identidad_al_alta
    EMPLOYEES ||--o{ EMPLOYEE_ACCOUNT_LINKS : comprobacion
    USERS ||--o{ EMPLOYEE_ACCOUNT_LINKS : titular
    EMPLOYEE_ACCESS_GRANTS ||--o{ EMPLOYEE_ACCOUNT_LINKS : condicion_acceso
    EMPLOYEE_ACCESS_MANAGERS ||--o{ LABOR_MANAGEMENT_PERMISSIONS : facultades
    ORGANIZATIONS ||--o{ LABOR_DOMAIN_EVENTS : evidencia
```

La cardinalidad de versiones patronales es requisito transaccional, no una FK inversa que obligue por sí sola a tener un hijo. Links revocados se conservan; sólo uno pendiente/aceptado por empleado. Cada evento tiene un sujeto tipado; todos sus enlaces de dominio incluyen tenant aunque el diagrama omita las columnas.

```mermaid
flowchart LR
    U[Cuenta global activa] --> G[Concesion A aceptada del tenant]
    G --> L[Asociacion laboral comprobada y aceptada]
    L --> H[Lectura propia autorizada de ficha e historia]
    E[Empleado estable] --> R[Periodo laboral y vigencia]
    R -. Fase futura .-> C[Elegibilidad de captura de esa relacion]
    B[Baja de un periodo] --> R
    B -. No modifica .-> U
    B -. No revoca .-> G
```

## 6. Estados y transiciones

| Agregado | Transiciones y efecto |
|---|---|
| Empleado | `open → archived → open`, con permisos, motivo, revisión y evento. Archivar sólo sin vigencia actual/futura; restaurar no contrata ni concede acceso. |
| Entidad | `active → archived → active`, sin periodos vigentes/programados al archivar. Renombrar agrega versión; nueva persona patronal crea otra entidad. |
| Relación confirmada | `programada` si hoy < inicio; `vigente` si inicio <= hoy y sin fin o hoy <= fin; `finalizada` si hoy > fin. Hoy se deriva de `calendar_timezone`. No scheduler para cambiar estado. |
| Baja | Sólo periodo confirmed aún sin fin: registrar `ends_on`, versión patronal de cierre y motivo. Si fin futuro, mostrar “baja programada”, sigue vigente hasta terminar ese día. Un fin ya registrado se trata por corrección con sus permisos, no por otra baja que lo sobrescriba. No baja inmediata a medianoche UTC equivocada. |
| Cancelación | `confirmed → cancelled` sólo antes del inicio, nunca inició ni tiene dependencias futuras. No borra fila; queda fuera de evaluación de rangos. No rehabilitar esa fila: nueva alta con evidencia. |
| Corrección | Nombre o fechas erróneas: revisión esperada + permiso + motivo y before/after; revalidar intervalos, predecesor y sucesores que lo referencien. Corregir fin requiere también `employment.end`; extender/reabrir un periodo ya finalizado queda fuera del flujo normal. Una prestación nueva usa rehire. No cambiar empleado/empleador/número del periodo. |
| Asociación | `pending → accepted/rejected/revoked`; `accepted → revoked`; terminales no vuelven a pending. Propuesta caducada no acepta; se revoca auditadamente al reproponer. |
| Concesión A | Conserva todos sus estados y reglas. Terminar contrato no la convierte automáticamente en historical ni la retira; hacerlo sigue siendo acción A independiente y explícita. |

**Lectura histórica:** un gestor necesita permiso `history.view`, frontera A vigente y mismo tenant. Un titular necesita User activo, organización activa y autorizada, concesión aceptada active/historical y link accepted consistente con alias. No necesita relación vigente para leer la suya finalizada. Link o grant revocados niegan acceso en la siguiente petición sin afectar otros tenants. Si no tiene cuenta, la consulta asistida corresponde a un responsable autorizado; procedimiento de entrega documental por derechos queda para política jurídica/operativa, no URL pública por número.

Suspensión comercial no es baja, revocación de navegador ni borrado. 5.02 conserva la condición actual A de organización activa: si se inactiva, el portal no ofrece bypass histórico. Conservación/exportación contractual al suspender será diseño 5.15; no se promete aquí una ruta que el código actual deniega. Credencial de navegador y elegibilidad de captura se resolverán en fases siguientes, por relación, sin reactivar la cuenta global ni habilitar todas las relaciones del titular.

## 7. Flujos de alta, baja y recontratación

### Alta sin cuenta

Responsable con `employee.create` y `employee.view` elige organización, nombre y número automático/manual o reserva existente. Revalidar reserva no ocupada, confirmar identidad laboral mínima y crear Employee + evento. Crear primera relación es opcional y requiere `employment.create`, entidad activa, nombre patronal efectivo, fecha y zona confirmadas. Una operación conjunta persiste todo o nada. No se emite invitación ni se crea User por efecto del alta.

### Asociación posterior / cuenta existente

1. Gestor consulta sólo candidatos de ese tenant. Si no hay cuenta ligada al alias, ofrece flujo B existente de invitación; no búsqueda global por nombre/email ni asignación directa de `identifier.user_id`.
2. B activa/reautentica y acepta la concesión conforme a D-050, sin segunda aprobación administrativa de acceso. Al volver al dominio, el gestor habilitado comprueba la identidad específica del expediente y propone link con método/fecha, sin copiar documentos. Una cuenta asociada en otra organización conserva su identidad global.
3. En su sesión, el titular ve únicamente organización, su número y solicitud de asociación, sin datos de historia, salarios ni relaciones antes de aceptar. POST con password, revisión y CSRF acepta o rechaza; no GET. El gestor no puede aceptar por él. El nombre de expediente y periodos sólo se muestran después de la comprobación bilateral completada.
4. Estado accepted + concesión actual permiten la lectura propia mínima. No se añade otro factor a D-050 ni se exige aprobar de nuevo la activación; éste es un consentimiento operativo de asociación del expediente, no un consentimiento jurídico de tratamiento ni conformidad de jornada.

### Invitación mal dirigida y referencia ya ligada

| Caso | Conducta propuesta |
|---|---|
| Invitación pending equivocada | Revocar/reemitir por B. Employee y número siguen intactos; ninguna aceptación implícita de ficha. |
| Consumida por cuenta equivocada, sin link | Denegar propuesta al titular correcto si difiere de `identifier.user_id`; mostrar conflicto a responsable sin datos globales de la cuenta. Acceso B equivocado se puede retirar por su flujo A explícito; no se cancela la cuenta ni otras organizaciones. |
| Link pending descubierto incorrecto | Revocar con motivo `identity_conflict`. No dar acceso a historia; preservar intento, actores y alias. |
| Link accepted incorrectamente pese a comprobación | Revocar link inmediatamente por ruta autorizada, conservar evidencia y atender incidente. La corrección no borra el acceso previo que pudo ocurrir. Revisar aparte concesión A; no reset global automático. |
| Alias ligado incorrectamente y empleado ya existente | Mantener Employee/número/historia sin asociación útil. El titular puede seguir siendo empleado sin portal. No reasignar alias, reciclar número, cambiar `employees.identifier_id`, crear doble persona o inventar prueba de identidad. Remediación excepcional fuera de 5.02. |

La propuesta B de usar otra referencia para corregir un acceso **no se aplica automáticamente a un Employee ya constituido**: chocaría con la identidad/número histórico. Esta limitación explícita evita una migración transversal encubierta. Queda registrada para aprobación separada de reparación y eventual trazabilidad de aliases, no como camino de éxito del incremento.

### Baja y recontratación

Seleccionar **periodo**, mostrar empleador y demás relaciones vigentes, registrar último día incluido y motivo. Revisar confirmación y guardar bajo revisión/lock, sin mutar User, alias, link ni concesión. Si hay otros periodos, siguen independientes. Sin ellos, la ficha muestra “Sin relación vigente”, pero mantiene historia autorizada.

Recontratar exige `employment.rehire`, mismo empleado/número y un predecesor finalizado del mismo empleador; nuevo inicio estrictamente posterior al fin anterior, motivo y revisión esperada del predecesor. Si el padrón está archivado, exige además `employee.edit` para restaurarlo dentro del mismo comando con su evento, o restauración previa por actor autorizado. Si la persona nunca tuvo periodo con esa entidad, es alta de relación, no rehire. La asociación de cuenta sigue igual; un acceso revocado se gestiona aparte mediante A/B y aceptación propia. Recontratar no reutiliza IDs de periodos ni borra la baja.

Cambio de empleador secuencial requiere `employment.end` + `employment.create`; bloquea ambos empleadores, cierra periodo origen y crea destino con predecesor, fecha siguiente y dos eventos en una transacción. Una falla revierte ambos. Las asignaciones de centro/horario futuras se unirán a `employment_id` con fechas; no se copiarán ni se fingirán en 5.02.

## 8. Permisos

Toda ruta de gestión exige módulo/organización/cuenta permitidos, frontera A y capacidad explícita. No hay equivalencia entre rol de otro módulo y capacidad laboral. Para leer ficha o mutar desde ella se exige también `employee.view`; para ver empleadores se concede separadamente `employer.view`. No privilegio implícito por ser creador del registro.

| Código cerrado 5.02 | Operación / dependencias |
|---|---|
| `employee.view` | Lista y ficha del tenant; no historial completo ni otros tenants. |
| `employee.create` | Crear persona con reserva existente o nueva mediante generador B. |
| `employee.edit` | Corregir nombre y archivar/restaurar cuando proceda; no número ni cuenta. |
| `employer.view` | Consultar entidades y nombre aplicable para elegir empleador. |
| `employer.manage` | Crear, versionar identidad, archivar/restaurar; exige employer.view. |
| `employment.create` | Primera/nueva relación con otro empleador; exige employee.view y employer.view. |
| `employment.edit` | Corregir fechas con límites y motivo; exige employee.view; cambiar fin también end. |
| `employment.end` | Baja/cancelación programada, sin gestionar credenciales ni concesiones. |
| `employment.rehire` | Nuevo periodo después de finalizado; employee.view + employer.view. |
| `history.view` | Versiones y auditoría laboral del ámbito; exige lectura del sujeto correspondiente. No auditoría global de cuentas. |
| `account.link` | Proponer/revocar asociación comprobada; employee.view. Nunca cambia titular del alias. |

El titular no necesita estas capacidades para aceptar/rechazar/revocar su link o consultar su propia ficha: policy personal deriva identidad de sesión y concede sólo esas acciones. El permiso A de gestionar accesos conserva su alcance existente, sin convertirse en `employee.view`. Un gestor con capacidades de sólo lectura no obtiene escritura de expedientes aunque siga teniendo las facultades de accesos de A.

**Futura delegación:** el evaluador propuesto recibe operación, tenant, sujeto y alcance requerido. En este corte sólo admite `organization` explícito para responsables A. Futuro adaptador por centro/trabajador requerirá sus propias concesiones, vigencias e intersección con el recurso; no deberá exigir una membresía administrativa amplia ni usar un resultado positivo de `canManage` como sustituto de scope. No se crea UI de residentes, tablas de centros, comodines `*` o facultad de delegar. Queda pendiente aprobar quién puede conceder esas delegaciones.

## 9. Contratos y rutas propuestas

Rutas candidatas, inexistentes hoy. Reutilizan sesiones, CSRF, contexto, paginación y límites de intentos existentes. Prefijo de gestión `/admin/labor`, nombres `admin.labor.*`, policy propia antes de los bypass generales. Dominio personal `/mi-espacio/expediente`, con contexto personal A. Sin API pública, JWT nuevo ni rutas de marcaje.

| Método / ruta | Contrato mínimo |
|---|---|
| GET `/admin/labor/employers`, `/{employer}` | Lista/detalle con permiso employer.view; versión actual e histórica según permiso. |
| POST `/admin/labor/employers` | `legal_name`, `effective_on`, command_id. Crea entidad y primera versión atómicamente. |
| POST `/admin/labor/employers/{employer}/identity-versions` | Revisión, nombre, fecha, tipo/motivo. Nueva versión sin UPDATE de anterior. |
| PATCH `/admin/labor/employers/{employer}/state` | Revisión y estado/motivo, sin baja colectiva. |
| GET `/admin/labor/employees`, `/{employee}` | Tenant del contexto, filtros mínimos paginados. Identificador ajeno no se resuelve por binding global. |
| POST `/admin/labor/employees` | Nombre; exactamente uno de `identifier_id`, modo automático o número manual; opcional primera relación. No user_id ni email. |
| PATCH `/admin/labor/employees/{employee}` | Sólo nombre/estado permitidos, revisión/motivo. Campos no permitidos rechazados, no mass assignment. |
| POST `/admin/labor/employees/{employee}/employments` | Entidad, fecha, zona; simultaneidad explícita si corresponde. No derivados de rol o invitación. |
| PATCH `/admin/labor/employments/{employment}/dates` | Revisión, corrección permitida de fechas y motivo, sin reabrir finalizada. |
| POST `/admin/labor/employments/{employment}/end` o `/cancel` | Revisión, fin/motivo o cancelación programada; reglas de sección 6. |
| POST `/admin/labor/employments/{employment}/rehire` | Predecesor en ruta, revisión e inicio nuevo; empleado y entidad derivados, sin cambio de número. |
| POST `/admin/labor/employments/{employment}/employer-transfer` | Revisión, nueva entidad, último día e inicio siguiente; transacción de dos periodos. |
| GET `/admin/labor/employees/{employee}/history` | Periodos/versiones y proyección de eventos con history.view. No contactos o secretos B. |
| POST `/admin/labor/employees/{employee}/account-links` | Revisión Employee/alias/grant, candidato de tenant, método de comprobación; no autoaceptación. |
| POST `/admin/labor/account-links/{link}/revoke` | Revisión/motivo; no revoca automáticamente grants ni otras cuentas. |
| GET `/mi-espacio/expediente` | Propio según link/grant; sin link, estado mínimo y solicitudes propias; no ficha de otro número. |
| POST `/mi-espacio/expediente/asociaciones/{link}/accept`, `/reject`, `/revoke` | Titular de sesión, password actual, revisión y command_id; ninguna selección libre de User o tenant. |

Todas las mutaciones reciben UUID de comando y revisión de agregados existentes; los IDs nuevos no requieren revisión previa. Fechas y razones tienen allowlist y validación; las rutas nunca reciben `organization_id` autoritativo. `GET` no crea, acepta, renueva ni marca vistos de forma que cambie derechos. Al cambiar de organización, formularios previos fallan por contexto/revisión, no operan en el nuevo tenant.

Respuestas: 404 recurso ajeno o feature ausente; 403 permiso insuficiente para contexto legítimo; 422 validación; 409 revisión, conflicto de identidad, rango o idempotencia. Respuestas sin datos del otro tenant. HTML usa flujo de formulario y redirección tras commit; no incluye mensajes de éxito antes de persistir. Lecturas personales y administrativas privadas con no-store; sin caché compartida ni endpoints que enumeren cuentas globales. Mutaciones con throttle de base A/B y pruebas de reintento; no exportación masiva nueva en este corte.

La integración personal de 5.02 es **sólo lectura mínima de ficha/periodos y asociación**, para verificar titular e historia. El portal laboral definitivo, avisos y funciones adicionales siguen en 5.03. No se rediseñan login, destino de sesión, recuperación ni branding B por este paquete.

## 10. Interfaces

Se consultaron el contenido y controles de los tres SVG solicitados; son wireframes estáticos, no capturas de funcionalidad. Se conservan archivos e IDs. No se crean datos de la empresa ilustrada allí: fixtures futuros usarán únicamente Organización Alfa / Beta y Patronal Alfa Uno / Alfa Dos / Beta Uno ficticias.

| Pantalla / referencia | Alcance mínimo y adaptación propuesta |
|---|---|
| UI-ORG-002, [patronal v01](ux/wireframes/dominio_laboral/UI-ORG-002_v01_patronal.svg) | Lista de entidades, nombre/estado y Agregar/Consultar. Formulario mínimo nombre y vigencia; no RFC obligatorio, aviso publicable, políticas de checado o selector offline funcional. Crear varias entidades es capacidad real del diseño, visible; parámetros infrecuentes y detalle de versiones tras engrane. |
| UI-ADM-002, [ficha v02](ux/wireframes/dominio_laboral/UI-ADM-002_v02_ficha_laboral.svg) | Lista con búsqueda por nombre/número; ficha separa persona/número, periodos/empleadores, cuenta/asociación y concesión. Acciones normales Alta, Crear relación, Baja y Recontratar según permiso. Fechas, estado, pendientes y conflicto de identidad visibles. |
| UI-ADM-002, variantes de formulario | Alta sin cuenta y selección de reserva; baja con efecto por periodo; rehire con número bloqueado y nuevo intervalo; transferencia con resumen origen/destino. Confirmación de simultaneidad sin ocultarla en Avanzado. |
| UI-EMP existente, extensión mínima | Solicitud de asociación propia y ficha de sólo lectura tras aceptar, con periodos finalizados; no revelar historia antes de aceptación. Concesión histórica muestra claramente sus límites. |
| UI-ORG-003, [delegación v01](ux/wireframes/dominio_laboral/UI-ORG-003_v01_delegacion.svg) | Referencia arquitectónica futura. No se entrega pantalla operativa, permisos por obra ni botón Guardar que sugiera implementación. |

La ficha v02 contiene obra, horario, dispositivos y captura asistida: se excluyen de la UI 5.02, evitando afirmar que ya se puede checar. Menú real de Acerca muestra sólo funciones disponibles y autorizadas. Las restricciones/errores de una operación solicitada sí se explican, sin esconderlas tras controles avanzados. No modificar menú/sidebar general salvo enlaces laborales delimitados cuando se autorice implementación.

D-056: engrane con texto **Configuración avanzada**, accesible por teclado, foco y retorno de foco, cierre/cancelación sin guardar. Nombres/fechas habituales y política efectiva visibles; errores, incidentes, derechos, revocación y alternativas nunca dentro de un panel oculto. Verificar 320/390 px, tableta/escritorio, lectura sin depender del color, formularios de varias entidades y nombres largos. Marca tenant del componente real y sin duplicar identificaciones.

**Backlog separado de UI B (no incluido en implementación 5.02):** unificar tarjeta/encabezado duplicado de organización; selector claro de las tres modalidades de login; un único acceso de recuperación que revele sus alternativas después. No modificar capturas o pantallas B ni presentarlas como corregidas en esta entrega. D-057/058 no agregan controles de navegador/checado a 5.02.

## 11. Migraciones necesarias

**Sólo inventario propuesto; no se crean archivos de migración ahora.** Seis lotes nuevos posteriores a los siete de B; siete tablas en total.

| Lote candidato | Cambio y revisión requerida |
|---|---|
| M502-01 | Dos UNIQUE compuestos adicionales en grants/identifiers para links. Ningún backfill ni cambio de valores/credenciales; no editar migraciones A/B ya existentes. |
| M502-02 | `employer_entities` + `employer_identity_versions`, FK/índices/CHECK. |
| M502-03 | `employees`, sin INSERT SELECT desde aliases. |
| M502-04 | `employments`, índices temporales y FK de predecesor/identidades. |
| M502-05 | `employee_account_links` + `labor_management_permissions`. |
| M502-06 | `labor_domain_events`, sujetos tipados, FK e índices. |

Antes de ejecutar en laboratorio: revisar SQL generado, nombres de constraints dentro del límite PostgreSQL, tipos exactamente compatibles en FK compuestas, matriz de nulabilidad/CHECK, orden de creación y protección del esquema cuando feature apagada. Compatibilidad SQLite con alteración de índices sin reconstrucción destructiva; `PRAGMA foreign_keys` activo. No instalación automática de extensión ni inferencias desde una base habitual.

Rollback sólo se probará sobre bases vacías/desechables con fixtures. Descender un esquema con evidencia laboral no es un rollback operacional autorizado: deberá negarse si hay datos o requerir procedimiento separado revisado. Nunca `migrate:fresh`, `down`, DELETE masivo o reconstrucción de tablas sobre base persistente. No limpiar reservas, grants, managers, User ni evidencias de A/B al deshabilitar feature o desmontar un ensayo.

## 12. Estrategia de pruebas

### 12.1 Realizado en esta entrega de diseño

Lectura dirigida de documentos, wireframes y contratos de A/B; contraste de constraints y orden de locks; comprobación estática de referencias locales, IDs y alcance documental. Verificación realizada: 10 documentos, 66 enlaces locales existentes, 15 secciones requeridas, 20 casos T502 y 8 elementos P502; fences equilibrados en 33 bloques Mermaid y XML de los tres SVG solicitados legible. Sin referencias ausentes o IDs originales repetidos en las listas revisadas. Los diagramas no se renderizaron ni se validaron mediante motor Mermaid; los SVG se leyeron como fuente, sin ensayo de interacción.

El hash agregado SHA-256 del inventario de archivos en `app`, `config`, `routes`, `database`, `resources` y `tests` coincidió antes/después de esta intervención: se preservó el código previo A/B, incluidas migraciones y marcador. No se ejecutaron PHPUnit, migraciones, SQL, servidores ni pruebas de navegador en esta fase. No se crearon capturas de interfaces implementadas. Plan Maestro, Proyecto Base, .env, adendas fuente y SVG se conservaron.

Evidencia **histórica**: A reporta 113 pruebas / 1.771 aserciones iniciales SQLite y 98 / 1.394 en PostgreSQL 18.6 posterior. B reporta 144 / 2.133 SQLite y 162 / 2.357 PostgreSQL 18.6; la guarda final legacy y el ajuste de foco se probaron después con 32 / 364 SQLite. No afirmar que ese último código se reensayó en PostgreSQL. La aceptación del propietario no convierte estas cifras en pruebas 5.02 ni resuelve PostgreSQL 14 exacto.

### 12.2 Matriz de aceptación propuesta, no ejecutada

| ID local | Escenario / resultado exigido |
|---|---|
| T502-01 | Employee sin User, email, invitación ni periodo. Reserva por B, ficha válida; no concesión ni membresía creada. Alta conjunta fallida revierte también reserva nueva. |
| T502-02 | Reserva previa libre, ligada correcta, deshabilitada/histórica; no backfill, no segunda persona con mismo alias, no reciclaje. Automático/manual y ceros `024`/`24`; dos tenants pueden repetir texto. |
| T502-03 | Cuenta existente se vincula después: comprobación distinta del titular, pending sin historia, aceptación con password y sesión propia; GET, otro titular o revisión vieja no aceptan. |
| T502-04 | Una cuenta en Alfa y Beta, un Employee en cada una; roles administrativos intactos, cero fuga de nombres/contactos/periodos entre organizaciones. |
| T502-05 | Invitación equivocada pending y consumida; acceso B nunca abre expediente por sí solo. Alias ligado a tercero bloquea link; no se reasigna User, número o Employee; evidencia conservada. |
| T502-06 | Rehire mismo empleado/número, nuevo periodo e ID; predecesor finalizado correcto. Fin inclusivo: inicio al siguiente día válido, mismo día inválido para misma entidad. |
| T502-07 | Baja de un periodo deja vigentes otro empleador, otra organización, User, roles, password y grants. Baja futura conserva vigencia hasta su fecha/zona; consulta histórica propia permitida por link/grant. |
| T502-08 | Dos patronales de Alfa; simultaneidad explícita válida, misma patronal solapada inválida; transferencia atómica revierte íntegra si destino falla. |
| T502-09 | FK compuestas rechazan Employee, entidad, versión, alias, concesión, link, evento o predecesor de Beta en Alfa incluso con SQL directo en laboratorio. |
| T502-10 | Matriz positiva/negativa por cada capacidad; admin/editor/viewer sin manager o sin capacidad, superadmin, comercial y rutas directas: negar. Gestor con view sin edit no escribe. Feature off sin tablas: no consultar nuevo esquema. |
| T502-11 | Revocación de manager/capacidad durante alta o aceptación: revalidación bajo lock. Nueva autorización A no revive permisos anteriores. Link aceptado legítimo conserva evidencia tras retiro del comprobador. |
| T502-12 | Dos altas sobre misma reserva, dos reservas manuales/automáticas, dos periodos que se solapan y dos propuestas/aceptaciones simultáneas: un resultado coherente, sin duplicados ni concesiones cruzadas. Procesos PostgreSQL independientes. |
| T502-13 | Versiones de nombre patronal, corrección con misma fecha efectiva, lectura por corte conocido, renombre no reescribe referencia histórica; nueva persona jurídica usa otra entidad. |
| T502-14 | `ends_on < starts_on`, NULL inconsistente, estado/código inválido, texto largo y referencias tipadas incorrectas: DB/servicio rechazan según responsabilidad de sección 4. Preservar evento por cada cambio válido. |
| T502-15 | Dos mutaciones con revisión vieja; mismo UUID/payload reenvía resultado, UUID distinto no evade revisión; UUID repetido cambiado/otro actor 409. Pérdida de respuesta tras commit no duplica periodos/eventos. |
| T502-16 | Link caducado, rechazado, revocado y grant historical/withdrawn/security_revoked; credencial global rotada, User inactivo, organización inactiva; autorización fresca en cada lectura propia. |
| T502-17 | Cancelar periodo programado, archivar/restaurar empleado/entidad, impedir archivar vigentes; historial sigue accesible por permiso. No DELETE/cascadas destructivas ni down con datos. |
| T502-18 | Empleado-administrador no se autocertifica; otro responsable con account.link propone. Historial administrativo y propio sólo proyecta campos permitidos, sin evidencias de recuperación. |
| T502-19 | UI móvil 320/390 y escritorio; estados simultáneos, nombres largos, conflictos visibles, teclado/foco del engrane, cancelar sin cambios, enlaces/botones según permisos y servidor. |
| T502-20 | Regresión inicial A/B completa sobre código final, suites de login/roles/tenancy/seguridad/navigation y contraejemplos nuevos; AdminNavigationTest conserva controles de seguridad y marcador esperado, no omitir asserts para pasar. |

### 12.3 Ejecución posterior autorizable

Primero nuevas pruebas focalizadas y regresión inicial en SQLite memoria; después los mismos escenarios compatibles y pruebas de constraints/carreras en PostgreSQL desechable. Reutilizar el runner A/B con un selector de incremento 5.02 delimitado y manifiesto exclusivo; no inventar otro laboratorio ni reutilizar una base habitual. Revisar antes de ejecutar las guardas de destino, binarios, ruta temporal y limpieza. Conservar transcripts sanitizados, versión exacta, lista de suites, conteos finales, código evaluado y capturas sintéticas por pantalla.

Probar PostgreSQL 18 disponible y PostgreSQL 14 **sólo si ya existe un binario utilizable y se puede aislar con las mismas guardas**. No instalar infraestructura por inferencia; si no está, registrar pendiente y no afirmar compatibilidad probada. Rol mínimo remoto, collation real, legacy, backup/restore, rendimiento y operación persistente continúan fuera de este laboratorio. Repetir la regresión sobre la versión final si cambia código relevante después de la ejecución global.

## 13. Dependencias posteriores

| Fase / decisión | Contrato preservado |
|---|---|
| 5.03 portal definitivo / privacidad | Employee, link y Employment explícitos; aviso laboral versionado y canal de derechos separados de Fidelización. No publicar texto jurídico de ejemplo. |
| 5.04 credencial laboral, D-015/016/017 | Sesión global, recuperación B, autorización de navegador y asociación con ficha son conceptos distintos. D-057 se estudiará frente a coincidencia numérica; no tercer modo aprobado. |
| 5.05 centros/obras, delegación | Asignaciones futuras por `employment_id` y vigencia; `Branch` opcional. Nuevo permiso acotado, sin transformar el manager organizacional en residente. |
| 5.06–5.10 marcajes/horarios/jornadas | Evaluar vigencia de periodo y versiones; D-051–054 preservan hora real, tolerancia/clasificación y continuidad entre obras. Simultaneidad patronal requiere política de imputación antes de capturar. |
| D-055 / AT-OFF-01 | Offline residente primero; individual configurable, inicialmente deshabilitado y sujeto a aprobación técnica/pruebas. Paquetes separados por persona, tenant, relación y dispositivo; no descarga de expedientes. |
| D-056 | Complejidad progresiva desde las pantallas 5.02; accesibilidad y estados críticos visibles. |
| D-058 | Mensajes contextuales y confirmación de salida anticipada propuestos, sin impedir registro real ni inventar cumplimiento. No se implementan aquí. |
| AT-NOT-01 | Push independiente de identidad/captura; preflight coordinado con offline sobre service workers. No requisito de asistencia ni prueba de lectura. |
| 5.15 / operación | Suspensión, recuperación documental, retención y soporte excepcional necesitan procedimiento; no borrado ni bypass por defecto. |

## 14. Riesgos y decisiones pendientes

| Tema | Resolución propuesta para aprobar ahora / pendiente posterior |
|---|---|
| Asociación vs D-050 | Aprobar prueba específica + aceptación del titular para expediente; no segunda aprobación de activación. Comprobador distinto del titular. Siete días es TTL operativo propuesto, no regla aprobada previamente. |
| Alias consumido por tercero | Aprobar bloqueo y conservación; corrección excepcional de alias ya ligado fuera del paquete. Riesgo residual: la cuenta equivocada pudo acceder a funciones B, nunca se presume corregido por negar ficha. |
| Periodos simultáneos | Aprobar entre distintas patronales con confirmación/motivo; negar solapamiento de misma entidad. Contratos concurrentes del mismo empleador y atribución de jornada futura requieren diseño adicional. |
| Identidad patronal | Aprobar versiones efectivas y registradas, con referencias al alta/cierre. Confirmación humana de que sigue siendo el mismo empleador; sin RFC ni determinación jurídica automatizada. |
| Permisos granulares | Aprobar tabla sin asignación automática y fixtures locales; aprovisionamiento real, autoridad de delegación y residentes quedan pendientes. Sin ello no habilitar a clientes reales. |
| Fecha/zona y correcciones | Aprobar último día inclusivo, zona por periodo, no reabrir periodos finalizados en flujo normal y correcciones auditadas acotadas. Rectificación excepcional de una baja errónea ya efectiva queda pendiente, no simular recontratación si no ocurrió. |
| Integridad frente a escritura directa | FK/CHECK/UNIQUE más servicio transaccional; no garantizar no solapamiento ni append-only frente a SQL privilegiado. Restricciones de rol e inmutabilidad reforzada se validan antes de operación persistente. |
| Historia con organización inactiva | Datos conservados pero sin portal por política A vigente; entrega documental y suspensión comercial pendientes en 5.15/privacidad. |
| Compatibilidad y operación | PostgreSQL 14 exacto, rol/backup/restore remoto, collation/legacy y piloto real pendientes; el ensayo 18.6 de B no cubre nuevas tablas. |
| UI B / D-057/058 | Sólo backlog; no ampliar este paquete con login, recuperación, credenciales o checado. |

Las decisiones de esta propuesta se identifican como **P502-01 a P502-08** en el paquete siguiente, sin consumir IDs D adicionales ni registrar como aprobada una recomendación técnica. Aprobación del paquete acepta expresamente sus límites; los pendientes anteriores no impiden el ensayo local con fixtures.

## 15. Paquete técnico concreto para aprobación

| ID local | Elemento sometido a autorización |
|---|---|
| P502-01 | Siete tablas y seis lotes descritos en sección 11, dos índices compuestos aditivos A/B, sin backfill ni cambios destructivos. Employee estable por tenant y número B inmutable. |
| P502-02 | Identidad patronal versionada; periodos con fechas inclusivas/zona; alta, baja, cancelación programada, corrección acotada, rehire y transferencia; simultaneidad sólo entre entidades diferentes. |
| P502-03 | Asociación de ficha separada de activación, comprobador distinto, propuesta de 7 días, aceptación propia y revocación; bloqueo de alias equivocado sin reparación automática. |
| P502-04 | Capacidades explícitas sobre frontera A, sin herencia por rol ni provisión automática; sólo fixtures locales. Adaptador futuro de ámbito sin residentes/centros ahora. |
| P502-05 | Auditoría de dominio tipada, control de revisión, idempotencia y transacciones; historia preservada y permisos separados de estados laborales. |
| P502-06 | Rutas y UI mínimas de secciones 9–10 con componentes Acerca, lectura personal acotada y D-056; sin rediseño B ni funcionalidades 5.03 completas. |
| P502-07 | Crear/revisar migraciones y ejecutarlas únicamente en SQLite memoria y PostgreSQL desechable aislado mediante guardas A/B; nuevas pruebas, regresión final A/B, concurrencia, dos organizaciones ficticias, capturas y evidencia sanitizada. PostgreSQL 14 queda pendiente si no está disponible sin instalación. |
| P502-08 | Sólo implementación local posterior: Asistencia deshabilitada por defecto; sin bases persistentes, datos reales, CPQ Concreto, Proyecto Base, .env, dependencias nuevas, commits/push/despliegues. Actualizar marcador visual sólo al modificar código en esa implementación, conforme AGENTS. Detenerse al entregar resultados de 5.02. |

**Puerta de la entrega original de diseño:** entregar y revisar este diseño. Ningún P502 está autorizado para implementación por la creación del documento. El propietario puede aprobar P502-01–08 como un paquete, sin volver a autorizar trabajos internos ya comprendidos. Los procedimientos excepcionales y futuras fases permanecen fuera. La aprobación de migraciones locales/desechables nunca autoriza una base habitual ni una publicación.
