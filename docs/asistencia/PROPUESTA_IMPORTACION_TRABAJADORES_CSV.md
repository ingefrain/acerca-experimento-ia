# Propuesta de importación de trabajadores CSV

**Evaluación y diseño exclusivamente.** No hay importador operativo, rutas de carga, permisos nuevos, migraciones ni escrituras de padrones. El [mockup navegable](ux/importacion-csv-20261130/index.html) utiliza datos ficticios precargados y no lee archivos ni llama a Laravel.

## Recomendación

Es viable reutilizar el dominio existente. Conviene implementarlo después de aceptar el asistente de obras, mediante un incremento específico que autorice permisos, almacenamiento temporal, trabajos durables y migraciones. La dificultad principal es recuperar lotes parcialmente confirmados sin duplicar personas ni asignaciones; interpretar CSV es una parte menor.

Primera versión: crear empleados nuevos; opcionalmente crear su relación y asignar configuración común autorizada. Los registros existentes se reconocen para consulta y se omiten de forma explícita; no se actualizan ni se asocian automáticamente. Agregar relaciones a personas existentes, recontrataciones y correcciones masivas merecen revisión posterior separada.

## Componentes comprobados reutilizables

| Componente | Uso propuesto y límite |
|---|---|
| `LaborDomain::execute` | Comandos `employee.create` y `employment.create`, permisos, revisión, auditoría y digest/idempotencia. El importador coordina; no inserta en empleados o relaciones |
| `EmployeeNumbers::reserve` | Número manual o automático, unicidad organizacional e identificadores históricos. Actualmente normaliza con trim/mayúsculas y admite hasta 32 letras/números/guiones. Nunca convertir a entero |
| `LaborDomain::period` / selección de horario al incorporar | Fecha real, identidad patronal efectiva, incompatibilidades, zona y asignación futura. No inventar fecha de ingreso |
| `LaborSchedules` y `ScheduleAccess` | Validación, revisión sellada, vigencias y asignación autorizada. Respetar la fecha futura del contrato actual |
| `LaborCenters::policy/assign/authorize` | Centros de la misma patronal y políticas expresas. No crear asignaciones redundantes con any_active ni cambiar políticas sin confirmación |
| `LaborPolicy`, `LaborControl`, `LaborAuthorities` | Autorización organizacional y de cada operación. El permiso de importar propuesto no sustituye los demás |
| Eventos y comandos del dominio | Evidencia por trabajador, resultado original y recuperación. No representan marcajes |
| `x-labor.dialog`, `admin-ux.js`, `AcercaNavigation` | Presentación administrativa, confirmación accesible, errores persistentes y salida protegida |
| Asistente guiado | Punto de acceso en personal; actualización de preparación sólo después de cambios efectivamente confirmados |

El modelo actual de alta laboral **no admite un campo email en employee.create**. No añadirlo por conveniencia del CSV. Un correo no verifica identidad ni autoriza invitaciones.

## Flujo de usuario

Accesos futuros: **Equipo → Empleados → Importar trabajadores** y **Preparar una obra → Trabajadores → Importar trabajadores**. El contexto empresarial aparece fijo y visible. No se cambia por una columna del archivo.

1. **Descargar plantilla CSV** y leer una advertencia breve sobre números como texto y fechas ISO.
2. **Seleccionar archivo**: tamaño y formato explícitos; no subir documentos de identidad ni secretos.
3. **Revisar columnas**: detectar separador y encabezados conocidos; pedir confirmación si es ambiguo. El mapeo simple permite adaptar exportaciones de otros sistemas sin código.
4. **Revisar personas**: conteos calculados por el servidor de nuevas, existentes, duplicadas, inválidas y omitidas; vista paginada/buscable y errores por fila. Todavía no hay altas.
5. **Configuración común**: patronal opcional, zona, horario y centros autorizados. Mostrar fecha de vigencia e impacto. Con relación, cada fila necesita una fecha real o una fecha común introducida expresamente como verdadera para esas personas; nunca usar hoy por defecto.
6. **Confirmar importación**: resumen sellado de archivo normalizado, filas seleccionadas, configuración, empresa y actor; presentar la política de resultados parciales. Si cambió cualquiera, repetir vista previa.
7. **Resultados**: progreso y resultados individuales recuperables. Un error no borra otras filas confirmadas. No mostrar un toast de éxito global hasta terminar; usarlo únicamente para una operación ordinaria confirmada, manteniendo el informe persistente.

El botón de importación no se añade como función disponible a la aplicación actual. El asistente informa que sigue propuesto.

## Información y plantilla candidata

| Campo | Contrato propuesto |
|---|---|
| `numero_empleado` | Opcional. Cadena, preserva `0007`. Vacío significa numeración automática. Duplicados se comparan con la normalización del dominio, sin equiparar por conversión numérica `0007` con `7` |
| `nombre_laboral` | Obligatorio, texto plano, longitud de dominio (160), sin HTML ni controles invisibles peligrosos |
| `fecha_ingreso` | Opcional si no se crea relación; obligatoria cuando se crea. ISO `YYYY-MM-DD`, fecha de calendario válida y explícita |
| `correo_referencia` | Opcional sólo como columna reconocida de origen; **no se guarda en el MVP**. Mostrar aviso y pedir omitirla. Incorporarla a un registro de contacto no verificado necesitaría un contrato y autorización adicionales |

Plantilla mínima recomendada (las tres columnas operativas, datos ficticios):

```csv
numero_empleado,nombre_laboral,fecha_ingreso
0007,Alma Ejemplo Ficticia,2026-11-01
,"Héctor Ejemplo, Ficticio",2026-11-15
```

Excel puede eliminar ceros **antes** de exportar. El importador conserva lo que recibe pero no puede reconstruir los ceros perdidos. Instruir al usuario para tratar esa columna como texto al preparar o abrir el archivo; entrecomillar no garantiza que Excel lo trate como texto. No se admiten fórmulas para fabricar el número.

Patronal, horario, zona y centros se eligen en el panel a partir de opciones autorizadas, no mediante IDs internos dentro del CSV. Mapeo opcional con alias reconocibles: `número`, `numero`, `employee_number`; `nombre`, `nombre_laboral`; `fecha_ingreso`, `ingreso`. Detectar dos columnas que mapean al mismo campo y exigir resolución. No mapear por proximidad una columna ambigua.

## Compatibilidad de archivo

UTF-8 estricto, con o sin BOM; retirar BOM sólo al inicio. Aceptar coma o punto y coma mediante detección fuera de comillas y confirmación visible. Analizador de CSV por registros, respetando comillas dobles escapadas, saltos de línea entrecomillados, CRLF/LF y separadores dentro de campos. No usar split por líneas/comas. Acentos y ñ deben conservarse. Rechazar bytes inválidos en lugar de reinterpretarlos silenciosamente como Windows-1252; pedir una nueva exportación UTF-8.

Fecha predeterminada ISO. Si se aprueba mapeo de otro formato, el usuario elige uno para todo el archivo (por ejemplo DD/MM/YYYY), se muestra el resultado normalizado y se rechazan filas incompatibles. No inferir si 03/04 corresponde a marzo o abril. No interpretar números seriales de Excel ni horas como fechas laborales en el MVP.

## Modelo durable de importación propuesto

**Trabajo**: UUID, organización, actor, estado, digest del contenido normalizado y de la configuración, versión del contrato, fechas/expiración, contadores y resumen sin secretos. Estados: validando, requiere_corrección, listo, confirmado, procesando, terminado, parcial, detenido. El cliente no es autoridad del estado.

**Fila**: trabajo/organización, ordinal, digest, command_id estable, estado, códigos de error, identificadores de resultados del dominio y digest de configuración. Payload normalizado cifrado y temporal sólo mientras se necesita para procesar/reanudar. Índices únicos `(trabajo, ordinal)` y `(organización, command_id)`; claves compuestas organizacionales impiden referencias cruzadas. Un número duplicado no se convierte en una actualización.

Dos tablas candidatas: `labor_import_jobs` y `labor_import_rows`. No se crean en esta intervención. Evaluar además la incorporación de `employees.import` a los catálogos/restricciones de capacidades y su concesión expresa, sin otorgamiento masivo ni inferido. El número exacto de migraciones se fijará tras revisar el contrato de esas restricciones en la implementación autorizada; no reutilizar contratos de publicación actuales.

La vista previa no escribe empleados, relaciones, números reservados, horarios ni asignaciones. La primera lectura/validación puede ejecutarse sobre almacenamiento temporal protegido sin crear un trabajo; al confirmar se crea el trabajo durable a partir de un sello vigente. Crear metadatos técnicos de preview, si fueran necesarios, debe declararse como tal; no llamarlo ausencia total de escrituras.

## Lotes, concurrencia e idempotencia

Límites iniciales propuestos: 5 MiB, 10.000 filas, 20 columnas y máximo 4 KiB por campo; revisar con mediciones reales. Lotes internos de hasta 50 filas, sin mantener una transacción para todo el archivo. El navegador consulta el trabajo; no depende de mantener una pestaña abierta para conservar resultados.

Por fila: comprobar nuevamente facultades/vigencias, bloquear su fila de trabajo y ejecutar el comando de dominio con su UUID estable. El alta con relación/horario utiliza el contrato existente. La configuración de centro se coordina dentro de la misma transacción de fila, si la revisión de integración confirma su composición segura; marcar resultado durable antes del commit. Nunca enviar nuevamente servicios no idempotentes de centro sólo porque se perdió una respuesta HTTP. La fila ya confirmada devuelve sus IDs guardados.

Si una combinación no puede ser atómica, modelar suboperaciones durables explícitas, sin ocultar el estado parcial. Esa ampliación requerirá revisión previa a implementar. No compensar un fallo borrando empleados creados. Ante revocación, detener filas nuevas y conservar lo confirmado. Restricciones únicas del dominio prevalecen si dos trabajos compiten por el mismo número.

En reintento del trabajo se reutilizan UUID/digest/configuración; cambio de contenido obliga a una revisión nueva. Reenviar el mismo archivo como una importación nueva no equivale automáticamente a reanudar: mostrar trabajos coincidentes y resultados existentes, con separación por organización. No deduplicar personas por nombre o correo como si fueran identificadores verificados.

## Integridad, privacidad y contenido malicioso

- Autorizar `employees.import` además de altas, relaciones, horarios y centros solicitados. Revalidar por fila y separar organización de ruta/sesión del contenido del CSV.
- No admitir contraseñas, PIN, cookies, tokens, cuentas personales, invitaciones o asociaciones. Columnas de ese tipo se rechazan antes del procesamiento.
- No sobrescribir existentes. Una coincidencia de nombre sólo es advertencia de posible duplicado; número reservado/asignado requiere consulta explícita.
- Renderizar celdas como texto y limitar longitudes. No ejecutar fórmulas, macros ni enlaces; rechazar formatos XLS/XLSX, ZIP y archivos con NUL u otras firmas ajenas al CSV.
- Los reportes descargables deben neutralizar inyección de fórmulas (`=`, `+`, `-`, `@`, tabuladores y retornos iniciales) en todas las celdas de texto controladas por origen. El escape CSV por comillas es insuficiente. Conservar en el dominio el valor válido original; sanear sólo la exportación y documentar el mecanismo.
- Archivos temporales fuera de public/Git, nombres aleatorios, ACL privadas y cifrado cuando se almacenan. Preview expira en 30 minutos como propuesta inicial. Borrar archivo completo al confirmar normalización o al expirar; purgar payload de filas tras cierre y ventana de recuperación definida (propuesta: máximo siete días). Retener únicamente evidencia mínima/digests/IDs y códigos de auditoría, conforme a política aprobada.
- No registrar padrones, correos ni contenido de filas en logs, Telegram o reportes públicos. Reporte de errores privado, descargable sólo por personas autorizadas de esa organización, con caducidad.

## Matriz de pruebas propuesta

| Grupo | Casos mínimos |
|---|---|
| Formato | UTF-8/BOM, ñ/acentos, CRLF/LF, coma/punto y coma, separadores y saltos entre comillas, comillas escapadas |
| Archivo inválido | UTF-8 roto, comillas sin cerrar, ancho irregular, encabezados repetidos, vacío, NUL, ZIP/XLSX disfrazado, límites de bytes/filas/campos |
| Mapeo | Alias, columna desconocida, dos columnas al mismo campo, formato de fecha explícito, rechazo de fechas ambiguas/seriales |
| Numeración | 0007 conservado, número vacío automático, reservado existente, duplicado dentro del archivo, carrera entre trabajos, número histórico no reutilizable |
| Persona | Nombre obligatorio/largo, homónimos sin fusión, existente omitido explícitamente, ausencia de creación de cuentas/correos verificados |
| Relaciones | Sin relación, ingreso ausente con patronal, fecha inválida, identidad patronal no vigente, relación incompatible, zona/horario incompatible |
| Configuración | Horario opcional/futuro, centros específicos, any_active sin asignación redundante, centro de otra patronal/organización |
| Permisos | Sin importación, sin facultad subyacente, otra organización, revocación entre lotes, sesión/contexto cambiado, CSRF/Origin |
| Recuperación | Doble clic, respuesta perdida antes/después del commit, reanudación mismo UUID, digest distinto, caída del worker, bloqueo concurrente, resultado parcial |
| Seguridad | XSS como texto, fórmula en reporte, secreto en columna rechazada, temporales privados/expiración, logs sin contenido personal |
| UX | Preview sin altas, conteos del servidor, filtro/paginación, errores por fila, cancelación antes/después de confirmar, desktop/móvil y teclado |
| Base | SQLite desechable y PostgreSQL desechable; transacciones, unicidad, carreras y conservación de originales |

## Esfuerzo y momento de implementación

Diseño/plantilla/mapeo: **M**. Prevalidación compatible con el dominio sin reservas ni efectos: **M–L**, pues hoy los validadores se ejecutan dentro de comandos de escritura y habrá que extraer componentes puros sin cambiar sus reglas. Coordinación durable, concurrencia y recuperación: **L**. UX/resultados privados: **M**. Pruebas de fallos, seguridad y dos motores: **L**. La suma es un incremento relevante, no una extensión trivial de la modal de alta.

Implementar después de la aceptación humana del asistente y antes de incorporaciones masivas reales. Requiere autorizar el contrato final de tablas/capacidades, retención, límites y laboratorio de migraciones. Mantener 5.12/5.11B, cuentas automáticas y publicaciones fuera de ese permiso salvo autorización independiente.
