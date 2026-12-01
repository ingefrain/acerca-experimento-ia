# Commercial Catalog V1

> Referencia histórica de V1. El flujo de revisión de contratos y la selección manual de onboarding fueron reemplazados por la normalización descrita en COMMERCIAL_NORMALIZATION_PRE_MVP.md.

Implementación local para revisión. Sin enforcement, tracking, cobros por excedentes ni inferencia contractual desde onboarding.

## A. Migraciones creadas

`database/migrations/2026_09_25_000001_create_commercial_catalog.php`

- Crea `commercial_solutions`, `plan_solutions` y `subscription_solutions`.
- Añade a `subscriptions` fecha de confirmación, usuario confirmante y zona horaria.
- JSONB en PostgreSQL y representación JSON compatible con SQLite; objeto vacío persistido como `{}`.
- Combinaciones plan/solución y suscripción/solución únicas.
- Borrado de un usuario confirmante pone su FK en null y conserva fecha y condiciones.
- Las referencias contractuales restringen el borrado de soluciones y suscripciones. El borrado de un plan elimina sus inclusiones; las restricciones previas de suscripciones siguen protegiendo los planes utilizados.
- En SQLite se preservan los índices de suscripciones, incluidos los predicados parciales y expresiones COALESCE, al reconstruir la tabla para añadir o retirar la FK.

## B. Modelos y relaciones

Nuevos modelos `CommercialSolution`, `PlanSolution`, `SubscriptionSolution`. `Plan::solutions()` y `Subscription::solutions()` devuelven sus filas comerciales; cada fila relaciona su solución y su padre. `Subscription::commercialTermsConfirmedBy()` identifica al confirmante.

Los límites usan cast de objeto para conservar mapas vacíos; versión entera, estado booleano y confirmación como fecha inmutable. Los identificadores de los padres y los campos de confirmación no se reciben por mass assignment público. Los controladores admiten sólo campos validados.

## C. Registro de métricas

`app/Services/CommercialSolutionMetrics.php`, esquema versión 1:

| Solución | Métrica | Etiqueta | Tipo | Periodo |
|---|---|---|---|---|
| menu | branch_count | Sucursales | capacity | No aplica |
| menu | menu_views_monthly | Vistas mensuales | usage | monthly |
| appointments | staff_count | Profesionales | capacity | No aplica |

Las soluciones sin métricas registradas pueden incluirse con `{}`. No se implementaron contadores.

## D. Validación de límites

El validador de dominio acepta exclusivamente claves registradas para el slug, con enteros positivos o null. Rechaza strings numéricos, booleanos, ceros, negativos, decimales, claves ajenas y estructuras anidadas. También se valida al guardar las filas Eloquent.

El formulario no permite editar JSON: envía controles `mode` y `value`. Únicamente ese control HTML de entero positivo se convierte a int antes de la validación de dominio. Esta conversión explícita de frontera no permite strings dentro de un objeto `limits` arbitrario.

- Sin fila: solución no incluida.
- `{}`: incluida sin condiciones explícitas.
- Clave ausente: no definida; nunca implica ilimitado.
- Valor null: Sin límite, explícitamente.

## E. Catálogo administrativo

Configuración → Soluciones (`/admin/commercial-solutions`), sólo usuarios internos super_admin autorizados. Crear y editar nombre, descripción, capa y estado. Sin precios. Los slugs son permanentes desde la creación, protegiendo también operaciones pendientes y soluciones retiradas de una oferta.

Se revisaron los identificadores de onboarding: `reviews`, `microsite`, `menu`, `appointments`, `website`. Se conservan sus convenciones; no se insertó ningún catálogo automáticamente ni se ejecutó seeder.

Desactivar evita añadir una solución a nuevas ofertas, pero no revoca inclusiones ya existentes ni contratos.

## F. Planes → soluciones

Sección independiente entre los datos del plan y Mercado Pago. Controles generados por registro, con No definido / Límite contractual / Sin límite. Guardado transaccional y bloqueo del plan, compartido con la captura de nuevas contrataciones.

Aviso visible: “Estos cambios aplicarán a nuevas contrataciones. Los contratos existentes conservarán sus condiciones.” No se modificaron precios ni el formulario de sincronización remota.

## G. Copia contractual

`BillingService::subscribe()` crea la suscripción y copia nombre, solución, versión y límites dentro de la misma transacción. Un fallo revierte también el cambio de suscripción vigente. Zona horaria desde `config('acerca.timezone')`.

Las ofertas antiguas sin inclusiones no demuestran condiciones revisadas: una contratación desde ellas conserva estado pendiente de revisión. No se interpreta un catálogo vacío como prueba de que el cliente contrató cero soluciones. Una revisión explícita sí puede confirmar una selección vacía.

## H. Cliente → soluciones contratadas

En Cliente → Suscripción se muestran los nombres y límites copiados, la fecha, confirmante y zona horaria. Los contratos sin confirmar muestran “Condiciones comerciales pendientes de revisión”. La selección de onboarding se etiqueta como “Configuración / onboarding” en el resumen del cliente para distinguir ambos conceptos.

## I. Proceso para contratos existentes

Desde la suscripción pendiente: seleccionar soluciones y límites → Revisar condiciones → marcar confirmación expresa → Confirmar condiciones comerciales.

La selección revisada queda en sesión del servidor, vinculada a suscripción y usuario, con token y caducidad de 30 minutos. El POST final no acepta una nueva selección: aplica exactamente el borrador revisado. La consulta está acotada a la organización de la ruta y la confirmación se serializa en transacción. Un reenvío no sobrescribe condiciones confirmadas. Volver a seleccionar conserva el borrador. Los contratos ya confirmados no tienen edición en V1; una modificación contractual posterior requiere un flujo explícito de enmiendas.

## J. Mercado Pago

Dos puntos de integración exclusivamente locales:

1. `BillingOperations::start()` almacena `commercial_snapshot` en `billing_operations.request_data`, antes de la llamada remota. El reintento reutiliza la misma operación y copia.
2. `MercadoPagoEventProcessor::activate()` aplica esa copia dentro de la transacción existente de activación. No vuelve a leer las inclusiones actuales del plan.

El payload remoto permanece igual. No se envían soluciones ni límites. Las operaciones anteriores sin snapshot siguen pendientes de revisión contractual; no se inventan condiciones durante el webhook. Las pruebas usaron HTTP simulado, sin solicitudes reales a Mercado Pago.

## K. Tests

Resultados finales:

| Ejecución | Ejecutados | Exitosos | Fallidos | Aserciones |
|---|---:|---:|---:|---:|
| Suite completa PHPUnit, SQLite en memoria | 365 | 365 | 0 | 3277 |
| Concurrencia Billing PostgreSQL | 1 | 1 | 0 | 26 |
| Total sin duplicar tests | 366 | 366 | 0 | 3303 |
| Revalidación adicional AdminNavigationTest tras ajuste de etiqueta/CSS | 8 | 8 | 0 | 191 |

La suite completa incluye 27 casos nuevos de catálogo y snapshot automático. Cobertura: CRUD, capas/slugs, permisos, tipos estrictos, `{}` y null, varias soluciones y planes, unicidad, copia manual, inmutabilidad frente a cambios, rollback, revisión/confirmación, caducidad, autor, no inferencia desde onboarding, aislamiento y conservación de índices en up/down.

La prueba PostgreSQL usa dos procesos reales contendiendo por el mismo cliente y comprueba una sola copia contractual con el límite original, aun cuando el plan ya cambió. También verifica las restricciones financieras y rollback/reaplicación de la migración en su esquema aislado.

Comandos:

```powershell
# Con APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory: y DB_URL vacío:
C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit
C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --filter AdminNavigationTest
# Con conexión local verificada, DB_CONNECTION=pgsql y DB_DATABASE=acerca_dev:
C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --configuration phpunit.billing-postgres.xml
```

Las vistas compiladas de tests se dirigen a `%TEMP%/acerca-commercial-catalog-tests`. También se revisaron formularios renderizados con datos ficticios aislados, en escritorio, tablet y móvil; sin desbordamiento horizontal. Las vistas estáticas temporales se retiraron. La comprobación visual no escribió contratos ni simuló una sesión real sobre la base normal.

## L. Base de datos

Migraciones ejecutadas exclusivamente en:

- SQLite `:memory:` de testing, incluyendo fixtures visuales.
- PostgreSQL local `127.0.0.1`, base `acerca_dev`, esquema temporal `billing_test_*` generado por la prueba y eliminado al terminar.
- PostgreSQL local `127.0.0.1`, base `acerca_dev`, esquema normal de desarrollo: sólo `2026_09_25_000001_create_commercial_catalog.php`, con entorno `local`, sin config cacheada y sin DB_URL alternativa, verificados antes de ejecutar.

Después de la migración local: cuatro suscripciones antes y después, cero condiciones confirmadas y cero soluciones creadas. No se hizo backfill ni se modificaron contratos. No se ejecutó `migrate:fresh` en desarrollo, ni seed general, ni migraciones remotas.

## M. Pendientes

- Enforcement de módulos y cuotas: deliberadamente desactivado.
- Tracking de consumo y contadores: no implementados.
- Notificaciones de soft limits: no implementadas.
- Billing por uso/excedentes: no implementado.
- Mercado Pago: se conserva la integración existente; no se validó contra cuentas remotas en esta tarea.
- Link de Pago: fuera de alcance.
- Enmiendas de contratos ya confirmados y transición de onboarding: fase posterior.

No hubo commit, push ni deploy. No se modificaron `.env`, APP_KEY, producción ni los servicios Agenda.

## Archivos de esta implementación

- Migración y esta documentación.
- `app/Models/{CommercialSolution,PlanSolution,SubscriptionSolution,Plan,Subscription}.php`.
- `app/Models/Concerns/ValidatesCommercialLimits.php`.
- `app/Services/{CommercialSolutionMetrics,CommercialTerms,BillingService}.php`.
- `app/Http/Controllers/Admin/{CommercialSolutionController,CommercialTermsController,PlanController}.php`.
- `app/Http/Middleware/AuthorizeAdmin.php` y `routes/web.php`.
- `app/Billing/{BillingOperations,MercadoPagoEventProcessor}.php`.
- `resources/views/admin/commercial/{catalog,solution-form,selection,snapshot,review,contract}.blade.php`.
- `resources/views/admin/saas/{plans,client-subscription}.blade.php`.
- `resources/views/admin/partials/navigation.blade.php`, `resources/views/admin/settings.blade.php`, `resources/views/admin/operations/client-overview.blade.php`.
- `public/assets/admin/commercial.css`.
- `tests/Feature/{CommercialCatalogTest,CommercialCatalogMercadoPagoTest}.php` y `tests/BillingPostgres/BillingConcurrencyTest.php`.

Se conservaron los cambios previos del workspace correspondientes a Agenda, dashboard, notificaciones y presentación de planes.
