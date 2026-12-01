# AT-NOT-01 — Fundamentos locales de avisos Web Push

29/11/2026 · **Implementado localmente con transporte simulado. No envía Push reales.** D-044 y RF-NOT-001/002/004; RF-NOT-003 (WhatsApp) permanece futuro. La autorización actual permite fundamentos y migraciones desechables, no dependencias ni envíos. El [diseño anterior](AT_NOT_01_ANTECEDENTE_DISENO.md) se conserva como antecedente; su prompt de preflight quedó sustituido por esta autorización posterior.

## Implementado y límites

| Capacidad | Estado actual |
|---|---|
| Preferencias voluntarias por organización/tipo; alta y baja de dispositivo | Real en laboratorio; alta sólo de suscripción de ensayo `.invalid` |
| Identidad, aislamiento, cifrado, vencimiento, generación/revocación y cambio de titular | Backend real, cubierto por pruebas |
| Eventos lógicos, deduplicación, cola cifrada y worker | Reutiliza infraestructura real existente; probado con cola `database` |
| Bandeja dentro de Acerca | Reutiliza `notifications`; sólo avisos propios vigentes y preferencia habilitada |
| Envío | Exclusivamente `SimulatedTransport`; resultado `simulated`, jamás entrega confirmada |
| Permiso navegador, PushManager.subscribe, VAPID, cifrado de transporte, showNotification | **No implementados ni ejecutados**; requieren biblioteca y autorización posterior |
| Manifest/alcance/actualización | Shell acotado, manifest mínimo, detección efectiva de APIs; instalación física pendiente |
| Correo laboral/WhatsApp/comercial/infraestructura | No añadidos ni modificados por este adaptador |

La nueva bandera `WEB_PUSH_ENABLED` es **false por defecto**. El transporte está fijado a `simulated`; la suscripción sólo se acepta en `local/testing`. También siguen apagadas las funciones laborales locales anteriores. Habilitar una bandera en otro entorno no constituye un permiso de publicación ni vuelve real el transporte.

## Reutilización de infraestructura

Se inspeccionaron `NotificationDispatcher`, `FoundationNotification`, cola `notifications`, cifrado `ShouldBeEncrypted`, reintentos, middleware sin contexto organizacional y tabla `notifications`. El adaptador laboral `NoticeBus` usa `afterCommit` y `ScopedPushNotice`/`ScopedPushChannel`; no crea otra cola general, servicio remoto o worker. Exige una conexión durable y excluye `billing_database`. Las notificaciones comerciales, correo, alertas internas y Telegram mantienen sus contratos.

El colector `notifications:web-push-review` sólo actúa con bandera activa. Su tarea programada usa el scheduler existente cada minuto y `withoutOverlapping`; no se instaló ni modificó cron remoto. Escanea preferencias activas y como máximo 100 candidatos recientes por fuente/organización. Este límite de ensayo requiere paginación/cursor y carga medida antes de organizaciones grandes. La bandeja muestra hasta 50 avisos vigentes.

Los eventos y preferencias incluyen categoría; sólo el adaptador `labor` está habilitado. Otras categorías requerirán sus propios motivos, permisos y autorización. Nadie recibe facultades laborales por suscribirse, por administrar Billing o por operar una terminal.

## Modelo y migración

Una migración aditiva **000030**, contrato local **90→91**, cuatro tablas:

| Tabla | Responsabilidad |
|---|---|
| `push_subscriptions` | Organización, titular, hash de dispositivo y destino, endpoint/claves cifrados con Crypt, versión de credencial, generación, caducidad y revocación |
| `push_preferences` | Categoría/tipo por titular y organización; habilitación expresa; anticipación de 1–120 min |
| `push_notices` | UUID lógico, ámbito, tipo, sujeto, clave única de deduplicación, creación y vencimiento |
| `push_deliveries` | Destino y generación capturados al encolar; FK compuestas de ámbito; estado e intentos |

Vigencia predeterminada de suscripción 30 días, configurable entre 1 y 30. Aviso lógico expira a las 12 h y siempre revalida su motivo. No se purgan originales ni respaldos. El `down` rechaza desmontar evidencia; una recuperación futura requerirá contrato hacia adelante. La migración se probó sólo en SQLite memoria y PG desechable. No se preparó paquete/publicación ni se reutilizan contratos antiguos.

## Identidad y seguridad

Cookie independiente de dispositivo, HttpOnly, SameSite Lax, Secure sobre HTTPS y cifrada por Laravel; no es la credencial laboral ni concede acceso. Las rutas exigen sesión autenticada, protección de origen/CSRF y acceso laboral vigente a la organización. Se cifran endpoint y claves en reposo; los listados nunca los devuelven. No se registran en logs ni evidencia.

La versión de credencial, titular, organización, generación y vencimiento se verifican antes del transporte. Logout revoca ese dispositivo; login con otra cuenta revoca al titular anterior; otros dispositivos/accesos legítimos permanecen. Reinscribir un destino aumenta su generación, así que un aviso anterior no se envía a la nueva generación. Desactivar preferencia, revocar acceso o resolver el motivo evita avisos pendientes. No borra IndexedDB ni marcajes.

Sólo se admiten endpoints de ensayo HTTPS del host exacto `push.acerca.invalid`, sin usuario/puerto/fragmento y con estructura/tamaños acotados. **Esto no es una validación de proveedores reales.** Antes de habilitar transporte real hay que cerrar allowlist/egress/SSRF, DNS, no redirecciones, prueba de posesión del endpoint y validación del alta con proveedor real. El alta serializa el hash de endpoint globalmente mediante bloqueo transaccional en PG (SQLite serializa la escritura); una carrera entre dos titulares deja sólo un dueño. El contrato actual aísla las entregas por FK y usuario/organización; no debe extrapolarse como certificación de alta real.

## Motivos y deduplicación

| Tipo | Revalidación |
|---|---|
| Comprobar pendientes | Preparación propia vigente, al menos una hora desde emisión; no calcula una cantidad local |
| Preparación próxima a vencer | Ventana configurada, autorización actual, sin finalización declarada |
| Descanso próximo a agotarse/agotado | Descanso real sigue abierto, contexto/bolsa determinables, umbral vigente |
| Jornada incompleta | Jornada abierta y fin previsto superado; no fabrica salida |
| Vinculación autorizada | Solicitud propia aprobada y no vencida/consumida |
| Incidencia nueva/resuelta | Acceso vigente al caso y existencia actual de decisión |
| Declaraciones por revisar | Declaración recibida pendiente, acceso completo y facultad independiente de propuesta |

Un aviso por tipo/contexto lógico; los de descanso distinguen la entrada y el descanso actuales. La finalización expresa de recordatorios se registra en la auditoría existente sin declarar que no hay datos locales ni cerrar la jornada. Los recordatorios de una preparación no se repiten indefinidamente. La recepción de un lote no demuestra que todos los teléfonos terminaron, por lo que no suprime automáticamente otros recordatorios sin evidencia.

La entrega simula aceptación o error. Reintentos transitorios acotados a tres; destino desaparecido se revoca. Workers concurrentes serializan por aviso, sin duplicar fallback ni intento ya terminado. Los textos son genéricos: «Acerca · Tienes un aviso / Abre Acerca para revisar tus avisos disponibles». No contienen nombres, horas, coordenadas o contadores locales. Apertura verifica identidad/motivo y deriva rutas conocidas; no acepta una URL arbitraria ni registra lectura o marcaje.

Antes de un proveedor real deberá diseñarse el estado de resultado desconocido y la deduplicación observable del navegador: una transacción local no garantiza envío externo exactamente una vez. El transporte simulado actual se ejecuta dentro del bloqueo; no debe reemplazarse por una petición de red lenta sin preparar timeout/claim/reintento fuera de ese bloqueo.

## Rutas y uso local

Interfaz: `/laboral-offline/preferences.html#<organización>` desde captura. API autenticada: `/laboral/{org}/avisos/preferencias` (GET/POST), `suscribir`, `{subscription}/revocar`, `revisar`, `finalizar-recordatorios` y `{notice}` (GET apertura). El colector y el worker hacen disponible el fallback. El botón de ensayo genera datos aleatorios ficticios `.invalid`; no llama a PushManager ni pide permiso al navegador.

Ver [manual ilustrado](manual/CONCILIACION_AVISOS.md). La denegación de permiso no cambia captura, sincronización ni recuperación. En el navegador se muestran capacidades y permiso actual; no se insiste ni solicita al cargar.

## Transporte recomendado, sin instalar

Recomiendo evaluar **`minishlink/web-push` 11.0.0**, MIT, PHP ≥8.2 y extensiones curl/json/mbstring/openssl. Requiere `php-http/discovery`, `php-http/httplug`, interfaces PSR HTTP/log, `spomky-labs/base64url`, `symfony/polyfill-php83` y `web-token/jwt-library`. Fuente exacta: [composer del tag](https://raw.githubusercontent.com/web-push-libs/web-push-php/v11.0.0/composer.json). No se generaron claves ni criptografía de transporte propia.

El [historial oficial](https://github.com/web-push-libs/web-push-php/releases) acredita mantenimiento y muestra v11 con cliente PSR-18; puede reutilizar Guzzle. El lock local ya incluye Guzzle 7.15.5, PSR client 1.0.3, factory 1.1.0, message 2.0, log 3.0.2 y polyfill PHP83 v1.41.0; faltan discovery/httplug/base64url/jwt-library y la biblioteca. PHP local 8.2.12 dispone de las extensiones obligatorias y bcmath. Compatibilidad de resolución de Composer y análisis de dependencias transitivas quedan pendientes; no se ejecutó install/update ni se modificó composer.lock. No se necesita transporte concurrente adicional en este fundamento.

Infraestructura posterior: HTTPS/origen y CSP comprobados, VAPID por entorno con clave privada fuera de Git y custodia/rotación/recuperación aprobadas, salida HTTPS limitada a proveedores, CA/DNS fiables, cola `notifications` supervisada, timeout/backoff/TTL y observabilidad sin secretos. Verificar PHP/extensiones del destino únicamente cuando se autorice preflight remoto. No se asume esa compatibilidad del VPS por las pruebas locales.

## PWA y dispositivos

Se reutiliza un único SW para `/laboral-offline/`, con allowlist de recursos públicos, manifest y actualización voluntaria. No intercepta autenticación, administración ni pagos. No hay `push`/`notificationclick` activos ni permiso automático. El manifest mínimo no certifica instalación: iconos, contexto de entrada sin hash y flujo desde la aplicación instalada deben completarse con ensayo físico antes de ofrecerlo como PWA terminada.

En iOS/iPadOS compatible, Web Push requiere aplicación web añadida a pantalla de inicio y solicitud por gesto del usuario; [WebKit](https://webkit.org/blog/13878/web-push-for-web-apps-on-ios-and-ipados/) documenta soporte desde 16.4. Android y otros navegadores deben comprobar APIs, permiso, proveedor y restricciones reales. [Apple](https://developer.apple.com/documentation/usernotifications/sending-web-push-notifications-in-web-apps-and-browsers) describe el flujo estándar. No se promete segundo plano universal, ejecución con app cerrada ni almacenamiento compartido entre navegador normal e instalado.

## Pruebas y pendientes de autorización

La regresión laboral/comercial/notificaciones corre sin transportes reales: 237 pruebas en SQLite y 237 en PG18.6, con ensayos complementarios del worker durable cifrado, razones, preferencias, concurrencia y migración 90→91. Consulte `evidencias/off02-not01-local-20261129/` y el resumen final de integridad. El navegador documenta 52 capturas, permiso denegado, logout/revocación y cola conservada; no es aceptación física de Web Push.

Pendiente: autorizar dependencia y su diff de lock, transporte real/gestión VAPID/SSRF/posesión de destinos, un ensayo HTTPS con dispositivos ficticios y recepción humana, instalación Android/iOS y actualización efectiva entre versiones. No hay permiso para mensajes reales o instalar bibliotecas en esta entrega. La prueba exacta PG18.7 sigue pendiente (binario local es 18.6). No se tocaron DEMO, producción, Telegram, respaldos o precios. La confirmación bilateral, compensación y nómina siguen excluidas.

## Registro final de validación

[Tabla de ejecuciones, hallazgos corregidos y reproducción — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). SQLite focalizada final: 92 pruebas / 1.145 aserciones; PG de avisos: 26 / 123 y cuatro carreras / 32, además de la regresión inicial. Las ejecuciones se solapan. Se verificó una activación real del shell 4 con tres acuses conservados; la aceptación física sigue pendiente. Índice Git vacío y SHA original conservado.
