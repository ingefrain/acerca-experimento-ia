# 5.03 — Portal, privacidad y facultades laborales
Fecha: 29-11-2026. Implementación local; no publicación ni habilitación de clientes.

## Implementado
Se amplió el expediente personal con avisos, recibos, navegador e historial de checados. Se conservan autenticación, cambio de contraseña y accesos administrativos previos. Cada entidad patronal tiene borrador, revisión optimista, versiones publicadas inmutables, fecha de publicación y vigencia UTC. El formateador ligero existente de Fidelización escapa el texto y genera HTML sin scripts, atributos activos ni recursos externos; ese HTML se guarda en PostgreSQL. El título, HTML y vigencia forman el hash de la versión.

La recepción usa sesión propia, CSRF, Origin y hash exacto. La clave única incluye organización, empleado, usuario, asociación y aviso. GET no recibe. Publicar otra versión no altera el recibo presentado. La entrega asistida sin cuenta queda como evento separado y nunca crea recibo personal. El recibo pendiente no bloquea checados. Se mantienen consultas propias históricas con concesión y asociación válidas.

La autoridad inicial requiere un operador habilitado explícitamente para esa organización, distinto del beneficiario, con referencia de comprobación y vencimiento. No se requieren dos administradores de la empresa. No hay promoción automática de suscriptor, comercial o superadministrador. El operador no obtiene lectura de expedientes. Facultades por capacidad, patronal, centro y empleado; la delegación requiere facultad de delegar y ser titular de la capacidad delegada. No puede ampliar alcance ni vencimiento. Revocar un padre invalida descendientes.

Se integra con las facultades 5.02 mediante comprobación explícita, sin convertir al residente en administrador. El destino de login cambia sólo para cuentas sin administración que tienen facultades laborales vigentes; los otros destinos se conservan.

## Tablas y rutas
Migración aditiva 000015: labor_onboarding_operators, labor_authorities, labor_control_events, labor_privacy_drafts, labor_privacy_versions, labor_privacy_receipts.
Rutas: /laboral, /laboral/{org}/avisos, /avisos/{notice}, POST /recibir; /patronales/{employer}/privacidad, POST guardar/publicar/entrega; /incorporacion; /facultades y POST conceder/delegar/revocar.

El catálogo preciso de columnas y restricciones está en las migraciones 000015–000018 y en [modelo integrado](MODELO_503_A_506.md). El contrato sustituye las alternativas anteriores de la propuesta 503.

## Verificación y límites
LaborPrivacy503Test, FirstAttendanceSecurityTest, FirstAttendanceViewsTest y pruebas concurrentes de recibo en PostgreSQL. Incluyen XSS escapado, asociación exacta, revisión obsoleta, versiones inmutables, recepción sin contraseña rutinaria, entrega asistida, incorporación desde facultades nuevas sin concesiones administrativas heredadas y aislamiento.

Capturas reales emitidas por Laravel: privacidad-requisitos, privacidad-editor, privacidad-administracion; historial plegable. No se presenta el prototipo anterior como backend.

Textos jurídicos definitivos, plazos de conservación, procedimiento de derechos y provisión real de operadores requieren decisiones externas. Ningún operador real fue habilitado. El perfil de despliegue atómico compatible no autoriza publicar este cambio de autenticación/destino, configuración o esquema.

Validación final conjunta: SQLite memoria 191 pruebas/2677 aserciones; PostgreSQL 18.6 desechable 227 pruebas/3155 aserciones, incluidas diez pruebas concurrentes. Sin fallos ni omitidas. [Cierre verificable — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
