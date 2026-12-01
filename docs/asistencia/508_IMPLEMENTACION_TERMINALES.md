# 5.08 — Terminales online y captura asistida: implementación local

29-11-2026. **Implementado localmente, sin publicación.** Reutiliza la propuesta 5.08, decisiones D-019/033/040/045–047/055/056 y mockups de residente/terminal. Los controles de cola/preparación offline de esos mockups no se presentan como disponibles.

## Persistencia e identidad

Migración aditiva `2026_11_29_000023_create_labor_terminals.php`: cinco tablas: `labor_terminals`, `labor_terminal_pins`, `labor_terminal_challenges`, `labor_terminal_contexts`, `labor_terminal_captures`. Nueva columna `capture_method` en los originales, con valor personal para originales anteriores. La migración conserva sus bytes anteriores, FK, índices y triggers propios y dependientes, incluyendo 5.09. Operación transaccional en PostgreSQL y reconstrucción SQLite con FK restauradas/verificadas. Sin cambios en migraciones previas ni rollback automático de evidencia.

Se permite identidad personal nula únicamente según CHECK de modalidad: personal/QR dinámico mantienen cuenta, vínculo y credencial; PIN identifica trabajador sin inventar cuenta ni vínculo; asistida conserva al responsable como autor real y no usa un vínculo personal ajeno. Las capturas referencian original/empleado por FK compuesta y quedan inmutables. La identidad de la terminal (lugar, autor, modalidad, secreto) tampoco puede reescribirse; sólo revocarse. Cambiar de lugar requiere una nueva terminal.

`LaborAttendance::execute` es el **único motor**: resuelve credencial personal o principal de terminal mediante servicios autorizados, bloquea relación, recupera UUID previo, revalida centro/placa/autoridad, evalúa geografía, conserva original/captura/horario y aplica el mismo autómata. No hay impersonación ni segundo motor de estados. La misma jornada/bolsa continúa entre modalidades y obras.

## Operación y facultades

`terminal.operate`: activar/revocar dentro de patronal/centro permitido. `terminal.assist`: además, alcance del empleado y motivo. `terminal.pin`: establecer/revocar factor laboral por patronal/empleado; el formulario de preparación lo ofrece sólo a quien tiene esta facultad, no al residente por el mero acceso al kiosco. Revocar ante pérdida del dispositivo. Autoridades y su cadena se reevalúan en cada operación.

Terminal online: ocho horas de vigencia local inicial; secreto aleatorio almacenado como hash. Cookie HttpOnly, SameSite Strict y Secure en HTTPS; el kiosco usa cookie propia y cierra/invalida la sesión administrativa. La restricción transversal `LaborKioskIsolation` bloquea otras rutas mientras permanece en modo compartido. Borrar la cookie no recupera la sesión del residente. Salir exige su contraseña, revoca la terminal y elimina exactamente la cookie host/ruta raíz; luego exige login nuevo. No se muestran expedientes ni menús administrativos en el kiosco. El uso físico debe ser supervisado; una página ya observada en otra pestaña no puede borrarse retrospectivamente.

## Tres modalidades

**QR dinámico:** desafío colectivo aleatorio, sólo hash en servidor, atado a terminal y asignación de placa. 30 segundos iniciales, configurable 15–120 s al activar. Varios trabajadores utilizan el mismo QR con sus propias credenciales; escanear sólo navega, no registra. Un mismo trabajador/evento no consume dos comandos distintos del mismo desafío. Recuperar un UUID ya confirmado conserva su recibo aun después del vencimiento; una marca nueva requiere desafío vigente y terminal autorizada. No es prueba de presencia por sí mismo; NFC continúa siendo una URL compatible, sin implementación de Web NFC.

**Número/PIN:** seis dígitos iniciales, hash lento separado de User; nunca se guarda PIN en sesión/DOM después de identificar ni en logs de validación. Límite inicial: cinco fallos por número en cinco minutos (se limpia al identificar correctamente), 120 solicitudes por terminal y 300 por IP en cinco minutos, además del throttle HTTP. Respuesta genérica para número/PIN incorrecto. La selección automática resuelve relación única; si hay varias autorizadas pide seleccionar y volver a identificar. Contexto de una acción: dos minutos, sólo una declaración. Cancelar, cambiar de trabajador o identificar de nuevo caduca el contexto anterior; un contexto consumido sólo recupera el mismo UUID, no emite otro.

**Asistida:** residente autenticado, terminal portátil propia y facultad específica sobre el trabajador. Motivo obligatorio; recibo y `labor_terminal_captures` distinguen sujeto y autor. No se modifica asociación, privacidad ni aceptación personal. Admite trabajador sin teléfono; no requiere fabricar credencial personal.

Tras confirmación se limpian nombre/acciones/contexto y se muestra brevemente el comprobante; su texto desaparece a los 12 segundos. Si no hay respuesta, la interfaz conserva el comando y bloquea al siguiente trabajador hasta recuperarlo o atender un rechazo técnico confirmado. SessionStorage contiene sólo el intento online pendiente, nunca PIN ni autorización offline. El historial personal sigue mostrando los hechos de la relación cuando el titular tenga acceso legítimo.

## Rutas locales

Bajo `/laboral/{org}/terminal`: `administrar`, `activar`, `/` portátil, `qr` (POST), `qr/{token}` (GET), `asistir`, `marcar`, `limpiar`, `pin`, `{terminal}/revocar`; kiosco: `kiosco`, `kiosco/identificar`, `kiosco/marcar`, `kiosco/limpiar`; salida `salir` GET/POST. GET no crea marcajes. Rutas y errores sin caché; POST conserva protección de origen/CSRF existente. `ATTENDANCE_TERMINALS_ENABLED=false` por defecto, junto con gates laborales previos.

## Validación

SQLite/PostgreSQL local: ciclo con varios descansos, contexto de un uso, respuesta perdida, expiración, PIN cambiado/revocado, terminal/cadena revocada, alcance por centro, aislamiento de organizaciones, QR colectivo, aceptación personal intacta, identidad original protegida y actualización 82→84. Concurrencia PostgreSQL: dos peticiones del mismo UUID, revocación de terminal, rotación de PIN y entrada personal frente a entrada en kiosco. Integración nocturna 5.09: entrada personal, descanso compartido, regreso en otra obra, salida real tardía y misma bolsa.

Recorrido real de navegador con ubicación ficticia: QR, asistida, PIN, cuatro anchos, bloqueo administrativo, cancelación, GPS denegado y respuesta interrumpida **después del commit**, recuperada con el mismo UUID. La eliminación de cookie al salir se verificó también en los atributos de respuesta y en el formulario de login posterior.

Resultados y rutas de evidencia en [consolidado](AVANCE_LOCAL_507_508.md). Pendientes: prueba física supervisada, PostgreSQL 18.7 exacto, proximidad de dos dispositivos, identificación personal QR/NFC dentro del kiosco como modalidad adicional, y tratamiento posterior de incidencias. **Offline no está implementado.** Ver [propuesta separada](AT_OFF_01_PROPUESTA_TECNICA.md).
