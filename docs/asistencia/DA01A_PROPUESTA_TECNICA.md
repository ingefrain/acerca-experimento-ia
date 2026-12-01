# DA-01A — Propuesta técnica y evidencia de preparación

**Fecha:** 28-11-2026. **Estado actual:** paquete aprobado e implementado localmente, primero probado en SQLite en memoria y después, con autorización separada, en PostgreSQL 18.6 aislado y desechable. Resultado y pendientes de infraestructura en `DA01A_IMPLEMENTACION.md`.

El contenido siguiente conserva la propuesta y la evidencia de preparación anteriores a esa autorización; sus referencias a aprobación pendiente o portal sin implementar describen ese momento previo.

## 1. Resultado y puerta técnica

Se completó la revisión focalizada de DA-01A y se ejecutó una línea base de regresión. Se corrigió únicamente una expectativa obsoleta de una prueba de navegación. No se añadieron rutas, pantallas, tablas, permisos ni funcionalidades a la aplicación.

La implementación funcional necesita persistencia nueva y una decisión sobre asociación de cuentas existentes. También requiere ajustar el destino posterior al login y resolver la ausencia de edición de cuenta autenticada. No hay una parte funcional del portal que pueda integrarse y probarse sin adoptar esos contratos. Publicar pantallas desconectadas o conceder un rol administrativo como sustituto crearía un camino provisional.

La aprobación se solicita por instrucciones expresas del proyecto:

- `00_PLAN_MAESTRO.md`, §9: «Si la asignación requiere una nueva tabla/permiso persistente, presentar diseño aditivo mínimo y obtener aprobación antes de migrar»; su secuencia exige revisión si faltan decisiones fundamentales.
- `PROMPT_DA01_CODEX.md`, paso 1: «Si se requiere nueva persistencia/migración, cambios transversales de autenticación o autorización pendiente, solicita aprobación específica antes de ejecutarlos».

Esta propuesta no modifica el Plan Maestro, la especificación, el registro de decisiones ni las auditorías. D-016/D-017 continúan pendientes para DA-01B; no bloquean por sí mismas DA-01A.

## 2. Preflight y fuentes

| Comprobación | Evidencia |
|---|---|
| Checkout | `C:\xampp\htdocs\acerca\site`, único worktree listado, rama `master` |
| Commit base | `c5f141d40f891dc1f6b9778779af9ee3f8372b90` |
| Cambios previos | Sin cambios en archivos rastreados; estaban sin rastrear `docs/AUDITORIA_INTEGRACION_CONTROL_ASISTENCIA.md` y `docs/asistencia/`. Se conservaron. |
| Planificación consultada | Plan Maestro, perfil, decisiones, wireframes, prompt y visión del producto en `docs/asistencia/` |
| Auditoría consultada | Integración, especialmente B.3, C.1 y H.4; no se repitió la auditoría general |
| Auditoría de identidad | No existe `docs/AUDITORIA_COMPLEMENTARIA_IDENTIDAD_LABORAL.md`; tampoco se encontró un archivo con nombre equivalente en `docs/` o `../xtras/`. No se presupone su contenido. |
| Ejecución | PHP CLI `C:\xampp\php\php.exe`, 8.2.12; PHPUnit 11.5.56 |
| Destino de pruebas usado | SQLite `:memory:`, `APP_ENV=testing`, configuración `phpunit.xml` |
| PostgreSQL | No se abrió una conexión ni se ejecutaron migraciones en PostgreSQL durante esta intervención |

El estado de Git permite preparar e implementar localmente después de la aprobación, conservando los documentos previos. No hace falta crear una rama/worktree para esta propuesta. La autorización futura de implementación no implicaría commit, push ni despliegue.

## 3. Hallazgos que afectan directamente al incremento

| Componente actual | Consecuencia para DA-01A |
|---|---|
| `User`, `LoginRequest`, `AuthController` | Login por correo/contraseña, cuentas activas y no pendientes; conservar credenciales, normalización, limitador, sesión y remember-me. `AuthController::store()` envía primero a bienvenida administrativa cuando corresponde. |
| `organization_user`, `MemberController::ROLES` | Una membresía tiene un rol administrativo: admin/editor/lectura. No representa una concesión personal independiente. |
| `SetOrganizationContext` | Revalida membresías por petición y usa `organization_id` de sesión; un usuario sin membresía administrativa recibe 403, salvo excepciones de privacidad. El portal necesita su propio contexto. |
| `TenantResourcePolicy`, `BelongsToTenant` | Hay bypass para superadministración o contextos no restringidos. No usarlos como autorización laboral suficiente. |
| `AuthorizeAdmin`, `CommercialAccess` | Rutas administrativas necesitan mapeo expreso; no agregar asistencia a la allowlist comercial. |
| `AccountActivationService` | El alta vigente crea una membresía administrativa y sólo activa usuarios pendientes elegibles. No reutilizarla concediendo lectura administrativa a un empleado. No usar activación para apropiarse de una cuenta ya activa. |
| `OrganizationContextController::account`, `admin/saas/account.blade.php` | “Mi cuenta” muestra identidad y enlaces; no contiene edición de correo ni contraseña. |
| `PasswordRecoveryController`, grupo `guest` en rutas | Recuperación segura por correo existente, pero sus rutas sólo admiten invitados. Un enlace directo desde una sesión autenticada no equivale a un formulario de cambio de contraseña. |
| `PrivacyController` | Hay solicitudes de privacidad y cierre global de cuenta. No confundir cierre global con retiro de una concesión en una empresa. |
| `ObserveSitePresence`, `SitePresence` | El heartbeat genérico incorpora usuario y contexto administrativo. Excluir las nuevas rutas personales de su inyección para no atribuir actividad laboral a la organización administrativa seleccionada. |

## 4. Diseño propuesto para aprobación

### 4.1 Cuenta, permiso de gestión y concesión personal

Usar el `users.id` existente como identidad de cuenta. Añadir un permiso explícito de gestión por organización y una concesión personal por pareja organización/cuenta. Ninguno modifica `organization_user.role`, `users.internal_role` o `users.is_super_admin`.

```mermaid
flowchart LR
    U[User existente] --> M[Membresía administrativa existente]
    U --> P[Permiso de gestionar accesos en organización]
    U --> G[Concesión personal en organización]
    M --> A[Panel administrativo actual]
    P --> R[Gestión acotada de concesiones]
    G --> E[Portal propio activo o histórico]
    F[Futuro Employee / Employment] -. vínculo posterior aprobado .-> U
```

- **Responsable:** cuenta activa, no pendiente, membresía administrativa vigente de la organización y permiso explícito vigente. En este incremento la gestión usa cuentas cliente de organización; las cuentas internas de plataforma/comercial no reciben facultades laborales por su rol.
- **Empleado:** cuenta activa, no pendiente y concesión propia aceptada, `active` o `historical`. No exige membresía administrativa. Los roles internos tampoco son bypass: una consulta personal exige siempre su propia concesión.
- **Doble función:** conservar permisos administrativos y permitir cambio explícito entre áreas. Una concesión no añade permisos a otros módulos.
- **Arranque local:** permisos iniciales sólo en fixtures de dos organizaciones ficticias del laboratorio. La UI no permite autoconcederse el permiso de responsable ni delegarlo. El aprovisionamiento de responsables de clientes reales queda fuera de esta aprobación local.

### 4.2 Asociación a cuentas existentes sin adelantar invitaciones de B

Propuesta acotada para A:

1. El responsable selecciona una cuenta activa ya perteneciente a su organización, o una cuenta con asociación personal previamente aceptada en esa misma organización. Búsqueda sólo en ese conjunto; nunca buscar globalmente por correo, nombre, username o ID libre.
2. La selección crea una concesión `pending_acceptance`. Todavía no habilita el perfil. La cuenta objetivo no recibe nuevos roles, otra contraseña ni un enlace de activación.
3. El titular entra con el login actual y acepta mediante POST con CSRF y contraseña actual. Servidor obtiene el usuario de la sesión, verifica la concesión pendiente y su organización, y registra aceptación. No se identifica al titular por parámetros del formulario.
4. Para la prueba del empleado exclusivo, los fixtures preparan una cuenta y asociación ficticias autorizadas sin membresía administrativa; el titular realiza la aceptación por el mismo endpoint. Esto es preparación de pruebas, no una vía de incorporación para clientes.

**Límite a aprobar:** A no incorpora desde la UI cuentas nuevas ni cuentas externas todavía sin relación comprobada con el tenant. Eso requiere el flujo de asociación/invitación de B. No crear una membresía administrativa temporal para sortearlo. La aceptación dentro de la sesión de una cuenta existente no envía correo, genera QR, consume tokens de activación ni cambia credenciales.

### 4.3 Persistencia aditiva propuesta

Una migración nueva, sin alterar columnas existentes ni rellenar datos de clientes. Nombres propuestos:

| Tabla | Columnas y restricciones principales |
|---|---|
| `employee_access_managers` | `id` bigint PK; `organization_id`, `user_id`, `authorized_by` bigint no nulos con FK; `authorized_at`, `created_at`, `updated_at` timestamps; `revoked_at` nullable. UNIQUE `(organization_id,user_id)`; índice `(user_id,revoked_at,organization_id)`. |
| `employee_access_grants` | `id` bigint PK; `organization_id`, `user_id`, `created_by`, `updated_by` bigint no nulos con FK; `status` varchar(24); `revision` integer positivo, inicial 1; `accepted_revision` integer nullable; `accepted_at` nullable; `state_changed_at`, `created_at`, `updated_at` timestamps. UNIQUE `(organization_id,user_id)` y `(organization_id,id)`; índices `(user_id,status,organization_id)` y `(organization_id,status,id)`. CHECK de estados y revisión/aceptación coherentes. |
| `employee_access_events` | `id` bigint PK; `organization_id`, `grant_id`, `actor_user_id` bigint no nulos; `revision` integer positivo; `from_status` nullable, `to_status` no nulo, `reason_code` varchar(40), `created_at` timestamp. FK compuesta `(organization_id,grant_id)` a concesión; FK de actor a `users`; UNIQUE `(grant_id,revision)` e índice `(organization_id,created_at,id)`. Eventos sin endpoints de edición/borrado. |

Las FK de organización apuntan a `organizations.id`; las de sujetos/actores a `users.id`. Usar `RESTRICT` al eliminar para no borrar historia por cascada; comprobar su efecto en futuros borrados físicos. El cierre vigente desactiva la cuenta y no la elimina. No añadir FK a `organization_user`: retirar una membresía administrativa debe seguir siendo posible; el servicio revalida esa membresía para gestionar.

La tercera tabla conserva las transiciones; dos timestamps en la concesión no bastan para reconstruir retiradas y reotorgamientos. No guardar correo duplicado, número laboral, salario, CURP/NSS, tokens ni expedientes. Tampoco registrar IP, agente de navegador o notas personales libres por defecto.

Cada mutación bloquea la organización, revalida responsable/membresía/estado dentro de la transacción y bloquea la concesión antes de cambiarla. Orden de locks consistente; comprobar `revision` para rechazar formularios obsoletos. La restricción única evita dos concesiones para la misma pareja. Evento y cambio se confirman juntos; no devolver éxito antes del commit. Probar también carreras con retiro del responsable y de la membresía.

Una identidad laboral futura podrá existir sin `User` y enlazarse mediante un diseño posterior. Estas tablas sólo conceden acceso a cuentas; no definen empleo, persona laboral ni periodos de contratación. Referenciar por `users.id` permite después username/correo opcional sin cambiar las claves de las concesiones.

### 4.4 Estados y contexto

| Estado | Acceso personal | Transición propuesta |
|---|---|---|
| `pending_acceptance` | Sólo confirmación propia; sin perfil laboral | Titular acepta → `active`; responsable retira → `withdrawn` |
| `active` | Perfil propio | Responsable pasa a histórico, retira o revoca por seguridad |
| `historical` | Perfil propio restringido; todavía sin reportes | Reotorgamiento pasa por nueva aceptación; puede retirarse/revocarse |
| `withdrawn` | Denegado | Reotorgamiento explícito → nueva aceptación |
| `security_revoked` | Denegado inmediatamente | Sin restauración automática; nueva autorización y aceptación autenticada antes de reabrir |

En nuevas aceptaciones se invalida la anterior. Las transiciones a histórico conservan la aceptación del ciclo vigente; cambios posteriores no deben invalidarla accidentalmente por incrementar la revisión de concurrencia. `accepted_revision` identifica el evento de aceptación del ciclo; sólo el paso por `pending_acceptance` la elimina.

El acceso histórico es un permiso restringido, no prueba de una baja laboral ni decisión de conservación. No purgar registros, cancelar cuenta global ni modificar otras organizaciones. Una cuenta global desactivada o una organización inactiva no obtiene acceso por esta concesión; revisar política específica de conservación antes de ofrecer reportes reales.

El contexto personal usa `employee_organization_id`, separado de `organization_id` administrativo. Cada petición vuelve a consultar concesiones persistidas del usuario y organizaciones habilitadas. Un selector no autoriza. Contexto revocado/ajeno: denegar, limpiar sólo contexto personal y ofrecer selector de concesiones propias; no cambiar silenciosamente una mutación a otra organización.

### 4.5 Rutas, políticas y UI propuestas

| Método/ruta | Nombre / contrato |
|---|---|
| GET `/mi-espacio` | `employee.home`: perfil propio o selector/confirmación cuando corresponda |
| GET `/mi-espacio/organizaciones` | `employee.organizations`: sólo concesiones propias elegibles |
| POST `/mi-espacio/contexto` | `employee.context`: validar organización permitida antes de guardar contexto |
| POST `/mi-espacio/accesos/{grant}/aceptar` | `employee.access.accept`: concesión pendiente del usuario autenticado; CSRF y contraseña actual |
| GET `/mi-espacio/cuenta/seguridad` | `employee.security`: formulario propio de contraseña |
| PUT `/mi-espacio/cuenta/password` | `employee.password.update`: sólo cuenta de sesión; sin `user_id` autorizado desde cliente |
| GET/POST `/admin/employee-access` | `admin.employee-access.index/store`: consultar o proponer concesión únicamente en contexto administrativo autorizado |
| PATCH `/admin/employee-access/{grant}` | `admin.employee-access.update`: transición explícita y confirmada; sin DELETE ni edición de credenciales |

Grupo personal con `web`, `auth`, `auth.session`, feature gate y middleware propio de identidad/contexto. Políticas específicas sin heredar `TenantResourcePolicy::before()`. Consultas siempre con sujeto y tenant explícitos; el scope global administrativo no es defensa suficiente. Un ID ajeno se resuelve dentro del conjunto autorizado y devuelve 404 sin revelar datos. Un actor autenticado sin permiso recibe 403; función deshabilitada, 404. Mutaciones con CSRF, validación, límites de frecuencia y revalidación transaccional.

Mapear las rutas administrativas nuevas expresamente en `AuthorizeAdmin` con la política laboral, sin modificar permisos existentes. Mantenerlas fuera de las soluciones comerciales y no introducir precios/cambios de contratación. Retirar una concesión de seguridad no depende de comprar un plan.

UI-EMP-001/002: layout personal con logo real `public/assets/brand/logo-acerca.png`, patrones de tarjetas/formularios existentes y CSS acotado. Mostrar nombre de cuenta, organización y estado textual; contacto actual de sólo lectura según el apartado siguiente. Una columna móvil y disposición amplia de escritorio. Selector accesible, foco/errores claros, logout POST vigente y enlace al panel sólo con permiso administrativo real. Sin navegación comercial, indicadores ni reportes simulados.

UI-EMP-003: lista dentro de organización, candidatos comprobados y confirmación de transición nombrando empresa y efecto. Sin edición de credenciales, búsqueda global ni botones de invitación/QR. Sin pantallas de B.

### 4.6 Login y cuenta: cambio acotado sujeto a aprobación

- Mantener el contrato de login: mismos campos, guard, validaciones, limitador y duración de remember-me.
- Añadir un resolvedor de destino que consulte concesiones sólo si la función está habilitada. Empleado exclusivo con concesión elegible llega al portal/aceptación antes de la bienvenida administrativa. Doble función conserva destino habitual y cambia mediante enlaces explícitos. Usuarios sin concesiones mantienen comportamiento actual.
- Revisar `url.intended`: nunca usarlo para eludir autorización; evitar que empleado exclusivo acabe en bienvenida/panel sin membresía. Cubrir también entrada autenticada a `/login` mediante callback acotado de redirección; no alterar destinos legacy cuando el módulo esté deshabilitado.
- No adaptar activación/invitaciones legacy para empleados en A. Los tests deben mantenerlas sin regresión.
- Proponer cambio de contraseña propio autenticado, porque no existe una ruta reutilizable. Reusar hash y reglas actuales: contraseña actual, nueva confirmada de 8–72 caracteres con mayúsculas/minúsculas/números; rotar remember-token; regenerar sesión conservando la actual autorizada y su hash de `auth.session`. Comprobar invalidación de otras sesiones protegidas y cookies recordadas. El responsable nunca accede a esta operación para otro usuario.
- **Contacto:** mostrar el actual, sin edición en A. No existe un mecanismo verificado de cambio de correo que pueda reutilizarse. Aprobar explícitamente que esa parte de DA01-08/D-012 espere a B; no marcarla completada ni improvisar una modificación global de correo. La recuperación actual sigue disponible desde el login tras cerrar sesión.

Todas las respuestas personales: `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow`. Excluir únicamente las nuevas rutas personales del heartbeat genérico. No introducir cookies laborales, analytics nominativos nuevos ni datos privados en URLs.

### 4.7 Habilitación y archivos afectados después de aprobación

Nueva configuración `config/attendance.php`: deshabilitada por defecto y allowlist de organizaciones vacía. Exigir entorno `local/testing`, flag explícito y organización en allowlist en servidor, también en login, navegación y servicios. Las pruebas habilitan sólo sus IDs ficticios. No editar `.env` ni activar ningún cliente existente. Flag apagado debe evitar consultas a tablas nuevas desde rutas legacy, incluso antes de migrar.

Archivos candidatos: migración de las tres tablas; modelos/servicios/políticas del nuevo acceso; contexto y middleware propios; controladores/requests personales y de concesiones; vistas `resources/views/employee/` y gestión administrativa; CSS acotado `public/assets/employee/`; factories y tests. Integraciones puntuales en `User`, `AuthController`, `routes/web.php`, `bootstrap/app.php`, registro de contexto/políticas, `AuthorizeAdmin`, menú de perfil y exclusión de presencia. No refactorizar autenticación, Fidelización, Billing o Proyecto Base.

Al modificar código/recursos de aplicación, actualizar `config/acerca.php` con otra combinación de marcador según AGENTS.md. En esta preparación no corresponde: sólo cambió una prueba y documentación.

## 5. Validación realizada

### Aislamiento

Se usó el bootstrap vigente que evita cachés locales de rutas/configuración y dirige vistas compiladas a un directorio temporal. `phpunit.xml` fuerza `testing`, SQLite `:memory:` y DB_URL vacío. `TestDatabaseSafety` rechaza conexiones ajenas. Se comprobó que no estuvieran activas las variantes `ACERCA_TRIAL_REGRESSION_SCHEMA`, `ACERCA_SEO_TEST_SCHEMA`, `ACERCA_BILLING_LAB` ni `DEMO_PG_TEST_DIR` antes de ambos comandos.

Variables sólo del proceso de pruebas: `ACERCA_OFFLINE_AUDIT=1`, caché/sesión/correo `array`, cola `sync`, log `null`. El modo offline instala `Http::preventStrayRequests()` y `Mail::fake()`. No se ejecutó `composer test`, limpieza de cachés, pruebas PostgreSQL, conexión DEMO/producción ni envío real. `RefreshDatabase` construyó el esquema existente únicamente en SQLite en memoria; esto no ejecutó una migración nueva de DA-01A ni migró una base activa.

### Resultados reales

1. Línea base: **90 pruebas, 1.442 aserciones, 89 aprobadas y 1 fallo**, duración 62,080 s. Clases: `AccountActivationTest`, `RememberLoginTest`, `PasswordRecoveryTest`, `LoginRateLimitTest`, `SaasMembersTest`, `SaasIsolationTest`, `ClientOnboardingTest`, `CommercialExecutiveTest`, `ProfileMenuTest`, `AdminNavigationTest`, `WelcomePresentationTest`.
2. Fallo previo: `AdminNavigationTest:48` esperaba `#0F766E`/`🔐`; el código del commit base configura `#B45309`/`📍`. Se verificó con `git show HEAD:config/acerca.php` y ausencia de diff en configuración. No fue causado por DA-01A.
3. Corrección independiente en `tests/Feature/AdminNavigationTest.php`: eliminar la expectativa de una combinación antigua, conservar formato hexadecimal, comprobar emoji no vacío y mantener comprobaciones de visibilidad exclusivamente interna y ausencia en página pública/cliente. Se renombró el caso para describir el marcador configurado.
4. Reejecución completa de esa clase: **10 pruebas, 287 aserciones, todas aprobadas**, duración 4,810 s. Las otras 80 pruebas de la selección inicial no se repitieron; no se afirma una nueva corrida global de 90 pruebas después del cambio.
5. Verificación final: `php -l tests/Feature/AdminNavigationTest.php` sin errores y `git diff --check` sin incidencias. Sin diferencias en `app`, `bootstrap`, `config`, `database`, `public`, `resources` o `routes`; HEAD permanece en el commit base.

Salidas conservadas: `evidencias/DA01A_BASELINE_2026-11-28.txt` y `evidencias/DA01A_NAVIGATION_2026-11-28.txt`.

Comandos PHPUnit, con las guardas y variables anteriores:

```powershell
C:/xampp/php/php.exe vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --colors=never --do-not-cache-result --filter 'Tests\\Feature\\(AccountActivationTest|RememberLoginTest|PasswordRecoveryTest|LoginRateLimitTest|SaasMembersTest|SaasIsolationTest|ClientOnboardingTest|CommercialExecutiveTest|ProfileMenuTest|AdminNavigationTest|WelcomePresentationTest)::'
C:/xampp/php/php.exe vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --colors=never --do-not-cache-result tests/Feature/AdminNavigationTest.php
```

### Pruebas de DA-01A pendientes de implementación

| Requisitos | Casos a implementar después de aprobación |
|---|---|
| DA01-01, 03, 04, 09 | Login de empleado exclusivo; bienvenida/intended; doble función; sesiones/remember-me; login legacy intacto con flag apagado; plataforma/comercial sin acceso laboral implícito |
| DA01-02, 05 | Dos tenants ficticios; IDs ajenos en GET/POST/PATCH, cambio de contexto manipulado, datos de otro usuario incluso del mismo tenant, concesión retirada entre peticiones |
| DA01-06 | Histórico/retiro/seguridad; revocación sólo en tenant afectado; otras concesiones y membresías intactas; suspensión del responsable no deja capacidad de gestión |
| DA01-07 | UI móvil/escritorio; selector y estados; enlaces reales; ausencia de acciones de captura; no-store/noindex; exclusión de heartbeat personal |
| DA01-08 | Contraseña propia, contraseña actual incorrecta, actor ajeno, campos privilegiados prohibidos, sesión actual/otras sesiones; contacto de sólo lectura pendiente de B |
| DA01-15 | Sin cookie laboral ni rutas de vinculación, QR o marcaje; no confundir remember-me con credencial laboral |
| DA01-16 | CSRF activado explícitamente en pruebas negativas (Laravel lo omite por defecto en tests); unicidad/FK/revisiones y carreras en PostgreSQL aislado |

No hay pruebas ni capturas de una UI DA-01A implementada. Los wireframes recibidos siguen siendo conceptuales. No se ejecutaron pruebas de concurrencia/FK nuevas ni se validó un destino PostgreSQL efectivo para ellas. El harness documenta `acerca_test`/`acerca_test_runner`; debe verificarse en modo lectura y acordarse el esquema temporal antes de cualquier migración allí. No usar `acerca_dev` como laboratorio ni crear bases/roles por inferencia.

## 6. Aprobación concreta y siguiente paso

Solicitar aprobación del paquete de diseño de §4:

1. Tres tablas aditivas, permiso explícito y asociación limitada a cuentas ya vinculadas/comprobadas, con aceptación autenticada. Fixtures de dos organizaciones y cuentas ficticias para validar empleado exclusivo, multiorganización y doble función.
2. Destino de login acotado, nuevo cambio de contraseña propio y contacto sólo consultable hasta DA-01B. Confirmar esta limitación de DA01-08; no equivale a aprobar D-016/D-017.
3. Autorizar implementación local y creación de la migración, ejecutable inicialmente sólo por tests SQLite en memoria. Mantener aplicación deshabilitada y sin clientes reales. PostgreSQL, demostración persistente, migraciones en `acerca_dev`, Git de escritura y despliegues requieren su propia autorización/destino; no forman parte de esta solicitud.

Tras esa aprobación: implementar los contratos, ejecutar los casos focalizados y regresiones, revisar la migración concreta y preparar validación PostgreSQL/visual en un laboratorio autorizado. La aceptación final de DA-01A requiere esa evidencia; DA-01 completo permanece abierto mientras falte B.

**Cambios de esta entrega:** propuesta, dos salidas de pruebas y corrección aislada de `AdminNavigationTest`. Sin implementación del portal ni modificaciones a aplicación, marcador, esquemas persistentes o datos reales. Sin commits, push, despliegues o cambios a documentos fuente de planificación.
