# ACERCA · SaaS Core V1

Implementado en `feature/modulo-astra`. Sin commit automático ni dependencias nuevas.

Evolución posterior: [Client Onboarding V1](CLIENT_ONBOARDING_V1.md) sustituye las contraseñas temporales por activación segura y limita a organization_admin a gestionar editores/lectores. [Operations V1](OPERATIONS_V1.md) añade seguimiento interno y mejora métricas/cobranza. Las cifras de validación de este documento corresponden a la entrega original de SaaS Core.

## Auditoría inicial y decisiones

El admin anterior exigía autenticación, pero sus listados, contadores, relaciones y enlaces por ID eran globales. La relación `organization_user` ya tenía un rol `admin`; se reutiliza. No se introduce otra tabla de membresías ni otra aplicación.

Riesgos revisados antes de introducir aislamiento:

- El binding de modelos debía ocurrir **después** de resolver la organización activa.
- Proteger sólo el listado dejaba expuestos detalles, QR, toggles, duplicados, calendario y recursos anidados.
- Los selectores de sucursales, servicios y profesionales también debían respetar la organización.
- Los leads del formulario corporativo no pertenecían a un cliente: permanecen internos, sin adjudicarlos arbitrariamente.
- La secuencia de códigos Smart Link es global; restringirla por cliente produciría colisiones.
- La limpieza de imágenes debe comprobar referencias de todas las organizaciones para no borrar archivos compartidos.
- El contexto no debe sobrevivir a una petición ni restringir las páginas públicas por la sesión de quien las visita.
- Agenda ya serializaba escrituras mediante un bloqueo PostgreSQL de la fila de Organization; se conserva esa estrategia y su prueba con dos procesos reales.

## Roles y usuarios

| Rol | Lectura | Contenido, leads y agenda | Datos del negocio | Usuarios del negocio | Control comercial global |
| --- | --- | --- | --- | --- | --- |
| `super_admin` | Todas las organizaciones | Todas | Todos | Todos | Sí |
| `organization_admin` | Organización activa | Sí | Sí, sin notas internas ni estado operativo | Sí | No |
| `organization_editor` | Organización activa | Sí | Sólo lectura | No | No |
| `organization_viewer` | Organización activa | No | Sólo lectura | No | No |

Los permisos de escritura de clientes también dependen del estado operativo y de su suscripción.

- `users.is_super_admin` identifica al equipo interno; no es asignable mediante formularios de clientes ni mass assignment.
- `organization_user.role` define el rol por negocio. El mismo usuario puede ser administrador en A y lector en B.
- `organization_user.is_active` activa/desactiva una membresía, sin afectar otras organizaciones del usuario.
- `users.is_active` permite invalidar globalmente una cuenta. Se comprueba en login y en cada petición administrativa. Esta V1 no añade una pantalla de administración global de identidades.
- Un cliente sólo crea cuentas nuevas. Únicamente el equipo interno puede vincular una cuenta existente a otra organización; así se evita apropiarse de cuentas por conocer su correo.
- Contraseñas iniciales: mínimo 12 caracteres, mayúsculas, minúsculas, números, símbolos y confirmación. Se usa el cast `hashed` de Laravel; no se recuperan ni muestran contraseñas existentes.
- La creación no envía correos. El administrador entrega las credenciales iniciales por un canal privado. No hay cambio forzoso ni recuperación de contraseña en esta fase.
- No se permite cambiar el propio acceso ni retirar/desactivar/degradar al último administrador activo del negocio. Las modificaciones de membresía usan una transacción con bloqueo de la organización.

## Multi-tenancy y organización activa

Cadena de acceso: `auth` → `SetOrganizationContext` → binding de modelos → `AuthorizeAdmin` → controlador.

1. `SetOrganizationContext` vuelve a comprobar usuario y membresías activas en cada petición.
2. Para clientes, toma `organization_id` de la sesión sólo si existe una membresía activa; en otro caso selecciona la primera membresía válida. Sin membresías devuelve 403.
3. El cambio mediante `POST /admin/context` consulta exclusivamente las membresías activas del usuario autenticado. No acepta organizaciones ajenas.
4. `OrganizationContext` es un servicio scoped, limpiado al terminar la petición, incluso ante excepciones.
5. `BelongsToTenant` añade el scope Eloquent `tenant` a recursos de negocio, analítica, agenda y modelos comerciales. Las tablas auxiliares sin `organization_id` se restringen a través de su padre.
6. Un ID de otra organización devuelve 404; una operación prohibida por rol, estado o un `organization_id` manipulado devuelve 403. Los filtros GET vacíos conservan el scope.
7. `AuthorizeAdmin` centraliza la correspondencia entre rutas y policies. Una ruta administrativa nueva sin regla se deniega. GET de crear/editar/generar código también exige escritura.
8. Policies: Organization, SmartLink, Microsite, Menu, Lead, Service, StaffMember y Appointment. Recursos auxiliares se autorizan por el padre y se resuelven dentro de sus relaciones. Los gates `internal` y `operate` se reutilizan en Blade.

No se permite trasladar recursos existentes a otra organización, tampoco desde el formulario interno. Esto evita dejar enlaces, relaciones o historial pertenecientes al negocio anterior.

### Alcance y excepciones explícitas

- El scope protege las rutas administrativas autenticadas. Las páginas públicas por slug/código mantienen su acceso público; iniciar sesión como cliente A no oculta el micrositio público de B.
- Consola, seeders y futuros jobs no heredan una organización de sesión. Cualquier job nuevo debe recibir y validar una organización explícita. Consultas con `DB::table`, SQL directo o `withoutGlobalScope` requieren revisión; esta solución no usa PostgreSQL RLS.
- Excepciones globales revisadas: código automático de Smart Links, referencias a imágenes antes de borrarlas y consulta de las membresías del propio usuario para cambiar contexto.
- `leads.organization_id = NULL` identifica leads corporativos históricos y nuevas solicitudes de la landing ACERCA. Sólo los ve el equipo interno. Los leads con organización quedan aislados; no se añadió una nueva interfaz de captura/reasignación de leads.

## Planes y suscripciones

`plans` admite `monthly`, `yearly` y `one_time`, precio MXN y activación/desactivación. Un plan inactivo no se asigna a contratos nuevos.

`subscriptions` conserva historial. `is_current` identifica el contrato vigente y un índice único parcial garantiza como máximo uno por organización. Al asignar una nueva suscripción, la anterior deja de ser vigente dentro de la misma transacción. Se conserva el historial y los pagos/cargos asociados.

Se copian `amount`, `currency` y `billing_interval` del plan como snapshots. Cambiar el precio o intervalo del plan no altera suscripciones existentes. Para cambiar el importe contratado se asigna una nueva suscripción.

`Organization.is_active` controla la operación general y sólo lo gestiona ACERCA. El acceso comercial se calcula independientemente mediante `SubscriptionStatusService`:

| Estado efectivo | Portal cliente |
| --- | --- |
| `active` | Operación normal |
| `trial` | Operación normal |
| `past_due` | Operación permitida con aviso |
| `expired` | Lectura; escritura y formularios de edición bloqueados |
| `suspended` | 403 en módulos operativos; puede consultar cuenta, plan y cambiar a otra membresía válida |
| `cancelled` | Opera hasta `ends_at`; después queda en lectura. Sin fecha de fin, el bloqueo de escritura es inmediato |
| Sin suscripción | Lectura hasta que ACERCA asigne un contrato |
| Inicio futuro | Lectura hasta `starts_at` |

Reglas de fechas:

- `ends_at` vencida implica expiración, salvo el tratamiento propio de suspendida/cancelada.
- Una renovación pasada deriva `past_due`; para un trial deriva `expired`.
- Se muestra aviso de vencimiento dentro de los próximos siete días.
- Fechas comerciales del formulario usan `config('acerca.timezone')`; se guardan instantes UTC. Inicio/renovación se interpretan al inicio del día y fin es inclusivo hasta el final del día local.
- Un negocio operativamente inactivo queda en lectura aunque tenga un contrato activo.
- El equipo interno mantiene acceso para regularizar estados. No se borra información ni se renueva automáticamente.

### Efecto sobre contenido y reservas públicas

Micrositios, menús y redirects conservan su comportamiento de publicación existente; el vencimiento comercial no los elimina ni modifica.

Las nuevas reservas públicas se bloquean cuando existe una suscripción que no permite escritura. La página muestra un aviso genérico sin datos comerciales. Se vuelve a comprobar el contrato **dentro del bloqueo de Organization** antes de reservar, para cubrir una suspensión concurrente. Las confirmaciones ya emitidas siguen accesibles.

Los negocios anteriores sin contrato conservan su flujo público de reserva para una transición gradual. Su portal cliente sí es de lectura hasta asignar suscripción. No se ha cambiado `AgendaTransaction` ni la estrategia contra doble reserva.

## Cargos, pagos y saldos

Se implementan `charges` + `payments`, sin contabilidad fiscal ni pasarela.

- Cada cargo pertenece a una organización y opcionalmente a una suscripción de esa misma organización.
- Cada pago se aplica a **un cargo concreto**. Organización, suscripción y moneda se derivan del cargo; no se confían a inputs del formulario.
- Se aceptan abonos parciales positivos; se rechazan sobrepagos, fechas de pago futuras e importes con más de dos decimales.
- `balanceCents = importe del cargo − suma de pagos`; cargo cancelado aporta cero. Los cálculos de saldos usan enteros en centavos; las columnas son decimal(12,2).
- El saldo de una organización es la suma de sus cargos pendientes de liquidar. Una suscripción por sí sola no genera deuda: ACERCA debe crear el cargo.
- `pending`, `paid`, `cancelled` se almacenan; `overdue` se deriva del vencimiento local y saldo pendiente, sin depender de un cron.
- El pago que liquida el saldo marca el cargo como pagado. No modifica ni renueva la suscripción.
- Cada formulario de pago incluye una clave UUID de idempotencia: repetir el mismo envío no duplica el pago. Una clave reutilizada para otro cargo o importe se rechaza.
- Pagos, cargos, cambios de contrato y membresías usan transacción y bloqueo por Organization. Las solicitudes simultáneas del mismo negocio se serializan.
- No se permite cancelar un cargo con pagos registrados. No hay eliminación de pagos, devoluciones, anticipos sin cargo ni ajustes automáticos.
- Sólo `super_admin` registra y consulta el control económico interno. Los clientes ven exclusivamente un resumen de su plan, importe, intervalo, estado y fechas; no notas internas ni historial global.

El resumen de cobranza es global: ingresos/pagos del mes local, saldo pendiente, saldo vencido y cargos por vencer en siete días. Los filtros de organización, estado y fechas se aplican a los listados; fechas de cargos corresponden al vencimiento y fechas de pagos a `paid_at`. El filtro de estado aplica sólo a cargos. Ambos listados paginan con 20 registros.

El dashboard interno también cuenta clientes operativamente activos, contratos activos/trial/vencidos/suspendidos y contratos próximos a vencer. El dashboard de cliente consulta únicamente su organización activa.

## Instalación y demo local

La única migración nueva es `2026_09_19_000001_create_saas_core.php`. No se modifican migraciones históricas.

```bash
php artisan migrate
```

La migración transforma membresías históricas `admin` en `organization_admin`, asigna `organization_viewer` a roles desconocidos y conserva el acceso interno de la cuenta preexistente `referencia@example.test`. El resto de usuarios no se promueve a super administrador.

Para una instalación sin administrador, configurar `ACERCA_ADMIN_PASSWORD` con una contraseña segura y ejecutar el seeder existente:

```bash
php artisan config:clear
php artisan db:seed --class=AdminUserSeeder
```

No es necesario recrear al administrador de una instalación que ya lo tiene. Su contraseña actual se mantiene con la migración. Ejecutar `AdminUserSeeder` otra vez sí establece la contraseña definida en esa variable.

Demo:

```bash
php artisan db:seed --class=SaasDemoSeeder
```

Requiere un administrador interno activo y sólo admite `APP_ENV=local` o `testing`; se rechaza en producción.

| Cuenta local | Negocio | Rol | Estado inicial |
| --- | --- | --- | --- |
| `barberia@example.test` | Barbería Acerca | Administrador | Pro, activa, pago de ejemplo $799.00 |
| `cafe@example.test` | Café Acerca | Administrador | Básico, vencida, cargo pendiente $399.00 |
| `editor@example.test` | Barbería Acerca | Editor | Opera contenido |
| `viewer@example.test` | Barbería Acerca | Lectura | Sin edición |

Las contraseñas aleatorias se muestran en consola **sólo al crear la cuenta**; no se guardan en texto plano ni en esta documentación. Ejecutar nuevamente el seeder conserva contraseñas, contratos existentes y pagos; restaura rol/activación de las membresías demo. También reutiliza `AgendaDemoSeeder` para servicios, profesionales, horarios y una cita ficticia. No ejecutarlo para resetear datos comerciales ni usar estas cuentas como identidades reales.

## URLs y prueba manual

Las rutas son relativas a `APP_URL`, sin dominio hardcodeado:

| Ruta | Uso |
| --- | --- |
| `/login` | Acceso compartido |
| `/admin/dashboard` | Dashboard interno o cliente, según usuario |
| `/admin/clients` | Clientes y situación comercial, sólo interno |
| `/admin/plans` | Crear/editar/activar planes, sólo interno |
| `/admin/billing` | Cobranza y filtros, sólo interno |
| `/admin/organizations/{id}` | Detalle del negocio; secciones comerciales sólo internas |
| `/admin/organizations/{id}/users` | Membresías, para interno o administrador autorizado |
| `/admin/account` | Cuenta y selector de organización |
| `/admin/my-subscription` | Resumen del contrato del cliente |

1. Entrar con el administrador interno existente. En **Clientes**, abrir Barbería: revisar plan, cargo liquidado, pago reciente y usuarios. En Café revisar contrato vencido y saldo pendiente.
2. En **Planes**, cambiar un precio; confirmar que el importe de la suscripción existente no cambia.
3. Crear un cargo desde el detalle de cliente. Registrar un abono y comprobar saldo; completar el saldo y verificar estado pagado. La renovación continúa siendo manual.
4. Iniciar sesión como Barbería: sólo se ven sus recursos y módulos operativos. Abrir un ID administrativo de Café devuelve 404; cobranza/planes/clientes devuelve 403.
5. Iniciar como editor y lector: editor puede operar contenido; lector no tiene formularios ni acciones de edición. Intentar enviar una escritura como lector devuelve 403.
6. Como equipo interno, asignar un usuario existente a un segundo negocio con rol de lector. En **Mi cuenta**, cambiar contexto y comprobar que recursos y permisos cambian juntos.
7. Iniciar como Café: aparece el vencimiento y se permite consultar, sin editar. Suspender desde el panel interno bloquea módulos, conservando acceso a cuenta y resumen del plan. Reactivar con fechas válidas restaura la operación.
8. Reducir el navegador a móvil: comprobar tarjetas de clientes/cobranza, selector, aviso comercial y navegación inferior.

## Validación

Resultado final de esta entrega:

| Comprobación | Resultado |
| --- | --- |
| Suite completa | 135 tests, 1,090 aserciones, todos aprobados |
| Concurrencia Agenda en PostgreSQL | 1 test, 10 aserciones; una reserva creada y una rechazada |
| Total de ambas ejecuciones | 136 tests, 1,100 aserciones |
| Laravel Pint sobre archivos cambiados | Aprobado |
| `git diff --check` | Sin errores |
| Repetición de SaasDemoSeeder en PostgreSQL local | Sin duplicar registros; todos los hashes de contraseñas permanecen idénticos |

Se verificó también la idempotencia en tests con una base limpia: dos ejecuciones conservan cinco usuarios (incluido el interno), dos suscripciones, dos cargos y un pago. Se comparan las contraseñas de **todos** los usuarios antes/después. El seeder se rechaza en producción. La repetición local comprobó además los conteos de organizaciones, membresías, planes, servicios, profesionales, horarios y citas. No se ejecutó otra vez `AdminUserSeeder` ni se repitieron migraciones al retomar la tarea.

```bash
php artisan test --compact
php vendor/bin/phpunit -c phpunit.agenda-postgres.xml
php vendor/bin/pint --dirty
git diff --check
```

La suite estándar usa SQLite en memoria. La prueba específica de Agenda crea un esquema aleatorio aislado en PostgreSQL y dos procesos independientes; elimina únicamente ese esquema al finalizar, sin migrar ni vaciar las tablas `public` del proyecto.

Las pruebas existentes conservan sus escenarios y aserciones; sus fixtures de administrador ahora usan explícitamente `User::factory()->superAdmin()`. Un usuario de factory normal no recibe privilegios internos. Pruebas SaaS cubren aislamiento en ambos sentidos, IDs y relaciones manipulados, QR, roles, contexto, sesión revocada, dashboard, estado comercial, snapshots, pagos/saldos, idempotencia, contraseñas, seeder repetible y guardas de reserva.

## Límites deliberados

- Sin rol staff, ACL dinámica ni permisos configurables por campo.
- Sin registro público, invitaciones por correo, recuperación o cambio forzoso de contraseña.
- Sin pasarelas, cargos/renovaciones automáticos, devoluciones, conciliación, impuestos o facturación.
- Sin límites de consumo por plan, prorrateos, descuentos ni otras monedas.
- Sin Activity Log completo, WhatsApp, chatbot, IA, SMS o campañas.
- Los importes/precios demo son ficticios. Registrar pagos es una acción manual interna, sin movimiento real de dinero.
- No se hizo commit ni se inició otra integración.

## Archivos de esta entrega

Total: 49 archivos nuevos y 54 modificados.

### Creados

- [app/Http/Controllers/Admin/BillingController.php](../app/Http/Controllers/Admin/BillingController.php)
- [app/Http/Controllers/Admin/ClientController.php](../app/Http/Controllers/Admin/ClientController.php)
- [app/Http/Controllers/Admin/MemberController.php](../app/Http/Controllers/Admin/MemberController.php)
- [app/Http/Controllers/Admin/OrganizationContextController.php](../app/Http/Controllers/Admin/OrganizationContextController.php)
- [app/Http/Controllers/Admin/PlanController.php](../app/Http/Controllers/Admin/PlanController.php)
- [app/Http/Controllers/Admin/SubscriptionController.php](../app/Http/Controllers/Admin/SubscriptionController.php)
- [app/Http/Middleware/AuthorizeAdmin.php](../app/Http/Middleware/AuthorizeAdmin.php)
- [app/Http/Middleware/EnsurePublicBookingAccess.php](../app/Http/Middleware/EnsurePublicBookingAccess.php)
- [app/Http/Middleware/SetOrganizationContext.php](../app/Http/Middleware/SetOrganizationContext.php)
- [app/Models/Charge.php](../app/Models/Charge.php)
- [app/Models/Concerns/BelongsToTenant.php](../app/Models/Concerns/BelongsToTenant.php)
- [app/Models/Payment.php](../app/Models/Payment.php)
- [app/Models/Plan.php](../app/Models/Plan.php)
- [app/Models/Subscription.php](../app/Models/Subscription.php)
- [app/Policies/AppointmentPolicy.php](../app/Policies/AppointmentPolicy.php)
- [app/Policies/LeadPolicy.php](../app/Policies/LeadPolicy.php)
- [app/Policies/MenuPolicy.php](../app/Policies/MenuPolicy.php)
- [app/Policies/MicrositePolicy.php](../app/Policies/MicrositePolicy.php)
- [app/Policies/OrganizationPolicy.php](../app/Policies/OrganizationPolicy.php)
- [app/Policies/ServicePolicy.php](../app/Policies/ServicePolicy.php)
- [app/Policies/SmartLinkPolicy.php](../app/Policies/SmartLinkPolicy.php)
- [app/Policies/StaffMemberPolicy.php](../app/Policies/StaffMemberPolicy.php)
- [app/Policies/TenantResourcePolicy.php](../app/Policies/TenantResourcePolicy.php)
- [app/Services/BillingService.php](../app/Services/BillingService.php)
- [app/Services/BillingSummaryService.php](../app/Services/BillingSummaryService.php)
- [app/Services/Money.php](../app/Services/Money.php)
- [app/Services/SubscriptionStatusService.php](../app/Services/SubscriptionStatusService.php)
- [app/Tenancy/OrganizationContext.php](../app/Tenancy/OrganizationContext.php)
- [database/migrations/2026_09_19_000001_create_saas_core.php](../database/migrations/2026_09_19_000001_create_saas_core.php)
- [database/seeders/SaasDemoSeeder.php](../database/seeders/SaasDemoSeeder.php)
- [docs/SAAS_CORE_V1.md](../docs/SAAS_CORE_V1.md)
- [public/assets/admin/saas.css](../public/assets/admin/saas.css)
- [resources/views/admin/saas/account.blade.php](../resources/views/admin/saas/account.blade.php)
- [resources/views/admin/saas/billing.blade.php](../resources/views/admin/saas/billing.blade.php)
- [resources/views/admin/saas/blocked.blade.php](../resources/views/admin/saas/blocked.blade.php)
- [resources/views/admin/saas/charge.blade.php](../resources/views/admin/saas/charge.blade.php)
- [resources/views/admin/saas/client-dashboard.blade.php](../resources/views/admin/saas/client-dashboard.blade.php)
- [resources/views/admin/saas/clients.blade.php](../resources/views/admin/saas/clients.blade.php)
- [resources/views/admin/saas/members.blade.php](../resources/views/admin/saas/members.blade.php)
- [resources/views/admin/saas/organization-sections.blade.php](../resources/views/admin/saas/organization-sections.blade.php)
- [resources/views/admin/saas/plans.blade.php](../resources/views/admin/saas/plans.blade.php)
- [resources/views/admin/saas/subscription.blade.php](../resources/views/admin/saas/subscription.blade.php)
- [resources/views/booking/unavailable.blade.php](../resources/views/booking/unavailable.blade.php)
- [resources/views/components/admin/subscription-status.blade.php](../resources/views/components/admin/subscription-status.blade.php)
- [tests/Concerns/CreatesSaas.php](../tests/Concerns/CreatesSaas.php)
- [tests/Feature/SaasBillingTest.php](../tests/Feature/SaasBillingTest.php)
- [tests/Feature/SaasDemoTest.php](../tests/Feature/SaasDemoTest.php)
- [tests/Feature/SaasIsolationTest.php](../tests/Feature/SaasIsolationTest.php)
- [tests/Feature/SaasMembersTest.php](../tests/Feature/SaasMembersTest.php)

### Modificados

- [app/Http/Controllers/Admin/OrganizationController.php](../app/Http/Controllers/Admin/OrganizationController.php)
- [app/Http/Controllers/AuthController.php](../app/Http/Controllers/AuthController.php)
- [app/Models/AnalyticsEvent.php](../app/Models/AnalyticsEvent.php)
- [app/Models/Appointment.php](../app/Models/Appointment.php)
- [app/Models/Branch.php](../app/Models/Branch.php)
- [app/Models/Lead.php](../app/Models/Lead.php)
- [app/Models/Menu.php](../app/Models/Menu.php)
- [app/Models/MenuCategory.php](../app/Models/MenuCategory.php)
- [app/Models/MenuItem.php](../app/Models/MenuItem.php)
- [app/Models/Microsite.php](../app/Models/Microsite.php)
- [app/Models/MicrositeLink.php](../app/Models/MicrositeLink.php)
- [app/Models/Organization.php](../app/Models/Organization.php)
- [app/Models/ScheduleBlock.php](../app/Models/ScheduleBlock.php)
- [app/Models/Service.php](../app/Models/Service.php)
- [app/Models/SmartLink.php](../app/Models/SmartLink.php)
- [app/Models/StaffMember.php](../app/Models/StaffMember.php)
- [app/Models/User.php](../app/Models/User.php)
- [app/Models/WorkingHour.php](../app/Models/WorkingHour.php)
- [app/Providers/AppServiceProvider.php](../app/Providers/AppServiceProvider.php)
- [app/Services/AppointmentBookingService.php](../app/Services/AppointmentBookingService.php)
- [app/Services/MenuItemImageService.php](../app/Services/MenuItemImageService.php)
- [app/Services/MicrositeImageService.php](../app/Services/MicrositeImageService.php)
- [app/Services/SmartLinkCodeService.php](../app/Services/SmartLinkCodeService.php)
- [bootstrap/app.php](../bootstrap/app.php)
- [database/factories/UserFactory.php](../database/factories/UserFactory.php)
- [database/seeders/AdminUserSeeder.php](../database/seeders/AdminUserSeeder.php)
- [resources/views/admin/agenda/appointments/show.blade.php](../resources/views/admin/agenda/appointments/show.blade.php)
- [resources/views/admin/agenda/resources/actions.blade.php](../resources/views/admin/agenda/resources/actions.blade.php)
- [resources/views/admin/agenda/resources/form.blade.php](../resources/views/admin/agenda/resources/form.blade.php)
- [resources/views/admin/agenda/staff-schedule.blade.php](../resources/views/admin/agenda/staff-schedule.blade.php)
- [resources/views/admin/dashboard.blade.php](../resources/views/admin/dashboard.blade.php)
- [resources/views/admin/leads/show.blade.php](../resources/views/admin/leads/show.blade.php)
- [resources/views/admin/menus/form.blade.php](../resources/views/admin/menus/form.blade.php)
- [resources/views/admin/menus/item-form.blade.php](../resources/views/admin/menus/item-form.blade.php)
- [resources/views/admin/menus/show.blade.php](../resources/views/admin/menus/show.blade.php)
- [resources/views/admin/microsites/form.blade.php](../resources/views/admin/microsites/form.blade.php)
- [resources/views/admin/microsites/show.blade.php](../resources/views/admin/microsites/show.blade.php)
- [resources/views/admin/organizations/form.blade.php](../resources/views/admin/organizations/form.blade.php)
- [resources/views/admin/organizations/show.blade.php](../resources/views/admin/organizations/show.blade.php)
- [resources/views/admin/smart-links/actions.blade.php](../resources/views/admin/smart-links/actions.blade.php)
- [resources/views/admin/smart-links/form.blade.php](../resources/views/admin/smart-links/form.blade.php)
- [resources/views/components/admin/button.blade.php](../resources/views/components/admin/button.blade.php)
- [resources/views/components/admin/stat.blade.php](../resources/views/components/admin/stat.blade.php)
- [resources/views/layouts/admin.blade.php](../resources/views/layouts/admin.blade.php)
- [routes/web.php](../routes/web.php)
- [tests/Feature/AdminPanelTest.php](../tests/Feature/AdminPanelTest.php)
- [tests/Feature/AdminPresentationTest.php](../tests/Feature/AdminPresentationTest.php)
- [tests/Feature/AgendaAdminTest.php](../tests/Feature/AgendaAdminTest.php)
- [tests/Feature/LeadTest.php](../tests/Feature/LeadTest.php)
- [tests/Feature/MenuTest.php](../tests/Feature/MenuTest.php)
- [tests/Feature/MicrositeBrandingTest.php](../tests/Feature/MicrositeBrandingTest.php)
- [tests/Feature/MicrositeTest.php](../tests/Feature/MicrositeTest.php)
- [tests/Feature/PublicPagesAndQrTest.php](../tests/Feature/PublicPagesAndQrTest.php)
- [tests/Feature/SeoMetadataTest.php](../tests/Feature/SeoMetadataTest.php)
