# ACERCA Asistencia — DA-01A: Implementar perfil personal de empleado con autenticación existente

## Objetivo

Iniciar el incremento anticipado aprobado dentro de ACERCA. Una cuenta autenticada podrá tener acceso a un portal laboral personal por organización, sin obtener permisos administrativos y sin duplicar cuentas si también es administrador. No desarrollar el checador todavía.

## Fuentes obligatorias y prioridad

Lee `AGENTS.md` y las reglas vigentes del repositorio; `docs/asistencia/00_PLAN_MAESTRO.md`, `DA01_PERFIL_EMPLEADO.md`, `REGISTRO_DECISIONES.md` y `DA01_WIREFRAMES.md` dentro de `docs/asistencia/`; `docs/AUDITORIA_INTEGRACION_CONTROL_ASISTENCIA.md`. Consulta `docs/AUDITORIA_COMPLEMENTARIA_IDENTIDAD_LABORAL.md` si existe. Si falta algún documento crítico, notifícalo; no inventes su contenido. Las decisiones confirmadas recientes amplían el alcance futuro del Plan Maestro, pero no eliminan sus puertas de autorización.

No repitas una auditoría global. Comprueba rama, commit, estado, worktree y ubicación de pruebas. Trabaja únicamente en desarrollo local autorizado. No cambies de rama, crees worktree, instales dependencias ni alteres cambios ajenos sin autorización. No commits, push, despliegues, conexiones a producción/DEMO, envíos reales ni cambios de datos reales.

## Alcance autorizado para DA-01A

- Reutiliza `User`, autenticación, sesiones y mecanismos de cuenta existentes. Evalúa las membresías y políticas reales antes de elegir persistencia; no presupongas un cuarto rol exclusivo. Separa concesión laboral personal de administración y de la futura relación laboral.
- Define una forma mínima de que un responsable expresamente autorizado conceda, consulte y retire acceso laboral personal en su organización. No concede roles administrativos ni permisos de otros módulos. No puede apoderarse de otra cuenta por coincidencia de correo o username. Reutilizar cuenta existente sólo tras una asociación autorizada y comprobada; no exponer un buscador global de usuarios.
- Crea portal personal con identidad visual actual de Acerca, logo y colores empresariales según D-023 cuando sea seguro reutilizar el patrón existente, responsive, acceso al perfil propio y enlaces reales de cuenta. Un empleado exclusivo entra al espacio personal; un usuario de doble función conserva permisos y puede cambiar entre espacios explícitamente. No incluir datos laborales ficticios, reportes inventados o acciones de asistencia no implementadas.
- Soporta una cuenta con varios contextos autorizados. Resuelve organización e identidad desde servidor; valida pertenencia y acceso actual en cada operación. Revocar una concesión de un tenant no afecta otras cuentas/membresías. Diseña distinción entre acceso operativo, acceso histórico y revocación de seguridad; no implementar expediente completo ni borrados. No heredar bypass de superadministrador ni permisos comerciales para expedientes laborales.
- Empleado gestiona contraseña y contactos propios utilizando mecanismos seguros existentes. No modificar el contrato global del login aún. Para este subincremento, usa cuentas compatibles con el acceso actual; nunca inventes correos. El soporte de alta sin email, username y QR es DA-01B; el diseño de A no puede impedirlo.
- Habilitación local/organizaciones de prueba expresamente permitidas; no activar para clientes actuales. No modificar Fidelización ni Proyecto Base.

## Decisiones futuras que condicionan DA-01B (NO implementar ahora)

El usuario confirmó que los empleados no deben depender de un correo de cargo que podría reasignarse ni estar obligados a tener email. D-016 y D-017 fueron aprobadas después de emitir originalmente este prompt: username, correo o número laboral + empresa; QR supervisado sin correo y verificación reforzada independiente para multiempresa. Mantener login legacy sin ruptura. Diseñar A para no impedir B; no implementar B con este prompt. Consulta PROMPT_DA01B_CODEX.md sólo al cerrar A y autorizar la siguiente tarea.

DA-01B incluirá invitación de correo inicial verificable (estado envío != recepción), corrección y reemisión que invalida anterior, QR temporal supervisado para quien no tenga correo, activación POST con credencial de un solo uso. GET de email/QR nunca activa por sí mismo. No permitir que otra organización establezca contraseña de cuenta existente. El correo verificado no equivale a identidad laboral. La cookie laboral se emitirá en 5.04 tras confirmar vinculación automática o supervisada según política; no implementes cookie de asistencia, desafío numérico ni marcajes en DA-01A. Consulta la auditoría histórica si está disponible, sin restaurar código anterior ni tocar UX de Fidelización.

## Paso 1 — Preflight y puerta técnica

Presenta un resumen concreto de: (a) rutas, middleware, User, membresías, roles y login afectados; (b) diseño aditivo mínimo de concesión personal, roles/permiso y contextos; (c) persistencia propuesta con tablas/columnas/índices/FK y compatibilidad con futura identidad; (d) rutas, políticas y pantallas; (e) pruebas e impacto en regresión; (f) necesidad de migración o decisiones bloqueantes. Confirma que el estado de Git y destino de pruebas permiten avanzar.

Si se requiere nueva persistencia/migración, cambios transversales de autenticación o autorización pendiente, solicita aprobación específica antes de ejecutarlos. El Plan Maestro exige esa puerta. Puedes implementar únicamente partes independientes que sean seguras, comprobables, dentro de alcance y no dependan de la decisión pendiente; no construyas un camino provisional que después haya que descartar. Si la puerta bloquea todo el incremento, detente con la propuesta precisa y las preguntas imprescindibles. Si no existe bloqueo, continúa con DA-01A sin solicitar otra confirmación genérica.

## Paso 2 — Implementación y validación (si la puerta está resuelta)

Usa componentes Blade/CSS reales, mínima modificación transversal, políticas del servidor y consultas tenant explícitas. Revisa flujos por URL directa y mutaciones. Implementa requisitos DA01-01–09 y DA01-16 de la especificación; DA01-15 como exclusión explícita. No simular DA-01B. Pruebas con al menos dos organizaciones y usuarios ficticios: empleado exclusivo, administrador-empleado, usuario sin acceso, roles comerciales y plataforma, acceso histórico/revocación; intentos de acceso cruzado, manipulación de IDs/contexto, alta y retiro de concesión, CSRF y regresión de login y roles. No usar una base activa para pruebas que migren, creen o borren datos. Si las pruebas PostgreSQL requieren aprobación/destino aislado no disponible, documentar el bloqueo sin forzar configuración. Sin pruebas reales de correo ni conexión remota.

## Paso 3 — Entrega

Resume commit base, archivos y cambios, esquema (propuesto o autorizado), rutas, políticas, capturas ficticias de UI móvil/escritorio, tests ejecutados con cifras reales y tests no ejecutados, riesgos, decisiones pendientes y próximos pasos. Explica qué se implementó realmente y qué no. Si falta aprobación, indica exactamente qué debe autorizarse. No marques DA-01 completo si B no se ha implementado. No cambies el Plan Maestro, no comiences el motor de asistencia, no commits ni push ni despliegue. Detente después de entregar DA-01A o su puerta técnica.

**Control de versión 1.1:** aclaraciones de producto posteriores; no amplía el alcance autorizado de una ejecución DA-01A ya iniciada. No reiniciar ni revertir trabajo válido sólo por esta actualización; informar diferencias y resolverlas en revisión o siguiente incremento autorizado.
