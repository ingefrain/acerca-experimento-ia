# Ejecutivo comercial interno

Implementación local en master. No se creó una cuenta real ni se desplegó.
Marcador de esta intervención: `#0F766E 🦉`.

## Permisos

`users.internal_role` admite NULL o `commercial_executive`. El ejecutivo se
crea con `is_super_admin=false`. El Gate `internal` conserva su significado:
superadministrador activo. No hay roles configurables ni permisos por comodines.

La lista exacta de rutas está en `app/Services/CommercialAccess.php`. Incluye
clientes/organizaciones (listar, crear y consultar), alta guiada, usuarios
organizacionales (crear, vincular y activar), asignación de planes activos,
cobranza de consulta, cargos manuales extraordinarios, búsqueda comercial,
seguimientos de consulta y cuenta/privacidad personal de consulta.

El contexto autoriza la ruta antes de resolver recursos. El acceso entre
organizaciones se habilita sólo para las acciones comerciales enumeradas.
Políticas y módulos contratados rechazan la operación de módulos por ejecutivos.
La búsqueda y el historial comercial omiten resultados operativos de citas y
leads. Sidebar, navegación móvil y acciones ocultan funciones prohibidas.

El ejecutivo no modifica catálogo, precios, Mercado Pago, permisos internos,
configuración, pagos ni cargos existentes. Al asignar un plan sólo puede iniciar
una contratación activa o de prueba. Precio, moneda y condiciones provienen del
plan; el mecanismo actual conserva la contratación anterior en el historial.
Los cargos extraordinarios son manuales, MXN y pendientes, sin asociación a
suscripción. Se rechazan campos de privilegios y autor enviados por HTTP.

## Invitación y trazabilidad

El superadministrador utiliza **Mi cuenta → Invitar Ejecutivo comercial** y
proporciona nombre y correo. La cuenta queda pendiente, con una contraseña
aleatoria desconocida. El sistema existente entrega un enlace de activación:
token aleatorio de 64 caracteres, hash SHA-256 almacenado, 48 horas, un uso,
validación de correo y contraseña definida por el invitado. Las invitaciones sin
organización sólo son utilizables por ejecutivos pendientes y activos.

Se reutilizan recuperación de contraseña, cierre de sesión y autenticación
persistente de internos (30 días). Desactivar o retirar el rol invalida el token
de sesión persistente; el contexto comprueba nuevamente el usuario en cada acceso.

Nuevo registro mínimo: `organizations.created_by` y `charges.created_by`.
Se reutilizan `account_activations.created_by`,
`subscriptions.commercial_terms_confirmed_by`, autores de notas/seguimientos y
responsables de cierre de seguimientos. Los ejecutivos sólo consultan estos
últimos. No se inventan autores históricos ni se incorpora auditoría universal.

## Migración pendiente

`2026_10_10_000008_add_commercial_executive.php` agrega el rol, permite NULL en
la organización de una invitación y agrega las dos referencias de autor.
Fue aplicada exclusivamente dentro de las pruebas SQLite en memoria. No se
migró acerca_dev ni ninguna base remota. El rollback se rechaza si existen
invitaciones internas sin organización; no debe utilizarse como recuperación
automática. Respaldar y autorizar la aplicación antes de desplegar.

## Validación

- 62 pruebas pertinentes aprobadas, 881 assertions, con aislamiento vigente.
- Incluyen 10 pruebas nuevas: rutas comerciales, todas las rutas administrativas
  no enumeradas, campos sensibles, cargos, alta guiada, planes inactivos,
  autoría, invitaciones, vencimiento, uso único, recuperación y revocación.
- Regresiones: usuarios organizacionales, superadministrador, alta guiada,
  activación, recuperación, facturación y protección del entorno de pruebas.
- Dos pruebas previas fallaron también contra una copia del commit anterior:
  `AccountActivationTest::test_expired_client_can_activate_and_log_in_but_cannot_operate_or_book`
  espera “Contactar a ACERCA” en Mi plan;
  `SaasBillingTest::test_plan_cards_keep_independent_forms_and_creation_panel_restores_validation_errors`
  espera una estructura anterior del formulario Mercado Pago del catálogo.
  Se documentaron y excluyeron del pase final; no se alteraron esas pantallas.
- Sintaxis PHP comprobada y diff sin errores de espacios.
- Comparación de lectura con el respaldo de desarrollo: todas las tablas de
  negocio coinciden; sólo sesiones difiere (4 en la referencia, 2 actualmente).
  No se ejecutaron migraciones ni fixtures sobre desarrollo.

## Límites pendientes

No se validó entrega SMTP real ni se creó la cuenta del colaborador. La interfaz
de invitación interna permite crear la cuenta; no se agregó una pantalla de
gestión/reenvío de internos. El servicio conserva la emisión y revocación segura
de invitaciones. La nueva migración deberá validarse y aplicarse en PostgreSQL
en una intervención autorizada. No hay auditoría universal ni operación global
de módulos para este rol.

## Archivos de la intervención

- `app/Http/Controllers/Admin/DashboardController.php`
- `app/Http/Controllers/Admin/GlobalSearchController.php`
- `app/Http/Controllers/Admin/MemberController.php`
- `app/Http/Controllers/Admin/OperationsController.php`
- `app/Http/Controllers/Admin/OrganizationContextController.php`
- `app/Http/Controllers/Admin/OrganizationController.php`
- `app/Http/Controllers/AuthController.php`
- `app/Http/Middleware/AuthorizeAdmin.php`
- `app/Http/Middleware/SetOrganizationContext.php`
- `app/Http/Requests/FoundationRequest.php`
- `app/Http/Requests/InviteCommercialExecutiveRequest.php`
- `app/Http/Requests/StoreChargeRequest.php`
- `app/Http/Requests/StoreClientRequest.php`
- `app/Http/Requests/StoreMemberRequest.php`
- `app/Http/Requests/StoreSubscriptionRequest.php`
- `app/Models/Charge.php`
- `app/Models/Organization.php`
- `app/Models/User.php`
- `app/Policies/OrganizationPolicy.php`
- `app/Policies/TenantResourcePolicy.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/AccountActivationService.php`
- `app/Services/BillingService.php`
- `app/Services/ClientOnboardingService.php`
- `app/Services/ClientTimelineService.php`
- `app/Services/CommercialAccess.php`
- `app/Services/ContractedModules.php`
- `app/Tenancy/OrganizationContext.php`
- `config/acerca.php`
- `database/migrations/2026_10_10_000008_add_commercial_executive.php`
- `docs/COMMERCIAL_EXECUTIVE.md`
- `resources/views/admin/operations/client-followup.blade.php`
- `resources/views/admin/operations/client-overview.blade.php`
- `resources/views/admin/operations/followup-row.blade.php`
- `resources/views/admin/organizations/show.blade.php`
- `resources/views/admin/partials/navigation.blade.php`
- `resources/views/admin/partials/profile-menu.blade.php`
- `resources/views/admin/privacy/account.blade.php`
- `resources/views/admin/saas/account.blade.php`
- `resources/views/admin/saas/charge.blade.php`
- `resources/views/admin/saas/client-billing.blade.php`
- `resources/views/admin/saas/client-subscription.blade.php`
- `resources/views/admin/saas/members.blade.php`
- `resources/views/auth/activate.blade.php`
- `resources/views/components/admin/client-tabs.blade.php`
- `resources/views/layouts/admin.blade.php`
- `routes/web.php`
- `tests/Feature/CommercialExecutiveTest.php`
- `tests/Feature/SaasMembersTest.php`
