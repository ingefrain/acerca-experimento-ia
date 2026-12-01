# ACERCA Asistencia — Plan Maestro de Desarrollo e Integración

**Versión:** 1.0 · **Fecha:** 28 de noviembre de 2026  
**Estado:** metodología general aprobada; requisitos y diseño pendientes de aprobación específica.  
**Ubicación propuesta:** `docs/asistencia/00_PLAN_MAESTRO.md`

## 1. Propósito y visión

Incorporar a Acerca una solución comercial independiente de control de asistencia laboral que permita a empresas mexicanas registrar, consultar, calcular, aclarar y acreditar jornadas de trabajo. El producto debe contribuir al cumplimiento de las obligaciones aplicables de registro electrónico de jornada, sin presentarse como certificado jurídicamente antes de verificar los requisitos y su implementación.

Se ofrecerá como módulo del SaaS existente, contratable solo o combinado con otras soluciones. No se pretende construir un ERP, nómina ni sistema integral de recursos humanos.

## 2. Fuentes y estado de partida

- `docs/AUDITORIA_INTEGRACION_CONTROL_ASISTENCIA.md`, auditoría de 27-11-2026, commit auditado `c5f141d40f891dc1f6b9778779af9ee3f8372b90` en `master`.
- `ACERCA_vision_negocio_completa.txt` y `ACERCA_contexto_desarrollo_operaciones_2026-10-29.md`, como antecedentes de producto y operación.
- `docs/AUDITORIA_COMPLEMENTARIA_IDENTIDAD_LABORAL.md`: informe solicitado previamente; resultado aún no incorporado a este plan.
- Acuerdos de planificación del 28-11-2026: metodología general y posibilidad de iniciar anticipadamente el perfil del empleado.

La auditoría identifica organizaciones, membresías, sucursales, contratación, avisos versionados, QR y mecanismos de vinculación en Fidelización. Fue una inspección estática con consultas locales de metadatos; no ejecutó suites ni verificó producción. No equivale a certificación de seguridad o capacidad. Antes de implementar, comprobar el estado vigente del repositorio.

## 3. Directrices de producto y arquitectura

1. Subsistema laboral delimitado dentro del monolito Laravel/PostgreSQL de Acerca. No modificar Proyecto Base ni crear otro producto por defecto.
2. Reutilizar autenticación, usuarios, organizaciones, sucursales, UI y contratación donde sean compatibles. Reutilizar primitivas de Fidelización selectivamente, no sus consumidores, tarjetas, visitas ni credenciales.
3. Separar cuenta `User`, identidad laboral y relación laboral. Una cuenta podrá representar a un administrador que también es empleado; nunca otorgar acceso administrativo por ser empleado.
4. Dos credenciales: sesión convencional para información privada y operaciones de cuenta; credencial laboral persistente y revocable, limitada a marcajes y recibos inmediatos. La segunda no crea una sesión convencional. Resolver conflictos entre identidades explícitamente.
5. Evaluar recuperación del protocolo histórico de coincidencia numérica para vinculación supervisada, sin reactivarlo en Fidelización. La auditoría inicial identifica restos, pero no acredita que la implementación original completa esté disponible.
6. NFC y QR fijo, QR dinámico en terminal autorizada, geocercas configurables y alternativa compartida/asistida sin teléfono personal. Definir prioridades según riesgo y piloto.
7. Geolocalización puntual, no seguimiento continuo. Terminal y teléfono comunican su ubicación independientemente; el servidor decide según precisión, vigencia y política. No tratar incertidumbre como ausencia laboral.
8. GET nunca crea un marcaje; POST intencional, hora del servidor, idempotencia y confirmación después del commit. Eventos originales conservados; correcciones independientes.
9. Permisos laborales expresos, tenant obligatorio y acceso personal por identidad verificada. No heredar privilegios comerciales ni bypass general para expedientes laborales. Evaluar mínimos privilegios DB y RLS sin imponerlos sin análisis.
10. Reglas laborales versionadas por vigencia, diferenciando horario previsto, jornada registrada, calculada y reconocida. No eliminar tiempo trabajado por falta de autorización previa.
11. Avisos laborales independientes de avisos comerciales, retención por categoría, acceso histórico y recuperación de datos tras baja o cancelación.
12. Priorizar soluciones web, compatibilidad móvil, accesibilidad, baja fricción y operación sencilla; no imponer biometría, apps nativas, Redis, PostGIS, WebSockets o microservicios sin justificación.

## 4. Metodología: dos líneas de trabajo

La línea A define requisitos, procesos, UX y arquitectura. La línea B implementa únicamente incrementos con especificación propia aprobada y dependencias suficientemente resueltas. No es necesario terminar todos los diseños para iniciar una fundación independiente.

```mermaid
flowchart TD
 A[Auditorías y decisiones] --> B[Requisitos y procesos]
 A --> P[Perfil de empleado: especificación acotada]
 B --> C[Wireframes]
 C --> D[Mockups y prototipo]
 D --> E[Diseño técnico definitivo]
 P --> Q[Implementación anticipada autorizada]
 Q --> R[Pruebas y revisión del incremento]
 E --> F[Desarrollo incremental]
 R --> F
 F --> G[Validación integral]
 G --> H[Demo con datos ficticios]
 H --> I[Piloto autorizado]
 I --> J[Lanzamiento controlado]
```

### Regla de admisión al desarrollo anticipado

Cada incremento necesita objetivo, alcance y exclusiones, decisiones mínimas, permisos, contratos de interfaz, criterios de aceptación, pruebas y autorización específica. Debe ser reversible o aditivo y no obligar a cerrar decisiones de negocio pendientes. Si surge una dependencia no resuelta, documentarla y detener ese alcance. No usar la aprobación del Plan Maestro como autorización general de cambios, commits, push o despliegue.

## 5. Fases y puertas de aprobación

| Fase | Objetivo | Entregable y condición de cierre |
|---|---|---|
| 00 | Consolidar auditorías | Inventario y decisiones; revisar informe complementario, riesgos y alcance preliminar. |
| 01 | Ingeniería de requisitos | SRS, matriz normativa, permisos y flujos aprobados para MVP; pendientes explícitos. |
| 02 | Wireframes | Inventario, navegación y pantallas de baja fidelidad aprobadas, incluidos estados alternativos. |
| 03 | Mockups | Diseños de alta fidelidad basados en UI real de Acerca y prototipo navegable aprobado. |
| 04 | Diseño técnico | Arquitectura, modelo, seguridad, API y estrategia de pruebas aprobados; reconciliar incrementos anticipados. |
| 05 | Desarrollo | Incrementos implementados y aceptados con evidencia y trazabilidad. |
| 06 | Validación integral | Pruebas funcionales, PostgreSQL, aislamiento, regresión, rendimiento, UX, respaldo y revisión normativa. |
| 07 | Piloto | Demo previa con datos ficticios; piloto real autorizado, contingencias, mediciones y aceptación del cliente. |
| 08 | Lanzamiento | Oferta comercial, soporte, publicación y activación controlada aprobados. |

Las fases se solapan sólo mediante la regla de admisión. Una prueba técnica no sustituye aprobación de producto ni validación jurídica.

## 6. Fase 01: requisitos y normativa

Elaborar `01_ESPECIFICACION_REQUISITOS.md` con alcance, actores, glosario, reglas, requisitos funcionales/no funcionales, excepciones, criterios de aceptación y exclusiones. Cada requisito tendrá ID estable, fuente, prioridad, estado, dependencias y pruebas asociadas.

### Matriz normativa inicial (referencia de la auditoría, no nueva verificación jurídica)

| Fundamento | Necesidad | Solución candidata |
|---|---|---|
| LFT art. 132 fr. XXXIV, decreto DOF 01-05-2026 | Registro electrónico individual de inicio y finalización; entrega a autoridad | Marcajes identificados, historial y exportaciones |
| Misma fracción | Acreditación de acuerdo trabajador-empleador para prueba plena | Manifestación sobre versión exacta y trazabilidad; método pendiente de validación |
| Transitorios del decreto | Disposiciones STPS desde 01-01-2027; gradualidad de jornada | Reglas versionadas, revisión de excepciones y alcance |
| LFT arts. 58–75 | Jornada, descansos y extraordinarias | Motor reproducible y casos de referencia jurídicamente revisados |
| LFT art. 804 | Conservación de controles de asistencia | Política de retención, bloqueo por disputa y recuperación |
| LFPDPPP | Información, proporcionalidad, seguridad y derechos | Avisos laborales, permisos, conservación y canal ARCO |

Fuentes oficiales referenciadas por la auditoría: https://sidof.segob.gob.mx/notas/docFuente/5786537 ; https://www.diputados.gob.mx/LeyesBiblio/pdf/LFT.pdf ; https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf . Revisar versiones y lineamientos STPS vigentes al redactar la matriz formal y antes del piloto. No deducir obligatoriedad de GPS, QR, biometría o firma avanzada. No fijar purgas definitivas sólo a partir de una lectura aislada de un artículo.

### Catálogo de dominios

RF-ORG organizaciones/entidades patronales; RF-EMP empleados/relaciones; RF-AUT autenticación; RF-VIN vinculación; RF-CEN centros; RF-GEO ubicación; RF-TER terminales; RF-MAR marcajes; RF-HOR horarios; RF-JOR jornadas; RF-INC incidencias; RF-ACL ajustes; RF-CON manifestaciones; RF-REP reportes; RF-PRI privacidad; RF-COM contratación; RF-AUD integridad.

Requisitos no funcionales: aislamiento, mínimo privilegio, integridad, latencia y concurrencia, disponibilidad, contingencia, restauración, accesibilidad, compatibilidad móvil, mantenibilidad y minimización. Fijar objetivos cuantitativos a partir de escenarios de prueba y piloto, no de capacidad supuesta del VPS.

### Actores y permisos

Documentar administrador de plataforma, administrador de organización, responsable laboral/RH, supervisor, empleado y terminal. Son actores conceptuales, no roles necesariamente excluyentes. La plataforma y el área comercial no reciben acceso nominativo laboral automáticamente. Cada operación debe indicar permiso, organización, centro o empleado autorizado, estado requerido y casos de denegación. Distinguir rol de acceso personal de vínculo laboral efectivo.

### Catálogo de flujos

FL-01 contratación; FL-02 configuración empresarial; FL-03 alta de empleado; FL-04 activación; FL-05 vinculación numérica; FL-06 checado NFC/QR fijo; FL-07 QR dinámico; FL-08 terminal compartida; FL-09 validación geográfica; FL-10 recuperación de dispositivo; FL-11 incidencias; FL-12 aclaración; FL-13 ajuste; FL-14 conformidad/desacuerdo; FL-15 reportes; FL-16 baja/recontratación; FL-17 suspensión/cancelación; FL-18 contingencia.

Cada flujo tendrá diagrama Mermaid, precondiciones, actores, camino normal, excepciones, permisos y resultados persistidos. Este plan enumera los flujos; sus diagramas detallados son entregables de fase 01.

## 7. Fases 02 y 03: UX/UI

Crear inventario de pantallas con ID, actor, propósito, requisitos, flujo, datos, acciones, estados y navegación. Elaborar wireframes de baja fidelidad, validar recorridos y sólo después mockups de alta fidelidad. Figma es la herramienta propuesta; conservar referencias exportables/versionadas para Codex.

Superficies: página comercial y demo; administración de plataforma; panel empresarial; empleados, centros, horarios y terminales; incidencias y reportes; portal personal; vinculación y recuperación; checador móvil; terminal dinámica/compartida; privacidad y configuración.

Diseñar también carga, vacío, error, ausencia de permisos, cookie bloqueada, identidad en conflicto, QR vencido, GPS denegado/impreciso, confirmación, duplicado, resultado desconocido y contingencia. Validar móvil, tablet y escritorio, teclado y lector de pantalla.

Mockups basados en los estilos, layout y componentes reales de Acerca; no inventar una identidad gráfica paralela. Especificar responsive, estados, componentes, textos y comportamiento. Prototipos con datos ficticios no son funcionalidad implementada.

## 8. Fase 04: diseño técnico

Definir fronteras de dominio, entidades y relaciones históricas, restricciones e índices, permisos, rutas/contratos HTTP, cookies y su revocación, eventos originales, ajustes, cálculos, evidencia, exportaciones, privacidad y retención. Validar transacciones por relación laboral, límites de tráfico detrás de NAT y procesos de fondo; no copiar locks organizacionales de Fidelización.

Revisar compatibilidad con respaldo externo PostgreSQL/age/Drive: nuevos roles, propietarios, esquemas, RLS, cobertura y restauración. La política de respaldo documentada puede rechazar objetos que no cumplan sus condiciones. No alterar producción para comprobarlo; preparar actividad operativa autorizada.

## 9. Primer incremento anticipado: DA-01 — Perfil de usuario del empleado

### Objetivo

Permitir que una cuenta existente o nueva de Acerca tenga acceso a un área personal de empleado usando el sistema de autenticación actual, sin otorgarle acceso administrativo ni requerir una segunda cuenta a quienes también administran una organización.

### Alcance propuesto para autorización específica

- Inspeccionar User, membresías, activación, recuperación, middleware, navegación, políticas, roles y pruebas vigentes. Contrastar la auditoría complementaria si está disponible.
- Definir una representación mínima del acceso laboral personal, separada de roles administrativos y preparada para enlazarse con una identidad laboral futura. Evaluar `organization_employee` frente a permiso/capacidad adicional; no imponer un rol excluyente que degrade administradores.
- Habilitar el alta o asignación del acceso de empleado mediante el actor expresamente autorizado; reutilizar activación y autenticación convencional.
- Crear destino personal básico autenticado, con contexto organizacional y acceso a perfil propio. Mostrar claramente que aún no existen reportes ni marcajes; no fabricar métricas o jornadas.
- Resolver navegación para empleado exclusivo y usuario con doble función. Asegurar que el rol personal no amplía acceso a organización, consumidores, agenda, billing ni otros recursos.
- Si el sistema actual requiere correo, mantener su contrato existente para este incremento. Documentar alternativa futura para trabajadores sin correo; no inventar direcciones ni bloquear el diseño definitivo por anticipado.
- Mantener acceso deshabilitado por defecto fuera de organizaciones de desarrollo/prueba autorizadas.

### Exclusiones

No implementar aún cookie laboral, coincidencia numérica, QR/NFC, geolocalización, terminales, marcajes, reportes reales, horarios, jornadas, contratación o cambios globales de privacidad. No fijar el esquema completo de Employee/Employment antes de aprobarlo. Si la asignación requiere una nueva tabla/permiso persistente, presentar diseño aditivo mínimo y obtener aprobación antes de migrar. No refactorizar Fidelización ni cambiar su UX.

### Criterios de aceptación

| ID | Verificación |
|---|---|
| DA01-01 | Usuario empleado puede autenticarse mediante el mecanismo existente y abrir su área personal. |
| DA01-02 | Usuario sin concesión personal no accede al portal por URL directa. |
| DA01-03 | Empleado exclusivo no accede a rutas administrativas/comerciales ni a información ajena. |
| DA01-04 | Cambiar IDs o contexto no concede acceso a otro tenant o usuario. |
| DA01-05 | Administrador que también es empleado conserva sus permisos legítimos y puede cambiar de área sin segunda cuenta. |
| DA01-06 | Revocar concesión impide nuevas solicitudes personales; no altera otros permisos legítimos. |
| DA01-07 | Login, recuperación, activación, sesión y navegación previos conservan su comportamiento. |
| DA01-08 | UI responsive usa componentes de Acerca; no simula reportes operativos. |
| DA01-09 | Pruebas focalizadas y regresión pertinente en destino aislado; evidencia de cambios, resultados y limitaciones. |

### Secuencia de ejecución

1. Codex realiza revisión focalizada y presenta propuesta mínima de permisos, rutas, persistencia y archivos.
2. Si las decisiones fundamentales o migraciones no están aprobadas, detenerse para revisión; de lo contrario implementar sólo el incremento autorizado.
3. Ejecutar pruebas focalizadas, revisión de aislamiento y regresión. No usar bases de desarrollo activas para pruebas destructivas.
4. Entregar diff, evidencia visual, pruebas y decisiones pendientes; no publicar ni desplegar.
5. Reconciliar con el SRS y la arquitectura definitiva antes de ampliar el módulo.

## 10. Roadmap preliminar de programación

| ID | Incremento | Dependencia principal |
|---|---|---|
| 5.01 | Fundación de dominio y permisos | Diseño técnico y DA-01 |
| 5.02 | Entidades patronales, empleados y relaciones | 5.01 |
| 5.03 | Integración definitiva de identidad y portal | DA-01, 5.02 |
| 5.04 | Vinculación y credencial laboral | 5.03, auditoría histórica |
| 5.05 | Centros y puntos NFC/QR | 5.02, políticas |
| 5.06 | Motor de marcajes y recibos | 5.04–5.05 |
| 5.07 | Geocercas y contingencias | 5.05–5.06 |
| 5.08 | Terminal compartida y QR dinámico | 5.06–5.07 |
| 5.09 | Horarios, políticas de descanso y asignaciones versionadas; implementación local 80→82, pendiente de publicación | 5.02; integración informativa con 5.06 existente |
| 5.10 | Motor de jornadas | 5.06, 5.09, reglas aprobadas |
| 5.11 | Incidencias, aclaraciones y ajustes | 5.06, 5.10 |
| 5.12 | Manifestaciones de conformidad/desacuerdo | 5.11, criterio jurídico |
| 5.13 | Historial y reportes personales | 5.03, 5.10–5.12 |
| 5.14 | Dashboard, exportaciones y evidencia | 5.10–5.12 |
| 5.15 | Integración comercial y salida documental | Derechos contractuales y privacidad |
| 5.16 | Estabilización integral | Incrementos MVP aceptados |

La frontera de activación comercial y permisos debe existir desde la fundación; completar catálogo y contratación en 5.15 no significa dejar acceso sin controles hasta entonces. El alcance definitivo y orden se ajustan tras requisitos; QR dinámico puede ser indispensable según riesgo. Sin fechas arbitrarias.

## 11. Control de calidad y trazabilidad

Matriz: fundamento/requisito → flujo → pantalla → contrato técnico → incremento → prueba → evidencia → estado/aprobación. Identificadores estables, no marcar como aprobado por mera existencia de código.

Pruebas unitarias y funcionales, PostgreSQL real para restricciones y carreras, IDOR y escalamiento, CSRF y revocación, reintentos, pérdida de respuesta, NAT, medianoche y reglas, exportaciones privadas, regresión de módulos actuales, accesibilidad y dispositivos reales. Probar restauración y privilegios efectivos antes de datos laborales reales. Las suites experimentales existentes tienen destinos particulares; verificar harness y aislamiento antes de ejecutar.

Cada cierre incluye commit base, archivos afectados, cambios de esquema, comandos/pruebas ejecutadas, resultados reales, fallos y omisiones, evidencias, riesgos residuales y propuesta de siguiente paso. No inventar cobertura ni declarar éxito de pruebas no ejecutadas.

## 12. Piloto y publicación

Usar primero desarrollo local y luego `efra.biz` con datos ficticios. El piloto real requiere entorno autorizado para datos laborales, revisión jurídica/privacidad, contingencia, respaldo restaurable y cliente autorizado; no cargar expedientes reales en DEMO por defecto. Operar inicialmente en paralelo con el control existente hasta demostrar fiabilidad.

Medir latencia, éxito de marcajes, incidencias GPS/red, recuperación, carga en cambios de turno, tiempo de reportes y satisfacción. Probar trabajadores sin smartphone, cambios de dispositivo, bajas, desacuerdos y exportación. Cerrar riesgos críticos antes de comercializar.

Desarrollo en worktree/rama experimental propuesta `feature/attendance`, previa revisión y autorización. Seguir `AGENTS.md` y guía vigente `C:\xampp\htdocs\acerca\xtras\Despliegue.md`. Separar integración Git, push y despliegues; `efra.biz` antes de `acerca.mx`, con autorizaciones separadas y clics Pull/Deploy del propietario. Preparar respaldo, preflight y rollback antes de mantenimiento; minimizar ventana de indisponibilidad. No compartir secretos ni bases entre entornos.

## 13. Documentación versionada

Directorio propuesto `docs/asistencia/`:

| Archivo / referencia | Fase |
|---|---|
| 00_PLAN_MAESTRO.md, 00_VISION_PRODUCTO.md | 00 |
| 01_ESPECIFICACION_REQUISITOS.md, 01_MATRIZ_NORMATIVA.md, 01_MATRIZ_PERMISOS.md, 01_DIAGRAMAS_FLUJO.md | 01 |
| 02_INVENTARIO_PANTALLAS.md, 02_WIREFRAMES.md | 02 |
| 03_MOCKUPS.md, 03_ESPECIFICACION_UI.md | 03 |
| 04_ARQUITECTURA.md, 04_MODELO_DATOS.md, 04_SEGURIDAD.md, 04_CONTRATOS_API.md | 04 |
| 05_ROADMAP_DESARROLLO.md, DA01_PERFIL_EMPLEADO.md | 05 / anticipado |
| 06_PLAN_PRUEBAS.md, 06_MATRIZ_TRAZABILIDAD.md | 06 |
| 07_PLAN_PILOTO.md, 08_PLAN_PUBLICACION.md | 07–08 |
| REGISTRO_DECISIONES.md | Transversal |

Los archivos de wireframes/mockups contienen referencias a Figma, exportaciones y anotaciones; no duplicar diseños innecesariamente. Mantener auditorías originales intactas. Cada decisión tendrá ID, fecha, contexto, alternativas, decisión, responsable, impacto y estado. Este plan es el único archivo entregado en esta actividad; los demás son entregables futuros.

## 14. Responsabilidades y gobernanza

Propietario: define y aprueba producto, permisos, cambios y publicaciones. ChatGPT: estructura requisitos, diagramas, UX, propuestas y revisión de resultados. Codex: verifica código, propone detalle técnico, implementa incrementos autorizados y aporta evidencia. Asesoría jurídica y cliente piloto: validan aplicabilidad, procesos laborales, privacidad y evidencia. No delegar decisiones de producto o promesas de cumplimiento a Codex.

## 15. Registro inicial y próximos pasos

| Decisión | Estado |
|---|---|
| D-001 Metodología de requisitos → wireframes → mockups → desarrollo, con validación y piloto | Aprobada |
| D-002 Desarrollo anticipado de perfil de empleado | Aprobado como línea de trabajo; especificación técnica e implementación por autorizar |
| D-003 Subsistema laboral dentro de Acerca | Dirección acordada; límites técnicos por cerrar |
| D-004 Reutilización de autenticación y credencial laboral separada | Dirección acordada; protocolo y permisos por cerrar |
| D-005 Recuperar coincidencia numérica | Hipótesis pendiente de auditoría histórica |
| D-006 Figma, nombres de archivos y rama propuesta | Propuestas operativas |
| D-007 Lineamientos STPS, evidencia jurídica, conservación y alcance MVP | Pendientes de verificación y aprobación |

Orden inmediato: (1) conservar este plan en el repositorio mediante acción autorizada; (2) emitir prompt específico DA-01 para revisión y desarrollo acotado; (3) revisar auditoría complementaria; (4) elaborar visión y matriz normativa vigente; (5) redactar SRS, permisos y diagramas; (6) pasar a wireframes conforme se aprueben los flujos.

No se ha inspeccionado nuevamente Git, ejecutado código, verificado producción ni realizado una nueva búsqueda normativa al elaborar este plan. La matriz normativa es preliminar y proviene de la auditoría aportada. No se ha creado ningún perfil ni modificado Acerca.


## Antecedente histórico — Jornada autónoma local del 28/11/2026

5.03: mejora parcial de consulta/navegación implementada bajo attendance.portal_enabled=false; privacidad versionada y aprovisionamiento sólo diseñados. Prototipo representativo de tres actores disponible, sin backend ni aprobación integral de fase 03. Propuestas 5.04/5.05/5.06 preparadas, no implementadas; sin nuevas migraciones. No marcar completados esos incrementos por sus simulaciones. Ver [informe de avance](AVANCE_AUTONOMO_5_03_Y_PROTOTIPO.md), pruebas, capturas y decisiones pendientes. Siguiente puerta: aprobar contrato de privacidad/autoridad y paquete técnico antes de ampliar backend.

## Antecedente — Primer checado integrado local (29-11-2026)
La autorización posterior de implementación integrada sustituyó la puerta pendiente del avance parcial del 28/11. Se completó el alcance local autorizado:
- **5.03:** portal, avisos por patronal, versiones/recibos, incorporación comprobada, facultades y delegación limitada.
- **5.04:** vinculación automática, simple predeterminada y numérica opcional; credencial separada del login.
- **5.05:** centros/obras, puntos físicos, placas e historial, dos modos D-031.
- **5.06:** entrada/salida online, originales, comprobantes, estado por relación e incidencias pendientes de revisión.

Cuatro migraciones aditivas (000015–000018), 19 tablas nuevas; sólo ejecución SQLite memoria/PostgreSQL desechable. Código y flags permanecen deshabilitados por defecto; no pilotos, datos reales, despliegues ni migraciones habituales. El worktree auxiliar se conserva. Los incrementos posteriores no se marcan completados.

[Informe consolidado y único prompt de continuación](IMPLEMENTACION_503_A_506_PRIMER_CHECADO.md), [modelo](MODELO_503_A_506.md), [galería real](GALERIA_PRIMER_CHECADO.html). La aceptación del propietario, validación 18.7 y decisiones jurídicas/operativas de piloto siguen siendo puertas separadas. Esta jornada termina con la entrega local.

## Ampliación autorizada de 5.06 — Descansos (29-11-2026)
La autorización posterior amplió expresamente el motor a entrada, inicio/finalización de descanso y salida, incluyendo la migración aditiva 000019. Sustituye el límite anterior de entrada/salida y la prohibición inicial de nuevas migraciones únicamente para este incremento local.

Se implementaron tres estados persistidos por relación, múltiples descansos, estado independiente del punto, acciones autorizadas del servidor y reintentos del mismo comando. No hay cierres por fecha/horario/traslado ni cálculos de horas o nómina. Se conservan originales, recibos, incidencias y controles entre organizaciones.

El paquete pendiente pasa de 18 a **19 migraciones (61→80)**. Se repitieron las comprobaciones afectadas en SQLite y PostgreSQL 18.7 desechable, el ensayo de actualización, recuperación y restauración; hay capturas reales a 320/390 px. Los sellos anteriores no acreditan el código ampliado. [Informe y límites vigentes](AJUSTE_CHECADOR_DESCANSOS_506.md), [5.06](506_IMPLEMENTACION_MARCAJES.md), [plan de publicación revisado](../operacion/PUBLICACION_DEMO_CHECADOR.md).

La entrega sigue siendo local. Publicación DEMO, validación física, piloto y decisiones jurídicas mantienen puertas separadas; 5.07/5.08 no se implementaron. La revisión de Telegram fue local y sin envíos.

## Cierre de la primera publicación funcional DEMO — 29/11/2026
Publicado el paquete aprobado de 137 archivos, SHA 0f19259e386c0b4a9955e9b6404926fa4e98f8e4, marcador #0369A1 ⏱️ y esquema 80 tras 19 migraciones. 5.03–5.06, descansos y navegación móvil están habilitados sólo para Constructora Horizonte ficticia en acerca.efra.biz. Dos activaciones: 7,170171 s y 4,771 s de mantenimiento. Recorrido HTTPS real, aislamiento, revocación, continuidad de sesión y capturas responsive comprobados; revisión física de teléfono/QR/NFC pendiente. [Informe de publicación](PRIMERA_PUBLICACION_DEMO.md), [manual operativo](manual/README.md). Producción intacta, 5.07/5.08 no implementados, sin autorización inferida para un piloto real ni producción.

## Adelanto de 5.09 — horarios y descansos configurables (29/11/2026)
El propietario acepta la primera publicación funcional DEMO y solicita adelantar el **diseño de 5.09**, con 5.02 implementada como dependencia principal. La configuración de plantillas, días/horas por semana, turnos nocturnos, descanso fijo/flexible/sin programar, asignaciones por relación, excepciones y vigencias pertenece expresamente a **5.09**; no está disponible por el mero registro de descansos de 5.06.

[Propuesta técnica 5.09](509_PROPUESTA_TECNICA_HORARIOS_DESCANSOS.md): flujo sencillo Guardar y asignar, versionado interno automático, permisos, siete tablas propuestas, dos migraciones candidatas (contrato local 80→82), integración informativa y matriz H509-01–30 con organizaciones Glop/Talento ficticias. Estado de aquel diseño: listo para revisión. La autorización posterior de §13 y las precisiones del propietario habilitaron la implementación local descrita a continuación.

El adelanto no implementa ni altera 5.07/5.08. El tiempo previsto/registrado/estimado se distingue de los cálculos definitivos de 5.10; no hay nómina, descuentos, sanciones, computabilidad remunerada ni eventos automáticos. DEMO conserva lo publicado; no cambia su esquema ni su paquete. El [manual](manual/README.md) separa funciones disponibles de esta configuración futura. La aprobación de diseño o implementación local no autoriza publicación.


## Implementación local autorizada de 5.09 — 29/11/2026

Se implementan siete tablas y dos migraciones aditivas 000020/000021, contrato **80→82**, sólo ensayado en SQLite memoria y PostgreSQL 18.7 desechable privado. Plantillas semanales/nocturnas; fijo, flexible o sin descanso programado; Guardar y asignar, lotes de hasta 200, incorporación opcional, excepciones por tramos, versiones/vigencias y permisos expresos. Contexto por entrada aplicada y bolsa por relación/fecha operativa; una jornada abierta conserva contexto hasta salida real. Entrada anticipada conserva programación del mismo día; fuera del turno nocturno anterior no se atribuye por proximidad; incertidumbre conserva hechos sin prometer saldo.

El checador mantiene acciones prioritarias, dos botones horizontales y menú personal; añade resumen compacto con detalle progresivo. No se generan eventos ni se implementa 5.10, nómina, descuentos o sanciones. **5.09 está implementada localmente, no disponible todavía en DEMO.** No se han publicado código, migraciones ni flags; no hubo commits/push ni intervención comercial. Marcador local: **#7C3AED 🗓️**.

Ver [informe y matriz de evidencia](509_IMPLEMENTACION_HORARIOS_DESCANSOS.md), [manual ilustrado](manual/HORARIOS_509.md) y [guiones](manual/TUTORIALES_509.md). Siguiente puerta: revisión del propietario y autorización separada de preparación/publicación; no reutilizar el paquete ni sellos 61→80 para este código. Permanecen pendientes validación física y aceptación del piloto.

## Desarrollo agrupado local 5.07–5.08 — 29/11/2026

Autorización posterior: completar localmente geolocalización y terminales online, conservar 5.09 y diseñar offline/5.10 sin preparar publicación. **5.07 y 5.08 online implementadas localmente**, flags false. Dos migraciones aditivas 000022/000023, ocho tablas, esquema local 82→84, originales y contextos 5.09 conservados. SQLite memoria y PostgreSQL local 18.6 desechable; validación exacta 18.7 pendiente. Geografía discrepante conserva declaración pendiente, no ausencia ni cambio automático de estado. QR colectivo, PIN independiente y asistida comparten el motor de marcajes.

[Informe consolidado](AVANCE_LOCAL_507_508.md), [5.07](507_IMPLEMENTACION_GEOLOCALIZACION.md), [5.08](508_IMPLEMENTACION_TERMINALES.md), [manual ilustrado](manual/GEOLOCALIZACION_TERMINALES_507_508.md), [galería](GALERIA_LOCAL_507_508.html). Marcador local #0891B2 🧭. DEMO conserva esquema 80 y 5.03–5.06; 5.09 sigue local. Sin paquetes, manifiestos Git, ejecutores ni despliegues nuevos.

[Offline](AT_OFF_01_PROPUESTA_TECNICA.md) y [5.10](510_PROPUESTA_TECNICA_MOTOR_JORNADAS.md) **sólo diseñadas**, sin implementación ni autorización inferida. 24 horas offline no es política definitiva. Proximidad entre dos dispositivos, ensayo físico y resolución de incidencias permanecen pendientes. Nómina, sanciones, descuentos y clasificación remunerada fuera del alcance.

## Publicación agrupada DEMO completada — 29/11/2026

Actualiza estados históricos local/no publicado de 5.07/5.08/5.09. DEMO: 31dc175023d6ce4b535638fba525810ae59e524c, #0891B2 🧭, esquema 84 (80→84); sólo Horizonte ficticia. **Configurar horarios corresponde a 5.09.** Mantenimiento 6,642109 s, una activación. Laboratorio PG18.7 validado y retirado. Producción no intervenida. [Informe](PUBLICACION_DEMO_507_508_509.md), [manual](manual/README.md). Pendientes: 429 de salida kiosco, teardown de suite completa, pruebas físicas. Offline, proximidad móvil–terminal, resolución definitiva y 5.10/nómina fuera de alcance. Sin autorización para otra publicación.

## Cierre local de revisión UX — 29/11/2026
Mejoras locales de geocerca esquemática, confirmaciones, controles y aislamiento de límites de terminal; saneamiento del arnés de pruebas. Consultar MEJORAS_UX_507_508_509.md y AUDITORIA_SISTEMA_VISUAL_ACERCA.md. GALERIA_UX.html pasa a ser índice permanente. DEMO conserva 31dc175 / #0891B2 🧭 / esquema 84; marcador local #6D28D9 🎨. Sin publicación preparada, migraciones nuevas, persistencia de paletas, offline ni 5.10. Configuración de horarios continúa correspondiendo a 5.09.

## 5.10 local y preparación 5.11 — 29/11/2026

Autorización expresa del propietario: completar e implementar motor técnico de jornadas y preparar incidencias/conciliación/permisos. **5.10 implementada localmente**, apagada por defecto (`ATTENDANCE_JOURNEYS_ENABLED=false`). Cuatro tablas, migraciones aditivas 000024/000025, contrato local **84→86**. Episodios y días operativos, UTC/segundos, resultados sellados, idempotencia, evidencia histórica y acceso propio/expreso. No clasificación remunerada, descuentos, sanciones, nómina ni aceptación bilateral. Ver [implementación](510_IMPLEMENTACION_MOTOR_JORNADAS.md).

5.11 sigue **sólo diseñada**: [incidencias/ajustes](511_PROPUESTA_TECNICA_INCIDENCIAS_AJUSTES.md) y [permisos/compensación](PROPUESTA_PERMISOS_COMPENSACION_TIEMPO.md). Bolsa futura opcional por organización, historial exacto por patronal/relación, sin movimientos automáticos ni migraciones actuales; decisiones jurídicas/contractuales pendientes no retrasan 5.10.

Fundamentos visuales aceptados (D-060); conservar ocho paletas y galería, posponer persistencia/mode oscuro global/cartografía externa. Prueba IndexedDB sintética aislada autorizada como investigación; no offline operativo ni autorización de vigencia. Manual y guiones de consulta actualizados. DEMO permanece 31dc175 / esquema 84 / #0891B2 🧭, sin intervención. Marcador local #0F766E ⏳. No se prepara paquete, despliegue ni commit.

## 5.11 local y 5.11B posterior — 29/11/2026

[5.11 implementada localmente](511_IMPLEMENTACION_INCIDENCIAS_AJUSTES.md): cinco tablas, migraciones 000026/000027, **86→88**, `ATTENDANCE_INCIDENTS_ENABLED=false`. V1 intacto/reproducible; interpretación v2 con ajustes admitidos. Corrección de estado separada e idempotente, sin originales ficticios ni sobrescribir jornadas posteriores. Titular aclara/desacuerda; residente consulta/propone por centro; responsable no resuelve su propia relación. 5.12 pendiente.

**5.11B — Permisos y compensación**, provisional y sólo diseñado. Maestría: horario semanal especial mediante 5.09; permiso ocasional con recuperación en subincremento futuro. Sin bolsa, migraciones ni movimientos; diferencias técnicas no generan deudas/saldos.

DEMO conserva 31dc175 / esquema 84 / #0891B2 🧭; no intervenido. Local #7C3AED 📝 / esquema 88. Manual, tutoriales, galería y contrato offline actualizados. PostgreSQL 18.6 desechable; 18.7 pendiente. Sin paquete, commits, push, despliegues, instalaciones ni cambios persistentes. Vigencia offline pendiente; prompt único en informe 5.11.

## AT-OFF-01 operativo local y captura colectiva — 29/11/2026

Autorización posterior del propietario implementada localmente: terminal portable del residente; preparación independiente de 12 h (máximo 24 h de ensayo), IndexedDB cifrado, shell laboral acotado, cuatro hechos, sincronización y recuperación autenticada. Captura colectiva online reutiliza el motor 5.08; declaraciones offline originales se reciben sin alterar el estado y se admiten expresamente mediante 5.11. Corrección operativa separada.

Siete tablas y dos migraciones aditivas 000028/000029: **88→90** local. Flags `ATTENDANCE_OFFLINE_ENABLED` y `ATTENDANCE_COLLECTIVE_ENABLED` false. V1 y reproducción histórica v2 conservados; nueva interpretación `journey-offline-v3` para procedencia offline, sin aritmética laboral paralela. Marcador local **#0369A1 📶**.

Ver [informe, contrato y pruebas](AT_OFF_01_IMPLEMENTACION_OFFLINE.md), [manual](manual/OFFLINE_CUADRILLAS.md) y [tutoriales](manual/TUTORIALES_OFFLINE.md). GALERIA_UX.html distingue evidencia operativa local de prototipo sintético 5.10. DEMO sigue en su último estado documentado 31dc175 / esquema 84; no se consultó ni intervino remotamente. Sin paquete de publicación. Puertas siguientes: ensayo físico Android/iOS, PostgreSQL 18.7 exacto y política definitiva de custodia/retención. 5.11B, 5.12 y nómina siguen excluidos. Evaluaciones futuras registradas aparte, sin ejecutarlas.


## AT-OFF-02 / AT-NOT-01 — implementación local (29/11/2026)

Revisión por conjuntos humanos, fechas históricas en español, selección/efecto explícitos y recuperación al abrir/foco/reconexión: [AT-OFF-02](AT_OFF_02_MEJORAS_CONCILIACION_UX.md). Se conservan originales, revisión vigente y facultades independientes; reinicio offline sigue requiriendo revalidación online. Casos físicos preparados.

[AT-NOT-01](AT_NOT_01_WEB_PUSH.md): infraestructura existente reutilizada, preferencias/dispositivos, revocación/dedupe/revalidación, fallback y transporte **sólo simulado**. Una migración aditiva 000030, cuatro tablas, **90→91**, bandera WEB_PUSH_ENABLED=false. Sin biblioteca nueva/VAPID ni mensajes reales. Marcador local **#0D9488 🔔**. DEMO documentado permanece 84; no se intervino ni preparó publicación. Manual/guiones/galería actualizados. 5.12, confirmación bilateral, compensación y nómina no implementadas; [único prompt posterior de diseño](PROMPT_512_POSTERIOR.md).


## Aceptación local persistente y navegación — 29/11/2026
Incorporación desde cero autorizada exclusivamente en nuevas SQLite privadas. Esquema 91 sin nuevas migraciones; #2563EB 🧪. Punto interno explícito, sin herencia de facultades comerciales; menú Operación entre Agenda/Fidelización y funciones agrupadas por permisos/organización/banderas. Checado y aprobación asíncronos; guardas de formularios/operaciones/continuidad offline. Base del propietario con sólo administrador ficticio; recorrido de 16 pasos comprobado en instancia distinta. Ver [informe](ACEPTACION_LOCAL_EMPRESA_DESDE_CERO.md) y [manual](manual/ACEPTACION_DESDE_CERO.md). No se prepara publicación ni se intervienen bases habituales. 5.12/5.11B/5.15/nómina y Push real continúan excluidos.


## Consolidación UX y aceptación V02 — sólo copia aislada

Desktop First administrativo y Mobile First operativo quedan como principio permanente. Ver CONSOLIDACION_UX_ACEPTACION_V02.md y manual/ACEPTACION_DESDE_CERO_V02.md. Nueva instancia owner 8830 vacía; verificación 8831 separada, esquema existente 91 sin migraciones nuevas. No se incorpora al checkout original ni se prepara publicación. Se mantienen 5.12/5.11B y ciclo de vida de obras como pendientes; horarios corresponde a 5.09.

## Asistente de obras y propuesta CSV — 30/11/2026, sólo local

Implementado el recorrido guiado de siete pasos de **Preparar una obra** en la copia refinada, esquema 91 sin nuevas tablas/migraciones y marcador #4338CA 🧭. Reutiliza altas, centros, placas, ubicación y horarios; avance derivado del servidor, cursor local sin datos personales y permisos existentes. Owner 8830 sigue vacío; verificación separada 8831. Ver [informe](ASISTENTE_CONFIGURACION_GUIADA.md) y [manual V02](manual/ACEPTACION_DESDE_CERO_V02.md). No incorporado al original ni publicado.

**Backlog: importación de trabajadores CSV**, únicamente evaluada/diseñada: [propuesta](PROPUESTA_IMPORTACION_TRABAJADORES_CSV.md), con acceso futuro desde Empleados y el asistente. Incluye prevalidación, mapeo, configuración común, lotes, idempotencia, resultados y dos posibles tablas técnicas futuras; requiere autorización separada de implementación/migraciones. No crear cuentas, invitaciones, identidad verificada, contraseñas o PIN desde CSV. Prioridad: aceptar primero el recorrido guiado y luego implementar CSV antes de incorporaciones masivas. Los asistentes completos de empresa/trabajador/terminal quedan como ampliaciones posteriores, reutilizando esta composición. Horarios continúa en 5.09; 5.12/5.11B y nómina no se amplían.


## Adenda de perfiles e incorporación V02 — 30/11/2026
Sólo copia refinada local, #475569 🔑 / esquema 91. Listado y ficha de empresas ficticias, altas en modales, contexto de evaluación sin suscripción, navegación interna sin asistente vacío y cuatro perfiles de presentación con facultades existentes. Vigencia por último día en zona explícita; conserva permisos anteriores. 84 pruebas / 987 aserciones y capturas en cinco anchos; owner 8830 preservado y sin reiniciar. Ver [informe](PERFILES_INCORPORACION_V02.md). No se implementa 5.15 ni se prepara publicación; patrón administrativo registrado como criterio permanente.


## Convenciones administrativas y accesos por usuario — 30/11/2026
Implementación focalizada sólo en copia refinada: creación/habilitación ficticia conjunta, cabeceras/filas semánticas, paginación común y acceso por persona con revisión de efecto. #0369A1 📋, esquema 91, sin migraciones. 51 pruebas / 496 aserciones, 85 capturas en cinco anchos; 8830 actualizado preservando sus avances y sin reinicio. Ver [informe](CONVENCIONES_ACCESOS_V02.md) y [convenciones permanentes](CONVENCIONES_UX_ADMINISTRATIVA.md).
Vigencia indefinida ordinaria aceptada como criterio, pendiente de ampliar contrato NOT NULL y consumidores: [propuesta concreta](PROPUESTA_VIGENCIA_INDEFINIDA_ACCESOS.md). Ninguna fecha existente extendida. No implementación de 5.15, nuevas fases ni preparación de publicación; DEMO/producción no intervenidos.

## Perfiles persistentes y grupos — diseño conjunto, 30/11/2026

[Propuesta técnica](PROPUESTA_ARQUITECTURA_PERFILES_Y_GRUPOS.md): perfiles versionados, grupos opcionales sin anidamiento, proyección vinculada y resolución única, ámbitos y vigencia NULL. Once tablas y tres migraciones previstas 91→94, no creadas. Mockups navegables sólo documentales. No se cambia el motor, esquema 91 ni marcador #0369A1 📋; 8830 continúa su aceptación. La implementación y migraciones requieren aprobación conjunta mediante el único prompt de la propuesta; no incorporar ni publicar por inferencia.


## Perfiles persistentes implementados en laboratorio — 30/11/2026

La propuesta conjunta fue aprobada. Se implementaron once tablas y tres migraciones aditivas 000031–000033, contrato 91→94, exclusivamente en laboratorio. Usuarios / Perfiles / Grupos opcionales; designación inicial explícita, asignación y retirada masiva, resolución y procedencia, vigencia NULL, compatibilidad offline v1/v2. Marcador local #6D28D9 🛡️. [Informe y matriz P01–P60](IMPLEMENTACION_PERFILES_PERSISTENTES_Y_GRUPOS.md), [manual](manual/PERFILES_PERSISTENTES_Y_GRUPOS.md), [galería](GALERIA_PERFILES_PERSISTENTES_Y_GRUPOS.html). 8830 y sus datos continúan intactos; falta autorización de incorporación. No es una publicación ni habilitación de 5.15. Los apartados anteriores describen los estados históricos de diseño.


## Checkpoint experimental independiente — 30/11/2026

Consolidación autorizada exclusivamente en clonación y rama checkpoint/experimento-ia-20261130: fuente original, refinamiento y perfiles completos (94 migraciones). Sin incorporación a 8830, master ni entornos publicados. Consultar [contexto](../EXPERIMENTO_IA_CONTEXTO.md) para instalación y estado actual; entradas anteriores conservan su carácter histórico. Marcador local #4338CA 🧬.
