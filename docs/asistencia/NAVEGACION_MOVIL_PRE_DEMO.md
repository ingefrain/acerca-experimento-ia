# Navegación responsive del portal personal
29-11-2026 · Validada localmente antes del commit de DEMO.

El layout compartido usa menú nativo desplegable hasta 767 px: logotipo a la izquierda, control de 48 px a la derecha, cerrado por defecto. Contiene icono y texto para Mi perfil, Mis organizaciones, Mi expediente, Mi cuenta y Cerrar sesión, conservando los flags y permisos existentes. Los accesos adicionales de gestión sólo aparecen para quienes ya podían utilizarlos. Invitados conservan únicamente Iniciar sesión. Desde 768 px permanece la navegación horizontal original.

No cambiaron autenticación, rutas, permisos, motor de marcajes ni las 19 migraciones. El menú de administración no se modificó. El marcador continúa #0369A1 ⏱️ según el paquete aprobado.

## Accesibilidad y contenido
details/summary aporta semántica y estado expandido nativos. El nombre accesible es Menú personal; aria-controls identifica la navegación. Los iconos decorativos usan aria-hidden. Enter/Espacio abren, Tab recorre enlaces, Escape cierra y devuelve el foco; el toque exterior cierra. Al navegar, volver por historial o cambiar a escritorio permanece cerrado. No se usa un menú ARIA de aplicación ni se atrapa el foco.

El checador reduce márgenes y tamaños secundarios exclusivamente en móvil. Sus acciones siguen dependiendo del servidor; mantienen ancho/altura iguales y una sola fila cuando hay dos. Las acciones de jornada activa terminan a 493 px de altura en 320 px y a 420 px en 390 px, dentro del viewport de prueba de 844 px.

## Evidencia nueva
- SQLite memoria: **45 pruebas / 783 aserciones**, sin fallos, 24,118 s. [Salida — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). La expectativa de un único logout se sustituyó por dos variantes responsive, comprobando CSRF en ambas; se conservan aislamiento y flags.
- Navegador Edge conectado a Laravel real: **24 comprobaciones y 54 capturas**, a **320, 390, 768 y 1440 px**, sin desbordamiento. [Recorrido — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- Se probaron teclado real enviado por CDP, árbol de accesibilidad con estado expandido, toque, navegación de los cuatro destinos y logout móvil. También aviso, vinculación supervisada, cuatro eventos, múltiples descansos, comprobantes, historial, pérdida de respuesta/reintento del mismo UUID y continuidad laboral tras logout.
- Al repetir sobre el fixture anterior se alcanzó el cupo de dos navegadores; el arnés usa el reemplazo explícito ya disponible para una vinculación ficticia. No se amplió el límite ni se cambió la autenticación.
- No se repitió PostgreSQL ni la auditoría general por un cambio exclusivamente de presentación. Sus pruebas de backend/esquema siguen vinculadas a código sin cambios.
- No equivale a prueba física iOS/Android ni a uso humano de todas las combinaciones de lector de pantalla.

## Capturas principales
| Vista | 320 px | 390 px | 768 px | 1440 px |
|---|---|---|---|---|
| Menú cerrado/escritorio | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Menú abierto | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | Navegación horizontal | Navegación horizontal |
| Jornada activa | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Imagen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |

## Paquete y publicación
Se conservan **137 archivos**, 19 migraciones pendientes y contrato **61→80**. Sólo varían portal.css, layouts/employee.blade.php y labor/flow/mark.blade.php respecto al paquete aceptado de descansos. Las pruebas y documentos quedan fuera de ese commit operativo de 137 archivos, al igual que Telegram y cambios ajenos.

El manifiesto de fuente validada se mantiene en CHECADOR_PAQUETE_CANDIDATO.json. CHECADOR_PAQUETE_GIT.json registra por separado los blobs esperados después de la única transformación permitida: CRLF→LF impuesta por .gitattributes. 89 archivos requieren esa normalización; el verificador rechaza cualquier otro cambio. Se guardaron los manifiestos anteriores con sufijo PRE_NAV. Los sellos anteriores de presentación no se usan para este layout.

owner-publish-checador.ps1 exige índice vacío, agrega exclusivamente la lista cerrada de rutas, verifica los blobs antes/después del commit y sólo después permite push. Es el propietario quien lo ejecuta. No se ejecutó add/commit/push desde Codex.

Telegram: incidencia **resuelta por confirmación del propietario**, quien identificó y autorizó el hook Stop en Codex. [Cierre](../operacion/TELEGRAM_REVISION_STOP_20261129.md). No se enviaron pruebas ni se incorporó código de Telegram al paquete.
