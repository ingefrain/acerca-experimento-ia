# ACERCA — AT-OFF-01: Continuidad de asistencia en obras sin Internet

**Versión:** 0.4 · **Fecha:** 28-11-2026 · **Estado:** D-045–047/055 aprobadas en producto, D-056 aplicable a UX; diseño técnico candidato y preflight de sólo lectura. No autoriza cambios de código, datos, dependencias, migraciones ni despliegue.

## 1. Objetivo y alcance

CPQ usa una libreta, tiene ~6 trabajadores (hasta 30), 2 obras (hasta 6), un residente, red intermitente/inexistente y movilidad frecuente. D-045/D-046 aprueban iniciar la continuidad en el teléfono del residente como kiosco y terminal portátil de **captura asistida supervisada**, identificándolo como autor sin impersonar al trabajador. D-055 aprueba añadir después el offline individual configurable por empresa, inicialmente deshabilitado y sujeto a diseño/pruebas propios. No incluye alta de identidades offline ni QR dinámico offline. La terminal compartida online mantiene las alternativas D-033 (número/PIN y QR/NFC personal); habilitar identificación autónoma offline sólo después de demostrar un protocolo de verificación local resistente a abuso. No copiar el hash de contraseña de User ni persistir un PIN en claro.

## 2. Selección tecnológica

| Alternativa | Evaluación |
|---|---|
| IndexedDB + service worker | Primera opción: cola transaccional local y almacenamiento estructurado, app shell disponible sin red; sin motor SQL adicional. |
| SQLite WASM + OPFS | Viable si se justifica SQL local; requiere worker, pruebas de compatibilidad, evaluación del VFS y de cabeceras de aislamiento, que pueden afectar otros módulos. No utilizar WebSQL. |
| Libreta y regularización | Alternativa obligatoria cuando se pierde dispositivo, no hay paquete, falla almacenamiento o la situación no admite captura digital. |

Usar Cache API sólo para recursos estáticos/versionados necesarios y navegación de contingencia. Nunca cachear indiscriminadamente respuestas de login, billing, reportes, expedientes ni páginas de otros tenants. PostgreSQL continúa como fuente definitiva. IndexedDB y OPFS pueden perder datos por limpieza de usuario, políticas del navegador, almacenamiento insuficiente o dispositivo perdido; solicitar persistencia cuando proceda, no asumir que se concedió. No confundir SQLite en memoria de pruebas de DA-01A con base local persistente en navegador.

## 3. Preparación y autorización offline

Antes de salir a una obra: autenticar al operador y aprovisionar terminal específica. Descargar un paquete versionado y acotado a organización, operador, terminal, entidades, obras y personal autorizado; incluir vigencia y política de captura. Proponer autorización de alcance reducido, firmada/verificable por servidor, que no conceda sesión general; evaluar capacidad real de verificar localmente. El paquete no incluye reportes históricos, datos de contacto, contraseñas, secretos de sesión ni expedientes. Mantener credenciales del trabajador, operador y terminal independientes. Establecer bloqueo local y reautenticación según amenaza; sin PIN universal. El servidor conserva historial de versiones y emisión. No afirmar que expiración local o cifrado resisten un dispositivo comprometido. Si cambia el titular, bloquear acceso y resolver cola antes de purgar; no mostrar datos de usuario anterior. Renovar online. D-047 aprueba vigencia configurable por empresa, inicialmente 24 horas como hipótesis sujeta a pruebas; no es un valor definitivo de seguridad ni una garantía de cobertura de los cortes. Sin paquete válido, usar contingencia manual; no extender autorización por modificar reloj.

## 4. Contrato conceptual de evento local

Ampliación D-055: el contrato también sirve a captura personal con autorización independiente. En ese modo el autor es el propio titular; no suplantar captura asistida ni otorgar permiso de equipo. Mantener origen/modalidad y versión de autorización explícitos.

| Campo conceptual | Finalidad |
|---|---|
| ID cliente aleatorio (UUID) | Identidad estable para reintentos. |
| Organización y relación laboral | Contexto derivado y validado, nunca confiar sólo en payload. |
| Terminal y actor asistente | Distinguir autor real del trabajador. |
| Centro y versión de configuración | Preservar obra y política aplicadas. |
| Tipo y motivo | Entrada, salida, descanso, regreso; captura asistida por contingencia. |
| Hora declarada local, zona/offset | Instante observado, no hora certificada; incluir evidencia de última sincronización y orden local si disponible. |
| Hora recepción servidor | Sólo se asigna al llegar, independiente de hora declarada. |
| Ubicación puntual y precisión si disponibles | Dato declarado y opcional conforme a política; no prometer GPS sin conexión. |
| Identificador del paquete y versión | Conciliación con vigencia y facultades históricas. |
| Estado, acuse y razón de conflicto | Auditoría y reintentos sin pérdida silenciosa. |

Guardar mediante transacción local antes de mostrar «Guardado en este dispositivo — pendiente de sincronizar». Un folio local no es comprobante confirmado por el servidor. Hora del cliente, coordenadas y paquete pueden ser manipulados; ni un hash local ni una firma de dispositivo garantizan presencia o momento real. Captura local no otorga conformidad del trabajador ni cierra una jornada a efectos legales.

## 5. Sincronización y conciliación

```mermaid
sequenceDiagram
 participant R as Terminal residente
 participant I as IndexedDB
 participant S as Laravel/PostgreSQL
 R->>I: Guardar evento con UUID y datos mínimos
 I-->>R: Transacción local completa
 Note over R: Pendiente de sincronizar
 R->>S: Con red, lote de eventos y credencial limitada
 S->>S: Validar actor/tenant, paquete, vigencia, payload, tiempo y secuencia
 S->>S: Commit de original o intento/incidencia idempotente
 S-->>R: Acuse por UUID, estado y folio si corresponde
 R->>I: Persistir acuse, aplicar retención aprobada
```

- Reintentar al reabrir, al recuperar conexión y mediante botón visible. `online` es indicio, no prueba de disponibilidad del backend. Background Sync es opcional: no tiene soporte universal y no garantiza ejecución a una hora determinada. Sin Internet no hay Web Push ni aviso de correo inmediato; si existe estado local, mostrar recordatorio local mientras se usa app, y revalidar recordatorios de servidor tras sincronización.
- Procesar lotes acotados con acuse individual; una fila inválida no hace desaparecer las válidas. Reusar UUID y payload normalizado; igual UUID y contenido idéntico devuelve mismo resultado; UUID igual con contenido distinto se conserva como conflicto sin reescribir el original. Si se pierde respuesta tras commit, conservar cola y reintentar. El servidor revalida identidad y autorización vigente e histórica; si la terminal está revocada, no darle acceso de captura normal: canal de conciliación separado por responsable autorizado. Conservar evidencias minimizadas, no atribuir eventos a sujetos no verificados.
- Conciliar marcas personales online y asistidas offline para una misma relación, secuencia, medianoche, traslado y duplicado semántico; no descartar horas efectivas ni resolver mediante último registro gana. Mantener locks por relación, no organización. Una llegada tardía puede exigir nueva versión de jornada y ambas manifestaciones nuevamente. No modificar originales ni retrofechar recepción. Alertar si existen registros pendientes antes del cierre de periodo; no inventar que se conocen colas de dispositivos aún desconectados.
- Separar estados locales (pendiente, enviando, error, recibido con acuse) de estados del servidor (aceptado, pendiente de revisión, conflicto, rechazo documentado). Sólo purgar datos de cola tras acuse duradero y política aprobada; conservar acceso al historial en servidor. Si no es posible sincronizar, preservar registros autorizadamente y gestionar contingencia; prohibir exportaciones en claro de expedientes.

## 6. Casos de aceptación y riesgos

| Caso | Resultado esperado |
|---|---|
| Modo avión y app preparada | Captura asistida local visible como pendiente; no llamada al servidor imprescindible. |
| Recarga, cierre y reinicio | Recupera pendientes si almacenamiento disponible; si se perdió, informa contingencia y contrasta libreta/servidor. |
| Primera visita sin red, cuota agotada o datos borrados | No promete operación; libreta y procedimiento de regularización. |
| Red regresa sólo durante parte del lote | Acuses individuales y reintentos de pendientes sin duplicar. |
| Reloj adelantado/atrasado, zona distinta | Hora declarada preservada; revisión por incoherencia, recepción real separada. |
| Operador/terminal revocado o relación dada de baja | No aceptar como marca online vigente; preservar evidencia mediante procedimiento autorizado. |
| Dos centros, evento fuera de orden y traslado | Una jornada por relación; centro contextual, conflicto revisable. |
| Kiosco entregado a otra persona | No accede a panel del operador, contactos, historial ni datos de otros tenants. |
| Pérdida/robo, cambio de cuenta, borrado del navegador | Riesgo explícito, revocar en servidor, minimizar cache; conciliación en libreta. |
| Reporte ya confirmado, evento offline tardío | Nueva versión, evidencia anterior conservada, nuevas confirmaciones. |

## 7. Prompt de preflight para Codex

### ACERCA — AT-OFF-01: Evaluar captura offline en terminal portátil del residente

Lee AGENTS.md, Plan Maestro, registro de decisiones, SRS, permisos, flujos, inventario de pantallas, `AT_OFF_01_CAPTURA_OFFLINE.md` y `07_ESCENARIOS_PILOTO_CPQ.md`. Realiza exclusivamente preflight local de lectura, sin repetir auditoría general. Comprueba estado actual del repo y cualquier trabajo DA-01A/B. No interfieras con un worktree en uso. No instalar librerías ni generar service worker, claves, migraciones, prototipo ejecutable o datos persistentes; no ejecutar pruebas que escriban, ni acceder al servidor, commit/push/desplegar.

Inspecciona soporte frontend actual, rutas, caché/CSRF/sesiones, manifest/service workers si existen, headers, separación demo/producción, credenciales de terminal futuras, cookies, colas, pruebas JS/PostgreSQL y avisos AT-NOT-01. Compara IndexedDB contra SQLite WASM/OPFS y fallback manual; identifica componentes y contratos reutilizables con archivo exacto. Considera worker de alcance laboral compartido con eventual Web Push, sin controlar indiscriminadamente páginas comerciales o privadas. Propón paquete offline mínimo y amenazas (reloj, revocación, manipulación, duplicados, pérdida local y exposición cruzada), contrato de sincronización, máquina de estados, acuses, conciliación, privacidad, vigencia y pruebas en Android/iOS. Diferencia primera etapa supervisada de eventual captura personal autónoma. Identifica cambios necesarios de permisos/backup y cómo conservar la libreta como contingencia. No afirmar validez jurídica ni compatibilidad real sin ensayo. Presenta dos incrementos candidatos: prueba de concepto aislada con datos ficticios (requiere autorización posterior) e integración al motor de marcajes una vez exista. Señala sólo bloqueos concretos y decisiones necesarias. Única escritura, si se autoriza este preflight: `docs/asistencia/AT_OFF_01_PROPUESTA_TECNICA.md`. No implementes nada. Si DA-01A está en ejecución, esperar su cierre o usar sólo entorno separado previamente autorizado.

## 8. Referencias técnicas consultadas

- SQLite WASM, opciones de persistencia OPFS: https://sqlite.org/wasm/doc/trunk/persistence.md
- MDN, cuotas y expulsión de almacenamiento: https://developer.mozilla.org/en-US/docs/Web/API/Storage_API/Storage_quotas_and_eviction_criteria
- MDN, Background Synchronization API: https://developer.mozilla.org/en-US/docs/Web/API/Background_Synchronization_API

Estas fuentes sustentan capacidad de almacenamiento y limitaciones generales; no verifican soporte en teléfonos de CPQ ni en Acerca. No se fijan dependencias, duración definitiva ni garantía probatoria. D-044 aprueba Web Push en el MVP; compartir diseño de service worker con AT-NOT-01. D-045–047/055 están aprobadas en producto, con protocolo técnico y ejecución pendientes; estas referencias no autorizan implementar offline ni push.

## 9. Compatibilidad con placas reutilizables y límites (V05)

D-042/043 aprobadas: paquete local candidato debe conservar ID/versión de asignación de placa y política, centro y relación aplicables. Un evento local anterior a la reasignación se contrasta con contexto histórico y hora declarada, no contra la URL actual. Si falta certeza temporal o autorización, conciliación. El cambio de límites no reescribe capturas previas. Configurar punto, modificar geocerca, reasignar o dar altas exige conexión y autorización del servidor. Push puede llegar tarde o faltar; nunca cerrar descansos localmente por un aviso. Diseñar service worker y caché con AT-NOT-01A sin dar por aprobados los protocolos técnicos pendientes.

## 10. Consolidación D-055/056 al diseñar 5.02

[Adenda fuente](DECISIONES_D055_D056_POLITICAS_OFFLINE_UX.md) y [registro](REGISTRO_DECISIONES.md): se conserva residente primero. Administración laboral explícitamente autorizada elige sólo online, offline supervisado o individual y supervisado. El modo individual comienza deshabilitado y tiene puerta técnica/ensayo propio; no forma parte de implementación 5.02. Residente no cambia política global. Veinticuatro horas es hipótesis de prueba, también debe evaluarse por separado en personal.

Preparación personal online con sesión y navegador vinculado: sólo identidad/relaciones propias, centros, versiones de referencias y política, autorización limitada al titular/tenant/dispositivo. No padrón, contactos, expedientes, hashes de passwords ni tokens globales. PWA, permiso offline, cookie laboral, sesión y push son capacidades diferentes. Instalar no autoriza; mantener terminal, captura asistida y libreta como alternativas sin smartphone ni notificaciones.

Captura personal y asistida comparten UUID, tiempos declarados con zona/offset, recibo local tras escritura y conciliación posterior; no mezclan permisos. Servidor asigna su recepción real y revalida baja/revocación y política histórica/vigente. No se conoce revocación instantáneamente sin red. Conflictos conservan intentos, requieren canal autorizado y nunca se aceptan/borran por defecto. Logout, cambio de cuenta y actualización deben aislar colas y permitir recuperación supervisada sin pérdida silenciosa.

NFC/QR fijo identifica punto, no certifica presencia. Verificar referencia local disponible y diferencias entre cámara, navegador y PWA; no garantizar GPS, persistencia o NFC. QR dinámico offline exige protocolo aparte. D-056 mantiene política efectiva, vencimientos, pendientes y alternativas visibles; sólo parámetros especializados tras Configuración avanzada con teclado/foco y etiqueta.

Pruebas futuras adicionales: ambos modos, permiso individual apagado/encendido, paquete de otro titular/tenant, almacenamiento perdido/cuota, modo avión/recarga, reloj modificado, cambio de cuenta, actualización de service worker sin pérdida, revocación desconectada, UUID repetido/conflictivo y retorno parcial de red. No depender exclusivamente de Background Sync. Coordinar manifest/worker/caché con AT-NOT-01; no crear infraestructura por esta consolidación.
