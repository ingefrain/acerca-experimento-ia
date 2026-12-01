# Normalización pre-MVP local — entrega antes de limpieza

Fecha: 26 de septiembre de 2026. Alcance exclusivamente local. Esta entrega reemplaza el flujo de regularización descrito en Commercial Catalog V1.

## A. Legacy eliminado

- Retiradas las acciones edit/review/confirm de CommercialTermsController y sus tres rutas.
- Eliminada la vista de revisión, los borradores de sesión, tokens y caducidad del proceso.
- Retirado el selector manual de soluciones de onboarding y su endpoint.
- Eliminado el estado normal “Condiciones comerciales pendientes de revisión”. Los datos demo sin snapshot muestran un diagnóstico informativo, sin proceso de regularización.
- Conservados los modelos, validación, snapshots y campos de trazabilidad. La UI indica “Condiciones fijadas” y aclara que no significa aceptación del cliente.
- No se modificaron gateway, sincronización ni webhooks en esta tarea. La compatibilidad del snapshot automático permanece como estaba.

## B. Flujo de contratación nuevo

BillingService bloquea el plan dentro de la transacción, captura sus inclusiones y rechaza ofertas vacías antes de crear una suscripción o cambiar la vigente. Una oferta válida crea suscripción y snapshot en la misma transacción, incluyendo fecha, operador y usage_timezone desde la configuración existente.

El alta guiada utiliza este mismo servicio. Un error revierte todos los cambios. Los contratos mantienen nombres y límites aunque se modifiquen después el plan o catálogo.

## C. Catálogo inicial

El comando `commercial:initialize-local` valida entorno local, PostgreSQL, host de loopback, base acerca_dev y ausencia de URL de conexión alternativa. No usa un seeder general.

La inicialización es idempotente por slug: actualiza los seis registros aprobados a sus nombres, descripciones, capas y estado activo. No modifica planes ni contratos ni elimina otras soluciones. Ejecutada dos veces localmente, manteniendo seis registros con los mismos IDs.

| ID local | Nombre | Slug | Capa |
|---|---|---|---|
| 1 | Reseñas NFC | reviews | adquisicion |
| 2 | Smart Links | smart-links | adquisicion |
| 3 | Micrositio | microsite | adquisicion |
| 4 | Menú digital | menu | conversion |
| 5 | Agenda | appointments | conversion |
| 6 | Leads | leads | conversion |

CommercialCapabilities centraliza las capacidades conocidas, sus descripciones y enlaces administrativos. Las métricas siguen siendo únicamente branch_count, menu_views_monthly y staff_count. Las otras cuatro soluciones admiten inclusiones con `{}`.

## D. UX de Soluciones

Catálogo agrupado por capa, con explicación comercial, CTA “+ Nueva solución” y formularios de creación/edición cerrados. Selector “Función del sistema” que determina la clave en el servidor; una clave enviada artificialmente no reemplaza la capacidad seleccionada. Clave personalizada bajo opciones avanzadas. “Clave interna” es permanente después de crear. Crear una clave no genera funcionalidad técnica.

Se mantienen las cuatro capas del modelo y se explican todas; inicialmente hay registros sólo en Adquisición y Conversión. Revisión visual con fixtures aislados en escritorio y móvil, sin desbordamiento horizontal; los fixtures no permitían enviar formularios.

## E. Planes

Se conserva Datos del plan → Soluciones incluidas → Mercado Pago. Las ofertas incompletas pueden guardarse, muestran el aviso correspondiente y no pueden contratarse manualmente. No se definieron precios ni se añadieron inclusiones a los planes demo locales.

## F. Onboarding

Los requisitos y nombres proceden de subscription_solutions de la suscripción vigente, nunca del plan editable. Las verificaciones registran subscription_id, evitando reutilizarlas para otra contratación. El progreso y su finalización se evalúan con los requisitos vigentes.

- reviews: enlace de redirección activo, disponibilidad de NFC/QR y comprobaciones manuales específicas.
- smart-links: enlace activo y prueba explícita de destino/QR.
- microsite: micrositio activo, branding y enlaces activos.
- menu: menú, categorías y productos activos.
- appointments: comprobaciones existentes de Agenda.
- leads: rutas de listado/seguimiento disponibles y comprobación manual de acceso; no exige leads reales.
- Capacidad desconocida: comprobación específica pendiente; nunca usa Agenda como fallback.

Los listados cargan contratos y snapshots en conjunto; la regresión conserva un número de consultas independiente de la cantidad de filas. No se activó enforcement ni se cambiaron permisos de recursos.

## G. Migraciones

`2026_09_26_000001_remove_setup_modules_from_organizations.php` retira exclusivamente setup_modules. Los consumidores fueron adaptados antes. Permanecen reglas que rechazan ese parámetro en formularios de negocio; no leen ni escriben la columna retirada.

Aplicada en SQLite en memoria de testing, en esquema PostgreSQL temporal de la prueba de concurrencia y en PostgreSQL local 127.0.0.1 / acerca_dev. Antes de la ejecución local se verificaron entorno local, conexión, base, ausencia de DB_URL alternativa y ausencia de configuración cacheada.

La migración no elimina filas ni reinicializa datos comerciales. Su rollback recrea la columna nullable; no reconstruye la selección manual retirada. Se conservaron organizaciones, usuarios, membresías, recursos y las demás columnas de onboarding.

## H. Tests

| Ejecución final | Tests | Exitosos | Fallidos | Aserciones |
|---|---:|---:|---:|---:|
| Suite completa SQLite aislada | 371 | 371 | 0 | 3288 |
| Concurrencia Billing PostgreSQL aislada | 1 | 1 | 0 | 26 |
| Total sin repetir casos | 372 | 372 | 0 | 3314 |
| Revalidación dirigida posterior de normalización, onboarding y navegación | 24 | 24 | 0 | 325 |

Pruebas nuevas: idempotencia, seis registros exactos, restricciones del comando local, plan incompleto, snapshot al contratar, selector de capacidad, claves personalizadas, onboarding desde el contrato, Smart Links, Leads sin conversiones, capacidades desconocidas, separación de verificaciones por contrato y ausencia de rutas legacy.

Se mantienen pruebas de reviews, micrositio, menú, Agenda, transacciones, aislamiento e inmutabilidad. Los fixtures de pruebas y el seeder demo específico fueron adaptados a la regla de planes completos; ese seeder se ejecutó sólo por tests aislados, nunca sobre la base normal.

Pint y git diff --check realizados. No se enviaron correos ni solicitudes reales a Mercado Pago.

## I. Inventario comercial local actualizado

Consultas de inventario realizadas en una transacción READ ONLY en acerca_dev.

| Tabla / ID | Relaciones |
|---|---|
| payments 1 | organization 2 → subscription 1 → charge 1 |
| charges 1 | organization 2 → subscription 1 |
| charges 2 | organization 1 → subscription 2 |
| subscriptions 1 | organization 2 → plan 1 |
| subscriptions 2 | organization 1 → plan 2 |
| subscriptions 3 | organization 3 → plan 2 |
| subscriptions 4 | organization 4 → plan 2 |
| plans 1 | Pro / pro / importe demo 799.00 |
| plans 2 | Básico / basico / importe demo 399.00 |

Las cuatro suscripciones siguen siendo manuales, vigentes y sin condiciones fijadas. No fueron modificadas.

- commercial_solutions: 6.
- plan_solutions, subscription_solutions, subscription_state_changes: 0.
- billing_plan_versions, billing_operations, billing_events, failed_jobs: 0.
- organizations: 4; users: 9; organization_user: 7.

## J. Job notifications pendiente

Job ID 6, cola notifications, cero intentos, sin reserva. Clase AccountActivationInvitation, dentro de SendQueuedNotifications. El payload está cifrado; se inspeccionó localmente sin mostrar URL, token, correo ni secretos y sin ejecutar/despachar el job.

Su enlace corresponde a account_activations ID 3, organization_id 4, user_id 9. La activación ya fue utilizada el 24/09/2026; además su fecha de vencimiento es anterior a la revisión. No contiene referencias comerciales a planes, suscripciones, cargos o pagos. La notificación comprueba la validez de la activación antes de enviarse.

Propuesta: conservar el job 6 y la activación 3 fuera de la limpieza comercial. Es una invitación obsoleta de acceso, no un cobro ni una dependencia de los registros comerciales a retirar. No se ejecutó ni eliminó.

## K. PLAN DE LIMPIEZA LOCAL — NO EJECUTADO

Este plan requiere autorización explícita adicional. No hay script destructivo ejecutado ni programado.

1. Aprobar primero la matriz de reconstrucción: nuevas ofertas, inclusiones, límites, importes de prueba autorizados y asignación de cada organización. No se copiarán automáticamente los precios de Pro/Básico.
2. Volver a inventariar y comprobar los IDs/relaciones de esta entrega. Si existen registros o dependencias nuevos, detener la limpieza y presentar el cambio. Preparar respaldo local antes de borrar.
3. Dentro de una transacción controlada y por IDs exactos, eliminar en este orden:
   - payments: ID 1.
   - charges: IDs 1 y 2.
   - subscriptions: IDs 1, 2, 3 y 4.
   - plans: IDs 1 y 2.
4. Comprobar antes de cada paso las dependencias: payments referencia charges/subscriptions; charges referencia subscriptions; subscriptions referencia plans. Las tablas de snapshot, inclusiones, historial de estado y Mercado Pago están vacías actualmente. Si dejan de estarlo, no vaciarlas automáticamente.
5. Crear las nuevas ofertas e inclusiones de la matriz aprobada y asignar nuevas suscripciones mediante BillingService, obteniendo snapshots completos. No crear cargos ni pagos salvo que se soliciten como casos de prueba concretos.
6. Verificar snapshots, aislamiento, requisitos de onboarding y conservación de recursos antes de confirmar la transacción.

Conservar: las seis soluciones recién cargadas; organizaciones 1–4; todos los usuarios y membresías; activaciones y job 6; servicios, profesionales, horarios, citas, menús, micrositios, Smart Links, Leads, archivos y configuración. No resetear secuencias ni utilizar TRUNCATE/CASCADE o migrate:fresh.

No ejecutar la limpieza sin matriz de reconstrucción: dejaría temporalmente a las organizaciones sin plan y puede alterar su acceso por reglas comerciales ya existentes. No se activaron reglas de enforcement nuevas.

No se tocaron efra.biz, acerca.mx, Mercado Pago remoto, .env, APP_KEY, SMTP ni secretos. Sin commit, push o deploy.

## Archivos principales de esta fase

- app/Console/Commands/InitializeCommercialCatalog.php
- app/Services/CommercialCapabilities.php
- app/Services/CommercialCatalogInitializer.php
- app/Services/BillingService.php
- app/Services/CommercialTerms.php
- app/Services/OnboardingProgressService.php
- app/Services/ClientOperationsQuery.php
- app/Http/Controllers/Admin/CommercialSolutionController.php
- app/Http/Controllers/Admin/CommercialTermsController.php
- app/Http/Controllers/Admin/ClientSetupController.php
- app/Models/Organization.php
- routes/web.php
- resources/views/admin/commercial/catalog.blade.php
- resources/views/admin/commercial/solution-form.blade.php
- resources/views/admin/commercial/contract.blade.php
- resources/views/admin/commercial/review.blade.php (retirada)
- resources/views/admin/onboarding/wizard.blade.php
- resources/views/admin/operations/client-overview.blade.php
- resources/views/admin/saas/plans.blade.php
- public/assets/admin/commercial.css
- database/migrations/2026_09_26_000001_remove_setup_modules_from_organizations.php
- database/seeders/SaasDemoSeeder.php (fixture específico; no ejecutado localmente)
- tests/Feature/CommercialNormalizationTest.php y ajustes de fixtures/regresión en CreatesSaas, CommercialCatalogTest, ClientSetupWizardTest, ClientOnboardingTest, OperationsTest, AdminNavigationTest, SaasBillingTest, SubscriptionCancellationTest y NotificationsFoundationTest.

Los cambios anteriores del workspace se conservaron.
