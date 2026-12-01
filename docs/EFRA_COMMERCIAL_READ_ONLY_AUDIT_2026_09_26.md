# efra.biz — auditoría comercial de sólo lectura

Fecha de captura: 26/09/2026 15:51:41 UTC (09:51:41 Ciudad de México).

Se ejecutó como `efrabiz`, en `/var/www/vhosts/efra.biz/httpdocs`, con PHP `/opt/plesk/php/8.2/bin/php`. Base efectiva: `acerca_sandbox`, conexión PostgreSQL local al servidor. La transacción del inventario fue `REPEATABLE READ, READ ONLY`; PostgreSQL confirmó `transaction_read_only=on`. Para el proceso de estado de migraciones también se estableció `PGOPTIONS=-c default_transaction_read_only=on`.

No se ejecutaron migraciones, DELETE, seeders, deploy ni operaciones de Mercado Pago. No se accedió a acerca.mx. La contraseña se introdujo en el formulario local y se utilizó exclusivamente por stdin de SSH/sudo; no forma parte del informe ni de los archivos de resultados.

## Repositorio desplegado

| Elemento | Resultado |
|---|---|
| Rama HEAD del repositorio Plesk | feature/mercadopago |
| Último commit | 54516f6b14b644e78bf7db96a2dee11786b30998 |
| Fecha del commit | 24/09/2026 00:51:59 -06:00 |
| Versión de referencia | 54516f6 |
| Repositorio | /var/www/vhosts/efra.biz/git/laravel_f6e250 |
| Tipo | Bare; despliegue por copia |
| git status en httpdocs | No aplica: no contiene .git |
| Comparación contra HEAD | 461 archivos coincidentes, 0 distintos, 17 ausentes |
| Archivos ausentes | Exclusivamente vistas compiladas bajo storage/framework/views |
| PHP / Laravel | 8.2.33 / 12.69.2 |
| APP_ENV | production, aunque el sitio es sandbox |
| Configuración compilada | Sí |
| Trial efectivo | 10 días |

La evidencia vincula los archivos versionados presentes con 54516f6; no se afirma que exista un checkout limpio ni que se hayan inventariado todos los archivos adicionales no versionados. Las 17 ausencias corresponden a archivos generados, no a fuentes de aplicación o migraciones.

## A. Migraciones pendientes

Se ejecutó exactamente `/opt/plesk/php/8.2/bin/php artisan migrate:status`.

Resultado: **23 migraciones Ran y ninguna Pending entre los archivos actualmente desplegados**.

| Migración reciente | Estado remoto |
|---|---|
| 2026_09_21_000001_create_notifications_table | Aplicada, batch 3 |
| 2026_09_22_000001_create_legal_privacy_foundation | Aplicada, batch 3 |
| 2026_09_22_000002_add_client_setup | Aplicada, batch 3 |
| 2026_09_24_000001_add_customer_confirmation_to_agenda | Aplicada, batch 4 |
| 2026_09_25_000001_create_commercial_catalog | Archivo aún no desplegado ni migración aplicada |
| 2026_09_26_000001_remove_setup_modules_from_organizations | Archivo aún no desplegado ni migración aplicada |

Por tanto, hay **dos migraciones por incorporar respecto a la versión local**, aunque `migrate:status` remoto no puede mostrarlas como pendientes porque sus archivos todavía no existen allí. No se detectaron otras diferencias en la lista de migraciones local/remota.

## B. Datos comerciales actuales

| Tabla | Cantidad / estado | Detalle permitido |
|---|---:|---|
| commercial_solutions | NO EXISTE TODAVÍA | Requiere Commercial Catalog V1 |
| plan_solutions | NO EXISTE TODAVÍA | Requiere Commercial Catalog V1 |
| plans | 1 | ID 1, Acerca basico, slug basico, 179 MXN mensual, activo |
| subscriptions | 1 | ID 1, organización 1, plan 1, manual, activa y vigente, 179 MXN mensual |
| subscription_solutions | NO EXISTE TODAVÍA | Requiere Commercial Catalog V1 |
| charges | 1 | ID 1, organización 1, suscripción 1, 179 MXN, pending |
| payments | 0 | Sin pagos |
| billing_plan_versions | 0 | Sin versiones remotas registradas |
| billing_operations | 0 | Sin operaciones registradas |
| billing_events | 0 | Sin eventos registrados |
| subscription_state_changes | 0 | Sin cambios registrados |

Suscripción 1: inicio 20/09/2026 06:00 UTC; renovación 21/10/2026 06:00 UTC; sin fin, trial ni versión de proveedor asociados. No hay snapshots comerciales porque su esquema aún no existe.

Estos registros se consideran demo por la declaración del usuario de que todos los datos del sandbox son de prueba. El inventario muestra una relación comercial manual, sin pagos ni referencias a versiones de Mercado Pago; la base por sí sola no certifica su naturaleza demo.

## C. Datos funcionales que conservar

| Tabla | Conteo |
|---|---:|
| organizations | 1 |
| users | 2 |
| organization_user | 1 |
| smart_links | 1 |
| microsites | 1 |
| menus | 0 |
| leads | 3 |
| appointments | 3 |
| services | 1 |
| staff_members | 1 |

No se extrajeron nombres, emails, teléfonos, tokens ni otros datos personales.

`organizations.setup_modules` **todavía existe**: una organización tiene selección, ID **1**. No se alteró ni se imprimió su selección. La futura migración de retirada elimina esta columna, de modo que su contenido debe respaldarse y su retirada autorizarse expresamente junto con la actualización del modelo; no se debe presentar como un cambio que conserva literalmente toda la configuración anterior.

Deben conservarse también horarios, asignaciones, categorías/productos, enlaces de micrositios, archivos, activaciones, documentos y demás registros fuera de la capa comercial. Sus conteos no se solicitaron y no se inventan en esta auditoría.

## D. Jobs

- jobs: 0; no hay colas con registros pendientes o reservados.
- failed_jobs: 0.
- No se inspeccionaron payloads ni excepciones sensibles.
- No se ejecutó, eliminó, reintentó ni reinició ningún job o worker.

Esto describe las filas capturadas; no implica que los servicios de workers estén detenidos.

## E. Diferencias frente al local normalizado

| Aspecto | efra.biz auditado | Local normalizado |
|---|---|---|
| Referencia Git | 54516f6 | HEAD b15a4c3e59b5f25ae2b5f7e32659bfab9ae950eb, más cambios locales que deben revisarse antes de publicar |
| Migraciones disponibles/aplicadas | 23 | 25 |
| Soluciones comerciales | Tabla ausente | 6 |
| Planes | 1 demo, 179 MXN | 6 ofertas aprobadas |
| Inclusiones de plan | Tabla ausente | 15 |
| Suscripciones / snapshots | 1 / tabla ausente | 4 / 11 |
| Cargos / pagos | 1 / 0 | 0 / 0 |
| Trial predeterminado | 10 días | 30 días exactos |
| setup_modules | Existe; organización 1 con contenido | Retirado; onboarding desde snapshots |

Los conteos locales corresponden a la reinicialización local verificada anteriormente; no se copiaron datos locales al servidor. El número de organizaciones difiere, por lo que no procede trasladar las cuatro asignaciones locales al sandbox remoto.

## F. Propuesta exacta — NO EJECUTADA

1. Preparar y revisar una versión publicable del código normalizado y sus pruebas. El despliegue y la ejecución de migraciones requieren una fase posterior autorizada; no basta con volver a ejecutar migrate:status sobre la versión vieja.
2. Antes de cualquier cambio posterior, repetir este inventario y verificar identidad de efra.biz/acerca_sandbox, IDs, relaciones y FK. Si aparece cualquier pago, versión/operación/evento de facturación, cambio de estado, job u otro registro comercial nuevo, detenerse y adaptar la propuesta antes de continuar.
3. Generar un respaldo restringido del plan 1, suscripción 1 y cargo 1; incluir las otras tablas comerciales si llegaran a existir, previa revisión del cambio. Respaldar separadamente la selección legacy de setup_modules de la organización 1 antes de retirar la columna. Nunca incluir secretos en el reporte. Registrar conteos/hashes de datos protegidos y archivos para verificar conservación.
4. En una ventana autorizada y coordinada con el despliegue, incorporar el código y ejecutar sólo las dos migraciones faltantes en su orden: Commercial Catalog V1 y retirada de setup_modules. Conservar .env, APP_KEY, SMTP, datos funcionales y archivos. La configuración compilada deberá actualizarse posteriormente para que el trial efectivo sea 30; no cambiar APP_ENV a local para eludir guardas.
5. Con las tablas comerciales nuevas aún vacías, revisar otra vez las FK y bloquear/verificar el inventario dentro de una transacción. Para el inventario auditado, borrar explícitamente **cargo ID 1 → suscripción ID 1 → plan ID 1**, exactamente una fila en cada paso. No hay pagos ni snapshots/inclusiones que borrar. Si aparecieran, no añadirlos automáticamente a la limpieza. No tocar subscription_state_changes mediante cascada; debe seguir vacía. Sin TRUNCATE, CASCADE ni reinicio de secuencias. Ante cualquier diferencia de filas afectadas, rollback y detenerse.
6. En esa transacción, inicializar las seis soluciones por `CommercialCatalogInitializer` y las seis ofertas por `PrelaunchPlanCatalog`, usando `CommercialTerms` y sus validadores. Preparar para ello un ejecutor acotado a efra.biz/acerca_sandbox. **No ejecutar `commercial:initialize-local` en el servidor ni reutilizar el reset local**: están limitados a acerca_dev y a IDs diferentes. No usar seeders generales ni importar la base local.
7. Crear una única suscripción de prueba para organización **1**, proponiendo **Pro, 649 MXN mensual, trial de 30 días**, mediante `BillingService`. Es la oferta que cubre conjuntamente Smart Links, micrositio, leads y Agenda ya presentes; no es necesario crear un menú ni más organizaciones. Conservar su configuración funcional aunque existan pasos de onboarding pendientes. Registrar actor real cuando exista o NULL si la ejecución es por consola, sin atribuirla a otro usuario.
8. Validar antes del commit: 6 soluciones, 6 planes, 15 inclusiones, 1 suscripción nueva, 6 snapshots; 0 cargos y pagos; tablas de proveedor y cambios de estado vacías. Eliminar sólo los tres IDs comerciales antiguos. Nuevos IDs asignados por secuencia, sin predecirlos ni copiarlos del local. Confirmar nombre, precio, moneda, periodo, trial, metadatos, versión y límites de cada snapshot; onboarding con seis soluciones. Verificar que tablas funcionales y archivos se conservaron, salvo la retirada explícitamente aprobada de la columna legacy.
9. Tras la operación autorizada, verificar versión desplegada, migrate:status, configuración efectiva, navegación y aislamiento. No sincronizar planes, cobrar, ejecutar webhooks ni usar Link de Pago como parte de esta normalización.

### Ofertas propuestas

Todas mensuales en MXN, precios de pre-lanzamiento y prueba estándar de 30 días.

| Oferta | Precio | Soluciones / límites |
|---|---:|---|
| Presencia | 229 | reviews, smart-links, microsite; {} |
| Menú Esencial | 129 | menu: branch_count=1, menu_views_monthly=1000 |
| Menú Negocio | 229 | menu: branch_count=1, menu_views_monthly=5000 |
| Agenda | 349 | appointments: staff_count=3 |
| Conversión | 449 | menu: 1 sucursal y 5000 vistas/mes; appointments: 5 profesionales; leads: {} |
| Pro | 649 | Las seis; menu: 3 sucursales y 20000 vistas/mes; appointments: 10 profesionales; restantes: {} |

No se propone enforcement, tracking, soft limits, cobros por excedente ni cambios de permisos.

## Entrega y alcance

Resultado de la auditoría: completada. La propuesta anterior no se ejecutó. Sólo se generaron artefactos locales de auditoría; no se escribió un script en el servidor. El resultado estructurado sin credenciales está en `storage/app/private/local-password/result.json`, excluido de Git y fuera de public. Este informe es el único documento nuevo de entrega.

Sin commit, push ni deploy. Sin modificación de datos remotos ni de acerca.mx.
