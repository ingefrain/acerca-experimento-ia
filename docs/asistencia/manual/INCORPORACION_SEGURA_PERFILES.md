# Incorporación segura de la gestión de perfiles

30/11/2026 · Procedimiento preparado; **no ejecutarlo sobre 8830, DEMO o producción sin autorización posterior**.

1. Cotejar el inventario del laboratorio con la copia refinada y sus cambios pendientes. Los archivos ajenos se conservan; no copiar `.env`, `lab/`, credenciales, vendor, cachés, bases ni datos del navegador.
2. Confirmar identidad de dominio/copia/base y contrato de origen. Este incremento contiene sólo 000031–000033 y requiere **91→94**. DEMO está documentado en 84: no aplicar este contrato directamente ni omitir los incrementos intermedios.
3. Reensayar en copia desechable representativa la preservación de filas/IDs/recibos/FK/secuencias, los derechos previos y las preparaciones v1. Las migraciones no convierten ni amplían concesiones existentes.
4. Preparar un lector de recuperación compatible con esquema 94, `expires_at=NULL`, fuentes vinculadas y protocolos v1/v2. Apagar `attendance.security_management_enabled` detiene la nueva administración, conservando el resolver. No volver a un código que ignore la procedencia; no ejecutar rollback ni restauración automática.
5. La nueva gestión permanece apagada por defecto. Habilitarla sólo en la evaluación expresamente autorizada después de comprobar el esquema. Este documento no habilita flags en ninguna aplicación existente.
6. Durante una incorporación empresarial autorizada, verificar la representación y habilitar expresamente un operador de incorporación acotado a esa organización. El rol comercial o superadministrador por sí solo no otorga facultades laborales.
7. Crear/verificar la cuenta personal del responsable y su pertenencia a la empresa. Confirmar una sola vez la designación inicial: Responsable laboral + Administración de accesos laborales. Sin resolución de aclaraciones, corrección operativa ni recuperación offline implícitas. La designación empresarial raíz no caduca por el vencimiento posterior de la sesión temporal del operador; queda sometida a sus propias vigencias/revocaciones y estado de la persona.
8. Verificar con la cuenta responsable: asignación ordinaria de perfil completo, ámbito y vigencia; denegación de facultades que no posee, no autoampliación y aislamiento del otro tenant. Las altas ordinarias dejan de depender del administrador interno.
9. Para responsables **existentes**, revisar por separado cualquier nuevo complemento administrativo. No ejecutar la designación inicial de forma retroactiva ni inferir autoridad por nombre o semejanza. La conversión explícita conserva conjunto, persona, ámbito, fechas y concedente; bloquea hijos, vinculaciones aprobadas pendientes y preparaciones offline dependientes.
10. Comprobar que retirar un perfil no retira fuentes independientes, credenciales personales, sesiones ni roles comerciales. Comprobar además el rechazo del consumidor que dependía exactamente de la fuente retirada.

## Laboratorio reproducible

El código queda en `security-profiles-lab-20261130`, separado de la copia de aceptación. `tests/Support/TestDatabaseSafety.php` rechaza conexiones no autorizadas. SQLite usa exclusivamente `:memory:`; PostgreSQL exige manifiesto root, socket privado, identidad y versión 18.7 comprobadas, rol sin privilegios de infraestructura y namespace de red aislado.

`scripts/security-review/pg187_control.py` y `pg187_lab.py` documentan el ejecutor privado de esta prueba; **no son herramientas de despliegue**. La ruta privada actual se conserva detenida como evidencia. Reutilizar su propósito exige mantener todas las guardas; no cambiarla por el socket de aplicaciones.

Para imágenes se utilizó `browser-server.php`, HTTP 127.0.0.1:8842 con SQLite en memoria y fixtures, y `browser.cjs` con un Edge propio de laboratorio. `lab/ui-private.json` es privado y queda fuera del inventario. El servidor no debe arrancarse sobre la configuración o datos de 8830.

La incorporación posterior debe tener autorización, revisión del inventario y validación visual del marcador **#6D28D9 🛡️**. No se han preparado comandos add/commit/push ni publicación en esta entrega.
