# ACERCA Asistencia — Registro de decisiones

**Versión:** 1.7 · **Corte:** 28-11-2026 · **Destino:** `docs/asistencia/REGISTRO_DECISIONES.md`

Estados: Aprobada (decisión expresa del propietario), Acordada (dirección establecida, detalle técnico pendiente), Propuesta (sin autorización), Pendiente (necesita decisión/evidencia). No confundir aprobación de producto con autorización de migración, publicación o despliegue. Registrar futuras modificaciones con ID y fecha, sin borrar la decisión anterior.

## 1. Decisiones de planificación

| ID | Decisión | Estado | Impacto |
|---|---|---|---|
| D-001 | Requisitos y procesos → wireframes → mockups → diseño técnico → programación incremental, validación y piloto. | Aprobada | Plan Maestro. |
| D-002 | Iniciar anticipadamente perfil de empleado mientras continúa análisis. | Aprobada | DA-01; autorización de implementación según puertas del plan. |
| D-003 | Módulo de Acerca, dominio laboral separado dentro del monolito. | Acordada | No modificar Proyecto Base; compartir infraestructura, no datos comerciales. |
| D-004 | Reutilizar autenticación; credencial laboral separada, limitada a checados. | Acordada | Sesión privada y cookie revocable de asistencia independientes. |
| D-005 | Evaluar recuperación del desafío numérico histórico de Fidelización. | Acordada / verificación pendiente | No reactivar en Fidelización; auditoría complementaria pendiente. |
| D-006 | Documentar en `docs/asistencia/`; Figma y rama experimental propuesta. | Parcialmente aprobada | Propietario guardó Plan Maestro en ruta sugerida; rama/nombres y detalle Figma siguen sujetos a revisión. |
| D-007 | Revisar STPS, alcance, evidencia y retención antes de cerrar requisitos legales. | Pendiente de normativa | Matriz preliminar; no prometer cumplimiento. |

## 2. Decisiones de identidad confirmadas (28-11-2026)

| ID | Decisión aprobada | Consecuencia |
|---|---|---|
| D-008 | Permitir ambos mecanismos de identificación discutidos (correo y número de empleado). | Refinada por D-016, aprobada: usuario, correo o número laboral con empresa; correo no obligatorio. |
| D-009 | Administrador registra e invita al empleado. | Operador con autorización específica; no autorregistro. |
| D-010 | Perfil laboral compatible con otros roles. | Una cuenta con concesiones independientes; no rol excluyente. |
| D-011 | Portal personal independiente con identidad visual de Acerca. | Mismo sistema de autenticación; navegación personal diferenciada. |
| D-012 | Empleado edita contraseña y datos de contacto; empresa administra datos laborales. | Contacto verificado; empleador no modifica credenciales globales. |
| D-013 | Tras baja, conservar acceso restringido a reportes históricos según conservación. | Separar baja laboral, concesión histórica y cuenta global; no purgar automáticamente. |
| D-014 | Una cuenta con acceso a diferentes organizaciones. | Vínculos explícitos y comprobados; no fusionar por correo. |
| D-015 | Vinculación automática o supervisada según política empresarial. | Desafío numérico opcional por política; credencial laboral se implementa después. |

Observaciones expresas: correo de cargo puede reasignarse; trabajadores sin correo (ej. limpieza); experiencia de errores de captura en Grupo Talento (GT Pedidos Paqueterías, corrección expresa del propietario); enviar invitación inicial y confirmar recepción/activación; alternativa QR como Fidelización; aprovechar activación para vincular navegador. La implementación segura distingue confirmación de correo, identidad, activación y vinculación. No instalar cookie laboral permanente al abrir un GET; emitirla después de POST y política cumplida en incremento posterior.

## 3. Decisiones D-016–D-022 aprobadas

| ID | Decisión aprobada | Dependencia |
|---|---|---|
| D-016 | Login por nombre de usuario, correo o número de empleado acompañado de identificación de empresa. Propuesta técnica: username global único, correo personal verificado; número laboral contextual, conservar ceros iniciales. Mantener acceso legacy. | DA-01B; no bloquea A. |
| D-017 | Recuperación sin correo mediante QR temporal supervisado; cuenta multiempresa requiere verificación reforzada independiente. Procedimiento exacto pendiente, sin reset global unilateral de empleador. | DA-01B; definir prueba de identidad y responsable. |
| D-018 | Preparar varias entidades patronales por organización; piloto con una sola, centros permanentes y obras temporales. | SRS, modelo laboral. |
| D-019 | MVP: NFC/QR fijo, geolocalización configurable, terminal compartida y QR dinámico. | SRS, flujos captura. |
| D-020 | Horario fijo y nocturno, descansos configurables, incluyendo flexibles acumulativos. Turnos rotativos complejos fuera del MVP. | Motor y flujos de jornada. |
| D-021 | Periodicidad configurable por empresa; semanal por defecto. Manifestación sobre versión exacta, sin silencio como aceptación; revisión jurídica pendiente. | Evidencia, UX. |
| D-022 | CPQ Concreto, constructora del hermano del propietario, candidata a piloto; aún no existe en Acerca. Alta real, datos y autorización pendientes. Datos operativos confirmados en D-035; razón social, RFC y autorización real pendientes. | Prioridades MVP y pruebas. |

## 4. Control de cambios

DA-01A está implementado y aceptado localmente: 113 pruebas/1.771 aserciones iniciales en SQLite y validación posterior PostgreSQL 18.6 desechable de 98 pruebas/1.394 aserciones aprobadas. PostgreSQL 14 exacto y operación persistente/remota siguen pendientes; no hay despliegue. Ver `DA01A_IMPLEMENTACION.md`. D-016/D-017 ya están aprobadas como producto; la implementación de B necesita aprobación de `DA01B_PROPUESTA_TECNICA.md`. La especificación de B amplía la identificación prevista inicialmente en el Plan Maestro sin alterar sus puertas. Las auditorías originales se conservan.

## 5. Nuevos acuerdos y precisiones (28-11-2026)

| ID | Decisión o alcance | Estado |
|---|---|---|
| D-023 | Mostrar logotipo y colores de la organización, siguiendo el patrón de Fidelización, en la experiencia laboral. | Aprobada; contraste y componentes compartidos son criterios técnicos. |
| D-024 | Soportar descansos flexibles acumulativos, número configurable, sin horas de inicio necesariamente fijas. Grupo Talento sirve de ejemplo: bolsa de 60 minutos y actualmente dos descansos (almuerzo/comida). | Aprobada como capacidad; no imponer esa política a CPQ ni a todos los clientes. |
| D-025 | Recordar por correo disponible al agotar descanso, especialmente si olvidó checar regreso; WhatsApp como evolución. | Aprobada como capacidad; umbrales, frecuencia y destinatarios pendientes. No cerrar automáticamente. |
| D-026 | Permitir checar en cada obra de CPQ; centros de trabajo temporales con puntos variables y conservación de historia. | Aprobada; asignación y traslado precisados por D-031. Parámetros geográficos y protocolo técnico pendientes. |
| D-027 | Corregir antecedente de correo: Grupo Talento, conversación GT Pedidos Paqueterías, no GLOP. | Aprobada; no atribuir causa SMTP sin evidencia. |
| D-028 | Alertas y cálculo diferencian descanso registrado, presupuesto empresarial y tiempo computable; no inventar reincorporación ni bloquear registro de hechos reales. | Propuesta de control técnico/normativo para aprobación; seguridad de evidencia no negociable. |

## 6. Decisiones D-029–D-036 confirmadas (28-11-2026)

| ID | Decisión aprobada | Consecuencia / detalle técnico por cerrar |
|---|---|---|
| D-029 | Código corto de empresa, como CPQ, único en Acerca. | Código público, no secreto; normalización, restricciones únicas, política de cambios y alcance del número interno por definir. No asumir disponibilidad de CPQ en la BD. |
| D-030 | Acerca verifica identidad de forma independiente y ofrece códigos personales de recuperación. | Códigos de alta entropía, de un uso, hash y revocación; procedimiento de B aprobado: factor personal comprobado y dos revisores independientes; sin factores, la excepción sigue pendiente. Operador local no resetea por sí solo cuenta multiempresa. |
| D-031 | Permitir asignación explícita a una o varias obras o acceso a cualquier obra activa, configurable por empresa. | Política versionada por vigencia; pertenencia y relación autorizadas siempre; traslado no reinicia jornada ni concede facultades al residente en otras obras. |
| D-032 | Descansos fijos y flexibles acumulativos, aviso al agotarse y aviso previo opcional. | Horario previsto no sustituye hechos; no cerrar descanso por aviso; canales disponibles y revalidación antes de enviar. |
| D-033 | Terminal compartida con número/PIN o credencial QR/NFC, más captura asistida. | Autenticación breve del trabajador o actuación identificada del responsable, nunca impersonación; opción sin teléfono o credencial; contingencia. |
| D-034 | Empresa y empleado realizan confirmaciones explícitas e independientes del mismo reporte. | Registrar actor, lado, versión y momento; publicar no equivale a confirmar; desacuerdo o silencio no es acuerdo; una nueva versión requiere ambas manifestaciones. |
| D-035 | CPQ: normalmente ~6 trabajadores, hasta 30; 2 obras actuales, hasta 6 que varían en la semana; habitual 07:00–17:00 con comida 13:00–14:00, a veces cambia o no se toma; 1 residente; red escasa o inexistente; lista en libreta; traslados frecuentes entre obras. | Datos declarados por el propietario, no verificados in situ. Falta confirmar días trabajados, condiciones del descanso, teléfonos, autenticación, equipos, tiempo sin red, razón social y RFC; no calcular cumplimiento a partir del horario habitual. |
| D-036 | Correo personal verificado para login/recuperación; correo de puesto sólo contacto cuando proceda. | No reasignar identidad por correo; no cambio masivo de cuentas legacy; diseñar transición segura, distinguir correo de contacto de alias verificado. |

Mantener historial e identificadores. Las decisiones de producto no habilitan producción, migraciones persistentes, pagos ni despliegue. El propietario aprobó expresamente el paquete DA-01A, su implementación local y después el laboratorio PostgreSQL desechable; la auditoría de integración está disponible y no se encontró otra auditoría de identidad independiente.

## 7. Residentes, puntos físicos y notificaciones (28-11-2026)

| ID | Decisión o propuesta | Estado y alcance |
|---|---|---|
| D-037 | El residente de obra debe poder dar de alta empleados y configurar coordenadas de puntos de checado. | Aprobada como capacidad de producto. Delegación expresa por organización y obras autorizadas; no implica acceso global, reset de cuentas ajenas ni concesión de permisos administrativos. Alta de identidad laboral, invitación y aceptación del titular siguen separadas. |
| D-038 | Usar placa QR enmicada/acrílica, con posibilidad de configurar el punto desde el móvil del residente. | Dirección propuesta. Diseñar código público opaco independiente del GPS y de la identidad; aprovisionamiento con sesión y permiso, coordenadas confirmadas por POST, historial de versiones, desactivación al cierre. Reasignación y límites aprobados en D-042/D-043; aprovisionamiento y material físico son propuestas de diseño. |
| D-039 | Evaluar Web Push como canal adicional de recordatorios de asistencia y capacidad transversal de Acerca. | D-044 aprueba su inclusión en el MVP. El análisis técnico sigue pendiente; no autoriza instalar paquetes, crear claves, registrar service worker ni enviar mensajes reales. |
| D-040 | Mantener operativa la asistencia sin correo, sin suscripción push o sin smartphone personal. | Reafirma D-016/017/019/025. Tener teléfono inteligente no demuestra disponer de correo personal accesible. QR de invitación, terminal compartida y contingencia siguen siendo alternativas. |

D-029–D-036 quedan aprobadas según §6. D-041–D-047 fueron confirmadas posteriormente, según §9; se conservan los IDs y se sustituye su clasificación anterior de propuesta/pendiente donde corresponde.

## 8. Estado reportado del incremento DA-01A

Antecedente: preflight sobre master/c5f141d con 90 pruebas/1.442 aserciones y una expectativa obsoleta de marcador; se corrigió manteniendo cobertura de visibilidad y seguridad. Posteriormente se aprobó el paquete de tres tablas, se implementó portal/gestión/aceptación y se repitió la regresión completa. DA-01A está implementado y aceptado localmente: 113 pruebas/1.771 aserciones iniciales en SQLite y validación posterior PostgreSQL 18.6 desechable de 98 pruebas/1.394 aserciones aprobadas. PostgreSQL 14 exacto y operación persistente/remota siguen pendientes; no hay despliegue. Ver `DA01A_IMPLEMENTACION.md`. No se repite la implementación. El cierre agrega sólo tests/documentación. DA-01B recibió autorización técnica posterior y está implementado localmente, con siete lotes y validación aislada; ver `DA01B_IMPLEMENTACION.md`; residentes, puntos, push y offline quedan fuera.

## 9. Decisiones D-041–D-047 aprobadas en producto

| ID | Decisión / propuesta | Estado |
|---|---|---|
| D-041 | El administrador crea las obras y el residente las configura. | Aprobada. Creación reservada a administración autorizada; configurar requiere delegación por centro y no permite crear obras. |
| D-042 | Una placa puede trasladarse y reasignarse a otra obra, conservando su historial. | Aprobada. Identificador/URL estable, asignación versionada, sin reatribuir eventos. Actor que reasigna: propuesta inicial administrador; delegación futura pendiente. |
| D-043 | El administrador establece límites y el residente configura el radio dentro de ellos. | Aprobada. Validar límites efectivos en backend, conservar versión de política, impedir su modificación por residente. Valores numéricos pendientes. |
| D-044 | Incorporar Web Push al MVP de Asistencia como infraestructura compartida de Acerca. | Aprobada en alcance de producto. Suscripción voluntaria y alternativa sin push; AT-NOT-01 sujeto a diseño técnico y autorización independiente. |
| D-045 | El teléfono del residente podrá funcionar como kiosco y terminal portátil de captura asistida. | Aprobada expresamente el 28-11-2026. Registrar al residente como autor y al trabajador como sujeto, sin impersonación. Delegación, aislamiento de sesión y UX requieren diseño técnico. |
| D-046 | La captura offline comienza en el dispositivo del residente; la individual de trabajadores queda para ampliación posterior. | Aprobada expresamente el 28-11-2026. IndexedDB frente a SQLite WASM, sincronización y conciliación siguen como propuestas técnicas; no replicar toda la BD ni implementar por esta decisión. |
| D-047 | Vigencia de autorización offline configurable por empresa, inicialmente 24 horas como hipótesis sujeta a pruebas. | Aprobada expresamente el 28-11-2026. No es un TTL definitivo validado. Renovación, pérdida/robo, conflictos, recepción fuera de plazo y libreta requieren protocolo técnico; nunca confirmar automáticamente por un permiso descargado. |

D-028 sigue como control técnico/normativo propuesto; no cerrar descansos ni eliminar hechos reales. D-041–047 están aprobadas en producto. A quedó validado localmente según §8; T-B01–T-B06 de B recibieron aprobación específica para desarrollo local y laboratorios aislados. AT-OFF-01 y AT-NOT-01 permanecen en diseño/preflight, sin autorización de implementación.

## 10. Precisiones propuestas para revisión (V05)

- D-041 no concede automáticamente acceso laboral al rol administrativo general; la facultad se otorga explícitamente. El cierre de obras y la reasignación entre obras se proponen inicialmente para administración autorizada. Un residente sólo configura su ámbito. No se fija un esquema de roles nuevo.
- D-042: inventario de placas separado de la asignación efectiva. Retirar de A y preparar en B sin solapamiento activo; nueva configuración confirmada antes de habilitar B. Un formulario abierto con versión anterior nunca registra silenciosamente en B. Intentos y capturas offline con referencias antiguas se concilian contra la asignación histórica, sin reescribir originales. Propuesta de diseño para validar.
- D-043: límites mínimo/máximo y precisión exigida se proponen como parámetros de política; no se aprueban radios numéricos. Si cambian límites, no ajustar radio silenciosamente: detectar incompatibilidad, solicitar reconfiguración y ofrecer contingencia; política de transición por aprobar.
- D-044: preflight AT-NOT-01 puede avanzar independientemente de los marcajes. Coordinar un único diseño de service workers, alcances, manifest, caché y suscripciones con AT-OFF-01. No convertir push en requisito para registrar asistencia ni en prueba de lectura. D-045–047 cuentan con respuesta expresa; permanece la aprobación técnica de su implementación.
- Cierre local de A documentado y evidencia PostgreSQL disponible. B implementado localmente con cambios de esquema y autenticación expresamente autorizados; cierre y límites en `DA01B_IMPLEMENTACION.md`. Plan Maestro intacto. Wireframes conceptuales siguen pendientes de revisión propia; la aceptación visual de A no aprueba automáticamente las pantallas futuras.

## 11. Decisiones D-048–D-054 y cierre local de B (28-11-2026)

Fuente: autorización expresa de implementación DA-01B y adendas `DECISIONES_D048_D050.md` / `DECISIONES_D051_D054.md`. Conservan los IDs previos y no sustituyen el Plan Maestro.

| ID | Decisión aprobada | Aplicación / límite |
|---|---|---|
| D-048 | Generar consecutivo automáticamente y permitir capturar un número existente. | Implementado en B como referencia textual por organización, con lock, unicidad y ceros conservados; no es PK ni expediente laboral. |
| D-049 | No reutilizar números de otras personas, incluso después de baja. | B conserva reservas y titular de referencias ligadas; reotorgar una concesión requiere aceptación propia. En el dominio propuesto 5.02, recontratar conserva Employee/número y crea otro periodo, incluso sin cuenta; no equivale a reactivar acceso. |
| D-050 | Posesión de enlace o QR válido permite completar la activación sin segunda aprobación administrativa. | POST y aceptación explícitos; cuenta existente requiere su autenticación. Reemplaza el código separado propuesto inicialmente. No recupera cuentas ni emite cookie laboral. Riesgo de destinatario incorrecto, revocación y corrección auditada documentados. |
| D-051 | Plantillas reutilizables de horarios, excepciones individuales y vigencia. | Aprobada en producto; diseño/implementación 5.09 pendientes. Sin tablas ni lógica de horarios en B. |
| D-052 | Tolerancias por empresa u horario, conservando hora real. | Configuración y clasificación futuras; nunca alterar el instante original. Valores y precedencias por diseñar. |
| D-053 | Conservar tiempo real, identificar posibles horas extra y permitir revisión/clasificación. | Motor futuro, sin recortar tiempo por falta de autorización ni afirmar cumplimiento jurídico. |
| D-054 | Registro opcional de cambio de obra sin cerrar jornada. | Futuro FL-29; conserva continuidad, descansos e historia. B no implementa obras ni traslados. |

**Estado de incrementos:** A y B aceptados localmente por el propietario; B validado en SQLite memoria/PostgreSQL 18.6 desechable según informe y transcripts. La guarda final legacy/ajuste de foco se validaron posteriormente sólo en SQLite; no afirmar una nueva ejecución PostgreSQL del último cambio. Asistencia e interfaces B permanecen deshabilitadas por defecto; no hay publicación, datos reales ni migraciones persistentes. PostgreSQL 14 no fue ejecutado. Siguiente dependencia: aprobar el diseño técnico 5.02 antes de implementar dominio, integración definitiva 5.03 y credencial 5.04.

La adenda `DECISIONES_D055_D056_POLITICAS_OFFLINE_UX.md` se conserva como fuente. Su consolidación documental se realiza al diseñar 5.02; no amplía DA-01B ni presenta PWA/offline como implementados.

## 12. D-055/056 aprobadas y D-057/058 propuestas (28-11-2026)

Fuente: aceptación expresa del propietario en la solicitud de diseño 5.02 y `02_WIREFRAMES_DOMINIO_LABORAL_Y_RESPUESTAS.md`. Se conservan todos los IDs anteriores.

| ID | Estado | Decisión / límite |
|---|---|---|
| D-055 | Aprobada en producto | Administración laboral autorizada podrá habilitar offline individual mediante PWA como opción por empresa. Conservar residente primero; individual deshabilitado inicialmente, con autorización acotada y pruebas propias antes de habilitar. Instalar PWA no concede permiso, la cookie no abre reportes y push no es requisito. Tres políticas: sólo online, offline supervisado, individual y supervisado. 24 h es hipótesis de ensayo, no valor universal aprobado. |
| D-056 | Aprobada | Complejidad progresiva: tareas habituales visibles, parámetros especializados tras engrane “Configuración avanzada” accesible. Estados críticos, política efectiva, errores, incidentes, derechos, límites y contingencias siempre visibles. Aplicar al diseño 5.02 y revisiones posteriores sin sobrescribir variantes anteriores. |
| D-057 | Propuesta para 5.04 | Estudiar ventana individual temporal de autorización de navegador inspirada en la experiencia descrita de Grupo Talento/GLOP. No se inspeccionaron sus sistemas. No sustituye D-015, no aprueba tercer modo ni restringe login general. Solicitud/titular/tenant/navegador ligados, TTL servidor, secreto, POST/CSRF, consumo único y revocación por diseñar; 60 s es hipótesis UX. |
| D-058 | Propuesta futura | Respuestas contextuales según horario/tolerancia/estado y advertencia con confirmación de salida anticipada. No bloquear hora real, sancionar automáticamente ni afirmar cumplimiento con información incompleta. Diferenciar recibo local, commit servidor y clasificación revisable. No implementar checado por esta propuesta. |

D-055/056 quedan trazadas en SRS, permisos, FL-26–28, inventario y AT-OFF/NOT. D-057/058 permanecen en el backlog con sus variantes existentes. La aceptación de producto no autoriza migraciones, dependencias, datos reales ni despliegues.

## 13. Puerta técnica 5.02

[502_PROPUESTA_TECNICA_DOMINIO_LABORAL.md](502_PROPUESTA_TECNICA_DOMINIO_LABORAL.md) presenta P502-01–08: siete tablas, seis lotes propuestos, permisos, asociaciones, periodos, historia y pruebas. Estado actualizado: **P502-01–08 aprobados expresamente e implementados localmente**, con siete tablas/seis lotes y validación SQLite/PostgreSQL 18.6 desechable; ver [502_IMPLEMENTACION.md](502_IMPLEMENTACION.md). Sin migraciones habituales ni publicación. No consume nuevos IDs D ni altera el Plan Maestro. La corrección excepcional de alias ligados, delegación real, PostgreSQL 14 y operación persistente siguen pendientes. Las observaciones visuales B (marca duplicada, selector de login y recuperación unificada) quedan para revisión posterior.

## 14. Implementación local 5.02 y navegación (28-11-2026)

Autorización fuente: “Implementación 5.02 y preparación del reinicio controlado de los tres entornos”. Se ejecutó el paquete v1.0 sin extenderlo a residentes, centros, credenciales, marcajes, offline o Web Push. Flags apagadas; permisos sólo fixtures; aliases incompatibles bloqueados sin reparación automática. A/B y 5.02 se validaron de nuevo en laboratorios sobre el código final. No implica aceptación de piloto o despliegue. Plan Maestro conservado.

| ID | Estado | Decisión / límite |
|---|---|---|
| D-059 | Aprobada expresamente | Control de asistencia en Operación, entre Agenda y Fidelización. Orden completo: Agenda, Control de asistencia, Fidelización, Leads, Menús, Micrositios, Smart Links, Tarjetas. Enlace gated por activación/contexto/facultades; navegación interna mínima y D-056. Integración comercial y planes siguen pendientes. |

El inventario/plan de reset es independiente: [PLAN_RESET_TRES_ENTORNOS](../PLAN_RESET_TRES_ENTORNOS.md). Sólo lectura local; candidatos concretos no borrados, remoto pendiente de acceso verificable. Aprobar 5.02 no autoriza limpieza. D-057/058 siguen como propuestas, no implementadas.

## 15. Precisión e implementación autorizada 5.03–5.06 (29-11-2026)
Fuente: autorización “Implementación autónoma integrada 5.03–5.06: primer checado funcional”, incluidas las precisiones de su sección 13. Esta autorización sustituye las candidaturas técnicas anteriores dentro de este incremento local; no autoriza datos reales ni publicación.

| Referencia | Decisión vigente | Evidencia / límite |
|---|---|---|
| D-015 | Tres modalidades: automática explícita, supervisada simple predeterminada y supervisada numérica opcional presencial. | Implementadas localmente; solicitud 5 min, 3 intentos, 2 navegadores, credencial 90 días, parámetros acotados configurables. La cookie nonce respeta el TTL configurado. |
| D-031 | Centro específico con asignación o cualquier centro activo compatible de la misma patronal, según política autorizada. | Política y asignación históricas conservadas por checado; no asignación redundante para any_active. |
| D-056 | Complejidad progresiva y aprobación cotidiana simple. | Configuración numérica/ámbitos bajo engrane; aprobar/rechazar en una tarjeta; guardar/publicar separados; historial plegado; errores y derechos visibles. |
| Privacidad | Recibo propio por empleado/cuenta/asociación/versión exacta; HTML seguro en base; publicación inmutable. | Sin contraseña rutinaria adicional ni aceptación en GET; recibo pendiente no bloquea asistencia; entrega asistida separada. |
| Autoridad | Operador de incorporación explícito e independiente del beneficiario; no exige dos administradores del cliente. | Facultades, delegación limitada y revocación transitiva; ningún bypass comercial; operador sin lectura laboral automática. |
| Evidencia online | Original inmutable, comprobante posterior al commit e idempotencia por tenant/empleado/comando. | Repetición tras rotación; pending_review no cambia estado válido; rechazo técnico no equivale a ausencia. |

D-057 continúa como propuesta **no implementada**: la tercera modalidad aprobada aquí precisa D-015 y no constituye la ventana temporal D-057. D-058, offline, geocercas operativas, horarios, descansos, terminales compartidas y cálculos posteriores no se implementaron.

Estado: incremento local 5.03–5.06 entregado con flags false, cuatro migraciones aditivas y 19 tablas; SQLite memoria y PostgreSQL 18.6 desechable. No equivale a aceptación jurídica, piloto o certificación en PostgreSQL 18.7. Ver [informe consolidado](IMPLEMENTACION_503_A_506_PRIMER_CHECADO.md) y [modelo final](MODELO_503_A_506.md).

## Desarrollo local 5.07/5.08 y diseños posteriores — 29/11/2026
Fuente: autorización del propietario “Desarrollo autónomo local de geolocalización, terminales y preparación offline”. Implementación online con discrepancias geográficas autenticadas pendientes de revisión, QR colectivo inicialmente 30 s y PIN laboral inicialmente seis dígitos; sin suplantación ni doble motor. Configuraciones nuevas apagadas por defecto. La configuración de horarios sigue perteneciendo a 5.09.

Los límites técnicos y vigencias online documentados en los informes son decisiones de implementación para escenarios ficticios, sujetos a calibración/piloto, no políticas jurídicas. Las 24 horas offline continúan como hipótesis, no se habilitaron autorización autónoma ni almacenamiento de credenciales. 5.10 sólo propuesta. No hay autorización de publicación inferida. [Resultado y pendientes](AVANCE_LOCAL_507_508.md).

## Aprobación local 5.10 y fundamentos visuales — 29/11/2026
Fuente: encargo «Motor de jornadas 5.10 y preparación de incidencias y conciliación», incluyendo sección 13. Sustituye el estado únicamente diseñado de 5.10; no autoriza publicación.

| ID | Decisión | Alcance |
|---|---|---|
| D-060 | Fundamentos visuales aceptados; paletas corporativas persistentes pospuestas | Reutilizar tokens semánticos, controles sólidos y estados independientes de marca; conservar ocho propuestas, galería y geocerca SVG. Sin modo oscuro global, refactor masivo ni cartografía externa. |
| D-061 | Cálculo técnico versionado por episodio y día operativo | Instantes UTC y segundos almacenados; contexto histórico 5.09; tolerancias inclusivas en el límite, sin alterar hechos. Fuera de horario no implica tiempo extraordinario reconocido. |
| D-062 | Jornadas abiertas/incompletas sin cierre ni total definitivo | Estimaciones con observación explícita fuera del digest persistido. Pendientes no se admiten silenciosamente. Idempotencia, originales y recibos preservados. |
| D-063 | Facultades de jornadas expresas y consulta propia personal | Sin herencia comercial ni facultad por terminal. Jornadas completas no se delegan por centro mientras no exista política multiobra aprobada. |
| D-064 | Permisos/compensación separados de cálculos y hechos | Sólo diseño, opcional por organización y apagado por defecto. Libro futuro en segundos, sin saldos automáticos, doble utilización o cruces de patronal/relación. Revisión jurídica/contractual pendiente. |
| D-065 | IndexedDB limitado a prueba sintética | No constituye autorización offline, padrón local, sincronización ni vigencia aprobada. Caducidad de autorización sigue pendiente. |

Referencias: [implementación 5.10](510_IMPLEMENTACION_MOTOR_JORNADAS.md), [diseño 5.11](511_PROPUESTA_TECNICA_INCIDENCIAS_AJUSTES.md), [permisos](PROPUESTA_PERMISOS_COMPENSACION_TIEMPO.md). Ninguna interpretación remunerada, sanción, descuento o confirmación bilateral se implementa aquí.

## Aprobación e implementación local 5.11 — 29/11/2026

Fuente: autorización «Implementación local 5.11: incidencias, aclaraciones y regularización de jornadas».

| ID | Decisión | Alcance |
|---|---|---|
| D-066 | Consulta/propuesta/resolución/corrección independientes | Sin herencia comercial/terminal/superadmin. Residente limitado sin resolución ni jornada multiobra completa. |
| D-067 | Resolución ordinaria sencilla, impedimento propio | Mismo responsable puede proponer/resolver para otro; relación propia queda pendiente de otro responsable. |
| D-068 | Ajuste independiente e interpretación v2 | Originales/contextos/v1 inmutables. Decisión motivada y revisión vigente; no conformidad bilateral. |
| D-069 | Corrección operativa separada | Antes/después, revisión, idempotencia y lock por relación. Hechos posteriores impiden sobrescritura; sin originales ficticios. |
| D-070 | 5.11B posterior | Maestría distingue horario semanal especial de permiso ocasional. Sin bolsa/migraciones ni efectos remunerativos automáticos. |
| D-071 | Evidencia textual y referencias existentes | Sin adjuntos generales ni plazos jurídicos inferidos; 5.12 y autorización offline pendientes. |

[Informe](511_IMPLEMENTACION_INCIDENCIAS_AJUSTES.md). No autoriza publicar ni habilitar empresas reales.


## Principio UX por contexto — 29/11/2026, V02
Autorización: Jornada autónoma de consolidación UX/UI y nueva aceptación desde cero. Administración/configuración Desktop First; operación de trabajador/residente Mobile First; ambos responsive. Modales Agenda, tokens y componentes compartidos; feedback flotante de éxito confirmado y persistencia de errores/incertidumbre. AJAX progresivo sin sustituir rutas, autoridad, CSRF/Origin, idempotencia o contexto histórico. No se autoriza un SPA ni una nueva estructura de datos. Corrección de nombre de obra usa revisión y auditoría existentes; conserva originales y recibos. Ciclo de vida ampliado y confirmación bilateral siguen pendientes.

## Asistente de configuración — alcance local 30/11/2026

Decisiones de implementación dentro del alcance autorizado: un GET de composición con datos autorizados y formularios existentes; ninguna tabla de progreso ni segundo motor administrativo. Se recuerda sólo el cursor por usuario/organización; los avances se recalculan desde datos persistidos. Elegir método es una preferencia de revisión, no una activación ni un dato guardado. La preparación personal/terminal no se deduce de placas o asignaciones y la prueba operativa permanece pendiente. Formularios AJAX conservan Origin/CSRF, contexto, sellos, revisiones e idempotencia de sus servicios. Contextos administrativos diferentes exigen selección explícita; no se cambia la organización de sesión silenciosamente.

CSV permanece como propuesta sin autorización de implementación: validación sin escrituras de negocio, números como texto, fechas explícitas, sin sobrescritura ni verificación automática de correo. Las dos tablas técnicas sugeridas y sus políticas de retención deben revisarse y autorizarse antes de construir el importador. Ver ASISTENTE_CONFIGURACION_GUIADA.md y PROPUESTA_IMPORTACION_TRABAJADORES_CSV.md.
