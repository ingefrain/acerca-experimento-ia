# 5.12 — Manifestaciones sobre una misma versión de reporte

29/11/2026 · Propuesta técnica, no implementada. Ejecuta el alcance de diseño de PROMPT_512_POSTERIOR.md en la copia aislada autorizada, sustituyendo su indicación antigua de trabajar sobre las fuentes que ahora usa el propietario. No hay tablas, endpoints, migraciones ni avisos nuevos operativos.

## Contrato y antecedentes

RF-CON-001, RN-003/019, D-021/D-034: periodo configurable, semanal inicial; declaraciones explícitas, independientes y atribuibles al trabajador y al empleador. Reutilizar resultados versionados de 5.10, ajustes de 5.11, recepción/revisión AT-OFF-01/02 y avisos simulados AT-NOT-01. Los wireframes de reportes/confirmación son referencia de presentación; no autorizan exportaciones 5.14, reportes completos 5.13 ni importes de nómina.

Publicar, incorporar marcajes, admitir ajustes, recibir un aviso de privacidad, abrir una notificación o guardar silencio nunca constituye conformidad. El residente no manifiesta en nombre del trabajador. El desacuerdo no impide registrar hechos reales y no genera sanciones o descuentos.

## Unidad, periodo y evidencia

Un reporte corresponde a organización + patronal + relación laboral + periodo concreto. Una persona con dos relaciones recibe dos expedientes; no mezclar patronales o identidades. Política semanal inicial configurable: día de inicio, zona IANA, vigencia y definición explícita de fecha operativa. Propuesta inicial lunes a domingo, por aprobar; no convertirla en obligación jurídica. Cambios de política se aplican prospectivamente; periodos emitidos conservan su configuración y límites.

Seleccionar resultados por fecha operativa y contexto conservado de la jornada. Medianoche o cambio de obra no divide automáticamente jornadas ni bolsas. Una jornada abierta figura incompleta; se puede preparar borrador pero se propone impedir publicar un reporte presentado como completo mientras existan bloqueos de evidencia. Si se autoriza publicación parcial, debe tener tipo parcial y alcance inequívoco, nunca conformidad de hechos ausentes.

La versión contiene previsto, registrado original, ajustes admitidos e interpretación calculada en secciones distinguibles. Referencia exacta a `labor_journey_result_versions`, entradas, hallazgos y decisiones usadas, incluyendo algoritmo histórico, política y digests. No recalcular una versión publicada con el algoritmo actual. Guardar representación canónica UTF-8 con orden estable de claves, arrays ordenados por regla documentada, timestamps UTC y duración entera en segundos. No usar floats o textos localizados como magnitudes canónicas. Versionar el formato canónico y generar SHA-256; verificar contenido y referencias al leer. Un digest detecta cambios; por sí mismo no es firma jurídica ni prueba de entrega.

## Datos aditivos propuestos

Seis tablas; sin modificar originales de asistencia. Nombres y partición final de migraciones sujetos a autorización técnica. Propuesta de tres migraciones aditivas: estructura/políticas; reportes e items; manifestaciones y guardas. No fijar aquí números de esquema de publicación.

| Tabla | Contenido y restricciones |
|---|---|
| `labor_report_policy_versions` | Organización/patronal, versión, periodo semanal/configurado, zona, ancla, vigencia, autor, digest; versiones inmutables. Vigencias no solapadas bajo bloqueo de patronal |
| `labor_report_subjects` | Organización/patronal/relación, límites de periodo, política, puntero versión vigente, revisión; UNIQUE identidad+periodo; fila de coordinación transaccional |
| `labor_report_versions` | Sujeto, secuencia, predecesora, payload canónico/digest, formato, creador, sellado/publicación, tipo completo/parcial; UNIQUE sujeto/secuencia; versión publicada inmutable |
| `labor_report_version_items` | Versión, resultado de jornada exacto, digest de entrada/salida, algoritmo y evidencia referenciada; FK compuestas de ámbito, UNIQUE versión/resultado |
| `labor_report_manifestations` | Versión/digest, lado trabajador/empleador, agree/disagree, actor real, motivo, instante servidor, autoridad y credencial utilizadas, comando/digest/recibo, antecedente opcional; append-only |
| `labor_report_publication_events` | Versión, publish/supersede/withdraw, actor, motivo, instante y comando/digest/recibo; inmutable. Retirar publicación no elimina evidencia |

No almacenar contraseñas, cookies, tokens, firmas inventadas ni copias indiscriminadas de datos personales en snapshots. Guardar las referencias mínimas que permiten explicar autoridad e identidad en el instante. FK compuestas incluyen organización y relación; `ON DELETE RESTRICT` para todo original referenciado. CHECK de enums y límites, índices de periodo/relación y UNIQUE organización/command_uuid por servicio. Autoridad y actor pertenecen al mismo ámbito comprobado; el identificador URL nunca basta.

`labor_report_subjects` y punteros de publicación son proyecciones mutables. Manifestaciones, items, eventos y payloads sellados quedan protegidos por guardas DB equivalentes a los originales actuales. Borradores se calculan sin sobrescribir una versión sellada; sólo al publicar se crea la nueva versión completa y evento atómicamente. Reutilizar `labor_control_events` como índice de auditoría, no como sustituto del recibo.

## Estados derivados y correcciones

Cada versión muestra dos líneas independientes: Trabajador: Pendiente/Conformidad/Desacuerdo; Empleador: Pendiente/Conformidad/Desacuerdo. Estado conjunto: pendiente, coincidencia técnica sobre esa versión o desacuerdo. No llamar «firmado», «aceptación legal», «tiempo pagable» ni «cierre definitivo» al estado técnico.

Un cambio de postura se propone como nueva manifestación que referencia la anterior, nunca UPDATE/DELETE. Una transacción exige la revisión esperada del lado; el historial muestra la secuencia completa. Antes de implementar se debe aprobar si y hasta cuándo puede sustituirse una postura; si no se aprueba, sólo admitir una postura por lado/version y resolver cambios mediante nueva versión, sin borrado.

Una nueva versión empieza con ambas partes pendientes, incluso cuando el cambio sea mínimo. La versión previa puede conservar dos conformidades históricas y quedar superada; jamás trasladarlas a la vigente. Retirar un reporte no borra manifestaciones ni genera acuerdo sobre su reemplazo.

## Permisos e identidad

- Trabajador: lectura de su reporte y manifestación personal mediante cuenta autenticada vinculada, verificación vigente y reautenticación reciente propuesta. La cookie laboral o el PIN del kiosco no bastan.
- Empleador: facultades separadas propuestas `reports.view`, `reports.prepare`, `reports.publish`, `reports.manifest`, con organización, patronal y relaciones autorizadas. Publicar y manifestar son comandos independientes.
- Residente: sólo lectura/preparación si se delega explícitamente; ninguna suplantación del trabajador. Una delegación comercial no concede facultades laborales.
- Administrador-empleado: para su propio reporte no puede representar ambos lados como dos personas independientes. Propuesta: otro representante autorizado del empleador; bloquear la segunda postura de la misma cuenta y explicar el motivo. Requiere decisión explícita sobre independencia y conflictos de interés antes de implementar.
- Históricos después de baja: definir vía de acceso personal histórico separada del permiso de checado. No reactivar concesión revocada ni permitir manifestar con una sesión invalidada.

Revisar `credential_version`, estado de cuenta, ámbito y autoridad dentro de cada comando. Una revocación posterior no anula silenciosamente la evidencia ya emitida; deja registro temporal y, si corresponde, una objeción separada. Una revocación anterior impide el comando aunque la pestaña siga abierta.

## Contratos de servicio, idempotencia y carreras

Proponer `ReportPublisher` y `ReportManifestations` reutilizando políticas/actor/transacciones existentes. Endpoints futuros bajo organización: GET lista, GET versión, POST publicar, POST manifestar y GET recibo por comando. CSRF y sesión obligatorios; nunca GET con efectos. Respuesta de lectura incluye versión/digest/revisión y los estados permitidos.

Comando de manifestación: command_uuid, report_version_id, expected_digest, expected_subject_revision, lado explícito, decisión y motivo opcional acotado. El actor se obtiene de la sesión, nunca del cuerpo. Para desacuerdo proponer comentario opcional y enlace a aclaración; no obligar a conceder conformidad para continuar usando el checador.

Orden de bloqueos fijo: identidad/autoridad según servicio común → sujeto → versión y postura del lado. Revalidar versión vigente y autoridad bajo transacción. Publicar crea payload/items/evento y mueve puntero en una sola transacción. Nueva versión concurrente: devolver 409 con enlace a revisar, sin registrar postura sobre contenido que el usuario no vio. Dos comandos iguales devuelven recibo idéntico. UUID reutilizado con otro payload: conflicto registrado, sin cambiar la postura. Dos posturas simultáneas distintas del mismo lado: una gana la revisión; la otra requiere revisar estado. Lados diferentes pueden emitir sin sustituirse.

Ante timeout, la UI conserva sólo comando y digest necesarios para consultar recibo; no contraseña ni copia íntegra del reporte en almacenamiento persistente. Consultar/reintentar el mismo comando antes de crear otro. El recibo del servidor permite recuperar una respuesta perdida; no presupone entrega humana de notificación. Ninguna manifestación se emite offline en esta fase.

## Ajustes y sincronización tardía

AT-OFF-02 recibe originales separados; 5.11 decide admisión. Recepción pendiente no modifica reportes publicados. Un ajuste admitido/recalculo genera nueva evidencia: mostrar «Hay información posterior» y preparar nueva versión que cite exactamente resultados actualizados. No mutar la versión anterior ni asignar conformidad a la nueva. Permitir comparar el cambio por jornada y su procedencia. Si un evento tardío no cambia un resultado, decidir mediante digest y regla de relevancia documentada si corresponde nueva versión; no ocultar evidencia nueva que formara parte del alcance manifestado.

Desacuerdo abre navegación a aclaración existente, sin crear automáticamente propuestas o aceptar decisiones. Aceptar un ajuste en 5.11 no equivale a manifestarse sobre el reporte resultante. Una declaración tardía de obra finalizada conserva su periodo y autorización histórica según la propuesta de ciclo de vida.

## UX y avisos

Bocetos en [diseños](ux/refinamiento-20261129/disenos.html). Trabajador: periodo, organización, etiqueta versión vigente, resumen compacto y dos estados independientes; detalle progresivo Previsto / Registrado / Ajustado / Calculado / Evidencia. Acciones «Estoy conforme con esta versión» y «No estoy conforme»; confirmación explícita nombra periodo y versión. Los IDs técnicos/digest completos van en detalle de evidencia, no como tarea administrativa.

Empleador: tabla responsive por periodo, trabajador y pendientes, filtro de desacuerdos y publicación independiente de manifestación. No seleccionar conformidad masiva por defecto; una futura acción masiva necesitaría un contrato de revisión individual verificable y autorización aparte. 320/390 px: tarjetas y acciones grandes; 768/1440: tabla y panel de evidencia. Texto y símbolos acompañan estados, sin depender del color.

AT-NOT-01 puede simular «Reporte disponible», «Nueva versión» y «Desacuerdo recibido» según preferencias y ámbito. Outbox transaccional, clave deduplicada por destinatario/versión/evento, enlace autenticado. Entrega del aviso no registra postura. Sin Telegram, Push real ni dependencias nuevas.

## Matriz de pruebas previa a implementación

Ejecutar en SQLite memoria y PostgreSQL desechable; carreras reales en PG. No son resultados ejecutados en esta entrega.

| Grupo | Casos y expectativa |
|---|---|
| Periodos | Semana inicial, otro inicio, vigencia futura, zona/nocturna, jornada abierta; límites conservados y sin autocierre |
| Ámbito | Dos organizaciones, dos patronales y dos relaciones; URLs/IDs/digests ajenos denegados |
| Identidad | Trabajador propio, residente suplantando, rol comercial, administrador-empleado; no elevación ni doble representación |
| Autoridad | Revocación antes de enviar, durante revisión, después del recibo; rechazo nuevo y evidencia histórica intacta |
| Expresión | Publicar/abrir aviso/privacidad/ajuste/silencio no confirman; agree/disagree explícitos separados |
| Versiones | Dos conformidades iguales, una pendiente, desacuerdo, versión nueva, retirada; estados derivados correctos |
| Integridad | ALTER/UPDATE/DELETE originales bloqueados, digest alterado detectado, FK cruzada rechazada, algoritmo histórico reproducible |
| Concurrencia | Publicar vs manifestar, dos posturas mismo lado, dos lados, duplicado de publicación, deadlock retry controlado |
| Red | Respuesta perdida, consulta de recibo, reenvío mismo UUID, UUID con otro contenido; sin duplicación ni acuerdo tácito |
| Offline tardío | Recibido pendiente, admitido, rechazado, obra cerrada y credencial revocada; no reescritura ni traslado de posturas |
| UX/privacidad | Cuatro anchos, teclado/foco/lector, estados no sólo por color, sin secretos en drafts/logs, enlace de aviso autorizado |
| Avisos | Simulado, duplicado, preferencia desactivada, canal fallido; no altera la manifestación |

Casos ficticios: Elena Aurora y representante Luis Norte, semana configurable; Elena discrepa por regreso faltante, llega declaración offline, se admite por 5.11 y ambos revisan versión 2. Empresa Mantenimiento Horizonte usa periodo diferente sin compartir evidencia o permisos. Usuario responsable-empleado requiere otro representante para su reporte.

## Decisiones pendientes y autorización posterior

Aprobar semántica de manifestación técnica, acceso histórico tras baja, política de sustitución/retractación, independencia cuando hay roles dobles, manejo de reportes incompletos, ancla semanal, plazos de conservación y nivel de reautenticación. Revisión jurídica separada debe determinar consecuencias y requisitos de prueba; este diseño no emite una opinión legal ni aplica sanciones.

Prompt propuesto: «Apruebo la versión revisada de esta propuesta y las decisiones enumeradas expresamente. Autoriza implementar localmente 5.12, sus tablas/migraciones aditivas y pruebas SQLite memoria/PG desechable, con flags apagados, recibos inmutables, dos manifestaciones independientes y avisos sólo simulados. No publicar, no migrar bases persistentes, no modificar pagos/nómina/sanciones ni inferir efectos jurídicos. Conservar fuentes y datos del entorno de aceptación; integrar sólo después de finalizar su revisión y comparar hashes. Entregar evidencias para aprobación específica.» No ejecutar ese prompt sin autorización posterior.
