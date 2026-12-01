# 5.11 — Incidencias, aclaraciones y ajustes

29/11/2026. **Propuesta original conservada como antecedente.** Alcance ordinario autorizado e implementado localmente: [informe 5.11](511_IMPLEMENTACION_INCIDENCIAS_AJUSTES.md), 86→88. Facultades aprobadas separadas; responsable propone/resuelve para otro, nunca su relación propia; residente sin resolución ni jornada completa. 5.12/5.11B pendientes. Las referencias futuras siguientes corresponden al diseño previo, salvo límites jurídicos/adjuntos/compensación/bilateral aún pendientes.

**Antecedente:** Requiere un alcance posterior de implementación local y revisión de las facultades que impliquen reconocimiento por las partes. Base: 5.10 local, originales 5.06, contextos 5.09 y evidencia 5.07/5.08. No hay migraciones 5.11 creadas.

## 1. Separación de responsabilidades

Mantener cinco capas independientes: previsto histórico; original recibido; interpretación técnica calculada; acuerdos/ajustes expresamente admitidos; manifestaciones personales de cada parte. Regularizar una jornada no equivale a aceptarla por el trabajador. Un responsable no confirma en nombre del empleado por haber capturado con PIN o asistido; un recibo de privacidad tampoco es conformidad laboral.

Los hallazgos automáticos 5.10 son información derivada inmutable, no expedientes resueltos ni sanciones. Un episodio aritméticamente completo puede conservar declaraciones pendientes. El estado del autómata online y la versión calculada son objetos distintos.

## 2. Modelo aditivo propuesto

| Entidad futura | Contenido y garantías |
|---|---|
| Casos | Organización, patronal, relación, referencias a hechos/resultados, clase, apertura y autor. Folio legible; únicos por causa/origen para evitar duplicados automáticos. |
| Actuaciones del caso | Secuencia append-only de solicitud, propuesta, observación, revisión, decisión, notificación y desacuerdo. Autor real, rol/facultad, recepción UTC y motivo. |
| Evidencias adicionales | Metadatos, hash, procedencia, alcance, tipo, tamaño, carga autorizada, conservación y análisis; almacenamiento privado. Sin URLs públicas ni sustitución del original. |
| Versiones de propuesta | Extremos propuestos, zona/offset explícitos, fecha declarada distinta de recepción, procedencia, justificación, política y referencias de originales; hash canónico. |
| Decisiones de admisión | Propuesta exacta/hash, decisión motivada, facultad, revisión esperada y conflictos resueltos. Inmutable; rectificación posterior separada. |
| Proyección admitida | Overlay de hechos efectivos con procedencia y referencias a decisión, sin UPDATE del original ni cambio silencioso de pending_review a applied. |
| Correcciones de estado operativo | Comando autorizado independiente con estado/revisión previos esperados, propuesta admitida, estado resultante, razón y autor; conserva la cadena de evidencia. |
| Manifestaciones posteriores | Parte, identidad propia, versión/digest de resultado y conjunto de acuerdos exactos. No delegar automáticamente la manifestación del trabajador. |

Claves compuestas organización/patronal/empleado/relación, referencias a resultado mediante `(organization_id, employment_id, id, input_digest)`, autorización en lectura y escritura y auditoría inmutable. Las transiciones se registran; un estado materializado es reconstruible desde actuaciones, nunca el único historial.

## 3. Flujo cotidiano

1. Bandeja «Por revisar»: trabajador, fecha operativa, motivo comprensible y hechos disponibles. Filtros simples; datos técnicos plegados.
2. «Revisar»: línea temporal original al lado de propuesta. Entrada/salida omitida o descanso incompleto: solicitar hora y motivo, sin precargar silenciosamente el horario como hecho. Zona y fecha visibles en nocturnos; detectar hora ambigua/inexistente.
3. El trabajador puede presentar aclaración propia y evidencia, o el responsable proponer regularización según facultad. No se obliga al trabajador a aceptar la propuesta para seguir marcando.
4. «Revisar cambio»: mostrar qué intervalo cambiaría, cálculo anterior/propuesto y estado operativo afectado. La simulación no guarda un hecho admitido ni modifica saldo.
5. «Resolver»: admisión o rechazo motivados bajo facultad específica. No reutilizar la autoridad de consultar/calcular para decidir ajustes. Una discrepancia se conserva, sin «último gana».
6. Si procede, producir nuevo resultado 5.10 ligado a los ajustes admitidos. Mantener anterior e informar diferencias. La admisión no constituye aceptación bilateral.
7. Si falta modificar el autómata online, presentar una acción separada «Corregir estado de checado», con revisión esperada y efectos explícitos; no ocultarla dentro de «Guardar».
8. Abrir revisión posterior por cada parte sobre la nueva versión. Una confirmación vieja no se traslada a un cálculo nuevo.

## 4. Incidencias y tratamiento

| Caso | Criterio |
|---|---|
| Entrada/salida omitida | Hora propuesta como declaración, evidencia y resolución; nunca crear extremo por horario o medianoche. |
| Descanso sin inicio/regreso | Mantener lo conocido; propuesta de extremo o reconocimiento de que no puede determinarse. No convertir falta de regreso en cierre automático. |
| Marcaje incompatible | Comparar original, estado conocido y secuencia admitida; conservar comprobantes de applied y pending_review. |
| Exterior/indeterminado GPS | Revisar evidencia de precisión, vigencia, contexto y explicación. Ni presencia infalible ni ausencia automática. |
| Declaración offline | Recepción real y hora declarada separadas, origen/autorización histórica y conflictos online; admisión previa a cálculo. |
| Solicitud rechazada/desacuerdo | Conservar argumentos, evidencias y versión; informar al titular, sin borrar solicitud. |
| Cambio después de revisión de las partes | Nuevo ajuste y nuevo resultado; anterior histórico; nueva manifestación explícita. |

## 5. Contrato de recálculo e integridad

La entrada futura de 5.10 incluirá `admitted_adjustments` ordenados por secuencia de decisión y su hash, política/algoritmo versionados y `agreements` referenciados. Hoy ambos son vacíos; no existe una API pública que admita ajustes arbitrarios. Conservar el calculador v1 para reproducir el código histórico; un nuevo algoritmo debe tener implementación separada y pruebas de reproducción de v1. Nunca cambiar semántica conservando el mismo identificador.

Identificar intervalos por origen, extremos y digest del resultado. El cálculo admite sólo decisiones vigentes verificadas de la misma relación; no interpreta evidencia libre como autorización. El nuevo digest cambia cuando cambia el conjunto admitido, no por abrir la pantalla o avanzar el reloj. La asociación de acuerdos no modifica la duración original; evita duplicar cálculo entre jornadas y permisos.

Concurrencia: lock por relación compatible con el motor online; revisión de caso/propuesta/estado esperada; una única decisión idempotente por comando y digest. Si llega un marcaje mientras se revisa, el preflight de confirmación debe fallar con conflicto y mostrar hechos nuevos. Transacción atómica para admisión y referencias; corrección operativa separada y explícita, con replay seguro. No cerrar una jornada mediante UPDATE directo del stream fuera de ese servicio.

## 6. Permisos y consulta

Proponer facultades separadas `incidents.view`, `adjustments.propose`, `adjustments.resolve`, `attendance.state.correct`, `recognition.employer`, más autorización personal propia para solicitud y manifestación. Ninguna deriva de administrador comercial, operador de incorporación, terminal o suscripción push. Las facultades resolutivas y su posible separación de funciones requieren aprobación antes de implementarlas.

Residentes: mantener restringidas jornadas completas que cruzan obras; una política futura deberá definir minimización, evidencia visible y coordinación sin revelar hechos ajenos. No agregar «centro actual» como filtro aparente de un resultado global. Titular: sesión personal, concesión aceptada vigente/histórica autorizada, asociación y relación exacta; revocar acceso laboral no revoca otros accesos de cuenta.

## 7. Permisos y compensación

Ver [propuesta independiente](PROPUESTA_PERMISOS_COMPENSACION_TIEMPO.md). Es diseño opcional por organización, apagado por defecto; no existen bolsa, saldo, migraciones ni gestión operativa. La decisión técnica de regularización no genera saldo ni deuda. Las posibles recuperaciones son intervalos referenciados, no horas reconocidas automáticamente.

## 8. Matriz de aceptación propuesta

1. Salida omitida: propuesta motivada, simulación, admisión, resultado nuevo; original/recibo anterior idénticos.
2. Entrada omitida: declaración pending permanece; extremo admitido procede de decisión, no del horario.
3. Descanso incompleto: no restar duración inventada; negativa mantiene incompleto.
4. Dos propuestas simultáneas: sólo revisión vigente se resuelve; segunda recibe conflicto sin perder contenido.
5. Marca online concurrente: cambia revisión; requiere nueva revisión humana antes de corregir estado.
6. Reintento mismo UUID/payload: un acto y un resultado; payload diferente se rechaza y conserva conflicto.
7. Geografía exterior/incierta: resolución motivada, sin certificar presencia ni ausencia por sí sola.
8. Titular ajeno, otra patronal/organización, residente por centro: denegación sin filtrar evidencia.
9. Offline duplicado o tardío: acuse por elemento, conciliación, nuevo digest y revisión posterior.
10. Confirmación previa: conserva versión anterior; no se hereda a la nueva.
11. Evidencia maliciosa: límites, cuarentena, autorización de descarga, contenido escapado y sin URL pública.
12. Contrato de algoritmo: reproducción v1 intacta; v2 añade overlay sin mutar originales.
13. Permiso y recuperación: criterios de la propuesta independiente, sin contabilización automática.

## 9. Decisiones pendientes

Facultades exactas de resolución/corrección operativa; participación/revisión de las partes y plazos; conservación/retención de evidencia; política de desacuerdo; visibilidad de jornadas multiobra; vigencia definitiva offline; reglas jurídicas y contractuales de permisos/compensación. No bloquean el motor técnico local 5.10 ni autorizan su habilitación real.
