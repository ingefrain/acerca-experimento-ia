# efra.biz — normalización comercial pre-MVP

Ejecución autorizada del 26/09/2026, iniciada a las 16:18:02 UTC (10:18:02 Ciudad de México). Resultado técnico: **completada y confirmada en la base**. El despliegue previo fue realizado por el usuario en Plesk; esta operación no realizó deploy, commit ni push.

## A. Versión desplegada

- Rama del repositorio Plesk: `feature/mercadopago`.
- Commit: `b15a4c3e59b5f25ae2b5f7e32659bfab9ae950eb`.
- Comparación de archivos versionados, excluyendo vistas compiladas: 492 coincidentes, cero diferentes, cero ausentes.
- Se verificaron además los hashes del código de modelos, servicios, catálogo, onboarding, configuración del trial y las dos migraciones.
- `httpdocs` no tiene `.git`: despliegue por copia desde el repositorio bare de Plesk.

## B. Entorno efectivo

| Variable | Valor verificado |
|---|---|
| APP_ENV | production |
| APP_DEBUG | false |
| APP_URL | https://efra.biz |
| DB_CONNECTION | pgsql |
| DB_DATABASE | acerca_sandbox |
| DB_HOST | 127.0.0.1 |

Se comprobó la identidad de la base antes de limpiar cachés para impedir que una configuración antigua apuntara a otro entorno. Luego se ejecutó el optimize:clear inicial solicitado y se verificó nuevamente la configuración efectiva. La aplicación se ejecutó como `efrabiz`, en `/var/www/vhosts/efra.biz/httpdocs`, usando `/opt/plesk/php/8.2/bin/php`. No se cambió .env, APP_KEY, SMTP ni APP_ENV.

## C. Migraciones antes y después

Antes: 23 Ran y únicamente las dos esperadas Pending.

| Migración | Antes | Después |
|---|---|---|
| 2026_09_25_000001_create_commercial_catalog | Pending | Ran, batch 5 |
| 2026_09_26_000001_remove_setup_modules_from_organizations | Pending | Ran, batch 5 |

Se ejecutó la migración con force mediante Artisan. Después: **25 Ran, ninguna pendiente**. Customer confirmation de Agenda ya estaba aplicada, batch 4, y no se repitió.

## D. Respaldo

Ruta remota exacta:

`/var/www/vhosts/efra.biz/httpdocs/storage/app/private/backups/efra-commercial-before-20260926-161803.json`

Archivo privado, fuera de public, permisos 0600. Contiene el plan 1, suscripción 1, cargo 1, las colecciones comerciales vacías correspondientes y la selección anterior de `setup_modules` de la organización 1. Se creó **antes de migrar y antes de eliminar registros** y se verificó su integridad mediante SHA-256. No contiene credenciales ni configuración secreta.

## E. Registros demo eliminados

Se revalidó el inventario tras las migraciones y dentro de la transacción con las tablas bloqueadas. Las FK coincidieron con lo esperado.

1. `charges.id=1`: una fila.
2. `subscriptions.id=1`: una fila.
3. `plans.id=1`: una fila.

Tres filas en total, conteos comprobados. `payments` estaba y sigue vacío. No se usó TRUNCATE, borrado por CASCADE, migrate:fresh ni reinicio de secuencias. La creación y validación del catálogo y del contrato se completó dentro de la misma transacción comercial antes del commit.

## F. Soluciones creadas

| ID | Solución | Slug | Capa |
|---:|---|---|---|
| 1 | Reseñas NFC | reviews | adquisicion |
| 2 | Smart Links | smart-links | adquisicion |
| 3 | Micrositio | microsite | adquisicion |
| 4 | Menú digital | menu | conversion |
| 5 | Agenda | appointments | conversion |
| 6 | Leads | leads | conversion |

Todas activas. Se utilizó `CommercialCatalogInitializer`, dentro del ejecutor con guardas explícitas para efra.biz y acerca_sandbox. No se utilizó `commercial:initialize-local` ni se retiraron sus protecciones.

## G. Planes creados

Todos activos, moneda MXN, periodicidad mensual y trial estándar de 30 días desde la fuente central `config('mercadopago.trial_days')`.

| ID | Plan | Precio MXN/mes | Trial | Soluciones | Límites |
|---:|---|---:|---|---|---|
| 2 | Presencia | 229 | 30 días | reviews, smart-links, microsite | {} en las tres |
| 3 | Menú Esencial | 129 | 30 días | menu | branch_count=1, menu_views_monthly=1000 |
| 4 | Menú Negocio | 229 | 30 días | menu | branch_count=1, menu_views_monthly=5000 |
| 5 | Agenda | 349 | 30 días | appointments | staff_count=3 |
| 6 | Conversión | 449 | 30 días | menu, appointments, leads | menu: branch_count=1, menu_views_monthly=5000; appointments: staff_count=5; leads: {} |
| 7 | Pro | 649 | 30 días | Las seis | menu: branch_count=3, menu_views_monthly=20000; appointments: staff_count=10; restantes: {} |

Se utilizó `PrelaunchPlanCatalog`, que delega inclusiones a `CommercialTerms` y sus validadores. Quedaron 15 inclusiones. Se verificaron nombres, precios, moneda, periodicidad, estado, versiones e inclusiones exactas de las seis ofertas.

## H. Suscripción de organización 1

- ID de suscripción: **2**.
- Plan: **Pro, ID 7**.
- Precio: **649 MXN mensual**.
- Estado: trial, manual y vigente.
- Inicio: 26/09/2026 00:00 Ciudad de México, 06:00 UTC.
- Fin de trial y renovación: 26/10/2026 00:00 Ciudad de México, 06:00 UTC.
- Duración: **30 días exactos**, 2,592,000 segundos.
- Creada exclusivamente mediante `BillingService`; no se insertaron snapshots manualmente.
- No se creó ningún menú ni recurso funcional adicional.

## I. Snapshots

Seis snapshots, IDs 1–6, con los nombres de la tabla de soluciones, `limits_schema_version=1` y condiciones de Pro:

| Solución | Límites |
|---|---|
| reviews | {} |
| smart-links | {} |
| microsite | {} |
| menu | branch_count=3, menu_views_monthly=20000 |
| appointments | staff_count=10 |
| leads | {} |

- `usage_timezone`: America/Mexico_City.
- `commercial_terms_confirmed_at`: 26/09/2026 16:18:03 UTC.
- `commercial_terms_confirmed_by`: NULL, al ser una operación de consola sin usuario web autenticado. No se suplantó una cuenta ni se registró aceptación del cliente.
- Las fechas del trial quedaron almacenadas en la suscripción; el valor central no se consulta para recalcular contratos existentes.

## J. Onboarding

`OnboardingProgressService::contractedSolutions` devolvió exactamente reviews, smart-links, microsite, menu, appointments y leads desde `subscription_solutions` para la organización 1.

La columna `organizations.setup_modules` ya no existe. Su contenido previo quedó en el respaldo. No se marcaron verificaciones de onboarding como completadas ni se rellenó configuración funcional artificialmente.

## K. Cachés

Después del commit comercial, sin errores:

- optimize:clear.
- config:cache.
- route:cache.
- view:cache.

Se comprobó que la configuración compilada conservó production, debug false y https://efra.biz, y que el trial efectivo es 30. .env conservó el mismo hash.

## L. Workers

Se ejecutó status y se verificó para ambos: usuario efrabiz, directorio del sandbox, PHP esperado y cola correspondiente. Sólo después se reiniciaron.

| Servicio | Antes | Después |
|---|---|---|
| efra-sandbox-billing.service | active | active |
| efra-sandbox-notifications.service | active | active |

Sin modificar unit files. Se repitieron las lecturas de conteos y configuración después de reiniciar: coincidieron con el resultado esperado.

## M. Conteos finales

| Tabla | Conteo |
|---|---:|
| commercial_solutions | 6 |
| plans | 6 |
| plan_solutions | 15 |
| subscriptions | 1 |
| subscription_solutions | 6 |
| charges | 0 |
| payments | 0 |
| billing_plan_versions | 0 |
| billing_operations | 0 |
| billing_events | 0 |
| subscription_state_changes | 0 |
| jobs | 0 |
| failed_jobs | 0 |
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

Se comparó el contenido de **34 tablas protegidas** mediante hashes, excluyendo la retirada autorizada de setup_modules del contenido de organizations. También se conservaron los hashes de los **3 archivos de storage/app/public**. Caché y registro de migraciones se excluyeron de la comparación por los cambios expresamente autorizados.

## N. Incidencias y validación por interfaz

No hubo incidencias en entorno, versión, migraciones, inventario, respaldo, transacción, cachés ni workers. El resultado estructurado indica `completed=true`, `data_committed=true` y verificación posterior a reinicio correcta.

La navegación a https://efra.biz/admin redirigió correctamente al formulario de login. El formulario se muestra sin errores visibles y conserva el texto «* Campos obligatorios.».

El usuario inició sesión y se completó la revisión autenticada en una pestaña separada, sin enviar formularios ni crear registros:

| Comprobación por interfaz | Resultado |
|---|---|
| Login | Sesión interna abierta correctamente por el usuario |
| Dashboard | Un trial, saldo cero, sin errores visibles |
| Configuración → Soluciones | Seis soluciones activas, tres de Adquisición y tres de Conversión; revisión visual correcta |
| Planes | Seis ofertas con precios, inclusiones y límites esperados; texto de 30 días de prueba |
| Organización 1 | Ficha y secciones disponibles |
| Plan Pro | Suscripción vigente en Prueba, $649 MXN mensual y renovación 26/10/2026 |
| Soluciones contratadas | Seis nombres, 3 sucursales, 20,000 vistas mensuales, 10 profesionales y zona contractual America/Mexico_City |
| Onboarding | Seis enlaces de configuración; 68%, cuatro de seis pasos completos, configuración y comprobaciones pendientes conservadas |
| Agenda | Tres citas; navegación Citas / Calendario / Configuración presente; setup de organización 1 carga correctamente |
| Micrositios | Un registro, sin errores visibles |
| Smart Links | Un registro, sin errores visibles |
| Leads | Tres registros, sin errores visibles |

El onboarding pendiente no es una falla de normalización: no se crearon menús ni se marcaron verificaciones artificialmente. La navegación autenticada genera actividad normal de sesión; la comprobación de integridad de datos funcionales se realizó antes de estas lecturas. No se pulsó ningún control de Mercado Pago.

No se activó enforcement, tracking, soft limits, upgrades ni excedentes. No se interactuó con Mercado Pago remoto, Link de Pago o acerca.mx. No se ejecutaron suites de pruebas sobre la base remota ni se crearon datos para probarla.

Resultado estructurado local, sin contraseña: `storage/app/private/local-password/normalize-result.json`. Scripts auxiliares y resultados permanecen fuera de public y excluidos de Git. No se publicó código adicional en el servidor.
