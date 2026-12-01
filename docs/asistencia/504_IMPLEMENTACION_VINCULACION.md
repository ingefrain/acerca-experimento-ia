# 5.04 — Vinculación del navegador
Fecha: 29-11-2026. Local y opt-in.

Tres modalidades D-015: automática con aceptación explícita, supervisada simple predeterminada y supervisada numérica presencial opcional. D-057 permanece sin implementar. Valores iniciales: solicitud 5 minutos, tres intentos, dos navegadores por empleado/organización y credencial 90 días. Configuración acotada y auditada por facultad específica.

Migración 000016: labor_binding_policies, labor_binding_requests, labor_browser_credentials. Nonce y secreto criptográficos del servidor, sólo hashes almacenados. La coincidencia numérica no autentica. Solicitud liga cuenta, asociación, periodo, organización y navegador original. Aprobación simple en una pantalla; residente limitado por centro, empleado y vigencia. Consumo único, con revalidación de la autorización del aprobador. Intentos fallidos se confirman en transacción antes de devolver error.

Cookie labor_credential_{org}, Secure/HttpOnly/SameSite=Strict, ruta /laboral/{org}; nonce separado y breve. La ruta de cookie no sustituye controles de autorización. Organizaciones distintas no se sobrescriben. No abre perfil, administración ni recuperación de contraseña. Logout web no revoca la credencial. Revocación propia o por responsable dentro del alcance original, sin revocar otros accesos de la cuenta.

Renovación mediante nueva solicitud con reemplazo explícito: revoca la anterior al consumir, no al solicitar. Si se perdió la respuesta de emisión, el secreto no se recupera; una nueva solicitud puede reemplazar la credencial huérfana. Un segundo consumo devuelve conflicto, nunca otro secreto. Cupo serializado por titular. Se revalidan cuenta, concesión, ciclo de aceptación, asociación y relación laboral; una concesión reotorgada no revive un vínculo de un ciclo anterior.

Rutas /laboral/{org}/navegador, POST solicitar/consumir/revocar; /solicitudes y POST decisión; POST /vinculacion/configuracion. CSRF+Origin, límites por IP y por titular/organización.

Pruebas: LaborBinding504Test, FirstAttendanceSecurityTest, FirstAttendanceViewsTest, consumo concurrente PostgreSQL. Acreditan tres modalidades, expiración, agotamiento de intentos, nonce ajeno, pérdida de respuesta, cupo, revocación, dos organizaciones y atributos de cookie.

No Web Push, fingerprint, restricciones al login general, terminal compartida, autenticación offline ni ventana D-057. HTTPS y política de cookies deben comprobarse en el futuro entorno de aceptación autorizado.

Validación final conjunta: SQLite memoria 191 pruebas/2677 aserciones; PostgreSQL 18.6 desechable 227 pruebas/3155 aserciones, incluidas diez pruebas concurrentes. Sin fallos ni omitidas. [Cierre verificable — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
