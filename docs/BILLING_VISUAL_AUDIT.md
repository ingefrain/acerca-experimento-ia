# Auditoría visual de Cobranza — fixture aislado

## A. Qué representa /admin/billing

Es la vista interna global de cargos y dinero recibido de los clientes. La ruta GET `admin.billing.index` usa `BillingController::index` y `admin.saas.billing`. No es un libro fiscal ni un listado de intentos de pago. Aunque el subtítulo dice “Seguimiento manual”, las consultas no excluyen registros de proveedor.

Relaciones reales: Organization tiene suscripciones, cargos y pagos; Subscription pertenece a Organization y Plan; Charge pertenece a Organization y opcionalmente a Subscription; Payment pertenece a Organization, Charge obligatoriamente y opcionalmente a Subscription. Un cargo puede tener varios pagos. Un cargo manual puede no asociarse a una suscripción. El pago manual copia las relaciones del cargo y no renueva la suscripción.

Servicios: ChargeSummaryQuery agrega pagos por cargo; BillingSummaryService calcula indicadores; BillingService crea cargos, registra pagos idempotentes y cancela cargos sin pagos. Las rutas de escritura existentes son POST `organizations/{organization}/charges`, POST `charges/{charge}/payments`, PATCH `charges/{charge}/cancel`. No se modificaron.

## B. Charge

Tabla `charges`. Campos principales: id, organization_id, subscription_id nullable, amount, currency, due_date, status, concept, created_at, updated_at. Relaciones: organization, subscription, payments. Campos adicionales reales: kind, period_start, period_end, provider, provider_environment, provider_account_id, provider_invoice_id, provider_invoice_status, provider_updated_at.

ChargeSummaryQuery aporta paid_amount (SUM de pagos), last_payment_at (MAX paid_at) y balance_amount (importe menos pagos, o cero para cancelados). Estos agregados permiten mostrar saldo y abonado sin cargar los pagos de cada fila.

## C. Payment

Tabla `payments`. Campos: id, organization_id, subscription_id nullable, charge_id, amount, currency, paid_at, payment_method, reference, concept, notes, created_by, idempotency_key, created_at, updated_at. Relaciones: organization, subscription, charge, creator.

Métodos: cash/Efectivo, transfer/Transferencia, card/Tarjeta, other/Otro. Origen: origin (manual por defecto o provider); metadatos: provider, provider_environment, provider_account_id, provider_payment_id, provider_status, provider_updated_at. No existe un status general del pago equivalente al del cargo.

El procesador de Mercado Pago crea recibos para pagos aprobados; pendientes y rechazados quedan en eventos, no en payments. Reembolsos/contracargos requieren revisión mediante BillingFailure; no constituyen estados de recibo que debamos inventar en esta tabla. Sólo se leyó el código local; no se contactó a Mercado Pago.

## D. Estados reales

| Visual | Regla vigente |
| --- | --- |
| Cancelado | status persistido cancelled; saldo de resumen cero |
| Pagado | No cancelado y saldo cero |
| Vencido | Saldo restante y due_date anterior al día actual en acerca.timezone |
| Parcial | No vencido, saldo restante y pagos mayores que cero |
| Pendiente | No vencido y sin pagos |

BillingService persiste pending, paid o cancelled. Parcial y Vencido se derivan. La precedencia visual da Vencido a un parcial atrasado. El filtro partial incluye cargos con abonos y saldo, incluso vencidos; upcoming es una ventana de hoy a siete días, no un nuevo estado. El filtro paid usa importe <= suma de pagos, mientras el modelo visual comprueba saldo exactamente cero; el flujo manual impide sobrepagos. No se cambió esta diferencia de implementación.

## E. Campos disponibles para el diseño

Para Cargos ya están disponibles organización, concepto, importe, abonado, saldo, vencimiento, estado visual, último pago, creación y subscription_id. El nombre del plan requeriría cargar subscription.plan, actualmente innecesario para la vista.

Para Pagos ya están disponibles organización, importe, fecha, método, referencia y concepto del propio pago. El cargo está relacionado por charge_id; mostrar su concepto exacto requeriría eager loading de charge, porque el concepto de pago es independiente. No usar payment.concept como si siempre fuera charge.concept.

## F. Datos de prueba

Reloj congelado en 26/09/2026 12:00, zona configurada. Cuatro organizaciones ficticias con los nombres solicitados, suscripciones exclusivamente de prueba, siete cargos y cinco pagos:

| Caso / cliente | Importe | Pagos | Saldo | Fecha límite | Estado |
| --- | ---: | ---: | ---: | --- | --- |
| A · Café Acerca | $649 | $0 | $649 | 05/10/2026 | Pendiente |
| B · Barber Shop | $349 | $150 | $199 | 02/10/2026 | Parcial |
| C · Barbería Acerca | $349 | $0 | $349 | 20/09/2026 | Vencido |
| D · Emiliano | $229 | $229 | $0 | 24/09/2026 | Pagado |
| F · Café Acerca | $500 | $100 + $125 | $275 | 10/10/2026 | Parcial |
| X · Barbería Acerca | $99 | $0 | $0 | 22/09/2026 | Cancelado |
| G · Emiliano | $80 | $80 | $0 | 20/08/2026 | Pagado |

El pago reciente B es del 26/09. D del 24/09; F del 10/09 y 25/09. G fue creado y pagado en agosto para comprobar el mes anterior. Referencias DEMO-1 a DEMO-5, métodos transferencia, tarjeta, efectivo y otro. Se usó BillingService en SQLite :memory:, incluidos pagos múltiples y cancelación sin pagos. No hay llamados a proveedores ni correo.

## G. Resultado visual

Vista disponible en [fixture local](http://127.0.0.1:18770/admin/billing). Es el HTML de la vista real renderizada por PHPUnit, con un aviso de fixture, acciones deshabilitadas y assets locales. El servidor sólo entrega HTML y assets por GET en loopback; no inicia Laravel ni conecta a ninguna base. Los filtros pueden desplegarse para inspección, pero no ejecutan consultas en esta copia estática.

Captura completa: `C:/Users/ing_e/AppData/Local/Temp/acerca-billing-visual-audit/billing-1440.png`. Captura superior: `C:/Users/ing_e/AppData/Local/Temp/acerca-billing-visual-audit/billing-summary.png`.

A 1440 px, la página mide 3272 px de altura sin overflow horizontal. Los seis indicadores son claros, pero las cards dificultan comparar cargos; Pagos recibidos queda muy abajo. Abonado, saldo y fechas consumen mucho espacio por registro. Se mantuvo el diseño actual para hacer esta evaluación antes del rediseño.

## H. Propuesta de tabla Cargos — no implementada

Cliente | Concepto | Importe | Saldo | Vencimiento | Estado | Acción.

Saldo destacado; abonado como texto secundario bajo importe y último pago como detalle secundario cuando exista. Chips con las reglas actuales, fecha vencida destacada. Tabla desktop-first y desplazamiento local en pantallas estrechas.

No existe ruta de detalle independiente de cargo. Mantener “Gestionar cliente” hacia su pestaña Cobranza, sin hacer que una fila prometa abrir un detalle inexistente. Hallazgo pendiente: los enlaces actuales sólo añaden #client-charges o #client-payments y omiten `section=billing`; el controlador abre summary y la sección de Cobranza está oculta. En la siguiente iteración conviene usar `?section=billing#client-charges` / `#client-payments`. No se corrigió ahora por el alcance de auditoría.

## I. Propuesta de tabla Pagos — no implementada

Fecha | Cliente | Cargo | Método | Importe | Referencia.

Cargo puede mostrar concepto y número interno del cargo con carga anticipada de la relación. Si se decide no añadir esa relación, titular la columna “Concepto del pago” y mostrar el campo existente. Origen manual/proveedor puede aparecer como texto secundario del método cuando aporte contexto. No añadir un chip “Pendiente” ni estados de intentos rechazados a recibos existentes. Notas, autor y datos técnicos quedan en el detalle del cliente.

## J. Filtros

Se conservan Organización, Estado del cargo, Saldo, Desde y Hasta. Son suficientes para esta auditoría; no se agregaron filtros. Organización aplica a ambos listados. Estado y saldo sólo a Cargos. Desde/Hasta aplican a due_date de cargos y paid_at de pagos, con extremos de día convertidos desde acerca.timezone a UTC para los pagos. No filtran métricas.

Único ajuste visual del producto: filtros inicialmente colapsados. Se añadió la propiedad opcional expanded al componente compartido, manteniendo true por defecto para las demás vistas; Cobranza pasa false. En un rediseño conviene aclarar junto a cada listado qué fecha se filtra, sin cambiar semántica.

## K. Métricas superiores

Todas globales, independientes de filtros y paginación. Meses naturales definidos con acerca.timezone y límites UTC; no equivalen a últimos 30 días. Las consultas de mes abarcan el mes entero, no sólo hasta la hora presente.

| Métrica | Fuente / cálculo | Resultado |
| --- | --- | ---: |
| Cobrado este mes | SUM payments.amount por paid_at dentro de septiembre | $604 |
| Mes anterior | SUM payments.amount por paid_at dentro de agosto | $80 |
| Emitido este mes | SUM charges.amount por created_at en septiembre, excluye cancelled | $2,076 |
| Saldo pendiente total | SUM importe menos SUM pagos de cada cargo; cancelados aportan cero; sin rango temporal | $1,472 |
| Saldo vencido total | Mismo saldo, due_date anterior a 26/09/2026 | $349 |
| Cargos con saldo | COUNT de cargos cuyo saldo agregado es mayor que cero | 4 |

Cobrado no depende del estado actual del cargo; no hay filtro adicional de método, origen o provider_status en estas métricas. Abonos se suman por charge_id sin corte temporal para los saldos. No hay filtro de moneda en la agregación; los flujos actuales y la pantalla trabajan en MXN. La cancelación de $99 se excluye de emitido y saldo. D y G no aumentan el conteo con saldo.

## L. Performance y paginación

Medición actual: 13 consultas con 7 cargos/5 pagos y 13 con 32 cargos/30 pagos, consultando una página de 20 cargos y la segunda página de pagos. Sin N+1 observado. No se modificaron queries, controladores ni servicios.

Eager loading: organization para cada listado; pagos por cargo agregados en una subconsulta con SUM/MAX. La lista de organizaciones del filtro se carga completa (id/nombre); eso es independiente de N+1. Ambos listados ya paginan en servidor, 20 filas cada uno, con parámetros separados page y payments_page y withQueryString. Reutilizar esa infraestructura en las tablas. No cargar todos los registros en frontend.

## M. Tests y archivos

Pase final: BillingVisualAuditTest, OperationsTest, SaasBillingTest y AdminPresentationTest: **35 ejecutados, 35 exitosos, 0 fallidos, 375 aserciones**. Se comprobaron cifras exactas, estados, dos abonos, filtros con fechas distintas, métricas globales, paginación y consultas constantes. Las suites existentes cubren operaciones financieras y presentación. Pint pasó; git diff --check sin errores de whitespace.

Archivos de esta tarea:

- `tests/Feature/BillingVisualAuditTest.php`: fixtures, validaciones y exportación opcional del HTML sanitizado.
- `scripts/billing_visual_preview.py`: servidor estático de loopback sin base de datos.
- `resources/views/components/admin/filter-panel.blade.php`: propiedad expanded con default original.
- `resources/views/admin/saas/billing.blade.php`: solicita filtros colapsados.
- `docs/BILLING_VISUAL_AUDIT.md`: este informe.

Para regenerar el render, ejecutar el test con DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL vacío y BILLING_VISUAL_EXPORT apuntando a un directorio temporal. El test verifica explícitamente SQLite en memoria. VIEW_COMPILED_PATH puede apuntar a otro directorio temporal. El servidor admite --fixture, --assets y --port; el puerto usado es 18770. El HTML exportado no es una nueva pantalla del producto.

## N. Base de datos

**No se insertaron datos demo permanentes en acerca_dev.** Los registros existieron sólo en SQLite en memoria durante los tests. No se ejecutó migrate:fresh sobre acerca_dev. Sin migraciones nuevas ni cambios de esquema, lógica financiera, planes o suscripciones reales. No se modificaron efra.biz ni acerca.mx; no se contactó a Mercado Pago remoto. Sin commit, push ni deploy.
