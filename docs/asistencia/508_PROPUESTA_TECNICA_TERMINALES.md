# 5.08 — Propuesta técnica de terminales y captura asistida

29-11-2026 · Propuesta para revisión; **sin código ni migraciones de 5.08**.

## Referencias y alcance

Reutilizar D-019, D-033, D-040, D-045–047, D-055/056; RF-TER-001–003, RF-GEO-002 y RF-MAR-003; FL-07/08/18/25. Referencias: 03_MOCKUPS_RESIDENTE_TERMINAL.md, 02_WIREFRAMES_CHECADO_TERMINAL.md, AT_OFF_01_CAPTURA_OFFLINE.md y 01_MATRIZ_PERMISOS.md. Los SVG UI-TER-002/003/004/005 y UI-OFF-001–004 son propuestas de interacción, no funciones ya disponibles.

Separar tres principales: cuenta del residente, terminal revocable y trabajador. El teléfono del residente puede actuar como terminal portátil; eso no convierte su sesión administrativa en sesión del trabajador.

## Primer corte propuesto: online

| Modalidad | Identificación y acción |
|---|---|
| QR dinámico colectivo | Terminal autorizada muestra desafío servidor; cada trabajador lo abre en su navegador vinculado y confirma su propio evento. |
| Kiosco número/PIN | Terminal autorizada identifica temporalmente al trabajador; confirmación explícita; recibo mínimo y limpieza del estado. |
| Captura asistida | Residente autenticado elige trabajador de su alcance, evento y motivo; registra su autoría real, sin atribuir aceptación al trabajador. |

GET, lectura NFC o escaneo no registran asistencia. Hora principal de recepción servidor, UUID y recibo tras commit reutilizan 5.06. Conservar el original y clasificar incoherencias como pendientes. La ampliación del modelo deberá admitir actor distinto de sujeto; no llamar al método personal con una cuenta suplantada.

## Identidad de terminal

Proponer tablas de terminales, credenciales revocables, autorizaciones de alcance, desafíos y consumos, más sesiones breves de kiosco. FK compuestas, organización/patronal/centro y versiones obligatorias. No se crean ahora.

Aprovisionamiento online por facultad expresa; secreto aleatorio almacenado sólo como hash en servidor y cookie Secure/HttpOnly separada. Rotación, límite de dispositivos y baja por pérdida. Permisos del residente y terminal se revalidan en cada operación; cambiar de centro requiere facultad vigente y limpia la identificación temporal del trabajador. No copiar la contraseña global, credencial laboral personal o datos de otras organizaciones a la terminal.

## QR dinámico

Desafío opaco de alta entropía ligado a terminal, organización, centro, punto, asignación y versión; TTL calculado por servidor. Propuesta inicial para ensayo: 30 segundos, **pendiente de aprobación**, sin autorrenovación offline. Un desafío colectivo admite distintos trabajadores; unicidad por desafío/trabajador/intención evita doble consumo indebido. La deduplicación principal sigue siendo el UUID del comando, incluso si el desafío caduca durante el reintento de un recibo ya confirmado.

Ocultar al vencer/perder conexión; renovación HTTP autenticada. No incluir nombre, PIN o padrón. Reenviar una fotografía sigue siendo posible: 5.07 puede evaluar muestras independientes de terminal y trabajador y proximidad entre ambas, con resultado indeterminado. No afirmar prueba infalible de presencia.

## PIN y kiosco

PIN laboral distinto de la contraseña global. Proponer al menos seis dígitos aleatorios para el ensayo, hash lento con salt, limitación por trabajador/terminal/organización/IP y bloqueo temporal; parámetros sujetos al análisis de amenaza. No PIN universal, búsqueda pública de cuentas, almacenamiento en texto, uso offline del hash global o restitución del PIN anterior. Recuperación laboral limitada a este factor, sin reset de cuenta multiempresa.

La pantalla pública del kiosco no puede compartir acceso a las rutas administrativas del residente. Proponer contexto de sesión y cookie de terminal de alcance restringido; bloquear las rutas administrativas mediante estado servidor mientras la terminal esté en modo kiosco. Salir requiere reautenticar al responsable. Abrir otro tab, Atrás, recargar o manipular DOM no debe recuperar el panel ni el trabajador anterior. No basta ocultar enlaces.

Después del recibo, cancelación, expiración o error: invalidar el contexto del trabajador en servidor, limpiar DOM y datos temporales, no-store, sin autocompletar ni historial personal. No crear una sesión persistente del empleado. Comprobar accesibilidad de teclado, foco, lectores de pantalla y objetivos táctiles.

## Captura asistida

Autor = residente; sujeto = empleado/relación; método = assisted; conservar terminal, obra, motivo y versiones. Confirmar explícitamente el envío. No registrar recepción de aviso, conformidad de jornada ni aceptación contractual por el trabajador. Una incidencia de ubicación/identificación no se convierte automáticamente en falta. El trabajador podrá consultar y controvertir el registro en una fase de aclaraciones posterior.

## Offline: dependencia separada

D-046 inicia offline en el dispositivo del residente; D-055 contempla después el individual deshabilitado por defecto. La propuesta sigue AT-OFF-01: IndexedDB transaccional, paquete mínimo y acotado, UUID persistente, acuse local distinto del servidor, conciliación y revocación al recuperar red. Las 24 horas de D-047 son hipótesis, no TTL definitivo. Sin permiso vigente verificable o almacenamiento disponible: libreta y regularización identificada.

No habilitar PIN autónomo offline ni QR dinámico offline en el primer corte. No instalar ahora service worker, SQLite WASM, paquetes, claves o Web Push. El borrado del navegador o la pérdida del equipo puede perder una cola; no prometer durabilidad absoluta.

## QR y NFC

Una etiqueta NFC con URL HTTPS puede abrir el mismo enlace físico que una placa QR. Eso es distinto de leer/escribir NFC desde JavaScript. Web NFC está limitado a Chrome Android compatible y requiere contexto seguro; no es una base universal para iOS. Fuentes: [Chrome Web NFC](https://developer.chrome.com/docs/capabilities/nfc), [Apple: lectura de etiquetas en segundo plano](https://developer.apple.com/documentation/corenfc/adding-support-for-background-tag-reading). Mantener QR y captura asistida como alternativas.

## Pruebas y aprobaciones posteriores

Concurrencia de dos trabajadores con un QR; duplicación del mismo sujeto/UUID; expiración entre lectura y commit; revocación de terminal/residente; centro reasignado; PIN incorrecto y fuerza bruta; ausencia de filtración del padrón; aislamiento de cookies/sesiones entre personas; reautenticación al salir; errores de red, pantalla bloqueada y limpieza del almacenamiento. Ensayo físico iOS/Android compartido, sin personas reales.

Aprobar facultades de aprovisionamiento/captura/revisión, TTL y límites, política PIN, tratamiento de pérdidas, datos mínimos y conservación, responsables de incidencias y dispositivo bajo custodia. El piloto jurídico y comercial requiere autorización independiente. D-057 y D-058 no se convierten en implementación por este documento.

## Implementación local posterior — 29/11/2026
La autorización de desarrollo agrupado permitió completar el incremento online. Ver [508_IMPLEMENTACION_TERMINALES.md](508_IMPLEMENTACION_TERMINALES.md) para el modelo final, pruebas y limitaciones. Esta propuesta se conserva como antecedente; no autoriza publicación ni implementa offline.
