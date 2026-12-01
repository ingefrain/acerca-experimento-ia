# Sandbox de Mercado Pago en Plesk

Procedimiento preparado el 19 de septiembre de 2026. **La auditoría es de sólo lectura; los pasos de instalación de este documento todavía no se han ejecutado.**

Objetivo: publicar `feature/mercadopago` en `https://sandbox.acerca.mx`, con archivos, usuario Linux, PostgreSQL, secretos, sesiones y worker independientes de `acerca.mx`.

## 1. Evidencia y decisiones

### Comprobado localmente y por red

- La rama local es `feature/mercadopago`; HEAD inicial de la revisión: `adce0cb`. La implementación de Mercado Pago tiene cambios sin commit.
- La consulta a GitHub con `git ls-remote` no devuelve `refs/heads/feature/mercadopago`. `feature/astra-operations` sí existe, en `2bb3a29123493b09a2748ad88363fb4697927359`.
- `https://acerca.mx/` responde HTTP 200, con nginx/Plesk y PHP 8.2.33. Envía HSTS con `includeSubDomains`.
- Los servidores DNS autoritativos son `ns1045.ui-dns.biz`, `.com`, `.de` y `.org`. El nombre `sandbox.acerca.mx` todavía no resuelve.
- SSH funciona como `admin@74.208.238.103`, puerto 22, con la llave local `C:\Users\ing_e\.ssh\acerca_ionos`. El sistema es Ubuntu 22.04.5 LTS. Las lecturas de Plesk requieren sudo.
- Lectura remota sin privilegios: Plesk **18.0.80**, PHP CLI **8.2.33**. Están cargadas `pdo_pgsql`, `pgsql`, `pcntl`, `posix`, `curl`, `mbstring`, `openssl`, `fileinfo`, `gd`, `intl`, `zip` y las extensiones XML.
- Composer existe en `/usr/lib/plesk-9.0/composer.phar`. Hay aproximadamente 1.7 GB de RAM disponible de 3.8 GB totales, sin swap, y 118 GB libres en disco en el momento de la revisión. Empezar con un único worker de billing.
- La lista de unidades systemd no contiene nombres relacionados con `acerca`, `billing` ni `supervisor`; esto no descarta procesos iniciados con otros nombres o manualmente.

### Lectura privilegiada de Plesk

La autenticación mediante el cuadro local permitió realizar la lectura; no se guardó ni se incluyó la contraseña en este documento.

| Elemento | Resultado comprobado |
| --- | --- |
| Plesk | Obsidian **18.0.80.7**, Ubuntu 22.04 |
| Sitio actual | `acerca.mx`, suscripción propia (`webspace_id=0`), usuario `acercamx` |
| Handler PHP | `plesk-php82-fpm`; nginx hace proxy hacia Apache y éste utiliza el socket FPM del sitio |
| Document root | `/var/www/vhosts/acerca.mx/httpdocs/public` |
| Laravel | **12.69.2** |
| Entorno efectivo | `production`, debug `false`, URL `https://acerca.mx` |
| Base real de la conexión Laravel | `acerca_prod`, usuario `acerca_prod`, PostgreSQL en `127.0.0.1:5432` |
| Migraciones | **18 aplicadas**, ninguna pendiente entre los archivos desplegados |
| Sesiones/caché/cola | Drivers `database`; cookie `acerca-session` host-only; prefijo de caché `acerca-cache-` |
| PostgreSQL | **14.24**; `acerca_prod` pertenece a `acerca_prod`; ese rol no es superusuario ni puede crear roles/bases |
| Servidor PostgreSQL registrado en Plesk | ID `2`, `localhost:5432`; Plesk no registra bases `acerca*` en su inventario aunque `acerca_prod` existe en PostgreSQL |
| Autenticación PostgreSQL local TCP | `scram-sha-256` para `127.0.0.1` y `::1`; socket local con `peer` |
| Sandbox | Sin dominio/vhost Plesk, base ni rol `acerca_sandbox` en la lectura realizada |
| Git en `httpdocs` | No existe `.git`, acorde con despliegue por copia desde Plesk |
| Repositorio interno | `/var/www/vhosts/acerca.mx/git/laravel_e4782b` |
| Referencia interna `feature/astra-operations` | `2bb3a29123493b09a2748ad88363fb4697927359`, coincide con GitHub |
| Mercado Pago en producción | No existe `config/mercadopago.php`; la configuración efectiva de la integración está ausente |
| Workers | No se observaron procesos `artisan queue:*`/`schedule:*`, ni unidades con nombres `acerca`/`billing`/`supervisor`; Supervisor no está activo |
| Cron del usuario del sitio | No contiene comandos Artisan |
| Composer | `/usr/lib/plesk-9.0/composer.phar` disponible |
| Extensiones Plesk | Git, PHP Composer, Laravel Toolkit, Let's Encrypt y SSL It! instaladas |

El HEAD simbólico del repositorio interno apunta a `master`; **eso no identifica por sí solo la rama que despliega la extensión Git de Plesk**. La rama productiva declarada por el usuario es `feature/astra-operations`, y su referencia interna coincide con origin. No se hizo comparación exhaustiva byte por byte de los archivos desplegados ni se leyó la selección de rama almacenada por la extensión. Antes de operar Git, confirmar la selección en el panel del dominio correspondiente.

El storage público de producción apunta a su propia carpeta `storage/app/public`; el usuario del sitio conserva shell `/bin/false`. Su `.env` es propiedad de `acercamx`, con modo `0644`, dentro del vhost restringido; esta revisión no cambia esos permisos. El sandbox tendrá propietario distinto y `.env` con modo `0600`. Producción no tiene `bootstrap/cache/config.php` generado actualmente.

No se ha comprobado el cupo de la licencia para una nueva suscripción; debe estar disponible al iniciar el paso 4.

### Dos detalles del código que afectan al procedimiento

1. En `config/queue.php` existe correctamente `connections.billing_database`, pero también se repitió por error su definición completa dentro de `connections.failover.connections`. Ese último arreglo debe contener nombres de conexiones. Antes de publicar, quitar únicamente esa definición anidada y conservar el arreglo original `['database', 'deferred']`. El worker dedicado usa la definición correcta y no necesita `failover`. Esta auditoría **no modifica ese archivo**.
2. `AdminUserSeeder` usa `updateOrCreate` con una contraseña nueva calculada desde `ACERCA_ADMIN_PASSWORD`: **volver a ejecutarlo vuelve a establecer esa contraseña**. En este procedimiento se ejecuta una sola vez, sobre la base nueva. No usar `DatabaseSeeder` para inicializar el administrador ni copiar usuarios/productos/pagos de producción.

La sección de despliegue futuro de `MERCADOPAGO_V1.md` apuntaba a `acerca.mx`. **Para este trabajo se utiliza exclusivamente este procedimiento de sandbox**, con sus rutas y webhook propios.

## 2. Distribución prevista

| Recurso | Producción existente | Sandbox propuesto |
| --- | --- | --- |
| Dominio | `acerca.mx` | `sandbox.acerca.mx` |
| Suscripción Plesk | Existente | Nueva e independiente |
| Usuario Linux | `acercamx` | `acercasbx` |
| Directorio Laravel | `/var/www/vhosts/acerca.mx/httpdocs` | `/var/www/vhosts/sandbox.acerca.mx/httpdocs` |
| Document root | `httpdocs/public` | `httpdocs/public` |
| Rama | `feature/astra-operations` | `feature/mercadopago` |
| Repositorio interno Plesk | Existente | Nuevo, dentro de la suscripción sandbox |
| Base PostgreSQL | `acerca_prod` | `acerca_sandbox` |
| Usuario PostgreSQL | `acerca_prod` | `acerca_sandbox` |
| `.env`, `APP_KEY`, storage | Existentes | Nuevos y propios |
| Sesión | Existente | `acerca_sandbox_session`, sin dominio compartido |
| Cola billing | Sin cambios | Tabla `acerca_sandbox.public.jobs`, cola `billing` |
| Servicio worker | Sin cambios | `acerca-sandbox-billing.service` |

**Elegir una suscripción independiente**, no «Añadir subdominio» dentro de la suscripción de producción: Plesk utiliza el mismo usuario del sistema para los sitios de una suscripción. Separar suscripciones permite separar los permisos de archivos. El servidor, PostgreSQL y servicios web siguen siendo infraestructura compartida. [Documentación Plesk](https://docs.plesk.com/en-US/obsidian/administrator-guide/70741/).

La disponibilidad de otra suscripción depende de la licencia/permisos del panel. Si no aparece esa opción, resolver esa limitación antes de continuar; no sustituirla silenciosamente por una carpeta propiedad de `acercamx`.

## 3. Publicar la rama, antes de configurar Git en Plesk

En el equipo de desarrollo:

1. Revisar los cambios de `feature/mercadopago`, incluida la corrección acotada de `failover` indicada arriba.
2. Ejecutar las validaciones del proyecto en las bases de pruebas locales:

   ```powershell
   php artisan test --compact
   php vendor/bin/phpunit -c phpunit.agenda-postgres.xml
   php vendor/bin/phpunit -c phpunit.billing-postgres.xml
   php vendor/bin/pint --test --dirty
   git diff --check
   ```

3. Crear un commit con los archivos revisados y publicarlo en `feature/mercadopago`. No incluir `.env`, credenciales ni archivos generados. No hacer merge sobre la rama que usa producción.

   ```powershell
   git push -u origin feature/mercadopago
   git rev-parse HEAD
   git ls-remote --heads origin feature/mercadopago
   ```

4. Guardar el SHA y comprobar que coincide en ambos comandos. Ese SHA será la referencia de la instalación.

Estos comandos se entregan como procedimiento. No se ha hecho commit ni push durante la auditoría.

## 4. Crear hosting, DNS y certificado

En Plesk como administrador:

1. **Suscripciones → Añadir suscripción**. Dominio completo: `sandbox.acerca.mx`. IP: `74.208.238.103`. Usuario del sistema: `acercasbx`, con una contraseña propia. No seleccionar ni modificar la suscripción de `acerca.mx`.
2. En **Configuración de hosting** del nuevo sitio, document root: `httpdocs/public`. Confirmar que Plesk lo resuelve como `/var/www/vhosts/sandbox.acerca.mx/httpdocs/public`.
3. Elegir **PHP 8.2, aplicación FPM servida por Apache** (`plesk-php82-fpm`), con un pool propio del sitio. En Apache y nginx, mantener el modo proxy de nginx habilitado, como en producción. `public/.htaccess` debe llegar con Git y resolver las rutas Laravel. No cambiar a nginx sin Apache ni pegar un bloque `location /` adicional en este procedimiento.
4. Mantener SSH directo del usuario del sitio desactivado si así se prefiere; `sudo -u acercasbx -H bash` permite ejecutar mantenimiento incluso con shell `/bin/false`.
5. No activar correo para este nuevo dominio. No modificar el correo del dominio padre.

En el proveedor del DNS autoritativo (IONOS / servidores `ui-dns`):

| Tipo | Nombre | Valor | TTL sugerido |
| --- | --- | --- | --- |
| A | `sandbox` | `74.208.238.103` | 300 s |

No cambiar `@`, `www`, MX ni nameservers. No añadir AAAA sin verificar una dirección IPv6 funcional de este hosting. Crear el registro sólo en la zona local de Plesk no basta si esa zona no es autoritativa.

Tras propagación, emitir con SSL It!/Let's Encrypt un certificado para **`sandbox.acerca.mx`** y asignarlo sólo a ese hosting. Activar HTTPS y redirección HTTP → HTTPS del nuevo sitio. El certificado de producción no se reemplaza. Por HSTS heredado, probar desde navegador después de tener HTTPS válido.

Para evitar indexación de la instalación de prueba, añadir sólo en las directivas nginx de sandbox:

```nginx
add_header X-Robots-Tag "noindex, nofollow" always;
```

Verificar el encabezado posteriormente; no sustituye autenticación. No poner autenticación HTTP global delante del webhook. El panel conserva su login Laravel.

Crear un vhost hace que Plesk regenere y recargue su configuración web compartida. No implica desplegar código ni cambiar la configuración del sitio `acerca.mx`.

## 5. Repositorio Plesk exclusivo de sandbox

Dentro de **sandbox.acerca.mx → Git**:

1. Añadir un repositorio remoto nuevo, apuntando al mismo repositorio GitHub de ACERCA. Si es privado, autorizar la llave de despliegue de esta nueva suscripción con permiso de lectura.
2. Seleccionar **`feature/mercadopago`** y verificar el SHA publicado en el paso 3.
3. Elegir despliegue **manual**, destino `/httpdocs` de la suscripción sandbox. El destino de Git es la raíz Laravel, no `/httpdocs/public`.
4. Revisar que cualquier acción adicional de despliegue pertenece a sandbox. Para la instalación inicial, dejarla vacía y ejecutar los pasos de este documento manualmente.
5. Ejecutar **Pull now → Deploy now** en ese repositorio nuevo.

No cambiar la rama, ruta de despliegue, claves ni acciones del repositorio de producción. `httpdocs` puede carecer de `.git`; confirmar el commit en el repositorio interno/panel de Plesk. [Flujo Git de Plesk](https://docs.plesk.com/en-US/obsidian/customer-guide/websites-and-domains/website-content/deploying-content-using-git.75877/).

## 6. Crear PostgreSQL sin reutilizar credenciales

Crear base **`acerca_sandbox`** y usuario **`acerca_sandbox`**, con una contraseña nueva. No usar el usuario `acerca_prod` ni restaurar su base.

**Vía principal:** dentro de la nueva suscripción, abrir Bases de datos → Añadir base de datos. Seleccionar PostgreSQL `localhost:5432` (servidor registrado ID `2`), nombre `acerca_sandbox`, usuario nuevo `acerca_sandbox`, contraseña propia y acceso sólo a esta base. No marcar acceso a todas las bases. Plesk gestionará así la base nueva. No intentar importar o registrar `acerca_prod` en Plesk durante este trabajo.

**Alternativa si el plan de hosting no ofrece PostgreSQL en esa pantalla o impone prefijos que impiden usar los nombres exactos:** crear los mismos recursos con el servidor PostgreSQL ya instalado mediante SSH. Elegir una sola vía; no ejecutar las sentencias CREATE si ya se crearon los recursos en Plesk. No cambiar opciones globales de nombres, instalar otro servidor ni modificar `pg_hba.conf`:

```powershell
ssh -i "$env:USERPROFILE\.ssh\acerca_ionos" admin@74.208.238.103
```

Desde la sesión Linux de `admin`:

```sh
sudo -u postgres psql -X
```

Dentro de `psql`, comprobar primero que los nombres están libres:

```sql
SELECT datname FROM pg_database WHERE datname = 'acerca_sandbox';
SELECT rolname FROM pg_roles WHERE rolname = 'acerca_sandbox';
```

Si existen, revisar su uso antes de proceder; no borrar ni recrear recursos existentes. Si no existen:

```sql
CREATE ROLE acerca_sandbox LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION;
\password acerca_sandbox
CREATE DATABASE acerca_sandbox OWNER acerca_sandbox ENCODING 'UTF8' TEMPLATE template0;
REVOKE ALL ON DATABASE acerca_sandbox FROM PUBLIC;
\connect acerca_sandbox
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
ALTER SCHEMA public OWNER TO acerca_sandbox;
GRANT USAGE, CREATE ON SCHEMA public TO acerca_sandbox;
\q
```

`\password` pide la contraseña sin incorporarla a un comando SQL escrito en el historial. Estas sentencias sólo cambian objetos nuevos de sandbox. No conceder membresía en `acerca_prod`, permisos de superusuario ni acceso a sus tablas.

PostgreSQL puede conceder CONNECT a PUBLIC en otras bases por defecto; eso no concede acceso a sus tablas. Para comprobar el aislamiento con el nuevo rol, hacer una lectura de permisos en producción, sin cambiar sus ACL:

```sh
sudo -u postgres psql -X -d acerca_prod -c "SELECT n.nspname, c.relname FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='public' AND c.relkind IN ('r','p','v','m','f') AND has_table_privilege('acerca_sandbox', c.oid, 'SELECT,INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER');"
```

El resultado esperado es cero filas. Si aparecen tablas, detener la instalación y revisar el origen de esos permisos antes de habilitar sandbox; no modificar producción como parte de este procedimiento.

## 7. `.env` independiente e instalación Laravel

Desde `admin`, entrar al usuario **nuevo**:

```sh
sudo -u acercasbx -H bash
set -e
cd /var/www/vhosts/sandbox.acerca.mx/httpdocs
test "$(id -un)" = acercasbx
test "$(pwd -P)" = /var/www/vhosts/sandbox.acerca.mx/httpdocs
test -f artisan
test ! -e .env
umask 077
cp .env.example .env
chmod 600 .env
nano .env
umask 022
```

El `test ! -e .env` evita sobrescribir una configuración existente. Si falla, inspeccionar la instalación previa; no continuar copiando encima. No copiar `.env`, `storage`, `bootstrap/cache` ni credenciales del sitio productivo.

Editar las siguientes claves en el archivo nuevo. Sustituir los textos entre `<...>` dentro del editor; no son credenciales válidas:

```dotenv
APP_NAME="ACERCA Sandbox"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://sandbox.acerca.mx
APP_MAINTENANCE_DRIVER=file

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=acerca_sandbox
DB_USERNAME=acerca_sandbox
DB_PASSWORD="<contraseña nueva del rol sandbox>"

SESSION_DRIVER=database
SESSION_CONNECTION=pgsql
SESSION_COOKIE=acerca_sandbox_session
SESSION_DOMAIN=null
SESSION_PATH=/
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_STORE=database
DB_CACHE_CONNECTION=pgsql
DB_CACHE_LOCK_CONNECTION=pgsql
CACHE_PREFIX=acerca_sandbox_

QUEUE_CONNECTION=database
DB_QUEUE_CONNECTION=pgsql
QUEUE_FAILED_DRIVER=database-uuids
FILESYSTEM_DISK=local
MAIL_MAILER=log

ACERCA_ADMIN_PASSWORD="<contraseña propia de sandbox, mínimo 12 caracteres>"

MERCADOPAGO_ENABLED=false
MERCADOPAGO_ACCESS_TOKEN=
MERCADOPAGO_WEBHOOK_SECRET=
MERCADOPAGO_ENVIRONMENT=sandbox
MERCADOPAGO_ACCOUNT_ID=
MERCADOPAGO_BACK_URL=https://sandbox.acerca.mx/admin
MERCADOPAGO_SANDBOX_ORGANIZATION_IDS=
MERCADOPAGO_QUEUE_CONNECTION=billing_database
```

`APP_ENV=production` corresponde al endurecimiento de Laravel en un servidor público. El entorno de pagos es otra variable y continúa en `sandbox`. No definir `DB_URL`: podría sobrescribir la conexión declarada. Tampoco reutilizar variables de conexión/sesión de producción desde PHP-FPM o acciones de despliegue.

`FILESYSTEM_DISK=local` conserva el patrón existente: las cargas públicas de la aplicación ya seleccionan el disco `public` explícitamente. `public/storage` debe apuntar al storage propio de sandbox.

### Composer, clave y comprobación previa a migraciones

Usar PHP de Plesk, no `php` del PATH. La ruta de Composer indicada abajo se comprobó en el servidor.

No ejecutar `composer setup`: ese script encadena generación de clave, migraciones y npm sin los controles de esta instalación. Usar `composer install` con `composer.lock`, sin `update`, seguido de los comandos explícitos de abajo.

```sh
/opt/plesk/php/8.2/bin/php /usr/lib/plesk-9.0/composer.phar install --no-dev --prefer-dist --optimize-autoloader --no-interaction
/opt/plesk/php/8.2/bin/php /usr/lib/plesk-9.0/composer.phar check-platform-reqs --no-dev
/opt/plesk/php/8.2/bin/php artisan key:generate --force
/opt/plesk/php/8.2/bin/php artisan config:clear
```

La clave se genera sólo en la primera instalación. No volver a generarla al desplegar cambios.

Antes de ejecutar cualquier migración, comprobar la conexión real. Desde la misma shell de `acercasbx`, en la misma raíz sandbox:

```sh
/opt/plesk/php/8.2/bin/php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    if (realpath(base_path()) !== '/var/www/vhosts/sandbox.acerca.mx/httpdocs'
        || config('app.url') !== 'https://sandbox.acerca.mx'
        || config('database.default') !== 'pgsql'
        || config('database.connections.pgsql.database') !== 'acerca_sandbox'
        || config('database.connections.pgsql.username') !== 'acerca_sandbox'
        || config('queue.connections.billing_database.connection') !== 'pgsql'
        || config('mercadopago.queue_connection') !== 'billing_database'
        || config('session.domain') !== null) {
        throw new RuntimeException('Configuracion fuera de sandbox');
    }
    $db = Illuminate\Support\Facades\DB::selectOne('select current_database() as db, current_user as username');
    if ($db->db !== 'acerca_sandbox' || $db->username !== 'acerca_sandbox') {
        throw new RuntimeException('Conexion fuera de sandbox');
    }
    echo "SANDBOX_OK database=acerca_sandbox user=acerca_sandbox queue=billing_database/billing\n";
} catch (Throwable $e) {
    file_put_contents('php://stderr', "Verificacion sandbox fallida; no migrar.\n");
    exit(1);
}
PHP
```

Continuar sólo si aparece `SANDBOX_OK`. En esta aplicación, las migraciones existentes ya crean sesiones, caché, jobs y failed_jobs; no generar migraciones de infraestructura nuevas.

```sh
/opt/plesk/php/8.2/bin/php artisan migrate --force
/opt/plesk/php/8.2/bin/php artisan migrate:status
/opt/plesk/php/8.2/bin/php artisan db:seed --class=AdminUserSeeder --force
/opt/plesk/php/8.2/bin/php artisan storage:link
/opt/plesk/php/8.2/bin/php artisan config:cache
/opt/plesk/php/8.2/bin/php artisan view:cache
/opt/plesk/php/8.2/bin/php artisan route:list --path=webhooks/mercadopago
```

Debe aparecer la migración `2026_09_20_000001_add_billing_gateway` aplicada y la ruta POST del webhook. No se crea ni se sincroniza un plan de Mercado Pago al migrar.

Entrar en `https://sandbox.acerca.mx/login` con `referencia@example.test` y la contraseña **nueva** de sandbox. Es una fila en la base nueva, aunque su email coincida con el administrador de producción. Crear una organización de prueba en `/admin/organizations/create` y anotar su ID numérico local. No asignarle una suscripción manual vigente antes de la prueba automática.

Después de crear el administrador puede retirarse `ACERCA_ADMIN_PASSWORD` del `.env` y regenerar `config:cache`; el hash del usuario permanece. No volver a ejecutar el seeder para actualizar el código.

Las vistas utilizadas actualmente emplean Blade y assets versionados; el único `@vite` localizado está en `welcome.blade.php`, que no es la landing enrutada. No hace falta añadir Node/npm al servidor para esta fase. Confirmar esto si el commit publicado cambia el sistema de assets.

## 8. Worker exclusivo de billing

Usar una unidad systemd propia. No hace falta instalar Supervisor, Redis ni otro paquete para la cola de base de datos existente. Salir de la shell de `acercasbx` para volver a `admin`:

```sh
exit
sudoedit /etc/systemd/system/acerca-sandbox-billing.service
```

Contenido del archivo **nuevo**:

```ini
[Unit]
Description=ACERCA sandbox billing worker
After=network.target postgresql.service

[Service]
Type=simple
User=acercasbx
WorkingDirectory=/var/www/vhosts/sandbox.acerca.mx/httpdocs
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
```

El proceso hereda el grupo principal de `acercasbx`. Laravel carga su propio `.env`/caché de configuración: no usar `EnvironmentFile` sobre `.env` ni incrustar tokens en esta unidad.

```sh
sudo systemd-analyze verify /etc/systemd/system/acerca-sandbox-billing.service
sudo systemctl daemon-reload
sudo systemctl enable --now acerca-sandbox-billing.service
sudo systemctl is-active acerca-sandbox-billing.service
sudo systemctl status acerca-sandbox-billing.service --no-pager
sudo journalctl -u acerca-sandbox-billing.service -n 50 --no-pager
```

Debe estar `active` y mostrar el comando, usuario y directorio del sandbox. `daemon-reload` lee la unidad nueva; no reinicia los otros servicios.

El job tiene timeout de 90 segundos y la conexión `billing_database` tiene `retry_after=180`; el timeout debe ser menor que el plazo de reentrega. PHP CLI debe cargar `pcntl`. El worker se recicla cada hora y systemd lo inicia otra vez. [Workers Laravel 12](https://laravel.com/docs/12.x/queues#running-the-queue-worker).

Este worker procesa exclusivamente `billing`. No sustituye otros workers que pudiera necesitar otra funcionalidad. No añadir un cron `queue:work` que pueda acumular procesos y no usar `queue:listen` como proceso de despliegue.

## 9. Mercado Pago y webhook

### Aplicación y credenciales de prueba

1. En Mercado Pago Developers, crear vendedor y comprador **de prueba**, distintos, del país México.
2. Iniciar sesión como vendedor de prueba y utilizar una aplicación propia de esa cuenta. El instructivo oficial de Suscripciones indica usar sus credenciales que pueden aparecer como «Producción» dentro de esa cuenta ficticia. No son las de la cuenta comercial real. La implementación comprueba el ID y el tag `test_user`. [Guía de pruebas de Suscripciones](https://www.mercadopago.com.mx/developers/es/news/2023/11/16/Questions-on-how-to-test-your-integration--).
3. Configurar Webhooks en **esa misma aplicación**, en la configuración correspondiente a sus credenciales, con esta URL exacta:

   ```text
   https://sandbox.acerca.mx/webhooks/mercadopago
   ```

4. Seleccionar los eventos de pagos y suscripciones que correspondan a estos cuatro topics soportados por el código:

   - `payment`
   - `subscription_authorized_payment`
   - `subscription_preapproval`
   - `subscription_preapproval_plan`

5. Guardar el secreto de firma de Webhooks en el `.env` sandbox mediante el editor privado. El Access Token y el secreto de firma son valores distintos. No cambiarlos en producción ni registrar el webhook `https://acerca.mx/...` para estas pruebas. [Configuración y firma de Webhooks](https://www.mercadopago.com.mx/developers/es/docs/subscriptions/additional-content/your-integrations/notifications/webhooks).

En el `.env` de sandbox completar:

```dotenv
MERCADOPAGO_ENABLED=true
MERCADOPAGO_ENVIRONMENT=sandbox
MERCADOPAGO_ACCESS_TOKEN="<token de la aplicación del vendedor de prueba>"
MERCADOPAGO_WEBHOOK_SECRET="<secreto de firma de esa aplicación>"
MERCADOPAGO_ACCOUNT_ID=<ID numérico del vendedor de prueba>
MERCADOPAGO_BACK_URL=https://sandbox.acerca.mx/admin
MERCADOPAGO_SANDBOX_ORGANIZATION_IDS=<ID local de la organización de prueba>
MERCADOPAGO_QUEUE_CONNECTION=billing_database
```

`SANDBOX_ORGANIZATION_IDS` acepta IDs separados por comas. Son IDs de `acerca_sandbox.organizations`, no IDs del proveedor ni de producción. La cola se llama `billing` y está definida en configuración; no hace falta inventar una variable para su nombre. `BACK_URL` es el retorno del usuario; no es el webhook ni una confirmación de pago.

Recargar sólo esta aplicación y su worker, como `admin`:

```sh
sudo -u acercasbx -H bash -c 'cd /var/www/vhosts/sandbox.acerca.mx/httpdocs && /opt/plesk/php/8.2/bin/php artisan config:cache'
sudo systemctl restart acerca-sandbox-billing.service
```

Antes de sincronizar un plan, verificar la cuenta con una consulta a `/users/me`. Como `acercasbx`, desde la raíz sandbox:

```sh
/opt/plesk/php/8.2/bin/php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    if (config('app.url') !== 'https://sandbox.acerca.mx'
        || config('database.connections.pgsql.database') !== 'acerca_sandbox') {
        throw new RuntimeException('Instalacion incorrecta');
    }
    app(App\Billing\ProviderScope::class)->verifyTestAccount(app(App\Billing\BillingGateway::class));
    echo "VENDEDOR_DE_PRUEBA_VERIFICADO\n";
} catch (Throwable $e) {
    file_put_contents('php://stderr', "Cuenta de prueba no verificada; no iniciar operaciones.\n");
    exit(1);
}
PHP
```

No muestra el token, email ni contenido de la respuesta. Si falla, revisar cuenta, token, ID y acceso HTTPS saliente al proveedor antes de crear operaciones.

### Cómo debe llegar la notificación

El endpoint es **POST**, público y sin sesión. Su excepción CSRF es específica; no desactivar CSRF globalmente. Deben conservarse los headers `x-signature`, `x-request-id` y el parámetro literal `data.id` en la query. El cuerpo JSON debe tener un `type` admitido y `data.id` coincidente.

Ejemplo de forma de URL que genera el proveedor, no una URL adicional que haya que registrar:

```text
https://sandbox.acerca.mx/webhooks/mercadopago?data.id=ID_RECURSO&type=payment
```

ACERCA verifica HMAC, guarda un evento durable, lo encola y responde `200 {"received":true}`. El worker consulta la API antes de aplicar el resultado. El cuerpo del webhook por sí solo no autoriza contabilizar dinero.

### Prueba funcional de extremo a extremo

1. Abrir `https://sandbox.acerca.mx/admin/plans`. Crear un plan MXN de importe positivo y periodo mensual; sincronizar con Mercado Pago. Para observar el primer pago sin esperar un trial, hacer la primera prueba sin periodo gratuito.
2. Abrir `https://sandbox.acerca.mx/admin/organizations/ID_LOCAL/mercadopago` usando el ID autorizado.
3. Seleccionar la versión sincronizada, email del comprador de prueba y token efímero de tarjeta obtenido mediante la Public Key de esa misma aplicación y herramientas del proveedor. No introducir números de tarjeta/CVV en ACERCA. No existe un checkout/tokenizador propio en esta fase. [Suscripción con plan asociado](https://www.mercadopago.com.mx/developers/es/docs/subscriptions/integration-configuration/subscription-associated-plan).
4. Ejecutar la operación de prueba y comprobar la entrega firmada en el historial de Webhooks de Mercado Pago.
5. Confirmar que el evento pasa a `processed`, la operación conserva el recurso externo y el primer pago **aprobado**, con `live_mode=false` y correlación correcta, produce un único cargo y pago y actualiza cobertura.
6. Reenviar la misma notificación desde el proveedor: no debe crear otro pago ni ampliar la cobertura otra vez. Probar también pago rechazado/pendiente y cancelación de renovación.

Un simulador con IDs ficticios puede comprobar recepción/firma, pero no demuestra el flujo financiero: el worker no encontrará o no podrá correlacionar esos recursos. La integración actual exige vendedor `test_user` y pagos `live_mode=false`; si el proveedor presenta otra semántica en pruebas, detenerse y revisarla. No cambiar las guardas a producción para hacer pasar la prueba.

## 10. Validación, mantenimiento y reversión

### Comprobaciones de instalación

Desde PowerShell, después del despliegue:

```powershell
Resolve-DnsName sandbox.acerca.mx -Type A
curl.exe -sS -o NUL -w "%{http_code}\n" https://sandbox.acerca.mx/
curl.exe -sS -o NUL -w "%{http_code}\n" https://sandbox.acerca.mx/login
curl.exe -sS -o NUL -w "%{http_code}\n" https://sandbox.acerca.mx/admin
curl.exe -sS -o NUL -w "%{http_code}\n" -X POST -H "Accept: application/json" -H "Content-Type: application/json" --data '{}' https://sandbox.acerca.mx/webhooks/mercadopago
curl.exe -sS -o NUL -w "%{http_code}\n" https://acerca.mx/
```

Resultados esperados: A correcto; landing/login 200; admin anónimo 302 hacia login; POST sin firma 401 cuando Mercado Pago está habilitado (503 mientras está deshabilitado); producción sigue respondiendo 200. Un GET al webhook puede responder 405 y es normal. No aceptar 419/CSRF ni un redirect al login para una notificación POST firmada.

Plesk tiene Imunify instalado. Si devuelve 403 antes de llegar a Laravel, revisar el registro del WAF de sandbox y resolver la regla concreta para este endpoint; no desactivar globalmente la protección del servidor.

Revisar también `X-Robots-Tag`, certificado válido y cookies en las herramientas del navegador. La cookie propia es `acerca_sandbox_session`, Secure, host-only; la sesión de producción no debe autenticar automáticamente al visitante en sandbox. Verificar que una imagen subida en sandbox termina dentro de su `storage/app/public` y tiene URL `https://sandbox.acerca.mx/storage/...`.

Lecturas de diagnóstico desde `admin`:

```sh
sudo systemctl is-active acerca-sandbox-billing.service
sudo journalctl -u acerca-sandbox-billing.service -n 50 --no-pager
sudo -u postgres psql -X -d acerca_sandbox -c "SELECT status, count(*) FROM billing_events GROUP BY status ORDER BY status;"
sudo -u postgres psql -X -d acerca_sandbox -c "SELECT queue, count(*) FROM jobs GROUP BY queue;"
sudo -u postgres psql -X -d acerca_sandbox -c "SELECT count(*) AS failed_jobs FROM failed_jobs;"
sudo -u postgres psql -X -d acerca_sandbox -c "SELECT provider_payment_id, count(*) FROM payments WHERE provider='mercadopago' GROUP BY provider_payment_id HAVING count(*) > 1;"
```

La última consulta debe devolver cero filas. Confirmar en el panel de la organización los cargos, pagos y fechas de cobertura de la prueba. Un worker `active` sin un evento real procesado no demuestra que la integración funcione.

### Recuperación de eventos

Desde `admin`, encolar de nuevo eventos disponibles sólo en sandbox:

```sh
sudo -u acercasbx -H bash -c 'cd /var/www/vhosts/sandbox.acerca.mx/httpdocs && /opt/plesk/php/8.2/bin/php artisan billing:retry-events --limit=100'
```

No se añade un scheduler de negocio. Este comando recupera eventos recibidos/no despachados, fallidos o abandonados; usarlo tras resolver la causa. Para un recurso real cuyo evento ya terminó pero cambió de estado, ejecutar desde el usuario/raíz sandbox:

```sh
/opt/plesk/php/8.2/bin/php artisan billing:sync-resource payment ID_DEL_PAGO_DE_PRUEBA
```

Si una creación quedó `uncertain`, investigar el ID remoto y usar `billing:recover-operation UUID ID_REMOTO`; no repetir el POST de creación a ciegas.

### Despliegues siguientes

1. Publicar y anotar un commit revisado de `feature/mercadopago`.
2. Respaldar **sólo sandbox** (base, `.env` y storage); guardar el respaldo privado fuera del document root.
3. Activar mantenimiento sólo en sandbox y detener su worker:

   ```sh
   sudo -u acercasbx -H bash -c 'cd /var/www/vhosts/sandbox.acerca.mx/httpdocs && /opt/plesk/php/8.2/bin/php artisan down'
   sudo systemctl stop acerca-sandbox-billing.service
   ```

4. Plesk → repositorio de **sandbox** → Pull now → verificar SHA → Deploy now. Conservar `.env` y archivos generados exclusivos de sandbox.
5. Como `acercasbx`, en su raíz, ejecutar Composer install con la ruta verificada, `config:clear`, la comprobación `SANDBOX_OK`, `migrate --force`, `config:cache` y `view:cache`. No generar otra `APP_KEY` ni ejecutar seeders de nuevo.
6. Volver a `admin` y ejecutar:

   ```sh
   sudo systemctl start acerca-sandbox-billing.service
   sudo -u acercasbx -H bash -c 'cd /var/www/vhosts/sandbox.acerca.mx/httpdocs && /opt/plesk/php/8.2/bin/php artisan up'
   sudo systemctl is-active acerca-sandbox-billing.service
   ```

7. Verificar HTTP y procesar reintentos si hubo notificaciones durante mantenimiento. El proveedor puede reintentar los POST que recibieron 503; comprobar el historial de entregas.

No reiniciar globalmente PHP-FPM/nginx/PostgreSQL para un cambio de código, ni ejecutar comandos Laravel desde el directorio productivo.

### Si hay que detener las pruebas

Detener `acerca-sandbox-billing.service`, poner `MERCADOPAGO_ENABLED=false` en el `.env` sandbox y regenerar su caché. Esto detiene procesamiento local; **no cancela por sí mismo suscripciones ya creadas en Mercado Pago**. Cancelar las renovaciones de prueba en el proveedor cuando corresponda y conservar los eventos para revisión.

No usar `migrate:fresh`, rollback destructivo ni borrar pagos/eventos como reversión ordinaria. Para volver a un commit anterior, revisar compatibilidad del esquema y usar el respaldo sandbox cuando sea necesario. Producción conserva su rama, base, configuración, certificados y procesos.

## 11. Criterios de cierre

- Plesk tiene suscripción, usuario Linux, raíz y repositorio propios para sandbox.
- El SHA desplegado coincide con el publicado en `feature/mercadopago`.
- DNS y TLS funcionan; document root termina en `/public`.
- `SANDBOX_OK` confirma base/usuario nuevos antes de migrar.
- `.env`, clave, cookies, storage, caché y tablas de cola son independientes.
- `acerca-sandbox-billing.service` corre como `acercasbx` y procesa un evento real de prueba.
- Webhook firmado se recibe por HTTPS, sin login ni excepción CSRF global.
- Repetir la notificación no duplica el pago.
- `acerca.mx` conserva la configuración y versión previas.

La auditoría no ejecuta las pruebas financieras remotas. La validación anterior del desarrollo está documentada en `MERCADOPAGO_V1.md`; no equivale a certificar credenciales, firma y comportamiento real del proveedor en este hosting.
