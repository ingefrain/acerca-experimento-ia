# ACERCA Asistencia — Recorridos de checado personal y terminal portátil

**Versión:** 0.1 · **Estado:** wireframes de baja fidelidad candidatos para revisión, sin autorización de implementación. **Destino:** `docs/asistencia/02_WIREFRAMES_CHECADO_TERMINAL.md`. Complementa el inventario V05, el recorrido de incorporación y la adenda D-048–050. Todos los datos son ficticios; no se usa el logo real de CPQ ni se generan QR válidos. Los 19 SVG de 390 × 844 son gráficos vectoriales estáticos importables a Figma, no prototipos funcionales. La terminal QR se ilustra en formato vertical adaptable a teléfono/tableta; una versión horizontal deberá diseñarse después.

## 1. Decisiones de alcance y dependencias

D-019: NFC/QR fijo, geolocalización configurable, terminal compartida y QR dinámico en MVP. D-031: una o varias obras asignadas o cualquier obra activa autorizada según política. D-032: descansos fijos y acumulativos, avisos configurables. D-033: número/PIN, credencial QR/NFC y captura asistida. D-041–043: administración crea obra, residente configura, placa reutilizable e historial, límites de radio administrados. D-044: Web Push compartido en MVP. D-045–047: dispositivo del residente como terminal/kiosco, captura offline inicialmente sólo allí, vigencia configurable con hipótesis de 24 h. D-050: activación sin segunda aprobación; no altera D-015 ni identidad de captura.

Actualización de estado: DA-01A fue aceptado con validación local SQLite/PostgreSQL 18.6; DA-01B implementó identidad, incorporación y recuperación en laboratorios aislados. Consultar los informes DA01A_IMPLEMENTACION.md y DA01B_IMPLEMENTACION.md. Ninguna pantalla de captura o terminal de este documento fue implementada por esos incrementos. Las pantallas de este paquete dependen de los incrementos de identidad laboral, vinculación, centros, captura, terminal, descansos y AT-OFF-01. No adelantar código por tener SVG. No equiparar permiso organizacional actual con delegación por centro.

## 2. Recorrido personal: NFC/QR fijo y dinámico (FL-06/07/09/11/18)

```mermaid
flowchart TD
 A[Escanear QR o acercar NFC] --> B[GET: resolver punto y versión o desafío]
 B --> C{Punto vigente y credencial laboral válida?}
 C -->|No| D[Vincular o alternativa autorizada]
 C -->|Conflicto de cuenta| E[Resolver identidades sin checar]
 C -->|Sí| F[Mostrar centro y evento sugerido]
 F --> G{Geolocalización exigida?}
 G -->|Sí| H[Solicitar muestra puntual]
 H --> I{Resultado compatible?}
 I -->|No o indeterminado| J[Reintento o incidencia y alternativa]
 I -->|Sí| K[Confirmación explícita]
 G -->|No| K
 K --> L[POST con clave idempotente]
 L --> M{Servidor verifica y confirma commit?}
 M -->|Sí| N[Recibo con folio y hora servidor]
 M -->|Rechazado o incierto| J
 M -->|Respuesta perdida| O[Resultado desconocido]
 O --> P[Consultar o reintentar misma solicitud]
 P --> M
```

Reglas de interfaz y contrato candidato:

- Reconocer al navegador por cookie de asistencia; nunca por el QR ni por el nombre/número. La sesión convencional puede estar cerrada; si pertenece a persona distinta de la credencial, detener y resolver. No autorizar datos privados ni historial completo con cookie laboral. Sólo información mínima para seleccionar evento, estado actual y recibo inmediato. Reportes abren portal autenticado.
- Sugerir el siguiente evento a partir del estado conocido (propuesta de UX, no ejecutar automáticamente); permitir cambiar a un evento real o informar omisión. La acción principal de botón constituye intención inequívoca de checar; no marcar por GET, previews, push, carga, foco, QR escaneado o reloj. Conservar idempotencia y semántica de evento por relación; ante pérdida de respuesta no enviar un evento nuevo a ciegas. El servidor conserva recepción real y zona; el reloj visible es sólo referencia hasta el recibo.
- Geolocalización únicamente si política lo exige; validación en backend de coordenadas, precisión, frescura y versión de política. Estados: compatible, fuera, indeterminada, denegada, timeout, no disponible. No ampliar radio automáticamente. Validación previa mostrada en UI es provisional y se revalida con la solicitud confirmada. Para QR dinámico, terminal y empleado envían sus muestras separadamente; comparar terminal-centro, empleado-centro y empleado-terminal según política. No afirmar presencia infalible. Si ubicación falla, conservar intento autenticado cuando se recibió, ofrecer revisión/alternativa; no marcar falta automáticamente. Proteger datos personales y no mantener rastreo.
- QR dinámico colectivo: token temporal emitido por servidor, uso individual controlado por relación/evento, varios empleados pueden usarlo en ventana vigente. UI muestra vencimiento y oculta QR al vencer/desconectar; QR ilustrado no funcional. No emitir desafío offline. TTL y polling no quedan fijados por ejemplos. Revalidar terminal, versión y asignación de placa; si una placa se movió, no atribuir formulario antiguo al nuevo destino.
- Descanso: estado atenuado accesible, contador y saldo provisionales. Ejemplo: 20 min cerrados + 27 min 36 s abiertos = 47 min 36 s, saldo 12 min 24 s sobre bolsa de 60. La política de 60 min es ejemplo, no una obligación legal ni default de CPQ. Aviso de saldo agotado no cierra intervalo ni impide registrar regreso; distinguir pausa observada de tiempo computable. Salida con descanso abierto, marca omitida, exceso o evento inesperado genera incidencia sin inventar hechos. Avisos push/correo son auxiliares, entrega no garantizada.
- Traslado FL-29: conservar una jornada por relación aunque cambie centro; mostrar destino y validar autorización. No crear una salida/entrada por cambio de obra; marcar traslado específico sólo si producto decide habilitarlo. No convertirlo en descanso. Conservar centro/versión de cada evento.

## 3. Recorrido del residente: kiosco, captura asistida y preparación offline (FL-08/25/26/27/28)

```mermaid
flowchart TD
 A[Residente autorizado selecciona centro] --> B{Modo de operación}
 B -->|Kiosco compartido| C[Identificar trabajador por método habilitado]
 C --> D[Confirmar evento sin sesión personal persistente]
 B -->|Asistida| E[Seleccionar trabajador y motivo; actor residente]
 E --> F[Confirmar captura explícita]
 D --> G{Servidor disponible?}
 F --> G
 G -->|Sí| H[Validación y commit]
 H --> I[Recibo servidor y limpiar estado]
 G -->|No| J{Método offline autorizado y paquete vigente?}
 J -->|No| K[Libreta y regularización]
 J -->|Sí| L[Guardar UUID, hora local y evidencia mínima]
 L --> M{Escritura local completada?}
 M -->|No| K
 M -->|Sí| N[Recibo local pendiente; limpiar vista]
 N --> O[Conservar cola; sincronizar con red]
 O --> P{Acuse individual duradero?}
 P -->|No| O
 P -->|Sí| Q[Recibido o en revisión según resultado]
 Q --> R[Conciliar y recalcular versiones]
```

### Seguridad y minimización

- El residente puede usar su teléfono como terminal autorizada. Permiso específico y centro/relación vigentes; no otorgar administración global ni impersonar al empleado. Kiosco debe aislar privilegios del residente: al entregar el teléfono no mostrar listados, sesiones, credenciales ni administración; al salir exigir reautenticación. Evitar que un trabajador acceda a capturas de otro mediante botón atrás, caché, autocompletar o tabs. El modo asistido exige actor autenticado/autorizado o paquete local válido con controles diseñados, motivo, identidad laboral del sujeto y origen. Si la identidad del trabajador no se autentica, marcar manifestación pendiente, no fingir que firmó.
- Kiosco online admite número/PIN y credencial personal QR/NFC según lectores compatibles y política. Sin conexión, el alcance aprobado es terminal del residente, no captura personal en teléfonos de trabajadores. Propuesta conservadora: primer prototipo offline de captura asistida; PIN/QR/NFC offline sólo habilitados después de diseñar y validar verificadores, protección contra abuso y credenciales locales (sin PINs en claro ni contraseña global). No asumir Web NFC universal. El QR colectivo exige red; no genera retos válidos offline.
- Preparar con Internet: autorizar dispositivo, descargar app shell y mínimo de trabajadores, identificadores, centros, asignaciones y política versionada; caducidad de servidor con hipótesis 24 h configurable. No renovar localmente, no crear empleados/cuentas, no emitir invitaciones, modificar geocercas ni permisos sin conexión. Si el reloj se manipula o retrocede, el paquete se pierde, vence o no se puede verificar, usar contingencia; el diseño técnico de tiempo y seguridad sigue pendiente. Revocación remota no se conoce inmediatamente sin red: registrar ese riesgo y conciliar al regresar. No confiar en información stale como autorización actual.
- IndexedDB es candidato para cola local; comparar alternativas en AT-OFF-01. Service Worker/manifest coordinados con AT-NOT-01; app shell separado de respuestas privadas y datos de tenant. No guardar reportes privados, contraseñas, cookies de sesión en DB local ni tokens ajenos. Aislar por dispositivo/cuenta/organización, minimizar datos, proteger al bloquear, cerrar sesión/cambiar titular sin borrar capturas pendientes inadvertidamente. Si falla almacenamiento o dispositivo, libreta de contingencia y regularización. No prometer almacenamiento indestructible.
- Captura local registra UUID persistente, empleado/relación, actor real, terminal, obra y versión de asignación/política, hora declarada, última referencia temporal del servidor, motivo y evidencia mínima necesaria. No registrar hora del servidor ficticia. No mostrar recibo local hasta escritura completa. Un acuse local no es recibo servidor ni conformidad. Mantener cola y UUID al reintentar; sincronizar por lotes con acuse individual duradero. Si autorización, hora, secuencia o duplicado semántico entran en conflicto, servidor preserva intento para revisión autorizada y no lo reconoce automáticamente. Resolver con ajuste independiente; no alterar original. No purgar locales sin acuse y política; distinguir error de red, recibido, aceptado y pendiente de revisión. Manifestaciones previas de jornada conservan su versión, no se transfieren a una nueva.
- En CPQ hay un residente y varias obras; un solo teléfono no cubre simultáneamente varios sitios. No prometer continuidad para todos sin plan de responsables suplentes u otras alternativas autorizadas. Seguir usando libreta en piloto como contingencia.

## 4. Inventario y trazabilidad de los SVG

Todos los archivos están en `ux/wireframes/checado/` o `ux/wireframes/terminal/`. Mantener IDs de inventario; el sufijo identifica variante, no pantalla nueva.

| Archivo | Actor | Requisitos / flujo | Estado representado |
|---|---|---|---|
| UI-CH-001_v01_entrada.svg | Empleado | RF-MAR-001/002, RF-VIN-002; FL-06/07 | Entrada sugerida, contexto y confirmación |
| UI-CH-001_v01_eventos.svg | Empleado | RF-MAR-002, RF-INC-001; FL-11/20 | Selección de evento y omisión |
| UI-CH-001_v01_sin_vincular.svg | Empleado | RF-VIN-001/002/003; FL-05/06/10 | Navegador no autorizado o conflicto |
| UI-CH-002_v01_solicitud.svg | Empleado | RF-GEO-001/002; FL-09 | Solicitud puntual de ubicación |
| UI-CH-002_v01_indeterminada.svg | Empleado | RF-GEO-001, RF-INC-001; FL-09/11 | Precisión insuficiente y alternativa |
| UI-CH-003_v01_confirmado.svg | Empleado | RF-MAR-001, RF-AUD-001; FL-06/07 | Folio tras commit; no equivale a conformidad |
| UI-CH-003_v01_sin_respuesta.svg | Empleado | RF-MAR-001/003, RF-INC-001; FL-18 | Resultado desconocido, retry idéntico |
| UI-DES-001_v01_abierto.svg | Empleado | RF-DES-001/002, RF-NOT-001; FL-20/21 | Descanso acumulativo abierto |
| UI-TER-002_v01_vigente.svg | Terminal | RF-TER-001, RF-GEO-002; FL-07 | QR colectivo vigente |
| UI-TER-002_v01_vencido.svg | Terminal | RF-TER-001, RNF-DIS-01; FL-07/18 | QR oculto, renovación o alternativa |
| UI-TER-004_v01_inicio.svg | Residente | RF-TER-003; FL-25 | Centro, alcance y estado offline |
| UI-TER-003_v01_identificacion.svg | Trabajador | RF-TER-002; FL-08/25 | Identificación número/PIN o credencial |
| UI-TER-003_v01_confirmacion.svg | Trabajador | RF-TER-002, RF-MAR-001; FL-08 | Confirmar y limpiar estado |
| UI-TER-005_v01_captura.svg | Residente | RF-TER-002/003, RF-OFF-002; FL-25/27 | Captura asistida, autor y hora local |
| UI-OFF-001_v01_preparacion.svg | Residente | RF-OFF-001, RNF-OFF-01; FL-26 | Preparación, alcance y vigencia |
| UI-OFF-002_v01_recibo_local.svg | Residente/trabajador | RF-OFF-002; FL-27 | Guardado local sin recibo servidor |
| UI-OFF-003_v01_cola.svg | Residente | RF-OFF-003, RNF-OFF-02; FL-28 | Pendientes, acuses, conflicto |
| UI-OFF-004_v01_conciliacion.svg | Responsable autorizado | RF-OFF-004, RF-ACL-001; FL-28/13 | Conflicto, evidencia y resolución |
| UI-OFF-001_v01_vencida.svg | Residente | RF-OFF-001/002; FL-26/27/18 | Paquete vencido, libreta, cola preservada |

## 5. Estados adicionales obligatorios antes de mockups

- Punto cerrado/reasignado; QR inválido o vencido; sesión/cookie discordante; credencial revocada; baja laboral; ubicación denegada, fuera de radio o caducada; tiempo de espera; intento registrado como incidencia; mismo folio por reintento; conflicto por clave repetida con payload diferente. No usar un único mensaje de error para estados semánticamente distintos.
- Kiosco online: PIN erróneo/limitado, credencial revocada, lector no disponible, estado de entrega de dispositivo, reautenticación para salir. Asistida: trabajador fuera de ámbito, motivo requerido, autorización pendiente, marca existente/duplicado, fallo de escritura local, paquete no preparado. Sincronización: parcial, envío en curso, pérdida de acuse, recibida para revisión, conciliación sin permiso. Usar mensajes textuales no sólo colores. Estos estados tienen especificación pero no todos tienen SVG independiente en V01.
- La marca visual se hereda de Acerca y empresa (D-023); ajustar contraste, foco y legibilidad incluso en descanso atenuado; botones táctiles, español, 320/390 px, tablet y escritorio. Antes de mockups recuperar CSS y componentes reales. No imponer colores grises de wireframe a implementación. Verificar permisos del navegador, Android/iOS, PWA instalada vs navegador, lector NFC real, duración de cortes y señal móvil en obras.

## 6. Criterios de aceptación candidatos para Codex (no ejecutados)

1. Dos personas checan con mismo QR dinámico vigente; cada relación obtiene a lo sumo un evento equivalente; reintento confirmado retorna folio original, incluso si desafío caducó después del commit. No marca tras GET ni por preview.
2. Usuario sin cookie, cookie revocada, otra sesión, relación terminada, centro fuera de alcance y placa reasignada no producen un evento válido bajo identidad o contexto incorrecto. Pruebas entre tenants y centros; no filtrar datos ajenos.
3. GPS no disponible o impreciso genera alternativa/incidencia, no ausencia automática. Terminal y móvil aportan muestras separadas. Probar traslado A–B sin segunda jornada y turno nocturno sin reinicio artificial al cruzar medianoche.
4. Descansos sucesivos, acumulado y aviso; retorno real después de agotar bolsa, omisión y salida con descanso abierto; no fabricar eventos ni descontar el horario previsto. Reporte mantiene versiones y manifestaciones bilaterales conforme D-034.
5. Kiosco no expone sesión privada del residente ni datos anteriores; captura asistida identifica actor y sujeto. Operación offline exclusivamente dispositivo autorizado del residente; no almacenar PIN en claro, contraseña o reportes; no QR dinámico sin red.
6. Modo avión, escritura fallida, cierre/reapertura, cambio de reloj, vigencia 24 h de prueba, revocación remota, reinicio, borrado de datos y dos obras. Si no se garantiza persistencia/autorización, libreta; no perder pendientes silenciosamente. Reintento por UUID tras corte parcial, acuse por elemento, conflicto conservado y revisión; no retrofechar recepción.
7. El aviso push o correo no crea ni cierra eventos. La recepción no equivale a manifestación del empleado. Si conciliación cambia un reporte bilateral confirmado, nueva versión y nuevas manifestaciones, anteriores preservadas.

## 7. Integración y revisión

Guardar el paquete completo en `docs/asistencia/`. Añade archivos nuevos, no sustituye el Plan Maestro, registro de decisiones o SRS en edición. Los PNG `REVISION_CHECADO.png` y `REVISION_TERMINAL.png` son vistas de conjunto para revisión, no mockups. Se han renderizado los SVG y revisado visualmente sus composiciones; no se han validado en navegador funcional, Figma ni dispositivos reales. Al consolidar inventario, registrar variantes y estado de borrador sin cambiar IDs ni contar variantes como pantallas nuevas. Codex sólo debe incorporar anotaciones a documentos cuando termine su tarea vigente; no implementar estos procesos hasta aprobar diseño y dependencias. Próximo recorrido: horarios, descansos, jornadas, incidencias y reportes/confirmación bilateral. Pendientes del piloto: días habituales de trabajo, duración de desconexión, disponibilidad durante comida; revisar reglas con asesoría jurídica. No se ha reconsultado normativa STPS en esta entrega de UX.
