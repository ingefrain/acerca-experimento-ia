# ACERCA · Operations & Commercial Intelligence V1

Implementado sobre `feature/astra-operations`, partiendo del onboarding confirmado en `7075fb8`. Sin commit automático ni dependencias nuevas. Se conserva la lógica de aislamiento, permisos, activación, saldos y reservas de SaaS Core.

## Auditoría y decisiones

- El dashboard interno anterior mostraba contadores, pero no una lista de acciones prioritarias. Ahora las alertas llevan a listados filtrados.
- Clientes y resumen de cobranza cargaban colecciones completas de cargos/pagos para calcular saldos. Se sustituyeron por agregaciones SQL y paginación de los historiales.
- Ya existían fechas útiles en visitas, contenido, leads y agenda. No se añadió `last_activity_at` persistido ni una columna de puntuación.
- `Organization.notes` era un único texto sin autor. Se conserva como nota general y se añaden entradas con autor/fecha en `organization_notes`.
- No había registro fiable de cambios explícitos de estado de suscripción. Una tabla específica y pequeña los conserva desde esta versión; no se inventan eventos anteriores.
- Los tokens de activación se almacenan como hash. Se mantiene ese modelo: no se guardan tokens reversibles para poder recuperarlos desde un listado.
- Se revisaron consultas, mass assignment, recursos anidados, visibilidad de notas y acceso directo a endpoints. Las restricciones se aplican en servidor, además de Blade.

## Panel interno

`/admin/dashboard` tiene estado comercial, cobranza, operación y atención requerida:

- Clientes por estado efectivo de suscripción: activos, trial, past_due, expired, suspended y cancelled.
- Negocios habilitados: `organizations.is_active`. Es un dato distinto del estado del contrato.
- Próximos vencimientos, cargos vencidos, clientes inactivos, invitaciones sin usar y seguimientos para hoy/atrasados.
- Citas de hoy; citas pendientes/confirmadas en los próximos 7 días; leads nuevos por atender y leads recibidos en 30 días; Smart Links activos; visitas NFC/QR.
- Hasta cinco vencimientos y cinco seguimientos próximos a atender, con enlaces a los listados completos.

El portal cliente conserva su dashboard, Mi negocio, Mi plan, avisos comerciales y acciones por rol. No recibe notas, seguimientos, búsqueda global, estados de salud ni cifras económicas de otros negocios.

## Métricas y periodos

| Métrica | Definición |
| --- | --- |
| Ingresos / cobrado este mes | Suma de `payments.amount` por `paid_at`, desde inicio de mes local hasta inicio del siguiente |
| Ingresos mes anterior | Misma suma en el mes calendario anterior |
| Cargos emitidos este mes | Suma de importes de cargos creados en el mes, excluyendo cancelados |
| Abonado | Suma de pagos del cargo, sin duplicar por joins |
| Saldo | Importe menos abonos; cargo cancelado aporta cero |
| Pendiente total | Suma de saldos de todos los cargos no cancelados |
| Vencido total | Saldo de cargos cuya fecha de vencimiento es anterior al día local actual |
| Último pago | Máximo `paid_at` por cargo |
| Visitas de 30 días | Eventos `event_type=visit` entre ahora menos 30 días y ahora; NFC/QR se separan por `source` |
| Leads de 30 días | Leads por `created_at`; en el dashboard global incluye los corporativos sin Organization |
| Citas creadas | Altas por `created_at`, incluyendo citas luego canceladas; no es un conteo de asistencias |
| Citas futuras | Pendientes o confirmadas con `starts_at >= ahora` |
| Micrositios / menús / usuarios | Cantidad de registros asociados, incluidos inactivos |

Los meses, vencimientos de cargos y seguimientos usan `config('acerca.timezone')`, actualmente Ciudad de México. Los instantes se comparan en UTC. Un cargo que vence hoy aún no se considera vencido.

SQL agrega columnas monetarias decimal. Los resultados se normalizan a dos decimales y centavos para presentación; el servicio de pagos conserva cálculos y guardas existentes en centavos. Registrar un pago no renueva un contrato ni mueve dinero real.

### Tendencias por cliente

Se comparan `[ahora - 30 días, ahora]` y `[ahora - 60 días, ahora - 30 días)`, sin solapamiento. Para visitas, leads y altas de citas:

`variación = (actual - anterior) / anterior × 100`, redondeada a un decimal.

Si el periodo anterior tiene cero registros se muestra **Sin datos suficientes**. Se muestran también ambos conteos. No se calcula utilidad, impuestos ni un score comercial.

## Actividad e inactividad

`last_activity_at` es el máximo instante registrado en:

- `analytics_events.created_at`, sólo visitas.
- `appointments`, `leads`, `smart_links`, `microsites`, `menus`, `services`, `staff_members`, `working_hours` y `schedule_blocks`: `updated_at`.
- Enlaces del micrositio, categorías y productos: `updated_at`, resolviendo Organization por su padre.

Se excluyen fechas futuras, notas internas, seguimientos, cambios de plan, cargos/pagos, edición de Organization y tokens. No existe un historial de logins fiable: no se interpreta `welcome_seen_at` ni una sesión como último login.

**Es actividad del negocio, no necesariamente una sesión del cliente.** Puede provenir de una visita pública, un seeder o una edición del equipo interno. Los registros eliminados dejan de contribuir. Este límite aparece en la interfaz.

Configuración central: `config/acerca.php`, `inactive_client_days = 30`.

- Con actividad: inactivo cuando la última es igual o anterior a hace 30 días.
- Sin actividad registrada: inactivo cuando la organización tiene al menos 30 días de creada.
- Una cuenta recién creada sin uso no se clasifica inmediatamente como inactiva.
- La alerta nunca suspende, cancela ni modifica al cliente.

## Salud operativa

Precedencia determinista, sin puntuación:

1. **Suspendido**: contrato efectivo suspendido.
2. **Vencido / terminado**: contrato efectivo expirado o cancelado.
3. **Sin actividad**: cumple el umbral anterior.
4. **Requiere atención**: negocio deshabilitado, contrato distinto de active/trial, saldo, activación pendiente, vencimiento en 7 días, seguimiento para hoy/atrasado o configuración parcial.
5. **Saludable**: no cumple ninguno de los anteriores.

Configuración parcial significa que falta al menos un Smart Link, micrositio, menú, servicio o profesional. Es una orientación comercial: los módulos siguen siendo opcionales. La interfaz explica los motivos, y la salud no participa en policies ni cambia los permisos comerciales.

Los estados efectivos conservan exactamente la precedencia de `SubscriptionStatusService`, incluidos inicio futuro, trial vencido y cancelación con fin futuro. Hay un test de equivalencia entre el cálculo SQL y el servicio de acceso.

## Clientes, vencimientos y filtros

`/admin/clients` pagina 20 registros. Permite buscar negocio/contacto/email/teléfono y filtrar por estado, saldo vencido/pendiente, actividad, vencimiento en 7/15/30 días y seguimiento para hoy/atrasado.

Orden: nombre, vencimiento, saldo descendente, próxima acción, actividad más reciente o estado. Los nulos quedan al final. Se conserva el query string al paginar.

Vencimiento operativo: fecha más temprana entre renovación y fin, para contratos efectivos active/trial/past_due. El rango incluye ahora y su límite superior. Un contrato ya vencido se consulta en su filtro de estado, no se desplaza artificialmente al futuro.

Cada tarjeta muestra plan, importe, vencimiento, saldo, contacto, salud, motivos, actividad y próxima acción.

## Cobranza

`/admin/billing` separa cargos y pagos, con paginadores independientes de 20 y filtros conservados.

- **Pendiente**: saldo, sin abonos y aún no vencido.
- **Parcial**: saldo con abonos; el filtro incluye también parciales vencidos.
- **Vencido**: saldo con fecha pasada. El badge tiene precedencia sobre Parcial.
- **Pagado**: saldo cero en un cargo no cancelado.
- **Cancelado**: obligación cancelada, saldo cero.

Se muestran importe, abonado, saldo, vencimiento, estado y último pago. Por ejemplo: cargo $1,000.00, abonado $600.00, pendiente $400.00.

Filtros de organización y fechas afectan ambos listados: cargos por `due_date`, pagos por `paid_at`. Estado/saldo afectan sólo cargos. Los indicadores superiores son globales y lo dicen explícitamente. Las restricciones de sobrepago, idempotencia y bloqueo de Organization continúan vigentes.

## Notas, seguimientos e historial

- Notas: nuevas entradas inmutables desde la UI, texto de hasta 5,000 caracteres, autor y fecha del servidor. La nota histórica de Organization sigue editable desde su formulario interno; no se le asigna un autor ficticio.
- Seguimientos: fecha local, texto de hasta 2,000 caracteres, autor, completado por y fecha de cierre. Se crean desde cliente y se consultan también en `/admin/followups`.
- Cerrar un seguimiento es idempotente; no reemplaza autor/fecha de un cierre anterior. El ID debe pertenecer al cliente de la ruta.
- No hay tareas recurrentes, asignación de equipos, reapertura ni avisos externos.
- En el detalle se paginan notas, seguimientos, contratos, cargos y pagos de diez en diez; historial de veinte en veinte.

El historial combina datos existentes: creación del negocio, invitación **generada**, activación usada, usuario añadido, suscripción registrada, cargo, pago, actualización más reciente de cada cita y lead recibido. No afirma que una invitación se haya enviado.

`subscription_state_changes` almacena sólo transiciones explícitas de `status` efectuadas mediante `BillingService`, dentro de la misma transacción. Repetir el mismo estado no duplica eventos. No se crean eventos para expiración derivada del reloj, cambios de fechas ni actualizaciones SQL directas. Es historial operativo, no un audit log completo.

## Búsqueda global

`/admin/search?q=...`, sólo super_admin. Busca desde dos caracteres, máximo 120, usando parámetros SQL:

- Organization: nombre, slug, contacto, email y teléfono.
- Smart Link: código y nombre.
- Lead: nombre, negocio, correo y teléfono.
- Cita: nombre, correo y teléfono del cliente.

Una UNION pagina veinte resultados sin cargar todas las coincidencias. No busca en notas, contraseñas, tokens ni datos secretos. Los enlaces llevan a los recursos administrativos existentes. `%` y `_` conservan el significado de comodines SQL; no permiten inyectar SQL. No hay motor externo ni relevancia avanzada.

## Activaciones

`/admin/activations` lista todas las creadas o filtra no usadas, vigentes por fecha, expiradas, usadas y revocadas; muestra creación, expiración, uso, usuario y negocio. Nunca muestra el hash.

La vigencia temporal no sustituye las guardas de usuario, membresía y negocio activos. Para copiar, generar un nuevo enlace y usar el aviso que aparece una sola vez. Se reutiliza el endpoint seguro de onboarding, limitado por tasa. Si se pierde incluso un enlace vigente, debe regenerarse: los hashes no son recuperables y no se añadió una copia reversible permanente.

## Seguridad y rendimiento

- Todas las rutas nuevas requieren `auth`, contexto de organización y gate `internal` en `AuthorizeAdmin`. Clientes admin/editor/viewer reciben 403; bindings de recursos ajenos pueden responder 404 antes de la autorización.
- Las vistas de métricas, notas, historial y seguimientos sólo se consultan en la rama interna del controlador. Blade usa escapado `{{ }}`.
- Organización proviene del binding; autor y completado por de la sesión. Los IDs sensibles enviados como campos se rechazan. El cierre consulta `$organization->followups()` para impedir IDOR incluso entre clientes accesibles al equipo interno.
- Los nuevos modelos usan `BelongsToTenant` como defensa adicional. Consultas globales con Query Builder se limitan a endpoints internos; el timeline además filtra cada fuente por Organization.
- `withCount`, sumas agrupadas, máximo de fechas y eager loading evitan consultas por tarjeta. Cobranza no hidrata todos los pagos de cada cargo. Historial y búsquedas se paginan en SQL.
- Índices nuevos en analítica y leads por Organization/fecha; notas/seguimientos/cambios de estado tienen índices propios. No se agregó caché ni almacenamiento duplicado de métricas.
- Se probó que crecer de dos a siete clientes no agrega consultas por fila. Esto no es una prueba de carga de 500 clientes o millones de eventos; conviene medir con volumen real antes de optimizar más.

## Migración y demo

Nueva migración: `2026_09_19_000003_create_operations_tables.php`. Crea notas, seguimientos y cambios de estado, más los índices descritos. No cambia migraciones históricas ni contraseñas.

```bash
php artisan migrate
```

Ya aplicada sobre PostgreSQL local, batch 9. En otra instalación ejecutar el comando anterior. El rollback de esta migración elimina sus tres tablas y los índices nuevos; conservar respaldo si ya hay notas o seguimientos útiles.

No se necesita nuevo seeder. Se conservan Barbería activa y Café vencido:

```bash
php artisan db:seed --class=ClientOnboardingDemoSeeder
```

Sólo local/testing. Se verificó repetición en PostgreSQL sin duplicar usuarios, membresías, planes, contratos, cargos, pagos, agenda o activaciones. Los hashes de **todos** los usuarios y tokens permanecieron idénticos. No se ejecutó `AdminUserSeeder`, que sí redefine la contraseña configurada.

## Rutas nuevas

| Método | Ruta | Uso |
| --- | --- | --- |
| GET | `/admin/search` | Búsqueda global |
| GET | `/admin/followups` | Seguimientos y filtros |
| GET | `/admin/activations` | Invitaciones y estados |
| POST | `/admin/organizations/{organization}/notes` | Nota interna |
| POST | `/admin/organizations/{organization}/followups` | Programar seguimiento |
| PATCH | `/admin/organizations/{organization}/followups/{followup}/complete` | Completar seguimiento |

Se mejoran `/admin/dashboard`, `/admin/clients`, `/admin/billing` y `/admin/organizations/{organization}`. La generación de activaciones reutiliza la ruta existente.

## Prueba manual

Las rutas son relativas a `APP_URL`. En esta instalación: `http://localhost/acerca/site/public`.

1. Entrar por `/login` con el administrador interno existente. Abrir `/admin/dashboard` y seguir las alertas.
2. En `/admin/clients`, combinar estado, saldo y actividad; probar ventanas 7/15/30 días, orden y paginación.
3. Abrir Café Acerca: debe mostrar vencimiento y saldo pendiente. En Barbería se conservan plan activo y cargo liquidado.
4. Crear una nota y un seguimiento para hoy desde el detalle. Comprobar autor, fecha y aparición en dashboard/listado. Marcar completado y verificar que desaparece de pendientes.
5. En un cliente de prueba crear cargo $1,000, registrar abono $600 y revisar $400 pendiente en cobranza. Registrar los $400 restantes; debe quedar pagado sin renovar el plan.
6. Buscar contacto/email/teléfono, un código Smart Link, un lead y un nombre de cita. Abrir cada resultado.
7. Consultar Activaciones. Generar enlace de una cuenta pendiente, copiarlo y comprobar que el anterior queda inválido. Abrir el enlace en una sesión de invitado.
8. Cambiar estado de suscripción desde el detalle y comprobar la entrada del historial. Un guardado sin cambio de estado no añade una transición.
9. Entrar como cliente/editor/viewer: no aparecen funciones internas. Intentar sus URLs directamente debe bloquearse; contenido y agenda siguen respetando sus permisos.
10. Revisar a 390 px: cards, filtros, importes, notas, seguimientos y navegación inferior interna.

## Validación

| Comprobación | Resultado |
| --- | --- |
| Suite completa | 173 tests, 1,473 aserciones |
| Tests nuevos de operaciones | 18; mantienen todos los escenarios anteriores |
| Concurrencia PostgreSQL Agenda | 1 test, 10 aserciones; dos procesos, una reserva aceptada y una rechazada |
| Total | 174 tests, 1,483 aserciones |
| Vistas con PostgreSQL local | Dashboard, clientes, cobranza, detalle, seguimientos, activaciones y búsqueda: HTTP 200 |
| Seeder repetido | Conteos, hashes de contraseñas y tokens idénticos |
| Laravel Pint (`--dirty` y `--dirty --test`) | Aprobado |
| `git diff --check` | Sin errores |
| Secretos y entorno | `.env` ignorado y no versionado; sin credenciales reales nuevas ni patrones de claves privadas/API detectados en los archivos revisados |

La suite estándar usa SQLite en memoria. La prueba de Agenda crea y elimina exclusivamente un esquema PostgreSQL aislado; no vacía las tablas de desarrollo. La validación visual usó respuestas Blade reales renderizadas por Laravel/PostgreSQL en previews locales, en escritorio y 390 px; las mutaciones se verificaron con feature tests. Las notas/seguimientos usados para visualizarse se revirtieron dentro de una transacción.

```bash
php artisan test --compact
php vendor/bin/phpunit -c phpunit.agenda-postgres.xml
php vendor/bin/pint --dirty
php vendor/bin/pint --dirty --test
git diff --check
```

## Limitaciones y siguiente fase

- No hay automatización externa, WhatsApp, IA, pasarelas ni contabilidad.
- La salud es una regla operativa orientativa; debe afinarse con uso real, especialmente negocios que no necesitan todos los módulos.
- No existe historial completo de logins, entrega de invitaciones o cada edición de recursos.
- Búsqueda SQL simple, sin ranking, corrección de acentos ni índice textual especializado.
- Recomendada una prueba operativa con clientes reales y medición de consultas con volumen representativo. Revisar políticas de retención de notas/activaciones y recuperación de cuentas antes de ampliar accesos. No se implementa esa siguiente fase en esta entrega.

## Archivos de esta entrega

Inventario completo al cierre, a continuación.

Total: 23 archivos nuevos y 19 modificados.

### Creados

- [app/Http/Controllers/Admin/GlobalSearchController.php](../app/Http/Controllers/Admin/GlobalSearchController.php)
- [app/Http/Controllers/Admin/OperationsController.php](../app/Http/Controllers/Admin/OperationsController.php)
- [app/Models/OrganizationFollowup.php](../app/Models/OrganizationFollowup.php)
- [app/Models/OrganizationNote.php](../app/Models/OrganizationNote.php)
- [app/Models/SubscriptionStateChange.php](../app/Models/SubscriptionStateChange.php)
- [app/Services/ChargeSummaryQuery.php](../app/Services/ChargeSummaryQuery.php)
- [app/Services/ClientOperationsQuery.php](../app/Services/ClientOperationsQuery.php)
- [app/Services/ClientTimelineService.php](../app/Services/ClientTimelineService.php)
- [app/Services/OperationsMetricsService.php](../app/Services/OperationsMetricsService.php)
- [database/migrations/2026_09_19_000003_create_operations_tables.php](../database/migrations/2026_09_19_000003_create_operations_tables.php)
- [docs/CLIENT_ONBOARDING_V1.md](../docs/CLIENT_ONBOARDING_V1.md)
- [docs/OPERATIONS_V1.md](../docs/OPERATIONS_V1.md)
- [public/assets/admin/operations.css](../public/assets/admin/operations.css)
- [resources/views/admin/operations/activations.blade.php](../resources/views/admin/operations/activations.blade.php)
- [resources/views/admin/operations/client-history.blade.php](../resources/views/admin/operations/client-history.blade.php)
- [resources/views/admin/operations/client-summary.blade.php](../resources/views/admin/operations/client-summary.blade.php)
- [resources/views/admin/operations/dashboard.blade.php](../resources/views/admin/operations/dashboard.blade.php)
- [resources/views/admin/operations/followup-row.blade.php](../resources/views/admin/operations/followup-row.blade.php)
- [resources/views/admin/operations/followups.blade.php](../resources/views/admin/operations/followups.blade.php)
- [resources/views/admin/operations/search.blade.php](../resources/views/admin/operations/search.blade.php)
- [resources/views/components/admin/charge-status.blade.php](../resources/views/components/admin/charge-status.blade.php)
- [resources/views/components/admin/health.blade.php](../resources/views/components/admin/health.blade.php)
- [tests/Feature/OperationsTest.php](../tests/Feature/OperationsTest.php)

### Modificados

- [app/Http/Controllers/Admin/BillingController.php](../app/Http/Controllers/Admin/BillingController.php)
- [app/Http/Controllers/Admin/ClientController.php](../app/Http/Controllers/Admin/ClientController.php)
- [app/Http/Controllers/Admin/DashboardController.php](../app/Http/Controllers/Admin/DashboardController.php)
- [app/Http/Controllers/Admin/OrganizationController.php](../app/Http/Controllers/Admin/OrganizationController.php)
- [app/Http/Middleware/AuthorizeAdmin.php](../app/Http/Middleware/AuthorizeAdmin.php)
- [app/Models/Charge.php](../app/Models/Charge.php)
- [app/Models/Organization.php](../app/Models/Organization.php)
- [app/Services/BillingService.php](../app/Services/BillingService.php)
- [app/Services/BillingSummaryService.php](../app/Services/BillingSummaryService.php)
- [config/acerca.php](../config/acerca.php)
- [docs/SAAS_CORE_V1.md](../docs/SAAS_CORE_V1.md)
- [resources/views/admin/organizations/show.blade.php](../resources/views/admin/organizations/show.blade.php)
- [resources/views/admin/saas/billing.blade.php](../resources/views/admin/saas/billing.blade.php)
- [resources/views/admin/saas/charge.blade.php](../resources/views/admin/saas/charge.blade.php)
- [resources/views/admin/saas/clients.blade.php](../resources/views/admin/saas/clients.blade.php)
- [resources/views/admin/saas/organization-sections.blade.php](../resources/views/admin/saas/organization-sections.blade.php)
- [resources/views/components/admin/icon.blade.php](../resources/views/components/admin/icon.blade.php)
- [resources/views/layouts/admin.blade.php](../resources/views/layouts/admin.blade.php)
- [routes/web.php](../routes/web.php)
