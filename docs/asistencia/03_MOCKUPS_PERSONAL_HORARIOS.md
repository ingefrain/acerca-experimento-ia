# CHECADOR ACERCA — Mockups 04: personal, horarios y descansos

**Fase 03 · Versión 0.1 · 28-11-2026**  
**Estado:** propuesta visual estática para revisión del propietario. No autoriza implementación, migraciones, publicación ni cambios de política laboral.  
**Destino:** `docs/asistencia/03_MOCKUPS_PERSONAL_HORARIOS.md` y `docs/asistencia/ux/mockups/personal_horarios/`.

## 1. Alcance y fuentes

Continuación de los lotes 01–03. Se reutilizan los tokens de `ux/mockups/checado_movil/tokens_propuesta.json`, el encabezado y sidebar del lote 03, y la identificación de organización de los diseños móviles. Se revisaron `502_IMPLEMENTACION.md`, `502_PROPUESTA_TECNICA_DOMINIO_LABORAL.md`, `02_WIREFRAMES_INCORPORACION.md`, `02_WIREFRAMES_DOMINIO_LABORAL_Y_RESPUESTAS.md`, `02_WIREFRAMES_HORARIOS_JORNADAS.md`, `DECISIONES_D051_D054.md`, el inventario de pantallas V05 y los mockups del centro de control. Las plantillas, excepciones, tolerancias, obras, descansos y Web Push aún son capacidades previstas. El dominio laboral mínimo 5.02 está implementado localmente, no implica que el checador esté disponible comercialmente. El modelo de acceso de DA-01A/B se conserva; no se rediseña en este lote.

Todos los nombres, números, periodos, fechas, cantidades y horarios son ficticios, y las variantes pueden mostrar estados independientes. No son datos de CPQ ni empleados reales. El horario 07:00–17:00 con pausa 13:00–14:00 recuerda el caso de uso descrito, pero los días, cinco minutos de tolerancia, número de pausas y demás valores son ejemplos de diseño, no políticas de CPQ. El ejemplo nocturno 22:00–06:00 sirve para explicar el cruce de medianoche, no para declarar legalmente válida su duración. No se valida aquí la legislación ni la computabilidad efectiva de pausas.

## 2. Inventario y trazabilidad

15 SVG escritorio (1440 × 920) y 3 SVG móviles (390 × 844). Cinco láminas PNG. Conservar IDs funcionales existentes; las nuevas variantes no crean rutas, permisos ni identificadores funcionales. El manifiesto `ux/mockups/personal_horarios/manifest_mockups_04.json` contiene las dimensiones y SHA-256 de los 18 SVG.

| Archivo | Propósito | Referencia / etapa |
|---|---|---|
| UI-ADM-002_v01_mockup_lista.svg | Padrón; relación, acceso y horario separados | RF-EMP-001/002/003; 5.02 + futura 5.09 |
| UI-ADM-002_v01_mockup_alta.svg | Alta sin cuenta; número automático por defecto | RF-EMP-001; D-048/049; 5.02 |
| UI-ADM-002_v02_mockup_ficha_laboral.svg | Ficha, periodos, asociación y concesión; sección futura de asignaciones | RF-EMP-001/002/003; 5.02, 5.05, 5.09 |
| UI-ADM-002_v02_mockup_baja.svg | Baja de periodo concreto, último día incluido | P502-02; 5.02 |
| UI-ADM-002_v02_mockup_recontratacion.svg | Nuevo periodo; mismo empleado y número | P502-02; D-049; 5.02 |
| UI-ORG-002_v01_mockup_patronal.svg | Entidades patronales e identidad versionada | RF-ORG-002; P502-02; 5.02 |
| UI-HOR-001_v01_mockup_lista.svg | Plantillas, borradores, versiones e historial | RF-HOR-001/003; D-051; 5.09 |
| UI-HOR-001_v01_mockup_editor_fijo.svg | Días, horas, pausa fija, zona y vigencia propuesta | RF-HOR-001/002/003; D-020/051/052; 5.09 |
| UI-HOR-001_v01_mockup_editor_nocturno.svg | Cruce de día y reglas pendientes | RF-HOR-001; RF-JOR-002; D-020; 5.09/5.10 |
| UI-HOR-001_v01_mockup_descansos.svg | Bolsa flexible, pausas y avisos | RF-HOR-003; RF-DES-001/002; RF-NOT-001/002; D-032/044; 5.09 |
| UI-HOR-001_v01_mockup_tolerancias.svg | Herencia o valores específicos de entrada/salida | RF-HOR-002; D-052; 5.09/5.10 |
| UI-HOR-001_v01_mockup_asignaciones.svg | Listado por relación, vigencia y versión | RF-HOR-001; D-051; 5.09 |
| UI-HOR-001_v01_mockup_excepcion.svg | Excepción individual temporal | RF-HOR-001/003; D-051; 5.09 |
| UI-HOR-001_v01_mockup_publicacion.svg | Revisar impacto y publicar versión separada del borrador | RF-HOR-001/003; D-051; 5.09 |
| UI-HOR-001_v01_mockup_asignar.svg | Alta de asignación por periodo laboral | RF-HOR-001; D-051; 5.09 |
| UI-ADM-002_v01_mockup_alta_manual_movil.svg | Numeración manual móvil y campo condicional | D-048/049/056; 5.02 |
| UI-HOR-001_v01_mockup_mi_horario_movil.svg | Consulta de horario propio y excepción futura | UI-HOR-001 / portal personal UI-EMP-001; 5.09, 5.13 |
| UI-DES-001_v01_mockup_agotado.svg | Descanso abierto y saldo agotado | RF-DES-001/002; D-032; 5.06, 5.09–5.10 |

## 3. Personal y entidades patronales

- Separar empleado, número histórico, relación laboral, asociación comprobada de cuenta y concesión de acceso. El padrón incluye personas sin cuenta ni periodo vigente. No convertir una reserva, invitación o usuario en empleado por inferencia. Mostrar información únicamente al ámbito autorizado.
- El alta ofrece tres opciones excluyentes: automática (predeterminada), manual y reserva existente. Mostrar sólo el campo pertinente. La reserva debe comprobarse en el servidor; conservar ceros iniciales (024 y 24 son distintos). No generar un número histórico nuevo para corregir un conflicto de titularidad. Crear el primer periodo es opcional y, cuando se selecciona, revela los campos de entidad patronal, inicio, zona y demás requisitos; la operación conjunta exige permisos y es atómica. No se ha diseñado una variante completa de esos campos en este lote.
- No confundir el estado de una cuenta con su relación laboral. Baja por periodo, fecha final inclusiva, zona del periodo, motivo y revisión esperada; no revoca automáticamente la cuenta, la asociación ni la concesión. Recontratar requiere periodo anterior válido y crea uno nuevo con el mismo número. Conservar el historial. La comprobación de identidad para asociación requiere otro responsable y aceptación autenticada; no basta la invitación. Reparación excepcional de alias aún pendiente.
- Entidad patronal no equivale a obra o sucursal. Conservar la versión conocida al alta/cierre. Un nombre corregido genera otra versión, no modifica la historia; un empleador jurídicamente distinto requiere entidad nueva. El ejemplo de listado y versiones no añade RFC ni datos fiscales cuya definición aún está pendiente.
- La futura información de obra/horario de la ficha se marca como prevista. La implementación de 5.02 no debe mostrar controles futuros como operativos. Los botones habituales se muestran primero; archivo, correcciones excepcionales y detalles secundarios van en configuración avanzada. Restricciones y errores permanecen visibles.

## 4. Plantillas y asignaciones: reglas de diseño

D-051 aprueba plantillas reutilizables y excepciones individuales con vigencia; la publicación, asignación, precedencia y política de transición requieren diseño técnico. Se propone una versión explícita por asignación: guardar borrador no afecta horarios activos, publicar otra versión no reasigna automáticamente, y una nueva asignación o excepción requiere revisión de impacto y vigencia. Esta propuesta es candidata, no una decisión nueva aprobada.

```mermaid
flowchart TD
 A[Crear borrador] --> B[Configurar días, segmentos, descansos y tolerancias]
 B --> C[Revisar límites, vigencia e impacto]
 C --> D{Validación satisfactoria}
 D -->|No| B
 D -->|Sí| E[Publicar versión]
 E --> F[Asignar a relación laboral]
 F --> G[Revisar conflictos y guardar]
 G --> H[Excepción individual si procede]
 H --> I[Revalidar intervalo y motivo]
```

- La asignación se vincula con Employment y versión, no sólo con la cuenta o la persona. Un trabajador con relaciones simultáneas no debe recibir automáticamente la misma asignación en todas ellas. Validar ámbito y periodo activo/programado, fechas, zona, política, revisión y ausencia de solapamiento ambiguo. Una excepción no modifica la plantilla. Propuesta de precedencia: excepción individual vigente > asignación de plantilla > política de empresa cuando exista; resolver alcance y conflictos antes de implementar.
- La variante nocturna muestra el cruce de medianoche mediante +1 y el día de inicio programado. Distinguir fecha laboral, instante UTC, zona/offset y corte semanal; no calcular cumplimiento ni horas extra usando exclusivamente el intervalo programado.
- D-052: tolerancias independientes, heredadas o propias. Clasificar sin redondear ni cambiar instantes. Un marcaje 07:04 ante inicio 07:00 y tolerancia ilustrativa de cinco minutos sigue siendo 07:04. No implica descuento, sanción ni autorización de horas extra. D-053 exige conservar el tiempo real, detectar candidatos y revisar su clasificación; no tratar jornada programada como tiempo trabajado.
- D-054: cambio opcional de obra no cierra jornada, no duplica tiempo ni restablece la bolsa de descanso. El horario no debe cambiar automáticamente por traslado. Las políticas de movilidad y asignación de centros permanecen separadas.
- El botón de publicación deshabilitado representa una revisión pendiente de ejemplo; nunca confiar únicamente en un checkbox para validar reglas. Cambios retroactivos y eventos tardíos pueden producir nueva versión calculada y, cuando cambie un reporte confirmado, requieren nuevas confirmaciones independientes. Conservar originales y versiones anteriores.

## 5. Descansos, avisos y consulta personal

D-032 contempla modalidad fija o flexible acumulativa. En la variante flexible de ejemplo se programan 60 minutos y dos pausas previstas. A los 30 minutos de pausas cerradas más 15 de pausa abierta, quedan 15 minutos; a los 65 acumulados, saldo cero y exceso estimado de cinco minutos. El número de pausas no será un bloqueo de captura real. Mostrar hora y estado de sincronización cuando afecten la certeza del saldo; no interpretar el tiempo local estimado como confirmado por el servidor.

Un descanso programado no crea eventos. No restar una pausa por defecto cuando no ocurrió, no inventar retorno y no cerrar una pausa automáticamente al agotarse su bolsa. Computabilidad según condiciones reales y normativa revisada. Si no existe información suficiente, marcar la jornada incompleta o para revisión. El aviso previo opcional y el aviso de agotamiento requieren revalidar el descanso abierto, versión y autorización; deduplicar, cancelar si ya terminó, manejar retrasos y falta de canal. Web Push todavía no está implementado. El botón Registrar regreso sigue disponible según credencial y política de captura, incluyendo alternativas de contingencia; no castigar ni descartar el hecho.

La consulta personal muestra sólo el horario de la relación autorizada, distinguiendo programado y registrado. No sustituye los reportes personales ni la confirmación bilateral. El móvil de alta es una interfaz de administración autorizada, no un permiso del empleado para darse de alta. La tarjeta de organización y el logotipo temporal respetan el patrón de los lotes anteriores.

## 6. Navegación y validación previa a implementación

Propuesta: añadir Horarios a la navegación interna de Control de asistencia entre Empleados y Obras y centros. No modificar el sidebar exterior aprobado (Agenda → Control de asistencia → Fidelización). Mostrar únicamente funciones contratadas, habilitadas y autorizadas. No conceder al residente administración global; asignaciones sólo si tiene delegación explícita y acotada. El acceso de lectura no implica facultad de publicar, editar o exportar. Aprovisionamiento real y delegación siguen pendientes.

Probar: alta automática/manual/reserva con campos condicionales, errores y recuperación de formulario; duplicados y ceros; baja programada y multiempleador; recontratación y acceso histórico; versiones de patronal y vigencia; borrador vs publicación; conflictos de asignación y excepciones; medianoche, cambios de zona y corte; pausas omitidas o excedidas; avisos duplicados/tardíos; permiso revocado y estados offline. Verificar 320/390 px, escritorio, tablet, foco, teclado, lector de pantalla, contraste y zoom. Las reglas del servidor son autoritativas. No simular marcajes ni estado jurídico por una animación o interfaz.

## 7. Evidencia y límites

18 SVG, 5 PNG y un manifiesto generados. XML y renderizado de cada SVG comprobados; se verificaron dimensiones y límites horizontales de los textos creados y se revisaron las láminas. Se corrigieron glifos de selectores/engranes, ubicación de controles, etiquetas del intervalo y se añadieron revisión de publicación y alta de asignación. Las referencias de logo provienen de los lotes anteriores, no de un activo vectorial oficial; sustituir en implementación. Son vistas estáticas editables/importables a Figma, no un prototipo navegable ni prueba funcional, jurídica o de accesibilidad. No se modificaron los wireframes, mockups previos, tokens, código, datos ni infraestructura de Acerca. Próximo lote: jornadas calculadas, aclaraciones, ajustes, reportes personales, confirmaciones y trazabilidad.
