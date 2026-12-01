# Demo local de seis meses

> ARCHIVO HISTÓRICO — procedimiento retirado del código el 10 de noviembre de 2026.
> `demo:operational-history` ya no está disponible. Las instrucciones siguientes
> documentan su funcionamiento anterior y no deben ejecutarse. Se conservan los
> datos existentes y todos los servicios reales de Agenda y Fidelización.

Comando histórico explícito, fuera de los seeders generales y del despliegue:

```powershell
php artisan demo:operational-history --attach-existing-user
php artisan demo:operational-history --execute --attach-existing-user
```

Sin `--execute` no escribe. La asignación adicional de `referencia@example.test` requiere
`--attach-existing-user`; no cambia contraseña, sesiones ni membresías anteriores.
El usuario debe existir, estar activo y haber completado su activación.

Por defecto sólo acepta APP_ENV local, URL localhost/loopback y PostgreSQL local `acerca_dev`,
comprobando también la base efectiva. En pruebas sólo SQLite `:memory:`.
Rechaza efra.biz, acerca.mx, conexiones de lectura/escritura alternativas y slugs
ocupados por organizaciones no identificadas como fixtures.

La organización tiene slug `demo-agenda-fidelizacion-6m` y marcador de datos
`DEMO_LOCAL_OPERATIONAL_6M_V1`. Usa el Pro activo del catálogo local y congela sus
condiciones existentes, sin normalizar precios, capacidades ni contratos previos.
El contrato es ficticio: cobertura simulada desde seis meses antes, renovación un
mes después de la fecha base y cero cargos/pagos/operaciones de proveedor.

Agenda reutiliza BookingService, disponibilidad y cambios de estado. Fidelización
reutiliza configuración, visitas y canjes; la técnica de reloj histórico es la misma
de LoyaltyDemoSeeder. Nombres, teléfonos 000... y contactos example.test son ficticios.
No envía notificaciones ni crea trabajos de prueba.

La generación completa usa una transacción y bloqueo. Repetir conserva los datos
existentes del dataset y no los reinicia, borra ni extiende automáticamente. El primer
registro fija las fechas de la demostración. Un estado incompleto o ajeno se rechaza.

Para acceder: iniciar sesión con las credenciales existentes de referencia@example.test;
Mi cuenta → Cambiar empresa → Agenda y Fidelización. Barbería Acerca se conserva.

Primera ejecución autorizada: organización 16, usuario 8, base 2026-10-17;
contrato 2026-04-17 a renovación 2026-11-17. El Pro encontrado localmente incluye
Agenda 10, Fidelización 500 y Menú digital 1,000 visualizaciones/una sucursal.
No equivale a la definición definitiva del catálogo remoto; no se modificó éste.

Agenda lista no significa checklist global completo: Menú y las verificaciones de
onboarding pueden quedar pendientes. El comprobador actual tampoco tiene un caso
específico de Fidelización en `moduleChecks`; no se manipulan sus resultados ni se
marcan pruebas manuales como realizadas para alcanzar artificialmente el 100 %.

## Preparación controlada para efra.biz

La opción `--efra` reutiliza DemoGuard/HostProbe: CLI, usuario efrabiz,
ruta exacta del vhost, autorización externa de root, entorno production,
APP_URL=https://efra.biz y conexión efectiva acerca_sandbox. Exige ambos permisos
externos true/true y verifica ambos workers inactive. No utiliza reset ni
normaliza el catálogo. acerca.mx queda rechazado.

Requiere un usuario organizacional ya activo y previamente verificado mediante
`--expected-user-id=ID_REMOTO`; nunca crea usuarios, contraseñas ni invitaciones.
El correo referencia@example.test no existe en efra.biz al preflight del 17/10/2026:
antes de ejecutar, su creación y activación segura deben autorizarse por separado.
No se reutiliza el ID 8 local.

Comando preparado (no ejecutado remotamente):

```sh
php artisan demo:operational-history --efra --expected-user-id=ID_REMOTO --attach-existing-user --base-date=2026-10-17
php artisan demo:operational-history --efra --expected-user-id=ID_REMOTO --attach-existing-user --base-date=2026-10-17 --execute
```

El contrato demo usa Pro remoto vigente ($799, Agenda 10 y Fidelización ilimitada),
con snapshot y fechas 17/04/2026 a renovación 17/11/2026. Es cobertura manual
ficticia, no representa un pago recibido ni una prueba gratuita adicional. Incluye
las demás soluciones actuales de Pro sin modificar el plan ni contratos previos.
La fecha base fija reproduce 460 citas, 235 visitas y 35 recompensas. Una ejecución
posterior no cambia sus fechas ni extiende los datos.

Antes de autorizar: respaldo PostgreSQL custom actualizado y restaurado en base
independiente; hashes de filas históricas y cargas; copia privada sólo de archivos
reemplazados y registro de archivos nuevos. Transacción única para el dataset.
Si falla, rollback de esa transacción; tras commit, no borrar datos ni restaurar
base automáticamente. Recuperar código con el respaldo y elevar cualquier
corrección de datos para autorización. No incluye migraciones ni inicialización.
