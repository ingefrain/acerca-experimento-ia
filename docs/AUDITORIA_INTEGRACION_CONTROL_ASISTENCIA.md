# ACERCA — Auditoría de integración de Control de Asistencia Laboral

Fecha de corte: **27 de noviembre de 2026**, America/Mexico_City. Auditoría técnica y arquitectónica; no constituye certificación jurídica ni autorización de implementación o despliegue.

## A. Resumen ejecutivo

**Acerca es una base adecuada, con condiciones, para construir el producto. Se recomienda un subsistema laboral fuertemente aislado dentro del monolito**, compartiendo organizaciones, administración, contratación, presentación y primitivas técnicas, pero manteniendo identidades laborales, credenciales, eventos y reglas independientes de fidelización y agenda.

No existe actualmente un módulo de asistencia. La ventaja comprobada es disponer de infraestructura operativa: multiempresa, membresías, permisos, contratos con soluciones y límites, documentos legales versionados, QR, interfaces móviles y mecanismos de vinculación y concurrencia en fidelización. Esto reduce trabajo de plataforma, **no sustituye el desarrollo del dominio laboral**.

Las condiciones principales para un piloto son:

1. Permisos laborales específicos y consultas siempre acotadas a organización y relación laboral. Los roles generales de editor/lector y el acceso irrestricto del superadministrador no deben heredarse automáticamente para expedientes laborales.
2. Empleados y relaciones laborales propios, con entidad patronal e historial de asignaciones. No almacenar trabajadores en `loyalty_customers`, ni jornadas en `loyalty_visits`, ni equiparar `staff_members` de Agenda con empleados.
3. Eventos originales append-only, correcciones independientes, idempotencia respaldada por restricciones y transacciones cortas. Evitar el bloqueo de toda la organización que hoy utilizan varias operaciones de fidelización.
4. Credenciales laborales separadas. Una cookie reconoce posesión de un secreto del navegador: no acredita por sí sola la persona ni un dispositivo físico. QR/NFC y geolocalización tampoco prueban por sí solos presencia.
5. Avisos laborales, base de tratamiento, conservación por categoría y acceso/exportación después de una baja o terminación comercial. La infraestructura legal actual es parcial para este propósito.
6. Requisitos normativos revisados antes del piloto y de la venta con promesas de cumplimiento. La sección I distingue la reforma verificada de requisitos técnicos o lineamientos aún pendientes de verificación.

El MVP recomendado incluye empleados, una entidad patronal por organización piloto sin cerrar el modelo a varias, centros y departamentos básicos, horarios versionados, entrada/salida/descansos, QR/NFC fijo, alternativa en terminal compartida, historial personal, aclaraciones, ajustes trazables, manifestación del trabajador y exportación. QR dinámico es una segunda modalidad recomendable; puede incorporarse al piloto si su riesgo de suplantación lo exige. No se requiere de inicio Redis, WebSockets, PostGIS, microservicios ni aplicaciones nativas.

**Riesgos principales comprobados o derivados del diseño actual:** aislamiento dependiente de la aplicación; privilegios elevados en la conexión local; autorización demasiado amplia si se heredan los roles; bloqueo por organización y límites por IP incompatibles con ráfagas de una empresa; evidencia comercial modificable; avisos externos cuyo hash sólo identifica la URL; acceso histórico condicionado por reglas comerciales. No se ha demostrado una explotación de acceso entre organizaciones ni se ha auditado el servidor productivo.

## B. Estado actual de Acerca y alcance de la evidencia

### B.1 Identificación y método

| Elemento | Resultado observado |
|---|---|
| Raíz auditada | `C:\xampp\htdocs\acerca\site` |
| Rama | `master` |
| Commit | `c5f141d40f891dc1f6b9778779af9ee3f8372b90` |
| Fecha del commit | `2026-11-18T23:45:01-06:00` |
| Asunto | `Allow shared card destinations and Acerca demo host` |
| Estado inicial | `git status --porcelain=v1` vacío; sin modificaciones indexadas, sin modificaciones de archivos versionados y sin archivos nuevos no ignorados |
| Convención de documentación | Directorio existente `docs`; informes Markdown con nombres descriptivos |
| Método | Inventario y búsquedas con `rg`, lectura de código, rutas, migraciones, pruebas y documentación; consultas de metadatos locales PostgreSQL en transacción READ ONLY; consulta de fuentes oficiales |
| Restricciones cumplidas | Sin implementación, instalación, migraciones ejecutadas, cambios de configuración, escrituras de datos, despliegues, commits ni push |
| Única escritura autorizada | Este documento |

Todas las rutas de archivo de este informe son exactas y relativas a la raíz indicada, salvo las que se presentan expresamente como propuestas. Los nombres de clases de aplicación pertenecen a `App` y su subdirectorio correspondiente. Las rutas HTTP se distinguen de las rutas de archivo.

**Niveles de certeza:** «implementado» significa que existe código y, cuando se indica, esquema local compatible; no equivale a aprobado en producción. «Parcial» significa que sólo cubre parte del requisito. «Documentado» describe una afirmación histórica no revalidada. «Propuesto/nuevo» no existe como funcionalidad laboral. «No localizado» expresa el resultado de las búsquedas en las áreas revisadas, no una prueba matemática de ausencia.

No se ejecutó PHPUnit, Artisan, compilación de frontend ni navegación de la aplicación. Las pruebas funcionales crean datos y varias suites PostgreSQL ejecutan migraciones; arrancar Laravel o abrir páginas también puede escribir sesiones, caché, actividad o analítica. Se inspeccionaron sus aserciones y configuración sin ejecutar esas operaciones. No se evaluó visualmente una sesión real ni se hicieron pruebas de penetración o carga.

### B.2 Arquitectura e infraestructura comprobadas

| Capa | Evidencia y estado |
|---|---|
| Backend | Monolito Laravel; `composer.json` requiere PHP `^8.2` y Laravel `^12.0`. `composer.lock` fija `laravel/framework v12.69.2`, `endroid/qr-code 6.0.9` y `smalot/pdfparser v2.12.5`. La versión instalada de cada paquete no se contrastó íntegramente contra el lock. |
| PHP local | `C:\xampp\php\php.exe -v`: **8.2.12 CLI**. No representa PHP-FPM remoto. |
| Frontend | Blade, CSS y JavaScript propios en `resources/views` y `public/assets`; `package.json` declara Vite, Tailwind, Axios, SortableJS y PDF.js. No se identificó una SPA laboral ni una PWA de asistencia. |
| Base local | `.env`, leído mediante lista permitida de parámetros no secretos, declara `pgsql`, puerto 5432. Conexión directa PDO, sin arrancar Laravel, restringida a loopback y base `acerca_dev`: servidor **PostgreSQL 18.6**, 67 tablas ordinarias en `public`, 61 migraciones registradas. Existen 61 archivos de migración; se comparó el número y el último nombre, no todas las estructuras desplegadas columna a columna. |
| Migración local más reciente | `2026_11_09_000001_create_menu_deletion_audits`. No se ejecutó ninguna migración. |
| PostgreSQL: extensiones y seguridad | Sólo extensión instalada `plpgsql`; ninguna tabla ordinaria de `public` con RLS habilitado. La cuenta configurada localmente reporta `rolsuper=true`, `rolbypassrls=true`, `rolcreatedb=true`. No se reprodujeron credenciales ni se extrapola este resultado a DEMO/PRODUCCIÓN. |
| Tiempo | `config/app.php`: UTC; `config/database.php`: conexión Laravel pgsql solicita UTC y READ COMMITTED; `config/acerca.php`: presentación America/Mexico_City. La sesión PDO directa observó America/Mexico_City y READ COMMITTED, porque no ejecutó el inicializador Laravel. Debe distinguirse la zona del servidor, la conexión y la jornada. |
| Sesión/caché/colas | `.env` local: `SESSION_DRIVER=database`, vida 120 minutos; `CACHE_STORE=database`; `QUEUE_CONNECTION=database`. No existe `bootstrap/cache/config.php` local. Se observaron archivos de configuración, no el estado efectivo de workers remotos. |
| Colas | `config/queue.php`: conexión especial `billing`, `retry_after=180`, `after_commit=true`; conexión database general con `after_commit=false`. No asumir entrega posterior al commit para trabajos nuevos sin configurarlo expresamente. |
| Scheduler | `routes/console.php`: notificaciones horarias, reconciliación de checkouts cada cinco minutos, PDF cada minuto en segundo plano, purga de vinculaciones horaria y limpieza de presencia cada minuto. Las tareas tienen controles de solapamiento donde se indica en código. |
| Almacenamiento | `config/filesystems.php`: disco local privado en `storage/app/private`, disco público en `storage/app/public`, configuración opcional S3. Exportaciones laborales y evidencias deben permanecer privadas, con autorización al descargar. |
| Errores y observabilidad | `config/logging.php` ofrece stack/single/daily y otros canales; local usa stack/debug. `bootstrap/app.php` declara `/up`. Existe monitor de presencia de navegación; no es una herramienta de asistencia ni demuestra monitoreo de latencia, restauración o integridad. |
| Operación remota | `AGENTS.md` y las instrucciones vigentes establecen publicación manual Plesk/master por el propietario; efra.biz antes que acerca.mx, autorizaciones separadas, workers systemd en Efra y cron/flock en Acerca. No se preparó ni ejecutó publicación. |
| Respaldos | `docs/DEVELOPMENT_REFERENCE_AND_TEST_ISOLATION.md` documenta un respaldo y restauración local anteriores. No se verificó respaldo vigente, restauración productiva, PITR, RPO/RTO, capacidad de disco o control de acceso de copias. |
| Pruebas | 118 archivos en `tests/Feature`, 13 en `tests/Postgres`, además de Unit y pruebas JS. Son inventario, no conteo de pruebas ejecutadas ni cobertura porcentual. |

La instrucción general sobre MariaDB no identifica la base de este proyecto: la aplicación auditada usa PostgreSQL. No se abrió una conexión MySQL/MariaDB.

### B.3 Multiempresa y autorización

La cadena administrativa declarada en `routes/web.php` y `bootstrap/app.php` es autenticación, comprobación de sesión, `SetOrganizationContext`, binding de modelos y `AuthorizeAdmin`. El contexto se registra como servicio scoped en `app/Providers/AppServiceProvider.php` y se limpia al finalizar la petición.

`SetOrganizationContext::handle()` refresca el usuario, verifica actividad/activación, vuelve a consultar membresías activas y admite el ID de sesión sólo cuando pertenece al usuario. `organization_user` permite roles distintos por organización. Los roles administrativos observados en `MemberController::ROLES` son `organization_admin`, `organization_editor` y `organization_viewer`; existe además `users.is_super_admin` y el rol interno `commercial_executive`.

`BelongsToTenant` agrega un scope global cuando `OrganizationContext::restricted()` es verdadero; filtra por organización o por el padre de recursos anidados. Con contexto restringido y sin organización devuelve cero filas. Impide cambiar `organization_id` de un recurso existente cuando el contexto está habilitado. **Fuera de ese contexto el scope no restringe:** rutas públicas, tareas, SQL directo y bypass explícitos requieren límites propios. Los superadministradores y el acceso comercial también desactivan la restricción del contexto.

`TenantResourcePolicy` verifica organización para consulta; admin/editor pueden escribir con organización activa y cobertura comercial. Su `before()` concede acceso general al superadministrador activo. `AuthorizeAdmin` deniega rutas administrativas no mapeadas, agrega condiciones comerciales y verifica un `organization_id` recibido. Las políticas de fidelización y sus controladores agregan checks particulares. `LoyaltyBindingAuthorization::check()` y `LoyaltyVisitRequests::authorizeOperator()` reconstruyen la membresía vigente dentro del servicio; es un patrón especialmente valioso.

Hay defensas concretas frente a IDOR: consultas de visitas, dispositivos y vinculaciones con `organization_id`, checks de propiedad del consumidor y FK compuestas que impiden asociaciones entre organizaciones. `SaasIsolationTest`, `SaasMembersTest` y las suites PostgreSQL de fidelización contienen casos de IDs ajenos, formularios manipulados, roles insuficientes y carreras. No se identificó en los caminos examinados un IDOR reproducido; **eso no certifica todas las consultas del repositorio**. El Query Builder y los jobs no heredan el scope Eloquent y deben revisarse explícitamente al añadir funcionalidades.

El ejecutivo comercial tiene una allowlist en `app/Services/CommercialAccess.php`, incluso para altas de organizaciones y accesos de cliente. No debe añadirse asistencia a esa lista ni permitir que una facultad comercial de alta de administradores conceda implícitamente acceso laboral. Hace falta separar administración comercial, administración de identidad y autorización del expediente laboral.

### B.4 Funcionalidades y límites de dominio

- **Implementado:** Smart Links/redirecciones y reseñas sobre ese recurso; micrositios y fichas; menús con procesamiento PDF; Agenda con profesionales, disponibilidad y citas; fidelización comercial; contratación, pruebas y facturación; documentos legales y solicitudes ARCO administrativas.
- **Parcial para asistencia:** organización, sucursal y cuenta administrativa; contratos modulares; vinculación de navegador; avisos y auditorías operativas puntuales.
- **No localizado como módulo laboral:** empleado, entidad patronal/RFC con relaciones históricas, departamento laboral, contrato/relación laboral, turno laboral versionado, evento de asistencia, geocerca, terminal autorizada, QR de desafío temporal, ajuste de jornada, cierre de periodo o motor laboral.
- `Branch` contiene nombre, dirección, contactos, slug y actividad. No contiene coordenadas, radio ni política geográfica. Puede reutilizarse como identidad de una sucursal, con una extensión laboral o entidad de centro de trabajo que admita sedes temporales y varias entidades patronales.
- `StaffMember` identifica profesionales que prestan servicios de Agenda. `WorkingHour` es disponibilidad semanal; `WorkingHourRequest` exige fin posterior al inicio en el mismo día. No soporta por sí mismo jornadas nocturnas que cruzan medianoche, periodos históricos ni reconocimiento de tiempo trabajado.
- `Organization` expresa negocio y contratación, no persona empleadora. Una organización puede necesitar varias razones sociales; no debe utilizarse su nombre comercial como única identificación patronal.

### B.5 Contradicciones y documentación histórica

| Referencia | Diferencia comprobada y consecuencia |
|---|---|
| `docs/SAAS_CORE_V1.md` | Describe contraseña inicial y ausencia de recuperación en su fase original; el código actual tiene `AccountActivationService`, `AccountActivationController` y `PasswordRecoveryController`. El documento avisa de evoluciones posteriores; no usar su foto inicial como estado vigente. |
| `docs/CLIENT_CONTRACTED_MODULES.md` | La tabla original omite fidelización y fichas; `ContractedModules::SOLUTIONS` ya las incluye y ofrece `canReadHistory()`. |
| `docs/LEGAL_PRIVACY_V1.md` | Dice que una URL externa complementa el texto; hoy `LegalDocumentService::create/updateDraft` vacía el contenido en modo externo, y `noticeEvidence()` calcula hash de URL, no del documento externo. También describe checkout como futuro; hoy hay controladores y servicios de checkout. |
| `docs/LEGAL_PRIVACY_V1.md` y flujo actual | La distinción presentación/consentimiento existe en `LegalAcceptance::KINDS`; sin embargo, `PublicLoyaltyBindingController::perform()` exige `privacy_accepted` y usa el texto «aceptar el aviso». No trasladar esa semántica a tratamientos laborales obligatorios. |
| `docs/DEVELOPMENT_REFERENCE_AND_TEST_ISOLATION.md` | Sus 36 migraciones, 53 tablas y cifras de pruebas son históricos; local hoy presenta 61 migraciones y 67 tablas. Además, su descripción de pruebas exclusivamente `acerca_test` no cubre todos los runners actuales. |
| `tests/Support/LoyaltyRequestPostgresEnvironment.php` | Requiere una base experimental distinta, `acerca_loyalty_dev`, leyendo `.env`, con guardas propias. `phpunit.loyalty-bindings.xml` y `phpunit.loyalty-devices.xml` arrancan desde `vendor/autoload.php`; las suites crean y borran esquemas y ejecutan migraciones. No están incluidas en la suite estándar Unit/Feature ni deben ejecutarse con las expectativas del documento anterior. |
| Comentarios de `LoyaltyBindings::redeem/maintainLocked` | Mencionan fase 2.2 sin dispositivos persistentes y ausencia de necesidad de scheduler; hoy existen `LoyaltyConsumerDevices` y `loyalty:purge-bindings` programado. El comportamiento vigente se deduce del código completo. |
| `docs/EFRA_PREPARATION.md`, `docs/EFRA_SANDBOX_READINESS.md`, `docs/menu-pdf-operations.txt` | Contienen fotos históricas y procedimientos anteriores. No prueban el estado remoto actual ni sustituyen `AGENTS.md` y la guía vigente `C:\xampp\htdocs\acerca\xtras\Despliegue.md`. |

## C. Inventario de componentes reutilizables

Clasificación: **A**, reutilización directa de la pieza indicada; **B**, adaptación menor; **C**, extracción de una primitiva compartida con pruebas de contrato; **D**, referencia para implementación independiente; **E**, no reutilizar para esa finalidad. «A» no significa que un flujo laboral completo esté implementado. Se identificaron los archivos de pruebas citados y se inspeccionaron aserciones representativas de los mecanismos prioritarios; no se ejecutaron ni se atribuye cobertura completa por el nombre de un archivo.

### C.1 Plataforma, contratación e interfaz

| Componente / función actual | Archivo y clase/método | Tablas / dependencias | Pruebas existentes | Clase, adaptación y riesgo |
|---|---|---|---|---|
| Organización y membresía | `app/Models/Organization.php`, `app/Models/User.php` → `organizations/users`; `app/Http/Controllers/Admin/MemberController.php` → `store/update/protect` | `organizations`, `users`, `organization_user`; activación, transacciones | `tests/Feature/SaasMembersTest.php`, `tests/Feature/ClientOnboardingTest.php` | **B**. Reutilizar tenant y usuarios administrativos; añadir concesiones laborales. Riesgo de dar acceso laboral a todo editor o administrador comercial. |
| Resolución de tenant | `app/Tenancy/OrganizationContext.php` → `restricted/clear`; `app/Http/Middleware/SetOrganizationContext.php` → `handle`; `app/Models/Concerns/BelongsToTenant.php` | Membresías, sesión, Eloquent; registro scoped en proveedor | `tests/Feature/SaasIsolationTest.php` | **B**. Mantener orden y ciclo de vida; exigir tenant explícito en dominio laboral y trabajos. Riesgo de consulta global fuera de middleware. |
| Autorización | `app/Http/Middleware/AuthorizeAdmin.php`; `app/Policies/TenantResourcePolicy.php`; `app/Services/CommercialAccess.php` | Gates, roles, cobertura | `tests/Feature/SaasIsolationTest.php`, `tests/Feature/CommercialExecutiveTest.php` | **D** para políticas laborales. Agregar políticas especializadas, sin bypass universal heredado. Riesgo de escalamiento indirecto. |
| Sucursales | `app/Models/Branch.php`; `database/migrations/2026_09_16_000002_create_branches_table.php` | `branches`, organización, módulos comerciales | `tests/Feature/SaasIsolationTest.php`, `tests/Feature/AgendaAdminTest.php` | **B**. Reutilizar identidad cuando corresponde; agregar centro/política laboral e historia. Sin geocerca ni entidad patronal actuales. |
| Contratación por solución | `app/Services/ContractedModules.php` → `allows/canReadHistory`; `app/Services/OnboardingProgressService.php` → `contractedSolutions`; `app/Services/CommercialTerms.php` → `freeze/apply` | `commercial_solutions`, `plan_solutions`, `subscription_solutions`, `plans`, `subscriptions`; snapshots | `tests/Feature/ContractedModulesTest.php`, `tests/Feature/CommercialCatalogTest.php` | **B**. Nueva solución, mapeos y onboarding. Contrato vigente único por organización: combinaciones de módulos caben en el snapshot; suscripciones independientes simultáneas requieren rediseño. |
| Capacidades | `app/Services/CommercialSolutionMetrics.php` → `forSolution/validate`; `app/Models/Concerns/ValidatesCommercialLimits.php`; `app/Services/LoyaltyCommercial.php` → `assertSpace/register`; `app/Services/AgendaStaffCapacity.php` | Límites JSON versionados, clientes/profesionales activos, transacciones | `tests/Feature/LoyaltyCommercialTest.php`, `tests/Postgres/AgendaStaffConcurrencyTest.php` | **D** para cuota laboral; **B** para esquema contractual. Definir empleados/centros/terminales; impedir altas simultáneas sobre cuota sin bloquear checados. No usar `active_customers` como empleado. |
| Suscripción y cancelación | `app/Services/SubscriptionStatusService.php`; `app/Services/SubscriptionCancellationService.php`; `app/Services/FreeTrial.php` | Suscripciones, cargos, Billing, cobertura y trials | `tests/Feature/SubscriptionCancellationTest.php`, `tests/Feature/FreeTrialTest.php`, `tests/Feature/PublicServiceAccessTest.php` | **B**. Reutilizar comercio; nuevo derecho de consulta/exportación laboral separado de operación. Suspensión no debe encerrar ni purgar registros. |
| Documentos versionados | `app/Services/LegalDocumentService.php` → `current/create/updateDraft/publish`; `app/Models/LegalDocument.php` → `noticeEvidence` | `legal_documents`, organización, autor, `PublicHttpsUrl` | `tests/Feature/LegalPrivacyTest.php`, `tests/Feature/OrganizationPrivacyUxTest.php` | **C**. Añadir finalidad y entidad patronal sin reemplazar aviso comercial. Riesgo: inmutabilidad sólo Eloquent y URL externa mutable. |
| Constancias y ARCO | `app/Models/LegalAcceptance.php`; `app/Http/Controllers/Admin/PrivacyController.php` → `store/update/accept/close`; `app/Services/PrivacyAccess.php` | `legal_acceptances`, `privacy_requests`, usuarios administrativos | `tests/Feature/LegalPrivacyTest.php`, `tests/Feature/PrivacyClosureTest.php` | **D** para portal sin cuenta. Nuevo sujeto laboral y recepción del aviso; atención manual/exportación. El servicio actual `record()` exige `User`. |
| QR PNG | `app/Services/SmartLinkQrService.php` → `png()`, admite SmartLink o URL | Endroid, `PngWriter`, imágenes opcionales; sin tabla si recibe URL | `tests/Feature/PublicPagesAndQrTest.php`, `tests/Postgres/LoyaltyPublicVisitRequestsTest.php` | **A** para renderizar una URL laboral ya validada, tamaño normal o impresión. El generador no autoriza ni valida presencia. |
| Copia, QR y escritura NFC | `resources/views/components/admin/public-link-actions.blade.php`; `public/assets/admin/public-links.js` | DOM, Clipboard/Share APIs, `NDEFReader` cuando está disponible | `tests/Feature/PublicLinkActionsTest.php`, `tests/js/public-links.test.cjs` | **B**. Enlaces laborales y textos propios. La escritura NDEF de URL es una mejora opcional; no hay prueba de identidad del tag. |
| Diseño administrativo | `resources/views/layouts/admin.blade.php`; `resources/views/admin/partials/navigation.blade.php`; `resources/views/components/admin/filter-panel.blade.php`, `alert.blade.php`, `empty-state.blade.php`, `badge.blade.php`; `public/assets/admin/admin.css`, `navigation.css`, `polish.css`, `pagination.css` | Blade, Gates, CSS, paginador Laravel | `tests/Feature/AdminNavigationTest.php`, `tests/Feature/FormsFoundationTest.php` | **B**. Nuevas pantallas y navegación por permiso laboral; conservar diseño y marcador. No reutilizar etiquetas comerciales sin adaptar. |
| Formularios y validación | `app/Support/FormState.php`; `app/Http/Requests/FoundationRequest.php`; `public/assets/forms/forms.js`, `forms.css` | Sesión, validación Laravel, CSRF | `tests/Feature/FormsFoundationTest.php`, `tests/Feature/FormSubmitCoverageTest.php` | **B**. Mensajes y estados propios de checado; prevención UI de doble submit no sustituye idempotencia. |
| Disponibilidad de Agenda | `app/Models/StaffMember.php`, `app/Models/WorkingHour.php`; `app/Http/Requests/WorkingHourRequest.php`; `app/Services/AgendaTransaction.php` | `staff_members`, `working_hours`, `appointments`, organización | `tests/Feature/AgendaAdminTest.php`, `tests/Postgres/AgendaConcurrencyTest.php` | **D**. Referencia para formularios y concurrencia. No reutilizar tablas/validación de citas como jornada ni mantener lock organizacional en captura. |
| Exportación CSV de tarjetas | `app/Http/Controllers/Admin/SellerCardController.php` → `export` | `seller_card_batches`, `seller_cards`; `fputcsv` | `tests/BillingPostgres/SellerCardsTest.php` | **D**. Ejemplo de descarga; exportaciones laborales requieren selección acotada, permisos, grandes volúmenes, neutralización de fórmulas y manifiesto verificable. No existe exportador laboral. |
| Colas, calendario y errores | `config/queue.php`, `routes/console.php`, `config/logging.php`, `config/filesystems.php` | `jobs`, `failed_jobs`, caché y storage; workers por entorno | `tests/Feature/NotificationsFoundationTest.php`, `tests/Feature/MenuPdfAsyncTest.php` | **B**. Cola laboral separada para reportes/cálculos, prioridad al POST síncrono. Evitar competencia con Billing y PDF. |
| Actividad de navegación | `app/Http/Middleware/ObserveSitePresence.php`; `app/Services/SitePresence.php` → `ticket/beat/snapshot` | Caché de archivos, lock global del sitio, sesión, heartbeat | `tests/Feature/SitePresenceTest.php` | **E** como evidencia de asistencia. Excluir o acotar portal laboral: presencia de navegador no es trabajo ni presencia física; tiene límite de 1,000 sesiones y añade carga. |

### C.2 Fidelización: análisis prioritario

| Mecanismo actual | Archivos, clase/método y rutas | Tablas / dependencias | Pruebas existentes | Clase, adaptación y riesgo |
|---|---|---|---|---|
| Consumidor y alta | `app/Models/LoyaltyCustomer.php` → `normalizePhone`; `app/Services/LoyaltyCommercial.php` → `register`; `app/Http/Controllers/Admin/LoyaltyController.php` → `storeCustomer` | `loyalty_customers`, teléfono mexicano único por organización; cuota | `tests/Feature/LoyaltyFoundationTest.php`, `tests/Feature/LoyaltyCommercialTest.php` | **E** para almacenar empleados; **D** como patrón de alta. El teléfono no debe ser clave de identidad laboral ni requisito obligatorio. |
| Portal público estable | `app/Models/LoyaltySelfServicePortal.php`; `app/Services/LoyaltySelfServiceAccess.php` → `available/requirements/enable`; `app/Http/Controllers/PublicLoyaltyPortalController.php`; GET `/fidelizacion/negocio/{codigo}` | `loyalty_self_service_portals`, uno por organización; programa, aviso y contrato | `tests/Postgres/LoyaltySelfServicePortalTest.php` | **D**. Ruta y registro laboral independientes, múltiples puntos/centros. Código público de 24 bytes aleatorios, no secreto de persona. |
| Solicitud de vinculación | `app/Services/LoyaltyBindings.php` → `request/current/resolve/redeem`; `app/Http/Controllers/PublicLoyaltyBindingController.php`; GET/POST `registro`, GET `estado`, POST `completar` bajo el portal | `loyalty_bindings`; organización, consumidor, tarjeta, aviso, actor | `tests/Postgres/LoyaltyBindingsTest.php` | **C** para máquina de vinculación/hash/expiración; **D** para reglas de identidad. Reemplazar búsqueda por teléfono y creación de tarjeta por empleado/relación laboral verificados. |
| Autorización de alta/recuperación | `app/Services/LoyaltyBindingAuthorization.php` → `check`; `app/Http/Controllers/Admin/LoyaltyBindingController.php` → `resolve`; POST `/admin/loyalty/bindings/{id}/resolve` | Membresía vigente, permisos de consumidor, cobertura | `tests/Postgres/LoyaltyBindingsTest.php`, `tests/Postgres/LoyaltyPublicVisitRequestsTest.php` | **D**. Aprobador laboral independiente, protocolo de identidad y evidencia. El desafío numérico no es siempre exigido: `resolve()` acepta selección nula. |
| Cookies | `app/Services/LoyaltyDeviceCookies.php` → `transport/name/path/make/token/candidate`; `app/Http/Controllers/PublicLoyaltyCookieController.php` → `start/check/help` | Cookie, HTTPS, caché de prueba; portal | `tests/Postgres/LoyaltyConsumerDevicesTest.php`, `tests/Support/loyalty-cookie-ui.test.cjs` | **C**. Compartir transporte y prueba de cookies con namespace laboral; conservar credenciales y tablas separadas. Path no es aislamiento frente a JavaScript del mismo origen comprometido. |
| Credencial persistente | `app/Services/LoyaltyConsumerDevices.php` → `hash/recognize/issue/renew/forget/revoke`; `app/Models/LoyaltyConsumerDevice.php`; `app/Http/Controllers/PublicLoyaltyDeviceController.php` | `loyalty_consumer_devices`, binding, consumidor; transacciones y FK compuestas | `tests/Postgres/LoyaltyConsumerDevicesTest.php` | **C** para primitivas; **D** para política laboral. Hoy una credencial no revocada por consumidor/organización, 180 días y renovación en últimos 30. Definir varias credenciales, baja y recuperación laboral. |
| Presentación de aviso | `LoyaltyBindings::notice/sameEvidence/acknowledge`; `LoyaltyConsumerDevices::acknowledge`; `LegalDocument::noticeEvidence` | `legal_documents`; JSON de evidencia/historia en `loyalty_bindings` | `tests/Postgres/LoyaltyBindingsTest.php`, `tests/Postgres/LoyaltyConsumerDevicesTest.php` | **C**. Separar recepción, consentimiento opcional y acuerdo sobre jornadas. Historia laboral append-only; no guardar toda la evidencia sólo en un binding mutable. |
| Solicitud pública de visita | `app/Services/LoyaltyPublicVisitRequests.php` → `identity/create/current`; `app/Http/Controllers/PublicLoyaltyVisitRequestController.php`; POST `visitas`, GET `visitas/{solicitud?}` | Dispositivo, aviso actual, `loyalty_visit_requests`, consumidor | `tests/Postgres/LoyaltyPublicVisitRequestsTest.php` | **D**. Útil validar credencial y reintento tras adquirir lock; para asistencia registrar evento, no esperar una aprobación comercial para reconocer que se intentó checar. |
| Aprobación y concurrencia | `app/Services/LoyaltyVisitRequests.php` → `createForVerifiedCustomer/approve/reject/resolve`; `app/Services/LoyaltyOperations.php` → `visit` | Solicitud, visita, organización bloqueada, tarjeta/recompensas; UUID y restricciones | `tests/Postgres/LoyaltyVisitRequestsTest.php`, `tests/Postgres/LoyaltyConcurrencyTest.php` | **D**. Referencia para estados terminales, unicidad y reevaluación tras lock. No copiar aprobación comercial, quota 3/10 min ni bloqueo por organización. |
| Prevención de duplicados | `LoyaltyOperations::visit`, `LoyaltyVisitRequests::createForVerifiedCustomer`; migraciones detalladas en C.3 | Únicos por organización/clave, una solicitud pendiente; aviso de visita reciente en cinco minutos | Mismas suites de concurrencia; `tests/Feature/LoyaltyOperationsTest.php` | **D**. Nueva idempotencia por relación/evento y protección semántica. Dos eventos distintos legítimos pueden ocurrir en menos de cinco minutos. |
| Visita, anulación, premio y tarjeta | `LoyaltyOperations::visit/redeem/void`; `app/Models/LoyaltyVisit.php`, `LoyaltyCard.php`, `LoyaltyReward.php` | `loyalty_visits`, `loyalty_cards`, `loyalty_rewards`; ciclos y snapshots | `tests/Feature/LoyaltyOperationsTest.php` | **E** como almacenamiento/reglas laborales. `void()` actualiza visita y contador: no es libro de eventos originales inmutable. |
| Enlace personal público | `app/Http/Controllers/PublicLoyaltyController.php`; `Admin/LoyaltyController.php` → `publicLink/publicQr`; GET `/fidelizacion/{token}` | `loyalty_customers.public_token`, token bearer almacenado recuperable, tarjeta | `tests/Feature/LoyaltyPublicPortalTest.php` | **E** para historia laboral. Quien posee el enlace accede a la tarjeta; no utilizar URL permanente compartible para datos laborales. |
| QR del establecimiento | `app/Http/Controllers/Admin/LoyaltyQrController.php` → `show/image/pending`; `resources/views/admin/loyalty/qr.blade.php` | Portal estable, conteos; QR PNG | `tests/Postgres/LoyaltyPublicVisitRequestsTest.php`, `tests/Support/loyalty-qr-ui.test.cjs` | **B** para pantalla/impresión; **D** para autorización de terminal. El QR actual no rota ni identifica una terminal/sucursal. |
| Polling e inbox | `public/assets/loyalty-consumer-poll.js`, `public/assets/admin/loyalty-inbox.js`, `public/assets/admin/loyalty-request-dialog.js`; `app/Services/LoyaltyPendingRequests.php` | Fetch, JSON acotado, credenciales/cookies, queries tenant | `tests/Support/loyalty-consumer-poll-ui.test.cjs`, `loyalty-inbox-ui.test.cjs`, `loyalty-request-dialog-ui.test.cjs`; suite PostgreSQL pública | **C** para transporte/estados. Polling público cada 15 s, backoff hasta 120 s, pausa pestaña oculta. Adaptar TTL de QR y no compartir respuesta de empleado con terminal. |
| Portal móvil y respuestas | `resources/views/loyalty/binding.blade.php`, `device.blade.php`, `public.blade.php`, `visit-request.blade.php`; `public/assets/loyalty-welcome.css`, `loyalty-visits.js`, `loyalty-auto-access.js` | Formularios, cookies, CSRF, CSS; lógica comercial | `tests/Support/loyalty-binding-ui.test.cjs`, `loyalty-auto-access-ui.test.cjs`, `loyalty-visits-ui.test.cjs` | **B** para estructura visual; **E** para autoenvío de un checado. El auto-POST existente completa vinculación tras cuenta regresiva; asistencia necesita intención inequívoca. |

### C.3 Esquemas, invariantes y rutas que respaldan el inventario

| Migración exacta | Aporte verificado |
|---|---|
| `database/migrations/2026_10_10_000001_create_loyalty_tables.php` | Programas, consumidores, tarjetas, visitas y recompensas; FK compuestas tenant/objeto, claves de idempotencia, checks; destino PostgreSQL y adaptación SQLite. |
| `database/migrations/2026_10_10_000003_add_loyalty_visit_voids.php` | Anulación comercial de visitas; no equivale a ajustes laborales independientes. |
| `database/migrations/2026_10_10_000005_snapshot_loyalty_schemes.php` | Snapshot de esquema comercial; referencia para versionar configuración, no motor laboral. |
| `database/migrations/2026_10_25_000001_create_loyalty_visit_requests.php` | FK tenant/consumidor y tenant/visita; UUID, vencimiento diez minutos; índice parcial `lvr_one_pending`, check de estados PostgreSQL. |
| `database/migrations/2026_10_26_000001_create_loyalty_self_service_portals.php` | Portal único por organización, código público único, habilitación. No tiene `branch_id`. |
| `database/migrations/2026_10_26_000002_create_loyalty_bindings.php` | Hash de navegador/IP, datos propuestos, evidencia legal, estados y expiración; índice parcial `lb_one_browser_pending`. |
| `database/migrations/2026_10_26_000003_add_presential_selection_to_loyalty_bindings.php` | Datos de desafío/selección presencial; su existencia no demuestra que toda autorización actual los exija. |
| `database/migrations/2026_10_26_000004_create_loyalty_consumer_devices.php` | Hash único, generación, caducidad y revocación; FK compuesta del propietario, índice parcial `lcd_active_owner`. |
| `database/migrations/2026_09_25_000001_create_commercial_catalog.php` | Soluciones y límites versionados en planes y snapshots contractuales. |
| `database/migrations/2026_09_22_000001_create_legal_privacy_foundation.php` | Documentos, constancias y solicitudes; único ámbito/tipo/versión. No dimensión laboral/patronal. |

Los tres índices parciales de vinculaciones, solicitudes y dispositivos mencionados se encontraron también en `pg_indexes` local. Las rutas se contrastaron en `routes/web.php`, especialmente líneas 54–80 y 113–139. Los POST públicos mantienen CSRF; la excepción global declarada corresponde al webhook de Mercado Pago. Los GET de chequeo de cookies están exceptuados de middleware específico y tienen su propio límite; no registran visitas.

**Matiz GET:** «GET no acredita visitas» está respaldado por los controladores y sus pruebas. No significa «GET sin toda escritura»: hay sesiones, prueba de cookies en caché, actualización periódica de `last_used_at` al mostrar tarjeta y analítica en Smart Links. Para asistencia, ninguna de esas escrituras deberá crear un evento laboral o un acuerdo del trabajador.

## D. Matriz de brechas funcionales

La clasificación se refiere al requisito de asistencia, no sólo a la existencia de una pieza parecida. Referencias C remiten a componentes y archivos del inventario; E–L desarrollan la propuesta.

| Requisito | Estado | Evidencia actual / brecha |
|---|---|---|
| Organizaciones y membresías administrativas | Cubierto | Modelos, middleware y políticas de B.3; falta especializar autorización laboral. |
| Aislamiento laboral por organización/entidad/centro | Reutilizable con adaptación | Contexto tenant y FK compuestas; no permisos laborales ni RLS actual. |
| Sucursales | Parcialmente cubierto | `Branch`; no coordenadas, historia laboral o entidad patronal. |
| Entidades patronales y RFC múltiples | Desarrollo nuevo | Organización comercial no representa varias entidades jurídicas. |
| Empleados sin correo/cuenta administrativa | Desarrollo nuevo | Consumidores y profesionales no cumplen el dominio. |
| Relaciones laborales, bajas y recontratación | Desarrollo nuevo | Requieren periodos e identidad histórica. |
| Departamentos/áreas y traslados históricos | Desarrollo nuevo | No localizados como entidades laborales. |
| Horarios/turnos y asignaciones con vigencia | Desarrollo nuevo | Disponibilidad de Agenda sirve de referencia; no cubre jornada. |
| Entrada, salida, inicio/fin de descanso | Desarrollo nuevo | Visitas comerciales no tienen semántica ni evidencia laboral. |
| Jornada partida, nocturna, mixta y medianoche | Desarrollo nuevo | Agenda rechaza fin anterior al inicio; motor laboral independiente. |
| Cálculo ordinario/extraordinario diario y semanal | Desarrollo nuevo | Sin motor laboral; parametrización normativa pendiente de aprobación. |
| Identificación persistente de navegador | Reutilizable con adaptación | Hash, cookie, renovación y revocación existentes; separado por dominio. |
| Varios dispositivos por empleado | Desarrollo nuevo | Fidelización sólo permite uno no revocado por consumidor/organización. |
| Recuperación de teléfono y revocación | Reutilizable con adaptación | Recuperación supervisada y revocación; nuevas pruebas de identidad. |
| PIN / passkeys / WebAuthn | Desarrollo nuevo | No localizado; PIN en terminal y passkeys posteriores según amenaza. |
| QR/NFC fijo como entrada | Reutilizable con adaptación | Generación QR y escritura NDEF; nueva ruta laboral y punto. |
| QR/NFC como prueba de presencia o identidad | No recomendable | Copiable y compartible; `?s=nfc/qr` es sólo dato declarado. |
| GET sin marcaje; POST intencional | Reutilizable con adaptación | Separación ya presente en solicitudes públicas; nuevo evento. |
| Terminal autorizada y revocable | Desarrollo nuevo | La pantalla de QR actual depende de un usuario administrativo. |
| QR dinámico de uso colectivo | Desarrollo nuevo | Falta desafío temporal, audiencia, uso por empleado e invalidación. |
| Polling de estado | Reutilizable con adaptación | Fetch, backoff y pausa existentes; nuevas respuestas acotadas. |
| Terminal compartida / lector externo | Desarrollo nuevo | Sin autenticación de terminal/empleado ni drivers de lector. |
| Remoto, híbrido, campo y sede temporal | Desarrollo nuevo | Modelar política por relación/periodo, ubicación opcional. |
| Geolocalización, precisión, frescura y geocerca | Desarrollo nuevo | Búsqueda sin implementación geográfica; B.2 sin PostGIS. |
| Validar terminal–sucursal, empleado–sucursal y empleado–terminal | Desarrollo nuevo | Tres resultados independientes; incertidumbre explícita. |
| Idempotencia y concurrencia de captura | Reutilizable con adaptación | Patrones/restricciones probados en código; semántica y granularidad nuevas. |
| Protección de ráfagas detrás de NAT | Desarrollo nuevo | Límites actuales de 60 GET/min y 10 escrituras/min por IP inadecuados. |
| Rechazos, omisiones e incidencias | Desarrollo nuevo | Estados comerciales de solicitudes sólo sirven de referencia. |
| Solicitud y resolución de aclaraciones | Desarrollo nuevo | No confundir con ARCO ni anulación de visita. |
| Conformidad/desacuerdo sobre jornada o ajuste | Desarrollo nuevo | No existe manifestación laboral asociada a una versión exacta. |
| Portal e historial personal laboral | Desarrollo nuevo | Puede reutilizar presentación, no enlaces públicos de tarjeta. |
| Eventos originales append-only | Desarrollo nuevo | No garantizados por visitas, analytics o historial comercial. |
| Hashes, cierres y exportación verificable | Desarrollo nuevo | Hashes de tokens/avisos no resuelven integridad del libro laboral. |
| Dashboard, filtros, validación y paginación | Reutilizable con adaptación | Blade/componentes; métricas laborales y accesibilidad por verificar. |
| Reportes administrativos/documentales | Desarrollo nuevo | Sin reportes de jornadas ni exportador laboral. |
| Avisos por organización/versiones | Parcialmente cubierto | Sin finalidad laboral/patronal; referencia externa no conserva contenido. |
| Constancia de recepción y base del tratamiento | Parcialmente cubierto | Tipos legales diferenciados, pero alta comercial exige aceptación del aviso. |
| ARCO de trabajador sin `User` | Desarrollo nuevo | Centro actual requiere autenticación administrativa. |
| Retención por categoría y baja laboral | Desarrollo nuevo | Sólo hay purgas puntuales; no política laboral ejecutable. |
| Activación/planes/trial de asistencia sola o combinada | Reutilizable con adaptación | Catálogo, snapshots y gates; hay que agregar solución y reglas. |
| Cuota de empleados/centros/terminales | Desarrollo nuevo | Catálogo de métricas cerrado, sin esas capacidades laborales. |
| Suspensión sin pérdida y exportación al salir | Parcialmente cubierto | Hay historial/readonly, pero condicionado por actividad y contratos; no exportación garantizada. |
| Placas, credenciales y tablets como venta física | Parcialmente cubierto | QR, NDEF y lotes de tarjetas son referencia; sin logística/garantía/gestión de terminales laborales. |
| Contingencia sin conectividad | Desarrollo nuevo | Sin captura laboral offline; debe haber incidencia y regularización trazable. |
| Lineamientos STPS, formatos y excepciones | Pendiente de validación normativa | Resultado de búsqueda y fuentes en I; no inventar certificación o formato. |
| Huellas centralizadas, facial, fingerprinting invasivo | No recomendable | Fuera del MVP y sin necesidad demostrada. |

## E. Propuesta de arquitectura

**Toda esta sección describe diseño futuro**, no clases, tablas ni rutas ya implementadas. Se recomienda delimitar el dominio laboral mediante un namespace/directorio propio, sus servicios de aplicación, políticas, modelos y pruebas. La ubicación definitiva se decide al aprobar el diseño; no hace falta reorganizar primero todos los módulos existentes.

```mermaid
flowchart TB
    A[Panel organizacional] --> API[Aplicación laboral y autorización]
    W[Portal del trabajador] --> ID[Identidad laboral del navegador]
    T[Terminal autorizada] --> CH[Desafíos y captura compartida]
    ID --> API
    CH --> API
    API --> CAP[Captura transaccional e idempotencia]
    CAP --> EV[Eventos originales append-only]
    CAP --> IN[Intentos e incidencias]
    API --> AD[Ajustes y manifestaciones]
    EV --> CAL[Motor de cálculo versionado]
    AD --> CAL
    CAL --> PRO[Jornadas y reportes]
    API --> PRO
    CORE[Organizaciones y membresías] --> API
    COM[Derechos contractuales] --> API
    LEG[Avisos laborales versionados] --> API
    UI[Blade, formularios y generador QR] --> A
    UI --> W
    UI --> T
    FID[Fidelización: datos y credenciales propios]
    AG[Agenda: citas y disponibilidad propias]
```

La ausencia de conexiones desde Fidelización/Agenda hacia eventos laborales es deliberada: sus datos no son una dependencia funcional del nuevo producto. Las flechas de comercio y avisos expresan consultas a interfaces acotadas, no acceso libre del dominio comercial a expedientes laborales.

### E.1 Límites de responsabilidad y autorización

- **Núcleo Acerca:** organización, usuarios administrativos, membresías, contratación, navegación y soporte técnico. Los permisos laborales deben otorgarse expresamente. Separar administrar personal, registrar contingencias, resolver ajustes, leer reportes, exportar y administrar terminales.
- **Dominio laboral:** empleados, entidades patronales, relaciones, asignaciones, reglas, captura, incidencias, ajustes y evidencia. Un empleado no necesita correo, contraseña de `User` ni membresía de administración.
- **Identidad del trabajador:** sesión/credencial con audiencia laboral, organización y empleado/relación autorizados. No aceptar un `employee_id` del cliente como identidad. Si hay varias relaciones vigentes, mostrar únicamente las autorizadas y exigir selección explícita; no fusionar tenants por teléfono.
- **Terminal:** principal distinto del administrador y del trabajador. Puede renovar su desafío y enviar capturas dentro de centros/modos permitidos; no consultar listas completas, historias o datos comerciales. Desactivar una terminal invalida sus desafíos y posteriores solicitudes.
- **Plataforma:** supervisión de disponibilidad, volumen y errores sin datos laborales nominativos por defecto. Acceso excepcional de soporte, si se aprueba, temporal, motivado y auditado; no heredar el `before()` que concede todo al superadministrador.
- **Trabajos de fondo:** cargar tenant explícito, verificar pertenencia del objeto y permisos necesarios para entrega. No depender de una sesión HTTP ni de un contexto residual. Usar `afterCommit` o un outbox transaccional para no perder eventos de cálculo/exportación.

El módulo puede convivir en la misma base PostgreSQL. Se recomienda conexión/rol laboral de mínimo privilegio para el libro de eventos, sin propiedad de tablas ni DDL, con permisos de inserción/lectura acotados; los ajustes se escriben en otra tabla. El rol de migración queda separado. Las FK incluyen organización en relaciones sensibles; restricciones únicas/checks respaldan las reglas estructurales. Un esquema PostgreSQL separado puede facilitar permisos y operación, pero **un esquema no es por sí solo aislamiento de seguridad**.

RLS es una defensa adicional a evaluar en el diseño del rol y conexión, no un requisito para añadir PostGIS o servicios nuevos. Si se adopta, requiere tenant transaccional con `SET LOCAL`, políticas `USING/WITH CHECK`, pruebas en workers y sesiones reutilizadas y un rol que no la evada. Los superusuarios y `BYPASSRLS` la omiten; los propietarios tienen tratamiento especial. No basta con activar RLS usando la conexión local privilegiada actual. [Documentación PostgreSQL 18: seguridad por fila](https://www.postgresql.org/docs/18/ddl-rowsecurity.html).

En el MVP el aislamiento mínimo obligatorio será: política laboral explícita, tenant obligatorio en servicios y consultas, FK compuestas, secretos separados, descargas autorizadas y pruebas negativas entre dos organizaciones. La decisión sobre RLS debe cerrarse antes de fijar el esquema de permisos de producción; no se pospone la protección básica esperando RLS.

### E.2 Vinculación del navegador: lo que se conserva y lo que cambia

La implementación actual aporta secretos generados con `random_bytes(32)` y codificación hexadecimal: 256 bits de entropía para credenciales, distintos de los 192 bits del identificador público de portal. SHA-256 sobre un secreto de alta entropía es adecuado para localizar una credencial sin conservar su valor recuperable en la tabla; un PIN de baja entropía necesita hashing de contraseñas y límites de intentos, no ese mismo patrón simple.

En fidelización las cookies son HttpOnly, host-only (`domain=null`), SameSite=Lax y path del portal; Secure depende de la petición HTTPS, con excepción limitada a loopback local/testing. La política laboral debe exigir HTTPS en entornos publicados, conservar CSRF en POST y comprobar proxies confiables. La cookie temporal de vinculación dura la sesión; candidates diez minutos; credencial persistente hasta su expiración absoluta de 180 días en el modelo actual. Estos plazos son **comerciales existentes**, no recomendaciones legales para empleados.

Los nombres actuales son `loyalty_binding_{portal}` y `acerca_loyalty_{kind}_{portal}`; el path incorpora el base path de la instalación y `/fidelizacion/negocio/{codigo}`. La prueba de cookies usa nonce de 32 bytes, caché durante 120 segundos y constancia temporal `checked` de diez minutos. `LoyaltyBinding` cifra mediante casts `encrypted` el nombre/teléfono propuestos y el número de confirmación; eso no demuestra cifrado de todos los datos personales: `LoyaltyCustomer` conserva nombre/teléfono sin esos casts. Los hashes de credencial están ocultos en la serialización del modelo, y la cookie viaja por el middleware web Laravel; estos controles no reemplazan seguridad de sesión, backups ni protección de la clave de aplicación. Una futura extracción debe probar rotación de claves de aplicación y recuperación sin mezclar secretos comerciales y laborales.

La emisión actual revoca las credenciales anteriores del mismo consumidor; `lcd_active_owner` impide más de una sin revocar, incluso si una ya expiró. La renovación rota el hash/generación y contempla pérdida de respuesta mediante el candidato nuevo, sin aceptar el token antiguo como autorización perpetua. Revocación y renovación comparten bloqueos. El modelo es un buen punto de partida para protocolos, pero la política laboral debe decidir número de dispositivos, vida, ventana de renovación y recuperación según riesgo.

Se propone extraer gradualmente sólo transporte seguro de cookies, generación/hash de secretos, expiración, protocolo de candidatos y presentación de errores. Los adaptadores comercial y laboral mantendrían tablas, audiencias, permisos y reglas de emisión distintos. Primero pruebas de contrato de fidelización; después extracción limitada. Evitar una tabla polimórfica universal de credenciales que permita resolver un consumidor como empleado por accidente.

| Situación | Comportamiento laboral propuesto |
|---|---|
| Misma persona consumidora y empleada en el navegador | Cookies con nombres y paths distintos, audiencia y hashes distintos. Ningún vínculo automático por teléfono/correo; revocar una credencial no revoca ni concede la otra. |
| Navegación privada, cookies borradas o navegador diferente | Se pierde reconocimiento; informar y pasar a vinculación supervisada o terminal alternativa. No reconstruir identidad mediante fingerprinting. |
| Teléfono nuevo/perdido | Verificación laboral por personal habilitado, nueva vinculación, revocación anterior registrada y notificación disponible; no borrar marcajes previos. |
| Varios dispositivos | Credenciales independientes, lista de accesos y revocación individual; límites explícitos y registro de emisión. La identidad sigue siendo el empleado, no el aparato. |
| Dispositivo compartido | No persistir identidad personal entre personas; terminal dedicada con principal propio y autenticación breve por empleado. Limpiar sesión/vista después de cada operación. |
| Token copiado/robado | Sigue siendo un bearer utilizable hasta revocación/caducidad. HTTPS/HttpOnly reducen exposición, no impiden malware, cesión voluntaria ni toda explotación XSS. Registrar anomalías sin afirmar identidad física. |
| Baja de relación laboral | Bloquear nuevas capturas de esa relación y revocar sus credenciales operativas; preservar acceso histórico mediante un mecanismo separado y limitado. |
| PIN y passkeys futuras | PIN apropiado para alternativa controlada, con hashing lento, bloqueo acotado y recuperación; passkeys/WebAuthn pueden elevar autenticación y resistencia a phishing. No garantizan ubicación ni identidad física absoluta. Validar soporte y recuperación antes de hacerlas obligatorias. |

### E.3 NFC, QR, Smart Links y terminal dinámica

**Ruta laboral especializada como destino principal.** El QR o tag fijo identifica un punto; el GET muestra organización, centro, estado, evento propuesto y control de confirmación. El POST autenticado por credencial laboral es la única entrada a captura. No ejecutar checado automáticamente al cargar, enfocar, abrir un preview o seguir un redirect.

Smart Links puede ser un alias comercial opcional que redirija al punto laboral. No se recomienda como dependencia del MVP porque `SmartLinkService::resolve()` genera analítica en GET, acepta destinos HTTP/HTTPS editables y su cobertura depende de Smart Links/Reseñas. Una organización con sólo asistencia no debería contratar esas soluciones para checar. Si se admite el alias: destino allowlisted del mismo producto, validación final independiente, permisos de cambio auditados, no enviar secretos personales en URL y no utilizar analytics como evidencia laboral.

`?s=nfc` o `?s=qr` puede alterarse y sólo expresa procedencia declarada. La URL fija puede fotografiarse, copiarse o abrirse por previsualizadores. Tampoco los códigos secuenciales `A0001…` generados por `SmartLinkCodeService` son secretos. Un identificador aleatorio de punto reduce enumeración, pero no acredita presencia.

Acerca ya puede **escribir** una URL NDEF desde `public/assets/admin/public-links.js` en navegadores que exponen `NDEFReader`; no hay un lector universal de credenciales laborales. Abrir una URL de un tag desde el sistema del teléfono no requiere Web NFC en la página. Para lectores de terminal, evaluar teclado HID o integración autorizada concreta y no asumir que un UID NFC es secreto o imposible de clonar. La documentación de Chrome delimita Web NFC a su implementación compatible y registros NDEF; no debe prometerse el mismo soporte en todos los navegadores. [Chrome: Web NFC](https://developer.chrome.com/docs/capabilities/nfc).

**QR dinámico propuesto:** terminal registrada por administrador laboral; secreto propio protegido y revocable; servidor emite desafío aleatorio opaco o token firmado con audiencia, organización, terminal, punto, identificador, emisión, expiración y versión de autorización. Nunca incluir nombre/ID de empleado ni información de nómina en el QR. Un token firmado requiere control de revocación de la terminal; la firma por sí sola no lo aporta.

El desafío es compartido mientras esté vigente. No se consume globalmente tras el primer uso. Registrar usos con unicidad por organización, desafío, relación laboral y tipo de evento; complementar con estado/lock de la relación para impedir que una misma entrada se duplique usando dos desafíos distintos. La idempotencia de petición es adicional. Validar vigencia con reloj del servidor, autenticidad, terminal activa y datos geográficos independientes. Una foto reenviada dentro de la ventana aún puede utilizarse: TTL y geocerca reducen el riesgo, no eliminan el relay o colusión.

Comenzar con renovación por HTTP autenticado y polling con backoff y jitter; por ejemplo, ventana de desafío y frecuencia de actualización configurables a validar en piloto, no constantes legales. Ante pérdida de red ocultar/expirar QR en pantalla y anunciar indisponibilidad; el servidor mantiene la decisión final. No guardar PINs ni secretos de terminal en JavaScript público. La terminal no necesita WebSockets. Reutilizar controles de visibilidad/concurrencia de fetch de fidelización, no su periodicidad rígidamente.

### E.4 Geolocalización, geocercas y compatibilidad

No se encontró geolocalización implementada. Se propone almacenar centro/punto con coordenadas y versión de política; para cada comprobación, ubicación puntual, precisión, fecha declarada de captura y fecha de recepción del servidor, procedencia y resultado. No usar `watchPosition` continuo ni historial de desplazamientos. El navegador requiere contexto seguro y permiso, y proporciona precisión/tiempo; esos valores no son una certificación de presencia. [W3C Geolocation, borrador de recomendación de 18-11-2026](https://www.w3.org/TR/2026/CRD-geolocation-20261118/).

Para el MVP, distancia Haversine en servidor es suficiente para un punto contra unas pocas geocercas circulares: validación de rangos latitud/longitud, números finitos, conversión a radianes y límites numéricos. No hace falta PostGIS para tres distancias por checado. PostGIS se justificaría con consultas espaciales masivas, polígonos complejos o selección frecuente entre muchos centros; hoy no está instalado localmente y supondría operación, migración y pruebas adicionales.

Política conceptual de incertidumbre: distancia `d`, radio `R`, incertidumbre conservadora `u`. Si `d + u <= R`, resultado compatible con interior; si `d - u > R`, compatible con exterior; en los demás casos, **indeterminado**. Para proximidad entre dos dispositivos usar, como aproximación conservadora, la suma de sus precisiones. La precisión declarada no es una cota física garantizada, por lo que estos resultados son decisiones operativas bajo una política, no prueba infalible. No ampliar silenciosamente el radio hasta aceptar cualquier dato.

En cada evento de QR dinámico conservar tres resultados separados cuando la política los requiera: terminal–centro, trabajador–centro y trabajador–terminal. Terminal y teléfono envían sus ubicaciones mediante solicitudes autenticadas propias; el móvil no suministra como autoridad la ubicación de la terminal. Rechazar muestras demasiado antiguas/futuras conforme a tolerancia definida; TTL del desafío no equivale a frescura de ubicación. `maximumAge` del navegador ayuda, pero la fecha del cliente puede manipularse.

| Condición | Resolución de producto recomendada |
|---|---|
| Permiso denegado o GPS desactivado | Explicar cómo habilitarlo y ofrecer terminal o incidencia; no marcar ausencia automáticamente. |
| Baja precisión, nave industrial, tablet sin GPS | Reintento puntual limitado; política de incertidumbre; terminal fija supervisada o incidencia. No exigir radio mínimo arbitrario. |
| Navegador interno de mensajería | Opción de abrir navegador habitual y vincular allí; evitar asumir cookies compartidas entre contenedores. |
| Android/iOS y PWA | Probar versiones reales del navegador, cámara/NFC del sistema, permisos, cookies y retorno desde QR. Instalar PWA no garantiza precisión, acceso en segundo plano ni identidad. No se hizo ese ensayo en esta auditoría. |
| Ubicación simulada o POST manipulado | Validar estructura y coherencia, vigencia, terminal y patrones anómalos; conservar incertidumbre. El cliente controla los datos y puede falsearlos. |
| Sin conectividad o servidor no disponible | Mostrar que no se confirmó; conservar folio si se recibió y ofrecer contingencia trazable. No presentar fecha del teléfono como hora confirmada del servidor. |
| Remoto/campo/híbrido | Política con ubicación opcional, centro temporal o autorización por periodo/relación. Nunca exigir sucursal fija a todos. |

### E.5 Motor laboral y evidencia

El motor debe recibir eventos originales, asignación vigente, calendario, ajustes resueltos y versión de reglas; producir una versión calculada reproducible con explicación de límites y anomalías. Separar reglas normativas con vigencia, políticas empresariales y excepciones autorizadas. No incrustar límites legales en controladores, Blade ni JavaScript. Las versiones de reglas publicadas no se reescriben; una corrección del motor genera otra versión de cálculo conservando la anterior.

Separación obligatoria:

| Concepto | Significado propuesto |
|---|---|
| Horario programado | Lo pactado/planificado con vigencia y asignación; no prueba que se trabajó. |
| Jornada registrada | Secuencia original de eventos y sus tiempos, incluidos intentos/contingencias relacionados sin convertirlos automáticamente en tiempo reconocido. |
| Jornada calculada | Resultado técnico de emparejar eventos, descansos, cruces de día/semana y reglas de una versión. |
| Jornada reconocida | Resultado sujeto a ajustes resueltos y manifestaciones, conservando diferencias y desacuerdos. No equivale a borrar la versión registrada. |
| Horas extraordinarias clasificadas | Clasificación derivada de reglas, jornada reconocida y hechos; distinta de autorización previa y de cálculo/pago de nómina. |

Usar instantes UTC y zona IANA de la relación/centro, con fecha laboral y offset aplicados. Un turno cruza medianoche sin partirse necesariamente en dos jornadas; los acumulados semanales sí requieren fronteras definidas. Probar cambios de zona, horas ambiguas y discontinuidades del calendario. Descansos pueden tener distinta computabilidad; no restar automáticamente todo intervalo denominado descanso. Si falta una salida, marcar incompletitud, no inventarla en el horario previsto. Cambios posteriores de departamento, horario o reglas no deben reescribir cálculos anteriores sin una nueva revisión explícita.

Una autorización previa de horas extra puede ser información administrativa, **nunca un filtro que elimine tiempo registrado o trabajado**. Umbrales y alertas no deben truncar minutos ni sustituir controversias por cero horas. El alcance de reconocimiento, disponibilidad y pago requiere definición jurídica del cliente; el MVP no realiza nómina.

Para integridad: permisos DB sin UPDATE/DELETE/TRUNCATE sobre eventos originales para el rol de aplicación; restricciones/trigger defensivo si se aprueba, con migrador separado. Las correcciones son filas nuevas. Un hash de serialización canónica detecta diferencias comparado con una referencia confiable; un atacante con control de datos y hashes puede reescribir ambos. Encadenamiento por relación/periodo puede reforzar detección, evitando una cadena global que serialice todos los marcajes; requiere detectar huecos/reordenamiento y conservar anclajes/manifiestos fuera del mismo dominio de modificación. Firma, sellado externo o almacenamiento WORM sólo si se justifican y aprueban, sin afirmar por ello validez jurídica automática.

Exportaciones deben incluir filtros, zona, rango, versión de reglas/cálculo, originales, ajustes y manifestaciones relevantes, cantidades y hashes en manifiesto. El cierre de periodo fija una versión; una rectificación posterior produce una reapertura/versionado documentado. Separar respaldos con acceso independiente, comprobar restauración y medir RPO/RTO antes del piloto. «Append-only» limita operaciones ordinarias; no impide al administrador DB alterar datos ni justifica conservación indefinida.

### E.6 Comercialización y finalización del servicio

Es viable vender asistencia sola o combinada con fidelización, menús, agenda o reseñas mediante una solución adicional y su snapshot contractual. No es configurable íntegramente hoy: se deben ampliar `CommercialCapabilities`, `ContractedModules`, `CommercialSolutionMetrics`, onboarding, navegación, presentación de planes y pruebas. Las capas comerciales actuales —adquisición/conversión/retención/automatización— necesitan revisión de nomenclatura para un producto laboral; no forzar «retención de consumidores» como concepto de empleados.

El esquema admite varias soluciones dentro de **una suscripción vigente**; no demuestra capacidad de contratar varios productos con facturas, fechas, trials y cancelaciones independientes simultáneamente. Decidir si se mantiene contrato combinado o se requiere evolución comercial. Las métricas nuevas deben contar empleados activos según relación/periodo acordado, centros y terminales habilitados; preservar datos históricos sin consumir indefinidamente cuota activa. Un descenso de plan no elimina empleados ni eventos; impedir nuevas altas o resolver exceso con gestión explícita, manteniendo salida y conservación.

Definir por separado habilitación técnica del piloto, derecho contractual, permiso del actor, disponibilidad de captura y derecho de recuperación de registros. La suspensión no debe borrar ni hacer irrecuperables los datos. `canReadHistory()` exige organización activa y condiciones contractuales históricas; además, las rutas de exportación no están hoy garantizadas como lectura histórica. Diseñar acceso limitado de salida, exportación y atención del responsable aun cuando la captura comercial esté suspendida. No reactivar la captura por una excepción genérica de organización legacy sin contrato, como permiten algunos servicios públicos actuales.

Placas y credenciales pueden aprovechar QR/NDEF y presentación de lotes, pero la venta de tablets introduce aprovisionamiento, inventario, reposición, soporte, garantías y revocación. No mezclar compra de hardware con permiso de administración o identidad del empleado. No se requiere adquirir hardware durante esta auditoría.

### E.7 Rendimiento y capacidad

**Estimaciones de demanda, no benchmarks.** Supuestos explícitos: cuatro eventos diarios por empleado y 260 días de actividad por año; una marca por empleado en una ventana de entrada de cinco minutos o en un pico de treinta segundos. No incluyen consultas, sesiones, retries, ubicaciones, cálculo, logs ni polling.

| Empleados activos totales | Eventos/día | Eventos/año | POST/s si todos checan en 5 min | POST/s en 30 s |
|---:|---:|---:|---:|---:|
| 100 | 400 | 104,000 | 0.33 | 3.33 |
| 1,000 | 4,000 | 1,040,000 | 3.33 | 33.33 |
| 10,000 | 40,000 | 10,400,000 | 33.33 | 333.33 |

Se debe ensayar tanto distribución entre tenants como concentración en una empresa grande. Con seis eventos/día, multiplicar el volumen por 1.5. Un supuesto de 1–3 KiB por evento representa aproximadamente 10–30 GiB/año para diez mil empleados, antes de índices, WAL, intentos, evidencias y copias; el tamaño real debe medirse con el esquema aprobado.

La principal restricción observada no es PostgreSQL: es copiar el bloqueo de fila `organizations` de fidelización para cada checado. Si una transacción tomara 50 ms bajo ese lock, el techo ilustrativo sería 20/s por organización, antes de esperas; no se midió ese tiempo. Bloquear por relación laboral/flujo de captura, fijar orden de locks, timeout y reintentos limitados; nunca serializar todos los eventos por un contador comercial o una cadena hash global.

Índices propuestos por `(organization_id, employment_id, server_received_at, id)` y por organización/fecha; únicos de idempotencia y uso de desafío; índices de incidencias pendientes y estado/expiración de terminal. Preferir paginación por cursor para grandes historiales, sumarios calculados por periodo y exportación por chunks/jobs. Antes de particionar, medir planes y volumen. En caso de partición futura, revisar cómo conservar unicidad/idempotencia global, FK y retención; no imponer particionado prematuro.

La respuesta de captura debe confirmar commit del original y su folio antes de mostrar éxito. Cálculos, reportes y envío de avisos van a cola independiente; no hacer red externa ni render PDF dentro de la transacción. Las colas de base de datos pueden servir al inicio; evaluar Redis sólo si las mediciones muestran contención relevante de caché/colas o se adopta operación multinodo que lo justifique.

No reutilizar los límites actuales por IP: una fábrica con NAT puede agotarlos con pocos empleados. Limitar por credencial, terminal, organización e IP como señal secundaria, con presupuesto suficiente para eventos legítimos y ruta de contingencia ante 429. No deshabilitar protección contra abuso globalmente.

Polling debe operar en terminales/páginas activas, no en diez mil portales permanentemente: diez mil clientes a 15 s serían unas 667 consultas/s antes de marcar; cien terminales a 15 s serían unas 6.7/s. Añadir jitter, pausa y backoff. Revisar escritura de sesiones y el heartbeat global: `SitePresence` usa lock de archivos por sitio y máximo 1,000 sesiones, por lo que no debe servir como subsistema de presencia laboral ni agregarse indiscriminadamente al nuevo tráfico.

No hay evidencia suficiente para prometer capacidad de 10,000 empleados en el VPS actual. Antes de ampliar: medir PHP-FPM, conexiones PostgreSQL, latencias p95/p99, locks, I/O, crecimiento de WAL, retraso de colas, espacio, errores y tiempo de restauración. La infraestructura actual permite una solución sencilla para piloto; su capacidad real sigue pendiente de pruebas con carga representativa y entornos autorizados.

### E.8 Interfaces y experiencia de uso

Reutilizar identidad visual, formularios, alertas, filtros y paginación del panel. El layout público común contiene SEO/Open Graph y enlaces legales; el portal laboral necesita una composición específica, sin indexación ni información personal en metadatos, previews o títulos compartidos. Las vistas de fidelización ofrecen formularios compactos, recuperación de cookie y mensajes de estado; no deben arrastrarse recompensas, celebraciones ni terminología de consumidores.

| Superficie | Diseño propuesto y reutilización |
|---|---|
| Administración de plataforma | Alta/habilitación de solución, contratación y capacidad; salud técnica agregada y soporte. Reutilizar navegación, tablas de clientes/planes y estados. No mostrar por defecto marcajes nominativos ni ubicación. |
| Panel de organización | Inicio con pendientes y jornadas incompletas, empleados/relaciones, centros/departamentos, horarios, terminales/puntos, incidencias, reportes, políticas y auditoría. Reutilizar componentes de filtros/alertas/tablas; restringir cada opción por permiso laboral. |
| Portal trabajador | Organización y centro visibles, evento inequívoco, estado de credencial, confirmación con hora/folio; historial, aclaraciones, acuerdos/desacuerdos y dispositivos. Sin acceso al panel administrativo ni login convencional en cada marca. |
| Terminal QR | QR grande, hora de expiración, conectividad, autorización/centro y renovación. Ocultar QR vencido; impedir que una pantalla congelada parezca operativa. Reutilizar presentación de `admin.loyalty.qr`, sustituyendo identidad administrativa por principal terminal. |
| Terminal compartida | Entrada mínima de credencial/PIN, confirmación breve y limpieza inmediata; modo asistido accesible, sin exponer anteriores trabajadores. |

El recorrido habitual puede ser abrir enlace, reconocer navegador, elegir/confirmar evento y recibir folio, sin aplicación nativa. La meta de pocos segundos debe medirse en piloto, separando latencia del servidor, permisos iniciales, precisión GPS y conectividad; no se garantiza con inspección estática.

Accesibilidad propuesta: controles grandes y con etiquetas, teclado y lector de pantalla, foco visible y restaurado al cerrar diálogo, `aria-live` para resultados, contraste comprobado, texto además de color/sonido, mensajes en español y alternativa cuando GPS/NFC/cámara no están disponibles. Los patrones existentes ayudan, pero no se auditó conformidad WCAG completa. Probar 320/390 px y tablet/escritorio, zoom, teclado, red lenta, errores 419/429, QR inválido, cookies bloqueadas y regreso desde el navegador interno. No usar una animación exitosa para ocultar una operación pendiente.

## F. Modelo conceptual de datos

Los siguientes nombres en español son **entidades conceptuales nuevas**, no nombres definitivos de tablas o modelos. Se conservan `Organization`, `Branch`, `User` y las estructuras comerciales; no se generan migraciones.

```mermaid
erDiagram
    ORGANIZACION ||--o{ ENTIDAD_PATRONAL : administra
    ORGANIZACION ||--o{ EMPLEADO : registra
    EMPLEADO ||--o{ RELACION_LABORAL : tiene
    ENTIDAD_PATRONAL ||--o{ RELACION_LABORAL : contrata
    RELACION_LABORAL ||--o{ ASIGNACION_VIGENTE : conserva
    CENTRO_TRABAJO ||--o{ ASIGNACION_VIGENTE : recibe
    HORARIO_VERSION ||--o{ ASIGNACION_VIGENTE : programa
    EMPLEADO ||--o{ CREDENCIAL_LABORAL : utiliza
    CENTRO_TRABAJO ||--o{ PUNTO_CHECADO : contiene
    TERMINAL ||--o{ DESAFIO_QR : emite
    RELACION_LABORAL ||--o{ EVENTO_ORIGINAL : registra
    PUNTO_CHECADO o|--o{ EVENTO_ORIGINAL : contextualiza
    CREDENCIAL_LABORAL o|--o{ EVENTO_ORIGINAL : autentica
    EVENTO_ORIGINAL ||--o{ AJUSTE : referencia
    RELACION_LABORAL ||--o{ INCIDENCIA : presenta
    RELACION_LABORAL ||--o{ JORNADA_VERSION : calcula
    REGLA_VERSION ||--o{ JORNADA_VERSION : aplica
    JORNADA_VERSION ||--o{ MANIFESTACION : recibe
```

| Entidad | Contenido y relaciones propuestas | Restricciones principales |
|---|---|---|
| Organización existente | Tenant comercial/administrativo | No confundir con razón social empleadora. |
| Entidad patronal | Razón social, RFC cuando corresponda, domicilio/versiones de identidad | Pertenece a organización; no trasladar registros históricos al cambiar datos actuales. |
| Centro de trabajo | Referencia opcional a `Branch`, entidad/entidades autorizadas, ubicación/política, zona y periodos | Admitir temporal/remoto; ausencia de coordenadas no significa coordenadas cero. |
| Departamento/área | Organización, nombre, vigencias y centro opcional | Desactivación preserva asignaciones anteriores. |
| Empleado | Identificador tenant, número interno, nombre mínimo y estado | Número único en el ámbito aprobado; sin correo obligatorio, sin correlación automática entre organizaciones. |
| Relación laboral | Empleado, entidad patronal, alta/baja, zona y modalidad | Nuevo vínculo al recontratar; historia anterior intacta. Resolver explícitamente relaciones simultáneas. |
| Asignación con vigencia | Relación, centro/departamento/horario, desde/hasta y autor | Intervalos no solapados para una misma dimensión salvo excepción modelada; historial no sobrescrito. |
| Horario/turno y versión | Días, segmentos, descansos, cruces de fecha, vigencia | Separado de disponibilidad Agenda; asignaciones referencian versión fija. |
| Regla/política y versión | Vigencia, ámbito, fundamento, parámetros aprobados, autor/publicación | Versiones publicadas inmutables; políticas de captura separadas de clasificación laboral. |
| Vinculación de navegador | Solicitud, hash temporal, estado, expiración, aprobador, protocolo de verificación | Identidad laboral; no consumidor, teléfono obligatorio ni tarjeta. |
| Credencial laboral | Empleado y alcance de relaciones, hash, emisión, expiración, generación, revocación, etiqueta voluntaria | Audiencia laboral y tenant, únicos adecuados; no fingerprinting ni secreto en logs. |
| Terminal | Organización, centro/puntos autorizados, modo, credencial, versión de autorización, revocación y última señal | Identidad distinta de `User`; privilegios mínimos y revocación inmediata comprobable. |
| Punto de checado | Identificador público, centro/política, habilitación, modalidades | Identificador público no autentica empleado ni terminal. |
| Desafío y uso | Terminal, punto, TTL, audiencia, versión, identificador/hash; usos por relación/tipo | Compartido mientras vigente; no consumo global. Restricción de uso individual más estado por relación. |
| Intento de captura | Request ID, recepción, principal disponible, resultado/código de rechazo y evidencia mínima | No convertir un intento rechazado en ausencia o jornada; no registrar payloads secretos. |
| Evento original | ID/folio, tenant, entidad, empleado, relación, tipo, recepción/registro servidor, zona, método, punto/terminal/credencial, request ID, políticas y validaciones | Append-only; FK tenant/objeto; unicidad de idempotencia; hash canónico opcional; no FK destructivas en cascada. |
| Evidencia geográfica puntual | Datos de cada origen, precisión, tiempos, distancias/resultados, política | Protección y plazo propios; separar del original para minimizar coordenadas después sin modificar su núcleo. |
| Incidencia/solicitud de aclaración | Relación, eventos afectados, omisión/contingencia, motivo y evidencias | Estado y actuaciones auditadas; permite omisión sin evento original. |
| Ajuste y resolución | Evento o intervalo original, valores propuestos/reconocidos, motivo, solicitante, resolutor, fechas, pruebas | Registro independiente, no UPDATE del original; impedir que autosolicitante apruebe si política exige separación. |
| Jornada calculada/reconocida | Relación, fecha laboral, versión, entradas utilizadas, reglas, totales/anomalías y ajustes | Determinista/reproducible; conservar versiones previas y evitar recalcular silenciosamente un cierre. |
| Manifestación | Trabajador, objeto/versión exacta, acuerdo/desacuerdo/pendiente, instante y medio de autenticación | No tratar silencio como conformidad; invalidar alcance de firma/confirmación si cambió la versión. |
| Aviso laboral y constancia | Organización/entidad/finalidad, versión/contenido, presentación/recepción, sujeto laboral | Independiente del aviso comercial, de consentimiento opcional y de acuerdo de jornada. |
| Cierre, exportación y acceso auditado | Periodo/versión, manifiesto, solicitante, permisos, creación/descarga, expiración del archivo | Descargas privadas; registrar acceso sin copiar el reporte completo a logs. |

Cambiar sucursal, área u horario crea otra asignación efectiva. Cambiar empleador cierra/abre la relación apropiada, conservando referencias del pasado. La baja del empleado o de la suscripción no dispara cascadas. Las evidencias mínimas del evento deben permitir entender qué nombres/reglas correspondían en ese instante sin depender exclusivamente de columnas actuales mutables.

## G. Flujos principales y excepciones

### G.1 Alta de empleado

Administrador laboral autorizado selecciona organización/entidad, registra datos mínimos y número interno, crea relación y asignación con vigencia, y entrega acceso inicial. La cuota se verifica dentro de transacción para evitar altas concurrentes sobre el límite. No crear consumidor, tarjeta, cuenta `User` ni correo ficticio. Si existe número repetido: comparar dentro del tenant sin revelar otra organización. Recontratación: nueva relación, no reactivar y reescribir la antigua. Una importación futura requiere prevalidación, resumen de errores y operación idempotente por lote.

### G.2 Vinculación inicial

Empleado abre el portal/punto por GET, comprueba cookies y recibe secreto temporal. Solicita vinculación por POST; identifica su número/solicitud sin que el portal confirme públicamente existencia de otros empleados. Operador con permiso verifica identidad por procedimiento acordado y aprueba dentro del tenant. Se registra versión del aviso y constancia de recepción. Tras aprobación, otro POST intercambia la solicitud por credencial laboral; secreto hash en DB y cookie segura en el navegador. Solicitud expirada, aviso cambiado, relación inactiva o recuperación sin verificación no emiten acceso. Pérdida de respuesta permite reintento del mismo candidato sin generar otra identidad o extender vigencia.

### G.3 Checado NFC o QR fijo

1. GET de punto identifica organización/centro habilitado y presenta el evento; no registra asistencia.
2. Credencial laboral resuelve empleado y relación activa; si falta, ofrece vinculación o alternativa.
3. Solicitar ubicación sólo para la política aplicable y el intento actual. Mostrar estado/alternativa si falla.
4. Trabajador confirma entrada, salida o descanso con una acción inequívoca. POST incluye CSRF, clave de idempotencia, punto y datos mínimos; no acepta tenant/persona autoritativos del cliente.
5. Servidor captura recepción, autentica, verifica tenant/relación/centro/políticas, valida secuencia y ubicación, toma lock específico, comprueba reintento y persiste original/resultado en una transacción.
6. Respuesta sólo tras commit: folio, tipo, fecha/zona y estado aceptado o pendiente de revisión. No mostrar verde/«registrado» antes de confirmar almacenamiento.

Si llega el mismo request con mismo payload normalizado: devolver resultado original. Misma clave con contenido distinto: conflicto. Clave nueva para un marcaje equivalente: evaluar secuencia/ventana, devolver referencia o incidencia, sin suprimir un descanso legítimo por una regla comercial de cinco minutos. Si respuesta se pierde, consultar/reintentar con la misma clave; no crear otra marca a ciegas. Previews, recarga y apertura simultánea de pestañas no deben registrar eventos.

### G.4 Checado con QR dinámico

```mermaid
sequenceDiagram
    participant T as Terminal autorizada
    participant S as Servidor
    participant E as Navegador del empleado
    T->>S: Autenticación y ubicación puntual si corresponde
    S-->>T: Desafío temporal con expiración
    T-->>E: Presenta QR compartido
    E->>S: GET del desafío
    S-->>E: Contexto y formulario sin marcaje
    E->>S: POST confirmado, credencial, clave y ubicación propia
    S->>S: Validar terminal, relación, TTL, geografía y duplicado
    S->>S: Transacción por relación y evento original
    S-->>E: Folio y resultado confirmado
    T->>S: Renovación HTTP y estado de autorización
    S-->>T: Nuevo desafío o terminal revocada
```

Cada trabajador valida con su credencial. Un desafío admite múltiples trabajadores durante su vigencia. Unicidad por uso individual y serialización del estado de relación impiden dobles marcas incluso con QR anterior/nuevo solapados. Credencial válida sigue siendo necesaria para consultar un reintento ya confirmado; si el QR caducó después del commit, devolver el resultado almacenado no crea otro uso. Si nunca se confirmó y venció, pedir nuevo QR o registrar incidencia. Revocación, cambio de centro, muestra antigua de terminal, autenticidad inválida y ubicación indeterminada producen resultados diferenciados sin exponer listas de trabajadores.

Un rechazo por token falso puede registrarse como intento técnico limitado por tasa; no debe fabricar un evento a nombre de un empleado no autenticado. La terminal muestra salud y disponibilidad, no el historial personal de quienes escanearon. La geolocalización enviada por terminal nunca se copia del POST del teléfono.

### G.5 Terminal compartida

Administrador habilita modo y centro. Terminal autenticada pide número/PIN o lee credencial QR/NFC personal; servidor valida dentro de esa organización y con límites de intentos combinados. QR personal no debe contener historial ni datos laborales: usar identificador opaco revocable y, según riesgo, PIN como segundo control. Un simple UID NFC puede copiarse. Lectores externos requieren prueba de compatibilidad y seguridad, no se presuponen disponibles.

Tras identificación, mostrar sólo confirmación mínima y evento; registrar con evidencia de terminal y método. Cerrar estado personal inmediatamente después, evitando autocompletado, lista enumerable, caché y regreso mediante botón atrás. Una terminal desatendida requiere control físico/kiosco; el navegador compartido no conserva cookie de identidad del último trabajador. PIN olvidado o discapacidad: operación asistida por persona habilitada, marcada como tal y revisable, nunca PIN universal.

### G.6 Validación geográfica

Resolver política vigente de la relación/punto; validar rangos, finitud, precisión positiva y límites acordados; comparar captura/recepción y antigüedad. Calcular distancias en servidor y registrar cada evaluación como satisfecha, no satisfecha o indeterminada. Una política remota puede no solicitar coordenadas. Permiso denegado, timeout o precisión insuficiente activan alternativa/incidencia; ni ausencia de GPS ni error técnico equivalen automáticamente a falta laboral. Evitar reintentos indefinidos, seguimiento continuo o aceptación silenciosa con precisión enorme.

### G.7 Registro rechazado o indeterminado y contingencia

Separar: **no autenticado/no autorizado**, **validación incompatible**, **pendiente de revisión** y **resultado de red desconocido**. Respuestas claras, sin revelar identidad ajena. Cuando el servidor recibe intento autenticado, asignar referencia y preservar lo mínimo para aclaración; para una marca técnicamente recibida pero geográficamente incierta, admitir estado pendiente según política del piloto.

Sin Internet/servidor no hay recibo fiable del servidor. MVP: procedimiento alterno supervisado o registro de contingencia con hora declarada, hora posterior de recepción, motivo, evidencias y resolución. Nunca retrofechar `server_received_at`. Un borrador local no equivale a marcaje confirmado. Captura offline automática requiere diseño posterior de seguridad local, orden, reenvío, conflictos y autenticidad; no introducirla como promesa implícita de PWA.

### G.8 Recuperación de dispositivo

Trabajador informa pérdida/cambio; operador autorizado verifica identidad y relaciones, revoca credencial vieja y registra razón/actor. Nueva vinculación emite otro secreto; revocación y emisión se coordinan para que una renovación concurrente no restaure el acceso viejo. Probar sesión abierta, candidato pendiente, baja laboral simultánea y varios dispositivos. El historial mantiene referencia a la credencial original revocada; no se borra para liberar cuota. Conservar acceso a historial después de baja mediante canal separado y verificado.

### G.9 Corrección de registros

Trabajador u operador abre aclaración sobre evento/omisión/intervalo; presenta valor propuesto y motivo. Resolver requiere permiso y evidencia; se registra solicitante, responsable, fecha y resultado, incluido rechazo. Si se aprueba, crear ajuste enlazado sin modificar original, generar nueva jornada calculada/reconocida y nueva versión de reporte. Omitir evento original es válido en una incidencia de marcaje faltante, pero debe quedar identificado como reconstrucción y no como captura contemporánea. Correcciones sobre periodo cerrado requieren procedimiento de reapertura y manifiesto nuevo.

### G.10 Confirmación o desacuerdo del trabajador

Presentar periodo/versión y diferencias; trabajador autenticado manifiesta acuerdo o desacuerdo, con comentario opcional. Registrar exactamente el objeto/versionado mostrado, método, fecha y actor; no reutilizar la constancia del aviso de privacidad. Un cambio posterior exige nueva manifestación si se requiere sobre la versión final. Ausencia de respuesta queda pendiente, nunca conformidad automática. Desacuerdo conserva evidencia y vía de revisión; no bloquea captura futura ni borra tiempo registrado. El valor probatorio del mecanismo se valida jurídicamente, sin llamar firma avanzada a un clic.

## H. Seguridad, privacidad y riesgos residuales

### H.1 Matriz de riesgos

Severidad representa impacto potencial; probabilidad es una valoración de diseño sin explotación ni medición estadística. «Observado» se limita al entorno/código señalado. Los riesgos de funciones nuevas son prospectivos.

| ID | Riesgo y evidencia | Severidad / probabilidad | Mitigación y residual |
|---|---|---|---|
| R1 | Scope sólo activo en contexto restringido; SQL directo/público/worker fuera de él. B.3 y `BelongsToTenant`. | Crítica / media | Tenant obligatorio, políticas, FK, pruebas IDOR, rol mínimo; RLS evaluada. Un defecto del servicio sigue siendo posible. |
| R2 | Superadministrador con bypass y roles generales amplios; comercial puede gestionar ciertos accesos. | Crítica / media si se heredan | Permisos laborales explícitos, soporte excepcional auditado y separación de provisión comercial. El operador privilegiado requiere gobierno y supervisión. |
| R3 | Conexión **local** como superusuario y BYPASSRLS; entorno remoto no verificado. | Crítica / media local; remota desconocida | Separar migrador/servicio/lectura y privilegios mínimos antes de datos laborales reales. No afirmar vulnerabilidad productiva demostrada. |
| R4 | Copia de cookie o credencial, préstamo del teléfono, recuperación fraudulenta. | Alta / media | Tokens fuertes/hashed, HTTPS, revocación, enrolamiento verificado, autenticación reforzada selectiva. Bearer y PIN pueden cederse. |
| R5 | QR fijo copiado o relay de QR dinámico; procedencia `s` falsificable. | Alta / alta sin controles | POST explícito, credencial, punto/terminal/TTL, geopolítica y revisión. Persisten colusión y falsificación de ubicación. |
| R6 | Duplicados, retry tras pérdida de respuesta y carreras de entrada/salida/revocación. | Alta / alta sin control | Únicos DB, payload asociado a clave, lock por relación, reevaluación y respuesta persistida. Validar procesos reales PostgreSQL. |
| R7 | Lock de organización y límites IP actuales; muchas personas detrás de NAT. | Alta / alta en pico si se copian | Granularidad por relación, límites por principal y contingencia. Medir picos y proteger al resto de módulos. |
| R8 | GPS impreciso/manipulado/antiguo interpretado como verdad. | Alta / alta | Tres estados de resultado, precisión/frescura, alternativas y revisión. Ninguna localización web aporta certeza física absoluta. |
| R9 | Visita modificable, hashes en la misma DB o cascadas usados como evidencia laboral. | Crítica / media | Eventos append-only, ajuste aparte, roles DB y copias/manifiestos independientes. Administrador DB aún puede alterar infraestructura. |
| R10 | Aviso único comercial y URL externa mutable; recepción confundida con consentimiento/acuerdo. | Alta / alta si se reutiliza literal | Finalidad laboral/patronal, copia versionada y registros separados. Revisión jurídica de contenido y base aplicable. |
| R11 | Suscripción/organización inactiva impide consulta o exportación. | Alta / media | Derecho de recuperación separado; baja comercial no elimina datos. Definir canal y financiación de conservación. |
| R12 | Reportes, logs, URL, referrer o storage público exponen identidad/ubicación. | Alta / media | Descarga autorizada privada, caducidad, minimización, no-store/no-referrer/noindex y no secretos en logs. XSS y acceso a backups siguen requiriendo controles. |
| R13 | PIN compartido, hombro visible, lector clonado o terminal robada. | Alta / media | Hash lento, anti-enumeración, tasa, modo kiosco, revocación y control físico. No equivale a biometría o presencia personal garantizada. |
| R14 | Cambio de reglas/asignaciones altera retrospectivamente reportes; silencio tratado como acuerdo. | Alta / media | Versiones efectivas, snapshots, cierre/revisión y manifestación explícita. El desacuerdo puede persistir y debe quedar visible. |
| R15 | Polling/heartbeat y generación de reportes compiten con Billing, menús y Agenda. | Alta / media | Colas/recursos separados, límites de exportación, no heartbeat laboral global. Aislamiento lógico comparte aún servidor/DB. |
| R16 | Pruebas no ejecutadas o runner experimental interpretado como cobertura verde vigente. | Alta / media | Normalizar harness en trabajo autorizado; ejecutar suites aisladas y cargar prueba concurrente del nuevo dominio. Esta auditoría no declara tests aprobados. |
| R17 | Desfase de reloj o corte de servicio produce evidencia temporal falsa o pérdida. | Alta / media | Hora servidor, NTP monitorizado, recepción/commit separados, idempotencia, contingencia y restauración ensayada. Sin red no se acredita instante remoto automáticamente. |

### H.2 Privacidad y responsabilidades

La asignación contractual propuesta es: cada entidad/organización empleadora decide finalidades laborales y accesos; Acerca trata esos datos por instrucciones del cliente y administra sus finalidades propias de cuenta, facturación y seguridad por separado. La calificación jurídica de responsable/encargado y transferencias debe revisarse según operación real, contratos y proveedores; no queda resuelta por el nombre de una tabla. Como base de referencia, la LFPDPPP vigente define esos roles y exige proporcionalidad, información y seguridad; contempla excepciones al consentimiento por disposición jurídica o relación jurídica. [LFPDPPP, arts. 2, 5, 9, 14–18](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf).

El aviso debe identificar finalidad laboral, entidad responsable, categorías mínimas, destinatarios, ubicación puntual cuando se use, conservación y canal ARCO. Propuesta: conservar texto exacto de cada versión laboral en Acerca, aunque el cliente también publique una URL. El hash de URL de `noticeEvidence()` no acredita qué texto alojaba el tercero. No recoger CURP, NSS, salario, fotografía, biometría o documentos de identidad por comodidad si no hay necesidad justificada para el alcance aprobado.

Registrar por separado: aviso mostrado; recepción/lectura manifestada; consentimiento para finalidad opcional cuando proceda; acuerdo o desacuerdo sobre jornada/ajuste. No equiparar una casilla obligatoria de «aceptar aviso» con legitimación de cualquier tratamiento ni con renuncia de derechos. Tampoco una solicitud ARCO sustituye una aclaración de marcaje: distintos responsables, estados y consecuencias.

### H.3 Conservación y salida

No se propone un plazo universal ni purga automática. Se debe aprobar una tabla de conservación por finalidad, obligación, necesidad de defensa, bloqueo, excepción por litigio y acceso a respaldos. La LFPDPPP prevé supresión/bloqueo conforme a finalidad y plazos aplicables; la política debe armonizarla con obligaciones laborales. [LFPDPPP, arts. 10–12 y 25–26](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf).

| Categoría | Política técnica a definir antes de piloto |
|---|---|
| Originales, ajustes, versiones reconocidas y manifestaciones | Plazo laboral validado, bloqueo por disputa, conservación independiente del estado comercial; no borrar mediante CRUD ordinario. |
| Coordenadas precisas | Plazo menor cuando sea suficiente conservar resultado/política; evaluar necesidad de defensa. Separar evidencia de ubicación del núcleo del evento para poder minimizarla de forma auditada. |
| Intentos fallidos y señales de abuso | Ventana corta definida por necesidad de diagnóstico/seguridad; agregados posteriores; sin secretos ni payload completo. |
| Credenciales | Revocación inmediata cuando corresponda; retener identificador/fechas para trazabilidad, retirar datos innecesarios según política; no conservar token en claro. |
| Solicitudes de vinculación | Minimizar propuestas rechazadas/expiradas. La purga actual a 24 horas es referencia comercial, no plazo laboral aprobado. |
| Avisos, recepciones, acuerdos y auditoría | Mantener versión y trazabilidad necesarias para explicar decisiones; acceso por función, no consulta general del personal comercial. |
| Reportes descargables y archivos temporales | Caducidad técnica de archivo, sin eliminar el registro fuente; registrar creación/descarga; cifrado y permisos según sensibilidad. |
| Respaldos y logs | Plazos y acceso propios; restauración no debe resucitar credenciales revocadas o eludir decisiones de minimización; procedimiento documentado de reaplicación. |

Al finalizar relación laboral: cerrar vigencia, revocar captura y preservar canales de consulta/aclaración. Al cancelar la contratación: congelar operación conforme a política acordada, ofrecer exportación íntegra y consulta limitada, mantener responsable/canal de recuperación y plan de eliminación sólo cuando proceda. No suspender conservación porque no se pague ni prometer almacenamiento ilimitado gratuito sin decisión comercial.

### H.4 Regresiones posibles y contención

| Área actual | Riesgo al integrar | Estrategia |
|---|---|---|
| Smart Links/Reseñas | Cambiar cobertura o redirección para resolver asistencia altera enlaces existentes. | Ruta laboral independiente; alias opcional probado; analytics nunca crea marcajes. |
| Fidelización | Extraer cookies/bindings rompe renovación, recuperación, portal o reintentos. | Primero adaptadores nuevos y tests de contrato; mantener namespace/tablas/cookies originales. |
| Agenda | Convertir profesional/horario en empleado/turno cambia disponibilidad y citas. | Conservar entidades de Agenda; vínculo opcional futuro explícito. |
| Micrositios/Menús | CSS compartido, DB/FPM/colas ocupados por exportaciones. | Componentes visuales acotados, CSS laboral con alcance, cola propia y pruebas de carga conjunta. |
| Usuarios/organizaciones/sucursales | Nuevos permisos o campos reinterpretan membresías y relaciones existentes. | Permisos laborales opt-in, campos/extensiones aditivos, tenant estable y pruebas de roles. |
| Avisos | Un aviso laboral sustituye aviso comercial y bloquea el portal de fidelización. | Resolver por finalidad y entidad, preservando comportamiento actual para consumidores. |
| Suscripciones/Billing | Nueva solución modifica snapshots/precios o desbloquea servicios legacy. | Versionar catálogo y límites, pruebas de combinaciones y facturación; ningún cambio automático a contratos existentes. |
| Público/admin | Layout SEO, enlace bearer o heartbeat filtra datos o aumenta carga. | Layout trabajador acotado, noindex/no-store, pruebas de autorización y exclusión de seguimiento innecesario. |
| Base y pruebas | FK incompletas, permisos excesivos o test ejecutado en base indebida. | Migraciones revisadas sólo en futura fase autorizada; harness seguro; pruebas PostgreSQL de restricciones/carreras. |

## I. Matriz normativa preliminar

Fuentes consultadas el **27-11-2026**. Se utilizó texto oficial, no notas comerciales de proveedores. La publicación del decreto de jornada se identifica como **DOF 01-05-2026** en la compilación de la Cámara de Diputados; se contrastó su texto con SIDOF. La LFT consultada declara última reforma DOF 14-05-2026. La LFPDPPP consultada es la ley publicada el 20-03-2025, con última reforma DOF 14-11-2025. Estas fechas no son una afirmación de haber recorrido exhaustivamente cada edición del DOF posterior.

| Tema | Clasificación | Fundamento y alcance verificado | Consecuencia para requisitos |
|---|---|---|---|
| Registro electrónico | Legal confirmado | LFT art. 132 fr. XXXIV, adicionado DOF 01-05-2026: inicio/fin por persona y entrega a autoridad cuando se requiera. [Decreto oficial](https://sidof.segob.gob.mx/notas/docFuente/5786537?trk=article-ssr-frontend-pulse_little-text-block). | Preservar identidad, tiempos y recuperación/exportación; no deducir formato, biometría o geolocalización obligatorios. |
| Alcance y excepciones | Pendiente de lineamientos verificados | La misma fracción encarga a STPS disposiciones sobre aplicación/excepción. Transitorio quinto fija su vigencia desde 01-01-2027; transitorio primero hace vigente el decreto desde 01-05-2026. [Decreto oficial](https://sidof.segob.gob.mx/notas/docFuente/5786537?trk=article-ssr-frontend-pulse_little-text-block). | No confundir fecha del decreto con la de sus disposiciones; validar aplicabilidad del piloto antes de prometer cumplimiento. |
| Acuerdo sobre registros | Legal confirmado; mecanismo pendiente | Art. 132 fr. XXXIV condiciona prueba plena a acreditar acuerdo trabajador–empleador. [Decreto oficial](https://sidof.segob.gob.mx/notas/docFuente/5786537?trk=article-ssr-frontend-pulse_little-text-block). | Evaluar manifestación sobre versión exacta; un hash/cookie/clic no acredita automáticamente el supuesto legal. |
| Gradualidad | Legal confirmado | Transitorios segundo/cuarto del decreto: horas semanales ordinarias 2026–2030: 48/46/44/42/40; extraordinarias de la tabla transitoria: 9/9/10/11/12. [Decreto oficial](https://sidof.segob.gob.mx/notas/docFuente/5786537?trk=article-ssr-frontend-pulse_little-text-block). | Reglas con vigencia, sin aplicar anticipadamente el valor final; validar interpretación conjunta con límites diarios/excepciones. |
| Jornada y descansos | Legal confirmado | LFT arts. 58, 60–64 y 66–75 regulan disponibilidad, tipos, límites, descansos y tiempo extraordinario; art. 64 computa ciertos descansos como tiempo efectivo. [LFT vigente](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFT.pdf). | Motor independiente y revisión de casos reales; no restar todos los descansos ni convertir límites en borrado de tiempo. |
| Conservación de asistencia | Legal confirmado; política final pendiente | Art. 804 fr. III incluye controles de asistencia; su párrafo de conservación establece último año y un año después de extinguirse la relación para frs. II–IV. [LFT vigente](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFT.pdf). | No derivar purga universal al cumplir un año: revisar litigios, otras obligaciones, lineamientos y categorías antes de autorizar conservación/destrucción. |
| Evidencia electrónica | Legal confirmado; valoración individual | LFT arts. 776 fr. VIII y 836-A–D contemplan medios electrónicos y su desahogo/valoración. [LFT vigente](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFT.pdf). | Trazabilidad, disponibilidad y verificación técnica; no anunciar certificación probatoria por usar hashes. |
| Privacidad y bases de tratamiento | Legal confirmado; aplicación por cliente pendiente | LFPDPPP arts. 5, 9, 14–18: principios, excepciones al consentimiento, aviso y seguridad. [Texto oficial](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf). | Separar recepción de aviso, consentimiento opcional y acuerdo laboral. Definir responsabilidades y datos necesarios. |
| ARCO, bloqueo y conservación | Legal confirmado; procedimiento a concretar | LFPDPPP arts. 10–12 y 21–34. [Texto oficial](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf). | Canal para personas sin `User`, identidad verificada y cumplimiento manual controlado, no borrado automático de jornadas. |
| GPS/NFC/QR/PIN/terminal | Decisión de producto y seguridad | No se verificó en las fuentes consultadas obligación de usar estas tecnologías. | Elegir por riesgo y accesibilidad; no venderlas como requisito legal confirmado. |
| Confirmación diaria, periodicidad y firma específica | Pendiente de validación normativa/producto | No se verificó obligación general de un botón diario, una firma avanzada determinada o un formato único. | Jurídico debe definir alcance del acuerdo y proceso de discrepancia. |
| Formatos STPS, API, homologación o certificación | Pendiente de validación externa | No se localizaron disposiciones técnicas oficiales suficientes para confirmarlos en esta revisión. | Diseñar exportación extensible; no inventar timbrado, conexión fiscal o acreditación oficial. |
| Append-only, idempotencia, cadena de hashes, backups independientes | Recomendación técnica | Controles propuestos para trazabilidad y recuperación; no equivalen por sí solos a una exigencia normativa textual. | Adoptar controles proporcionados y verificar su operación. |
| Reconocimiento facial/huella/fingerprint | Excluido del MVP | No se identificó necesidad que justifique imponerlos. | Preferir alternativas menos invasivas; cualquier cambio requiere evaluación específica. |

**Resultado sobre STPS:** las búsquedas dirigidas a DOF, SIDOF, STPS/gob.mx y los documentos oficiales recuperados no permitieron verificar una publicación definitiva de disposiciones con especificación técnica y excepciones. Esto se registra como **pendiente de verificación**, no como afirmación categórica de que no existan. La ausencia de un resultado de buscador no prueba ausencia normativa. Reconsultar el DOF y obtener criterio jurídico antes de cerrar requisitos, pilotar con finalidad probatoria o lanzar afirmaciones de cumplimiento. Ningún futuro anuncio o iniciativa se trata aquí como ley vigente.

Para teletrabajo/campo, regímenes especiales, contratos colectivos, menores, convenios de distribución de jornada y políticas locales: validar aplicabilidad específica con el cliente. No se construye en esta auditoría una matriz jurídica exhaustiva de todos los regímenes. No incluir seguimiento continuo ni pago de nómina como respuesta automática a esas diferencias.

## J. Comparativa arquitectónica

Las valoraciones son cualitativas basadas en el repositorio inspeccionado. **Proyecto Base no se proporcionó ni se auditó**: su nivel real de funcionalidad, seguridad, licencias y coste de extracción es desconocido. No se atribuyen capacidades concretas a ese producto.

| Criterio | 1. Integración directa en módulos actuales | 2. Subsistema laboral aislado dentro de Acerca | 3. Producto independiente con Proyecto Base |
|---|---|---|---|
| Reutilización | Máxima inicial, con riesgo de heredar semántica de consumidor/visita. | Alta para plataforma; selectiva para primitivas; dominio nuevo. | Parcial; requiere extraer/copiar y mantener interfaces propias. |
| Complejidad inicial | Menor aparente; aumenta al manejar excepciones laborales. | Moderada; límites explícitos desde inicio. | Mayor por identidad, contratación, operación y soporte separados; depende de Base no auditado. |
| Seguridad | Amplía alcance de roles, cookies y consultas existentes. | Permisos/credenciales/tablas propios; puede añadir rol DB y RLS. | Mejor separación posible con infraestructura/credenciales distintas; no automática si se comparten privilegios. |
| Privacidad | Alto riesgo de unir finalidades y avisos. | Finalidad laboral y responsables diferenciados dentro de una plataforma. | Separación comercial/contractual más natural; duplicación de procedimientos. |
| Mantenimiento | Cambios laborales afectan servicios comerciales frecuentemente. | Interfaz acotada; menor radio de regresión, pruebas por dominio. | Dos productos, divergencia de fixes y dependencias; API/SSO si se integran. |
| Despliegue | Mismo ciclo y riesgo sobre todos los módulos. | Mismo artefacto inicialmente, activación controlada y cambios aditivos. | Releases/rollback independientes, con más operación y entornos. |
| Escalabilidad | Locks y procesos compartidos difíciles de separar. | Transacciones/colas laborales separables; extraíble si hay evidencia de necesidad. | Escala propia, pero requiere dimensionamiento y costes adicionales. |
| Comercialización | Fácil apariencia de módulo, difícil independencia conceptual. | Asistencia sola o combinada mediante solución contractual. | Producto independiente claro; integración entre ofertas debe diseñarse. |
| Coste de transición | Bajo al principio; deuda y migración de datos potencialmente altas. | Desarrollo laboral nuevo sin convertir datos comerciales. | Alto trabajo de plataforma y migración/integración de clientes. |
| Aislamiento operacional | Compartido. | Compartido parcialmente; no promete inmunidad a caídas de Acerca. | Puede independizar fallos si realmente se despliega aislado. |
| Riesgo dominante | Acoplamiento y evidencia inadecuada. | Complejidad de permisos y disciplina de límites compartidos. | Duplicación, desalineación y una base no evaluada. |

**Recomendación: alternativa 2.** Conserva ventajas verificadas sin convertir fidelización en registro laboral. La alternativa 1 sólo es aceptable si «directa» significa un módulo nuevo con límites equivalentes a la alternativa 2; extender consumidores/visitas o heredar permisos no es recomendable.

Reevaluar producto independiente si aparece una obligación contractual de infraestructura/administradores separados, requerimientos de certificación incompatibles, necesidad demostrada de disponibilidad y releases independientes, operación desconectada especializada o escala que no pueda aislarse razonablemente. En ese caso primero auditar Proyecto Base y estimar extracción; no decidir por una supuesta ventaja no comprobada.

## K. Propuesta de MVP y piloto

El piloto debe validar captura y evidencia en una empresa real con procesos simples pero representativos. Propuesta inicial: una entidad patronal por organización piloto, uno o pocos centros, turnos definidos y un conjunto controlado de empleados. Esto es una restricción del piloto, no una limitación estructural que impida múltiples entidades o modalidades después. Probar simultáneamente una segunda organización con datos sintéticos para verificar aislamiento; no mezclarla con datos laborales reales de la primera.

| Prioridad | Alcance |
|---|---|
| **Imprescindible** | Activación controlada y contratación de asistencia sola; permisos laborales y rol DB mínimo; empleados/relaciones y entidad patronal; centros/departamentos básicos; asignación histórica de horario/zona; entrada/salida e inicio/fin de descanso; cruce de medianoche y jornada incompleta; reglas versionadas para casos aprobados del piloto. |
| **Imprescindible** | Vinculación supervisada de navegador, cookie laboral, revocación/recuperación; QR/NFC fijo con POST explícito; alternativa de terminal compartida con número/PIN o captura asistida controlada para quien no use teléfono; idempotencia, antiabuso, transacciones por relación y originales append-only. |
| **Imprescindible** | Política de ubicación configurable, con estados de incertidumbre y alternativa; historial personal, folio confirmado, incidencia/omisión, aclaración, ajuste independiente, conformidad/desacuerdo por versión; reportes básicos diario/semanal, exportación CSV/documento imprimible y manifiesto; consulta/exportación de salida. |
| **Imprescindible** | Aviso laboral y recepción, responsables/canal de privacidad, política de conservación aprobada; respaldo/restauración ensayados, monitoreo mínimo y contingencia; pruebas de aislamiento, concurrencia, tiempo y dispositivos; revisión normativa. |
| **Recomendable** | QR dinámico con terminal revocable y polling; aprobación separada para ajustes sensibles; gestión visible de varias credenciales; cierre de periodo; manifiesto anclado fuera del permiso de modificación del libro; onboarding guiado y carga inicial revisable. Si la amenaza de copiar QR fijo no es aceptable, QR dinámico pasa a imprescindible o se elige terminal supervisada. |
| **Opcional** | Alertas, comparación de horarios avanzada, calendario laboral más amplio, personalización visual de placas, modo remoto ampliado y exportaciones adicionales. No son condición para comprobar el núcleo. |
| **Excluido** | Nómina, ERP/RH integral, biometría facial/huellas centralizadas, fingerprinting invasivo, rastreo continuo, apps nativas, operación offline automática con garantías no diseñadas, WebSockets/Redis/PostGIS por defecto, marketplace/logística de hardware y motor general de cualquier régimen laboral. |

Un empleado sin smartphone debe poder registrar mediante alternativa operativa desde el primer día. «Captura asistida» significa un proceso identificado, motivado y revisable; no permiso para crear marcas silenciosamente a nombre de cualquier trabajador. Si se limita el MVP a ciertos turnos/regímenes, impedir presentar cálculos de los no soportados como definitivos: conservar eventos y remitir a revisión.

Criterios de aceptación del piloto:

- Ninguna operación/descarga permite acceso entre organizaciones o a otro empleado por cambiar IDs; roles comerciales y generales sin concesión laboral quedan excluidos.
- Un GET, preview o recarga no crea marcaje. Un reintento concurrente produce un único resultado, y una clave repetida con payload distinto se rechaza.
- Token revocado, relación terminada y terminal revocada no registran eventos nuevos. Una carrera de renovación no restaura credenciales revocadas.
- El trabajador recibe folio sólo tras commit; caída/respuesta perdida se resuelve con misma clave; falla de GPS/red tiene alternativa documentada.
- Corrección no modifica original; manifiesto identifica todas las versiones; desacuerdo queda persistido sin convertirse en ausencia o aprobación tácita.
- Cálculos de medianoche, descansos, límites/semanas y cambios de vigencia coinciden con casos revisados, conservando tiempo excedente.
- Restauración independiente recupera una muestra completa de evento, ajuste y manifestación; privilegios normales no permiten editar/borrar originales.
- Se miden éxito/latencia y colas en pico representativo; criterios de servicio se acuerdan con datos, sin fijar una capacidad no ensayada.
- Cliente y responsables aprueban procedimiento de identidad, privacidad, contingencia, conservación y salida; aceptación normativa pendiente se resuelve antes de prometer cumplimiento.

## L. Roadmap preliminar

Sin fechas ni porcentajes de avance: complejidad relativa baja/media/alta frente a los otros pasos, no estimación de esfuerzo cerrada. Cada fase requiere autorización de implementación; este informe no la concede.

| Fase | Objetivo y alcance | Dependencias / componentes afectados | Riesgos / complejidad | Pruebas requeridas | Aceptación y condición de cierre |
|---|---|---|---|---|---|
| 0. Decisiones y base verificable | Cerrar entidad patronal, actores, modalidades piloto, base jurídica, retención, esquema comercial y evidencia. Normalizar plan de pruebas y mapa de permisos. | Revisión de M, matriz I; infraestructura y Proyecto Base sólo si se reabre alternativa. | Promesas legales prematuras, capacidad no medida / media. | Revisión de casos laborales, threat model y walkthrough de contingencia/salida. | Documento de decisiones aprobado; lineamientos verificados o alcance jurídicamente delimitado; sin ambigüedad sobre datos reales y responsables. |
| 1. Frontera laboral y datos mínimos | Nuevo dominio, permisos opt-in, tenant estricto, entidades patronales/empleados/relaciones/asignaciones y snapshots. Rol DB mínimo y estrategia append-only. | Núcleo tenancy, membresías, PostgreSQL; futuras migraciones aditivas revisadas. | Acceso horizontal o elevación indirecta / alta. | Policies, IDOR, FK compuestas, roles comerciales/superadmin, consultas desde jobs y SQL del dominio. | Dos tenants aislados; personal sin `User`; baja/recontratación conserva historia; diseño y permisos de DB revisados. |
| 2. Identidad y captura vertical | Vinculación, credenciales laborales, punto fijo, POST y evento original, idempotencia, geopolítica y recibo. | Fase 1; QR; extracción mínima de cookies sólo si aporta valor. | Copia de tokens, carreras, GPS, lock amplio / alta. | Emisión/retry/rotación/revocación, CSRF, GET, NAT, duplicados y pérdida de respuesta; regresión de fidelización. | Captura end-to-end reproducible; evento no editable por rol normal; no necesita activar fidelización. |
| 3. Alternativa inclusiva y terminal | Terminal compartida y modo asistido; QR dinámico si riesgo lo exige; polling y revocación, ubicación independiente. | Fase 2 y decisión hardware/modalidad; ningún lector adquirido sin necesidad. | PIN, abuso, relay y compatibilidad / media-alta. | Mismo QR para varios empleados, doble uso individual, token vencido, terminal movida/revocada, PIN inválido y limpieza de estado. | Personal sin teléfono puede operar; terminal no accede a panel ni historias; indisponibilidad visible y contingencia ensayada. |
| 4. Jornadas y correcciones | Motor de reglas con vigencia, diarios/semanales, incidencias, ajustes y manifestaciones; historial personal. | Casos jurídicos aprobados, eventos/asignaciones. | Clasificación errónea y reescritura histórica / alta. | Casos deterministas de medianoche, zona, descansos, omisiones, recontratación, cambios de reglas, desacuerdo, cierre/reapertura. | Trazabilidad de cada total a entradas/versión; tiempo no autorizado no desaparece; originales permanecen iguales. |
| 5. Contratación, salida y evidencia | Solución independiente, límites y onboarding, trial, reportes/exportación privada, retención y observabilidad. | `CommercialCapabilities`, `ContractedModules`, límites, snapshots, Blade; Billing vía interfaces existentes. | Regresión comercial y encierro de datos / alta. | Asistencia sola y combinaciones, reducción de cuota, suspensión/cancelación, exports de tenant ajeno, fórmula CSV, trabajos grandes. | Se conserva comercio anterior; precios/contratos existentes intactos; exportación recuperable tras terminación según procedimiento aprobado. |
| 6. Piloto controlado | Habilitar empresas acordadas, medir uso/picos, soporte y recuperación; validar UX y cierre de periodo. | Fases imprescindibles K, autorizaciones específicas de datos y despliegue; guía operativa vigente. | Disponibilidad, configuración efectiva y errores de proceso / alta. | Carga 100/1,000 y escalamiento representativo según piloto; restauración, privilegios efectivos, seguridad, navegación móvil y accesibilidad. | Incidencias críticas cerradas, evidencia de mediciones/restauración y aceptación del cliente; decisión explícita sobre ampliación. |
| 7. Expansión basada en evidencia | Varias entidades, modalidades remotas/campo, reglas adicionales, passkeys o escala mayor si se justifican. | Resultados de piloto, normas y demanda comprobada. | Complejidad excesiva/tecnología innecesaria / variable. | Carga de 10,000 si ese mercado se pretende, regresiones, privacidad y escenarios adicionales. | Cada capacidad tiene criterio específico y operación sostenible; nueva tecnología sólo tras demostrar necesidad. |

Las fases pueden iterarse sin liberar a clientes incompletos. El flag técnico debe impedir activación accidental en organizaciones ajenas al piloto y permitir deshabilitar nuevas capturas preservando lectura, ajustes autorizados y recuperación. El contrato comercial no sustituye la autorización del piloto. No migrar datos de consumidores al dominio laboral.

Regresión mínima futura: `SaasIsolationTest`, `SaasMembersTest`, `ContractedModulesTest`, pruebas de comercio/trials/suscripciones, `LegalPrivacyTest`, `OrganizationPrivacyUxTest`, Smart Links y QR, Agenda y sus carreras, las seis suites PostgreSQL de fidelización, sus pruebas JS y pruebas de menús cuando se toquen layout/colas/recursos. Las suites PostgreSQL experimentales deben ejecutarse sólo después de normalizar y verificar el destino y permisos; no cambiar `.env` de trabajo para forzar su ejecución. Una suite SQLite en memoria no demuestra bloqueo/concurrencia PostgreSQL.

Para despliegues futuros, seguir `AGENTS.md` y consultar `C:\xampp\htdocs\acerca\xtras\Despliegue.md` antes de preparar/publicar. El propietario realiza Git y Plesk; DEMO y PRODUCCIÓN requieren autorizaciones separadas. Migraciones, permisos DB, autenticación o Billing son operaciones a revisar y autorizar específicamente. La regla del marcador visual se aplicará cuando haya código/recursos aprobados; esta auditoría documental no lo modifica.

## M. Decisiones pendientes antes de implementar

1. **Arquitectura y propiedad:** aprobar subsistema laboral en Acerca; grado de aislamiento DB, rol runtime y RLS; autoridad que concede permisos laborales y acceso excepcional de plataforma.
2. **Empleador y alcance:** una o varias entidades/RFC por tenant, relaciones simultáneas, traslados/recontrataciones y centros compartidos. Identificar regímenes y casos concretos del piloto.
3. **Modalidades:** QR fijo/dinámico/terminal compartida, tolerancia al relay, proceso supervisado de contingencia y alternativa sin teléfono. Definir si QR dinámico pasa a imprescindible.
4. **Identidad:** quién valida el alta/recuperación, medios admitidos, número de navegadores, vida de credenciales, baja y acceso posterior. PIN/passkey y recuperación según riesgo, sin biometría por defecto.
5. **Captura:** tipos de evento, horario del servidor, TTL/idempotencia, secuencias permitidas, tratamiento de duplicados/incertidumbre y ventana de reintento. Hora de recepción y procesamiento separadas.
6. **Ubicación:** políticas por relación/centro, precisión y antigüedad aceptables, límites de distancia y tres validaciones; alternativas e información que se conserva. No seguimiento continuo.
7. **Cálculo y reconocimiento:** inicio de semana/fecha laboral, descansos, medianoche, horarios variables, excepciones, extraordinarias y versionado; responsable jurídico de reglas y casos de referencia.
8. **Acuerdo y ajustes:** objeto/periodicidad de manifestación, autenticación suficiente, tratamiento del silencio, desacuerdo, separación de funciones y cierres/reapertura.
9. **Privacidad:** responsable/encargado, aviso laboral/patronal, base por finalidad, proveedores, atención ARCO sin cuenta, datos mínimos, conservación/bloqueo por categoría y salida de cliente.
10. **Comercio:** solución/planes y métricas, prueba, hardware, contrato único combinado o productos con ciclos independientes, suspensión operativa y financiación de conservación/exportación posterior.
11. **Operación:** capacidad piloto, objetivos de servicio medibles, NTP, límites FPM/DB, aislamiento de colas, alertas, backups/restauración, RPO/RTO y procedimiento de incidentes.
12. **Normativa:** completar verificación STPS y revisión legal antes de requisitos definitivos; definir lenguaje comercial permitido y evitar certificaciones no obtenidas.
13. **Calidad:** destino seguro y unificado de tests, regresión de cookies y módulo comercial, casos de concurrencia y alcance de validación visual/accesibilidad con dispositivos reales.

Estas son decisiones a discutir tras entregar la auditoría; **no se solicita ni presupone autorización para ejecutarlas en esta actividad**.

## N. Recomendación final y cierre de verificación

Acerca ofrece ventajas concretas frente a empezar sin plataforma: tenants y membresías reales, guards y políticas, snapshots comerciales, QR genérico, documentos versionados, interfaces coherentes, pruebas de aislamiento y protocolos de credenciales/idempotencia de fidelización. La mayor reutilización segura está en esos mecanismos y en su aprendizaje de concurrencia, no en las tablas de consumidores, tarjetas o visitas.

La base aún no ofrece un expediente laboral íntegro, permisos por función laboral, entidades patronales, reglas de jornada, geopolíticas, terminales, acuerdos ni salida documental garantizada. La autenticación de navegador y las FK actuales son útiles, pero suplantación física, prueba jurídica y disponibilidad bajo carga siguen requiriendo controles propios.

Se recomienda aprobar **el diseño de un subsistema laboral aislado en el monolito** y su piloto condicionado, sin dar por aprobado despliegue o cumplimiento jurídico. El primer trabajo de implementación, después de autorización expresa y de cerrar la fase 0, debe ser la frontera de tenant/permisos y el modelo mínimo de empleado–relación–entidad patronal, con pruebas negativas entre dos organizaciones y diseño append-only. A continuación, una captura vertical por POST que produzca un único evento verificable. No empezar adaptando la tabla de visitas ni haciendo un refactor general de fidelización.

### N.1 Elementos no verificados

- Estado efectivo de efra.biz/acerca.mx, commit publicado, rol DB remoto, extensiones, PHP-FPM, procesos/cron, TLS/proxies, backups o capacidad del servidor. La auditoría no se conectó a esos entornos.
- Ejecución actual de las suites, resultado verde del commit, cobertura porcentual, pruebas de penetración, benchmark y recuperación de infraestructura.
- UI renderizada en navegador real, cámaras/NFC/lectores, Android/iOS, precisión en instalaciones industriales o accesibilidad completa.
- Coincidencia de todas las columnas/restricciones locales con cada migración; sólo se consultaron los metadatos e índices expresamente indicados.
- Repositorio de Proyecto Base, integraciones externas de nómina/RH y requisitos contractuales específicos de una empresa piloto.
- Publicación definitiva/localización exhaustiva de lineamientos STPS; aplicabilidad a cada régimen y valoración probatoria del futuro mecanismo de acuerdo.

### N.2 Comprobaciones realizadas y trazabilidad

Se verificaron rama/commit y estado inicial con Git; se inventariaron rutas, modelos, servicios, migraciones, vistas, assets, documentos y pruebas. Se examinaron con detalle los protocolos de fidelización y sus invariantes, el middleware de tenant, las políticas y los controles comerciales/legales. Las búsquedas negativas de geolocalización, WebAuthn, asistencia y RLS se contrastaron con modelos/migraciones y, donde correspondía, metadatos locales. Los archivos de terceros no se trataron como funcionalidades de la aplicación.

La consulta local abrió únicamente el destino loopback `acerca_dev`, con guardas de conexión, transacción `READ ONLY` y cierre mediante rollback. Consultó versión, zona/aislamiento, extensiones, privilegios booleanos, número de tablas, migraciones e índices; no leyó expedientes personales ni cambió registros. El código y las configuraciones no se modificaron. Las credenciales se usaron sólo internamente para esa conexión, sin reproducirse en herramientas, informe o conversación.

Las pruebas están inventariadas; se inspeccionaron aserciones representativas de aislamiento, cookies, revocación, concurrencia y reintentos. No se afirma revisión línea por línea de todas las pruebas ni ejecución satisfactoria. La evidencia de restricciones locales no sustituye una prueba de carrera.

Al cierre se comprobaron referencias de archivos citados, se revisó el diff y se confirmó mediante Git que no cambió ningún archivo versionado ni el índice. El único archivo nuevo no ignorado de esta actividad es **`docs/AUDITORIA_INTEGRACION_CONTROL_ASISTENCIA.md`**. El archivo `bootstrap/cache/config.php`, citado como inexistente en el entorno local, es una ausencia verificada, no una referencia rota a implementación.

El marcador `config/acerca.php` quedó intacto por tratarse de documentación. No se ejecutaron tests, migraciones, instalaciones, seeders, cambios de configuración, acciones Git de escritura ni despliegues. La actividad concluye con este informe; **la implementación queda detenida hasta autorización expresa**.


