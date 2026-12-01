# CHECADOR ACERCA — Mockups 02: residente, terminal y continuidad offline

**Fase 03 · Versión 0.1 · 28-11-2026**  
**Estado:** propuesta visual de alta fidelidad, pendiente de revisión del propietario. No es código, prototipo funcional ni autorización de implementación.  
**Destino:** `docs/asistencia/03_MOCKUPS_RESIDENTE_TERMINAL.md` y `docs/asistencia/ux/mockups/residente_terminal/`.

## 1. Objetivo y referencias

Este lote continúa `03_MOCKUPS_CHECADO_MOVIL.md` y el sistema visual candidato de `ux/mockups/checado_movil/tokens_propuesta.json`. Reutiliza la paleta, proporciones, tarjetas, encabezado y pie de los 13 mockups anteriores, sin duplicar tokens ni reemplazar archivos. Se consultaron `02_WIREFRAMES_CHECADO_TERMINAL.md`, `02_INVENTARIO_PANTALLAS.md`, `AT_OFF_01_CAPTURA_OFFLINE.md`, `DECISIONES_D055_D056_POLITICAS_OFFLINE_UX.md` y las decisiones sobre centros, terminal y continuidad. Se conserva D-056; D-045–047, AT-OFF-01 y D-055 se trasladan al diseño con sus condiciones y límites, no se declara aprobada la implementación ni un TTL definitivo. La captura del residente precede al modo individual offline; este lote no amplía el alcance de 5.02 ni la autorización en curso de infraestructura.

Caso de referencia: empresas constructoras con cuadrillas pequeñas, varias obras, un residente y conectividad irregular. Las pantallas muestran Constructora Horizonte, Obra Norte/Sur, empleado 024, tiempos y cantidades ficticios. Son estados de ejemplo independientes, no una simulación cronológica única ni datos de CPQ Concreto. El logotipo de Acerca continúa como recorte raster de referencia del primer lote; sustituir por el asset oficial en implementación. La inicial H no es marca real. El QR está dibujado únicamente como recurso visual, sin codificar URL, token o credencial.

## 2. Inventario de pantallas

Todos los archivos SVG de este lote se guardan en `ux/mockups/residente_terminal/`. Referencias estables del inventario existente; variantes nuevas conservan el ID de pantalla. Cada SVG tiene viewport 390 × 844. Las láminas PNG se encuentran en la raíz del paquete.

| Archivo | Propósito y criterio de comportamiento |
|---|---|
| `UI-CEN-004_v01_mockup_residente.svg` | Selección de centro. Mostrar sólo obras dentro del alcance autorizado y estado efectivo. No listar nombres, cantidades ni datos de obras ajenas. Cambiar el contexto del residente no altera jornadas ni reasigna trabajadores. |
| `UI-TER-004_v01_mockup_online.svg` | Inicio con red y terminal autorizada; captura asistida, kiosco, QR, cola y preparación. Estado del dispositivo y centro visible. |
| `UI-TER-004_v01_mockup_offline.svg` | Primera modalidad offline candidata: captura asistida únicamente, con paquete previamente preparado y verificable. Mostrar cola, restricciones y contingencia. |
| `UI-TER-002_v01_mockup_vigente.svg` | QR colectivo temporal emitido por servidor, sólo online; 18 s restantes son ilustrativos. No muestra lista de trabajadores. |
| `UI-TER-002_v01_mockup_vencido.svg` | Ocultar QR al caducar o detectar desconexión; renovar con conexión y autorización; ofrecer alternativa. |
| `UI-TER-003_v01_mockup_identificacion.svg` | Kiosco online: número/PIN laboral o credencial personal QR/NFC habilitada, según compatibilidad y política. No persiste sesión personal. |
| `UI-TER-003_v01_mockup_confirmacion.svg` | Identificación previa, elección de evento y confirmación explícita; cancelar no registra. |
| `UI-TER-003_v01_mockup_recibo.svg` | Recibo mínimo después de commit; limpiar datos al terminar/expirar el flujo. Nueva variante del ID existente. |
| `UI-TER-005_v01_mockup_captura.svg` | Captura asistida offline: trabajador autorizado, evento, motivo, actor residente, hora declarada. No impersonación ni conformidad automática. |
| `UI-OFF-001_v01_mockup_preparacion.svg` | Preparación online: alcance, vigencia, almacenamiento. 24 h es hipótesis configurable; validar servidor y almacenamiento antes de salir. |
| `UI-OFF-001_v01_mockup_vencida.svg` | Permiso vencido o no verificable: no nuevas capturas digitales; proteger cola previa, libreta y regularización. |
| `UI-OFF-002_v01_mockup_recibo_local.svg` | Acuse sólo después de escritura local exitosa, con referencia L-008 y hora declarada; pendiente de servidor. |
| `UI-OFF-002_v01_mockup_fallo.svg` | Nueva variante del ID existente: fallo local sin confirmación; preservar pendientes, reintentar mismo ID o regularizar desde libreta. Si la escritura es incierta, verificar antes de reintentar. |
| `UI-OFF-003_v01_mockup_cola.svg` | Estado de sincronización; 5 pendientes, 2 aceptados, 1 en revisión, categorías mutuamente excluyentes de ejemplo. Acuse individual, reintento con UUID estable. |
| `UI-OFF-004_v01_mockup_conciliacion.svg` | Revisión sólo por facultad explícita; hora declarada y recepción distintas, motivo y observación. Propuesta de resolución independiente, original preservado. |

## 3. Recorrido operativo

```mermaid
flowchart TD
 A[Residente autenticado y terminal autorizada] --> B[Elegir obra permitida]
 B --> C{Conexion y estado del dispositivo}
 C -->|Online| D[Captura asistida o kiosco o QR dinamico]
 C -->|Offline con paquete valido| E[Captura asistida local]
 C -->|Sin permiso verificable| F[Libreta y regularizacion]
 D --> G[Validacion de servidor y confirmacion explicita]
 G --> H[Recibo servidor tras commit]
 E --> I{Escritura local completa}
 I -->|Si| J[Acuse local pendiente]
 I -->|No| F
 J --> K[Cola con UUID persistente]
 K --> L[Recuperar red y sincronizar]
 L --> M{Acuse individual duradero}
 M -->|No| K
 M -->|Si| N[Resultado aceptado o en revision]
 N --> O[Conciliacion autorizada si corresponde]
```

- Online: la captura asistida tendrá una variante del formulario con hora de referencia y envío explícito al servidor; el mockup de este lote muestra prioritariamente la modalidad sin red. Si la respuesta online se pierde, consultar/reintentar el mismo UUID (ver mockup 01), no cambiar a offline por inferencia. Los controles del QR colectivo y kiosco sólo aparecen cuando están realmente habilitados.
- QR dinámico: mostrar únicamente desafío vigente emitido por servidor; ocultarlo ante expiración o pérdida de conexión. No basta escanear para registrar; confirmar evento explícitamente desde navegador autorizado. Validación de terminal, credencial, geolocalización puntual si política la exige y uso individual; no asumir TTL, soporte NFC o prueba infalible de presencia.
- Kiosco: el trabajador no accede a sesión, expediente o padrón del residente; no permitir atrás, recarga, autocompletar, caché o pestañas para recuperar la pantalla privada. Salida del modo terminal exige reautenticación del responsable. Identificación y recibo son temporales, sólo datos mínimos. PIN/QR/NFC offline quedan fuera del primer corte candidato hasta diseñar y validar verificadores locales seguros. El PIN no es la contraseña global de Acerca.
- Captura asistida: guardar actor, trabajador/relación, terminal, centro y versiones, motivo, tipo, UUID y hora declarada. El operador no suplanta al trabajador. La aceptación laboral es independiente; si no se autentica el sujeto, no atribuirle manifestación. No crear empleados, obras, invitaciones, permisos o geocercas offline.
- Preparación: mínima información de personal y centros autorizados, política versionada y vigencia; no guardar expedientes, contraseñas ni sesiones. El ejemplo de 24 h/8 h no fija duración ni garantía. Una revocación remota puede no conocerse sin red. Bloqueo, cambio de usuario, borrado y pérdida de dispositivo requieren tratamiento de cola; no prometer persistencia indestructible.
- Cola: conservar ID y payload en reintentos; no eliminar pendientes sin acuse individual durable y política aprobada. UI distingue estados de transporte de resultado de negocio; los dos aceptados del ejemplo no incluyen el registro en revisión. Deben contemplarse enviando, respuesta perdida, error de red, rechazo documentado y discrepancia; no asumir que el servidor conoce colas desconectadas. Si una relación/permiso cambió, no reconocer automáticamente una marca offline como jornada.
- Conciliación: acceso sólo con facultad de revisión del recurso; un residente puede ver estado limitado de sus envíos, pero no decidir resolución sin concesión expresa. Mantener hora declarada y recepción servidor, versiones y original. Proponer ajuste auditado; no reemplazar eventos, inventar firma ni modificar reportes ya confirmados. La llegada tardía puede requerir nueva versión y nuevas confirmaciones.

## 4. Jerarquía visual y seguridad

Se mantiene la estética operativa del lote 01: violeta para acción principal, superficies blancas, fondos neutros y tipografía Lato de referencia. No añadir colores de marca nuevos ni usar el marcador de compilación como token. Identificación única de organización/centro; modos restringidos no muestran controles administrativos. Verde indica confirmación explícita (identidad, aceptación del servidor u otra condición claramente nombrada); ámbar indica pendiente o incertidumbre, rojo fallo/denegación. Un acuse local se muestra ámbar aunque la escritura local haya terminado. La referencia local no se presenta como folio definitivo. En modos sin red los botones no disponibles están identificados con texto; la implementación debe usar estados accesibles y explicar alternativas. El texto de ayuda y estados no depende del color.

La acción primaria del portal es la captura asistida por las necesidades del piloto; el orden definitivo de acciones es propuesta UX, sujeto a prueba de campo. En móvil se prioriza una tarea por pantalla. Las opciones avanzadas de administración de terminales, límites, configuración de obra/placa y delegación se mantienen para el lote administrativo; no se añaden al kiosco ni al flujo frecuente del residente. Los mockups no otorgan permisos nuevos ni habilitan acceso a datos de centros ajenos.

## 5. Verificación futura de implementación

- Probar tareas con residente y trabajador en dispositivo real, 320/390 px y tablet; modo horizontal de terminal, teclado, lector de pantalla, foco, contraste y reflow. La referencia estática no certifica accesibilidad ni comportamiento responsive.
- Probar varias obras, cambio de contexto, autorización insuficiente, terminal revocada, QR expirado y red intermitente. Asegurar que QR/GET nunca registra por sí solo.
- Probar kiosco sin acceso a datos del operador, reinicio de flujo, cuenta incompatible y métodos según capacidad de navegador. No activar métodos offline no probados.
- Probar cuota/almacenamiento agotado, pérdida/reinicio, reloj no confiable, permiso vencido, acuses parciales, respuesta perdida, reintento idempotente y actualización PWA sin pérdida de cola. Mantener contingencia en libreta durante piloto.
- Probar conciliación bajo alcance explícito y no sobrescritura de originales; separar captura local, recepción, aceptación y conformidad. Medir tiempo de captura con cuadrilla y no bloquear captura real por sanciones o clasificación automática.

## 6. Evidencia y alcance

15 SVG editables (formas, texto e iconos; logo de referencia raster embebido) y 4 láminas PNG. Se comprobó sintaxis XML, renderizado a 390 × 844, límites horizontales de texto por medida tipográfica y revisión visual de las cuatro láminas. No se probaron interacciones, dispositivos físicos, geolocalización, NFC, PWA, almacenamiento local, red ni APIs. No se modificó código fuente de Acerca, bases de datos, wireframes anteriores, tokens del lote 01, infraestructura, ni documentos de trabajo de Codex. Este paquete no autoriza programación. Pendientes de diseño posterior: UI-TER-001, administración de obras/placas, ubicación y delegación, terminal horizontal, dashboard, reportes y configuración comercial. La siguiente propuesta prioriza administración de obras y dashboard del responsable.
