# Preferencia de contratación sin deuda durante prueba

Implementación experimental sin publicación. La migración aditiva se aplicó exclusivamente en acerca_loyalty_dev (51 migraciones); se comprobó que los valores previos de organizaciones, contratos, soluciones contratadas, cargos, pagos, operaciones y notas permanecen iguales.

- Evaluar (`trial_offer_plan_id`) es independiente de elegir contrato futuro (`trial_subscription_id`).
- Seleccionar/sustituir preferencia no crea cargos ni checkout. Sólo preferencias sin pagos, órdenes pendientes, periodos o evidencia de proveedor pueden sustituirse.
- GET `/admin/my-subscription/trial-order` presenta snapshot anterior y condiciones actuales. POST de la misma ruta exige administrador de organización, CSRF y confirmación; nunca se ejecuta por scheduler.
- Revisión cifrada, ligada a organización/selección, válida 20 minutos y ligada al estado de las órdenes, para rechazar revisiones anteriores a una cancelación. Un cambio posterior en precio/condiciones exige volver a revisar. El POST sólo emite desde el instante exacto del fin de prueba.
- Si cambian condiciones, un nuevo snapshot se materializa en contrato futuro no vigente, conservando anterior y sus cargos; si coinciden, se conserva el contrato provisional existente. Pago válido, no creación de orden, activa cobertura mediante mecanismos existentes.
- Cargo cancelado nunca se reabre; ausencia de pagos/proveedor permite nueva orden explícita tras vencimiento. Toda evidencia de proveedor bloquea recuperación automática hasta conciliación/atención.
- Órdenes legacy pendientes o pagadas no se cancelan ni recotizan automáticamente.
- Migración aditiva `2026_10_27_000001_add_trial_order_key_to_charges.php`: clave nullable única para reintentos de la misma revisión. Filas anteriores conservan NULL.
- Bloqueo organizacional común serializa selección, orden, pago y cancelación. Índice existente conserva una conversión no cancelada por prueba; clave nueva conserva idempotencia aun cuando se sustituye snapshot.
- Marcador local: #B45309 🧾. No se implementaron planes fijados.

Pruebas nuevas: `phpunit.trial-intention.xml`, PostgreSQL real en esquemas aleatorios de acerca_loyalty_dev. Regresiones históricas: `tests/Support/run-trial-regressions.php`, esquema propio validado antes de cualquier RefreshDatabase. Fixtures históricas de cargos son exclusivamente de tests; no representan selección nueva.

El inicio de checkout de conversiones se bloquea antes del fin de la prueba, también en el servicio de orquestación y antes de llamadas a Mercado Pago. La conciliación de operaciones históricas ya iniciadas no se interrumpe.

## Validación final local

- Política nueva: 20 pruebas, 213 aserciones (19/205 y comprobación adicional de checkout 1/8).
- Regresiones Billing, onboarding y capacidades: 134 pruebas, 1,019 aserciones.
- Solicitudes públicas de Fidelización: 32 pruebas, 409 aserciones.
- Total: 186 pruebas PostgreSQL, 1,641 aserciones, en esquemas aislados de acerca_loyalty_dev. Mercado Pago simulado, sin pagos ni llamadas reales.
- Concurrencia real mediante procesos PostgreSQL: emisión repetida obtiene una sola orden; preferencias competidoras rechazan la revisión obsoleta; cambios de capacidad confirmados mientras otro proceso espera el bloqueo se respetan.
- JavaScript: loyalty-inbox-ui.test.cjs, loyalty-sound-ui.test.cjs y loyalty-presentation-test.cjs aprobados.
- Sintaxis PHP de todos los archivos pendientes y git diff --check aprobados.
- Vista Laravel renderizada con datos ficticios en Edge: 320, 360 y 390 px sin desbordamiento horizontal. Evidencia aislada; no representa pago real ni prueba con teléfonos físicos.
- Las suites históricas que exigen acerca_test no se ejecutaron en esa base; sus expectativas de cargos se actualizaron y la concurrencia se cubrió en el entorno experimental autorizado.

## Límites y revisión pendiente

- La migración debe incluirse en una publicación posterior autorizada; no se ejecutó en servidores.
- Las órdenes históricas pendientes no se cancelan. El checkout de una conversión sin pago se bloquea mientras la prueba siga vigente; la conciliación histórica continúa disponible.
- La recuperación con evidencia previa del proveedor permanece conservadora: requiere conciliación o asistencia antes de una nueva emisión.
- No se implementaron planes fijados, cobro automático al vencer ni cambios de precios.
- No se realizaron commits, push, despliegues ni modificaciones de master. Marcador experimental #B45309 🧾.

## Archivos pendientes de revisión

- `app/Services/TrialFirstOrder.php`
- `database/migrations/2026_10_27_000001_add_trial_order_key_to_charges.php`
- `docs/TRIAL_INTENTION_BILLING.md`
- `phpunit.trial-intention.xml`
- `phpunit.trial-regression.xml`
- `resources/views/admin/saas/trial-order.blade.php`
- `tests/Fixtures/HistoricalTrialChargeFixture.php`
- `tests/Postgres/TrialIntentionTest.php`
- `tests/Support/run-trial-regressions.php`
- `tests/Support/trial-intention-worker.php`
- `app/Billing/BillingOperations.php`
- `app/Billing/ClientCheckoutEligibility.php`
- `app/Http/Controllers/Admin/ClientCheckoutController.php`
- `app/Http/Controllers/Admin/OrganizationContextController.php`
- `app/Http/Controllers/Admin/SubscriptionController.php`
- `app/Http/Middleware/AuthorizeAdmin.php`
- `app/Services/FreeTrial.php`
- `config/acerca.php`
- `resources/views/admin/saas/client-subscription.blade.php`
- `resources/views/admin/saas/subscription.blade.php`
- `routes/web.php`
- `tests/BillingPostgres/TrialOfferCapacityTest.php`
- `tests/BillingPostgres/TrialSelectionConcurrencyTest.php`
- `tests/Feature/ClientTrialOnboardingTest.php`
- `tests/Feature/FreeTrialTest.php`
- `tests/Feature/PendingCheckoutReconciliationTest.php`
- `tests/Feature/TrialOfferTest.php`
- `tests/Postgres/FreeTrialConcurrencyTest.php`
- `tests/TestCase.php`

## Auditoría final antes de commit

Correcciones de esta revisión:

1. El servicio recurrente BillingOperations::start no excluía expresamente las conversiones de prueba y verificaba la cuenta remota antes de revisar el contrato. Ahora rechaza la prueba vigente como contratación efectiva, incluso vencida, antes de contactar al proveedor y nuevamente bajo el bloqueo organizacional. Debe utilizarse la primera orden explícita y checkout individual. La conciliación de operaciones históricas permanece intacta.
2. El formulario comercial asistido conservaba el texto de asignación inmediata. Ahora aclara que guarda una preferencia, sin deuda ni activación y sin modificar fechas/estado de la prueba.
3. Dos expectativas antiguas de regresión ampliada se corrigieron: botón de sincronización retirado del catálogo actual y comparación de JSONB dependiente del orden de claves. No eran fallos de la nueva política. Se conservan los 29 archivos originales y se agregan exclusivamente esos dos archivos de pruebas (31 pendientes).

Se revisaron Mi plan, selección asistida por BillingService::subscribe, cargos contractuales genéricos, checkout individual, recurrencia antigua, conciliación de webhooks y scheduler. Los cargos manuales independientes no representan contratación del plan futuro y conservan sus permisos internos existentes. El scheduler concilia operaciones existentes y envía avisos; no emite primeras órdenes.

Pruebas adicionales con procesos PostgreSQL: una orden esperando el bloqueo rechaza una preferencia sustituida; el reintento tras cancelación devuelve el cargo cancelado sin reabrirlo ni duplicarlo. CSRF se probó fuera del bypass de testing. La clave permite varios NULL históricos y rechaza duplicados no nulos (SQLSTATE 23505).

PostgreSQL local efectivo: 18.6. La migración utiliza varchar nullable e índice UNIQUE compatibles con PostgreSQL 14; no se ejecutó una instancia 14 ni se accedió a servidores. No se ejecutaron migraciones adicionales durante esta auditoría.

Riesgos conservados: evidencia previa del proveedor requiere conciliación/atención; no se cancelan automáticamente órdenes históricas pendientes ni se pierden pagos históricos confirmados. La publicación y migración futura requieren autorización separada. No hubo pagos reales ni llamadas reales a Mercado Pago.

Archivos adicionales de pruebas:
- `tests/Feature/MercadoPagoTest.php`
- `tests/Feature/CommercialCatalogMercadoPagoTest.php`

### Resultado definitivo de la auditoría

- Nueva política: **24 pruebas / 257 aserciones**.
- Regresiones Billing, onboarding, capacidades y Mercado Pago simulado: **230 pruebas / 1,853 aserciones**. Repetición completa aprobada después de corregir las dos expectativas históricas.
- Fidelización: **32 pruebas / 409 aserciones**.
- Total final, sin contar repeticiones: **286 pruebas PostgreSQL / 2,519 aserciones**.
- JavaScript de bandeja, sonido y presentación/compartición aprobado; sintaxis PHP y git diff --check aprobados.
- Las suites antiguas ligadas a acerca_test no se ejecutaron allí. La concurrencia requerida se ejercitó en los esquemas experimentales mediante procesos reales.
- No hay cambios preparados en el índice ni commits. Rama feature/loyalty-self-service y master conservan d54a39f085e57aaf13672c836b9803a390a6f6ba; master limpio. Los 31 archivos quedan listos para revisión y autorización de commit.
