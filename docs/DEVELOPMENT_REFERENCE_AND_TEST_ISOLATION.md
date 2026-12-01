# Referencia de desarrollo y aislamiento de pruebas

Referencia validada el 10 de octubre de 2026, 21:41:08 UTC (15:41:08 México).

- Origen: PostgreSQL local `acerca_dev`, 36 migraciones aplicadas y ninguna pendiente.
- Archivo: `storage/app/private/backups/acerca-dev-reference-20261010_214108.dump`, formato `pg_dump -Fc`.
- SHA-256: `7dbd809c371e37674d83c0248bc8f747c9ff12fb16888562e74875d4a49f4692`.
- Restauración independiente con `pg_restore --exit-on-error`: 53 tablas, 868 registros, conteos y huellas de todas las filas coincidentes. Base temporal retirada tras validar.
- Detalle por tabla en el JSON del mismo nombre. Se conservan los respaldos anteriores.

Se ejecutaron únicamente MenuDemoSeeder, MicrositeDemoSeeder y SmartLinkDemoSeeder después de comprobar sus tablas vacías. Se omitieron DatabaseSeeder, AdminUserSeeder, los seeders generales, onboarding y las actualizaciones del catálogo: no eran necesarios y algunos crean credenciales o actualizan definiciones existentes. Fidelización y Agenda ya tenían datos. Leads permanece sin registros: no existe un seeder independiente de Leads entre los seeders inspeccionados; no se ejecutó un escenario general para rellenarlo.

## Pruebas

`phpunit.xml` fuerza SQLite en memoria. Las dos configuraciones PostgreSQL fuerzan `acerca_test`, usuario `acerca_test_runner` y host local. La contraseña y APP_KEY están en `.env.testing`, excluido de Git; no usar credenciales administrativas en ese archivo.

El bootstrap de pruebas evita las cachés de configuración/rutas de la aplicación antes de cargar Laravel. TestCase instala una validación previa a la creación de conexiones y a los traits de migraciones. Los workers también la instalan. Sólo se admiten SQLite en memoria o PostgreSQL local `acerca_test` con el usuario dedicado; se rechazan URLs y configuraciones read/write. Los esquemas de concurrencia deben tener el prefijo de prueba y sufijo aleatorio esperado.

El usuario dedicado no es superusuario, no crea bases ni roles y no tiene privilegios de escritura ni propiedad sobre las tablas de desarrollo. No se modificaron los permisos de la aplicación ni de producción.

Validación de cierre:

- Primero, prueba funcional sin escrituras, fixtures ni migraciones: SQLite en memoria (1 prueba, 6 aserciones), PostgreSQL Agenda (1 prueba, 5 aserciones) y PostgreSQL Billing (1 prueba, 5 aserciones). Las tres omiten la configuración cacheada de desarrollo; PostgreSQL verifica con SELECT la base y el usuario efectivos.
- Suites dirigidas de Agenda, Fidelización, catálogo, recuperación de contraseña y protección: 226 pruebas, 2,038 aserciones, aprobadas en SQLite en memoria.
- Concurrencia PostgreSQL de Agenda/Fidelización: 3 pruebas, 78 aserciones. Concurrencia Billing: 1 prueba, 26 aserciones. Ambas aprobadas, exclusivamente en esquemas temporales de `acerca_test`; los workers usan la misma protección. No hubo cobros ni solicitudes reales a Mercado Pago.
- Se corrigió una expectativa desactualizada de LoyaltyFixturesTest: verificar los 30 consumidores sólo en las dos organizaciones de Fidelización, ya que SaasDemoSeeder también crea organizaciones comerciales sin consumidores. No se cambió el seeder ni la operación de producción.
- Comparación de `acerca_dev` antes y después: 53 tablas y 868 registros; huellas de todas las filas iguales al respaldo de referencia. También permanecen idénticas columnas, restricciones, índices y secuencias.
- No se ejecutaron seeders generales ni migraciones fuera de las bases de pruebas autorizadas. La validación de SMTP real queda pendiente para efra.biz.

Comando de comprobación sin conexiones de base de datos:

```powershell
C:/xampp/php/php.exe vendor/phpunit/phpunit/phpunit --configuration phpunit.xml tests/Unit/TestDatabaseSafetyTest.php
```

El respaldo PostgreSQL es de la base completa; no incluye archivos subidos, `.env` ni credenciales externas. La protección cubre los puntos de entrada Laravel existentes; código nuevo que cree PDO directamente o utilice credenciales administrativas puede eludirla y debe revisarse. La cuenta de pruebas no tiene privilegios de escritura sobre las tablas de desarrollo, aunque PostgreSQL puede permitirle conectarse a la base por permisos CONNECT de PUBLIC; no se alteraron los permisos generales de desarrollo. Los scripts locales de comparación y sus resultados están fuera de Git, en storage/app/private/backups.
