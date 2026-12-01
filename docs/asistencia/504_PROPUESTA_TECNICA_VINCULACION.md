# 5.04 — Credencial laboral y vinculación
Diseño candidato, no backend ni migraciones. Dependencias: 5.03 privacidad aprobada, asociación comprobada 5.02 y sesión A/B. D-015 admite automática o supervisada. D-057 es una propuesta distinta y no se adopta por este documento.

## Modelo propuesto
labor_browser_credentials: id UUID, organization_id, employee_id, account_link_id, secret_hash, scope=attendance, issued_at, expires_at, revoked_at/by, revision. FK compuestas tenant; secreto aleatorio generado en servidor, sólo hash en DB, nunca URL/log. No compartir cookie entre tenants o identidades. Cookie HttpOnly/Secure/SameSite y path dedicado por fijar con pruebas; rotación, CSRF y Origin obligatorios, sin fingerprint encubierto.
labor_binding_requests: tenant, employee/link, requester_user, mode, challenge_hash, browser_nonce_hash, expires_at, consumed_at, approved_by, revision. Unicidad parcial de solicitud abierta por contexto y nonce; expiración evaluada con reloj servidor.
labor_credential_events: tenant, actor/sujeto, tipo, instante, revisión, command_id, digest; append-only y sin secretos.

Migraciones previstas: tres tablas, índices de búsqueda por hash/tenant y expiración, FK compuestas, CHECK estados y fechas. Ningún archivo de migración creado. Desmontaje sólo sin evidencia y sin credenciales activas; no borrado automático.

## Contratos candidatos
GET /mi-espacio/navegadores requiere sesión propia; lista minimizada, nunca secreto.
POST /mi-espacio/navegadores/solicitudes exige sesión, asociación/grant vigentes y versión de política, CSRF, UUID; devuelve estado y expiración, no credencial todavía.
POST /labor/vinculaciones/{id}/aprobar requiere autoridad laboral expresa y alcance; no inferirla del rol administrativo.
POST /mi-espacio/navegadores/solicitudes/{id}/consumir revalida política, sesión, nonce del navegador y comprobación; lock sobre solicitud, consumo único y emisión transaccional.
POST /mi-espacio/navegadores/{id}/revocar permite titular; responsable acotado sólo si protocolo aprobado. Revocación no cierra sesión ni revoca otras organizaciones.

Servicio BrowserBinding + política CredentialPolicy separada de EmployeeAccessPolicy. Cookie laboral nunca abre expediente, contraseña, reportes ni administración. Identidad en conflicto se muestra sin sustituir silenciosamente la cuenta. Automática requiere política habilitada y aceptación explícita; supervisada comprueba coincidencia numérica contra solicitud/tenant/navegador/titular. Números cortos no son el secreto de autenticación: rate limit, expiración y desafío criptográfico independiente.

## Decisiones pendientes
TTL, máximo de dispositivos, prueba reforzada y destinatarios de alertas, alcance de supervisor, política tras baja, atributos cookie y recuperación sin dispositivo. Recomendación: revocación inmediata del permiso de marcaje con consulta histórica sólo por sesión. Definir TTL numérico tras modelo de amenaza, no imponer 60 s.
D-057: evaluar ventana individual temporal separada vs mantener los dos modos D-015. Ventana necesita secreto/nonce, TTL servidor, POST/CSRF y consumo único; 60 s sólo hipótesis UX. Recomendado posponerla hasta validar dos modos aprobados.

## Matriz de aceptación futura
Dos tenants con mismo número; cookie ajena; sesión/credencial en conflicto; GET sin mutación; nonce robado; aprobación propia indebida; fuerza bruta/NAT; dos consumos concurrentes (uno gana); revocación mientras se consume; política/empleo cambiado; pérdida de respuesta con mismo UUID; rotación sin ampliar scopes; acceso a expediente con cookie denegado; consentimiento y recepción separados; flags apagadas no leen tablas.
No instalar cookie ni endpoint en esta jornada.

## Contrato autorizado para implementación integrada (2026-11-29)
D-015 queda precisada con tres modalidades: automática explícita, supervisada simple (predeterminada), supervisada numérica opcional. D-057 no se implementa.
Tablas: labor_binding_policies (organización, modalidad, TTL, intentos y cupo), labor_binding_requests (titular/vínculo, nonce hasheado, desafío, aprobación, consumo), labor_browser_credentials (hash secreto, vencimiento, revocación) y auditoría común. Solicitud 5 min, 3 intentos, 2 navegadores, credencial 90 días; parámetros acotados configurables por facultad explícita.
Secreto aleatorio creado por servidor; hash únicamente. La emisión consume una solicitud una sola vez; respuesta perdida requiere nueva solicitud y revocación explícita de credencial anterior si agotó cupo: nunca recupera secreto ni duplica emisión al reintentar. Renovación es reemplazo explícito autorizado con nueva solicitud; no prolongación implícita.
Cookie por organización Secure/HttpOnly/SameSite, alcance de ruta sólo minimización, no autorización. Cookie exclusivamente para checar y consultar su comprobante; nunca perfil o administración. CSRF+Origin y límites por titular/organización además de IP. Números no autentican. Logout no revoca credencial. Cada uso revalida cuenta, concesión, asociación, empleado y periodo. Revocación y consumo serializados en filas del titular. Pruebas de expiración, intercambio de navegador, cuenta/organización, cupos, consumo concurrente y pérdida de respuesta.

## Modelo final implementado y validación
La candidatura anterior queda concretada por [MODELO_503_A_506.md](MODELO_503_A_506.md), las migraciones aditivas 000015–000018 y los servicios LaborControl/Authorities/Privacy/Binding/Centers/Attendance. Allí se documentan tipos, claves, FK, índices, invariantes, transacciones y límites efectivos. La recepción incluye la asociación exacta; la vinculación tiene tres modos con simple predeterminado; el punto es independiente de la placa; la idempotencia pertenece a tenant/empleado/comando y los casos incompatibles conservan declaración pendiente.

El orden de bloqueo definitivo está en [informe 506](506_IMPLEMENTACION_MARCAJES.md); sustituye el orden candidato de esta propuesta. La entrega asistida usa labor_control_events con acción separada, nunca labor_privacy_receipts. Geocercas son sólo estructura de versiones. Se permite down únicamente sobre tablas nuevas vacías para validar round-trips del laboratorio, no sobre evidencia existente.

[Implementación, pruebas y continuación única](IMPLEMENTACION_503_A_506_PRIMER_CHECADO.md). Sin autorización implícita de piloto, publicación, migraciones persistentes ni fases posteriores.
