# UX Polish operativo — Clientes, Cobranza y Planes

Implementado y revisado con el escenario SQLite en memoria. Abrir [Clientes](http://127.0.0.1:18771/preview/clients.html), [Cobranza](http://127.0.0.1:18771/preview/billing.html) y [Planes](http://127.0.0.1:18771/preview/plans.html). El [índice integral](http://127.0.0.1:18771/) conserva las variantes.

## A. Paginación compartida corregida

Nueva plantilla explícita `admin.partials.pagination` y CSS propio. Clientes y ambas tablas de Cobranza la usan: texto español, rango de registros, números, página actual, anterior/siguiente, controles de 34 px y foco por teclado. Las flechas son caracteres, sin SVG. El control no ofrece enlace para anterior en primera página ni siguiente en última.

No se registra una plantilla global de Laravel: la paginación pública y del portal permanece intacta. Seguimientos, Invitaciones, Leads y listados de recursos también usan `links()` y son candidatos para adoptar esta plantilla tras revisar su paginación. No se modificaron masivamente.

## B. Nueva representación de progreso en Clientes

El componente de presentación recibe el porcentaje calculado por `OnboardingProgressService`; no realiza consultas ni recalcula avance.

| Porcentaje | Presentación en relación comercial vigente |
|---|---|
| 0–30 | Ámbar discreto, porcentaje/barra y «Necesita apoyo» |
| 31–69 | Morado ACERCA, porcentaje/barra y «En configuración» |
| 70–99 | Morado tenue, porcentaje/barra y «Casi listo» |
| 100 | Check verde discreto y «Listo», sin barra ni porcentaje |

La ayuda accesible y enfocable del encabezado Configuración explica que el avance considera requisitos de las soluciones contratadas. Se eliminó el conteo repetido de pasos de cada fila, sin modificar los pasos de la ficha.

## C. Tratamiento de clientes completos

Restaurante Demo conserva su cálculo real del 100% y se presenta como «✓ Listo». No compite visualmente con los pendientes. El indicador describe configuración, no habilitación comercial; la columna Plan/estado sigue mostrando el estado efectivo.

## D. Clientes inactivos/cancelados

Si la configuración está incompleta, se atenúa cuando el estado efectivo es `cancelled`, `expired`, `suspended`, `missing` o la organización está deshabilitada. Se muestra porcentaje y «Configuración incompleta» en gris, sin barra.

`active`, `trial` y `past_due` conservan la señal de apoyo; el servicio actual permite escritura en estos estados. No se interpreta un pago pendiente como abandono. `scheduled` tampoco se considera abandono.

La inactividad no participa en esta regla: Emiliano mantiene su presentación intermedia aunque la última actividad sea de hace 45 días. La actividad real incluye visitas públicas y cambios operativos, no sólo acceso del cliente. No se creó estado «abandonado»; una clasificación formal queda para otra tarea si se necesita.

## E. Cobranza — métricas

Las seis cards aparecen en una fila desde 1200 px; se comprobó a **1366, 1440 y 1920 px**, con igual posición vertical y sin desbordamientos. En anchos menores pasan a tres columnas, y a dos por debajo de 600 px. Padding, iconos y etiquetas se compactaron; el valor conserva prioridad.

Subtítulo: «Seguimiento mensual · Importes en MXN». Las cinco métricas monetarias muestran `$1,028.00`, etc., sin repetir MXN. Copy: «Resumen global de cobranza». Se conserva la explicación del alcance global, pagos por fecha de pago y exclusión de cargos cancelados. No cambian zona horaria ni cálculos.

Los modelos Charge y Payment sí contienen `currency`. Las tablas mantienen la moneda explícita y muestran el código del registro; no se asume que cada fila necesariamente es MXN. Los flujos actuales y las métricas existentes trabajan en MXN; no se añadió conversión ni agregación multimoneda.

## F. Cobranza — Cargos/Pagos

Navegación interna mediante enlaces GET con `tab=charges` o `tab=payments`, accesibles por teclado y con `aria-current`. Cargos es el valor predeterminado. No requiere JavaScript.

Las dos tablas conservan su estructura y permanecen renderizadas, con `hidden` en la inactiva. Se mantiene el mismo número de consultas. Cargos se explica como obligaciones y saldos; Pagos como movimientos aplicados a cargos.

Paginación independiente: **`charges_page` y `payments_page`**. El código anterior usaba `page` para Cargos; se corrigió ese nombre en `BillingController`, sin cambiar selección, orden, filtros ni cálculos. Los enlaces conservan querystrings y la pestaña correspondiente. Una URL antigua con sólo `page` ya no elige página de Cargos; los nuevos enlaces usan `charges_page`.

## G. Cobranza — filtros

| Pestaña | Controles visibles | Semántica conservada |
|---|---|---|
| Cargos | Organización, estado, saldo, desde, hasta | Fechas de vencimiento del cargo |
| Pagos | Organización, desde, hasta | Fecha del pago, con límites en zona configurada |

Estado y saldo se conservan en el contexto al cambiar de pestaña y como campos ocultos al filtrar Pagos; no afectan la consulta de pagos. Así no se pierde la selección al volver a Cargos. Filtrar reinicia paginación; cambiar de pestaña conserva ambas páginas. «Limpiar» elimina filtros y conserva la pestaña actual.

`filter-panel` acepta opcionalmente `filterKeys`, para que «Aplicados» sólo refleje filtros reales de la pestaña y no `tab` o páginas. El comportamiento por defecto para otros consumidores no cambia. No se creó un sistema de filtros adicional.

## H. Planes colapsables

Se conservan seis cards. Cada resumen muestra nombre, precio/moneda, periodicidad, estado, cantidad de soluciones y «Prueba opcional: 30 días», usando `config('mercadopago.trial_days')`. El periodo de prueba es configuración general usada al contratar en estado trial, no un nuevo atributo ni confirmación de sincronización por plan.

`details/summary` permite abrir con teclado y click. `name="plan-editor"` mantiene un único plan abierto en navegadores compatibles; se comprobó que abrir Pro cierra Agenda. No se añadió framework ni script.

Dentro permanecen, en orden: Datos del plan, Soluciones incluidas y Mercado Pago. Formularios, rutas, identificadores `_form`, CSRF y métodos no cambian. Un error de validación vuelve a abrir la card correspondiente (datos, soluciones o MP). «+ Nuevo plan» permanece cerrado hasta solicitarlo, salvo errores de su propio formulario.

No se agregó resumen de Mercado Pago a la card cerrada; el estado actual sigue dentro, con las relaciones ya cargadas. No hubo sincronizaciones.

Altura observada a 1440 px: aproximadamente **1,073 px** para las seis cards cerradas, frente a más de 11,000 px antes. El banner de aislamiento está incluido en esa medición.

## I. Fixture integral actualizado

**30 clientes, 43 renders**. Se conservan páginas 1/2 y perfiles reales de progreso: Restaurante completo; Negocio sin completar trial al 27%; activos de poco avance; cancelados y expirados atenuados.

Se agregaron variantes Cargos, Pagos y Planes expandido. Esta última abre el primer `details` sólo en la exportación de pruebas, sin añadir un parámetro funcional a la aplicación. También se validó expansión real con teclado y click en el visor. Las acciones de escritura continúan deshabilitadas.

Capturas locales en `%TEMP%/acerca-integral-visual`: `polish-clients.png`, `polish-billing.png`, `polish-payments.png`, `polish-plans.png`. El índice permite revisar todo sobre los mismos datos. No hay conexión del visor a Laravel ni a acerca_dev.

## J. Performance

| GET del escenario | Antes | Después |
|---|---:|---:|
| Clientes página 1 | 13 | 13 |
| Clientes página 2 | 11 | 11 |
| Cobranza | 13 | 13 |
| Cobranza/Pagos | 13 | 13 |
| Planes | 5 | 5 |
| Planes expandido | 5 | 5 |

No se incorporan consultas por fila/plan. Las relaciones de soluciones y versiones comerciales ya estaban cargadas. La prueba de volumen de Clientes conserva 13 consultas con 100 registros y página de 20; Cobranza conserva 13 al paginar cargos/pagos.

## K. Tests

Ejecuciones finales, SQLite `:memory:` y vistas compiladas en directorio temporal:

| Ejecución | Ejecutados | Exitosos | Fallidos | Aserciones |
|---|---:|---:|---:|---:|
| Suite completa `vendor/phpunit/phpunit/phpunit` | 391 | 391 | 0 | 3,815 |
| Relevantes tras el último ajuste de copy/CSS | 33 | 33 | 0 | 618 |

Clases relevantes: `ClientsTableTest`, `BillingVisualAuditTest`, `SaasBillingTest`, `AdminNavigationTest`, `IntegralVisualScenarioTest`.

Cubren: umbrales de progreso, estados atenuados, 100% sin barra, cálculo real sin cambios, español/markup de paginación, anterior/siguiente deshabilitados, seis métricas y moneda, pestaña inicial/activa, filtros aplicables, fechas, paginación independiente, seis cards cerradas, panel nuevo cerrado, reapertura tras validación y formularios de planes existentes. La suite más amplia cubre contratos, catálogo, snapshots, permisos, formularios y otras superficies.

Durante la primera ejecución amplia se detectó una expectativa antigua en `AdminNavigationTest`: buscaba Invitaciones dentro de Clientes. Se actualizó para comprobar su ubicación vigente en Configuración/Usuarios y acceso y su ausencia en Clientes. No se reintrodujo ese enlace.

Pint aplicado a los PHP modificados; `git diff --check` sin errores. Revisión visual desktop y navegación de pestañas/paginación; el visor no permite probar envíos reales de formularios, cubiertos por los tests HTTP.

## L. Base de datos y alcance

**Sin migraciones. Sin datos demo en acerca_dev.** El esquema existente sólo se recrea en memoria al ejecutar tests. Sin cambios a modelos Charge/Payment, onboarding, estados, catálogo, snapshots, Agenda, enforcement, zona horaria o lógica de Mercado Pago.

Sin correos reales, workers, sincronización remota ni cambios a efra.biz/acerca.mx. **Sin commit, push ni deploy.**

### Archivos de esta iteración

- `app/Http/Controllers/Admin/BillingController.php`: nombre de paginador Cargos.
- `resources/views/admin/partials/pagination.blade.php` (nuevo).
- `resources/views/components/admin/client-progress.blade.php` (nuevo).
- `resources/views/components/admin/filter-panel.blade.php`.
- `resources/views/admin/saas/clients.blade.php`.
- `resources/views/admin/saas/billing.blade.php`.
- `resources/views/admin/saas/plans.blade.php`.
- `public/assets/admin/pagination.css` (nuevo).
- `public/assets/admin/clients.css`, `billing.css`, `plans.css`.
- Las cinco clases de test indicadas en K.
- `docs/UX_POLISH_OPERATIVO.md` y referencia desde `docs/INTEGRAL_VISUAL_SCENARIO.md`.

Los cambios previos del árbol de trabajo permanecen conservados.
