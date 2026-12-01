# efra.biz — preparación de Mercado Pago sandbox

Fecha: 19 de septiembre de 2026, hora de Ciudad de México. Las marcas del log del servidor se muestran tal como están registradas.

## Resultado

El despliegue, PostgreSQL, las migraciones, la cola, el aislamiento de storage y el acceso administrativo fueron verificados. **Todavía no se puede ejecutar la primera operación de Mercado Pago:** faltan las credenciales del vendedor de prueba, el secreto del webhook, el ID de la cuenta y datos mínimos de catálogo/organización.

La integración permanece deshabilitada. No se hicieron llamadas a la API de Mercado Pago ni se iniciaron cobros, suscripciones remotas o sincronizaciones de planes.

## 1. Despliegue comprobado

| Elemento | Resultado |
| --- | --- |
| Dominio | https://efra.biz |
| Raíz Laravel | /var/www/vhosts/efra.biz/httpdocs |
| Document root | /var/www/vhosts/efra.biz/httpdocs/public |
| Usuario Linux | efrabiz |
| PHP | 8.2.33, /opt/plesk/php/8.2/bin/php |
| Handler Plesk | plesk-php82-fpm |
| Laravel | 12.69.2 |
| APP_ENV | production |
| APP_DEBUG | false |
| APP_URL | https://efra.biz |
| Rama | feature/mercadopago |
| Commit | 2f3d27c907152eb0f2e0efaa048b5a2ec8a416da |
| Repositorio interno Plesk | /var/www/vhosts/efra.biz/git/laravel_f6e250 |
| Comparación de archivos | 333 archivos coinciden con la referencia; cero distintos y cero ausentes |
| .git en httpdocs | Ausente; despliegue por copia de Plesk |

El commit de la referencia interna coincide con GitHub y con el repositorio local. Se comparó el contenido de los archivos desplegados con los blobs de Git; no se dedujo la versión a partir del HEAD del repositorio interno.

## 2. Base y migraciones

Datos de la conexión efectiva, sin contraseña:

| Campo | Valor |
| --- | --- |
| Database | acerca_sandbox |
| Username | acerca_sandbox |
| Host | 127.0.0.1 |
| Port | 5432 |

La conexión principal, billing, sesiones, caché y failed_jobs resuelven a esta misma base. La comprobación SQL de current_database/current_user confirmó esos nombres. El rol no es superusuario ni puede crear bases o roles.

Se ejecutó, como efrabiz:

~~~sh
cd /var/www/vhosts/efra.biz/httpdocs
/opt/plesk/php/8.2/bin/php artisan migrate:status
~~~

**19 migraciones aplicadas, ninguna pendiente.** La migración 2026_09_20_000001_add_billing_gateway figura como Ran en el batch 2. No hizo falta ejecutar migrate ni rollback.

Existen:

- jobs
- job_batches
- failed_jobs
- billing_events
- billing_operations
- billing_plan_versions

En la lectura inicial: cero jobs y cero failed_jobs.

## 3. Configuración Mercado Pago

Las ocho variables se leen desde config/mercadopago.php. Actualmente **ninguna está declarada en el .env remoto**; Laravel utiliza los valores predeterminados donde existen.

| Variable | Comprobación, sin revelar valores sensibles |
| --- | --- |
| MERCADOPAGO_ENABLED | Ausente en .env; integración deshabilitada por defecto |
| MERCADOPAGO_ACCESS_TOKEN | Ausente |
| MERCADOPAGO_WEBHOOK_SECRET | Ausente |
| MERCADOPAGO_ENVIRONMENT | Ausente en .env; el entorno efectivo es sandbox |
| MERCADOPAGO_ACCOUNT_ID | Ausente |
| MERCADOPAGO_BACK_URL | Ausente |
| MERCADOPAGO_SANDBOX_ORGANIZATION_IDS | Lista vacía |
| MERCADOPAGO_QUEUE_CONNECTION | Ausente en .env; resuelve a billing_database |

La configuración define además la cola billing y trial_days=10. No se inventaron credenciales ni IDs.

## 4. Cola y worker

connections.billing_database está definido como conexión independiente:

- driver: database
- table: jobs
- queue: billing
- retry_after: 180
- after_commit: true

failover.connections contiene exactamente los nombres database y deferred. La definición duplicada ya no está en el código desplegado.

La búsqueda inicial no encontró un worker de efra.biz mediante procesos queue:work/queue:listen, unidades systemd relacionadas ni configuraciones de Supervisor asociadas al sitio.

### Unidad exclusiva del sandbox

**Instalada, habilitada y activa.** systemd informa ActiveState=active, SubState=running, User=efrabiz y WorkingDirectory=/var/www/vhosts/efra.biz/httpdocs. El contador inicial NRestarts=0. El arranque se realizó el 20 de septiembre de 2026 a las 00:38:28 UTC.

Archivo: /etc/systemd/system/efra-sandbox-billing.service

~~~ini
[Unit]
Description=EFRA ACERCA sandbox billing worker
After=network.target postgresql.service

[Service]
Type=simple
User=efrabiz
WorkingDirectory=/var/www/vhosts/efra.biz/httpdocs
ExecStart=/opt/plesk/php/8.2/bin/php artisan queue:work billing_database --queue=billing --sleep=3 --tries=8 --timeout=90 --max-time=3600
Restart=always
RestartSec=5
KillSignal=SIGTERM
TimeoutStopSec=120
NoNewPrivileges=true
PrivateTmp=true
UMask=0022

[Install]
WantedBy=multi-user.target
~~~

Antes de su instalación se comprueban nuevamente usuario/ruta, la base acerca_sandbox, Mercado Pago deshabilitado, cola billing vacía y extensión pcntl. No se sobrescribe una unidad existente.

El proceso se ejecuta como efrabiz; Laravel lee su propio .env. El timeout de 90 segundos es menor que retry_after=180. No contiene secretos ni carga .env como EnvironmentFile de systemd.

Comandos de operación, desde admin:

~~~sh
sudo systemctl status efra-sandbox-billing.service --no-pager
sudo systemctl is-enabled efra-sandbox-billing.service
sudo journalctl -u efra-sandbox-billing.service -n 50 --no-pager
sudo systemctl restart efra-sandbox-billing.service
~~~

## 5. Webhook y CSRF

Endpoint registrado:

~~~text
POST https://efra.biz/webhooks/mercadopago
~~~

La petición remota POST con cuerpo JSON vacío y sin firma devolvió **HTTP 503**, sin Location ni redirección a login y sin 419.

Es el resultado esperado del primer control del controlador cuando la integración está deshabilitada. Después de habilitarla con la configuración completa, una petición sin firma debe responder **401**.

La exclusión CSRF efectiva contiene solamente:

~~~php
['webhooks/mercadopago']
~~~

No se deshabilitó CSRF globalmente. La ruta usa el grupo web; no requiere sesión de administrador.

El receptor espera x-signature, x-request-id y data.id en la query original, además de un JSON con type admitido y data.id coincidente. No se debe eliminar la query ni transformar data.id en el proxy.

## 6. Logs y caché

Se revisaron los 523,454 bytes completos de storage/logs/laravel.log, sin mostrar cuerpos, consultas, credenciales ni payloads.

- Se encontraron 22 entradas históricas relacionadas con base inexistente.
- Primera marca: 2026-09-19 23:37:20.
- Última marca: 2026-09-19 23:42:10.
- No se encontraron encabezados de error coincidentes con MercadoPago, billing, queue, webhook, signature o jobs en esa lectura.
- La conexión y las consultas administrativas actuales funcionan. Las entradas antiguas no demuestran un fallo activo; no se borraron logs.

No existe bootstrap/cache/config.php y Laravel confirma que la configuración no está cacheada. No se detectó una caché de configuración obsoleta que limpiar. No se ejecutó optimize:clear ni se alteraron cachés de producción.

Después de completar el .env de sandbox, regenerar su configuración y vistas y reiniciar únicamente su worker:

~~~sh
sudo -u efrabiz -H bash -c 'cd /var/www/vhosts/efra.biz/httpdocs && /opt/plesk/php/8.2/bin/php artisan config:cache && /opt/plesk/php/8.2/bin/php artisan view:cache'
sudo systemctl restart efra-sandbox-billing.service
~~~

## 7. Panel e interfaz Mercado Pago

El usuario inició sesión normalmente en el navegador de Codex. Se verificaron visualmente las pantallas:

- https://efra.biz/admin/plans — catálogo/formulario de planes.
- https://efra.biz/admin/clients — clientes y seguimiento.
- https://efra.biz/admin/billing — cargos, pagos y saldos.

Las tres rutas redirigen al login para visitantes anónimos y abren con el administrador autenticado.

Actualmente hay cero organizaciones y cero planes. Las plantillas de sincronización, estado provider e inicio de prueba interna están desplegadas y coinciden con Git. Su presencia se comprobó en:

- resources/views/admin/saas/plans.blade.php
- resources/views/admin/saas/provider-status.blade.php
- resources/views/admin/saas/mercadopago.blade.php

El botón de sincronización aparece para un plan ya creado. La prueba interna necesita una organización existente; el estado de suscripción necesita un contrato. No se generaron datos para forzar esas vistas ni se ejercitaron sus POST durante esta revisión.

## 8. Aislamiento respecto a producción

- Base/rol efectivos: acerca_sandbox/acerca_sandbox, incluyendo la cola.
- Usuario de archivos y procesos: efrabiz.
- storage es un directorio propio de /var/www/vhosts/efra.biz/httpdocs.
- public/storage es un symlink hacia /var/www/vhosts/efra.biz/httpdocs/storage/app/public.
- La URL del disco público es https://efra.biz/storage.
- .env es un archivo propio del vhost; no es un symlink.
- La cookie observada acerca-session es host-only, Secure, HttpOnly y SameSite=Lax. Que su nombre coincida con otro sitio no comparte sesión: efra.biz y acerca.mx son dominios diferentes y no se envía Domain en la cookie.
- APP_ENV=production corresponde al funcionamiento seguro de Laravel en un servidor público; el entorno de Mercado Pago permanece sandbox.

El .env tiene modo 0644 y propietario efrabiz dentro del vhost con acceso restringido. No se leyó ni se modificó el .env de acerca.mx, ni se cambió su DNS, base o despliegue.

## 9. Datos que debes obtener de Mercado Pago

### A. Datos necesarios

1. Una aplicación del **vendedor de prueba de México**, distinta de la integración comercial real.
2. Access Token de esa aplicación.
3. ID numérico del vendedor de prueba.
4. Secreto de firma de Webhooks de la misma aplicación.
5. Comprador de prueba distinto del vendedor.
6. Public Key de esa aplicación para generar externamente el token efímero de tarjeta de prueba.

La guía oficial de Suscripciones indica que las credenciales de la aplicación del vendedor ficticio pueden aparecer bajo «Producción» dentro de esa cuenta de prueba. Esto no autoriza utilizar la cuenta comercial real. El código exige que /users/me devuelva el ID configurado y el tag test_user. [Pruebas de Suscripciones](https://www.mercadopago.com.mx/developers/es/news/2023/11/16/Questions-on-how-to-test-your-integration--).

La Public Key no tiene una variable consumida por esta versión de ACERCA: se usa fuera de la aplicación para la tokenización. El formulario interno recibe únicamente un token efímero, no PAN ni CVV.

### B. Dónde colocarlos

Archivo exclusivo:

~~~text
/var/www/vhosts/efra.biz/httpdocs/.env
~~~

Entrar mediante admin y después cambiar al usuario del sitio:

~~~sh
sudo -u efrabiz -H bash
cd /var/www/vhosts/efra.biz/httpdocs
nano .env
~~~

Añadir este bloque, manteniendo la integración deshabilitada mientras lo completas:

~~~dotenv
MERCADOPAGO_ENABLED=false
MERCADOPAGO_ACCESS_TOKEN=
MERCADOPAGO_WEBHOOK_SECRET=
MERCADOPAGO_ENVIRONMENT=sandbox
MERCADOPAGO_ACCOUNT_ID=
MERCADOPAGO_BACK_URL=https://efra.biz/admin
MERCADOPAGO_SANDBOX_ORGANIZATION_IDS=
MERCADOPAGO_QUEUE_CONNECTION=billing_database
~~~

Las líneas vacías se completan en el editor con los valores reales de prueba. No copiarlas a Git ni al chat. No modificar la APP_KEY existente ni reutilizar credenciales de producción.

### C. URL del webhook

Registrar en la aplicación de ese vendedor:

~~~text
https://efra.biz/webhooks/mercadopago
~~~

Usar la configuración de Webhooks correspondiente a las credenciales de esa misma aplicación. El back_url es un retorno de navegación y no sustituye al webhook.

### D. Eventos

En «Tus integraciones», seleccionar **Pagos** y **Planes y suscripciones**, que producen los topics admitidos:

- payment
- subscription_authorized_payment
- subscription_preapproval
- subscription_preapproval_plan

La firma y la configuración se describen en la [documentación oficial de Webhooks](https://www.mercadopago.com.mx/developers/es/docs/subscriptions/additional-content/your-integrations/notifications/webhooks). No activar notificaciones de otros productos para este receptor.

### E. MERCADOPAGO_ACCOUNT_ID

Usar el campo numérico id de **la cuenta del vendedor de prueba**, verificable mediante GET /users/me autenticado con su Access Token. No poner Application ID, Public Key, comprador, preapproval_plan_id ni ID de organización de ACERCA.

El vendedor debe llevar el tag test_user; los pagos aplicados por esta implementación deben tener live_mode=false. No quitar esas validaciones para aceptar una respuesta inesperada.

### F. Organización válida

1. Abrir https://efra.biz/admin/organizations/create con el superadministrador.
2. Crear una única organización destinada a pruebas, con nombre y slug identificables.
3. Al guardar, tomar el ID numérico de /admin/organizations/ID.
4. Poner ese ID en MERCADOPAGO_SANDBOX_ORGANIZATION_IDS. Para más de una organización autorizada, separar los IDs con comas.
5. No asignarle antes una suscripción manual vigente: el flujo automático evita sustituir contratos que mantienen cobertura.

El ID debe pertenecer a la base acerca_sandbox. No se propone un número concreto porque la organización todavía no existe.

## 10. Primera prueba, después de completar las credenciales

1. Crear la organización anterior y un plan activo en https://efra.biz/admin/plans, MXN, precio positivo e intervalo mensual o anual.
2. Completar los valores de prueba del .env. Registrar el webhook y su secreto. Confirmar que el worker esté activo.
3. Cambiar MERCADOPAGO_ENABLED a true sólo cuando la configuración esté completa; mantener MERCADOPAGO_ENVIRONMENT=sandbox. Ejecutar config:cache, view:cache y reiniciar efra-sandbox-billing.service con los comandos de la sección 6.
4. Probar primero la identidad del vendedor con la verificación incorporada. Desde el directorio de sandbox, como efrabiz:

~~~sh
/opt/plesk/php/8.2/bin/php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    if (config('app.url') !== 'https://efra.biz'
        || config('database.connections.pgsql.database') !== 'acerca_sandbox') {
        throw new RuntimeException('Instalacion incorrecta');
    }
    app(App\Billing\ProviderScope::class)->verifyTestAccount(app(App\Billing\BillingGateway::class));
    echo "VENDEDOR_DE_PRUEBA_VERIFICADO\n";
} catch (Throwable $e) {
    file_put_contents('php://stderr', "Cuenta de prueba no verificada; detener las operaciones.\n");
    exit(1);
}
PHP
~~~

5. En el plan, pulsar «Sincronizar con Mercado Pago». Para observar el primer pago sin esperar un trial, hacer la primera prueba sin periodo gratuito.
6. Abrir https://efra.biz/admin/organizations/ID/mercadopago con el ID creado. Elegir la versión sincronizada, email del comprador de prueba y token efímero generado con una tarjeta de prueba y la Public Key correspondiente. Seguir la [tokenización para Suscripciones con plan asociado](https://www.mercadopago.com.mx/developers/es/docs/subscriptions/integration-configuration/subscription-associated-plan).
7. Iniciar la operación sandbox. Comprobar entrega firmada del webhook y procesamiento por el worker.
8. Un pago aprobado debe producir un solo cargo y pago correlacionados y actualizar la cobertura. Una mera autorización de suscripción no prueba un pago.
9. Reenviar una notificación desde el proveedor: no debe duplicar el pago ni ampliar otra vez la cobertura.
10. Un simulador con un ID ficticio sólo comprueba recepción; no demuestra que el worker pueda consultar/correlacionar un recurso real del entorno de prueba.

Para recuperar eventos pendientes tras resolver un error:

~~~sh
sudo -u efrabiz -H bash -c 'cd /var/www/vhosts/efra.biz/httpdocs && /opt/plesk/php/8.2/bin/php artisan billing:retry-events --limit=100'
~~~

No repetir una creación remota que quedó uncertain sin investigar primero el recurso externo. Detener el worker o deshabilitar la integración no cancela por sí solo una suscripción ya creada en Mercado Pago.

## 11. Validaciones de código

Se ejecutaron sobre el repositorio local del mismo commit, con SQLite en memoria y esquemas aislados en PostgreSQL local acerca_dev:

| Comando | Resultado |
| --- | --- |
| php artisan test --compact | 221 tests, 1,923 aserciones; aprobado |
| php vendor/bin/phpunit -c phpunit.agenda-postgres.xml | 1 test, 10 aserciones; aprobado |
| php vendor/bin/phpunit -c phpunit.billing-postgres.xml | 1 test, 23 aserciones; aprobado |
| php vendor/bin/pint --test | Falló por formato en 7 archivos preexistentes |
| git diff --check | Aprobado |

Total: **223 tests y 1,956 aserciones**.

Pint global señala:

| Archivo | Reglas |
| --- | --- |
| app/Http/Controllers/Admin/LeadController.php | ordered_imports |
| app/Http/Controllers/Admin/MicrositeController.php | new_with_parentheses, ordered_imports |
| app/Http/Controllers/Admin/SmartLinkController.php | new_with_parentheses, unary_operator_spaces, not_operator_with_successor_space |
| app/Services/SmartLinkQrService.php | new_with_parentheses |
| tests/Feature/AccountActivationTest.php | method_argument_space |
| tests/Feature/ClientOnboardingTest.php | method_argument_space |
| tests/Feature/ProductReadinessTest.php | method_argument_space |

El árbol estaba limpio antes de la auditoría. Estos hallazgos pertenecen al formato del commit actual; no se modificaron esos archivos. El resultado anterior de Pint con --dirty no equivalía a revisar todo el repositorio.

## 12. Cambios de esta revisión

- Informe local: docs/EFRA_SANDBOX_READINESS.md.
- Unidad remota creada y habilitada: /etc/systemd/system/efra-sandbox-billing.service. Sólo se inició ese servicio, como efrabiz y con Mercado Pago deshabilitado.
- Sin cambios en código Laravel, modelos, migraciones ni .env.
- Sin commits ni despliegues de código.
- Sin datos demo, pagos ni credenciales inventados.
