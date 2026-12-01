# Mercado Pago Billing Gateway V1 · Sandbox readiness

## Alcance y auditoría inicial

Trabajo local sobre `feature/mercadopago`, partiendo de `adce0cb` y un árbol limpio. No se hizo commit ni despliegue. No se modificaron el `.env`, PostgreSQL remoto, DNS, SSL o Plesk. No se agregaron paquetes.

Se revisaron `Plan`, `Subscription`, `Charge`, `Payment`, `BillingService`, `SubscriptionStatusService`, las migraciones SaaS, rutas y autorización administrativa, contexto de organización, Client Operations y pruebas existentes.

El núcleo local conserva sus responsabilidades:

- **Plan:** catálogo editable. Las versiones externas conservan los precios históricos.
- **Subscription:** condiciones contratadas y acceso comercial. La autorización del proveedor no demuestra que haya un pago.
- **Charge:** obligación de pago; una factura/periodo recurrente produce un cargo.
- **Payment:** dinero recibido. Los intentos pendientes, rechazados o cancelados no se contabilizan.
- **BillingService:** continúa atendiendo pagos manuales. Se impide sustituir un contrato automático que aún puede cobrar o tiene cobertura vigente, y editar manualmente sus fechas.
- **SubscriptionStatusService / ClientOperationsQuery:** mantienen el comportamiento manual y la misma precedencia de estados, incorporando la cobertura y gracia automáticas.
- **AgendaTransaction:** se reutiliza el bloqueo por organización para serializar cambios financieros. El adaptador HTTP nunca se ejecuta dentro de ese bloqueo.

## Arquitectura

```text
super_admin → BillingOperations → BillingGateway → Mercado Pago
                    ↓
            billing_operations / billing_plan_versions

POST /webhooks/mercadopago
  → estructura + firma
  → billing_events durable
  → respuesta 200 + job en cola persistente
  → MercadoPagoEventProcessor
  → consultar API / verificar cuenta y correlaciones
  → transacción corta por organización
  → Subscription / Charge / Payment + evento procesado
```

`BillingGateway` se resuelve mediante el contenedor a `MercadoPagoBillingGateway`. Implementa `createPlan`, `getPlan`, `createSubscription`, `getSubscription`, `updateSubscription`, `getAuthorizedPayment`, `getPayment`, `findInvoiceByPayment` y `getAccount`.

Se usa el cliente HTTP de Laravel, host fijo `https://api.mercadopago.com`, identificadores validados, redirecciones HTTP deshabilitadas, timeout de conexión de 5 segundos y total de 15. El adaptador no registra dinero ni decide acceso comercial. No se añadió SDK.

## Configuración y barreras de sandbox

`.env.example` contiene únicamente estas claves y valores no sensibles:

```dotenv
MERCADOPAGO_ENABLED=false
MERCADOPAGO_ACCESS_TOKEN=
MERCADOPAGO_WEBHOOK_SECRET=
MERCADOPAGO_ENVIRONMENT=sandbox
MERCADOPAGO_ACCOUNT_ID=
MERCADOPAGO_BACK_URL=
MERCADOPAGO_SANDBOX_ORGANIZATION_IDS=
MERCADOPAGO_QUEUE_CONNECTION=billing_database
```

- `enabled=false` es el estado inicial. Activar sólo para ejecutar pruebas deliberadas.
- `ACCOUNT_ID` es nullable en el esquema para compatibilidad, pero **obligatorio al operar esta implementación**: debe ser el ID numérico del vendedor de prueba.
- Antes de operar/procesar se consulta `/users/me` y se exige el ID configurado y el tag `test_user`. Una cuenta real se rechaza aunque la configuración diga `sandbox`.
- `SANDBOX_ORGANIZATION_IDS` es una lista explícita de IDs locales separados por comas. No incluir clientes reales. También se exige en local/testing.
- `BACK_URL` debe ser HTTPS, sin credenciales incrustadas, por ejemplo la URL administrativa de la instalación de pruebas. No es prueba de pago ni activa acceso.
- Se reconocen los ámbitos `sandbox` y `production`, pero **las mutaciones remotas y la aplicación financiera productivas están bloqueadas en V1**. Cambiar el valor de la variable no abre el cobro real.
- Se exige `live_mode=false` al aplicar un pago. Si un recurso de prueba del proveedor no cumple esta condición, quedará para revisión; no se relaja el control automáticamente.
- Los cuatro recursos externos, las versiones, las operaciones y los eventos conservan proveedor, entorno y cuenta. No se reutilizan IDs entre ámbitos.

`config/acerca.php` centraliza `billing_grace_days=10`. `config/mercadopago.php` define `trial_days=10`, cola y configuración del adaptador. Cambiar la gracia afecta a los siguientes periodos confirmados; no reescribe las fechas históricas.

## Migración incremental y modelos

Archivo nuevo: `2026_09_20_000001_add_billing_gateway.php`. No se editaron migraciones anteriores. No sincroniza planes ni cobra nada al migrar.

| Tabla/modelo | Incorporación |
| --- | --- |
| `billing_plan_versions` / `BillingPlanVersion` | Plan local, ámbito, ID externo, versión, importe, moneda, intervalo, `trial_days`, activo y timestamps. Una versión activa por plan/ámbito. |
| `subscriptions` / `Subscription` | `billing_mode` manual por defecto; ámbito; versión e ID de suscripción externos; estado y referencia externa; `provider_updated_at`, `provider_next_payment_at`, `paid_through`, `trial_ends_at`, `grace_ends_at`, `cancel_at_period_end`, `cancel_requested_at`, `cancelled_at`, `last_synced_at`. |
| `charges` / `Charge` | `kind` manual por defecto (preparado también para subscription/onboarding), periodo, ámbito, factura y estado/fecha externos. |
| `payments` / `Payment` | `origin` manual por defecto, ámbito, ID/estado/fecha del pago externo. |
| `billing_operations` / `BillingOperation` | UUID, organización/suscripción/versión, ámbito, tipo, estado, clave única, recurso externo, solicitud sanitizada JSONB, intentos, próximo intento, error controlado y finalización. Organización nullable porque sincronizar el catálogo global no pertenece a un cliente. |
| `billing_events` / `BillingEvent` | Ámbito, organización por resolver, ID del evento, clave única, topic, acción, recurso, payload limitado JSONB, estado, intentos, disponibilidad, error y fechas. |

Las FK financieras restringen borrado. `Plan::billingVersions()` y `Subscription::providerPlanVersion()` conectan los modelos; las nuevas operaciones y eventos usan el patrón de tenant existente. Los workers limpian temporalmente el contexto de navegador y resuelven explícitamente la organización por referencias locales verificadas.

SQLite reconstruye tablas al añadir/quitar determinadas FK; la migración restaura explícitamente el índice parcial `subscriptions_one_current` para conservar el historial. PostgreSQL mantiene el índice existente. Se probaron migración y rollback en un esquema PostgreSQL aislado.

## Sincronizar planes y comenzar una prueba

1. Ejecutar localmente `php artisan migrate` y configurar las variables de prueba fuera del repositorio.
2. Iniciar sesión como `super_admin` y abrir `/admin/plans`.
3. Crear/elegir un plan activo, MXN, precio positivo y periodo mensual o anual.
4. Pulsar **Sincronizar con Mercado Pago**. La casilla de prueba genera `free_trial` de 10 días. El intervalo anual usa frecuencia de 12 meses; mensual usa 1 mes.
5. Se muestra la versión, su precio y sólo los últimos seis caracteres del ID externo. Repetir una sincronización sin cambios devuelve la misma operación. Cambiar precio/intervalo/prueba crea otra versión y preserva la anterior.
6. Crear una organización exclusivamente de prueba, sin un contrato que aún tenga cobertura/renovación vigente, e incluir su ID en la lista autorizada.
7. En el detalle del cliente, abrir **Mercado Pago · Pruebas** (`/admin/organizations/{id}/mercadopago`).
8. Seleccionar la versión e introducir email del comprador de prueba y **token efímero ya generado por Mercado Pago**. Nunca escribir PAN/CVV en ACERCA.
9. El POST crea una `billing_operation`, usa su UUID como `external_reference` y guarda el ID remoto. No crea un Payment ni sustituye la suscripción comercial por una respuesta `authorized`.
10. El primer pago aprobado, relacionado con factura y contrato verificados, activa la suscripción automática y contabiliza cargo/pago. El cambio a otro plan requiere cancelar la renovación y esperar al siguiente ciclo; no hay prorrateo ni cambio programado automático.

El token y el email del formulario no quedan en `request_data`, cola, eventos, logs ni old input. No existe checkout público ni formulario de captura de tarjeta.

### Operaciones y resultados inciertos

Tipos: `create_plan`, `create_subscription`, `cancel_subscription`, `sync_subscription`.

Estados: `pending`, `processing`, `completed`, `failed`, `uncertain`. `completed` significa que terminó esa operación remota, **no que exista un pago**.

Se guarda la intención antes de llamar al proveedor. Se envía `X-Idempotency-Key`, pero no se supone que todos los endpoints de suscripción ofrezcan las mismas garantías que Payments. Un timeout puede haber creado el recurso: **no se repite automáticamente un POST incierto**. Errores HTTP definitivos 400/401/403/404/422 quedan como `failed`; una nueva operación de suscripción requiere un nuevo envío explícito con token válido.

Si se identificó el recurso creado en el panel/API de Mercado Pago:

```sh
php artisan billing:recover-operation UUID_DE_OPERACION ID_REMOTO
```

El comando sólo consulta. Comprueba vendedor, ámbito, condiciones y correlación antes de guardar la referencia. Para planes, la descripción externa incluye el UUID de la operación; para suscripciones se verifica `external_reference`. Un webhook verificado también puede recuperar la referencia de una creación cuya respuesta se perdió.

La cancelación envía `status=cancelled` al proveedor para detener futuros cobros, pero conserva acceso hasta `paid_through`. Si quedó incierta, repetir la acción primero consulta el contrato remoto; sólo repite el PUT si es necesario. No hace reembolsos.

## Webhook, firma e inbox durable

Endpoint: **POST `/webhooks/mercadopago`**. No requiere sesión. La excepción CSRF se limita a esa ruta; login y rutas administrativas conservan CSRF.

Topics admitidos:

- `payment`
- `subscription_authorized_payment`
- `subscription_preapproval`
- `subscription_preapproval_plan`

Se valida estructura y tamaño (máximo 16 KiB). `data.id` debe existir **en la query original** y coincidir con el cuerpo. Se lee `QUERY_STRING` para evitar que PHP transforme el punto en `_`, y se rechazan claves duplicadas.

Firma HMAC-SHA256 con el secreto de Webhooks y el manifiesto:

```text
id:{data.id_normalizado};request-id:{x-request-id};ts:{ts};
```

Se extraen `ts` y `v1` de `x-signature`, se normaliza el identificador alfanumérico a minúsculas y se compara con `hash_equals`. Se requieren los tres componentes en este endpoint. No se aplica una ventana corta de antigüedad: los reintentos legítimos pueden llegar más tarde. El replay se controla con el inbox y las restricciones financieras; se vuelve a consultar el recurso autorizado, sin creer los importes del cuerpo recibido.

La implementación sigue la [documentación oficial de Webhooks](https://www.mercadopago.com.mx/developers/es/docs/subscriptions/additional-content/your-integrations/notifications/webhooks) y el [validador oficial de referencia](https://github.com/mercadopago/sdk-php/blob/master/src/MercadoPago/Webhook/WebhookSignatureValidator.php), sin instalar el SDK.

Después de guardar el evento se responde 200; no se llama a la API durante ese request. Si falla la persistencia no se confirma la recepción. Si falla la cola, el evento sigue disponible en BD para recuperación.

El payload sólo conserva identificadores, topic/acción y estados necesarios. No se guarda el cuerpo completo ni datos de tarjeta. La organización, importe, moneda y cuenta se resuelven desde las referencias locales y las respuestas autenticadas.

### Worker y recuperación

Se reutiliza la tabla Laravel `jobs` mediante la conexión `billing_database`, cola `billing`, `retry_after=180`. Funciona incluso si el `QUEUE_CONNECTION` general es `sync`.

```sh
php artisan queue:work billing_database --queue=billing --timeout=90 --tries=8 --sleep=3
php artisan billing:retry-events
```

Estados de evento: `received`, `processing`, `processed`, `failed`, `ignored`. El claim es atómico, con lease de dos minutos e intentos; un proceso antiguo no puede finalizar el evento después de perder su lease. Hay backoff limitado, y el comando recupera eventos no despachados, fallidos o abandonados. No se añade un scheduler completo.

Para consultar otra vez un recurso, aunque un evento anterior haya terminado cuando el pago estaba pendiente:

```sh
php artisan billing:sync-resource payment ID_DE_PAGO
php artisan billing:sync-resource subscription_authorized_payment ID_DE_FACTURA
php artisan billing:sync-resource subscription_preapproval ID_DE_SUSCRIPCION
```

Eso crea otro evento de consulta y reutiliza el mismo procesador. También existe **Consultar estado remoto** en las operaciones internas de suscripción. Una consulta de contrato no demuestra ni recupera por sí sola todos sus pagos: para un pago faltante se debe consultar el pago/factura correspondiente. Una reconciliación futura puede invocar el inbox/procesador con una nueva identidad de consulta.

## Procesamiento e idempotencia

Antes de bloquear la organización se consultan cuenta, recurso, contrato y factura/pago necesarios. Los eventos de pago resuelven su factura mediante la [búsqueda oficial por `payment_id`](https://www.mercadopago.com.mx/developers/en/reference/online-payments/subscriptions/authorized-payment-search/get), y después consultan los recursos por ID. Se verifica la cadena:

```text
pago → factura → preapproval → UUID de operación → organización + versión local
```

Una coincidencia de email no resuelve un tenant. Se validan IDs, cuenta, entorno, importe en centavos, moneda, frecuencia, precio histórico y consistencia del contrato/cargo local.

| Nivel | Protección |
| --- | --- |
| Evento | `deduplication_key` única por ámbito/topic/recurso/identidad del evento; claim y lease. |
| Dinero | Índice único por proveedor/entorno/cuenta/`provider_payment_id`. |
| Factura | Índice único por proveedor/entorno/cuenta/`provider_invoice_id`. |
| Ciclo | Índice por suscripción/`period_start` y detección de periodos superpuestos dentro del bloqueo de organización. |
| Contrato/plan | IDs externos únicos por ámbito; una suscripción local vigente por organización; versiones numeradas y una activa por plan/ámbito. |

Los índices usan `COALESCE(provider_account_id, '')` para impedir duplicados por cuentas NULL incluso en PostgreSQL 14. Se verifican con PostgreSQL real y con SQLite.

`paid_through` se calcula desde la fecha de débito de la factura, normalizada al día UTC, y el intervalo contratado. Se conserva el día de anclaje de la primera factura conocida para fines de mes y años bisiestos. No se suma un mes a la fecha de llegada del webhook. Una factura antigua no reduce cobertura y una repetida no la extiende. Ajustes especiales de calendario del proveedor quedan fuera de V1 y deben revisarse si generan periodos superpuestos.

Los estados remotos anteriores a `provider_updated_at` no pisan estados más recientes. El estado local se deriva de cobertura vigente, prueba vigente, cancelación y gracia; una autorización o pausa remota no amplía el periodo pagado.

## Manual, automático, pruebas y gracia

- Las filas existentes mantienen `billing_mode=manual`, `kind=manual`, `origin=manual`; referencias nullable.
- Los pagos manuales conservan su flujo, validación de saldo e idempotencia.
- En automático: cobertura vigente → active; al terminar → past_due hasta `grace_ends_at`; después → expired. La suspensión explícita conserva precedencia.
- Una cancelación confirmada conserva cobertura pagada y termina el acceso al finalizar ésta; no añade días de gracia por cancelación.
- La arquitectura tiene `trial_ends_at` y planes remotos con `free_trial` de 10 días. **V1 no concede una prueba comercial local automáticamente por recibir `authorized` ni afirma haber validado el cargo al terminar el trial.** Esto debe comprobarse con credenciales de prueba antes de ampliar la activación. El trial manual existente sigue disponible.

## Credenciales y validación real de sandbox

1. Entrar en Mercado Pago Developers → Tus integraciones. Crear/elegir una aplicación.
2. Crear cuentas de prueba distintas para vendedor y comprador del país México. Consultar [cuentas de prueba](https://www.mercadopago.com.mx/developers/es/docs/your-integrations/test/accounts).
3. Obtener credenciales de la aplicación del **vendedor de prueba**. Según el panel, las credenciales de una cuenta de prueba pueden aparecer bajo “Producción”; eso no convierte a esa cuenta ficticia en un vendedor real. Este procedimiento está descrito en la [guía oficial de pruebas de Suscripciones](https://www.mercadopago.com.mx/developers/es/news/2023/11/16/Questions-on-how-to-test-your-integration--). Verificar su identidad/tag con el control incorporado; no usar un token de la cuenta comercial real.
4. Configurar access token e ID de ese vendedor en el `.env` local/instalación aislada. La Public Key, si se usa para tokenizar, corresponde a esa misma aplicación; no hace falta añadirla a ACERCA porque esta fase recibe un token efímero ya generado.
5. Usar una tarjeta y comprador de prueba de Mercado Pago. Generar el token siguiendo su documentación de [suscripciones con plan asociado](https://www.mercadopago.com.mx/developers/es/docs/subscriptions/integration-configuration/subscription-associated-plan). El número y CVV se envían directamente al proveedor, nunca a este formulario.
6. Configurar Webhooks en la aplicación con una URL HTTPS accesible de la instalación de prueba, habilitar los cuatro topics y guardar el secreto de firma.
7. Mantener `environment=sandbox`, autorizar sólo la organización demo, habilitar la integración y ejecutar el worker.
8. Probar plan mensual y anual, pago aprobado, rechazado, pendiente, reintento, notificación repetida y cancelación. Comprobar `billing_events`, operaciones, un único cargo/pago y cobertura. Referencia oficial: [prueba de compra de Suscripciones](https://www.mercadopago.com.mx/developers/en/docs/subscriptions/integration-test/payment-approval).

**No se utilizaron credenciales reales ni se ejecutaron compras remotas durante este trabajo.** La validación automatizada usa `Http::fake`. La compatibilidad final de la cuenta de prueba, tokenización, `live_mode`, entrega firmada de cada topic y ciclo de trial requiere la prueba real descrita arriba. Si el proveedor responde con otra semántica, detener la prueba y revisar el contrato; no quitar los controles para forzar su aceptación.

## Preparación futura del despliegue en Plesk

Esta sección es un procedimiento para ejecutar después de revisar y publicar el trabajo. No se ejecutó remotamente.

URL prevista del webhook: **`https://acerca.mx/webhooks/mercadopago`**. El código usa rutas/configuración; no hardcodea ese dominio como base de la API ni de la aplicación.

1. Revisar cambios, validar sandbox y publicar la versión aprobada. Confirmar explícitamente la rama/commit que desplegará Plesk; no asumir que `feature/mercadopago` ya es la rama productiva.
2. Hacer respaldo de BD y archivos antes de las migraciones. Mantener `MERCADOPAGO_ENABLED=false` para el primer despliegue.
3. Usar el flujo existente GitHub → repositorio interno de Plesk → Pull now → Deploy now. `httpdocs` puede ser una copia sin `.git`.
4. Entrar como `admin`, usar el usuario de la suscripción y PHP de Plesk:

```sh
ssh admin@74.208.238.103
sudo -u acercamx -H bash
cd /var/www/vhosts/acerca.mx/httpdocs
/opt/plesk/php/8.2/bin/php artisan down
```

Activar mantenimiento antes de Deploy now si hay tráfico. Conservar el paso de Composer habitual del despliegue; no hay dependencias nuevas que instalar por esta fase. La raíz pública sigue siendo `httpdocs/public`.

5. Configurar las variables en el entorno remoto de forma privada. Mantener `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://acerca.mx`. No copiar tokens a Git ni al chat. Para una futura prueba remota deliberada, usar vendedor demo, `environment=sandbox` y una organización demo autorizada; no clientes reales.
6. Aplicar y verificar con el ejecutable indicado:

```sh
/opt/plesk/php/8.2/bin/php artisan optimize:clear
/opt/plesk/php/8.2/bin/php artisan migrate --force
/opt/plesk/php/8.2/bin/php artisan migrate:status
/opt/plesk/php/8.2/bin/php artisan config:cache
/opt/plesk/php/8.2/bin/php artisan view:cache
/opt/plesk/php/8.2/bin/php artisan queue:restart
/opt/plesk/php/8.2/bin/php artisan up
```

7. Cuando se autorice la prueba remota, configurar un proceso persistente con las herramientas de supervisión disponibles en el VPS, ejecutado como `acercamx`, directorio `httpdocs`, con:

```sh
/opt/plesk/php/8.2/bin/php artisan queue:work billing_database --queue=billing --timeout=90 --tries=8 --sleep=3
```

8. Registrar el webhook y secreto en la aplicación de prueba de Mercado Pago; habilitar sólo al estar listo el worker y verificar un evento real firmado. Mantener separadas credenciales, secreto y cuenta de cualquier integración productiva futura.

No ejecutar `migrate:fresh` ni suites de tests sobre producción. Un rollback de esta migración elimina referencias/eventos/versiones externos; después de operar no debe utilizarse como reversión ordinaria sin respaldo y plan de conciliación. La prueba de rollback sólo usa un esquema efímero.

## Límites pendientes antes de cobro real

- No checkout público, autoservicio de clientes ni tokenización dentro de ACERCA.
- No cobro real: guardas de entorno y vendedor de prueba activas.
- No refunds/contracargos automáticos ni libro de ajustes. Un reverso queda `failed` con `financial_reversal_requires_review`; el pago original se conserva y los totales no reflejan ese reverso hasta una conciliación futura.
- Dos pagos externos distintos para un ciclo ya liquidado, discrepancias o periodos superpuestos se retienen para revisión. No se añade otro cobro/renovación ni se oculta el incidente. Requiere resolver el dinero excedente antes de considerar el sistema listo para producción.
- No prorrateo, cobros parciales automáticos, cuotas mixtas, importación masiva de contratos remotos ni migración de clientes manuales.
- No scheduler de conciliación completo. Hay inbox durable, reintentos y comandos explícitos reutilizables.
- El contrato local no cambia si otro administrador lo sustituyó mientras llegaba la confirmación externa.
- Cambiar credenciales/cuenta requiere conciliar primero los eventos pendientes de la cuenta anterior. El procesador nunca usa las nuevas credenciales para aplicar eventos de otro ámbito.
- La unicidad local y recuperación no prometen exactamente una creación remota tras errores de red; las creaciones inciertas se investigan por ID antes de cualquier nuevo POST.

## Validación y archivos

Resultado del cierre: **221 tests / 1,923 aserciones** en la suite normal; **1 test / 10 aserciones** de concurrencia Agenda en PostgreSQL; **1 test / 23 aserciones** de concurrencia, unicidad y migraciones Billing en PostgreSQL. Pint y `git diff --check` aprobados. Son 48 casos nuevos de Mercado Pago dentro de la suite normal, además de la prueba PostgreSQL separada. Se comprobaron 47 archivos: 28 nuevos y 19 modificados; `.env` sigue ignorado y no se modificaron migraciones existentes.

Comandos de cierre:

```sh
php artisan test --compact
php vendor/bin/phpunit -c phpunit.agenda-postgres.xml
php vendor/bin/phpunit -c phpunit.billing-postgres.xml
php vendor/bin/pint --dirty
php vendor/bin/pint --test --dirty
git diff --check
```

La suite normal usa SQLite en memoria y HTTP simulado. La nueva prueba PostgreSQL crea un esquema aleatorio `billing_test_*`, migra allí y levanta dos procesos PHP con conexiones independientes. Comprueba contención real, una renovación, índices únicos (incluidas cuentas NULL), separación de ámbitos y rollback/reaplicación. Elimina únicamente ese esquema. La prueba de Agenda mantiene su configuración propia.

### Archivos nuevos

- `app/Billing/BillingGateway.php`
- `app/Billing/BillingFailure.php`
- `app/Billing/ProviderScope.php`
- `app/Billing/MercadoPagoBillingGateway.php`
- `app/Billing/BillingOperations.php`
- `app/Billing/BillingEventInbox.php`
- `app/Billing/MercadoPagoSignature.php`
- `app/Billing/MercadoPagoEventProcessor.php`
- `app/Console/Commands/RetryBillingEvents.php`
- `app/Console/Commands/RecoverBillingOperation.php`
- `app/Console/Commands/SyncBillingResource.php`
- `app/Http/Controllers/Admin/MercadoPagoController.php`
- `app/Http/Controllers/MercadoPagoWebhookController.php`
- `app/Jobs/ProcessMercadoPagoEvent.php`
- `app/Models/BillingPlanVersion.php`
- `app/Models/BillingOperation.php`
- `app/Models/BillingEvent.php`
- `config/mercadopago.php`
- `database/migrations/2026_09_20_000001_add_billing_gateway.php`
- `resources/views/admin/saas/mercadopago.blade.php`
- `resources/views/admin/saas/provider-status.blade.php`
- `phpunit.billing-postgres.xml`
- `tests/Feature/MercadoPagoTest.php`
- `tests/Feature/MercadoPagoDurabilityTest.php`
- `tests/BillingPostgres/BillingConcurrencyTest.php`
- `tests/Support/MercadoPagoFixtures.php`
- `tests/Support/billing-event-worker.php`
- `docs/MERCADOPAGO_V1.md`

### Archivos modificados

- `.env.example`
- `app/Http/Controllers/Admin/PlanController.php`
- `app/Http/Middleware/AuthorizeAdmin.php`
- `app/Models/Plan.php`
- `app/Models/Subscription.php`
- `app/Models/Charge.php`
- `app/Models/Payment.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/BillingService.php`
- `app/Services/SubscriptionStatusService.php`
- `app/Services/ClientOperationsQuery.php`
- `bootstrap/app.php`
- `config/acerca.php`
- `config/queue.php`
- `routes/web.php`
- `resources/views/admin/saas/plans.blade.php`
- `resources/views/admin/saas/organization-sections.blade.php`
- `resources/views/admin/saas/subscription.blade.php`
- `tests/Feature/SaasBillingTest.php` (se refuerza la comprobación HTTP de creación manual).
