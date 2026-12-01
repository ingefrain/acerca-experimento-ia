# Ajuste del checador móvil y ampliación de descansos 5.06
29-11-2026 · Entrega local. Repositorio original C:/xampp/htdocs/acerca/site. Sin commits, push, publicación ni migraciones sobre bases habituales.

## Resultado
Implementado el ciclo entrada → descanso → regreso → salida, con múltiples descansos o ninguno. El estado se persiste por relación laboral y se consulta con autorización del servidor. No cambia por medianoche, horario, duración ni obra. Un nuevo punto requiere sus permisos vigentes y cada original conserva su contexto histórico.

La pantalla muestra exclusivamente entrada cuando no hay jornada; descanso/salida cuando está activa; finalizar descanso cuando existe uno activo. Indica estado y hora de entrada/inicio del descanso. Una única relación válida se selecciona automáticamente; varias mantienen selección explícita. Después del POST se consulta de nuevo el estado y se ofrece el comprobante.

Se conservan originales inmutables, comprobantes, auditoría, idempotencia, aislamiento y bloqueos. Una declaración autenticada incompatible se guarda pendiente de revisión sin modificar el estado válido. Las restricciones del servidor operan aunque se envíe una acción que no tenga botón.

El comando pendiente se conserva exactamente ante pérdida de respuesta. La prueba real interrumpió la respuesta después de que Laravel guardara un descanso: el reintento con el mismo UUID recuperó su comprobante. También se comprobó un rechazo CSRF previo: si el siguiente reintento queda incierto, se oculta de nuevo la opción de crear otro comando. Respuesta exitosa sin comprobante se trata como desconocida.

## Archivos y esquema
- LaborAttendanceState y LaborAttendance: matriz de acciones/transiciones, estado persistido, eventos y concurrencia.
- LaborAttendanceController y vistas mark/receipt/history: selección autorizada, estado, horas, confirmación y cuatro etiquetas de eventos.
- mark.js, flow.css y portal.css: reintentos, botones y corrección del desbordamiento del body.
- Nueva migración 2026_11_29_000019_extend_labor_attendance_breaks.php: kind varchar(16) y CHECK de cuatro eventos; break_command_id, índice/FK compuesta y CHECK de jornada abierta. No crea otra tabla ni modifica 000001–000018; sus 18 hashes previos se cotejaron.
- Marcador local: **#0369A1 ⏱️**. No se publicó ni se afirma una comprobación visual del sidebar remoto.

En SQLite, la ampliación reconstruye atómicamente las dos tablas conservando originales, IDs, índices y triggers; comprueba FK antes de commit y restaura su pragma. En PostgreSQL utiliza ALTER en su propia transacción. down se rechaza para proteger evidencia. [Contrato](MODELO_503_A_506.md) y [procedimiento del trabajador](506_IMPLEMENTACION_MARCAJES.md).

Rutas conservadas: GET /laboral/{org}/checar/{plate}, POST /laboral/{org}/checar, /comprobantes/{command}, /historial. La sesión personal y la credencial laboral conservan sus límites.

## Pruebas de esta ampliación
| Comprobación | Resultado | Evidencia |
|---|---:|---|
| SQLite :memory:, regresión focalizada | 45 pruebas / 780 aserciones, sin fallos | [Salida — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| PostgreSQL 18.7, integración del candidato | 197 / 2595, sin fallos | [Recibo — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| PostgreSQL 18.7, concurrencia | 16 / 125, sin fallos | [Recibo — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Extensión atómica 61→80 y adaptadores | 28 pruebas, sin fallos; efectos de host simulados | [Salida — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Notificador autónomo, sin transporte real | 18 pruebas, sin fallos | [Salida — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Edge con Laravel HTTP real | 19 comprobaciones, 24 capturas, sin desbordamiento | [Recorrido — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |

Las pruebas incluyen todos los estados/transiciones incompatibles, varios descansos, jornada sin descanso, jornadas nocturnas y cambio autorizado de obra; contexto histórico y registros anteriores; mismo UUID/payload y UUID con contenido diferente; revocación; carreras entre dos inicios, dos regresos y descanso/salida. Se conservan las pruebas de dos organizaciones, autorización, vinculación y recorridos 5.03–5.06. La expectativa anterior que impedía una salida explícita al día siguiente se sustituyó por la regla autorizada, manteniendo el rechazo de una obra sin permiso.

197 + 16 = **213 pruebas PostgreSQL / 2720 aserciones**. No se repitió la auditoría general. Las 1393 pruebas del informe anterior son evidencia histórica, no un resultado nuevo.

La última modificación exclusiva de mark.js se verificó en el recorrido real, después de la regresión PHP. [Inventario de esa regresión — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) y [candidato final sincronizado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) difieren únicamente en ese JavaScript; los hashes PHP/SQL/CSS coinciden. Los 137 hashes del paquete final fueron cotejados nuevamente. No se reutilizan sellos anteriores para este candidato.

## Capturas reales y medidas
[Galería de los tres estados a ambos anchos](GALERIA_DESCANSOS_506.html). Son capturas del navegador conectado a Laravel y SQLite temporal con datos ficticios, no mockups ni respuestas simuladas.

| Estado | 390 px | 320 px |
|---|---|---|
| Sin jornada | [Sólo entrada — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Sólo entrada — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Jornada activa | [Descanso + salida — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Descanso + salida — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Descanso en curso | [Sólo finalizar — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [Sólo finalizar — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |

Medición DOM de jornada activa: a 390 px ambos botones de 127,91 × 48 px; a 320 px, 92,91 × 60,28 px. Misma coordenada vertical, separación de 9,59 px y ancho/altura iguales. El texto se distribuye en dos líneas a 320 px. Una sola acción ocupa el ancho disponible. El fallback a una columna se limita a 279 px o menos; no se activa en ninguno de los anchos solicitados. Las seis capturas principales se inspeccionaron visualmente.

## Actualización, recuperación y paquete
[Ensayo exacto — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): **61→80 con 19 migraciones**, 0,350 s de fase incremental (0,324 s de primitiva DDL) sobre datos sintéticos; 000019 tomó 4,32 ms. No es tiempo de mantenimiento ni estimación bajo carga real. Se preservaron sesión legacy y hash de contraseña; se rechazó contenido alterado, ejecutor concurrente y repetición sobre esquema ya migrado. Se restauraron los timeouts.

[Recuperación compatible — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): mismo código candidato, identidad habilitada, funciones laborales apagadas, login/dashboard personal comprobados. El código publicado anterior no es recuperación general después de habilitar identidad nueva. No se ejecutó down ni recuperación sobre un entorno comercial.

[Restauración sintética — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): 103 tablas, 90 secuencias, 1349 restricciones, 11 triggers y 11 funciones; recuentos iguales. Esta prueba valida estructura y fixture de actualización, no un respaldo comercial poblado. La conservación de originales y estado laboral anteriores se prueba separadamente con LaborBreakMigrationTest en ambos motores.

Se actualizaron el [plan de publicación](../operacion/PUBLICACION_DEMO_CHECADOR.md), [paquete de 137 archivos — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [hashes del ejecutor — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) y [plantilla 61→80 — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). El SHA candidato continúa NULL; template_only=true y authorization_granted=false. No se instalaron las herramientas en DEMO ni se activó ninguna release. Se excluyen los cambios pendientes ajenos de Telegram.

Ambos clústeres privados 18.7 se apagaron y retiraron con verificación de identidad/ruta; [integración — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [actualización — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Se conservaron las evidencias. Se cerraron también PHP 8797 y Edge 9239 dedicados a la revisión. No se alteraron clústeres comerciales, PostgreSQL 14, servicios de respaldo ni notificaciones.

El laboratorio SQLite ficticio queda privado para consulta en C:/Users/ing_e/AppData/Local/Temp/acerca-review-324378aadf15/manifest.json. Puede reabrirse desde el repositorio original con python scripts/labor-review/review.py serve --manifest seguido de esa ruta. No imprimir su contenido ni credenciales en logs. No se migró una base habitual.

## Telegram y pendientes antes de DEMO
Actualización posterior: el propietario confirmó que las notificaciones funcionan tras autorizar el hook Stop en Codex. Incidencia resuelta; el diagnóstico siguiente es histórico.
[Diagnóstico completo y pasos de recuperación](../operacion/TELEGRAM_REVISION_STOP_20261129.md): configuración autónoma habilitada, sin evidencia de nuevas entregas Stop. Primera hipótesis: carga/confianza del hook o contexto del cliente Codex; después, campos descartados o arranque/permisos. Token/red siguen sin comprobar. No hay causa única demostrada. Laravel no emite Stop; esta integración depende del entorno Codex y del notificador autónomo. No se enviaron mensajes ni se cambiaron hooks/configuración/remotos.

Pendiente para publicar: aceptación y autorización separada del paquete nuevo, commit del propietario y cotejo de su SHA, preflight real de DEMO (identidad/datos/locks/permisos), sellado de candidata y recuperación con esquema 80 y cachés autorizadas, clics Plesk del propietario, monitor independiente y medición de las dos activaciones. Después, prueba física HTTPS en iOS/Android y perfiles reales. Edge local no demuestra cámara, apertura externa o persistencia de cookies en dispositivos.

No se implementaron 5.07/5.08, horarios, cálculos de horas, descuentos, tolerancias ni clasificación remunerada de descansos. Las incidencias siguen pendientes de revisión humana. La entrega termina antes de publicar.
