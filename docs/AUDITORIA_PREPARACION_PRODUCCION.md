# Preparación de producción — cierre del 28 de noviembre de 2026

**Resultado: preparación parcial, sin certificación de disponibilidad comercial integral.** Se completaron las inspecciones autorizadas, la comparación del catálogo, las pruebas simuladas y la corrección visual local. El ensayo PostgreSQL 18.7 y las conmutaciones de DEMO y producción concluyeron; respaldo diario productivo 18 activo y restaurado desde Drive, aislamiento de credenciales corregido y prueba Telegram recibida. Pendientes observación de ejecuciones programadas/capacidad, PoC atómica y protocolo extremo a extremo de pago. [Cierre productivo](operacion/PG18_CONMUTACION_PRODUCCION.md).

Se reutilizaron [DA-01A](asistencia/DA01A_IMPLEMENTACION.md), [DA-01B](asistencia/DA01B_IMPLEMENTACION.md), [5.02](asistencia/502_IMPLEMENTACION.md) y el [inventario de reset](PLAN_RESET_TRES_ENTORNOS.md). La revisión nueva se acotó a infraestructura efectiva, respaldos, catálogo, configuración de pago y brechas operativas. No fue una nueva auditoría completa de código o de todos los datos.

## Prioridades que condicionan la salida

| Prioridad | Hallazgo comprobado | Cierre necesario |
|---|---|---|
| Infraestructura | DEMO y producción en 18.7/5434; credenciales separadas y ACL/HBA comprobadas; total pausas productivas 24,191 s; laboratorio detenido y clinic conservado | Observar capacidad bajo límites 12+12+2 frente a 30 conexiones; reinicio del VPS y retirada de 14/clinic sólo con autorización posterior |
| Alta de recuperación | Primer servicio productivo 18 cifrado y restaurado desde Drive; único timer 18 activo, antiguo deshabilitado/bloqueado. Prueba Telegram recibida; 302 del intermediario no acredita aceptación API | Observar primera ejecución 29-11 03:00 local, revisar retención tras 14 días válidos y supervisión externa de ausencia; sin PITR ni RTO integral probado. Fallo histórico del 27 no se reinterpreta como resuelto |
| Alta de cobro | Configuración y cuenta del proveedor verificadas; no se ejecutó contratación E2E en esta intervención | Completar sandbox; aprobar y realizar una compra real por el propietario; demostrar cobertura e idempotencia |
| Alta de publicación | El rename de enlace es viable como diseño, pero FPM/OPcache y configuración Plesk no están ensayados | PoC DEMO sin migraciones, rollback A/B y medición; nunca experimentar primero en acerca.mx |
| Alta para Checador | A/B/5.02 pasaron 18.7 en Linux aislado; 14 migraciones nuevas sólo en base sintética, no comerciales | Revisión de migraciones, publicación y habilitación por organización con autorización propia |
| Operativa | Preflight posterior identificó una entrada schedule:run en efrabiz; producción conserva tres entradas cron y dos workers con flock | Crontabs exactos restaurados y colas inertes comprobadas; conservar ausencia de duplicados al preparar publicaciones futuras |
| Operativa | failed_jobs: 9 DEMO, 1 producción, sin jobs en cola en la instantánea | Clasificar los fallos históricos con acceso mínimo; no reintentar masivamente ni borrarlos |
| Comercial | Local 12 activos, DEMO 15/20, producción 16/16; diferencias de capacidades y precio | Consolidar tras investigación de mercado; Checador y sus precios siguen pendientes |

El estado de una cola vacía no certifica procesamiento continuo ni que sus fallos anteriores estén resueltos. La buena ejecución del respaldo del 28 tampoco explica el fallo del 27. No se ocultaron esos pendientes mediante limpiezas.

## Soluciones: cuatro niveles de evidencia

«Implementada» se refiere a código/rutas y tablas; «pruebas» diferencia suites existentes de ejecución nueva; «comercial» describe catálogo y cobertura posible, no una venta autorizada; «operativa» exige aceptación en el entorno real. Los ocho slugs de soluciones están activos en los tres catálogos, con inclusiones distintas por plan.

| Solución | Implementación y pruebas disponibles | Comercial efectiva | Preparación operativa |
|---|---|---|---|
| Reseñas NFC | Smart Links/redirecciones; SmartLinkRedirectTest y StatisticsTest existentes | reviews, incluida en planes compuestos/trial | Pendiente recorrido con soporte NFC físico, URL pública y cuenta autorizada; no revalidado ahora |
| Smart Links | Redirección/estadísticas y aislamiento en código; suites existentes | smart-links activo, cobertura por plan | Pendiente smoke de enlaces/analítica y vigencia real |
| Micrositio | MicrositeTest y BrandingTest existentes | microsite activo; Micrositio Plus sólo producción | Pendiente dominio/rutas, logo/uploads y capacidad de plan desde cliente real |
| Menú digital | Catálogo, experiencia, media/PDF y borrado; suites existentes | Tres planes Menú activos | Pendiente aceptación de PDF/derivados, archivos y proceso operativo; inventario de producción sin menú activo no demuestra fallo |
| Agenda | Reservas, disponibilidad, capacidades, cancelaciones; 12 suites disponibles | Tres niveles activos; límites locales distintos | Pendiente correo SMTP real, notificaciones, concurrencia/horario y recorrido público en VPS |
| Leads | LeadTest y ProductLeadTest existentes | leads activo, incluido en paquetes | Pendiente recepción/notificación y privacidad de formulario público |
| Fidelización | Ocho suites de fundamento, gestión y operación existentes | Tres planes activos; datos históricos presentes en producción | Pendiente aceptación móvil/dispositivos y compra completa; no modificar historial existente |
| Fichas de producto | ProductLead/Readiness/CatalogInitialization/Commercial existentes | Tres planes Fichas en DEMO/producción, ausentes local | Checklist ProductReadiness reejecutado; pendiente recorrido público y límites del contrato real |
| Tarjetas de venta | Código y datos seller_cards, 24 registros en producción | Soporte comercial transversal; no novena solución de catálogo | No identificar tarjetas como clientes ni borrar sus referencias; validación física/publicación pendiente |
| Checador Acerca A/B/5.02 | Cierre técnico local aceptado; suites SQLite/PG anteriores y UI actual | No hay paquete/precio final aprobado; gates locales conservados | No publicado, sin marcajes, centros, puntos, Web Push o PWA; piloto CPQ pendiente |

La presencia de un archivo de test no significa que se haya reejecutado hoy. No se certificaron como producción todos los módulos a partir de la regresión de checkout.

## Onboarding, Billing, privacidad y aislamiento

Se reejecutaron flujos de alta/checklist y trial con fixtures, junto con checkout, conciliación, bloqueo por organización, privacidad y aislamiento. Los tests usan SQLite en memoria y proveedores falsos. Confirman el comportamiento local de esas rutas; queda la aceptación integral de esos flujos en navegador y la entrega SMTP/activación real. Esas pruebas no enviaron correos ni notificaciones a personas. La conmutación posterior comprobó login/navegación con la cuenta ficticia autorizada y envió la prueba Telegram expresamente aprobada, cuya recepción confirmó el propietario; no equivale a validar onboarding ni pagos reales.

Producción tiene documentos globales publicados de privacidad, términos, pagos, cancelación y cookies; también documentos organizacionales. El inventario registró **cero legal_acceptances** en ambos remotos. Esto exige comprobar cuándo el flujo debe capturar aceptación y la trazabilidad del próximo onboarding; no permite concluir automáticamente un incumplimiento legal ni inventar aceptaciones históricas. La revisión jurídica del contenido/plazos no formó parte de esta intervención.

El código de aislamiento fue probado con organizaciones ficticias. Las lecturas remotas verificaron base/rol correctos y se limitaron a catálogos, estados y conteos, sin solicitar contenidos personales. La revocación laboral y la membresía administrativa conservan sus reglas anteriores; la corrección visual no las modificó.

En producción existe un pago histórico del proveedor por 10 MXN. Debe conservarse con su trazabilidad; no demuestra por sí solo una contratación completa con extensión correcta de vigencia. Hay trials vencidos en los registros históricos: la evaluación de acceso se hace por estado/cobertura y contrato vigente, no sólo por el literal `status`. No se suspendieron cuentas ni se identificó por inferencia al cliente anterior.

## Pruebas ejecutadas en esta intervención

| Alcance | Resultado | Evidencia |
|---|---|---|
| Vistas laborales/identidad, navegación y profile menu | 20 pruebas / 442 aserciones, OK | [visual-pruebas.txt — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md) |
| Checkout, webhook, conciliación, trial, bloqueo, privacidad, aislamiento | 192 / 1.394, OK | [produccion-simulaciones.txt — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md) |
| Alta inicial y checklist de producto, brecha adicional | 13 / 119, OK | [onboarding-pruebas.txt — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md) |
| Navegador estático, 7 páginas × 3 anchos | 21 combinaciones sin overflow, teclado/modos correctos; 27 PNG | [validacion-visual.json — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md) |

Total PHPUnit de la intervención inicial: **225 pruebas, 1.955 aserciones**, PHP local 8.2.12. El ensayo posterior sí reejecutó PostgreSQL 18.7/Linux con PHP 8.2.36: **375 pruebas y 4.065 aserciones**, más guardas de aislamiento y respaldo; ver el informe vinculado para suites y correcciones del harness. Son ejecuciones distintas; no se suman como pruebas únicas.

Comandos locales reproducibles, desde la raíz y con phpunit.xml que fuerza SQLite `:memory:`:

```powershell
php vendor/phpunit/phpunit/phpunit --do-not-cache-result --colors=never --filter '(LaborViewsTest|EmployeeIdentityViewsTest|AdminNavigationTest|ProfileMenuTest)::'
php vendor/phpunit/phpunit/phpunit --do-not-cache-result --colors=never --filter '(CheckoutGatewayTest|CheckoutOperationTest|CheckoutOrderWebhookTest|CheckoutReconciliationTest|CheckoutOrchestrationTest|PendingCheckoutReconciliationTest|ClientTrialOnboardingTest|OrganizationCheckoutBlockTest|LegalPrivacyTest|PrivacyClosureTest|SaasIsolationTest)::'
php vendor/phpunit/phpunit/phpunit --do-not-cache-result --colors=never --filter '(ClientOnboardingTest|ProductReadinessTest)::'
```

## Entregables y siguiente paso

1. [Infraestructura verificada](operacion/INFRAESTRUCTURA.md): SSH, sudo, dominio/usuario/ruta/base y procesos.
2. [PostgreSQL](operacion/MIGRACION_POSTGRESQL.md): ensayo y conmutaciones DEMO/producción ejecutados; respaldo diario productivo 18 activo y restaurado; retirada de 14 pendiente de autorización independiente.
3. [PoC de despliegue atómico DEMO](operacion/DESPLIEGUE_ATOMICO.md): estructura, permisos, caches, persistencia, procesos y reversión.
4. [Respaldos/recuperación](operacion/RESPALDOS_RECUPERACION.md): estado real y adaptación de herramientas/guardas a 18.
5. [Mercado Pago](operacion/PRUEBAS_MERCADO_PAGO.md): identidad, simulaciones, sandbox y compra real propuesta de 99 MXN, aún no autorizada.
6. [Catálogo comparado](AUDITORIA_CATALOGO_COMERCIAL.md): precios, asociaciones y capacidades de los tres entornos.
7. [Corrección visual 5.02](asistencia/502_CORRECCION_VISUAL.md): implementación local y capturas nuevas; marker #2563EB 🧭 no publicado.

El siguiente paso recomendado es observar el primer respaldo programado 18 del 29-11 a las 03:00 local y revisar su nuevo recibo/objeto. La conmutación productiva ya cerró; la PoC de publicación atómica sigue siendo un paquete propio sin ejecutar. La consolidación comercial espera investigación y aprobación; el piloto CPQ no es una cuenta de prueba de cobro.

El reset de 36 filas sigue separado y sin ejecución; el propietario aclaró que actualmente no hay clientes activos, sin autorizar borrar históricos ni configuraciones. La instalación 18 y las migraciones exclusivamente sintéticas están documentadas. Las conmutaciones posteriores cambiaron únicamente DB_PORT y, por autorización adicional, DB_PASSWORD productivo en .env/configuración. No hubo migraciones comerciales, cambios de document root/symlinks, pagos, commits, push o despliegues. AGENTS.md permanece intacto; sólo se actualizará el procedimiento permanente cuando la nueva publicación haya sido validada.
