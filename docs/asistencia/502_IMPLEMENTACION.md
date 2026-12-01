# ACERCA — Implementación local 5.02

**Fecha:** 28-11-2026, America/Mexico_City. **Estado:** paquete P502-01–08 v1.0 implementado y validado localmente; entrega para revisión del propietario. No publicado ni activado. La aceptación operativa/piloto y PostgreSQL 14 exacto siguen pendientes.

**Actualización posterior:** el propietario aceptó el cierre técnico local. La corrección visual autorizada y sus nuevas capturas se documentan en [502_CORRECCION_VISUAL](502_CORRECCION_VISUAL.md). Los resultados de abajo conservan su fecha y alcance originales; no equivalen a publicación ni a una repetición de la batería PostgreSQL. La preparación del nuevo motor se encuentra en [MIGRACION_POSTGRESQL](../operacion/MIGRACION_POSTGRESQL.md).

## Alcance y resultado

Se incorporó el dominio laboral mínimo dentro de Laravel reutilizando autenticación, numeración, invitaciones, responsables y concesiones A/B. Employee existe sin User; la numeración pertenece a la organización y nunca se reasigna por baja o recontratación. La misma cuenta puede aceptar expedientes de dos organizaciones y conservar sus roles administrativos. Baja laboral, revocación de asociación y retiro de concesión son operaciones diferentes.

La entidad patronal tiene versiones de identidad; los periodos conservan la versión utilizada al alta/baja. Se implementaron alta independiente/con primer periodo atómico, correcciones acotadas, baja, cancelación programada, archivo/restauración, recontratación y transferencia atómica. Se impide solapamiento con la misma patronal; concurrencia entre patronales distintas exige motivo explícito. Fechas inclusivas y zona horaria determinan estado vigente/programado/finalizado.

La invitación B por sí sola no revela un expediente. Se requiere referencia ligada compatible, comprobación de otro responsable, propuesta de siete días y aceptación del titular con su contraseña en sesión propia. La UI pendiente muestra la referencia/solicitud, sin nombre del empleado ni historia patronal. No se permiten user_id arbitrarios ni reparación/reasignación de aliases; una identidad incompatible requiere el procedimiento excepcional futuro.

Todos los cambios de dominio pasan por `LaborDomain`: operación/campos permitidos, organización explícita, comprobación actual de facultades, revisión optimista, UUID idempotente y transacción. PostgreSQL serializa por organización y bloquea filas de identidad/autoridad; reintenta conflictos transaccionales hasta tres veces. Un reenvío sólo devuelve el resultado previo al mismo actor/payload y después de revalidar su autorización. Auditoría tipada por sujeto/revisión, con estado anterior/posterior y motivo; son eventos de gestión laboral, **no marcajes**. No hay llamadas nuevas a proveedores ni cambios de contraseña/grants por finalizar un periodo.

## Esquema y permisos

| Lote del 28-11-2026 | Resultado |
|---|---|
| 000009 | Índices UNIQUE `l502_identifier_identity` sobre `(organization_id,id,user_id)` de employee_access_identifiers y `l502_grant_identity` equivalente sobre employee_access_grants |
| 000010 | `employer_entities`, `employer_identity_versions` |
| 000011 | `employees` |
| 000012 | `employments` |
| 000013 | `employee_account_links`, `labor_management_permissions` |
| 000014 | `labor_domain_events` |

Siete tablas nuevas, seis archivos, sin backfill ni conversión de concesiones antiguas a empleados. FK compuestas restringen organización, persona, referencia, cuenta, concesión, patronal y versiones; restricciones de códigos/estado/nulabilidad/revisión y unicidad parcial conservan integridad. PostgreSQL utiliza fechas nativas/jsonb; SQLite aplica sus restricciones disponibles más validación estricta de fechas/calendario en el servicio. No se afirma equivalencia de todos los tipos de ambos motores.

Los `down` nuevos se niegan a retirar tablas con datos; el lote de índices exige que ya no exista la tabla de asociaciones. Roundtrip de los seis lotes probado únicamente con tablas vacías en laboratorio. No constituye autorización de rollback con historia laboral.

Facultades cerradas: `employee.view/create/edit`, `employer.view/manage`, `employment.create/edit/end/rehire`, `history.view`, `account.link`. Requieren responsable A vigente, membresía organizacional activa y permiso explícito con la misma época de autorización; un superadministrador/ejecutivo comercial no recibe bypass. Revocar/reautorizar al responsable no revive permisos anteriores. Provisión **sólo mediante fixtures**; no hay UI/seeder de delegación real. El campo de ámbito queda preparado para evolución compatible, sin residentes/centros.

Activación: `attendance.enabled=false`, `attendance.labor_enabled=false`, `identity.enabled=false`, lista de organizaciones vacía en fuente. Las pruebas habilitan sólo sus dos organizaciones ficticias. La navegación evita consultar el esquema nuevo con las flags apagadas. Marcador local actualizado de `#7C3AED 🔑` a **`#0F766E 🌿`**, conservando el componente existente; no se afirma que esté publicado.

## Rutas e interfaces

Prefijo administrativo `/admin/labor`, con sesión, contexto organizacional y autorización administrativa/laboral. Las mutaciones exigen CSRF, contexto consistente, revisión y command_id; los GET no mutan. Límite de 10 mutaciones/minuto por la ruta de administración y 5 en acciones personales, además de las protecciones heredadas.

| Método | Ruta relativa a /admin/labor | Acción |
|---|---|---|
| GET | `/`, `/employees` | Padrón y alta |
| GET | `/employers`, `/employers/{id}` | Patronales y versiones |
| GET | `/employees/{id}`, `/employees/{id}/history` | Ficha e historial, con facultades separadas |
| POST | `/employers`, `/employers/{id}/identity-versions` | Crear entidad/versionar nombre |
| PATCH | `/employers/{id}/state` | Archivo/restauración |
| POST / PATCH | `/employees`, `/employees/{id}` | Alta / corrección de ficha |
| POST | `/employees/{id}/employments` | Alta de periodo |
| POST | `/employments/{id}/end`, `/cancel`, `/rehire`, `/employer-transfer` | Baja, cancelación, recontratación, transferencia |
| PATCH | `/employments/{id}/dates` | Corrección acotada de fechas |
| POST | `/employees/{id}/account-links`, `/account-links/{id}/revoke` | Proponer/revocar asociación |

Personal: GET `/mi-espacio/expediente`; POST `/mi-espacio/expediente/asociaciones/{id}/accept`, `/reject`, `/revoke`. Cada solicitud usa titular/grant/contexto actuales y acciones propias requieren contraseña. Las lecturas y respuestas privadas heredan controles de sesión y caché privada.

Sidebar Operación: **Agenda → Control de asistencia → Fidelización → Leads → Menús → Micrositios → Smart Links → Tarjetas**. Enlace funcional sólo cuando el contexto está habilitado y tiene facultades. Navegación interna: Empleados, Entidades patronales y Accesos personales; no llenar el sidebar principal de pantallas laborales. D-056: tareas habituales visibles; correcciones/archivo detrás de “Configuración avanzada” mediante details/summary accesible. Pendiente/aceptado, límites e incompatibilidad permanecen visibles. No se alteró el catálogo comercial para hacer aparecer el enlace.

Código principal: [LaborDomain](../../app/Attendance/LaborDomain.php), [LaborPolicy](../../app/Attendance/LaborPolicy.php), [controlador](../../app/Http/Controllers/LaborController.php), [rutas](../../routes/labor.php), [vistas](../../resources/views/labor), [CSS](../../public/assets/employee/labor.css). Integración acotada en middleware/layouts/navegación/configuración. [Manifiesto de archivos y hashes — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

## Pruebas y resultados

Datos exclusivamente ficticios: Constructora Horizonte y una segunda organización ficticia reutilizada de A/B, patronales/personas generadas en memoria o clúster nuevo. No CPQ Concreto, personas reales ni datos de la base habitual.

| Validación final | Resultado | Evidencia |
|---|---|---|
| SQLite `:memory:`: selección completa inicial de regresión A/B + 5.02 | **165 pruebas, 2.391 aserciones, PASS** | [transcript — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| PostgreSQL 18.6: misma selección funcional | **165 pruebas, 2.241 aserciones, PASS** | [transcript final — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| PostgreSQL A: integridad/concurrencia/roundtrip | **8 pruebas, 132 aserciones, PASS** | Mismo transcript |
| PostgreSQL B: integridad/concurrencia/roundtrip | **10 pruebas, 201 aserciones, PASS** | Mismo transcript |
| PostgreSQL 5.02: procesos independientes/integridad/roundtrip | **8 pruebas, 279 aserciones, PASS** | Mismo transcript |
| Vistas después del ajuste responsive | **3 pruebas, 52 aserciones, PASS**; incluidas de nuevo en la selección final | [transcript UI — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Guardas de conexiones de pruebas | **2 pruebas, 12 aserciones, PASS** | [transcript — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Visual real renderizado por Edge | **21 combinaciones**, siete pantallas a 1440, 390 y 320 px, sin desbordamiento horizontal; teclado abre/cierra opciones avanzadas | [mediciones — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |

Total de la ejecución PostgreSQL final: **191 pruebas y 2.853 aserciones, todas aprobadas**. Se verificó su limpieza completa. No es una ejecución de todas las suites del repositorio: se repitió íntegra la selección de regresión inicial A/B (login, activación, recuperación, roles, tenancy, navegación, onboarding y seguridad), agregando las suites nuevas. La diferencia de aserciones entre motores deriva de ramas de prueba propias del motor; no de omitir suites en PostgreSQL.

Revisión complementaria: 28 archivos PHP pasaron `php -l`; `git diff --check` sin errores de whitespace y enlaces del informe/plan comprobados. [Registro de revisión — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Se detuvo el preview estático y se retiraron los tres perfiles temporales de navegador creados para estas capturas.

Comando SQLite reproducible: `php vendor/phpunit/phpunit/phpunit --colors=never --do-not-cache-result --filter '(EmployeeAccessTest|EmployeeAccessViewsTest|AccountActivationTest|RememberLoginTest|PasswordRecoveryTest|LoginRateLimitTest|SaasMembersTest|SaasIsolationTest|ProfileMenuTest|AdminNavigationTest|ClientOnboardingTest|CommercialExecutiveTest|WelcomePresentationTest|EmployeeIdentityTest|EmployeeIdentityViewsTest|LaborDomainTest|LaborViewsTest)::'`.

PostgreSQL: `php tests/Support/run-labor502-postgres.php`. Crea instancia nueva con nonce, puerto **55443** sólo loopback, rol runner sin superuser/createdb/createrole/replication/bypassrls, base/data_directory/system_identifier verificados mediante manifiesto A/B extendido. La limpieza verifica eliminación de su base, parada del clúster y retirada de su propio directorio. No usa `.env`, `acerca_dev` ni el puerto habitual. PostgreSQL requiere ejecución fuera del token restringido de Windows para iniciar su **propio** clúster; la revisión automática autorizó ese alcance ya aprobado por el usuario.

Incidencias resueltas: expectativa de lista cerrada de rutas personales ampliada conservando aserciones de ausencia de acceso con flag apagada; índice A adicional y orden de desmontaje de migraciones dependientes corregidos en pruebas; una espera de arranque de worker expiró durante capturas simultáneas, se cerró el navegador y se dio margen de arranque/lock acotado. El bloque repetido pasó 6/264 ([evidencia intermedia — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md)); después se añadieron contraejemplos y se repitió la selección completa final. No se relajaron las expectativas de resultados/locks/unicidad para obtener éxito.

`AdminNavigationTest.php`: se revisó el diff heredado de A/B. Sustituye el color/emoji anterior hardcodeado por igualdad con configuración fuente, formato hexadecimal y emoji no vacío; conserva renderizado en administrador interno y ausencia en contexto cliente/público. La prueba pasó en ambas regresiones. Las nuevas pruebas verifican también orden/gating laboral, rutas directas, lectura sin edición y rechazo entre organizaciones.

### Trazabilidad T502

| Criterio | Evidencia ejecutada |
|---|---|
| 01 | Empleado sin cuenta y rollback de alta conjunta fallida, sin grants/membresías implícitos |
| 02 | Reserva previa, ceros/24 distintos, número repetible entre tenants, no reutilización ni backfill |
| 03 | Pendiente sin nombres/historia, password propia, aceptación y revisión obsoleta; POST/GET en vistas |
| 04 | **Misma cuenta, Employee y asociación aceptada en ambas organizaciones**; cambio de contexto sin fuga de patronales y roles conservados |
| 05 | Invitación consumida por destinatario equivocado no abre expediente; user_id arbitrario rechazado, alias conservado |
| 06 | Recontratar conserva empleado/número y crea periodo; límite inclusivo rechaza misma fecha |
| 07 | Baja conserva cuenta/password/grants/rol; lectura histórica de periodo finalizado y acceso de Beta intacto |
| 08 | Simultaneidad explícita entre patronales; transferencia atómica y rollback por destino incompatible |
| 09 | SQL directo rechaza referencias ajenas de empleado/alias/patronal/versión/predecesor/link y sujeto de evento; lectura/mutación ajena 404 |
| 10 | Matriz de once facultades, ausencia de permiso, superadmin sin bypass, navegación y feature apagada |
| 11 | Revocación de autoridad/época; PostgreSQL revalida capacidad mientras alta y aceptación esperan lock |
| 12 | Procesos PG: dos altas sobre reserva, periodos solapados, propuestas y aceptaciones paralelas; numeración concurrente reutiliza pruebas B |
| 13 | Renombre/corrección versionada no reescribe referencia patronal histórica |
| 14 | Estados/fechas/referencias tipadas y dos sujetos de auditoría inválidos; longitud y calendario inválido rechazados |
| 15 | Replay mismo UUID, payload distinto/revisión vieja, dos reintentos concurrentes con un único resultado |
| 16 | Caducidad/rechazo/revocación del link; historical permitido, withdrawn/security_revoked y titular/organización inactivos denegados; controles de credencial heredados A/B |
| 17 | Cancelación futura, archivo bloqueado por periodo abierto y down rechazado con evidencia |
| 18 | Administrador-empleado no puede comprobarse a sí mismo |
| 19 | Siete pantallas, contexto obsoleto, operación por POST, privacidad, responsive y teclado |
| 20 | Regresión inicial completa A/B sobre código final y revisión de AdminNavigationTest |

### Capturas verificadas

HTML exportado desde respuestas reales de Laravel en SQLite de pruebas, con CSRF sanitizado; recursos existentes de la aplicación y datos ficticios. Preview estático de sólo lectura, sin bootstrap ni base habitual. Edge utilizó un perfil temporal propio y medidas de viewport CDP; se revisaron visualmente capturas de escritorio y móvil. La automatización CUA no estuvo disponible; las capturas se realizaron con Edge headless local. No es prueba de servidor publicado ni prueba táctil en un teléfono físico.

| Pantalla | Escritorio 1440 | Móvil 390 | Móvil 320 |
|---|---|---|---|
| Empleados | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Patronales | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Entidad/versiones | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Ficha | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Historial | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Asociación pendiente | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Expediente propio | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [PNG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |

## Pendientes y límites

- PostgreSQL **14 exacto**: no binario disponible, no instalado; verificar constraints, índices, migraciones, concurrencia y regresión en laboratorio 14 antes de una publicación para ese motor. Rendimiento con volumen real/RLS/rol de operación y restauración operativa requieren validación propia.
- Bases persistentes/remotas: sin migraciones, despliegue, activación ni aprovisionamiento real. Revisar esquema efectivo y paquete de release en autorización separada. No se modificó Proyecto Base, `.env`, dependencias, servicios ni integraciones; sin commits/push.
- Información patronal fiscal/adicional para reportes definitivos, delegación real de facultades y reparación excepcional de identidad siguen pendientes. No residentes, centros, credenciales laborales, push, offline, placas, geocercas, horarios, jornadas, reportes definitivos ni marcajes.
- Aceptación UX por el propietario y accesibilidad con tecnología asistiva/dispositivo real siguen pendientes; capturas y teclado automatizado no equivalen a esa certificación.
- La clasificación y reset de datos son independientes: [PLAN_RESET_TRES_ENTORNOS](../PLAN_RESET_TRES_ENTORNOS.md). Se realizó inventario local read-only; no se limpió ninguna de las tres bases.

Siguiente paso recomendado: revisar esta entrega local y, si se aprueba la propuesta separada de limpieza, autorizar únicamente el primer paquete de 36 filas de acerca_dev con respaldo/recuperación probados. Cualquier avance de Asistencia posterior necesita su puerta técnica correspondiente. Trabajo detenido tras entregar estos resultados.
