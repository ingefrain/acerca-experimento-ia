# Clientes V2.1 — auditoría y entrega local

## A. Qué es Activaciones

Administra invitaciones de primer acceso, no tareas de seguimiento comercial ni configuración contractual.

- Modelo: `App\Models\AccountActivation`.
- Tabla: `account_activations`.
- Relaciones belongsTo: Organization mediante `organization_id`, User mediante `user_id`. Usa BelongsToTenant.
- Campos: id, organization_id, user_id, created_by, token_hash, expires_at, used_at, revoked_at, created_at, updated_at. El hash está oculto en el modelo.
- Listado: `OperationsController::activations`, GET `/admin/activations`, nombre `admin.operations.activations`.
- Consulta de acceso: `MemberController::index`, GET `/admin/organizations/{organization}/users`.
- Regeneración: `MemberController::activation`, POST `/admin/organizations/{organization}/users/{member}/activation`, nombre `admin.members.activation`.
- Servicio: `AccountActivationService`. La regeneración reutiliza el flujo existente y revoca el enlace anterior. El enlace completo se entrega una sola vez; el listado no muestra tokens ni hashes.
- Activación pública: `AccountActivationController`, GET y POST `/activate-account/{token}`. No se cambió este flujo.

Los estados visibles mantienen la precedencia existente: Usada, Revocada, Expirada, Vigente por fecha. La vigencia por fecha no garantiza acceso: también cuentan usuario, organización y membresía activos.

## B. Nueva ubicación

Configuración → Usuarios y acceso → Invitaciones. Se reutilizó la entrada que ya existía en Configuración, con una etiqueta más clara. El sidebar ya agrupaba esta ruta en Usuarios y acceso y conserva su estado activo. La página tiene retorno a Usuarios y acceso.

Se retiró Activaciones de la cabecera de Clientes. La URL y los nombres de ruta permanecen iguales. No se duplicaron páginas. El indicador operativo del dashboard conserva su enlace existente.

## C. Tabla de Invitaciones

Usuario / correo | Cliente | Estado | Creada | Expira | Acción.

Conserva fecha y hora locales, fecha de uso cuando existe, Ver acceso del usuario y Generar nuevo enlace bajo las condiciones originales. El aviso de seguridad se muestra una vez arriba. Filtros existentes de cliente y estado, contador, paginación de 20 y querystring conservados; filtros inicialmente colapsados. Sin cards por invitación.

## D. Qué es Seguimientos

Son próximas acciones internas del equipo ACERCA con un cliente, almacenadas en `OrganizationFollowup` / `organization_followups`.

- `OperationsController::followups`: GET `/admin/followups` (`admin.operations.followups`).
- `OperationsController::followup`: POST `/admin/organizations/{organization}/followups` (`admin.operations.followups.store`).
- `OperationsController::complete`: PATCH `/admin/organizations/{organization}/followups/{followup}/complete` (`admin.operations.followups.complete`).
- Se programan desde la sección Seguimiento de la ficha del cliente, con nota y fecha.
- La creación asigna el autor autenticado en el servidor. Completar registra usuario y fecha; repetirlo no sobrescribe la primera finalización.
- La organización se obtiene de la ruta; completar busca el registro dentro de sus seguimientos. El listado interno requiere los permisos existentes de administración.
- No hay cancelación, tipo de tarea ni responsable asignado. El autor no se presenta como responsable.

## E. Campos reales

`id`, `organization_id`, `user_id`, `due_date`, `note`, `completed_at`, `completed_by`, `created_at`, `updated_at`.

Relaciones: organization, author (user_id), completedBy (completed_by). due_date es fecha sin hora; completed_at es fecha y hora. No existe una columna status: pendiente/completado se obtiene de completed_at. No falta estructura imprescindible para esta iteración.

## F. Tabla de Seguimientos

Cliente | Contacto / contexto | Seguimiento | Fecha | Estado.

Muestra nombre del cliente enlazado a su seguimiento, contacto disponible, nota íntegra con saltos de línea, autor y creación. El estado presenta Completado si existe completed_at; para pendientes compara due_date con el día actual de `acerca.timezone`: Atrasado, Hoy o Pendiente. Conserva Marcar completado y muestra quién y cuándo completó. No añade columna Responsable ni nuevos estados persistidos.

Filtros originales Cliente y Estado (Pendientes, Para hoy o atrasados, Completados), colapsados, con conteo y aviso discreto de filtros aplicados. Estado vacío explicativo, sin acción de creación sin contexto de cliente. La ficha individual conserva su presentación y formulario actuales.

## G. Clientes

Se eliminaron Acción y Ver, dejando siete columnas y redistribuyendo sus anchos sin espacio residual. El enlace expandido, hover, foco visible y navegación por teclado permanecen; otros enlaces y controles internos tienen prioridad sobre el enlace de fila. Cabecera: Seguimientos a la izquierda y + Crear cliente a la derecha. Próxima acción sigue resumiendo los datos existentes, sin duplicar notas.

## H. Navegación y revisión local

- Clientes → Seguimientos → ficha del cliente.
- Configuración → Usuarios y acceso → Invitaciones → acceso del usuario.
- Revisados clic de fila y Enter, ida y vuelta a Seguimientos y acceso a Invitaciones desde Configuración.
- Clientes e Invitaciones revisados a 1366, 1440 y 1920 px; a 1000 px sus tablas desplazan horizontalmente dentro del contenedor sin overflow general.
- En localhost hay cuatro clientes, una invitación expirada y ningún seguimiento pendiente. El estado vacío y expansión de filtros de Seguimientos se verificaron visualmente; su tabla poblada y estados se verificaron en tests aislados, sin añadir registros a la base normal.

## I. Performance

| Pantalla | Antes: 2 / 20 filas | Después: 2 / 20 filas |
| --- | --- | --- |
| Clientes | 13 / 13 | 13 / 13 |
| Seguimientos | 6 / 6 | 6 / 6 |
| Invitaciones | 6 / 6 | 6 / 6 |

Medición de requests en PHPUnit con SQLite en memoria. Seguimientos e Invitaciones se midieron antes y después con los mismos fixtures; Clientes conserva la medición de V2 y su fixture de 100 clientes paginados. Sin consultas nuevas: no se modificaron controladores ni servicios en V2.1. Las relaciones necesarias ya se cargaban anticipadamente.

## J. Tests

Suites: ClientsTableTest, OperationsTablesTest, OperationsTest y AccountActivationTest.

- Ejecutados: 36.
- Exitosos: 36.
- Fallidos: 0.
- Aserciones: 379.

Incluyen ausencia de Acción, enlaces semánticos, navegación, filtros colapsados, estados por fecha, contexto de cliente, estados de invitaciones, regeneración e invalidación del enlace anterior, confidencialidad del hash, permisos, aislamiento, completado idempotente y conteo de consultas. Pint y git diff --check sin errores. El primer pase detectó una aserción demasiado amplia sobre formularios POST que también encontraba el cierre de sesión; se limitó a la sección Seguimientos y el pase final quedó íntegramente verde.

## K. Base de datos y archivos

Sin migraciones. Sin modificaciones a datos funcionales. Fixtures únicamente en base de tests aislada. Sin commit, push ni deploy.

Archivos de esta iteración:

- `resources/views/admin/saas/clients.blade.php`
- `public/assets/admin/clients.css`
- `resources/views/admin/operations/activations.blade.php`
- `resources/views/admin/operations/followups.blade.php`
- `resources/views/admin/settings.blade.php`
- `public/assets/admin/operations-tables.css` (nuevo)
- `tests/Feature/ClientsTableTest.php`
- `tests/Feature/OperationsTablesTest.php` (nuevo)
- `docs/CLIENTS_V2_1.md` (nuevo)

Se conservaron los cambios previos de V2 en ClientController, OnboardingProgressService y AgendaSetupService; V2.1 no volvió a modificarlos. La navegación local regenera cachés Blade en storage/framework/views, que no constituyen cambios de fuente de esta iteración.
