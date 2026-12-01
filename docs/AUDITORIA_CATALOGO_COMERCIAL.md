# Auditoría del catálogo comercial — 28 de noviembre de 2026

Estado: comparación de lectura. Ningún precio, plan, capacidad, contrato ni catálogo fue modificado. Se reutilizó el inventario local de reset y se consultaron los dos catálogos remotos dentro de transacciones de sólo lectura.

## Resultado de la diferencia 12 / 16

| Entorno | Total | Activos | Inactivos |
|---|---:|---:|---:|
| Local | 12 | 12 | 0 |
| DEMO | 20 | 15 | 5 |
| Producción | 16 | 16 | 0 |

Los **16 planes activos sí corresponden a producción**. Los 12 locales son otro catálogo efectivo: no hay una contradicción de conteo ni autorización para sincronizarlos. La prueba gratuita está incluida entre los planes activos; 16 activos no significa 16 ofertas pagadas. Los IDs difieren por entorno: comparar por slug, solución y límites, nunca importar por ID.

## Precios efectivos

Importes MXN, periodicidad mensual según registros. `A` activo, `I` inactivo, `—` ausente. Son valores observados, no aprobación comercial ni una recomendación de precios.

| Slug | Local | DEMO | Producción |
|---|---:|---:|---:|
| acceptance-demo-efra-cafe | — | 799.00 I | — |
| acceptance-demo-efra-restaurant | — | 799.00 I | — |
| acerca-prueba-30-dias | 0.00 A | 0.00 A | 0.00 A |
| agenda | 349.00 A | 249.00 A | 249.00 A |
| agenda-max | — | 999.00 I | — |
| agenda-negocio | 449.00 A | 349.00 A | 349.00 A |
| agenda-superior | 599.00 A | 599.00 A | 599.00 A |
| basico | 399.00 A | 399.00 A | 399.00 A |
| conversion | — | 449.00 I | — |
| fichas-esencial | — | 99.00 A | 99.00 A |
| fichas-negocio | — | 199.00 A | 199.00 A |
| fichas-superior | — | 349.00 A | 349.00 A |
| fidelizacion-esencial | 99.00 A | 99.00 A | 99.00 A |
| fidelizacion-ilimitado | 249.00 A | 249.00 A | 249.00 A |
| fidelizacion-negocio | 149.00 A | 149.00 A | 149.00 A |
| menu-esencial | 129.00 A | 129.00 A | 129.00 A |
| menu-ilimitado | 349.00 A | 349.00 A | 349.00 A |
| menu-negocio | 229.00 A | 229.00 A | 229.00 A |
| micrositio-plus | — | — | 149.00 A |
| presencia | — | 229.00 I | — |
| pro | 799.00 A | 799.00 A | 799.00 A |

Local no tiene los tres planes Fichas ni Micrositio Plus que sí existen en producción. Agenda local cuesta 349 frente a 249 en los remotos; Agenda Negocio 449 frente a 349. DEMO contiene Presencia, Conversión, Agenda Max y dos planes de aceptación inactivos; son antecedentes/experimentos que deben conservarse. Micrositio Plus existe sólo en producción. Estas diferencias de DEMO no bloquean por sí solas una publicación compatible.

## Soluciones y capacidades

Los tres entornos contienen ocho soluciones comerciales. Se contrastaron sus asociaciones a planes y límites estructurados; el orden y los IDs de solución difieren. Una solución activa no implica que todos los planes la incluyan ni que una organización tenga cobertura vigente.

Catálogo de capacidades productivo (límites JSON; `null` conserva el significado de ilimitado del catálogo):

| Plan | Soluciones y límites |
|---|---|
| acerca-prueba-30-dias | appointments: `{"staff_count":10}`; leads: `{}`; loyalty: `{"active_customers":null}`; menu: `{"menu_views_monthly":null}`; microsite: `{}`; product-sheets: `{"active_product_sheets":100}`; reviews: `{}`; smart-links: `{}` |
| agenda | appointments: `{"staff_count":1}` |
| agenda-negocio | appointments: `{"staff_count":3}` |
| agenda-superior | appointments: `{"staff_count":10}` |
| basico | appointments: `{"staff_count":1}`; leads: `{}`; loyalty: `{"active_customers":500}`; microsite: `{}`; reviews: `{}`; smart-links: `{}` |
| fichas-esencial | product-sheets: `{"active_product_sheets":100}` |
| fichas-negocio | product-sheets: `{"active_product_sheets":500}` |
| fichas-superior | product-sheets: `{"active_product_sheets":2000}` |
| fidelizacion-esencial | loyalty: `{"active_customers":500}` |
| fidelizacion-ilimitado | loyalty: `{"active_customers":null}` |
| fidelizacion-negocio | loyalty: `{"active_customers":1000}` |
| menu-esencial | menu: `{"branch_count":1,"menu_views_monthly":1000}` |
| menu-ilimitado | menu: `{"branch_count":1,"menu_views_monthly":null}` |
| menu-negocio | menu: `{"branch_count":1,"menu_views_monthly":5000}` |
| micrositio-plus | loyalty: `{"active_customers":500}`; microsite: `{}` |
| pro | appointments: `{"staff_count":10}`; leads: `{}`; loyalty: `{"active_customers":null}`; microsite: `{}`; reviews: `{}`; smart-links: `{}` |

Diferencias de capacidades en planes presentes en más de un entorno:

- **agenda**: Local = `[["appointments",{"staff_count":3}]]`; DEMO = `[["appointments",{"staff_count":1}]]`; Producción = `[["appointments",{"staff_count":1}]]`.
- **agenda-negocio**: Local = `[["appointments",{"staff_count":5}]]`; DEMO = `[["appointments",{"staff_count":3}]]`; Producción = `[["appointments",{"staff_count":3}]]`.
- **basico**: Local = `[["appointments",{"staff_count":3}],["loyalty",{"active_customers":500}]]`; DEMO = `[["appointments",{"staff_count":1}],["leads",{}],["loyalty",{"active_customers":500}],["microsite",{}],["reviews",{}],["smart-links",{}]]`; Producción = `[["appointments",{"staff_count":1}],["leads",{}],["loyalty",{"active_customers":500}],["microsite",{}],["reviews",{}],["smart-links",{}]]`.
- **pro**: Local = `[["appointments",{"staff_count":10}],["loyalty",{"active_customers":500}],["menu",{"branch_count":1,"menu_views_monthly":1000}]]`; DEMO = `[["appointments",{"staff_count":10}],["leads",{}],["loyalty",{"active_customers":null}],["microsite",{}],["reviews",{}],["smart-links",{}]]`; Producción = `[["appointments",{"staff_count":10}],["leads",{}],["loyalty",{"active_customers":null}],["microsite",{}],["reviews",{}],["smart-links",{}]]`.

Niveles de servicio observados por solución y clave (independientes de la asociación efectiva de cada plan):

| Entorno | Solución | Nivel | Métrica | Capacidad | Mensual MXN |
|---|---|---|---|---:|---:|
| Local | loyalty | essential | active_customers | 500 | 99.00 |
| Local | loyalty | business | active_customers | 1000 | 149.00 |
| Local | loyalty | unlimited | active_customers | ilimitado | 249.00 |
| Local | menu | essential | menu_views_monthly | 1000 | 129.00 |
| Local | menu | business | menu_views_monthly | 5000 | 229.00 |
| Local | menu | unlimited | menu_views_monthly | ilimitado | 349.00 |
| Local | appointments | essential | staff_count | 3 | 349.00 |
| Local | appointments | business | staff_count | 5 | 449.00 |
| Local | appointments | superior | staff_count | 10 | 599.00 |
| DEMO | loyalty | essential | active_customers | 500 | 99.00 |
| DEMO | loyalty | business | active_customers | 1000 | 149.00 |
| DEMO | loyalty | unlimited | active_customers | ilimitado | 249.00 |
| DEMO | menu | essential | menu_views_monthly | 1000 | 129.00 |
| DEMO | menu | business | menu_views_monthly | 5000 | 229.00 |
| DEMO | menu | unlimited | menu_views_monthly | ilimitado | 349.00 |
| DEMO | appointments | essential | staff_count | 1 | 249.00 |
| DEMO | appointments | business | staff_count | 3 | 349.00 |
| DEMO | appointments | superior | staff_count | 10 | 599.00 |
| DEMO | product-sheets | essential | active_product_sheets | 100 | 99.00 |
| DEMO | product-sheets | business | active_product_sheets | 500 | 199.00 |
| DEMO | product-sheets | superior | active_product_sheets | 2000 | 349.00 |
| Producción | loyalty | essential | active_customers | 500 | 99.00 |
| Producción | loyalty | business | active_customers | 1000 | 149.00 |
| Producción | loyalty | unlimited | active_customers | ilimitado | 249.00 |
| Producción | product-sheets | essential | active_product_sheets | 100 | 99.00 |
| Producción | product-sheets | business | active_product_sheets | 500 | 199.00 |
| Producción | product-sheets | superior | active_product_sheets | 2000 | 349.00 |
| Producción | menu | essential | menu_views_monthly | 1000 | 129.00 |
| Producción | menu | business | menu_views_monthly | 5000 | 229.00 |
| Producción | menu | unlimited | menu_views_monthly | ilimitado | 349.00 |
| Producción | appointments | essential | staff_count | 1 | 249.00 |
| Producción | appointments | business | staff_count | 3 | 349.00 |
| Producción | appointments | superior | staff_count | 10 | 599.00 |

## Decisiones pendientes

- Mantener precios y paquetes definitivos de Checador pendientes de investigación y aprobación. No existe un plan comercial de asistencia aprobado en estos catálogos; el código local 5.02 no equivale a habilitación comercial.
- Decidir posteriormente si los precios locales de Agenda deben alinearse; no ejecutar seeders, normalizadores ni copiar datos remotos automáticamente.
- Aclarar el posicionamiento y la inclusión de Micrositio Plus y los planes compuestos antes de consolidar la propuesta comercial. La cobertura efectiva debe contrastarse con snapshots de suscripción, no sólo con el catálogo actual.
- Corregir por separado textos con codificación dañada que aparecen en el inventario del nombre de prueba gratuita; no asumir que el dato original y el render del exportador tienen el mismo defecto sin revisar ambos.
- Conservar pagos, contratos, usuarios y procedencia incierta. El reset de 36 filas sintéticas locales sigue sin autorización; no se amplía a remotos por esta auditoría.

## Evidencia

[Inventario local reutilizado — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md), [consulta remota de catálogos y configuración efectiva — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md). El inventario tiene más detalle que la tabla de precios; este informe compara valores y asociaciones, sin publicar credenciales ni información de compradores. La preparación operativa se evalúa aparte en [AUDITORIA_PREPARACION_PRODUCCION](AUDITORIA_PREPARACION_PRODUCCION.md).
