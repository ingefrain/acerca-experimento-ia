# Cobranza V2 — entrega local

## A. Archivos modificados

- `resources/views/admin/saas/billing.blade.php`: tablas, enlaces de fila, contadores y estados vacíos compactos.
- `public/assets/admin/billing.css` (nuevo): estilos exclusivos de Cobranza, columnas, foco, hover y scroll local.
- `tests/Feature/BillingVisualAuditTest.php`: cobertura de tablas, destinos, vacíos, permisos y dos paginaciones simultáneas; conserva fixtures y cálculos financieros.
- `tests/Feature/OperationsTest.php`: expectativa del texto vacío actualizado según el copy solicitado.
- `docs/BILLING_V2.md` (nuevo): este informe.

Los cambios anteriores de Clientes y de la auditoría se conservaron. Esta iteración no modificó controladores, modelos, consultas, servicios financieros ni el servidor de fixtures. La navegación en localhost puede regenerar cachés Blade bajo storage/framework/views.

## B. Tabla de Cargos

Cliente | Concepto | Importe | Abonado | Saldo | Vencimiento | Estado.

Concepto real sin truncado agresivo. Importes en MXN. Saldo en negrita y morado, rojo si vencido, sin mini-card. Último pago aparece como texto secundario de Abonado usando el agregado disponible. Vencido muestra fecha y antigüedad en días mediante un cálculo local, sin consultas.

## C. Tabla de Pagos

Fecha | Cliente | Concepto del pago | Método | Referencia | Importe.

La fecha es paid_at en la zona configurada, igual que antes. Se identifica expresamente el concepto del pago: no se confunde con el del cargo ni se consulta una relación adicional. Método usa Payment::METHODS; no se mezcla con origen/proveedor. Referencia se trunca visualmente y conserva su texto completo en title, también en el enlace expandido. No se añaden identificadores de proveedor, hashes ni tokens.

## D. Estados

Se reutiliza displayStatus y el componente charge-status: Pendiente/Parcial ámbar, Pagado verde, Vencido rojo, Cancelado gris, siempre con texto. Vencido continúa derivado de saldo y fecha; no hay estados persistidos nuevos. Se mantienen las seis tarjetas superiores, sus textos y sus cálculos.

## E. Filas navegables

Enlace semántico expandido sobre cada fila, foco visible, hover discreto y soporte de teclado del enlace nativo. No hay onclick sobre tr, columna Acción ni botón Ver redundante. Otros controles internos tienen prioridad mediante z-index.

Destino de cargos: ficha del cliente con `section=billing#client-charges`. Destino de pagos: `section=billing#client-payments`. Se corrige la omisión de section=billing detectada en la auditoría; no se crea una ruta de detalle de cargo. Se verifican los enlaces en HTML y que el destino abre la sección Cobranza mediante tests.

## F. Paginación

Se conserva paginación server-side de 20 por listado. Los parámetros existentes ya eran independientes: page para cargos y payments_page para pagos. Se mantienen para no romper URLs previas. Tests comprueban 20 cargos y 20 pagos, navegación simultánea a ambas segundas páginas, conteos y querystrings. Cada tabla muestra su rango y navegación debajo; encabezados Cargos · N y Pagos recibidos · N respetan sus filtros.

## G. Filtros

Inicialmente colapsados. Organización, Estado del cargo, Saldo, Desde, Hasta, Filtrar y Limpiar sin cambios de semántica. Organización afecta ambos listados; estado/saldo sólo cargos. Las fechas se aplican a vencimiento de cargos y fecha de pago, respectivamente. Las métricas siguen globales. Los estados vacíos muestran dos líneas breves, sin tablas vacías ni cards de gran altura.

## H. Performance y desktop

| Escenario | Antes | V2 |
| --- | ---: | ---: |
| Fixture: 7 cargos / 5 pagos | 13 | 13 |
| Página: 20 cargos / 20 pagos | 13 en auditoría de volumen | 13 |

La medición actual compara 7/5 contra una primera página de 20/20, sobre un inventario de 32 cargos y 30 pagos. Sin N+1. Continúan organization precargada y agregados SUM/MAX de pagos por cargo.

Verificado visualmente a 1366, 1440 y 1920 px; todas las columnas caben. A 1000 px, el contenedor mide 687 px y las tablas conservan 1030/920 px de contenido mediante scroll local; no hay overflow horizontal de página. Sin versión de cards. A 1440 px los mismos datos ocupan aproximadamente 1574 px de altura frente a 3272 px anteriores.

## I. Fixtures y revisión

Se reutiliza el fixture SQLite en memoria: siete cargos, cinco pagos, cuatro organizaciones ficticias, estados pendiente/parcial/vencido/pagado/cancelado y dos abonos sobre un cargo. Métricas inalteradas: $604 cobrados este mes, $80 mes anterior, $2,076 emitidos, $1,472 pendientes, $349 vencidos y cuatro cargos con saldo.

Vista previa: http://127.0.0.1:18770/admin/billing. Render real exportado, servido sólo en loopback, sin conexión a acerca_dev. Acciones deshabilitadas deliberadamente en esta copia estática; navegación real y permisos se verifican en tests. La aplicación local conserva su estado vacío, revisado sin insertar fixtures.

Captura: `C:/Users/ing_e/AppData/Local/Temp/acerca-billing-visual-audit/billing-v2.png`.

## J. Tests

BillingVisualAuditTest, OperationsTest, SaasBillingTest y AdminPresentationTest.

- Ejecutados: 36.
- Exitosos: 36.
- Fallidos: 0.
- Aserciones: 399.

Cobertura: tablas y encabezados, contadores, links a Cobranza, estados y saldos exactos, dos pagos parciales, filtros, fechas, métricas globales, paginaciones independientes, permisos, vacíos y consultas constantes. Se actualizó una expectativa antigua del mensaje vacío. Pint y git diff --check sin errores.

## K. Base de datos

Sin migraciones. Sin datos demo insertados en acerca_dev. Sin cambios de lógica financiera, modelos Charge/Payment, planes, suscripciones, Mercado Pago, webhooks, catálogo, trial, onboarding o enforcement. Sin commit, push ni deploy.
