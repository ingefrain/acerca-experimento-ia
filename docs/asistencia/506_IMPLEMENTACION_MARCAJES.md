# 5.06 — Checado online con descansos
29-11-2026 · Implementación local autorizada; sin publicación.

## Estado y transiciones
El estado persistido pertenece a organización + relación laboral, independientemente del punto físico. La lectura autorizada del servidor determina las acciones:

| Estado | Acciones visibles y válidas | Hora mostrada |
|---|---|---|
| Sin jornada activa | Registrar entrada | Ninguna |
| Jornada activa | Iniciar descanso / Registrar salida | Entrada original |
| Descanso en curso | Finalizar descanso | Inicio del descanso activo |

Entrada abre la jornada; iniciar/finalizar descanso conserva su entrada; finalizar descanso regresa a jornada activa; salida cierra. Se permiten varios descansos y jornadas sin descansos. No se cierra ni cambia el estado por medianoche, duración, horario o traslado. Cada evento mantiene su propio centro, punto, placa, política y asignación históricos. Otro punto/obra exige autorización vigente.

Las declaraciones autenticadas incompatibles se conservan con comprobante pending_review y no cambian los punteros ni la revisión válida. Un rechazo técnico por credencial revocada, relación/punto sin autorización o CSRF no constituye una ausencia. La validación del servidor sigue operando aunque se envíe una acción que la pantalla no ofrece.

## Persistencia y concurrencia
000018 se conserva intacta. La nueva 000019 amplía kind a entry/break_start/break_end/exit y agrega break_command_id al estado, su FK compuesta y CHECK de jornada abierta. No agrega tablas. Los originales, comprobantes y auditoría siguen inmutables. [Contrato de datos](MODELO_503_A_506.md).

Idempotencia por organización + empleado + UUID, independiente de credencial, con digest del contenido: un reintento devuelve el mismo original bajo autorización vigente; contenido diferente produce 409. El contexto firmado liga el formulario a su asociación. No hay fan-out entre relaciones.

Se conserva el orden de bloqueos del motor: titular, concesión, asociación, identificador, empleado, credencial, periodo, centro, punto, placa/asignación, política/asignación y estado. No se bloquea globalmente la organización para un marcaje ordinario. Estado y original se guardan en una transacción; el comprobante se devuelve después del commit.

## Interfaz y reintentos
Una única relación vigente autorizada para el punto se selecciona automáticamente; varias requieren elección explícita. Se consulta el servidor antes de ofrecer acciones y después de cada registro. El POST conserva receipt_url y devuelve state_url para mostrar el estado actualizado y acceso al comprobante.

El cliente conserva el comando pendiente exacto en sessionStorage, con UUID y payload. Un resultado desconocido bloquea nuevas acciones y permite reintentar ese mismo comando. Cada reintento oculta la opción de iniciar otro; sólo un rechazo técnico conocido vuelve a ofrecerla expresamente. Una respuesta exitosa sin comprobante también se considera desconocida. No se registra offline.

Dos acciones usan una fila de dos columnas iguales, altura mínima de 48 px y separación uniforme. Se comprobó a 320 y 390 px; sólo a 279 px o menos se apilan. Una acción ocupa todo el ancho. Se eliminó el margen/min-width del body que provocaba desbordamiento a 320 px.

## Uso del trabajador
1. Abrir la placa, comprobar lugar y relación; cuando hay una única válida no se pide seleccionarla.
2. Sin jornada activa, registrar entrada y esperar confirmación.
3. Con jornada activa, iniciar descanso o registrar salida.
4. Durante descanso, finalizarlo; vuelve a estar disponible descanso/salida.
5. Si se pierde la respuesta, usar Reintentar sin crear otro comando. La interfaz recupera el comprobante original.
6. Consultar el historial con sesión personal. Cerrar esa sesión no revoca la credencial laboral; una revocación expresa sí impide futuros marcajes/reintentos.

Rutas conservadas: GET /laboral/{org}/checar/{plate}, POST /laboral/{org}/checar, /comprobantes/{command}, /historial. El historial exige autenticación personal; marcaje y comprobante limitado admiten la credencial laboral.

## Validación y límites
[Informe actualizado](AJUSTE_CHECADOR_DESCANSOS_506.md): SQLite focalizada, PostgreSQL 18.7 aislado, carreras, actualización 61→80, recuperación compatible, restauración y navegador Laravel real. Las cifras y sellos del cierre anterior de entrada/salida son históricos.

No incluye cálculos de horas, descuentos, tolerancias, clasificación del descanso, horarios, geocercas, QR dinámico, corrección de originales ni resolución automática de incidencias. No se publicaron DEMO/producción ni se migraron bases habituales.
