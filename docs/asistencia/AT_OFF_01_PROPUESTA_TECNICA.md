# AT-OFF-01 — Captura offline supervisada: propuesta técnica

Estado actualizado: autorizado e implementado sólo localmente; consultar [contrato definitivo de este corte](AT_OFF_01_IMPLEMENTACION_OFFLINE.md). El texto siguiente conserva el diseño previo como antecedente; sus hipótesis pendientes quedaron sustituidas por las decisiones expresas de 12 h / máximo 24 h y el informe local.

29-11-2026. **Diseño histórico para revisión; sin sincronización implementada ni publicada.** Existe únicamente una prueba IndexedDB sintética aislada, descrita en la ampliación final. Continúa AT_OFF_01_CAPTURA_OFFLINE, D-045–047/055 y D-056 después de 5.07/5.08 online. No autoriza almacenamiento de credenciales, autorización autónoma ni sincronización definitiva. Escenarios exclusivamente ficticios.

## 1. Alcance y decisiones que requieren aprobación

Primera etapa: teléfono del residente, captura asistida, autor real y trabajador sujeto. No incluye PIN verificado sin servidor, alta offline, identidad personal autónoma, QR colectivo offline ni aceptación personal. La terminal online actual vence en 8 horas; esa credencial **no se convierte** en autorización offline de 24 horas.

La hipótesis de 24 horas debe compararse con 4 y 8 horas en un ensayo de pérdida de dispositivo, turnos nocturnos y obras sin red. Mayor duración amplía continuidad y también exposición a revocaciones desconocidas. Propuesta: duración configurable por organización, máximo sujeto a decisión de seguridad posterior, expiración absoluta emitida por servidor, sin renovación local. La selección definitiva de duración, retención, protección de datos locales, recuperación de dispositivos y alcance de una prueba de concepto requiere aprobación. No inferirla de la autorización online.

## 2. Preparación online

1. Autenticar nuevamente al residente y comprobar facultad específica futura `terminal.offline.prepare`, terminal y centro autorizado; no derivarla del rol comercial.
2. Mostrar organización, obra, personas incluidas, vigencia y riesgo de pérdida local. Sólo incluir relaciones autorizadas, número, nombre mínimo para identificación y sus contextos de horario/geocerca necesarios. Sin expedientes, contactos, reportes ni contraseñas.
3. Emitir una autorización independiente, opaca para acceso online y firmada como evidencia de alcance: organización, terminal, actor, centros/relaciones, políticas y versiones, emisión, vencimiento, identificador aleatorio y versión de protocolo. La firma permite detectar alteraciones del paquete; no demuestra la hora ni la presencia del residente.
4. Preparar recursos mínimos bajo un alcance laboral específico. Nunca interceptar login, administración comercial, pagos ni páginas generales con un service worker global.
5. Ensayar escritura/lectura de un registro de prueba y mostrar capacidad estimada, persistencia concedida o no, última sincronización y pendientes. Sin preparación válida: libreta y regularización supervisada.

No almacenar el hash de User, PIN laboral, cookie HTTPOnly, contraseña, token administrativo o credencial de navegador personal en IndexedDB. La protección del desbloqueo local y las claves del dispositivo quedan como decisión previa a cualquier implementación; no prometer resistencia frente a un teléfono comprometido ni introducir un PIN universal.

## 3. Modelo candidato (sin migraciones)

| Entidad | Campos y restricciones principales |
|---|---|
| Autorización offline emitida | Organización, terminal, actor, alcance minimizado, políticas/versiones, emitida/válida hasta, digest, firma/versión de clave, revocación y causa. Inmutable salvo revocación separada. |
| Declaración offline recibida | Organización + terminal + UUID único; digest normalizado, relación y centro declarados, autorización, evento, motivo, hora declarada, zona/offset, secuencia local, ubicación puntual si disponible, recepción real, estado de admisión. Original inmutable. |
| Acuse de admisión | UUID/digest, folio servidor, resultado, razones, versiones utilizadas, vínculo opcional con original de asistencia. No aceptar un acuse con digest diferente. |
| Caso de conciliación | Referencias a originales y contexto, versiones de propuestas de ajuste, autor y motivación; jamás UPDATE del original. Integración posterior con 5.10 y confirmación bilateral. |

Claves compuestas tenant/terminal/empleado/relación; únicos por UUID y autoría explícita. Un UUID reutilizado con otro digest produce conflicto conservado. El mismo contenido devuelve el mismo acuse. Referencias no verificadas no se convierten en hechos atribuidos a otro trabajador.

## 4. IndexedDB y estados locales

Almacenes candidatos: `authorization`, `minimal_roster`, `outbox`, `receipts`, `device_state`; separación por identidad de organización/terminal y versión de contrato. No compartir cola con otro tenant. Persistir UUID, contenido y secuencia **en una transacción** antes de mostrar “Guardado en este dispositivo, pendiente de sincronizar”. Usar el evento de finalización de la transacción, no sólo el éxito de una solicitud individual. La cola y su UUID sobreviven recarga cuando el almacenamiento permanece disponible. No confundir esto con una garantía ante pérdida física o limpieza del navegador. [IndexedDB, transacciones](https://www.w3.org/TR/IndexedDB/#transaction-concept).

Estados: borrador → pendiente local → en envío → recibido con acuse durable; derivaciones: requiere revisión / conflicto / rechazo documentado. Recuperar `en envío` como pendiente tras reinicio. El contador y el UUID se escriben juntos; dos pestañas requieren exclusión transaccional y una sola consumidora. Un hash encadenado ayuda a detectar cambios, pero no vuelve confiable el reloj ni acredita presencia.

Solicitar persistencia con explicación y mostrar el resultado. Estimar cuota sin prometer espacio; soportar denegación, expulsión, limpieza, fallos de escritura y dispositivo perdido. La persistencia sigue dependiendo del navegador y del usuario. [Storage Standard](https://storage.spec.whatwg.org/).

Nunca mostrar “registrado en servidor” sin acuse. Después del acuse, conservarlo en otra transacción antes de marcar el pendiente como resuelto. Retención/purga requieren política aprobada; no borrar automáticamente declaraciones no conciliadas.

## 5. Contrato de sincronización propuesto

`POST /laboral/{org}/offline/admisiones` (ruta candidata, inexistente): canal autenticado de recuperación, lote acotado inicialmente a 50 declaraciones y 256 KB. Cabecera de protocolo; cada elemento incluye UUID, digest, paquete, relación, centro/punto, tipo, motivo, autor real, hora declarada y zona, secuencia, muestra geográfica/ausencia y versiones presentadas. Nunca confiar en IDs sin revalidarlos con el alcance firmado y las identidades históricas.

Respuesta individual: UUID, digest, folio, `received`, `pending_review`, `conflict` o `rejected`, razón y recepción UTC; HTTP del lote no sustituye los acuses por elemento. Reintento con backoff y acción visible; `online` no prueba acceso al servidor. Background Sync sería opcional, nunca requisito de continuidad ni promesa de ejecución en segundo plano.

El motor online actual decide con recepción del servidor. **No inyectar eventos atrasados en ese flujo como si acabaran de ocurrir.** La admisión conserva originales aparte; la conciliación compara eventos online, orden declarado, jornada abierta y contexto 5.09. Sólo una decisión explícita y versionada podrá generar una interpretación conciliada, sin alterar recibos u originales. Reutilizar autenticación, políticas, evaluación geográfica y servicios del motor; no crear un segundo autómata laboral que compita con el estado válido online.

## 6. Revocación, reloj y conflictos

- Revocación conocida: detener nueva captura autónoma. Revocación desconocida mientras está desconectado: no puede garantizarse cumplimiento inmediato; al recuperar red, revocar capacidad y remitir declaraciones a admisión supervisada según política aprobada. La terminal revocada no recibe sesión ni permisos vigentes.
- Reloj: preservar hora declarada, última hora recibida del servidor, contador monotónico de la sesión y secuencia. Tras reinicio no hay reloj monotónico comparable confiable. No extender TTL por atrasar fecha. Incertidumbre temporal visible, revisión obligatoria.
- Entrada personal online seguida de entrada asistida offline; regreso sin descanso conocido; salida nocturna tardía; duplicado semántico con UUID distinto; traslado entre obras: preservar ambos originales y abrir conflicto. No aplicar “último gana”, fabricar eventos ni reiniciar bolsa por centro.
- Contexto 5.09: usar relación y fecha operativa de la jornada efectiva cuando se determine; conservar versiones conocidas. Bolsa desconocida se muestra indeterminada. Un dato tardío puede originar nueva versión calculada y requerir nuevas confirmaciones.
- Dispositivo perdido: revocar terminal/autorizaciones en servidor, inventariar pendientes conocidos, contrastar libreta/últimos acuses y realizar regularización con autor real. No afirmar borrado remoto ni recuperación de una cola que sólo existía en el equipo perdido.

## 7. Contingencia operativa

Sin preparación, cuota o energía: registrar en libreta fecha/hora declarada, trabajador, obra, evento, responsable y motivo. Después incorporar mediante procedimiento de regularización aprobado, conservando procedencia y discrepancia temporal. La captura asistida online actual usa la hora de recepción y **no es todavía un formulario para retrofechar libreta**. Mantener ese paso como pendiente hasta aprobar conciliación.

## 8. Matriz de validación propuesta

| Casos | Resultado exigido |
|---|---|
| OFF-01–03: preparación permitida, fuera de alcance, tenant ajeno | Paquete mínimo sólo autorizado; rechazo sin exposición. |
| OFF-04–06: modo avión, primera visita sin red, caducidad 4/8/24 h | Sólo terminal preparada y autorizada; contingencia explícita. |
| OFF-07–09: recarga, reinicio, dos pestañas | UUID durable, sin doble consumidor ni pérdida silenciosa. |
| OFF-10–12: cuota agotada, persistencia denegada, datos borrados | No confirmar guardado que falló; contingencia. |
| OFF-13–15: respuesta perdida, lote parcial, UUID distinto/contenido distinto | Acuse individual, idempotencia y conflicto conservado. |
| OFF-16–18: revocación, cambio de cuenta, pérdida del teléfono | No nueva autoridad; canal de recuperación supervisada separado. |
| OFF-19–21: reloj manipulado, medianoche, cambio de obra | Incertidumbre explícita; mismo contexto cuando proceda. |
| OFF-22–24: evento online concurrente, jornada ya calculada, retorno omitido | Originales conservados, nueva versión/conciliación, no cierres ficticios. |
| OFF-25–27: Android/iOS físicos, suspensión, batería agotada | Medir comportamiento real; no extrapolar de Edge de escritorio. |

Esta matriz describe la futura operación y no se considera validada por la prueba sintética posterior. No hay service worker laboral, cola operativa ni autorización offline implementados.

## 9. Dependencias concretadas con 5.10 y 5.11

5.10 guarda entradas completas, contextos históricos 5.09, algoritmo/política y hashes; resultado por episodio y día operativo. El overlay futuro de decisiones admitidas debe incorporarse como `admitted_adjustments`, con identificador/hash de resolución, sin UPDATE de comandos, recibos ni geografías originales. El resultado se vincula por ID/digest a la revisión posterior de las partes. Un acuse offline sólo acredita recepción; no es admisión, cálculo confirmado ni aceptación.

Secuencia propuesta: recibir UUID/payload/autoría/hora declarada/recepción real → acuse individual durable → caso 5.11 por alcance/cronología/geografía/duplicidad → propuesta/resolución motivada → overlay admitido → nuevo cálculo 5.10 → revisión de cada parte. Si corresponde corregir el estado online, usar el comando separado con revisión esperada descrito en 5.11; nunca enviar una declaración antigua como un marcaje online actual.

El acuse referencia UUID y hash exactos, caso/estado y recepción; reintentar no cambia UUID/payload. Un resultado previamente revisado mantiene su evidencia y no hereda conformidad al nuevo. Los intervalos eventualmente asociados a recuperación/compensación requieren acuerdos y reconocimiento independientes: no generan saldo al sincronizar.

## 10. Ensayo IndexedDB sintético aislado

Archivos `prototipos/offline510/index.html` y `queue.js`, servidos sólo por `scripts/journeys-review/offline-server.cjs` en localhost:8804. No se integran en rutas ni recursos de la aplicación, no instalan service worker y CSP bloquea conexiones desde la página. Es una prueba de almacenamiento/cola, no un simulador de autoridad laboral. No contiene padrones, personas reales, PIN, credenciales, permisos ni claves.

El ensayo usa UUID/payload sintéticos, hash SHA-256, transacción completada antes de confirmar escritura, reserva de consumo entre pestañas, acuses simulados por elemento y reintento del mismo contenido después de recarga/respuesta perdida. El lease de consumidor de 30 s sirve exclusivamente para exclusión local; **no es una vigencia de autorización offline**. El reloj adelantado de la prueba sólo ejercita recuperación del lease.

Se prueba aborto de almacenamiento inyectando QuotaExceededError antes del commit y se comprueba que no aparece éxito ni desaparecen acuses previos. No acredita comportamiento ante cuota real agotada, expulsión del navegador, pérdida del dispositivo o suspensión móvil. Pruebas físicas Android/iOS, autorización, minimización, cifrado, retención y vigencias 4/8/24 h permanecen pendientes. La selección definitiva de vigencia requiere aprobación.

Evidencia: `evidencias/jornadas510-local-20261129/offline/checks.json` y capturas sintéticas. Reproducción: arrancar exclusivamente el servidor aislado y ejecutar `scripts/journeys-review/offline-check.cjs` con un navegador/perfil propio; el arnés limpia únicamente su origen sintético. No usar datos o perfiles habituales.

## 11. Contratos disponibles tras 5.11 local

5.11 implementada localmente, apagada/no publicada: `IncidentService`, `AdjustedJourney` v2 y `EffectiveAttendance`. Reutilizar actuaciones idempotentes, propuestas inmutables, revisión esperada, admisión expresa, recálculo y corrección separada. No modificar v1/originales para simular sincronización.

El receptor futuro necesita **original de declaración propio y adaptador autorizado**. Conservar UUID/payload/hash, autoría/capacidad histórica, `declared_at` (hora declarada/zona/offset/incertidumbre), `received_at` (recepción posterior), secuencia y evidencia de reloj. No llamar `LaborAttendance::mark` usando la sincronización como hora del hecho. Acuse individual sólo acredita recepción, no admisión.

Hoy admitir un comando online conserva `received_at`; **no permite** convertir libremente el `declared_at` del navegador en tiempo aplicado. El adaptador offline requiere fuente tipada y hora declarada revisada, preservando recepción; ampliar FK/validaciones/entradas reproducibles con autorización de migraciones si corresponde. La API actual no es un endpoint de sincronización.

Flujo futuro: recepción/acuse durable → caso por origen estable → propuesta/evidencia temporal → vista previa → decisión → nueva versión v2 (o nueva interpretación si cambia semántica) → revisión de partes. Corrección de estado mediante servicio separado 5.11; hechos posteriores/concurrentes conservan revisión pendiente. No aceptación bilateral ni compensación por sincronizar.

Pruebas futuras: reloj/orden distinto de recepción, declaración de ayer frente a jornada actual, revocación, UUID/payload alterado, lote parcial, pestañas, fuente ajena, cuota/recarga/dispositivo físico. IndexedDB 5.10 sigue sintético y sin credenciales. **Vigencia offline pendiente: no asumir 24 h.**
