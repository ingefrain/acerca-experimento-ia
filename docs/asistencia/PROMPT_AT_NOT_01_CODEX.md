# ACERCA — AT-NOT-01A: Preflight de Web Push y coordinación con operación offline

D-044 está aprobada: Web Push forma parte del MVP de Asistencia como infraestructura transversal de Acerca. No autoriza todavía programación, migraciones ni despliegue.

Lee `AGENTS.md`, `docs/asistencia/00_PLAN_MAESTRO.md`, `REGISTRO_DECISIONES.md`, `AT_NOT_01_WEB_PUSH.md`, `AT_OFF_01_CAPTURA_OFFLINE.md`, `01_ESPECIFICACION_REQUISITOS.md` (RF-NOT-001–004) y `01_DIAGRAMAS_FLUJO.md` (FL-21/24). Consulta `02_WIREFRAMES_OBRAS_NOTIFICACIONES.md` para UI-NOT-001. Usa las versiones vigentes; no repitas auditoría general. Si DA-01A/B está ejecutándose, no modifiques su worktree ni el contexto de sus pruebas: haz este análisis después de su cierre o en un entorno de sólo lectura separado previamente autorizado.

## Objetivo

Determinar la integración mínima y segura de Web Push con la infraestructura existente de notificaciones. AT-NOT-01A sólo inspecciona y prepara propuesta; no depende de que exista el motor de marcajes. No se autoriza captura offline con este prompt.

## Actividades

1. Inventariar rutas, servicios, colas, scheduler, preferencias e historial actuales, manifest/service workers, CSP, HTTPS, dependencias y pruebas; citar archivos y símbolos exactos. Identificar cambios realmente necesarios.
2. Evaluar arquitectura de canal compartido con eventos por módulo y autorización por titular/contexto; no mezclar consumidores, trabajadores ni organizaciones. Examinar biblioteca PHP compatible con versiones reales de desarrollo y remotas documentadas, licencia, mantenimiento y alternativas estándares. No instalar.
3. Diseñar registro/revocación de suscripción voluntaria, endpoints y claves protegidos, VAPID independiente por entorno, controles de salida/SSRF, CSRF, idempotencia, caducidad, rotación, limpieza, reintentos acotados y mensajes mínimos. No usar cookie de marcaje como login. No afirmar entrega/lectura por aceptación del proveedor.
4. Coordinar estrategia de service workers y manifest con AT-OFF-01 (alcance, activación/actualización, separación de cuenta, cacheo, invalidación); no cachear respuestas privadas, ni crear registros offline ahora. Examinar iOS/iPadOS con web app instalada, Android compatible, navegador habitual vs instalado y cookies separadas. No presuponer compatibilidad de dispositivos reales.
5. Proponer interfaz de preferencias (activación por gesto, estados, desactivación, prueba controlada, alternativa si no hay permiso). Usar patrón de identidad empresarial de Acerca sin exponer información laboral en notificación bloqueada. Proponer payload y destino de apertura seguros, sin marcajes automáticos.
6. Diseñar pruebas con transporte simulado; negativas entre dos organizaciones, cambio de cuenta, revocación, baja, falta de red, expiración, caída del proveedor y aviso obsoleto. Proponer prueba real posterior con equipo autorizado y HTTPS; no enviar ahora.
7. Presentar incrementos B/C/D, dependencias de DA-01, esquema/migraciones y permisos propuestos, estrategia de respaldo y restauración, cambios en producción que requerirían permiso y estimación relativa. Integración del motor laboral sólo después de existir eventos de descanso. Revalidar estado antes de enviar y considerar sincronización tardía; notificación jamás cierra descanso.

## Restricciones y entregable

Exclusivamente lectura de código/documentación y Git. No arrancar aplicación contra bases de trabajo, instalar dependencias, crear claves, modificar archivos preexistentes, ejecutar migraciones, pruebas con escrituras, enviar notificaciones reales, acceder a servidor, hacer commit/push/despliegue. No modificar DA-01A/B. La única escritura autorizada al ejecutar este prompt es `docs/asistencia/AT_NOT_01_PROPUESTA_TECNICA.md`, previa comprobación de que no existe un documento que deba preservarse. Si no puedes aislar trabajo concurrente, reporta el bloqueo concreto. Incluir evidencia, opciones, recomendación y decisiones que requieren aprobación. Verificar diff/estado Git; detenerse sin implementar.
