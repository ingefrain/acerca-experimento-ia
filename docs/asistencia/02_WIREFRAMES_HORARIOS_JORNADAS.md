# ACERCA Asistencia — Recorrido UX de horarios, descansos y jornadas

**Versión:** V01 · **Fecha:** 28-11-2026 · **Estado:** wireframes de baja fidelidad, candidatos a revisión, sin autorización de implementación. Guardar en `docs/asistencia/`. Basado en el inventario V05, requisitos y decisiones D-051–054 aprobadas. El diseño no sustituye criterios jurídicos ni la implementación de DA-01A/B.

## 1. Objetivo y límites

Administrar horarios reutilizables, asignar vigencias y excepciones, configurar descansos, visualizar registros y revisar resultados sin confundir horas programadas con las trabajadas. Mantener los identificadores originales y agrupar variantes. Datos ficticios: CPQ se utiliza como referencia, no se han creado empleados, obras o políticas reales. En CPQ se informó horario habitual de 07:00 a 17:00, comida usual de 13:00 a 14:00, a veces variable u omitida, y traslados frecuentes. No se conocen los días de trabajo, la disponibilidad real del trabajador durante el descanso ni el cómputo jurídico de todas las jornadas. La bolsa de 60 minutos con dos pausas es ejemplo de Grupo Talento, no política aprobada para CPQ. La tolerancia de cinco minutos, fechas de vigencia y ejemplo nocturno son valores ilustrativos.

## 2. Inventario y trazabilidad de archivos

Todos los SVG se encuentran en `ux/wireframes/jornadas/`. Los siete diseños de escritorio tienen 1280 × 800; cuatro móviles, 390 × 844. Son vectores importables a Figma, sin interacción ni datos conectados.

| Archivo | Actor / propósito | Requisitos y flujos | Estado principal |
|---|---|---|---|
| UI-HOR-001_v01_lista.svg | RH autorizado; listar plantillas | RF-HOR-001/003; FL-02/20 | Borrador, vigente, histórico |
| UI-HOR-001_v01_editor_fijo.svg | RH; días, horario, descansos, vigencia y tolerancias | RF-HOR-001/002/003; FL-02/20 | Edición de borrador |
| UI-HOR-001_v01_editor_nocturno.svg | RH; cruce de medianoche y fecha laboral | RF-HOR-001, RF-JOR-002; FL-20 | Revisión de reglas |
| UI-HOR-001_v01_descansos.svg | RH; bolsa flexible y avisos | RF-HOR-003, RF-DES-001/002, RF-NOT-001/002; FL-20/21 | Configuración flexible |
| UI-HOR-001_v01_asignaciones.svg | RH/residente sólo con delegación expresa; asignar versión y excepciones | RF-HOR-001; FL-02/20 | Vigencia, historial |
| UI-JOR-001_v01_lista.svg | RH/residente dentro de alcance | RF-JOR-001/002/003, RF-INC-001; FL-11/20 | Calculada, incompleta, revisión |
| UI-JOR-001_v01_detalle.svg | RH/residente sólo lectura o revisión delegada | RF-HOR-002, RF-JOR-001/002/003, RF-ACL-001; FL-11/13/20 | Originales y clasificación pendiente |
| UI-JOR-002_v01_historial.svg | Empleado con sesión propia | RF-REP-001, RF-JOR-001/002; FL-15/16 | Historial personal |
| UI-JOR-002_v01_detalle.svg | Empleado con sesión propia | RF-REP-001, RF-ACL-001; FL-12/15 | Jornada y aclaración |
| UI-DES-001_v01_agotado.svg | Empleado con credencial laboral para captura o sesión para consulta | RF-DES-001/002, RF-NOT-001/002; FL-20/21 | Descanso abierto, bolsa excedida |
| UI-CEN-004_v01_traslado.svg | Empleado o residente autorizado según operación | RF-CEN-002, RF-JOR-002; FL-29 | Cambio de obra opcional |

Esta entrega añade 11 archivos; no sustituye UI-DES-001_v01_abierto.svg del recorrido checado. No crear nuevos IDs para variantes. Las imágenes REVISION_HORARIOS.png, REVISION_JORNADAS.png y REVISION_MOVIL.png son vistas de conjunto para revisión.

## 3. Reglas de interacción y datos

### Horarios y asignaciones (D-051/052)

- Plantilla contiene nombre, versión, zona horaria IANA, días, segmento(s) programados, cruces de medianoche, política de pausas y tolerancias. Publicar versión exige permiso; guardar borrador no cambia horario activo. Asignación liga relación laboral a versión y vigencia. Excepción individual no reescribe plantilla ni historial; debe mostrar impacto y conflictos antes de guardar. Fechas de vigencia, precedencia y retroactividad son propuestas por cerrar en diseño técnico. Evitar rangos ambiguos o solapados; cuando hay varios horarios no inventar asignación.
- Tolerancia de entrada y salida sólo clasifica desviaciones, no ajusta marcas ni intervalos. Si entrada 07:02 y tolerancia de 5 min, puede quedar dentro del margen, pero la entrada sigue siendo 07:02. No usar esta clasificación para descontar o acreditar tiempo por sí sola. Validar política vigente, conservar versión aplicada y auditar cambios.
- Jornada 22:00–06:00 se representa como intervalo cruzando medianoche (+1); es ejemplo estructural, no validación de límites nocturnos. Motor debe distinguir fecha laboral, instantes UTC, zona/offset y corte semanal, conforme a reglas aprobadas.

### Descansos (D-032)

- Configurar modalidad fija o flexible acumulativa; presupuesto, número/tipos, ventanas cuando proceda, avisos previo opcional y agotamiento. La programación no crea eventos. Mostrar acumulado cerrado + duración del descanso abierto, saldo no negativo y exceso separado. Un evento adicional o excedente no se descarta; puede generar incidencia.
- La pausa registrada no es necesariamente tiempo no computable. Aplicar reglas laborales revisadas y condiciones reales. Si no consta retorno o la pausa no ocurrió, no inventar fin, restar automáticamente una hora ni marcar ausencia. Sin evidencia suficiente, presentar estado incompleto/pendiente y canal de aclaración.
- Aviso de servidor revalida descanso abierto y última versión antes de enviar; un aviso lógico por umbral, sin repetición por reintento. Web Push y correo según disponibilidad y autorización; fallo/denegación no impiden registrar ni alteran tiempos. Captura offline tardía puede invalidar una alerta ya emitida: conservar envío como aviso, no evidencia de que seguía descansando. No prometer avisos cuando no hay conectividad.
- En UI-DES-001 la acción de captura sigue su política de punto/ubicación. El botón de aclaración requiere sesión personal; no permitir consultar expedientes desde cookie de marcaje. Si la sesión no existe, solicitar autenticación al entrar al flujo privado.

### Jornadas y revisión (D-053)

- Separar horario programado, eventos originales, intervalo registrado, pausas registradas, tiempo computable calculado, clasificación preliminar y jornada reconocida. Los estados «calculada», «por revisar», «incompleta», «sin registros» y «confirmada por ambas partes» son distintos. No etiquetar ausencia por falta de datos, rechazo GPS o cola offline desconocida.
- En el ejemplo de UI-JOR-001/002, 07:02–17:00 son 9 h 58 min de intervalo; si la pausa real de 60 min no computa, el tiempo efectivo sería 8 h 58 min; si computa en todo o parte, el total cambia. No mostrar horas extra numéricas sin reglas y contexto semanal suficientes. Horas extraordinarias son clasificación laboral, no cálculo automático de nómina. El revisor registra motivo, versión y alcance; no modifica originales. La UI del empleado es de consulta y aclaración, no edición de tiempos.
- No equiparar una jornada calculada con reporte bilateral; si un registro offline llega después de una confirmación, conciliar y generar nueva versión cuando cambie el contenido, conservar ambas manifestaciones históricas y solicitar confirmaciones nuevas.

### Traslado (D-054)

- Seleccionar obra destino autorizada y confirmar con POST, conservar instante/centro/actor, aplicar política geográfica cuando corresponda. No cerrar jornada ni reiniciar bolsa; no duplicar eventos de entrada/salida. El registro de traslado es opcional. La falta de cambio explícito no impide una salida válida en otro centro permitido. No interpretar desplazamiento como descanso ni atribuir duración no observada. La clasificación de tiempo de traslado se resolverá con el cliente y revisión jurídica.
- Si no hay Internet, sólo la terminal preparada del residente puede usar modalidad offline inicial, según paquete, vigencia y alcance aprobados. Para móvil del empleado, ofrecer alternativa sin simular éxito. Sin permiso actual en servidor, conservar intento o conciliar según diseño AT-OFF-01; nunca considerar autorizado por una copia desactualizada.

## 4. Diagramas de flujo complementarios (sin renumerar los existentes)

### FL-02 / FL-20 — Plantilla, asignación y excepción

```mermaid
flowchart TD
 A[Responsable autorizado] --> B[Crear borrador de plantilla]
 B --> C[Configurar días, segmentos, pausas y tolerancias]
 C --> D{Reglas y vigencia válidas?}
 D -- No --> B
 D -- Sí --> E[Publicar nueva versión]
 E --> F[Asignar versión a relación laboral]
 F --> G{Excepción individual?}
 G -- Sí --> H[Definir intervalo y motivo]
 G -- No --> I[Validar asignación y conflictos]
 H --> I
 I --> J{Solapamiento ambiguo?}
 J -- Sí --> K[Corregir sin alterar historial]
 J -- No --> L[Guardar con versión, actor y vigencia]
```

### FL-20 / FL-11 — Derivar y revisar jornada

```mermaid
flowchart TD
 A[Eventos originales y ajustes autorizados] --> B[Resolver versión de horario, asignación y reglas]
 B --> C{Datos suficientes?}
 C -- No --> D[Incompleta o revisión; sin inventar tiempos]
 C -- Sí --> E[Construir intervalos y pausas]
 E --> F[Determinar computabilidad según reglas]
 F --> G[Calcular tiempo y desviaciones]
 G --> H[Clasificar posibles extraordinarias]
 H --> I[Revisión con motivo y versión]
 I --> J[Guardar resultado calculado o reconocido]
 D --> K[Aclaración o conciliación]
 K --> A
 J --> L[Reporte y confirmación bilateral según FL-14]
```

### FL-21 — Descanso abierto y avisos

```mermaid
flowchart TD
 A[Inicio de pausa confirmado] --> B[Calcular saldo y programar umbrales]
 B --> C{Sigue abierta al evaluar?}
 C -- No --> D[Cancelar aviso pendiente]
 C -- Sí --> E{Umbral alcanzado?}
 E -- No --> B
 E -- Sí --> F[Revalidar identidad, versión y canal]
 F --> G[Emitir aviso deduplicado si es posible]
 G --> H[Conservar descanso abierto]
 H --> I[Empleado registra regreso real]
 I --> J[Actualizar acumulado y revisar exceso]
```

### FL-29 — Cambio opcional de obra

```mermaid
flowchart TD
 A[Jornada abierta] --> B[Empleado elige registrar traslado]
 B --> C[Selecciona destino]
 C --> D{Centro permitido y política satisfecha?}
 D -- No --> E[Alternativa o incidencia]
 D -- Sí --> F[Registrar cambio con origen, destino y procedencia]
 F --> G[Conservar jornada y bolsa acumulada]
 G --> H[Continuar trabajo]
 A --> H
```

## 5. Permisos y acceso

| Operación | Admin/RH con facultad | Residente delegado | Empleado |
|---|---|---|---|
| Crear/publicar plantillas y políticas | Sí | No por defecto | No |
| Asignar plantilla/excepción | Sí | Sólo facultad y personal acotados | No |
| Consultar jornadas de equipo | Según permiso | Sólo su ámbito autorizado | No |
| Revisar y clasificar posibles extraordinarias | Permiso específico | Sólo delegación específica | Consulta de lo propio |
| Editar originales | No | No | No |
| Registrar traslado | Sólo como captura asistida explícita si autorizado | Según alcance, actor real | Propio, opcional |
| Solicitar aclaración | Según facultad | Sólo casos autorizados | Propia, con sesión |
| Confirmar reporte | Lado patronal explícito si autorizado | Lado patronal sólo si delegado | Lado trabajador propio |

Las facultades de residente no heredan permiso de toda la empresa de DA-01A. Conservar el modelo de concesiones laborales separado del acceso a la cuenta global. No dar permisos de RH a titulares de cookie laboral, terminal o suscripción push. La confirmación del empleado no se delega al residente. La baja laboral bloquea captura nueva, no implica borrar historia; consulta histórica autenticada según política.

## 6. Pruebas de aceptación candidatas

| ID de caso propuesto | Resultado esperado |
|---|---|
| UX-HOR-01 | Dos empleados comparten plantilla; publicar V2 no altera V1 ni su historial. |
| UX-HOR-02 | Excepción individual de un día aplica sólo en su vigencia; solapamiento incompatible rechazado. |
| UX-HOR-03 | Jornada que cruza medianoche mantiene relación y continuidad, con cortes conforme a reglas revisadas. |
| UX-HOR-04 | Entrada 07:02 dentro de tolerancia de 5 min conserva 07:02 y todo el tiempo registrado. |
| UX-DES-01 | 20 min cerrados + 30 min abiertos de 60 = 50 usados, 10 de saldo; 45 abiertos = 65 usados, 5 de exceso. |
| UX-DES-02 | Descanso programado omitido o regreso faltante no se restan/cierran por horario. |
| UX-DES-03 | Al agotarse bolsa se emite aviso una vez si procede; no se genera marca. Fallo del canal no modifica jornada. |
| UX-JOR-01 | Horario excedido conserva tiempo y posible extra; sin reglas/contexto suficiente muestra pendiente. |
| UX-JOR-02 | Cambio opcional A→B no reinicia bolsa ni genera otra jornada; obra fuera de alcance no aceptada. |
| UX-JOR-03 | Captura tardía se concilia sin alterar originales; cambios de reporte confirmado requieren nueva versión. |
| UX-JOR-04 | Empleado consulta sólo historia propia; residente no accede a otra obra por manipular ID, ni eleva permisos. |
| UX-JOR-05 | Fallos de GPS/red y estado desconocido no se representan como ausencia automática o marca confirmada. |

Las pruebas son especificaciones futuras; no se ejecutó código de Acerca. Probar además cambios de fecha/zona, UTC, límites semanales, descanso computable, falta de pausa, concurrencia de ajustes, turnos incompletos, recontratación y conservación.

## 7. Entrega, revisión y siguiente recorrido

- Importar SVG en Figma y conservar IDs/variantes. No aprobar colores definitivos ni identidad de CPQ sin activos reales. Para mockups, usar patrones actuales de Acerca (morado/azul de sus capturas), marca empresarial cuando corresponda y contraste accesible. Versionar revisiones, no sobrescribir wireframes previos. Adaptar pantallas de administración a móvil y comprobar 320/390 px en etapa siguiente.
- Consolidar D-051–054 y criterios en los documentos vigentes del repositorio al cerrar el trabajo actual de Codex; este paquete añade archivos, no reemplaza SRS, inventario ni matriz de permisos. Próxima actividad de UX: UI-ACL-001/002, UI-CON-001/002 y UI-REP-001 (aclaraciones, ajustes, reportes y confirmaciones bilaterales).
- Pendientes de CPQ: días laborables habituales, tiempo sin Internet y si se puede abandonar obra durante comida. Pendientes de diseño: precedencia exacta de reglas, tolerancias, periodos de revisión, cierre y criterios jurídicos. La matriz normativa existente sigue pendiente de validación definitiva de lineamientos STPS. No se realizó una nueva búsqueda normativa en esta entrega.
