# Sandbox Demo Dataset V1 — implementación local

No se ejecutó en efra.biz. No se conectó al VPS ni a acerca.mx durante esta implementación. Sin deploy, commit, push, cron ni systemd timer. La creación y los resets descritos abajo ocurrieron exclusivamente en bases de pruebas aisladas.

## A. Archivos creados/modificados

Nuevos:

- app/Console/Commands/SandboxDemoReset.php
- app/Sandbox/HostProbe.php
- app/Sandbox/DemoGuard.php
- app/Sandbox/DemoInventory.php
- app/Sandbox/DemoBuilder.php
- app/Sandbox/DemoReset.php
- app/Sandbox/EffectBarrier.php
- app/Sandbox/DemoFailure.php
- app/Sandbox/schema.json
- database/migrations/2026_09_27_000001_create_sandbox_demo_registry.php
- tests/Fixtures/DemoHostProbe.php
- tests/Feature/SandboxDemoTest.php
- tests/Feature/SandboxDemoPostgresTest.php
- docs/SANDBOX_DEMO_V1.md

Se actualiza la referencia de estado de docs/SANDBOX_DEMO_DESIGN.md. Trabajo previo del checkout conservado.

## B. Migración

Migración aditiva para sandbox_demo_runs y sandbox_demo_records. Compatible y probada en SQLite y PostgreSQL 18. No altera tablas comerciales o funcionales existentes. Ejecutada únicamente por tests en SQLite :memory: y en un clúster PostgreSQL temporal con su propio data_directory, usuario y puerto 55439 enlazado sólo a 127.0.0.1. No se ejecutó sobre acerca_dev ni remotamente.

Runs conserva versión, fecha base, actor, estado current/superseded, huella del plan, huella del manifiesto, resumen y fechas. Records conserva tabla permitida, clave primaria JSON (compuesta para pivotes), identidad única, clave descriptiva y fingerprint. Las huellas HMAC usan APP_KEY; no se guarda su valor ni se incluyen credenciales o tokens en el registro. Los runs anteriores permanecen como historial; las filas de registro del conjunto reemplazado se retiran en la misma transacción.

## C. Comando

`sandbox:demo-reset --dataset=efra-demo-v1 [--dry-run | --execute] [--actor=ID] [--base-date=YYYY-MM-DD] [--confirm-plan=HASH]`

Default: dry-run, incluso si se proporciona confirm-plan. --execute y --dry-run simultáneos se rechazan. --execute requiere la huella vigente. No hay --force ni excepciones por APP_ENV. Respuesta JSON con actor ID, perfiles, fecha, conteos preservados/eliminados y huella; al ejecutar agrega conteos creados y progreso real. Errores se reportan por código sin SQL, payloads ni secretos.

En V1 base-date debe ser la fecha de hoy en config(acerca.timezone). Esto evita un demo recién creado con trial vencido o citas históricas no reservables. Dos resets con la misma fecha, catálogo y versión conservan contenido lógico, no PK, contraseñas, tokens o timestamps idénticos.

## D. Guardas

- PHP CLI, UID efectivo cuyo usuario es efrabiz y realpath exacto /var/www/vhosts/efra.biz/httpdocs.
- Archivo fijo externo y sus directorios: propiedad root, sin escritura para efrabiz/grupo/otros, sin symlinks. JSON acotado a menos de 8 KB, campos obligatorios y tipos exactos.
- APP_URL exactamente https://efra.biz; cualquier acerca.mx u otro valor aborta.
- APP_ENV debe coincidir con la autorización; production sólo es válido si está autorizado expresamente para ese vhost.
- Driver/conexión pgsql, acerca_sandbox, host loopback; sin URL, prefijo, esquema alternativo ni conexiones read/write. Variables de entorno presentes deben coincidir con la configuración efectiva, incluidas las cacheadas.
- Verifica current_database, current_user, host(inet_server_addr), esquema public y servidor no réplica.
- APP_KEY presente; todas las migraciones locales aplicadas, sin diferencias de nombres; esquema de tablas/columnas/FK contra manifiesto versionado y rechazo de FK entrantes desde otros esquemas.
- Seis planes pre-MVP con nombre, precio, moneda, intervalo, estado e inclusiones esperados. Catálogo de soluciones activo y compatible. No inicializa ni repara catálogo.
- Actor superadministrador activo y activado. Se exige --actor si hay ambigüedad.
- Guardas repetidas bajo transacción/bloqueos antes de borrar; cambios de datos, esquema, configuración relevante, código del módulo, actor o fecha invalidan confirm-plan.

HostProbe es la única frontera de observación de identidad/configuración. Las pruebas inyectan un probe; no hay flag del comando que permita sustituirlo. Las pruebas PostgreSQL verifican además la conexión real y el data_directory temporal antes de permitir migraciones.

## E. Archivo de autorización esperado

No creado ni instalado. Ejemplo no secreto; sustituir UID y db_user por los valores reales verificados del sandbox:

```json
{
  "dataset": "efra-demo-v1",
  "path": "/var/www/vhosts/efra.biz/httpdocs",
  "uid": 1001,
  "app_env": "production",
  "database": "acerca_sandbox",
  "db_user": "USUARIO_DB_REAL_DEL_SANDBOX",
  "external_workers_quiesced": true
}
```

Ruta: /etc/acerca/efra-demo-authorized.json. El UID 1001 es ilustrativo, no un valor remoto comprobado. Laravel sólo lee el archivo; nunca lo crea.

external_workers_quiesced es una declaración del administrador del servidor, no detección automática. Debe ser true sólo durante una ventana sin scheduler/workers capaces de generar envíos o escrituras concurrentes. El comando no detiene servicios ni modifica SMTP/.env. Antes de la ejecución remota habrá que validar esa condición operativa por separado y retirar la autorización al terminar. Las barreras del proceso no controlan procesos externos ni futuros envíos provocados al navegar.

## F. Dataset construido en pruebas

30 organizaciones: seis perfiles + 23 sintéticos distribuidos entre los seis planes/estados + un borrador sin contrato.

| Perfil | Estado y contenido |
| --- | --- |
| Café Acerca | Pro activo, Smart Link, micrositio con colores/enlace, menú, agenda, leads, actividad reciente, cargo liquidado y seguimiento |
| Barber Shop | Agenda activa, servicio/profesional, semana hábil, citas, bloqueo, pago parcial y seguimiento para hoy; renovación próxima |
| Barbería Acerca | Agenda vencida, servicio sin asignar, cargo vencido, invitación expirada y seguimiento atrasado |
| Emiliano | Presencia activa, Smart Link y micrositio, una actividad de hace 45 días y cargo liquidado |
| Restaurante Demo | Conversión activa, menú con tres productos, agenda, leads y acceso activo; verificaciones humanas pendientes, configuración casi completa |
| Negocio sin completar | Menú Esencial en trial, invitación pendiente y baja configuración |

Los sintéticos añaden estados activo, trial, past_due, expired, cancelled y suspended. Pagos manuales creados por BillingService, sin referencias de proveedor. Se incluyen cargo cancelado, seguimiento terminado, leads new/contacted/closed, invitaciones utilizadas y pendientes, citas pending/confirmed/cancelled y bloqueos válidos. Los porcentajes los calcula OnboardingProgressService: no hay verificaciones humanas inventadas ni snapshots contractuales insertados a mano.

Contactos @example.test, nombres ficticios, teléfono sintético 0000000000 cuando es necesario. Sin uploads, IP ni datos de personas reales. Las URLs se construyen con rutas locales existentes. La generación no crea un usuario administrador ni revela contraseñas de usuarios demo. El administrador existente puede navegar el dataset.

## G. Servicios reutilizados

ClientOnboardingService, BillingService, CommercialTerms (vía suscripción), AccountActivationService, AgendaConfigurationService, AppointmentBookingService, AppointmentAvailabilityService, AgendaSetupService y OnboardingProgressService. Invitación expirada emitida con reloj histórico acotado y restaurado. Activaciones consumidas por servicio con contraseñas aleatorias en memoria. Menús, micrositios, leads, seguimientos y analytics se crean mediante sus modelos; no se invocan controllers ni fixtures SQLite.

CommercialCatalogInitializer y PrelaunchPlanCatalog sólo preparan las bases de tests. El comando real únicamente valida el catálogo instalado y nunca llama a sus inicializadores.

## H. Política de reset

Inspección consistente → validación de registro/relaciones → plan HMAC → confirmación → advisory lock/transacción → nueva validación → deletes exactos por PK en orden de dependencias → reconstrucción por servicios → registro y manifiesto → comprobación de invariantes → commit.

No se autoriza por slug, prefijo, email ni organization_id. El primer run no adopta registros preexistentes. La diferencia de filas antes/después del builder, bajo locks, enumera lo creado en tablas permitidas; cambios a filas anteriores abortan. Un rollback conserva el conjunto previo y el registro. Secuencias PostgreSQL pueden avanzar tras un rollback, sin perder filas; no se reinician.

## I. Datos ajenos

Toda fila registrada debe seguir existiendo y mantener su fingerprint. Una fila nueva referida por FK a un padre demo, usuario compartido, sesión de usuario demo, token de recuperación, archivo asociado o registro alterado impide el reset. Registro incompleto/manipulado también aborta. Se comprueba que no desaparezcan ni cambien datos ajenos durante el borrado y la reconstrucción.

V1 aborta conservadoramente ante cualquier jobs, failed_jobs, job_batches, notifications, billing_operations o billing_events existente, aunque pudiera ser ajeno. No intenta adivinar referencias dentro de payloads y no limpia esas tablas para continuar. Esto exige revisión explícita de sandbox antes del primer run; no significa autorización para vaciarlas.

## J. Efectos externos

En el proceso, NotificationDispatcher se reemplaza por un sumidero para los eventos esperados (citas, activaciones, leads y pagos); no persiste notificaciones ni registra destinatarios. Eventos desconocidos fallan.

HTTP global interceptado antes de enviar, gateway Mercado Pago bloqueado, Mail/Notification/Bus bloqueados y eventos de encolado/procesamiento interceptados. Configuración temporal de canales deshabilitada y mailer array. Callbacks afterCommit inesperados se rechazan al registrarlos: no se espera a un fallo después de confirmar. Un intento capturado por otro servicio queda marcado y obliga al rollback antes del commit. Instancias/configuración/usuario/reloj se restauran al finalizar.

Esto protege los transportes actuales de la aplicación; añadir otros transportes requiere actualizar la barrera y sus pruebas, no recurrir a conexiones directas fuera de estos servicios.

## K. Concurrencia

PostgreSQL: advisory lock transaccional (17012026,1), lock_timeout 2 segundos, statement_timeout 30 segundos. Se bloquean en orden fijo todas las tablas conocidas del sandbox con SHARE ROW EXCLUSIVE; es una ventana breve de exclusión de escrituras, no sólo sobre filas demo. Lecturas siguen disponibles. Esquema revalidado después del lock. No se reintenta silenciosamente un reset fallido.

Pruebas con dos sesiones PDO independientes: segundo reset rechazado, timeout ante escritor previo y escritura concurrente impedida durante la reconstrucción. Dry-run usa REPEATABLE READ, READ ONLY y no consume secuencias ni crea runs.

## L. Tests

| Ejecución | Tests exitosos | Fallidos | Aserciones |
| --- | ---: | ---: | ---: |
| Suite completa, incluyendo SQLite y PostgreSQL aislado | 430 | 0 | 4219 |
| Comprobación adicional tras endurecer DB_URL (también rechaza el texto 0) | 1 | 0 | 34 |

La suite completa incluye 17 casos específicos en SQLite y 20 en PostgreSQL (los mismos 17 más tres de concurrencia). La comprobación adicional repite una prueba existente; no se presenta como un test único nuevo. Pint aplicado a todos los archivos PHP de esta tarea. Instancia PostgreSQL temporal detenida correctamente tras las pruebas.

Incluyen guardas negativas, acerca.mx, DB/usuario/ruta/archivo/URL incorrectos, catálogo/actor, cero escrituras en dry-run, huella obsoleta, rollback, registro incompleto/modificado, relación manual, usuario compartido, uploads, datos ajenos, colas opacas, bloqueo HTTP/mail/MP/jobs/afterCommit incluso si se captura la excepción, idempotencia lógica, saldos, snapshots, duración/fechas de citas, progreso y navegación de páginas reales.

## M. Comandos locales de pruebas

PowerShell, con PHP local y vistas compiladas en temporal:

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
$env:VIEW_COMPILED_PATH=Join-Path $env:TEMP 'acerca-demo-test-views'
& C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --filter 'Tests\Feature\SandboxDemoTest'
```

Para PostgreSQL se inicializó un clúster temporal con initdb, auth trust exclusivamente en loopback, usuario demo_test, base acerca_sandbox y puerto 55439. DEMO_PG_TEST_DIR señala su directorio real; las pruebas rechazan cualquier otro servidor. La suite completa se ejecuta con esa variable para incluir los tests PostgreSQL, manteniendo SQLite como conexión por defecto para las demás pruebas.

```powershell
$env:DEMO_PG_TEST_DIR='RUTA_TEMPORAL_VERIFICADA_DEL_CLUSTER'
& C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit
```

Sin DEMO_PG_TEST_DIR, la clase PostgreSQL se omite explícitamente; no busca servidores ni usa acerca_dev. El clúster temporal se detiene al finalizar; no se instala ningún servicio del sistema. La prueba directa del comando en Windows, sin inyección, devolvió ABORT: host_identity.

## N. Futuro dry-run remoto — NO ejecutado

Sólo después de autorización posterior para deploy, migración aditiva, instalación del archivo externo y revisión de la ventana operativa:

```sh
sudo -n -u efrabiz -H bash -c 'cd /var/www/vhosts/efra.biz/httpdocs && /opt/plesk/php/8.2/bin/php artisan sandbox:demo-reset --dataset=efra-demo-v1 --dry-run'
```

Si hay más de un administrador válido, añadir --actor=ID_VERIFICADO. No se ha ejecutado este comando en efra.biz. La revisión actual es del código local.
