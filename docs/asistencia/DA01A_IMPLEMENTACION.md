# DA-01A — Implementación local y evidencias

**Fecha:** 28-11-2026. **Estado:** implementación local aceptada por el propietario; validación SQLite y PostgreSQL 18.6 aprobada. Sin disponibilidad en producción. Actualización documental al iniciar diseño 5.02: DA-01B también fue implementado y aceptado localmente; ver [su cierre](DA01B_IMPLEMENTACION.md). No cambia la evidencia histórica de este informe.

## 1. Resultado

Se implementó el perfil personal del empleado con autenticación existente, organizaciones autorizadas, aceptación del titular, gestión de concesiones y cambio de contraseña propio. El acceso laboral es independiente de las membresías administrativas. Retirar una concesión no desactiva la cuenta, no modifica sus roles y no afecta otras organizaciones.

La ejecución siguió la autorización expresa del propietario sobre `DA01A_PROPUESTA_TECNICA.md`. Base `master`, commit `c5f141d40f891dc1f6b9778779af9ee3f8372b90`, checkout `C:\xampp\htdocs\acerca\site`. No se crearon ramas/worktrees, commits, push ni despliegues. Las auditorías y el Plan Maestro se conservaron. En el cierre posterior se consolidó el registro de decisiones y la documentación relacionada, respetando IDs y cambios del propietario.

**La aplicación permanece deshabilitada por defecto:** `config/attendance.php` contiene `enabled=false` y una allowlist vacía. Sólo las pruebas habilitan sus organizaciones ficticias. El código exige además entorno `local` o `testing`. No se activó para clientes existentes ni se editó `.env`.

## 2. Comportamiento implementado

- **Empleado exclusivo:** inicia sesión por el mecanismo vigente y llega a `/mi-espacio`, sin membresía administrativa ni paso por bienvenida administrativa. Los accesos directos a administración se deniegan.
- **Administrador-empleado:** conserva su destino y permisos administrativos. El menú ofrece “Mi espacio laboral”; el portal personal ofrece “Panel de gestión” sólo cuando corresponde.
- **Varias organizaciones:** selector de concesiones propias; contexto `employee_organization_id` separado del `organization_id` administrativo. Se revalidan cuenta, organización y concesión en cada petición. Un contexto retirado no se sustituye silenciosamente durante una mutación.
- **Responsable autorizado:** necesita membresía administrativa vigente y autorización expresa en su organización. El rol de administrador, superadministrador o ejecutivo comercial no concede por sí mismo gestión laboral. Los permisos iniciales sólo se aprovisionaron en fixtures de pruebas.
- **Asociación comprobada:** la UI permite proponer acceso a una cuenta activa ya vinculada al tenant o con aceptación personal previa en él. No hay búsqueda global, captura de correo para apropiarse de una cuenta, alta de cuentas nuevas ni membresía administrativa temporal.
- **Aceptación:** el titular autenticado confirma con contraseña actual y CSRF mediante POST. GET nunca acepta. El servidor deriva sujeto y tenant; el responsable no puede aceptar por otra persona. Reotorgar acceso exige una nueva aceptación.
- **Estados:** `pending_acceptance`, `active`, `historical`, `withdrawn`, `security_revoked`. Histórico conserva consulta del perfil, sin reportes reales. Retiro y revocación deniegan esa concesión, preservando los demás accesos.
- **Contraseña propia:** contraseña actual, confirmación y reglas vigentes; hash nativo, rotación de remember-token, regeneración de sesión y conservación de la sesión actual. Las otras sesiones protegidas y cookies antiguas pierden acceso; se invalidan los tokens de recuperación pendientes del titular, sin tocar otras cuentas.
- **Contacto:** nombre y correo de la cuenta en sólo lectura. No hay edición global de contacto ni datos laborales adicionales.

Las respuestas personales son privadas, no almacenables y no indexables; no incorporan el heartbeat de presencia administrativa. Las mutaciones tienen CSRF, limitación de frecuencia, listas de campos permitidos y control de revisión. La UI reutiliza logo, iconos, formularios, colores y componentes de Acerca.

## 3. Tablas y límites de persistencia

Migración creada: `database/migrations/2026_11_28_000001_create_employee_access_tables.php`.

| Tabla | Propósito e invariantes |
|---|---|
| `employee_access_managers` | Autorización explícita por organización/cuenta, autor y fechas de autorización/retiro. Pareja única; FK a organización y usuarios. No hay UI para autoconcederse o delegar este permiso. |
| `employee_access_grants` | Concesión única por organización/cuenta, estado, revisión y evidencia de aceptación del ciclo vigente. FK de sujeto y actores; CHECK de estados/revisiones/aceptación coherente e índices para resolver acceso por usuario y tenant. |
| `employee_access_events` | Auditoría de transiciones de acceso: actor, origen/destino, revisión, motivo tipificado y fecha. FK compuesta a concesión del mismo tenant; una entrada por revisión. Sin endpoints de edición o borrado. **No contiene marcajes de asistencia.** |

Las FK usan `RESTRICT`; no hay cascadas de borrado del historial. No se alteraron tablas de usuarios/membresías ni se hicieron backfills. La migración usa restricciones portables ejercitadas en SQLite y posteriormente en PostgreSQL 18.6 real; ver sección 8. Es un archivo de migración para tres tablas, no tres archivos independientes.

El servicio confirma cambio y evento en una transacción. Bloquea organización, actor y filas de autorización antes de modificar una concesión; vuelve a comprobar permisos y revisión. Se comprobó que un fallo de escritura del evento revierte el cambio completo. SQLite no demuestra los locks ni las carreras de PostgreSQL.

Los eventos se añaden desde el servicio; no se afirma inmutabilidad frente a un administrador de base de datos. La revisión futura de privilegios PostgreSQL debe cubrir esta tabla.

## 4. Rutas

| Método | Ruta | Nombre y autorización |
|---|---|---|
| GET | `/mi-espacio` | `employee.home`: propio perfil o aceptación; cuenta y concesión elegibles |
| GET | `/mi-espacio/organizaciones` | `employee.organizations`: únicamente concesiones propias elegibles |
| POST | `/mi-espacio/contexto` | `employee.context`: selección validada por servidor |
| POST | `/mi-espacio/accesos/{grant}/aceptar` | `employee.access.accept`: titular, tenant, revisión, contraseña y confirmación |
| GET | `/mi-espacio/cuenta/seguridad` | `employee.security`: concesión propia aceptada |
| PUT | `/mi-espacio/cuenta/password` | `employee.password.update`: sólo identidad de sesión; sin IDs de cuenta externos |
| GET | `/admin/employee-access` | `admin.employee-access.index`: responsable explícito del tenant actual |
| POST | `/admin/employee-access` | `admin.employee-access.store`: proponer concesión de candidato comprobado |
| PATCH | `/admin/employee-access/{grant}` | `admin.employee-access.update`: transición autorizada en el tenant actual |

Las rutas de login, recuperación, activación y logout actuales conservan sus contratos. No se crearon rutas de invitación/QR, dispositivos, centros, puntos de checado o captura de asistencia.

## 5. Archivos y arquitectura

| Grupo | Archivos principales |
|---|---|
| Dominio de acceso | `app/Attendance/EmployeeAccess.php`, `EmployeeAccessFeature.php`, `EmployeeContext.php`; `app/Models/EmployeeAccessGrant.php`; `app/Policies/EmployeeAccessPolicy.php` |
| HTTP | `EmployeePersonalContext`, `EmployeeAccessRequest`, `Employee/PortalController`, `Admin/EmployeeAccessController` |
| Integración acotada | `AuthController`, `AuthorizeAdmin`, `ObserveSitePresence`, `AppServiceProvider`, `bootstrap/app.php`, `routes/web.php`, menú de perfil administrativo |
| Interfaz | `resources/views/layouts/employee.blade.php`, `resources/views/employee/`, `resources/views/admin/employee-access/index.blade.php`, `public/assets/employee/portal.css` |
| Layout administrativo | Se omite el aviso comercial de “sólo lectura” exclusivamente en la nueva gestión de concesiones, independiente de contratación. Las demás pantallas conservan el aviso. |
| Configuración | `config/attendance.php`; marcador en `config/acerca.php` |
| Pruebas | `tests/Concerns/CreatesEmployeeAccess.php`, `EmployeeAccessTest.php`, `EmployeeAccessViewsTest.php`, corrección de `AdminNavigationTest.php` |
| Evidencia visual | Exportación opt-in desde tests y servidor estático `tests/Support/employee-access-preview.cjs`, sin bootstrap Laravel ni conexión de datos |

Las concesiones referencian `users.id`; no dependen estructuralmente de correo, username o número de empleado. Esto permite integrar los mecanismos futuros de D-016/D-017 sin duplicar cuentas ni reescribir claves laborales. No se implementaron esos mecanismos.

**Delegación futura a residentes:** el permiso de gestión está separado de la concesión personal y de los roles de otros módulos. Una futura autorización restringida deberá asociar alcances de centros/empleados a la autorización del responsable y aplicarlos en políticas, consultas y servicios, incluyendo listados y mutaciones. El actual permiso de organización es amplio dentro de ese tenant: no debe asignarse a un residente como sustituto de ese alcance. La futura entrada para residentes no deberá obligarlos a recibir membresía administrativa. No se añadieron campos de centros, roles de residente ni facultades delegadas en DA-01A.

## 6. Pruebas y verificación

### Destino efectivo y contención

En la entrega inicial se ejecutó `phpunit.xml`, que fuerza `APP_ENV=testing`, SQLite `:memory:` y DB_URL vacío. El fixture nuevo comprueba explícitamente driver y destino en cada prueba. Se conservaron el bootstrap de cachés aisladas y `TestDatabaseSafety`; se rechazó ejecutar con overrides de los runners PostgreSQL/Billing/DEMO.

Sólo para el proceso de pruebas: `ACERCA_OFFLINE_AUDIT=1`, caché/sesión/correo `array`, cola `sync`, log `null`. El modo offline bloquea HTTP no simulado y sustituye correo con `Mail::fake()`. Se usaron `RefreshDatabase` y cuentas `example.test` en memoria. En esa entrega inicial no se ejecutaron migraciones PostgreSQL. La autorización posterior permitió únicamente el laboratorio desechable de la sección 8. No se migraron bases habituales/persistentes de Acerca ni se usaron seeders generales, correo real, conexiones remotas o limpieza de cachés de aplicación.

### Resultado final

| Ejecución | Resultado |
|---|---|
| Regresión inicial solicitada, repetida íntegramente | **90 pruebas, 1.459 aserciones, todas aprobadas** |
| Ejecución conjunta: esas 90 + 23 pruebas nuevas | **113 pruebas, 1.771 aserciones, todas aprobadas**, 35,113 s |
| Revisión posterior al último ajuste del encabezado móvil, sólo presentación | **11 pruebas, 319 aserciones, todas aprobadas** (`AdminNavigationTest` + `EmployeeAccessViewsTest`) |
| Sintaxis | PHP nuevo sin errores; `node --check` del servidor estático correcto |
| Diff | `git diff --check` sin errores de whitespace; advertencias informativas de normalización CRLF/LF |
| Responsive | Siete pantallas medidas a 320 px sin desbordamiento horizontal; capturas a 390 px y 1.440 px |

Salidas: `evidencias/DA01A_REGRESION_2026-11-28.txt`, `DA01A_COMPLETA_2026-11-28.txt`, `DA01A_UI_FINAL_2026-11-28.txt` y `DA01A_RESPONSIVE.json`. La salida `DA01A_FOCAL_2026-11-28.txt` conserva la primera ejecución aprobada de 20 pruebas; el conjunto final tiene 23 nuevas.

La regresión cubrió `AccountActivationTest`, `RememberLoginTest`, `PasswordRecoveryTest`, `LoginRateLimitTest`, `SaasMembersTest`, `SaasIsolationTest`, `ClientOnboardingTest`, `CommercialExecutiveTest`, `ProfileMenuTest`, `AdminNavigationTest` y `WelcomePresentationTest`.

Las pruebas nuevas comprueban dos tenants ficticios, empleado exclusivo, administrador-empleado, multiempresa, ausencia de bypass interno/comercial, alta acotada, aceptación propia, contraseñas incorrectas, CSRF real habilitado en pruebas negativas, throttling, campos privilegiados rechazados, IDs ajenos del mismo tenant y de otro, retiro/histórico/seguridad, reaceptación, revisión obsoleta, cuenta/organización/responsable inactivos, separación de sesiones de contexto, cookies recordadas, contraseñas débiles, recuperación pendiente, restricciones DB y rollback de auditoría.

**AdminNavigationTest:** se retiraron las constantes obsoletas `#0F766E`/`🔐`. Se comprueba igualdad con el marcador definido en el archivo fuente, formato hexadecimal, emoji no vacío y ausencia de configuración por `ADMIN_BUILD_MARKER` en `.env.example`. Se conservaron los checks que lo muestran sólo dentro del panel interno y lo excluyen de portada pública y panel de cliente. No se eliminó esa cobertura de seguridad/visibilidad.

Comando del conjunto completo, aplicando antes las guardas y variables indicadas:

```powershell
C:/xampp/php/php.exe vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --colors=never --do-not-cache-result --filter 'Tests\\Feature\\(AccountActivationTest|RememberLoginTest|PasswordRecoveryTest|LoginRateLimitTest|SaasMembersTest|SaasIsolationTest|ClientOnboardingTest|CommercialExecutiveTest|ProfileMenuTest|AdminNavigationTest|WelcomePresentationTest|EmployeeAccessTest|EmployeeAccessViewsTest)::'
```

Para regenerar HTML ficticio, añadir `DA01A_EXPORT_UI=1` al proceso de tests. El servidor estático se inicia con `node tests/Support/employee-access-preview.cjs` y sólo escucha en `127.0.0.1:8784`; acepta GET/HEAD, nunca mutaciones. Las pruebas HTTP de Laravel validan los flujos funcionales; la revisión de navegador valida presentación de esas respuestas exportadas. No se afirma una sesión interactiva contra una base persistente.

## 7. Capturas de las interfaces implementadas

Capturas nativas del navegador sobre respuestas reales de Laravel generadas con datos ficticios. No son wireframes. CSRF de la exportación sustituido por valor de prueba. La revisión incluyó escritorio/móvil, estados activo/histórico/revocado, aceptación, seguridad y gestión.

| Interfaz | Captura |
|---|---|
| Perfil escritorio | [UI-EMP-001 escritorio](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-001-escritorio.jpg) |
| Perfil móvil | [UI-EMP-001 móvil](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-001-movil.jpg) |
| Selector multiempresa | [UI-EMP-002](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-002-organizaciones-movil.jpg) |
| Gestión escritorio | [UI-EMP-003 escritorio](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-003-gestion-escritorio.jpg) |
| Gestión móvil | [UI-EMP-003 móvil](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-003-gestion-movil.jpg) |
| Aceptación del titular | [Aceptación](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-aceptacion-movil.jpg) |
| Cambio de contraseña | [Seguridad](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-seguridad-movil.jpg) |
| Acceso histórico | [Histórico](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-historico-escritorio.jpg) |
| Concesión revocada | [Revocación](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-revocado-movil.jpg) |

![Perfil personal en escritorio](C:/xampp/htdocs/acerca/site/docs/asistencia/evidencias/capturas/UI-EMP-001-escritorio.jpg)

## 8. Cierre PostgreSQL autorizado (28-11-2026)

El propietario aceptó el resultado funcional/visual de A y autorizó una instancia local aislada y desechable. No se repitió la auditoría general ni se regeneraron las capturas. Evidencia completa: [DA01A_POSTGRESQL.txt — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

### Aislamiento comprobado antes de migrar

El mecanismo existente instala `TestDatabaseSafety` antes de los traits de migración, bloquea conexiones no permitidas y evita cachés normales de configuración/rutas. Se agregó una rama opt-in exclusiva con `DA01A_PG_MANIFEST`, sin ampliar la lista general de bases permitidas. El runner no lee `.env` para determinar destino; genera configuración privada que fuerza DB, entorno, transportes simulados y variables de aislamiento.

- Binarios ya instalados: **PostgreSQL 18.6**, Windows x64; PHP **8.2.12**, PHPUnit **11.5.56**.
- Host efectivo **127.0.0.1**, puerto **55441**, instancia creada desde cero en `%TEMP%/acerca-da01a-pg-2db18ac4d11c/data`.
- Base final de pruebas **acerca_da01a_test_2db18ac4d11c**; runner **da01a_runner_2db18ac4d11c**; esquema `public`; identificador de sistema **7713263379239972796**.
- Runner sin SUPERUSER, CREATEDB, CREATEROLE, REPLICATION ni BYPASSRLS. Propietario de `public` sólo para DDL de pruebas; no es el rol productivo propuesto. Sin CONNECT a `postgres`/`template1`, sin CREATE sobre el esquema guardián; propietario de base distinto del runner.
- Función de identidad en esquema protegido devuelve exclusivamente directorio e identificador de la instancia. Se contrastan con manifiesto generado, usuario/base/schema/host/puerto y flags efectivos antes de cualquier consulta de test. No se concede `pg_read_all_settings` ni se amplían privilegios en una instancia existente.
- Puerto ocupado o directorio preexistente detiene el runner. Pruebas negativas rechazan `acerca_dev`, `acerca_sandbox`, `acerca_prod`, `acerca_test`, otra base, host/puerto/rol/esquema alternativos y overrides URL/read. No hubo conexión a bases habituales.
- Datos ficticios de Horizonte y Valle; mail/cache/session en `array`, HTTP externo bloqueado, correo simulado. La autenticación trust del laboratorio se limita a esta instancia efímera en loopback, con usuarios nuevos sin datos reales; no modifica configuración del servicio habitual.
- El primer arranque dentro del sandbox no pudo crear el token de proceso de Windows. El mismo runner se ejecutó después fuera de esa restricción, manteniendo todas las guardas de destino. No hubo cambio de privilegios de bases existentes.
- Al terminar se volvió a comprobar identidad de instancia, se eliminó exclusivamente su base, se detuvo ese servidor y se borró su directorio temporal tras verificar ruta absoluta y ausencia de `postmaster.pid`. Limpieza confirmada en el transcript.

### Resultados efectivos

| Conjunto | Resultado y alcance |
|---|---|
| Funcional y regresión PostgreSQL | **90 pruebas / 1.261 aserciones**, aprobadas; 43,250 s. |
| PostgreSQL específico | **8 pruebas / 133 aserciones**, aprobadas; 25,405 s. |
| Total PostgreSQL de la ejecución final | **98 pruebas / 1.394 aserciones**, sin fallos. |
| Regresión SQLite tras adaptar los tests | **33 pruebas / 600 aserciones**, aprobadas; 6,791 s: EmployeeAccessTest, EmployeeAccessViewsTest y AdminNavigationTest. |

La selección PostgreSQL incluye EmployeeAccessTest/Views, AccountActivation, RememberLogin, PasswordRecovery, LoginRateLimit, SaasMembers, SaasIsolation, ProfileMenu y AdminNavigation. Comprueba todas las superficies de autenticación, acceso, roles, tenant y navegación que consume A. No se repitieron ClientOnboarding, CommercialExecutive y WelcomePresentation en este cierre: ya pasaron en las 113 pruebas iniciales y no hubo cambio nuevo de código de aplicación. No se corrieron suites ajenas de pagos, Menús, Agenda o Fidelización por inercia.

Comprobaciones PostgreSQL:

1. Migraciones completas en la base nueva, catálogo de las tres tablas: **10 FK, 6 CHECK y 11 índices**, incluyendo 4 restricciones únicas más 3 PK. Todos los constraints consultados validados. FK compuesta org/grant y borrado RESTRICT ejercitados, estados inválidos, revisión cero, aceptación incoherente, actores/usuarios inexistentes y duplicados rechazados. SQLSTATE 23503/23505/23514 comprobados en casos específicos.
2. Rollback de la última migración elimina sólo sus tres tablas; reaplicación del archivo las recrea. Es la misma migración aprobada, sin cambios de esquema.
3. Dos organizaciones ficticias: empleado exclusivo sin admin, doble rol conservado, selector multiempresa, contexto separado, IDs ajenos denegados, restricciones de responsable e inexistencia de bypass interno/comercial. Con sesión activa o remember previo, una concesión revocada deja de servir; se puede cambiar a la otra empresa sin revocar sus accesos administrativos.
4. Procesos PHP independientes con conexiones PostgreSQL separadas; bloqueo observado en `pg_stat_activity`, no simulado mediante peticiones secuenciales. Dos propuestas simultáneas generan una concesión y un evento; la segunda recibe 422.
5. Revocación primero frente a aceptación: revocación confirmada, aceptación obsoleta 409, sin resurrección. Aceptación primero: aceptada, revocación con revisión anterior 409; recargar y enviar revisión vigente sí revoca. La UI no aplica silenciosamente una intención basada en estado viejo. Eventos consecutivos conservados.
6. Retiro del responsable y eliminación de su membresía mientras espera por lock: se reautoriza y deniega 403, sin concesión ni evento nuevos.
7. Cambio simultáneo de contraseña propia desde dos organizaciones: lock del User global serializa; primer cambio válido, segundo con contraseña anterior 422. No altera eventos de acceso ni cuenta ajena.
8. `READ COMMITTED` efectivo. Fallo forzado de inserción de auditoría revierte estado y revisión; las transacciones confirmadas persisten y son visibles desde otro proceso. No se observaron deadlocks en estos escenarios; no equivale a una prueba de carga o ausencia universal de deadlocks.

### Ajustes realizados

Sólo infraestructura y pruebas: runner/guarda de identidad, worker y suite PostgreSQL; fixture permite exclusivamente memoria o el nuevo laboratorio verificado. Cada fallo de integridad esperado usa savepoint para no dejar abortada la transacción exterior en PostgreSQL. El test de fallo de auditoría usa trigger PostgreSQL o SQLite según driver. La observación de locks limpia el snapshot estadístico antes de cada lectura, pues PostgreSQL conserva estadísticas dentro de la transacción que sostiene el bloqueo. También se corrigieron filtro/nombre de método del runner durante su preparación. Las ejecuciones intermedias fallidas no se contabilizan como validación; el transcript conserva la ejecución final aprobada.

**No se detectó un defecto de aplicación que requiriera corrección:** sin cambios nuevos en servicio, auth global, esquema aprobado o UI de A. `AdminNavigationTest` sigue comprobando marcador desde fuente y visibilidad restringida; volvió a pasar en ambos motores. Se conserva **#0E7490 + 🧭**: este cierre agrega tests/documentación, no código o recursos de aplicación.

Reproducción Windows con los binarios existentes y permiso para iniciar procesos PostgreSQL locales:

```powershell
C:/xampp/php/php.exe tests/Support/run-da01a-postgres.php
```

El comando siempre crea una instancia nueva y elimina la propia al finalizar; nunca acepta nombre de base arbitrario. Si falla la comprobación de propiedad, se niega a limpiar un destino incierto. No usar `artisan migrate` con el `.env` habitual para reproducir estas pruebas.

### Compatibilidad y riesgos residuales

La documentación remota disponible (`docs/SANDBOX_PLESK_MERCADOPAGO.md`) reporta PostgreSQL **14.24** y rol de producción sin privilegios globales; no se volvió a conectar al servidor ni se presume su versión actual. Sólo hay binarios locales 18 instalados. **No se ejecutó PostgreSQL 14.**

Revisión estructural favorable: tipos bigint/integer/varchar/timestamp, PK/UNIQUE, CHECK de fila, FK compuestas con RESTRICT, índices B-tree y transacciones/SELECT FOR UPDATE existen en PostgreSQL 14; la migración no necesita extensiones ni sintaxis exclusiva de 15–18. Referencias oficiales: [restricciones](https://www.postgresql.org/docs/14/ddl-constraints.html), [bloqueos explícitos](https://www.postgresql.org/docs/14/explicit-locking.html), [aislamiento transaccional](https://www.postgresql.org/docs/14/transaction-iso.html). Esto es compatibilidad estructural, no prueba de despliegue. La documentación de la versión 14 ya la marca sin soporte; revisar esa condición operativa antes de una publicación, sin actualizar servidor en esta intervención.

Antes de disponibilidad persistente/remota: ensayo autorizado en motor/rol/esquema destino, propietario/grants de nuevas tablas y secuencias, respaldo/restauración con política existente y revisión del mínimo privilegio del runtime. Los eventos no tienen endpoints de edición/borrado, pero un propietario de tabla puede modificarlos: no se afirma inmutabilidad frente al DBA. El lock por organización serializa gestión de accesos; no trasladarlo al futuro motor de marcajes. No se midió carga ni latencia productiva. La comprobación de sesiones es HTTP automatizada con sesión de prueba, no una nueva sesión de navegador contra datos persistentes.

## 9. Estado de cierre y siguiente paso

| Condición | Estado |
|---|---|
| Implementación local, UX y aceptación del propietario | Satisfecha; capturas anteriores conservadas. |
| SQLite, regresión inicial y cobertura negativa | Satisfecha; 113 pruebas iniciales y repeticiones focalizadas indicadas. |
| PostgreSQL real, integridad, concurrencia y dos tenants | Satisfecha en 18.6 desechable; 98 pruebas. |
| PostgreSQL 14 exacto, rol/backup remoto y publicación | Pendiente para cualquier futura operación persistente; no autorizado aquí. |
| Migración de A | Un archivo creado localmente, probado en memoria y laboratorio desechable, sin aplicar a bases persistentes de Acerca. |
| DA-01B | Diseño en `DA01B_PROPUESTA_TECNICA.md`; siete lotes de migración propuestos, ninguno creado/ejecutado. Requiere aprobación técnica. |

Repositorio al cierre: misma rama `master` y HEAD `c5f141d40f891dc1f6b9778779af9ee3f8372b90`; cambios locales de A y documentos del propietario conservados, tests/soporte y consolidación documental añadidos. `git diff --check` sin errores; sin commits, push, ramas nuevas o despliegues. Plan Maestro, `.env`, Proyecto Base y bases habituales intactos. Módulo continúa `enabled=false`, allowlist vacía y sólo local/testing.

DA-01A queda **cerrado como incremento local validado**, con pendientes operativos expresos; no se declara validado en PostgreSQL 14 ni disponible en producción. Próximo paso: revisar y autorizar el paquete técnico de DA-01B. Residentes, cookie laboral, coincidencia numérica, Web Push, offline, centros, placas, geocercas y marcajes siguen sin implementar. El trabajo de esta intervención se detiene tras el cierre documental de A y la propuesta B.
