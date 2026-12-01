# Asistente de configuración guiada — implementación local

30/11/2026, Ciudad de México. **Preparar una obra implementado en la copia refinada**, esquema existente **91**, marcador **#4338CA 🧭**. Sin nuevas tablas, migraciones, dependencias, permisos, commits, push ni despliegues.

## Ubicación y separación

Fuente exclusiva: `C:\Users\ing_e\AppData\Local\Acerca\ux-refinamiento-20261129\site`. El checkout original y worktree auxiliar no recibieron cambios. Se cotejaron **1.473 fuentes originales**, sin diferencias frente a la referencia inicial. Inventario acumulado de revisión: **91 fuentes**, de las cuales **19 cambian en esta intervención**. El inventario no es un paquete de publicación: [cotejo — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

- **Propietario:** http://localhost:8830/evaluacion-local. Conserva un administrador ficticio y cero organizaciones, empleados, relaciones, obras, puntos, placas o marcajes. Accesos existentes por archivo privado indicado en el manual; no se copian aquí.
- **Verificación:** http://localhost:8831. Nueva organización ficticia «Constructora Guía Ficticia», separada de «Constructora Aurora V02 Ficticia», para probar configuración sin alterar el recorrido anterior.
- Los lanzadores V02 conservan conexión exclusiva a su SQLite privada y rechazan conexiones ajenas antes de abrir PDO. No se usó `.env` habitual, `acerca_dev`, MySQL ni PostgreSQL persistente. Las instancias históricas no se resetearon.
- No se consultó ni intervino DEMO o producción. Su estado sigue siendo el último documentado; esta revisión no afirma comprobaciones remotas nuevas.

## Interfaz disponible

Accesos desde el panel de preparación, **Organización → Preparar una obra**, lista de obras y **Continuar configuración** de su ficha. Ruta GET `laboral/{org}/preparar/{center?}`, nombre `labor.wizard`. Siete pasos con anterior/continuar, posición del recorrido y comprobaciones derivadas. La barra indica la posición, no un porcentaje de aptitud operativa.

1. Crear o reutilizar obra; alta patronal si falta y existe facultad expresa.
2. Elegir lugar y método; crear o reutilizar punto.
3. Consultar placa existente, generar o reasignar usando el formulario vigente. Se preselecciona el punto elegido.
4. Revisar política de ubicación y, cuando corresponda, configurar una geocerca mediante el formulario existente dentro del recorrido. Se advierte el alcance empresarial de la política.
5. Registrar trabajadores, reutilizar personas del padrón mediante búsqueda/paginación y agregar relación; crear/asignar horario sin abandonar el asistente. Se conservan sugerencias modificables de patronal y horario únicos. Una política any_active no exige asignaciones redundantes.
6. Elegir método para revisar requisitos. **Esta elección no es configuración persistida ni activa credenciales o dispositivos.**
7. Resumen de datos guardados, pendientes indispensables, revisión autorizada, recomendaciones, opcionales y prueba operativa pendiente. Consultar obra, volver al panel y abrir prueba/gestión de terminal según modalidad.

Los métodos actuales personal/portátil/kiosco necesitan punto y placa en su contrato operativo; no se inventó un modo sin placa ni se obliga a imprimirla para captura asistida. «Preparar sólo la obra por ahora» no exige placa, ubicación o dispositivo y puede retomar directamente el resumen. La política empresarial de ubicación se respeta; falta de permiso se muestra como no evaluada, nunca como apagada.

## Integración y conservación

`LaborWizardController` compone consultas autorizadas: datos de `LaborCenterController`, `LaborControl`, `LaborPolicy`, `ScheduleAccess` y formularios de `LaborController`. Se extrajeron parciales de obra/punto/placa/empleado y se reutilizan en sus pantallas anteriores. **No hay endpoint nuevo de escritura del asistente** ni un segundo dominio de administración.

Las operaciones conservan sus rutas/servicios, facultades, Origin/CSRF, revisión, sellos y comandos. El controlador de ubicación añade confirmación JSON después de guardar, manteniendo el redirect tradicional. `admin-ux.js` ofrece un evento de operación confirmada para actualizar el mismo recorrido; sin asistente mantiene su comportamiento previo.

`wizard.js` compone navegación y tareas con HTML autorizado. Su almacenamiento local contiene únicamente el cursor/URL, por usuario y organización, sin progreso, padrones, credenciales ni comandos. Volver recalcula los hechos reales del servidor. Abandonar/cancelar no elimina obras, personas, placas o horarios guardados. Los formularios pendientes conservan la protección de navegación existente. Si el panel tiene otra organización activa, se ocultan las altas de dominio y se exige cambiar explícitamente de contexto; no se cambia la sesión en silencio.

Se conservan comandos originales ante respuesta incierta: las altas idempotentes ofrecen recuperar/reintentar el mismo comando; una operación no idempotente no habilita reenvío automático. Una confirmación de servidor seguida de fallo al refrescar ofrece consultar el resultado guardado. La ausencia de botón nunca sustituye validación del servidor.

La preparación personal permanece pendiente de revisión autorizada: cuenta, asociación aceptada, aviso y credencial no se deducen del acceso a centros. La preparación de terminal requiere operar el dispositivo concreto y sigue su ruta existente; el kiosco no se activa desde el wizard ni se cierra la sesión administrativa por sorpresa. La prueba operativa **nunca se marca satisfactoria automáticamente**. No se crearon marcajes ni constancias jurídicas para completar pasos.

## Pruebas y evidencia

**104 casos, 723 aserciones, cero fallos/errores/omitidos** en SQLite en memoria: [regresión final — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Incluye LaborWizardTest, LaborAdminUxV02Test, LaborConfigurationUxTest, LaborNavigationCompatibilityTest, LaborCenters505Test, LaborGeolocation507Test, LaborSchedules509Test y LaborSchedules509AdditionalTest.

Tras precisar la reanudación de la modalidad opcional, se repitieron los **14 casos focalizados**, con **122 aserciones y cero fallos**: [última ejecución del asistente — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Son repetición de esos casos, no 14 pruebas distintas adicionales. Sin cambios de esquema/SQL del dominio, no se repitió el laboratorio PostgreSQL ni una auditoría general.

| Comprobación | Evidencia |
|---|---|
| Empresa vacía y obra parcial | Navegador real y pruebas GET sin escrituras de progreso |
| Altas de patronal, obra, punto y placa | Formulario autorizado, respuesta confirmada y avance actualizado por AJAX |
| Empresa sin personal | Mensaje y alta dentro del asistente |
| Horario y selección única | Revisión sellada, guardado real, sugerencia editable al incorporar |
| Recuperación de alta | Respuesta perdida simulada en cliente después de confirmar servidor; dos intentos con mismo command_id, una persona |
| Reutilizar persona | Segunda persona creada sin relación; se agregó una relación mediante su formulario existente sin duplicar ficha |
| Reutilizar obra/placa | Consulta y continuación sin nueva alta |
| Política any_active | Trabajador habilitado sin asignación individual adicional |
| Política de ubicación | Cambio autorizado en empresa ficticia y círculo de coordenadas ficticias dentro del recorrido |
| Cancelar y retomar | Punto sin guardar descartado; obra conservada; cursor continúa tras dos visitas a la raíz |
| Permisos | Organización/centro/punto ajenos, revocación, contexto distinto, Origin y facultad geográfica rechazados |
| Sin falsa preparación | Planificación opcional; terminal/identidad/prueba pendientes; elección de método excluida del conteo guardado |
| Teclado y responsive | Enter abre modal, Escape cierra sin cambios y devuelve foco; cuatro anchos sin desbordamiento horizontal |

Navegador Edge local mediante CDP, datos ficticios, anchos **320, 390, 768 y 1440 px**: **80 PNG de implementación (20 estados)** y **12 PNG de prototipo CSV (3 estados)**, carpetas separadas. Las capturas del recorrido reflejan el instante de cada operación; `resumen-final-real`, `trabajadores-configurados`, `obra-parcial-retomada` y `modalidad-planificacion` son vistas finales regeneradas. [Registro — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [referencia ilustrada](ux/asistente-obras-20261130/REFERENCIA.html), [galería permanente](GALERIA_UX.html). La galería conserva históricos: 413 interfaces y 33 comparaciones; administración usa escritorio por defecto. Se verificaron 2.215 enlaces/imágenes locales del índice, referencia y prototipo, filtros y teclado.

Revisión visual realizada sobre modales de alta, horario, ubicación y resumen, escritorio y móvil. No es una certificación de accesibilidad; quedan pruebas humanas con lector de pantalla y dispositivos físicos.

## Datos al cierre

[Conteos y marcador efectivos — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

| Entorno/empresa | Personas | Relaciones | Obras | Puntos | Placas | Marcajes online | Declaraciones offline |
|---|---:|---:|---:|---:|---:|---:|---:|
| Propietario 8830 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| Verificación, Aurora histórica | 2 | 1 | 1 | 2 | 1 | 6 | 8 |
| Verificación, Guía nueva | 2 | 2 | 2 | 1 | 1 | 0 | 0 |

Guía tiene un horario y una asignación de horario. Aurora conserva sus tres decisiones de ajuste; Guía no tiene decisiones. La obra parcial no recibió el punto cancelado. No se crearon cuentas personales, invitaciones ni credenciales laborales al incorporar a las dos personas; sólo se creó el responsable ficticio de la nueva organización mediante el mecanismo de evaluación existente.

## Incidencias encontradas y resueltas

- El contexto de organización no se inyecta en las rutas `/laboral` igual que en `/admin`: se resolvió una vista de lectura comprobando membresía y organización de sesión; las escrituras conservan sus verificaciones originales.
- La variable de modalidad colisionaba con `$method` de formularios compartidos. Se renombró a `$captureMethod` y se añadieron pruebas para impedir métodos HTTP inválidos.
- Se corrigió la lectura del redirect al crear obra; la prueba repitió una creación nueva y comprobó que continúa por AJAX dentro del mismo documento, sin repetir la primera alta confirmada.
- El cursor raíz sobrescribía una obra recordada: ahora sólo se recuerda una obra concreta. La planificación no obliga a retomar pasos que son opcionales.
- La espera del arnés de horario confundía un diálogo ya confirmado/cerrado con un formulario todavía conectado al DOM. Se retomó a partir del horario guardado, sin duplicarlo. La comprobación de teclado se repitió con la secuencia completa de Enter del navegador.

## CSV y ampliaciones futuras

Entregado [diseño técnico de importación CSV](PROPUESTA_IMPORTACION_TRABAJADORES_CSV.md) y [mockup navegable](ux/importacion-csv-20261130/index.html): componentes, campos, plantilla candidata, mapeo, UTF-8/BOM, separadores, fechas, ceros iniciales, duplicados, facultades, límites, lotes, idempotencia, auditoría, retención, posibles tablas, esfuerzo y matriz de pruebas. **No existe importador operativo, carga real de archivos, permiso nuevo ni migración CSV.** El prototipo usa filas precargadas; sus confirmaciones se rotulan como simuladas.

La alta actual no admite email como dato laboral: el diseño lo reconoce pero propone omitirlo expresamente en la primera versión; no convertirlo en identidad verificada ni crear cuentas/invitaciones. Las dos posibles tablas de trabajos/filas requieren revisión y autorización posterior.

La prioridad quedó en el recorrido completo de obra. Se reutiliza la creación de entidad patronal dentro de él; la incorporación general de empresa existente sigue disponible, pero no se presenta un nuevo wizard integral de empresa/trabajador/terminal. La estructura de pasos, tareas y confirmación permite añadirlos posteriormente sin duplicar reglas.

## Siguiente revisión

El propietario puede iniciar desde cero en **8830**, siguiendo el [manual V02 actualizado](manual/ACEPTACION_DESDE_CERO_V02.md). No se aprovisionó su empresa. Aceptar el recorrido humano y revisar la propuesta CSV antes de autorizar un importador. Permanecen pendientes las pruebas físicas/lector de pantalla, los asistentes adicionales y cualquier incorporación/publicación mediante paquete nuevo. No se implementaron 5.12, 5.11B, nómina ni cambios comerciales/Telegram/Push real. **Trabajo detenido antes de incorporar o publicar.**
