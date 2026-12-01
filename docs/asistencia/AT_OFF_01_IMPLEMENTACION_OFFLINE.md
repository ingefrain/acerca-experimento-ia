# AT-OFF-01 — Captura supervisada offline y colectiva local

29/11/2026. **Implementación operativa local, apagada por defecto. No publicada.** Repositorio original `C:\xampp\htdocs\acerca\site`; worktree auxiliar preservado. Marcador local **#0369A1 📶**. DEMO conserva su último estado documentado 31dc175 / esquema 84; no hubo conexión ni intervención remota para esta tarea. Sin commits, push, paquetes de publicación, migraciones persistentes, dependencias nuevas ni cambios de Telegram/respaldos.

## 1. Funcionamiento disponible

Terminal portable del residente: consultar ámbito autorizado, seleccionar trabajadores y preparar el navegador online; registrar entrada, descanso, regreso o salida de una persona o una cuadrilla; buscar por nombre/número, seleccionar todos los disponibles del filtro, excluir individualmente y confirmar conteo. Estados incompatibles permanecen visibles e inhabilitados en operación ordinaria; el servidor conserva declaraciones autenticadas incompatibles como pendientes mediante el motor existente.

Online usa `LaborAttendance` y conserva originales, idempotencia y comprobantes por trabajador. Un lote tiene instante común del servidor; no ejecuta cálculos completos de jornadas. Offline almacena declaraciones independientes con un instante declarado común, estado local provisional y último estado confirmado al consultar/preparar. Recibirlas **no modifica el checado confirmado**. Revisión agrupada muestra hechos, tiempos e impacto; requiere selección expresa para admitir. La corrección del estado operativo continúa separada, motivada y autorizada en la incidencia 5.11.

No hay aceptación personal del trabajador, PIN offline, checado individual autónomo, QR dinámico offline, cierres automáticos, nómina, descuentos ni compensación. La localización del residente no se presenta como GPS del trabajador. Este corte no captura coordenadas offline: conserva obra/punto y ausencia de comprobación geográfica; no certifica presencia física. Los requisitos geográficos online siguen evaluándose en el motor compartido.

## 2. Modelo y migraciones

Dos migraciones **aditivas locales 000028/000029; 88→90**. No se modificaron migraciones anteriores. `down()` requiere recuperación hacia delante; no se usa rollback de evidencia. 000029 impide UPDATE/DELETE de las siete tablas en SQLite y PostgreSQL.

| Tabla | Contrato |
|---|---|
| `labor_offline_authorizations` | Paquete histórico, organización, terminal, residente, dispositivo, UUID, digest/firma, emisión/vencimiento; inmutable |
| `labor_offline_revocations` | Revocación separada, motivo y autor; una por autorización |
| `labor_offline_declarations` | Original exacto, trabajador/relación, actor y receptor, UUID/lote/secuencia, tipo, hora declarada y recepción; único organización/UUID y autorización/secuencia |
| `labor_offline_conflicts` | Intento UUID/digest incompatible o colisión de secuencia; evidencia inmutable |
| `labor_capture_batches` | Lote online, actor/terminal, payload/digest e instante común |
| `labor_capture_batch_results` | Resultado individual estable, incluido rechazo; no requiere FK de relación para conservar el rechazo de una petición inválida |
| `labor_offline_proposal_sources` | Referencia compuesta entre declaración original y propuesta 5.11 de la misma organización/relación |

FK compuestas preservan organización y relación; controles de servicio verifican terminal, actor, empleado, patronal y centro. No se permite que un paquete histórico funcione como credencial de autenticación online. Todas las decisiones de acceso se revalidan en el servidor, independientemente de botones.

## 3. Autorización y protección local

Flags nuevos `ATTENDANCE_OFFLINE_ENABLED=false` y `ATTENDANCE_COLLECTIVE_ENABLED=false`; `config(attendance.offline_hours)=12`. `terminal.offline.prepare` requiere facultad expresa y terminal portable propia vigente, además de `terminal.operate` y `terminal.assist` en el ámbito correspondiente. `terminal.offline.recover` permite recuperar evidencia bajo una sesión vigente distinta cuando el residente haya sido revocado; no concede admisión ni corrección.

Preparación: 12 h por defecto; API admite 1–24 h para desarrollo/ensayo, limitada además por expiración de facultades y sus ascendientes. La UI usa 12 h. Autorización independiente de la credencial online de ocho horas. No hay renovación local. Revalidar una preparación no cambia su vencimiento. El paquete contiene sólo nombre/número, identidades laborales, ámbito, estados y contextos/versiones de horario necesarios; no contactos, expedientes, reportes, contraseñas, hashes de autenticación, PIN ni cookies.

El servidor conserva JSON, SHA-256 y HMAC histórico ligado a APP_KEY. La recepción compara el identificador/digest/firma con la autorización almacenada y usa su alcance histórico. La firma no prueba presencia ni la hora del dispositivo; no se expone APP_KEY al navegador. El cifrado IndexedDB usa AES-GCM con IV aleatorio, organización como dato autenticado y CryptoKey no extraíble del origen. La clave reside en IndexedDB; **no constituye protección frente a XSS, un origen comprometido, un perfil accesible o un teléfono desbloqueado**. El cierre de sesión no borra pendientes ni revoca por sí mismo la preparación temporal offline. Requiere custodia y bloqueo del dispositivo; no existe un PIN local universal ni se promete recuperación de un teléfono perdido/borrado.

`vault` conserva un documento cifrado por organización (paquetes, lotes, originales y acuses); `keys` conserva la CryptoKey. Un CAS de revisión en una transacción readwrite evita pérdida de escrituras entre pestañas. El cifrado ocurre antes de la transacción; se vuelve a comprobar revisión al escribir. UUID, payload, secuencia y lote quedan juntos. Sólo `transaction.oncomplete` confirma almacenamiento; errores/cancelaciones no muestran éxito. Un lease breve limita consumidores; la integridad adicional depende de CAS e idempotencia del servidor, no del reloj del lease. No hay purga automática. Límite de ensayo: 2.000 declaraciones locales; al alcanzarlo, contingencia y revisión sin borrar evidencia. La UI permite solicitar persistencia y muestra la respuesta del navegador; éste controla cuotas/expulsión.

## 4. Tiempo, estados y sincronización

Reloj de captura anclado a hora del servidor más `performance.now()`, con comprobación de `Date.now()`/timeOrigin. Deriva superior a 60 s, vencimiento o pérdida de continuidad bloquean nuevas capturas. Tras recarga/reinicio sin conexión no se reconstruye una vigencia confiable desde el reloj local: se conserva la cola y se exige revalidación online. No protege contra software malicioso del dispositivo; la incertidumbre recibida se conserva para revisión.

Cada declaración lleva UUID, lote, secuencia local, autor, sujeto, relación, tipo, hora declarada UTC, zona, obra/punto, motivo, autorización y muestra de reloj. Se conserva el JSON original exacto y su SHA-256. Marcas SQL usan precisión de segundos; el payload original conserva precisión declarada. La recepción y la resolución tienen tiempos separados, nunca sustituyen la hora declarada del hecho. Jornadas nocturnas y bolsa por día operativo reutilizan 5.09; no se reinician por medianoche ni traslado.

Lotes de recepción: hasta 50 elementos, 4.096 caracteres por payload y 256 KB en conjunto. Acuse individual con UUID/digest; el cliente lo persiste antes de resolver el pendiente. Reintento igual recupera el resultado; contenido distinto conserva conflicto. Hay botón manual y sincronización al recuperar conectividad **mientras la aplicación permanece abierta**. No se depende de Background Sync ni se promete envío con navegador cerrado. Una respuesta perdida conserva los comandos originales. En online también se persiste el lote antes de enviar; se bloquea crear otro si hay resultado desconocido.

Estados visibles: guardado en dispositivo / pendiente de sincronización / recibido-pendiente de revisión / incorporado mediante regularización; conflictos, rechazos y recuperación requerida se conservan individualmente. Una revocación desconocida durante desconexión no puede comunicarse mágicamente al teléfono. Al volver, el servidor bloquea nuevas operaciones, conserva pendientes y permite recuperación autenticada autorizada sin reactivar nada.

## 5. Alcance HTTP y service worker

Entrada desde terminal portable: enlace a `/laboral/{org}/captura`, que abre `/laboral-offline/index.html#{org}`. Revisión: `/laboral/{org}/captura/revision` → `review.html`. El shell estático no contiene datos personales.

API bajo `/laboral/{org}/captura`: GET `bootstrap`, `terminal/{terminal}`, `declaraciones`; POST `terminal/{terminal}/preparar`, `terminal/{terminal}/colectiva`, `resume`, `sync`, `recover`, `preview`, `resolve`, `revoke`. Sesión existente, `auth.session`, origen exacto, CSRF y límites de frecuencia. CSRF sólo permanece en memoria del JS; no se copia la cookie administrativa a IndexedDB. Bootstrap devuelve terminales propias vigentes; recovery verifica facultad actual. Bandeja muestra hasta 200 declaraciones recientes; revisar por conjuntos de hasta 50, 10 relaciones y 8 hechos por relación. Un volumen histórico mayor exige una mejora de navegación; no se borra evidencia.

Service worker con scope estricto `/laboral-offline/`, caché allowlist de ocho recursos estáticos, todos dentro de esa carpeta; controles CSS y logotipo son copias exactas de los recursos compartidos existentes. No intercepta API, login, administración, pagos, portal personal ni otros módulos. URL normalizada sin fragmento para recarga offline. No hay actualización de shell en producción en esta tarea; una futura publicación deberá versionar explícitamente recursos/caché y revisar compatibilidad con pendientes.

## 6. Conciliación y reproducción

`OfflineSource` verifica la referencia original de la misma relación y preserva sus tiempos y contexto histórico. `OfflineReconciliation` prepara casos/propuestas 5.11 por relación, devuelve conflictos e impacto y admite sólo conjuntos expresamente seleccionados. Reintentos deterministas; decisiones, autores y fuentes inmutables. Cada relación se resuelve en su transacción y calcula una vez; no hay transacción global de organización. Duplicados y estados incompatibles no se descartan ni se aplican automáticamente.

JourneyAlgorithm v1 permanece idéntico. Proyección y reproducción histórica de `journey-511-v2` permanecen intactas. `journey-offline-v3` reutiliza v2 para aritmética/estado y agrega procedencia offline a la nueva interpretación; nuevos resultados tienen contrato 3 y política sellada propia. No altera resultados v1/v2 ni fabrica comandos online antiguos. Tras admisión, sólo la corrección explícita 5.11 habilita una secuencia operativa diferente. La prueba de actualización 88→90 compara bytes de originales, contextos, streams, propuestas, decisiones e interpretaciones históricas.

## 7. Validación y evidencias

**Cierre comprobado:** SQLite memoria: 181 pruebas / 1.413 verificaciones. PostgreSQL 18.6 desechable: 181 / 1.075; cinco carreras adicionales / 44 verificaciones. Sin fallos ni omitidas. Se cerraron HTTP en memoria y navegador propios; perfil/manifest temporales y clúster PostgreSQL retirados, puertos 8806/9255/55443 sin escucha. 3.511 archivos de línea base cotejados: sólo 23 cambios intencionales sobre archivos previos, ninguno eliminado; índice vacío y HEAD sin cambios.

Resultados finales: consultar [resumen verificable — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [SQLite — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [PostgreSQL — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) y [carreras — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Las iteraciones iniciales fallidas se conservan identificadas; no son la evidencia de cierre.

- Preparación, minimización, expiración independiente, alteración de paquete, ámbito ajeno, recepción retrasada, UUID/secuencia, lote parcial, invariantes e inmutabilidad.
- Revocación de terminal, preparación, ámbito y actor; recuperación con otro responsable autorizado sin reactivar cuenta.
- Ciclo colectivo con varios descansos, estados mixtos, idempotencia y sin cálculos por captura; noche, contexto horario, originales y regularización separada del estado operativo.
- Carreras entre procesos PostgreSQL: mismo envío, colisión de secuencia, mismo lote colectivo, entrada individual concurrente con colectiva y revocación antes de obtener bloqueo.
- Navegador Edge real, Laravel HTTP y SQLite **en memoria**: preparación de tres trabajadores, red deshabilitada por CDP, cuatro acciones, recarga desde SW, rechazo por vigencia incierta, reconexión y admisión desde UI. IndexedDB real y dos pestañas reales. Pérdida de respuesta del POST después de procesarlo en servidor y recuperación del mismo lote. Abort transaccional y fallos de cifrado/cuota simulados explícitamente en el arnés; no pruebas de fallo físico del teléfono.
- 64 capturas en 320, 390, 768 y 1440 px, sin desbordamiento horizontal: [galería permanente](GALERIA_UX.html), [reporte navegador — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [pruebas adicionales — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Datos ficticios, no mockups.

## 8. Procedimiento reproducible

Desde el repositorio original, con dependencias existentes:

```powershell
$env:ACERCA_OFFLINE_AUDIT='1'
C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --filter 'LaborOffline'
C:\xampp\php\php.exe tests/Support/run-offline-postgres.php
```

El runner PostgreSQL crea un clúster nuevo en TEMP, puerto exclusivo 55443 libre, rol no privilegiado y manifiesto de identidad; rechaza reutilizar servidores existentes. Verifica identidad antes de retirar exclusivamente su base y clúster. No ejecutar artisan migrate sobre `.env` ni bases habituales.

Browser: `scripts/offline-review/browser-server.php` mantiene SQLite :memory: en puerto 8806. Usar Edge existente con perfil TEMP exclusivo y CDP 9255; luego `browser-offline.cjs` y `browser-extended.cjs`. El manifiesto privado TEMP identifica sólo cuentas ficticias y el token del arnés. Reiniciar el arnés para repetir desde cero, no reutilizar datos de otro laboratorio. Cerrar únicamente procesos/perfil propios identificados al terminar. Los comandos y fixture no sirven como instrucciones de publicación.

## 9. Límites y siguiente incremento

PostgreSQL disponible localmente **18.6**, sin instalar motores: 18.7 exacto pendiente. Validación física Android/iOS, modo avión real, suspensión/expulsión de almacenamiento, pérdida del teléfono, cuotas y políticas definitivas de retención/custodia requieren un alcance posterior. Capturas CDP y reloj/abort controlados no certifican esas condiciones físicas.

No se actualizan automáticamente estados confirmados por una declaración offline ni se promete precisión confiable de un teléfono comprometido. Hay límites de ensayo de paquete/cola/revisión; sin purga, exportación masiva ni recuperación de datos borrados. No hay reposición automática de credenciales revocadas. No se preparó publicación; revisar dispositivo físico y 18.7, cerrar política de custodia y luego solicitar un alcance separado si se desea avanzar. 5.11B, 5.12, nómina y compensación permanecen fuera.

[Evaluaciones futuras registradas, no ejecutadas](../operacion/PENDIENTES_ESCALABILIDAD_Y_RECUPERACION.md). Paletas y cartografía siguen separadas. No se tocó PRESERVE_ALL, respaldos, precios, pagos, notificaciones ni clientes reales.

### Correcciones durante la validación

Se conservan logs iniciales: expectativas de fixture de sesión y estados ajustadas sin relajar permisos; revocación de fixture con autor y escritura efectiva del estado; normalización del fragmento del shell para recarga offline. El arnés espera su manifest nuevo y comprueba su token antes de avanzar el reloj ficticio. La revisión automática rechazó cachear recursos externos a la carpeta laboral: se usaron copias exactas locales de controles/logotipo y no se amplió scope. No queda una operación bloqueada por esa revisión. Los resultados de cierre son sqlite-final, postgres-focused/postgres-races y los reportes finales del navegador.
