# Prueba gratuita de 30 días

> Referencia de la primera implementación con acceso completo. Para nuevas altas,
> consultar `TRIAL_BY_OFFER.md`: oferta evaluada y contratación futura independientes.
> Las condiciones descritas aquí se conservan para pruebas históricas.

Implementación local. No se ha desplegado ni aplicado la migración a desarrollo o servidores.

## Oferta y activación

Se reutilizan Plan, Subscription, SubscriptionSolution, Charge, Payment y el checkout de órdenes individuales. La oferta interna `acerca-prueba-30-dias` cuesta $0 y no se sincroniza como suscripción automática de Mercado Pago. Incluye las siete soluciones digitales existentes, Agenda con 10 profesionales y capacidades explícitamente ilimitadas de Fidelización y Menús. No incluye dispositivos NFC físicos.

Tras respaldo y autorización del entorno correspondiente, aplicar la migración `2026_10_10_000010_add_free_trial_conversion_to_subscriptions` y preparar el catálogo mediante:

```sh
php artisan commercial:initialize-offers --confirm --packages --trial
```

El comando no genera fixtures, contratos, cargos ni pagos. La oferta se asigna mediante los formularios internos de alta/asignación existentes. Aunque esos formularios envíen fechas o estado inicial, el servidor calcula el inicio y los 30 días naturales en la zona de ACERCA y fuerza estado trial y precio cero. Se rechaza una organización que ya tenga contrato vigente o haya utilizado esta prueba.

## Persistencia mínima

Una migración añade dos campos a subscriptions: `is_free_trial` y `trial_subscription_id`. Un índice único parcial garantiza una sola prueba por organización; otro impide duplicar la contratación elegida para la misma prueba. La FK impide borrar la prueba referenciada. No se reclasifican contratos históricos.

## Selección, pago y transición

El administrador organizacional elige en Mi plan una oferta mensual activa en MXN con precio positivo y servicios definidos. La elección congela servicios, capacidades y precio en un contrato no vigente y crea su única orden contractual. Repetir la misma elección devuelve esa contratación. El Ejecutivo puede acompañar esta selección desde la asignación existente, sin permisos de confirmar pagos.

La elección inicial fija la orden. Un cambio posterior de plan requiere asistencia comercial; no se agrega un flujo de sustitución/reembolso de órdenes en esta intervención.

El reconciliador existente confirma cuenta, entorno, organización, referencia, importe y acreditación. Sólo al liquidarse la orden se confirma la contratación pagada. Un pago anticipado reserva cobertura desde el fin exacto de la prueba. Un pago posterior comienza desde su fecha efectiva confirmada. No se cobra uso gratuito ni días sin servicio y no se genera otro cargo al comenzar.

El contrato pagado confirmado queda como corriente contractual; `effectiveCurrent` devuelve la prueba original hasta el inicio pagado y después devuelve el nuevo contrato. Funciona en lecturas directas y eager loading, sin depender de un cron para la transición. No se modifica el snapshot de la prueba ni los registros operativos.

Sin pago, la vigencia efectiva expira exactamente en trial_ends_at, sin gracia ni extensión mediante renews_at. El panel de contratación y la lectura autorizada siguen disponibles; operaciones y recursos públicos se suspenden. La prueba no genera cobros automáticamente. Menús, Micrositios, Agenda y Smart Links verifican también sus inclusiones contractuales; el contacto global de ACERCA permanece disponible. Se conserva la excepción preexistente de recursos públicos de organizaciones legacy sin contrato, sin utilizarla para esta prueba.

## Excesos y alcance pendiente

Agenda y Fidelización conservan sus registros activos y sus históricos aunque excedan la nueva capacidad. Las protecciones vigentes impiden nuevas altas y reactivaciones. Mi plan muestra el exceso; la regularización es voluntaria, sin plazos añadidos, desactivaciones ni cancelaciones automáticas. La medición mensual de Menús sigue pendiente. No se implementan upgrades de Agenda, registro público, comisiones ni limpieza automática de datos.

La unicidad es por organización; no pretende detectar que una misma persona solicite otra organización. No se implementan devoluciones, contracargos ni sustitución de la orden elegida. La retención continúa sujeta a la política legal aplicable, sin prometer conservación indefinida.

## Validación

SQLite en memoria para pruebas funcionales y regresiones pertinentes. Concurrencia con procesos independientes, bloqueos reales y esquema aleatorio `billing_test_*` exclusivamente en acerca_test con acerca_test_runner: inicio único, selección idempotente y pago único. No se modifican acerca_dev, efra.biz ni acerca.mx; no hay solicitudes reales a Mercado Pago.

Comprobación visual con HTML ficticio exportado por VisualPageExporter: 320, 360 y 390 px sin desbordamiento horizontal; selección en una columna y botones de al menos 44 px. Escritorio de 1280 px en dos columnas. Las acciones del HTML exportado están deshabilitadas; búsqueda de plan/selección/pago se verifican por HTTP en las pruebas aisladas.

Las expectativas antiguas de Mi plan y del formulario de sincronización recurrente de Mercado Pago se actualizaron al mensaje contractual vigente y al formulario de soluciones incluidas. Se conserva la comprobación de ausencia del formulario retirado; no se excluyen esas pruebas.

## Publicación selectiva en efra.biz

La base publicada confirmada es `531944bd106069e5c196ef2b37ef8de58c6260ba`, con la corrección de acceso del Ejecutivo. Preparar sobre esa base los archivos de la prueba de `772f4bc`, conservando la corrección de acceso y excluyendo las fichas de producto. El cierre comercial añade únicamente el inicializador acotado del catálogo existente y su prueba. El marcador actualizado es `#047857 🐢`.

No incluir el cambio de `InitializeCommercialOffers` en esa publicación: su ejecución general puede intentar actualizar ofertas experimentales. Después del respaldo, autorización y migración 000010, el ejecutor controlado de efra.biz invocará `CommercialCatalogInitializer::initializeTrialLaunchOffers(true)` en una transacción: Básico recibe exactamente sus cinco inclusiones, Agenda Max se desactiva y se inicializa sólo la oferta interna de prueba. Contratos, cargos, pagos, órdenes y demás ofertas se conservan. No ejecutar el comando general mostrado arriba en efra.biz como parte de esta publicación selectiva.

El cierre comercial autorizado cambia sólo la definición de Básico para nuevas contrataciones: $399, Agenda con 1 profesional, Fidelización con 500 consumidores, Smart Links, Micrositio y Leads; sin Menús. Agenda Max se retira con `is_active=false`, conservando su precio, inclusiones y posibles referencias. No hay una operación de borrado de planes en el controlador actual, por lo que no se introduce una nueva. Los planes individuales de Agenda y Pro se conservan. Las diferencias experimentales compatibles restantes no bloquean la publicación.

Las pruebas de conversión usan un Básico ficticio explícito de cinco soluciones y un profesional; no dependen de desplegar el inicializador de catálogo actualizado.

## Fotografía de fichas: especificación pendiente, fuera de este paquete

Para la siguiente intervención: una fotografía por ficha; conversión optimizada a WebP, máximo 1,000 px en el lado mayor. Si supera 150 KB, reducir a máximo 800 px y recomprimir sin sacrificar excesivamente calidad para alcanzar exactamente 150 KB. No conservar originales innecesarios; mantener proporción y orientación, visualización móvil y zoom moderado. Esta especificación se registra sin implementar cambios de fotografías en la publicación de prueba gratuita.

Resultados finales: 220 pruebas funcionales dirigidas, 1,941 aserciones, aprobadas en SQLite en memoria; concurrencia PostgreSQL: 1 prueba y 23 aserciones aprobadas; comprobación no destructiva previa del entorno PostgreSQL: 1 prueba y 5 aserciones.

## Archivos de esta intervención

- `app/Billing/BillingOperations.php`
- `app/Console/Commands/InitializeCommercialOffers.php`
- `app/Http/Controllers/Admin/OrganizationContextController.php`
- `app/Http/Controllers/Admin/PlanController.php`
- `app/Http/Controllers/PublicMenuController.php`
- `app/Http/Controllers/PublicMicrositeController.php`
- `app/Http/Middleware/AuthorizeAdmin.php`
- `app/Models/Organization.php`
- `app/Models/Subscription.php`
- `app/Services/BillingService.php`
- `app/Services/ClientOperationsQuery.php`
- `app/Services/CommercialTerms.php`
- `app/Services/FreeTrial.php`
- `app/Services/LoyaltyCommercial.php`
- `app/Services/ManualPaymentApplicationService.php`
- `app/Services/SubscriptionCancellationService.php`
- `app/Services/SubscriptionStatusService.php`
- `config/acerca.php`
- `database/migrations/2026_10_10_000010_add_free_trial_conversion_to_subscriptions.php`
- `docs/FREE_TRIAL_30_DAYS.md`
- `public/assets/admin/subscription.css`
- `resources/views/admin/loyalty/capacity.blade.php`
- `resources/views/admin/saas/subscription.blade.php`
- `resources/views/admin/saas/trial-solutions.blade.php`
- `routes/web.php`
- `tests/Feature/FreeTrialTest.php`
- `tests/Feature/PublicServiceAccessTest.php`
- `tests/Postgres/FreeTrialConcurrencyTest.php`
- `tests/Support/free-trial-worker.php`
