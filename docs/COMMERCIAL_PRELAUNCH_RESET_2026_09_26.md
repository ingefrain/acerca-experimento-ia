# Reinicialización comercial local pre-MVP — 26/09/2026

Operación autorizada y completada exclusivamente en PostgreSQL local `acerca_dev`. Precios de pre-lanzamiento, modificables para ofertas futuras. No se contactó a Mercado Pago ni a otros entornos remotos.

## A. Inventario inmediatamente anterior

Se verificó dentro de la misma transacción de limpieza, con bloqueo de tablas para impedir cambios entre la consulta y los DELETE.

| Tabla | IDs / contenido |
|---|---|
| plans | 1: Pro, 799 MXN mensual; 2: Básico, 149 MXN mensual |
| plan_solutions | 2: plan 2 / microsite {}; 3: plan 2 / reviews {}; 4: plan 2 / smart-links {} |
| subscriptions | 1: organización 2 / plan 1; 2: organización 1 / plan 2; 3: organización 3 / plan 2; 4: organización 4 / plan 2. Manuales, vigentes y sin confirmación comercial |
| charges | 1: organización 2 / suscripción 1; 2: organización 1 / suscripción 2 |
| payments | 1: organización 2 / suscripción 1 / cargo 1 |
| subscription_solutions | 0 |
| billing_plan_versions, billing_operations, billing_events | 0 cada una |
| subscription_state_changes, failed_jobs | 0 cada una |

También se comprobaron seis soluciones, cuatro organizaciones, nueve usuarios, siete membresías y únicamente el job 6 en notifications, sin intentos ni reserva. Las FK reales permitían la secuencia payment → charges → subscriptions → plan_solutions → plans. Las inclusiones se eliminaron explícitamente, sin depender de borrados en cascada.

## B. Respaldo

Ruta exacta:

`C:\xampp\htdocs\acerca\site\storage\app\private\backups\commercial-demo-20260926-150735.json`

Incluye exclusivamente las seis tablas comerciales solicitadas; `subscription_solutions` estaba vacía. No incluye configuración, credenciales, usuarios, activaciones ni payloads de jobs. Se comprobó escritura íntegra mediante SHA-256 antes de eliminar. Está fuera de public y excluido de Git.

Registro detallado:

`C:\xampp\htdocs\acerca\site\storage\app\private\backups\commercial-reset-report-20260926-150736.json`

El script puntual local permanece en `storage/app/private/reset-commercial-20260926.php`, excluido de Git. Sus guardas rechazan el inventario actual; no sirve para volver a limpiar el catálogo nuevo.

## C. Registros eliminados

- payments: ID 1, una fila.
- charges: IDs 1 y 2, dos filas.
- subscriptions: IDs 1–4, cuatro filas.
- plan_solutions: IDs 2–4, tres filas.
- plans: IDs 1 y 2, dos filas.

Doce filas, conteos exactos verificados, en una transacción. Sin TRUNCATE, sin limpieza por CASCADE y sin reiniciar secuencias.

## D. Planes creados

Todos activos, MXN, mensuales y con prueba estándar de **30 días exactos**, no un mes calendario.

| ID | Plan / slug | Precio MXN | Periodo | Trial | Soluciones | Límites |
|---|---|---:|---|---|---|---|
| 3 | Presencia / presencia | 229 | Mensual | 30 días | reviews, smart-links, microsite | {} en las tres |
| 4 | Menú Esencial / menu-esencial | 129 | Mensual | 30 días | menu | branch_count=1; menu_views_monthly=1000 |
| 5 | Menú Negocio / menu-negocio | 229 | Mensual | 30 días | menu | branch_count=1; menu_views_monthly=5000 |
| 6 | Agenda / agenda | 349 | Mensual | 30 días | appointments | staff_count=3 |
| 7 | Conversión / conversion | 449 | Mensual | 30 días | menu, appointments, leads | menu: branch_count=1, menu_views_monthly=5000; appointments: staff_count=5; leads: {} |
| 8 | Pro / pro | 649 | Mensual | 30 días | Las seis | menu: branch_count=3, menu_views_monthly=20000; appointments: staff_count=10; restantes: {} |

Quince inclusiones, generadas mediante `CommercialTerms::savePlan` y los validadores existentes. No se trasladaron las inclusiones demo. `PrelaunchPlanCatalog` contiene esta matriz inicial y rechaza sobrescribir planes existentes.

La única fuente del trial continúa siendo `config/mercadopago.php`, ahora con valor 30. Las nuevas suscripciones manuales en estado Prueba guardan `trial_ends_at` y `renews_at` a inicio + 30 días en UTC. El formulario explica que la prueba determina esa fecha de renovación. No se modificaron gateway, webhooks ni Link de Pago. Las versiones de Mercado Pago conservan el trial que se fijó al crearlas; sólo se verificó con HTTP simulado.

## E. Asignación de organizaciones

| Organización | Recursos conservados | Plan asignado | Suscripción |
|---|---|---|---:|
| 1 — Café Acerca | 1 Smart Link, 1 micrositio, 1 menú | Pro | 5 |
| 2 — Barbería Acerca | 3 servicios, 2 profesionales, 24 horarios, 1 cita | Agenda | 6 |
| 3 — Emiliano | Sin recursos de módulos | Presencia, para iniciar onboarding | 7 |
| 4 — Barber Shop | 1 profesional | Agenda, para continuar configuración | 8 |

Café permite probar Pro con tres familias de recursos existentes. Las barberías aprovechan Agenda. No se asignó un plan Menú exclusivamente a una barbería o a una organización vacía para cumplir una cobertura artificial. Menú Esencial, Menú Negocio y Conversión existen sin suscripción local; todos fueron contratados y validados en pruebas aisladas. La cobertura local de un plan Menú independiente queda pendiente de disponer de otra organización apropiada.

## F. Snapshots

Las cuatro suscripciones se crearon únicamente mediante `BillingService`, que aplicó once filas de `subscription_solutions` mediante `CommercialTerms`. Verificados precio, moneda, periodo, nombres, versión 1 y límites exactos.

- Estado: trial, manual y vigente.
- Inicio: 26/09/2026 00:00 America/Mexico_City (06:00 UTC).
- Fin de prueba y renovación: 26/10/2026 00:00 America/Mexico_City (06:00 UTC).
- Duración: 2,592,000 segundos, exactamente 30 días.
- `commercial_terms_confirmed_at`: 26/09/2026 15:07:36 UTC.
- `commercial_terms_confirmed_by`: NULL; ejecución autorizada por consola, sin usuario web autenticado. No se suplantó una cuenta ni se registró aceptación del cliente.
- `usage_timezone`: America/Mexico_City.

Las pruebas cambian precios, inclusiones, límites y duración predeterminada después de contratar y verifican que los contratos permanecen iguales. Se prueba también un fallo durante la creación del snapshot: revierte la nueva suscripción y conserva vigente la anterior.

## G. Onboarding

Deriva de `subscription_solutions`, sin `setup_modules`. Verificado para los seis planes en aislamiento:

- Presencia: reviews, smart-links, microsite.
- Ambos Menú: menu.
- Agenda: appointments.
- Conversión: menu, appointments, leads.
- Pro: las seis soluciones.

Las cuatro asignaciones locales devolvieron exactamente sus soluciones contratadas. No se alteraron verificaciones ni recursos para simular configuración completa.

## H. Pruebas

| Validación final | Ejecutadas | Exitosas | Fallidas | Aserciones |
|---|---:|---:|---:|---:|
| Suite completa aislada, SQLite en memoria | 374 | 374 | 0 | 3450 |
| Concurrencia de facturación PostgreSQL, esquema temporal aislado | 1 | 1 | 0 | 26 |
| Total final | 375 | 375 | 0 | 3476 |

Además, la ejecución preliminar focalizada pasó 51 pruebas / 631 aserciones; no se suma otra vez a la cobertura final. Pint pasó para los cinco archivos PHP de esta entrega. `git diff --check` sin errores; sólo aviso preexistente de normalización CRLF en plans.blade.php.

No se ejecutaron migraciones contra las tablas normales durante esta entrega. Tests con vistas compiladas en carpeta temporal y correos/proveedor simulados.

## I. Estado final local

- commercial_solutions: 6, mismos IDs 1–6.
- plans: 6, IDs 3–8.
- plan_solutions: 15.
- subscriptions: 4, IDs 5–8.
- subscription_solutions: 11.
- charges y payments: 0.
- billing_plan_versions, billing_operations, billing_events, subscription_state_changes y failed_jobs: 0.
- Ningún ID comercial demo autorizado permanece.

Se comparó el contenido completo, mediante hashes en memoria, de las **38 tablas restantes** antes y después dentro de la transacción: idéntico. Incluye organizaciones, usuarios, membresías, servicios, profesionales, horarios, citas, menús y sus hijos, micrositios y enlaces, Smart Links, leads, activaciones, jobs, configuración almacenada y migraciones. Job 6 intacto. No se manipularon archivos de recursos, .env, APP_KEY ni SMTP.

Sin migraciones nuevas. Sin commit, push ni deploy. Sin operaciones remotas.

## J. Pendientes

Enforcement de módulos y límites, tracking de uso, soft limits, hardware NFC y cargos únicos, Mercado Pago remoto y Link de Pago. No se implementaron contadores, cobros por excedente ni upgrades automáticos.

## Archivos de esta entrega

- `app/Services/PrelaunchPlanCatalog.php` — matriz inicial y creación validada.
- `app/Services/BillingService.php` — fechas contractuales del trial manual.
- `config/mercadopago.php` — duración central de 30 días.
- `resources/views/admin/saas/client-subscription.blade.php` — explicación del trial al asignar.
- `tests/Feature/PrelaunchPlanCatalogTest.php` — matriz, snapshots, onboarding, aislamiento y rollback.
- `tests/Feature/MercadoPagoTest.php` — trial estándar y conservación de versiones con HTTP simulado.
- `docs/COMMERCIAL_PRELAUNCH_RESET_2026_09_26.md` — este informe.

El resto de cambios que ya existían en el workspace se conservaron.
