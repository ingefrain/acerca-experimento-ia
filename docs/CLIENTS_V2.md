# Clientes V2 — entrega local

## A. Archivos modificados

- `resources/views/admin/saas/clients.blade.php`: sustituye cards por tabla y reorganiza encabezado, acciones, filtros y resultados.
- `public/assets/admin/clients.css` (nuevo): estilos limitados a esta pantalla, fila navegable y scroll horizontal local.
- `app/Http/Controllers/Admin/ClientController.php`: prepara progreso por lote para los clientes de la página; conserva paginación y filtros.
- `app/Services/OnboardingProgressService.php`: carga por lote los datos necesarios para calcular el mismo progreso que la ficha individual, sin cambiar reglas.
- `app/Services/AgendaSetupService.php`: permite recibir colecciones precargadas para evitar consultas por cliente desde el listado; conserva el cálculo existente y el comportamiento de sus demás consumidores.
- `tests/Feature/ClientsTableTest.php` (nuevo): estructura, filtros, progreso, paginación y consultas con fixtures aislados.
- `docs/CLIENTS_V2.md` (nuevo): este reporte.

La revisión en localhost también regeneró cachés Blade bajo `storage/framework/views`, incluyendo el archivo versionado `2b58de82116c502fe7403b643eaf0ea7.php`. Son archivos generados, no cambios de fuente adicionales. Se conservaron los documentos anteriores de efra.biz.

## B. Encabezado

Clientes ACERCA, con subtítulo “Estado comercial, actividad y próxima acción”. Se elimina “Clientes y seguimiento”. Una barra alinea Seguimientos y Activaciones a la izquierda y + Crear cliente como acción primaria a la derecha.

## C. Filtros

Colapsados inicialmente mediante details/summary nativo, con contador de resultados y aviso de filtros aplicados. Se conservan Buscar cliente o contacto, Suscripción, Cobranza, Actividad, Vencen pronto, Próxima acción, Ordenar por, Filtrar y Limpiar. La semántica y los parámetros GET permanecen iguales.

## D. Columnas

1. Cliente: negocio y contacto principal, sin teléfono; Sin contacto cuando corresponde.
2. Plan / estado: plan y chip del estado efectivo existente.
3. Configuración: porcentaje real, barra compacta, etiqueta y pasos completados.
4. Actividad: antigüedad compacta de la actividad registrada; no representa inicio de sesión.
5. Próxima acción: seguimiento y activación pendientes, con fechas disponibles.
6. Cobranza: saldo y etiqueta compacta usando datos financieros existentes.
7. Renovación: fecha disponible y antigüedad cuando ya venció.
8. Acción: enlace Ver explícito.

Sin clientes se muestra un mensaje y Crear cliente; sin resultados de filtros se muestra el estado vacío correspondiente, sin una tabla grande vacía.

## E. Fila navegable

Enlace semántico expandido sobre la fila, con hover suave y foco visible. Se puede abrir mediante clic o Enter. Ver mantiene un enlace independiente. No se añadieron listeners ni un onclick sobre tr. Encabezados th, labels y estados textuales complementan el color.

## F. Paginación

Se conserva paginación del servidor de 20 registros y withQueryString. El pie informa el rango visible y el total. No se cargan cientos de clientes para paginar en el navegador. Se probó un inventario de 100 clientes y su quinta página en la base aislada de tests.

## G. Consultas

Medición de solicitudes del listado en tests aislados:

| Escenario | Antes | Después |
| --- | ---: | ---: |
| 2 clientes | 6 | 13 |
| Página de 20, inventario de 100 | 6 | 13 |

El incremento corresponde a la carga del progreso exacto de configuración, que las cards no mostraban como porcentaje. Las consultas se mantienen constantes al aumentar las filas; se cargan relaciones y comprobaciones por lote. Se retiraron conteos de recursos que la tabla no consume. Estas cifras son de fixtures completos en tests, no un perfil de latencia de producción.

## H. Validación visual

Revisada en localhost con los cuatro clientes actuales. En 1366, 1440 y 1920 px se ven las ocho columnas y los cuatro clientes en una pantalla. A 1000 px se conserva la tabla completa con scroll horizontal dentro de su contenedor, sin overflow horizontal general. No hay versión alternativa de cards ni columnas ocultas.

También se verificaron el clic sobre fila, Enter sobre el enlace, búsqueda por Café y navegación a Seguimientos y Activaciones.

## I. Tests

Suite PHPUnit completa, ejecutada por los cambios en servicios compartidos:

- Ejecutados: 378.
- Exitosos: 378.
- Fallidos: 0.
- Aserciones: 3,480.

Incluye cobertura existente de permisos, aislamiento, filtros, Seguimientos y Activaciones, además de los cuatro tests nuevos de Clientes V2. Los fixtures de 100 clientes usan SQLite en memoria y no se insertaron en la base normal. Se validó igualdad del progreso individual y por lote, incluyendo Agenda configurada. Pint y git diff --check sin errores.

## J. Base de datos

Sin migraciones. Sin cambios al esquema ni inserción de fixtures en la base normal. Sin cambios de reglas comerciales, billing, disponibilidad, permisos o multi-tenancy. Sin commit, push ni deploy.

## K. Fuera de alcance

- Selector Cards / Tabla.
- Subfiltros avanzados.
- Columnas configurables.
- Exportación.
- Acciones masivas.
- Optimización específica para móviles.
- Selector de tamaño de página y ordenamiento por encabezado.

Lista para revisión en `http://localhost/acerca/site/public/admin/clients`.
