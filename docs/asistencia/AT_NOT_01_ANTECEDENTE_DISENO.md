# ACERCA — AT-NOT-01: Evaluación y diseño de Web Push

**Versión:** 0.3 · **Corte:** 28-11-2026 · **Estado:** alcance MVP aprobado D-044 / preflight de lectura pendiente, no autorización de implementación. **Destino:** `docs/asistencia/AT_NOT_01_WEB_PUSH.md`.



**Corte de implementación:** DA-01A está implementado y aceptado localmente: 113 pruebas/1.771 aserciones iniciales en SQLite y validación posterior PostgreSQL 18.6 desechable de 98 pruebas/1.394 aserciones aprobadas. PostgreSQL 14 exacto y operación persistente/remota siguen pendientes; no hay despliegue. Ver `DA01A_IMPLEMENTACION.md`. Los permisos/flujos/infraestructura futuros de este documento no se implementan por esa validación. DA-01B también está implementado y aceptado localmente; ver DA01B_IMPLEMENTACION.md y sus pendientes operativos. El último ajuste B sólo se reensayó en SQLite. La propuesta 5.02 no está implementada.

## 1. Finalidad y alcance

D-044 aprueba incorporar en MVP un canal opcional de notificación a teléfonos y navegadores compatibles, aprovechable posteriormente por otros módulos de Acerca. Primer caso: descanso abierto cuyo presupuesto se agotó. Otros casos posibles: jornada incompleta y reporte pendiente de confirmación. No reemplaza correo, portal, terminal, contingencia ni futuro WhatsApp. No se requiere correo electrónico para la suscripción Web Push. No se requiere una app nativa; en iOS/iPadOS compatible se necesita web app en pantalla de inicio. No imponer instalación o permiso como condición para registrar jornada. Nunca modificar marcajes a partir de una notificación, su apertura o su falta de entrega.

## 2. Arquitectura candidata, no definitiva

- Reutilizar notificaciones y colas/scheduler actuales tras inspección. Un evento lógico laboral se genera después del commit, con clave idempotente, vigencia y ámbito. Revalidar que el descanso permanezca abierto antes de enviar. No duplicar avisos por reintentos; definir preferencia o combinación de canales y TTL corto. Un proveedor puede aceptar sin que el destinatario lo vea; no interpretar respuesta como entrega o lectura. No depender de ejecución continua del navegador.
- Usar estándares Web Push, Push API, Notifications API, service worker y VAPID; evaluar biblioteca PHP mantenida compatible con PHP real, Laravel 12 y entornos. No asumir Firebase, servicio de pago, Redis o WebSockets. Mantener claves privadas VAPID fuera de Git, por entorno, rotación y recuperación planificadas. No generar claves ni instalar dependencia en preflight.
- Suscripción autenticada mediante sesión personal tras acción expresa del usuario; endpoints y claves de suscripción protegidos, asociados al navegador y cuenta, con ámbito organizacional y preferencias explícitas. No usar email ni cookie de asistencia para conceder suscripción privada. Permisos del navegador no equivalen a autorización universal de avisos laborales ni a consentimiento de otras finalidades. Evitar correlacionar consumidores y empleados.
- Revisar service workers existentes y alcance; preferir alcance mínimo y evitar interferencias con otros módulos. Si se crea manifest de portal laboral, definir identidad, start_url y scope en rutas propias; sin datos privados. No cachear HTML autenticado, API, reportes, credenciales, ubicaciones ni respuestas sensibles. No introducir soporte de marcaje offline implícito. Coordinar alcance/registro y actualizaciones de service worker, manifest, cacheo mínimo y separación de contextos con AT-OFF-01, incluso si esa implementación se difiere. No crear dos workers que compitan por el mismo ámbito. Probar cookies entre navegador normal, acceso por QR y web app instalada (especialmente iOS), sin asumir que comparten almacenamiento. Si es necesario, vincular de nuevo con política vigente.
- Tratar endpoint de suscripción como entrada no confiable (HTTPS, proveedor válido y controles de egress/SSRF; no permitir destinos internos ni seguir redirecciones arbitrarias). Evitar logs con endpoints, claves o secretos. Limitar solicitudes, proteger CSRF y comprobar identidad en altas/bajas. Expirar y limpiar destinos 404/410 y errores permanentes según semántica del proveedor, con reintentos acotados para fallos temporales. Revisar cambio de cuenta en navegador compartido, cierre de sesión, baja laboral, cancelación y restauración. No enviar notificaciones privadas a un titular anterior; cerrar o desvincular canales según política explícita.

## 3. Experiencia de usuario y mensajes

Pantalla de preferencias: estado compatible/no compatible, permiso concedido/denegado/no solicitado, dispositivos suscritos según alcance, botón Activar, desactivar y prueba controlada. Solicitar permiso tras pulsación, nunca al primer acceso. En iPhone/iPad explicar Añadir a pantalla de inicio y abrir desde el icono; verificar capacidades, no suponer soporte sólo por sistema operativo. Si el usuario rechaza, continuar normalmente, mostrar alternativas y no insistir automáticamente. El portal mostrará el estado de descanso y pendientes aun sin push.

Ejemplo de aviso visible: **Recordatorio de asistencia** — Si ya regresaste a trabajar, recuerda registrar tu regreso. Evitar nombres, horarios detallados, ubicación, importes, folios o información de otras empresas en pantalla bloqueada. El aviso dirige al portal; el usuario debe confirmar cualquier marcaje mediante el flujo habitual y sus validaciones. No enviar avisos obsoletos deliberadamente; uno ya entregado puede persistir, por lo que la redacción no debe afirmar ausencia o incumplimiento.

## 4. Prompt de preflight para Codex (sólo lectura, posterior al cierre de DA-01A o en trabajo separado autorizado)

### ACERCA — AT-NOT-01: Auditar viabilidad de Web Push como infraestructura compartida

Consulta `AGENTS.md`, Plan Maestro, auditoría de integración, SRS (RF-NOT-001–004), FL-21/24, matriz de permisos y este documento. No repitas auditoría general. Identifica implementación actual de notificaciones, colas, scheduler, preferencias, historial, service workers, manifest, CSP, HTTPS/proxies y dependencias de PHP. Verifica si un canal Web Push se integra con infraestructura existente, con ámbito y adaptador propios; si hay worker/manifest, determina riesgo de conflicto. Diseña suscripciones separadas de identidad de asistencia, protección de endpoint/SSRF, VAPID por entorno, idempotencia, expiración/revocación, privacidad y ruta segura de apertura. Compara opción mínima estándares + biblioteca PHP frente a servicios externos sólo si aportan valor; identifica compatibilidad real de PHP de desarrollo y despliegue, licencia y mantenimiento, sin instalar. Propón migración, rutas, permisos, UX, pruebas y fases; identifica impacto en módulos actuales y respaldos. Incluye escenarios de iOS, Android, navegador normal vs instalado, sin correo, sin permiso, sin red, cambio de cuenta, caída del proveedor y retraso de notificación. Entrega un informe conciso de diseño técnico y qué requiere autorización. No crear archivos funcionales, migraciones, claves, paquetes, ni enviar push reales, cambiar configuración, Git o servidor. No alterar el trabajo DA-01A/B. La única escritura permitida, si se solicita expresamente, es el informe `docs/asistencia/AT_NOT_01_PROPUESTA_TECNICA.md`. Si no se autoriza esa escritura, presenta informe en conversación. Detente sin implementar.

## 5. Criterios de aceptación de una futura implementación

- Sin permiso ni dispositivo compatible el empleado conserva todas las operaciones laborales autorizadas; los recordatorios son auxiliares.
- Una persona recibe exclusivamente avisos de sus contextos y destinos vigentes; otro tenant, un navegador compartido con cuenta diferente y una credencial laboral revocada no obtienen acceso indebido.
- El servidor cancela o recalcula avisos pendientes al registrar regreso, y revalida antes de enviar; no cierra descansos automáticamente. La aceptación del servicio de push no demuestra entrega ni lectura.
- Pruebas automatizadas con transporte simulado, expiración, errores y límites; pruebas reales controladas en dispositivos del equipo en entorno HTTPS aislado sólo con permiso posterior, incluyendo iOS con web app instalada y Android compatible. Sin notificaciones reales durante pruebas unitarias.
- Un service worker no introduce caché privada, no afecta otros módulos ni facilita acceso offline a expedientes; logout, revocación y cambio de cuenta verificados. Ninguna modificación en producción sin proceso de despliegue y autorización.

## 6. Fuentes técnicas consultadas

- WebKit, Web Push for Web Apps on iOS and iPadOS: https://webkit.org/blog/13878/web-push-for-web-apps-on-ios-and-ipados/ (iOS/iPadOS 16.4+ y pantalla de inicio; gesto explícito).
- Apple Developer, Sending web push notifications in web apps and browsers: https://developer.apple.com/documentation/usernotifications/sending-web-push-notifications-in-web-apps-and-browsers (estándares, permiso y service worker).
- web.dev, Push notifications overview: https://web.dev/articles/push-notifications-overview (VAPID, TTL y entrega asíncrona).

Estas referencias respaldan la viabilidad técnica general, no verifican el código actual de Acerca ni la compatibilidad de cada teléfono de CPQ. No se seleccionó aún dependencia ni proveedor.

## 7. Secuencia de desarrollo propuesta tras D-044

AT-NOT-01A: preflight técnico de sólo lectura, con propuesta de diseño compartido de service workers con AT-OFF-01, inspección de la infraestructura de avisos y recomendación de compatibilidad. No necesita motor de marcajes ni cierre de requisitos laborales, pero no debe interferir con worktree en ejecución.

AT-NOT-01B: tras aprobación específica, prueba controlada local/entorno HTTPS autorizado, suscripción voluntaria de usuario ficticio y transporte simulado en pruebas automatizadas. Definir dependencia y cambios de persistencia primero. Si se autoriza ensayo real, usar sólo dispositivos de prueba y mensaje neutro.

AT-NOT-01C: integración transversal con preferencias, cola, revocaciones, aislamiento y regresiones; aún no enviar avisos comerciales ni laborales reales. Sucesivos adaptadores de módulo se aprueban por separado.

AT-NOT-01D: integración laboral cuando existan jornadas/descansos y eventos versionados, con revalidación antes de enviar, deduplicación y contingencia. Push es auxiliar y no crea eventos. Ante registros offline pendientes, puede faltar información de un regreso: utilizar texto condicional, no inferir falta ni cerrar descanso, conciliar luego.

Estas fases son propuestas técnicas, no autorización de implementación ni cambio de alcance DA-01A/B. Las pruebas en teléfonos reales, los permisos de navegador y las disposiciones laborales siguen por verificar.

## 8. Coordinación D-055/056, sin ampliar 5.02

D-055/056 están aprobadas en producto y registradas al diseñar 5.02. El preflight compartido debe contemplar posteriormente preparación/cola individual además del residente, con scopes separados por cuenta/organización/dispositivo; misma estrategia coordinada de service worker, manifest y actualizaciones, sin caché privada indiscriminada ni pérdida de pendientes al cambiar de cuenta/logout. PWA instalada no concede offline y push no es condición de checado. Individual comienza deshabilitado y se implementará después de residente y pruebas propias.

D-056: estados de suscripción, permiso denegado, limitaciones y alternativas visibles. Configuración avanzada accesible para opciones especializadas; no esconder advertencias ni forzar permisos. D-058 propone mensajes del checador, no cambia el texto mínimo de notificaciones en pantalla bloqueada ni certifica entrega/lectura. D-057 no autoriza vincular navegador por aceptar push. Se actualizan requisitos de diseño, no worker, claves, envíos o dependencias.
