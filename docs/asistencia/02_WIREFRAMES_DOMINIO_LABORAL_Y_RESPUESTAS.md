# ACERCA Asistencia — Dominio laboral, privacidad, dispositivos y respuestas del checador

**Fecha:** 28-11-2026. **Estado:** adenda de requisitos y diseño; wireframes candidatos, no mockups definitivos ni autorización de implementación. **Destino:** `docs/asistencia/02_WIREFRAMES_DOMINIO_LABORAL_Y_RESPUESTAS.md`.

## 1. Consolidación y alcance

DA-01A y DA-01B están implementados y validados localmente; consultar `DA01A_IMPLEMENTACION.md` y `DA01B_IMPLEMENTACION.md`. B reporta 144 pruebas SQLite / 2.133 aserciones y 162 pruebas PostgreSQL 18.6 / 2.357 aserciones. La última guarda para emitir códigos legacy y el ajuste de foco se comprobaron posteriormente con 32 pruebas SQLite / 364 aserciones; no afirmar que el último cambio se ensayó de nuevo en PostgreSQL. No se ha publicado; PostgreSQL 14, privilegios/respaldos remotos, colisiones legacy y recuperación excepcional permanecen pendientes. No confundir validación local con disponibilidad comercial.

D-055 y D-056, incluido el desarrollo incremental del offline individual configurable y la complejidad progresiva, han recibido aceptación del propietario. Mantener residente primero, individual desactivado inicialmente y sujeto a pruebas; no modificar el Plan Maestro por esta adenda. Conservar versiones e IDs previos.

| ID propuesto | Directriz | Estado |
|---|---|---|
| D-057 | Estudiar una ventana individual y breve de autorización de navegador, inspirada en los ERP de Grupo Talento y GLOP, sin limitar el login general de Acerca. | Propuesta para 5.04; no sustituye D-015 ni autoriza un tercer modo. |
| D-058 | Mensajes contextuales del checador según horario, tolerancia y estado; advertencia y confirmación de salida anticipada sin bloquear la captura real. | Diseño propuesto a partir de la experiencia descrita por el propietario. |

El propietario describió que en sus ERP un gerente abre un switch por un minuto y el trabajador autenticado pulsa Autorizar equipo; una cookie restringe el uso del ERP a equipos autorizados. Se conserva el aprendizaje de la autorización temporal, **no** el bloqueo general de acceso. No se ha inspeccionado el código de esos ERP ni se presume compatibilidad directa.

## 2. Frontera de 5.02: entidad patronal, persona laboral y relación

Conservar `users.id` como identidad global, `employee_access_identifiers` como reserva/alias por organización, `employee_access_grants` como acceso personal y las tablas de auditoría A/B como evidencia de acceso/seguridad. No son expedientes laborales, contratos ni marcajes. Proponer el modelo laboral explícito antes de generar migraciones.

- Organización es el tenant comercial; entidad patronal identifica al empleador. El piloto tendrá una sola entidad, pero el esquema permitirá varias dentro de un tenant, sin confundir sucursal, nombre comercial o RFC. Mantener versiones o snapshots de identidad patronal cuando sea necesario para reproducir reportes. No recopilar CURP, NSS, salario, biometría ni expedientes completos por defecto.
- Empleado puede existir sin `User`, correo, smartphone o concesión aceptada. Asociar a la reserva de número existente de B, sin crear otro generador ni reciclar números. La cuenta global es opcional para el expediente y necesaria para su portal privado. Conservar los ceros iniciales; `024` no equivale a `24`. La misma persona puede trabajar en diferentes organizaciones sin duplicar la cuenta ni exponer sus otros vínculos.
- No crear expedientes automáticamente para todo alias o invitación: validar asociación con el registro laboral, incluyendo reservas pendientes, invitación mal dirigida, correcciones posteriores y referencias ya ligadas. D-049 impide reutilizar números para otras personas. No reasignar el titular de una referencia ligada ni borrar su auditoría. Recontratar a la misma persona conserva identidad y número y abre una nueva relación con vigencia propia.
- Relación laboral es distinta de cuenta activa, acceso al portal, asignación de obra y suscripción. Baja de relación bloquea futuras capturas de esa relación cuando existan; el historial legítimo permanece consultable según política. No desactivar cuenta global por baja local. Resolver varias entidades, traslados y relaciones concurrentes antes de aprobar migraciones.
- Administración y RH necesitan permisos expresos. La futura delegación por centro no debe conceder acceso global al residente; no exigir membresía administrativa amplia como sustituto. Separar consulta, alta, baja, recontratación y edición de identidad patronal. No implantar todavía residentes, centros, horarios, avisos, marcajes ni credenciales en 5.02 sin aprobación independiente.

```mermaid
flowchart TD
 O[Organización] --> P[Entidad patronal]
 O --> E[Empleado]
 O --> N[Reserva de número de DA-01B]
 E --> N
 U[Cuenta global opcional] -. Asociación comprobada .-> E
 U --> G[Concesión de acceso DA-01A]
 G --> O
 E --> R[Relación laboral con vigencia]
 P --> R
 R --> H[Historial y futuras asignaciones]
```

Diagrama conceptual; no impone cardinalidades físicas, nombre de columnas ni migraciones. Aclarar en la propuesta técnica relación entre alias, empleado y User, así como coherencia de concesiones en bajas y recontratación.

## 3. Permisos y privacidad: configuración futura

| Operación | Gerencia/RH con permiso | Residente delegado (futuro) | Empleado |
|---|---|---|---|
| Crear/editar entidad patronal | Permiso específico | No | No |
| Alta de empleado / invitación | Sí, en ámbito autorizado | Sólo ámbito autorizado | No |
| Crear obra o límites generales | Permiso específico | No | No |
| Configurar ubicación/radio | Sí | Dentro de límites y ámbito | No |
| Delegar facultades | Permiso explícito | No por defecto | No |
| Gestionar aviso laboral | Permiso específico | No por defecto | Consultar y dejar constancia |
| Consultar/gestionar navegador | Según facultad y ámbito | Sólo si delegado | Propio |
| Registrar asistencia | Como trabajador, si corresponde | Como trabajador o captura asistida atribuida | Propia |

No heredar bypass general de superadministrador/comercial para expedientes. Los permisos de tabla son objetivos, no implementación actual. Auditoría de cambio de facultades, actor y alcance. La facultad de gestionar invitaciones no otorga recuperación de cuentas multiempresa.

El aviso laboral es distinto del aviso de fidelización. Mostrar el texto exacto publicado, entidad responsable, versión, vigencia y canal de derechos. Constancia de recepción no equivale a consentimiento opcional ni manifestación de conformidad con jornada. El wireframe muestra marcadores de contenido, no un aviso jurídico listo para publicar. No almacenar únicamente hash de URL externa como prueba del texto; política final de conservación, acceso histórico y datos reales requieren revisión jurídica.

## 4. Vinculación temporal: alternativa candidata D-057

D-015 sigue aprobada: automática o supervisada mediante coincidencia numérica. La experiencia ERP puede ofrecer una tercera variante supervisada, solamente si aporta ventaja frente al desafío numérico. No añadirla automáticamente al MVP ni cambiar el login de Acerca.

```mermaid
flowchart TD
 A[Responsable autorizado elige empleado y solicitud] --> B[Abrir ventana individual breve]
 B --> C[Empleado autenticado en navegador a vincular]
 C --> D[POST Autorizar este navegador]
 D --> E{Solicitud y ventana coinciden, vigentes y no consumidas?}
 E -- No --> F[No emitir; explicar alternativa]
 E -- Sí --> G[Revalidar titular, tenant, relación, permiso y política]
 G --> H[Consumir y emitir credencial laboral en transacción]
 H --> I[Confirmar al titular y cerrar ventana]
```

60 s es una hipótesis de UX, no una constante legal ni una decisión aprobada. Debe vincularse a solicitud, empleado, organización y navegador candidato, con secreto aleatorio, TTL del servidor, consumo único, CSRF, reautenticación cuando corresponda, límites de intentos y revocación. Evitar que otra sesión del mismo usuario reclame la ventana silenciosamente; comprobar solicitud y navegador en ambas actuaciones. Comparar con los tres números históricos de Fidelización; un switch global no constituye autorización individual. Una cookie es una credencial de navegador, no una prueba infalible de equipo o de persona. No emitir desde GET, no elevar permisos de la sesión ni conceder acceso a reportes por la cookie laboral.

Los dispositivos se pueden listar y desvincular por el titular autenticado. Pérdida o sospecha de compromiso distingue revocar credencial laboral, permiso offline y proteger cuenta global. El servidor no conoce instantáneamente la baja o revocación en dispositivo desconectado: respetar D-047/055, expiración, cola y conciliación posterior. No borrar capturas pendientes silenciosamente.

## 5. Respuestas contextuales y confirmación de salida (D-058, propuesta)

Conservar RF-MAR-001/002/003, RF-HOR-001/003, RF-JOR-001/002/003, RF-DES-001/002 y RNF-UX-01. D-051/052/053/054 gobiernan horarios, tolerancias, horas extraordinarias y traslados. Separar éxito de captura y clasificación de puntualidad. Mensajes privados, claros y respetuosos; sin reprimendas humillantes, exposición pública de retardos, sanciones automáticas, gamificación competitiva o incentivos a trabajo adicional no autorizado. La empresa puede elegir tono neutral o positivo como propuesta avanzada; no editar arbitrariamente textos que describen hechos del registro ni ocultar advertencias críticas.

| Condición (ejemplos ficticios) | Mensaje de estado / sugerencia |
|---|---|
| Entrada antes del horario | ¡Buen día! Gracias por tu puntualidad. |
| Entrada puntual | Entrada registrada. ¡Excelente jornada! |
| Dentro de tolerancia | Entrada registrada dentro del periodo de tolerancia. |
| Fuera de tolerancia | Entrada registrada. Llegaste 15 minutos después de tu horario. |
| Descanso abierto | Disfruta tu descanso. Tiempo disponible: según bolsa y política. |
| Descanso agotado | Si ya regresaste a trabajar, recuerda registrar tu regreso. |
| Salida anticipada | Tu horario programado aún no termina. ¿Confirmas tu salida? |
| Salida normal | Jornada registrada. Gracias por tu trabajo. |
| Tiempo adicional posible | Tiempo adicional registrado; pendiente de revisión/clasificación. |
| Información incompleta o política no disponible | Registro confirmado; no es posible clasificar aún. |
| Captura offline | Guardado en este dispositivo. Pendiente de sincronización. |
| Resultado de red desconocido | Comprueba o reintenta la misma solicitud; no generar un marcaje nuevo. |

El mensaje final se emite según confirmación de persistencia y resultado de evaluación; no declarar cumplimiento definitivo con horario inexistente, excepción sin resolver, descanso ambiguo, conflicto, cola pendiente o datos desactualizados. En offline la clasificación local, si se presenta, será provisional, nunca un resultado de PostgreSQL. No descontar descansos no tomados ni redondear la hora real. Folio y hora sólo después de commit (o recibo local después de escritura local exitosa). La reintención idempotente devuelve la evidencia del evento original, no una nueva felicitación o un segundo marcaje.

```mermaid
flowchart TD
 A[Trabajador solicita salida] --> B[Consultar asignación y estado disponible]
 B --> C{Salida anticipada según política efectiva?}
 C -- Sí --> D[Advertir y pedir confirmación]
 C -- No o indeterminado --> E[Confirmación explícita habitual]
 D --> F{Confirmar?}
 F -- No --> G[Cancelar sin evento laboral]
 F -- Sí --> H[POST de salida con idempotencia]
 E --> H
 H --> I{Persistencia confirmada?}
 I -- Sí --> J[Mostrar hora real, folio y clasificación o revisión]
 I -- Sin respuesta --> K[Verificar/reintentar misma solicitud]
```

La advertencia no bloquea la salida. Diferenciar instante de solicitud de salida, confirmación y recepción/persistencia; no sustituir el instante efectivamente registrado por la hora programada. Si la confirmación se retrasa significativamente, preservar las referencias de tiempo disponibles y ofrecer aclaración, sin inventar retrospectivamente un marcaje. Si no existe servidor, aplicar protocolo offline aprobado o contingencia. Un cierre de descanso faltante no se inventa por efecto de la advertencia. Traslados no cierran jornada. La tolerancia se aplica a la clasificación según política vigente; no elimina minutos reales. Un evento confirmado puede quedar sujeto a posterior revisión.

## 6. Inventario de esta entrega

Todos los SVG son de baja fidelidad y contienen datos de demostración. Mantener los diseños anteriores. Las variantes V02 de checador y ficha agregan estados, no sustituyen archivos V01.

| Archivo SVG (en ux/wireframes/dominio_laboral/) | Propósito y criterio |
|---|---|
| `UI-ORG-002_v01_patronal.svg` | Identidad patronal y configuración habitual; avanzada tras engrane; acceso sólo autorizado. |
| `UI-ADM-002_v02_ficha_laboral.svg` | Diferenciar trabajador, relación, cuenta, acceso e historial, incluso sin correo/cuenta. |
| `UI-ORG-003_v01_delegacion.svg` | Delegación por centros; creación de obra y límites reservados. |
| `UI-PRI-001_v01_editor.svg` | Borrador, publicación versionada y constancias; no texto jurídico inventado. |
| `UI-PRI-001_v01_recepcion.svg` | Aviso accesible y recepción separada de consentimiento o acuerdo. |
| `UI-VIN-003_v01_dispositivos.svg` | Listar y revocar navegadores propios; opciones avanzadas tras engrane. |
| `UI-CH-003_v02_temprano.svg` | Confirmado y mensaje positivo, conservar hora. |
| `UI-CH-003_v02_tolerancia.svg` | Confirmado y clasificación neutral; hora sin redondeo. |
| `UI-CH-003_v02_tardanza.svg` | Confirmado y advertencia objetiva, no castigo automático. |
| `UI-CH-001_v02_salida_anticipada.svg` | Confirmar o cancelar; no bloqueo del evento real. |

`REVISION_DOMINIO_ESCRITORIO.png` y `REVISION_DOMINIO_MOVIL.png` son hojas de revisión de estos diez SVG. Los layouts son propuestas estáticas, no evidencia de interacción implementada. Mantener branding real según A/B. Las capturas DA-01B muestran dos superficies de marca para la misma empresa; se propone unificar en una tarjeta con logo, nombre, estado y cambio de organización, mantener marca Acerca en cabecera. Proponer selector claro de modalidades de acceso y un único enlace de recuperación con opciones posteriores. No modificar A/B en esta etapa sin aprobación; consolidar en mockups posteriores.

## 7. Pruebas de aceptación futuras

- Alta de empleado sin cuenta, alias reservado, vínculo posterior con titular correcto, invitación mal dirigida, recontratación preservando número, baja sin cancelar otros accesos, dos entidades y dos tenants. Probar constraints y concurrencia real PostgreSQL.
- Delegación futura: lectura y mutaciones limitadas a centros/trabajadores, revocación, permisos explícitos, ninguna facultad por ocultar/mostrar botones. Cambio de asignación no sobrescribe historia.
- Avisos: versión publicada inmutable por aplicación, constancia vinculada a versión exacta, acceso al texto y canal de privacidad; sin confundir finalidades.
- Dispositivo: token de propósito incorrecto rechazado, ventana vencida, otro titular/navegador/tenant, dos consumos simultáneos, revocación durante solicitud, sesión de tercero, reintento tras pérdida de respuesta. No ampliar acceso convencional.
- Checado: anticipado, puntual, dentro/fuera de tolerancia, excepción vigente, nocturno, traslado, descanso omitido y tiempo adicional; cancelar salida no genera evento; confirmar anticipada sí; duplicado, sin red, cola local, pérdida de respuesta y política obsoleta. No afirmar cumplimiento con datos incompletos.
- UX: estado de registro visible sin depender del color; engrane con etiqueta accesible; teclado/foco, 320/390 px, tablet/escritorio; acción primaria clara, alternativas y advertencias siempre visibles. No usar color corporativo si reduce contraste.

## 8. Instrucción de consolidación y siguiente incremento

Al iniciar 5.02, Codex debe conservar archivos del propietario, incorporar D-055/056 aprobadas al registro y documentar D-057/058 como propuestas futuras; relacionar los nuevos SVG con IDs ya existentes. No necesita reauditar todo Acerca ni implementar estos diseños. La siguiente actividad autorizable es **propuesta técnica de 5.02**, separando Employee/Employment y entidad patronal de las siete tablas B y tres A. Entregar esquema conceptual y físico candidato, permisos, invariantes, contratos, baja/recontratación, estrategia de pruebas, dependencias y paquete concreto para aprobación. No generar/ejecutar migraciones ni publicar sin autorización propia. Consolidar documentación sin reemplazar entregables previos.
