# Propuesta de arquitectura de perfiles y grupos de seguridad

> Estado posterior, 30/11/2026: propuesta aprobada e implementada sólo en laboratorio. [Resultados, límites y matriz](IMPLEMENTACION_PERFILES_PERSISTENTES_Y_GRUPOS.md). El contenido siguiente conserva la especificación aprobada y sus estados históricos; no se incorporó a 8830.

30/11/2026 · **Diseño para aprobación conjunta; no implementado.** Incluye precisiones posteriores de simplicidad y rendimiento. Copia refinada local, esquema operativo 91 y marcador #0369A1 📋 conservados. No se crearon migraciones ni se modificaron concesiones, servidores o bases. Integra y amplía [vigencia indefinida](PROPUESTA_VIGENCIA_INDEFINIDA_ACCESOS.md); el contrato provisional 91→92 aislado queda sustituido, para este alcance conjunto, por §5. No es un paquete de publicación.

## 1. Recomendación y límites

Adoptar **perfiles persistentes versionados**, asignaciones con ámbito y vigencia, grupos opcionales sin anidamiento y **proyección transaccional vinculada en `labor_authorities`**. Una única resolución detrás de `LaborControl` verifica la proyección y sus fuentes vigentes. No basta copiar facultades: cada autoridad derivada conserva enlace verificable a asignación, pertenencia, perfil y origen.

Flujo habitual para empresas pequeñas: «Asignar perfil → seleccionar personas → ámbito → Guardar», con revisión de efecto y sin crear un grupo. Grupo = equipo recurrente de personas que recibe asignaciones de perfil/ámbito; no es perfil, rol comercial ni organización.

Inspiración en administración centralizada, **sin implementar Active Directory, LDAP, SSO o compatibilidad con productos externos**. Sin paquete global de autorización, grupos anidados o denegaciones superpuestas. Excepciones individuales positivas, justificadas y auditadas. Para quitar un permiso heredado cambiar su fuente o retirar asignación; no introducir una excepción negativa ambigua.

## 2. Diagnóstico concreto

| Fuente inspeccionada | Comportamiento e implicación |
| --- | --- |
| `app/Attendance/AuthorityProfiles.php` | Cuatro presets; `grant` recorre facultades y llama a `LaborAuthorities`. No persiste perfil ni pertenencia. `covers` omite concesiones ya cubiertas. No permite propagación central. |
| `LaborAuthorities.php` | Una concesión por facultad/usuario/organización, ámbitos y padre opcional. Fecha finita obligatoria; beneficiario distinto del actor. Raíz mediante operador de incorporación; delegación mediante padre propio y `authority.delegate`. Revocación ajena limitada al concedente. |
| `LaborControl.php` | `authority/require` devuelve fila concreta; `live` recorre padres y fechas. `live` solo no comprueba cuenta/membresía del beneficiario. No conoce perfiles/grupos. |
| `AuthorityAccess.php`, `LaborAccessController.php` | Listado por persona, resumen por ámbito y revisión sellada/revalidada: preservables. Coincidir con un preset no acredita pertenencia. |
| `LaborPolicy.php`, `EmployeeAccessPolicy.php` | Vía adicional histórica: `labor_management_permissions` y `employee_access_managers`, con condiciones propias. Requiere adaptador explícito: ni ignorarla ni convertirla automáticamente en perfiles. |
| `LaborBinding.php` y migración 000016 | Aprobación guarda `authority_id` con FK; consumo comprueba esa autoridad. No cambiar IDs por perfiles ni sustituir fuente retirada por otra equivalente silenciosamente. |
| `Offline/OfflineAuthorization.php` | Paquete firmado contiene autoridades/ascendientes y fechas finitas. `load` valida evidencia histórica; `current`, permiso actual. NULL no funciona correctamente hoy. |
| `Schedules/ScheduleAccess.php`, `Journeys/JourneyAccess.php`, `Incidents/IncidentAccess.php` | Usan `LaborControl`; jornadas/resolución requieren alcance completo, no centro. Resolver propia relación sigue prohibido. |
| `LaborNavigation.php`, `LaborControl::navigation`, `LocalAcceptanceController`, `Notifications/WebPush/Subscriptions.php` | Consultan autoridades/live directamente; migrar a enumeración común, no contar proyecciones sin validar fuentes. |
| Migraciones 000015/000017 | NOT NULL y CHECK finito, padres/FK tenant, FK/triggers de centro. Ampliación debe preservarlos. |

Ámbito actual `employee_id` = **expediente**, no relación `employment_id`. Incorporar distinción explícita sin reinterpretar históricos. Inspección limitada a autorización/consumidores; no conexión PostgreSQL ni auditoría general. Rutas relativas a la copia refinada.

## 3. Alternativas

| Alternativa | Ventaja | Coste/riesgo | Recomendación |
| --- | --- | --- | --- |
| Dinámica, sin proyección | Cambio central visible al consultar, menos filas | Cambia retorno de `require`, FK de vinculación, padres y offline; igualmente necesita identidad estable de prueba | Viable después, no para primer corte |
| Proyección vinculada y verificada | Preserva IDs/FK, índices y consumidores; procedencia explícita | Atomicidad/coherencia obligatorias; huérfana nunca autoriza | **Elegida** |
| Copia de presets sin vínculo | Implementación breve | Sin propagación/retiro central, pérdida de procedencia | Rechazada |
| Biblioteca global sustitutiva | Generalización | Mezcla roles comerciales/personales y alcance transversal | Excluida |

Proyección = índice de candidatos con identidad estable, no segundo motor. `LaborAuthorization` sería el único evaluador; `LaborControl`, fachada compatible. El proyector no aplica políticas paralelas.

## 4. Semántica y catálogo

**Perfil = qué; asignación = perfil, destinatario, ámbito y vigencia; grupo = personas.** Asignación directa a usuario o asignación a grupo combinada sólo con sus propias pertenencias. El mismo Residente se asigna a Norte y Sur sin duplicar definición. No formar producto cartesiano de facultades de una asignación y scopes de otra.

Ejemplo: Ana tiene Residente en Norte y Consulta de obra (personalizado, sólo capacidades compatibles con centro) en Sur; no puede asistir captura en Sur. Consulta de obra directa en Norte permanece al retirar Residente. Mostrar fuentes y efecto neto.

- Cuatro perfiles iniciales: Responsable laboral, Residente de obra, Recursos Humanos y Consulta y auditoría. Adoptar los conjuntos exactos de `AuthorityProfiles::all()`; actualizar aplicación no añade poderes.
- Predefinidos Acerca: plantillas versionadas de sólo lectura en código; adopción explícita crea copia persistente del tenant. Actualizar catálogo ofrece comparación, nunca cambia todas las organizaciones automáticamente.
- Personalizados: clonar plantilla o seleccionar catálogo cerrado; nombre normalizado único por tenant; sin comodines, SQL ni capacidades arbitrarias por texto.
- Complementarios separados: Resolución de aclaraciones, Corrección de estado operativo, Recuperación offline y Delegación de facultades. Cada responsabilidad explícita con prerrequisitos de consulta revisados; no incluirlas por defecto en Responsable/Residente. No resolver/corregir propia relación.
- Gestión propuesta: `authority.profiles.manage`, `authority.memberships.manage`, `authority.access.view`, con nombres humanos. Permiten gestionar, **no conceder cualquier poder del perfil**. Distintas de `access.manage` (portal personal), sin añadirlas silenciosamente a perfiles ordinarios.

Las tres nuevas capacidades de administración de perfiles/grupos son organizacionales en el primer corte: no habilitan a un residente por centro a ver o editar miembros de toda la empresa. Poder gestionar definiciones no amplía los scopes de las capacidades que el actor puede otorgar; esa comprobación es independiente. Delegación operativa por obra conserva sus límites existentes.

Borrador no concede nada. Perfil incompatible con ámbito se rechaza entero: no ampliar scope ni descartar una facultad para hacerlo válido. No se requiere que un trabajador pertenezca a perfiles administrativos.

### Designación inicial explícita y autonomía de la empresa

La configuración inicial ofrece **Designar responsable de accesos de la empresa**. El actor es un operador raíz habilitado o un concedente empresarial que ya tenga todas las facultades y alcances necesarios; nunca se deduce este poder del rol comercial o de ser propietario de pantalla.

1. Elegir una cuenta personal activa, miembro de esa organización y distinta del concedente. Seleccionar el perfil predefinido Responsable laboral y el ámbito organizacional que realmente se autoriza.
2. Confirmar expresamente un complemento **Administración de accesos laborales**, que reúne las tres capacidades de gestión de perfiles/integrantes/consulta y `authority.delegate`. Se explica como «Podrá asignar y retirar perfiles y administrar integrantes dentro de las facultades, ámbitos y vigencias que se le conceden». No incluye resolver, corregir estado ni recuperar offline.
3. Revisar el límite real de concesión: sólo capacidades propias vigentes y delegables, scopes y fecha efectiva. La revisión enumera perfiles ordinarios que puede asignar completos y los que quedan fuera. Si un perfil no cabe, no concederlo parcialmente bajo el nombre del perfil completo.
4. Confirmar ambos perfiles/asignaciones en una única transacción idempotente con auditoría y procedencia. Indefinido es la opción habitual para una nueva designación raíz autorizada; un origen finito exige límite compatible. No convertir, completar ni renovar automáticamente las concesiones actuales del responsable existente.
5. El responsable designado realiza después las operaciones ordinarias de su empresa sin volver a pedir al administrador interno cada asignación, retirada, adopción de plantilla o alta de integrante. El formulario de asignación adopta la plantilla predefinida al usarla por primera vez dentro de la operación confirmada; no exige crear un perfil o publicar una versión antes.

El complemento administrativo es **explícito**, no un cambio silencioso del preset Responsable laboral. Tampoco equivale a habilitar a la persona como operador raíz: mantiene sus límites y dependencias. Si el responsable pierde una autoridad de origen, sus derivados siguen las reglas de revocación. Puede designarse otro administrador empresarial por una operación expresamente revisada dentro de esos límites; nunca autoampliarse. Se recomienda un segundo responsable independiente para continuidad y cambios que afecten al propio administrador. Recuperar una empresa sin concedente legítimo es excepcional y requiere comprobación separada, no bypass ni intervención interna en cada operación ordinaria.

### Operación habitual y complejidad progresiva

La vista inicial es **Usuarios → Asignar perfil**, con personas seleccionables, perfil predefinido, ámbito y vigencia. También permite **Retirar perfil** de varias personas: revisión de asignaciones concretas, pérdida neta y fuentes que permanecen. No exige grupo ni seleccionar facultades una por una. Los grupos son una herramienta opcional para equipos recurrentes.

Primer nivel: perfiles, integrantes, ámbitos, vigencias y resultado. Segundo nivel desplegable: facultades efectivas, excepciones, dependencias e historial. Versiones/IDs son internos. Una advertencia que cambia el efecto (por ejemplo, una excepción que mantiene un acceso) aparece en la revisión resumida aunque su detalle técnico siga plegado.

La retirada masiva directa actúa sobre asignaciones directas seleccionadas. Si el origen es un grupo, se explica el efecto de retirar esa pertenencia, que puede incluir varios perfiles; no se simula retirar sólo uno mediante una excepción negativa. Alternativas explícitas: conservar la pertenencia o revisar su retirada completa y nuevas asignaciones directas autorizadas. Cambiar el perfil del grupo para todos es otra operación con su propia revisión.

## 5. Modelo de datos y migraciones previstas

**Once tablas nuevas.** Entidades con `organization_id`, FK compuestas de tenant, UNIQUE `(organization_id,id)` y RESTRICT para evidencia. Archivar no elimina historia.

| Tabla propuesta | Campos/responsabilidad |
| --- | --- |
| `labor_security_profiles` | id, organization_id, name, normalized_name, template_key/revision, status, current_version_id, revision, created_by/at. Perfil estable; puntero de versión del mismo perfil/tenant. |
| `labor_security_profile_versions` | id, organization_id, profile_id, number, name_snapshot, description, allowed_scope_kinds, content_hash, created_by/at, activated_at, change_id. Contenido sellado, versión activada inmutable. |
| `labor_security_profile_capabilities` | organization_id, version_id, capability. UNIQUE versión/capacidad, catálogo cerrado. |
| `labor_security_groups` | id, organization_id, name, normalized_name, status, revision, created_by/at. Sin parent_group_id. |
| `labor_security_memberships` | id, organization_id, group_id, user_id, starts_at, expires_at nullable, revoked_at/by, created_by/at, change_id. Reingreso crea fila nueva. |
| `labor_profile_assignments` | id, organization_id, profile_id, user_id nullable, group_id nullable, scope_kind, employer_entity_id, center_id, employee_id, employment_id, starts_at, expires_at nullable, revoked_at/by, created_by/at, change_id. XOR usuario/grupo, un ámbito por fila; sigue versiones activas autorizadas. |
| `labor_authority_sources` | id, organization_id, authority_id UNIQUE, assignment_id, membership_id nullable, issued_profile_version_id, issued_change_id, generation, projection_key, root_operator_id nullable, origin_mode, provenance_hash. Puente inmutable por autoridad proyectada; usuario coincide con asignación/pertenencia. |
| `labor_authority_dependencies` | organization_id, source_id, origin_authority_id, kind capability/delegation. FK tenant; todos los orígenes necesarios, no JSON sin referencia. |
| `labor_access_changes` | id, organization_id, command_uuid, actor_user_id, action, payload_hash, expected_revision, before_hash, after_hash, reason, effects_json, committed_at. UNIQUE tenant/comando, recibo final inmutable en misma transacción. |
| `labor_authorization_decisions` | id, organization_id, operation_uuid, actor_user_id, resource_type/id, capability, scope_json, source_kind, authority_id nullable, decision_json, snapshot_hash, occurred_at. Prueba histórica inmutable de operaciones nuevas, sin secretos ni expediente completo. |
| `labor_authorization_state` | organization_id PK, revision, projection_revision, resolver_version, updated_at. Coherencia transaccional interna. |

Ampliar `labor_authorities`: expires_at nullable; `origin_kind` con default `individual_legacy`, nuevos tipos individual/profile_projection; `employment_id` nullable con FK tenant/empleado/patronal. Conservar IDs, padres, concedente, scopes y fechas. Proyección sin puente válido **no autoriza**; ausencia de fuente nunca equivale a excepción individual. Fuente y autoridad concuerdan en usuario, capacidad y ámbito mediante restricciones posibles y validación transaccional.

### Restricciones

- Intervalos UTC `[inicio, fin)`: CHECK expires_at null o mayor que starts_at; autoridad mayor que created_at. Primer corte versiones activadas inmediatamente, sin cron para publicación futura.
- Scope organización: IDs null; patronal: sólo patronal; obra: patronal+centro; expediente histórico: empleado y patronal opcional comprobada; relación: patronal+empleado+employment, sin centro. Contexto ausente no equivale a comodín.
- FK de relación prueba tenant/empleado/patronal. No restringir una concesión histórica de expediente a una relación elegida por inferencia.
- Reglas actuales: políticas organizacionales no delegables por centro; jornadas/resolución no centro; Residente requiere obra/patronal. Catálogo declara scopes admitidos por capacidad y servidor los exige.
- Índices tenant/perfil/versión, grupo/usuario, sujeto/perfil, autoridad/fuente, dependencia/origen y fechas. Unicidad de vínculo activo con scope normalizado no nullable, evitando duplicados por semántica NULL de UNIQUE. No limitar por índice a una sola fuente por usuario/capacidad.
- Varias fuentes independientes de la misma capacidad son legítimas. Deduplicar vista efectiva, **no procedencia**. Una sola proyección por fuente/comando: UNIQUE tenant/projection_key, hash canónico de asignación, pertenencia (o directa), capacidad y generación de activación. No reutilizar clave de una generación revocada. Reingresos y reintroducción de capacidad generan IDs nuevos.

| Migración futura | Contenido | Prueba |
| --- | --- | --- |
| 000031 | Autoridades: nulabilidad, origen, relación e índices/FK preservando 000015/000017 | IDs, fechas, padres, triggers y referencias iguales; sólo clasificación legacy |
| 000032 | Seis tablas perfiles/versiones/capacidades/grupos/pertenencias/asignaciones | Vacías; constraints tenant, XOR y scopes |
| 000033 | Cinco tablas fuentes/dependencias/cambios/decisiones/estado | Coherencia, evidencia, idempotencia |

**91→94 previsto**, sujeto a revalidar numeración. No reutilizar sellos/paquetes anteriores ni crear estos archivos ahora. SQLite puede requerir reconstrucción preservando referencias entrantes, secuencias y triggers; PostgreSQL ensayar DDL/locks en 18.7 desechable. No alterar migraciones históricas. Down rechaza destrucción de evidencia; recuperación con código compatible, sin rollback automático.

### Relaciones principales

```mermaid
flowchart LR
 P[Perfil y versión activa] --> A[Asignación: ámbito y vigencia]
 A --> D[Usuario directo]
 A --> G[Grupo]
 G --> M[Pertenencia vigente]
 D --> S[Fuente persistente]
 M --> S
 S --> L[Proyección en labor_authorities]
 O[Autoridades de origen] --> S
 L --> R[Resolución única]
 I[Concesiones individuales] --> R
 H[Adaptador legacy] --> R
 R --> E[Operación y prueba histórica]
```

Las reglas de scope de una versión también forman parte del impacto: si cambian, deben revalidarse todas las asignaciones antes de activar, aunque no cambie el nombre de una capacidad. No archivar/reabrir para resucitar fuentes revocadas; una reincorporación exige nueva asignación autorizada.

## 6. Resolución única y vigencias

Entrada: **actor, organización, capacidad y contexto completo del recurso**. Cada ruta candidata se valida íntegramente; basta una ruta válida que cubra la operación. No combinar capacidad, ámbito y fechas de distintas rutas.

Para fuente proyectada:

1. Banderas/tenant, organización/cuenta activas y titular habilitado, membresía organizacional explícita vigente; sin bypass interno/comercial.
2. Autoridad no revocada, fecha propia vigente y padre válido.
3. Fuente íntegra, asignación vigente, perfil activo, capacidad en versión activa y scope que cubre recurso según reglas del dominio.
4. Para grupo: grupo activo y esa pertenencia vigente, del mismo usuario/grupo. Otra pertenencia no salva esta fuente retirada.
5. Todos los orígenes necesarios vigentes, cubriendo el mismo ámbito, sin ciclos. `parent_id` histórico continúa siendo dependencia real. No sustituir dependencia revocada por otra equivalente.
6. Revisión de proyección coherente; huérfano/incoherencia deniega ruta y registra diagnóstico. No autorizar por mera existencia de fila.

`LaborControl::authority/require` conserva retorno de autoridad estable; DTO interno adjunto aporta prueba/fin efectivo. `live` evalúa esa fuente concreta, beneficiario y cadena, no busca cualquier acceso alternativo. `own` y derechos personales siguen siendo políticas distintas de perfiles administrativos.

**Fin efectivo = mínimo de límites finitos de la ruta; inicio = máximo de inicios.** NULL = sin fin propio, no ahora ni fecha lejana. Si ningún origen tiene límite: «Hasta que sea revocado». Origen finito impide derivación indefinida o posterior; pedir fecha compatible. No fecha global de usuario que mezcle fuentes.

Operador raíz acredita el acto de concesión mientras está habilitado; su vencimiento posterior no revoca automáticamente concesiones raíz independientes, preservando modelo actual. No inventar una dependencia temporal histórica. Una delegación sí queda limitada por sus orígenes. Nuevas proyecciones delegadas registran capacidad propia y poder de delegación, ambos revalidados; delegaciones históricas conservan exactamente su parent_id, sin añadir retrospectivamente otra caducidad.

Cuenta/membresía suspendida bloquea ahora y conserva historia. Si existen concesiones históricas efectivas sin membresía explícita, detectarlo antes de activar: no crear membresía ni retirar permisos silenciosamente. Bloquear activación hasta resolver expresamente la diferencia.

## 7. Concesión, edición y revocación

### Poder de administrar frente a poder de otorgar

Editar perfil o integrantes no autoriza sus facultades. Por cada derecho nuevo/destinatario: operador raíz vigente distinto del beneficiario, o gestor con permiso administrativo pertinente, capacidad propia delegable y `authority.delegate`, ambos suficientes en ámbito/plazo. Fuentes derivadas ligadas a esas pruebas. Permiso Norte nunca concede Sur.

Impedir autoampliación indirecta: editar perfil propio, agregarse a grupo o extender ámbito/plazo que mejore derechos del actor requiere otro concedente autorizado. No atribuir al «sistema» para evadir CHECK usuario≠concedente.

Añadir integrante revisa todas las asignaciones activas del grupo; no basta gestionar miembros. Nueva asignación a grupo revalida todos sus miembros actuales; integrantes futuros necesitan autorización al añadirse. No autorizar hoy capacidades indefinidas que se inventen mañana.

### Edición central

1. Modal con nombres humanos; candidato y revisión sin activar derechos. GET no modifica.
2. Impacto: usuarios únicos y rutas, capacidades añadidas/retiradas, ámbitos, límites, excepciones, fuentes alternativas y dependencias. Diferenciar retirada de fuente de pérdida efectiva.
3. Autorizar editor en todos los ámbitos afectados. Conflicto bloquea todo; no activación parcial oculta. Ofrecer cambio menor o clonar perfil tras autorización.
4. Revisión sellada actor/tenant/hash/revisión de seguridad, caducidad corta. Confirmación revalida permisos, orígenes, integrantes y versión. Concurrencia devuelve conflicto sin cambios parciales.
5. Transacción: conservar autoridades para capacidades sin cambio; insertar fuentes/autoridades añadidas; revocar proyecciones retiradas; activar versión, recibo/auditoría y revisión juntos. Propagación automática.

Capacidad sin cambio conserva authority_id/dependencias originales al pasar de v1 a v2; issued_profile_version_id indica nacimiento, y cada decisión posterior registra versión activa comprobada. Quitar y reañadir crea nuevo ID: nunca resucita hijos ni aprobaciones antiguas.

### Retirada y cambios de ámbito/plazo

Retirar pertenencia invalida sus fuentes; retirar asignación sólo esa asignación; archivar perfil/grupo exige impacto. Reemplazar ámbito/plazo mediante nueva asignación auditada y retiro de anterior, no UPDATE que reescribe contexto histórico. Reducción puede invalidar hijos; ampliación exige nueva autoridad y no extiende hijos automáticamente.

Política central nueva **sólo para fuentes de perfil**: gestor con `authority.memberships.manage` y poderes de administración/delegación suficientes en todos los scopes afectados, u operador raíz habilitado, puede retirar asignaciones aunque no haya emitido cada fila derivada. Cambio deliberado a aprobar con esta arquitectura; no bypass accidental de `LaborAuthorities::revoke`. Individuales históricas conservan política actual concedente/autorrevocación. Retirar pertenencia propia puede permitirse sin autoasignación; no eliminar derechos ajenos por inferencia.

Excepciones muestran origen, motivo y fecha. Si cubren capacidad tras retirar grupo, informar. Transitividad sigue dependencias concretas; no revocar cuenta, portal, rol comercial ni todas las facultades de la persona.

## 8. Concurrencia, proyección y rendimiento

### Separar gestión y checado

**El checado personal ordinario no toma locks ni actualiza `labor_authorization_state`.** Usa identidad/credencial personal y conserva serialización por titular/relación/comando. No se introduce mutex global del tenant, lock de organización, contador de seguridad escrito por cada checado ni consulta de perfiles administrativos para permitir marcar.

La fila de estado/revisión serializa sólo **escritores de gestión de accesos** en el primer corte. No es barrera que deban adquirir los marcajes ni operaciones independientes. Las comprobaciones de coherencia leen una instantánea consistente o revisiones por fuente; no convierten una lectura del epoch en FOR UPDATE. Bloquear el escritor de perfiles no debe detener a los trabajadores ajenos a esas fuentes.

| Operación | Bloqueo propuesto | Conflicto legítimo |
| --- | --- | --- |
| Checado personal con placa estática | Los existentes de credencial/titular, relación, comando/stream y recursos necesarios; ninguno nuevo por perfiles | Revocación de su propia credencial, transición de su relación o recurso realmente compartido |
| Terminal, asistencia o QR que depende del operador | Lectura protegida de las fuentes concretas del operador y recursos de terminal; no mutex del tenant | Edición/revocación de una fuente utilizada por esa operación |
| Edición/asignación/retiro de perfiles | Estado administrativo del tenant + filas que efectivamente modifica | Otra mutación administrativa; consumidores de esas fuentes |
| Consulta de listado/menú | Lectura sin locks de escritura; no concede autoridad a la operación posterior | Revalidación al ejecutar |

En PostgreSQL, los consumidores pueden usar **FOR SHARE** en las filas concretas de autorización que sólo verifican: varios consumidores son compatibles, mientras que una revocación/actualización incompatible espera o precede a la comprobación. **FOR KEY SHARE no basta** para impedir un cambio de `revoked_at`, porque no bloquea actualizaciones que no cambian clave. Base técnica: [PostgreSQL 18, bloqueos de fila, tabla 13.3](https://www.postgresql.org/docs/18/explicit-locking.html#LOCKING-ROWS). Esto es diseño; todavía no se cambió la implementación de locks.

El resolver debe expresar intención de lectura protegida/escritura; no reutilizar indiscriminadamente `LaborControl::require` que hoy termina tomando FOR UPDATE. Obtener la ruta de fuentes, bloquear las filas en un orden estable y revalidar dentro de la transacción del resultado; si cambia la ruta, reintento acotado, no adoptar otra fuente a escondidas. No bloquear perfiles o autoridades que no participan. Las lecturas de cuenta/membresía para validar deben ser compartidas cuando no se modifican, sin lock exclusivo masivo de todos los beneficiarios. Sus escritores externos se coordinan por conflicto sobre esas mismas filas; no depender sólo del epoch laboral.

Adoptar orden documentado para todos los escritores/consumidores afectados: estado administrativo sólo para gestión, luego recursos de autorización según tipo e ID, y recursos de negocio según el orden validado por sus recorridos. Inventariar y corregir inversiones en laboratorio; no prometer ausencia de deadlocks sólo por ordenar una tabla. Revocar y consumir la misma fuente tienen orden transaccional: una operación ya confirmada antes de revocar permanece histórica; la operación posterior rechaza esa fuente. Mantener UUID/hash/recibo, reintentos y evidencia de resultados desconocidos.

### Riesgo previo encontrado: geolocalización y recursos compartidos

Inspección concreta: `LaborBinding::authenticate` evita locks tenant-wide y serializa por titular. `LaborAttendance::execute` bloquea relación/stream y también centro, punto, placa/asignación. **`LaborGeolocation::evaluate` toma FOR UPDATE sobre `organizations` cuando geolocalización está habilitada, incluso antes de comprobar modo off.** Ya existe riesgo de serialización global ajeno a los nuevos perfiles.

Además, las FK de nuevas filas administrativas pueden proteger la organización referenciada y entrar en conflicto con ese FOR UPDATE. No basta afirmar que el servicio de perfiles no escribe `organizations`. La medición debe incluir locks implícitos de FK y esperas indirectas, no sólo SQL explícito.

Antes de aceptar la implementación en laboratorio, revisar esa interacción puntual. Candidato: lectura compartida de la organización/configuración geográfica o protección de la versión geográfica concreta, conservando conflicto con cambios de política/tenant y evidencia consistente. No eliminar la guarda ni cambiar geocercas por rendimiento. Comparar escritores de política, estados de organización y FKs para escoger el mínimo lock suficiente. Si hace falta ampliar otro contrato, documentar y detener esa parte; no trasladar un cuello conocido a aceptación bajo una promesa de concurrencia. Centro/punto/placa/terminal compartidos se miden como contención previa separada; no refactor global en esta fase.

### Criterios y pruebas concurrentes

Preparar en PostgreSQL 18.7 desechable clientes independientes con barreras explícitas, sin depender de sleeps como prueba de orden. Una transacción mantiene abierta la modificación/revocación de perfiles, mientras otras realizan checados reales de relaciones independientes. **Deben poder confirmar antes de liberar la transacción administrativa si no dependen de sus fuentes**, también con geolocalización habilitada. Repetir con fuente dependiente: espera acotada/orden correcto, nunca permiso revocado después del commit. Probar misma relación aparte, donde serializar es correcto.

Ejecutar 1/10/50 clientes, obras iguales/distintas, otro tenant, geolocalización habilitada/deshabilitada y terminales. Registrar tiempos de comienzo/commit, `pg_locks`, `pg_blocking_pids`, wait_event, SQL normalizado, p50/p95/p99, throughput, reintentos y errores. PostgreSQL acredita concurrencia de filas; SQLite acredita funcionalidad y busy/reintentos, **no** escalabilidad multiwriter. No se ejecutaron todavía: el motor propuesto no existe. Casos P49–P60 y [registro de evaluación](../operacion/PENDIENTES_ESCALABILIDAD_Y_RECUPERACION.md).

### Límites iniciales y cachés

Propagación síncrona atómica: **200 personas y 10.000 fuentes afectadas por cambio**, límites de seguridad propuestos, no capacidad medida ni promesa de latencia. Contar antes de activar; exceso rechaza con explicación, no truncar/partir silenciosamente. Revisión de límite y presupuestos de tiempo/locks exige medición. Construir el plan fuera de la sección crítica y revalidarlo al confirmar; no mantener locks mientras el usuario revisa.

Índices por usuario/capacidad/scopes, carga agrupada de fuentes/ancestros y sin query por celda. Sin caché compartida de positivos inicialmente; memoización de lectura por petición/revisión, escrituras revalidan. Caché futura debe incluir tenant/actor/contexto/revisión/resolver, plazo anterior al próximo vencimiento y no autorizar con epoch obsoleto. Diagnóstico sólo lectura; reparación explícita y auditada, nunca recrear fuentes en GET. Propagación por generaciones para superar límites queda futura, con activación atómica; no cola que deje permisos retirados vivos.

## 9. Consumidores e historia

| Área | Integración y límites |
| --- | --- |
| LaborControl/Authorities/AuthorityAccess | Fachada/evaluador único, validación de ámbitos y auditoría reutilizadas. AuthorityProfiles pasa de copiador a catálogo. Nuevo servicio persiste asignaciones/fuentes. UI no decide permisos. |
| LaborPolicy / EmployeeAccessPolicy | Adaptador `legacy_management` conserva condiciones/capacidades originales; una sola entrada lo evalúa, sin OR externo tras denegación. Separar predicados básicos para evitar recursión canManage→authority→legacy→canManage. Legacy no se vuelve delegable ni adquiere ID authority automáticamente. |
| Relación frente a expediente | Añadir contexto employment a consumidores con ese recurso. Fuente de relación no sirve si la consulta lo omite. Listados filtran cada recurso; concesiones históricas de expediente siguen más amplias y visibles como tales. |
| Vinculación | FK/ID conservados; consumo verifica esa fuente, cuenta, pertenencia y alcance. Otra fuente equivalente no rehabilita aprobación basada en fuente retirada. Credencial ya emitida conserva ciclo independiente. |
| Marcajes/portal | No exigir perfil al trabajador; identidad y credencial personal separadas. Asistido/terminal sí revalida operador. Eventos, comprobantes y estado no se reescriben. |
| Geo/centros | Reutilizar reglas; perfil de obra no cambia política organizacional ni otra obra. |
| Horarios/jornadas/incidencias | Alcance completo; relación explícita; no resolver propia relación aunque varios perfiles lo permitan. Sin nuevo cálculo laboral. |
| Terminal/PIN | Revalidación operativa y plazos/dueño/revocación propios. Grupo no es credencial. |
| Offline | Conservar bytes/digest/firma v1. Preparaciones nuevas con perfiles: protocolo v2 con procedencia; receptor versionado v1/v2. Paquete sigue finito: 12 h habitual, máximo actual 24 h, limitado por todos los fines finitos. Nunca NULL en fecha del paquete. |
| Desconexión | Imposible imponer inmediatamente una revocación remota desconectado: sólo declaraciones provisionales. Al reconectar verificar fuentes concretas y permisos actuales. Fuente retirada no se sustituye por equivalente; conservar evidencia y enviar a recuperación/revisión autorizada, sin descartar ni incorporar automáticamente. |
| Menús/avisos | Enumeración común; menú nunca autoriza endpoint. Revisar consumidores sin activar Push/Telegram/envíos. |

Decisiones inmutables acompañan mutaciones nuevas y preparación/consumo con necesidad de prueba, en misma transacción/UUID. No insertar recibo de auditoría de negocio por cada GET. Si un histórico no tenía snapshot mostrar «concesión histórica; detalle de perfil no disponible entonces», sin inventarlo.

Historia responde qué autoridad se usó entonces; resolver, qué puede hacerse ahora. Cambios posteriores no alteran autoría ni invalidan retroactivamente confirmaciones. No reconstruir autorización pasada usando perfil actual.

## 10. Transición y recuperación

1. Inventario no modificador de concesiones, padres, IDs referenciados, plazos, membresías, vías legacy y offline pendiente. Las cifras 35/66 previas son históricas, nunca objetivo de restauración.
2. Ensayar migraciones desechables; existentes quedan `individual_legacy` sin asignación. Tablas nuevas vacías. Instalar lector compatible antes de emitir fuentes/null.
3. Resolver en sombra: comparar derechos concretos antes/después por usuario/recurso/capacidad, fechas y denegaciones. Diferencias de membresía/contexto requieren resolución expresa; no ampliar ni reducir silenciosamente.
4. Proponer agrupaciones, no aplicarlas. Comparar conjuntos, ámbitos, fechas y orígenes; semejanza/nombre/cantidad no acreditan pertenencia. Excepciones quedan visibles.
5. Conversión expresamente confirmada: fuentes nuevas no superan vigencia/alcance anterior; revocar operatividad de fuentes seleccionadas con auditoría, sin borrar. Conversión de fecha finita no se vuelve indefinida aunque sea opción habitual de nuevas altas.
6. Límites/orígenes distintos: conservar excepciones o revisión explícita de opción más restrictiva, no fecha común posterior. Con hijos, vinculaciones pendientes o paquetes vigentes dependientes, primer corte **bloquea conversión**: conservar originales, no reparentar ni invalidar en silencio. Ampliar conversión de dependencias requiere otro diseño autorizado.
7. Comparar tuplas capacidad/recurso/inicio/fin/origen, incluidas extraordinarias. No completar perfiles parciales automáticamente.

Recuperación antes de activar: código compatible con esquema 94/null/fuentes, capaz de deshabilitar gestión manteniendo resolución de lo ya emitido. Código actual sin lector no es rollback válido: ignoraría fuentes o manejaría mal null. Ante fallo cerrar gestión y denegar rutas no verificables, preservando accesos independientes. No borrar proyecciones, migrate:rollback, restaurar base automáticamente o conceder por ausencia de fuente. Volver a individuales necesita otro plan/comparación autorizados.

## 11. Interfaces y mockups navegables

[**Flujo habitual sin grupos: designar, asignar y retirar perfiles**](ux/perfiles-grupos-20261130/simplicidad/index.html). [Prototipo de detalle y grupos opcionales](ux/perfiles-grupos-20261130/index.html). HTML local con datos ficticios, sin API, persistencia ni conexión con 8830. Botones sólo simulan. Etiquetado **Diseño propuesto**, no implementación disponible.

- **Perfiles y grupos:** pestañas, listado, filtro y CTA superior derecho. Perfil: facultades humanas, integrantes/scopes, edición modal → impacto → confirmación. Grupo opcional: personas y asignaciones; añadir integrante revisa todos los poderes derivados.
- **Usuarios:** una fila por persona; perfiles, ámbitos, plazos; ficha con fuentes/excepciones progresivas. Asignación directa a varias personas sin grupo. Retiro explica pérdida de fuente frente a pérdida efectiva. Indefinido predeterminado, fecha opcional, instante avanzado; origen finito impide confirmar indefinido.

Versión interna, historial «Cambio aplicado desde…», sin publicaciones/IDs/claves técnicas manuales. Revisión central puede retirar una fuente a cuatro personas y producir pérdida efectiva sólo en tres si una conserva excepción.

Recorridos: crear/editar perfil, asignación directa, añadir a grupo, retiro conservando excepción, conflicto de origen finito, revisión obsoleta y transición sin ampliación. Simulación en memoria, con modales, toast, errores persistentes. Teclado, Escape/retorno de foco, controles 44 px; tabla con scroll local si necesario, sin desbordar página. Revisión humana con lector de pantalla queda pendiente; no certificación automática.

## 12. Matriz de aceptación futura

**Pruebas futuras del backend, no ejecutadas en el diseño.** SQLite y PostgreSQL 18.7 desechables; Horizonte y Aurora ficticias, dos patronales, Norte/Sur, dos relaciones por persona y fuentes solapadas.

| ID | Caso | Resultado |
| --- | --- | --- |
| P01 | Cuatro plantillas | Conjuntos exactos sin extraordinarias nuevas |
| P02 | Personalizado | Catálogo cerrado, versión/hash auditados |
| P03 | Directa a varias personas | Persistencia, revisión y atomicidad |
| P04 | Grupo con dos perfiles | Herencia por asignación, sin anidamiento |
| P05 | Dos fuentes misma facultad | Dos procedencias, una capacidad efectiva |
| P06 | Residente Norte + Consulta de obra Sur | Asistencia Sur denegada |
| P07 | IDs cruzados tenant | FK/servidor deniegan |
| P08 | Relación frente a expediente | Alcance exacto; contexto omitido no amplía |
| P09 | Scope incompatible | Rechazo entero, no omitir capacidades |
| P10 | Administrar sin delegar | Gestión no concede cualquier permiso |
| P11 | Autoampliación indirecta | Requiere otro concedente |
| P12 | Nuevo integrante | Revisión de todas las asignaciones |
| P13 | Añadir capacidad central | Propagación atómica |
| P14 | Retirar capacidad | Sólo fuentes/dependientes pertinentes |
| P15 | Capacidad sin cambio | authority_id conservado |
| P16 | Retirar y reañadir | Nuevo ID, no resucitar hijos |
| P17 | Retiro con excepción | Excepción efectiva conservada |
| P18 | Perfil/grupo con delegados | Impacto/transitividad completos |
| P19 | Cambio scope/plazo | Historia y origen preservados |
| P20 | Indefinido raíz legítima | NULL real, guardas actuales |
| P21 | Padre finito/hijo indefinido | Rechazo, sin fecha inventada |
| P22 | Cadena mixta | Fin mínimo e inicio máximo |
| P23 | Cuenta/membresía suspendida | Denegado, sin caché favorable |
| P24 | Ciclo/huérfano | Denegación diagnosticada |
| P25 | Edición concurrente | Una aplica, otra conflicto |
| P26 | Reintento/UUID distinto payload | Resultado idéntico / rechazo |
| P27 | Revocación vs escritura | Orden transaccional comprobado |
| P28 | Fallo de proyección | Cero activación parcial |
| P29 | Proyección obsoleta/ausente | No fallback a individual |
| P30 | Caducidad sin evento | Fecha verificada, no caché obsoleta |
| P31 | Adaptador legacy | Equivalencia, sin recursión/delegabilidad nueva |
| P32 | Vinculación con fuente retirada | No sustituir por equivalente |
| P33 | Credencial/logout | Independiente del perfil administrativo |
| P34 | Marcaje/múltiples descansos | Originales e idempotencia iguales |
| P35 | Geo/horarios/jornadas/incidencias | Scopes y separación preservados |
| P36 | Resolver propia relación | Denegado con cualquier perfil |
| P37 | Terminal/PIN/invitación | Plazos propios conservados |
| P38 | Offline v1 firmado | Bytes y firma conservados |
| P39 | Offline v2, autoridad indefinida | Paquete finito y procedencia |
| P40 | Revocar desconectado | Evidencia conservada, recuperación/revisión |
| P41 | 91→94 | IDs/filas/hashes/FK/triggers/secuencias preservados |
| P42 | Conversión por semejanza | Sugerencia, nunca asignación automática |
| P43 | Conversión con plazos/hijos | Sin ampliar; bloquear dependencias |
| P44 | Recuperación compatible | Lee null/fuentes sin restaurar base |
| P45 | Historia después de edición | Snapshot original distinguible |
| P46 | 200 personas/10.000 fuentes | Medir queries/p95/locks, sin truncar |
| P47 | Cinco anchos/teclado | CTA, filtros, modales, foco utilizables |
| P48 | GET/CSRF/Origin/sello alterado | GET sin escrituras; actor/tenant/confirmación obligatorios |
| P49 | Designación inicial explícita | Responsable + complemento administrativo revisados; sin autoampliación ni extraordinarias implícitas |
| P50 | Empresa pequeña sin grupos | Asignar predefinidos y retirar perfiles completos a varios usuarios sin facultades manuales ni intervención interna ordinaria |
| P51 | Concedente empresarial limitado | Sólo perfiles completos compatibles; origen finito acota derivados; no completar derechos faltantes |
| P52 | Retiro masivo mixto | Fuentes independientes conservadas; distinguir pertenencia a grupo de asignación directa; todo o nada |
| P53 | Perfil bloqueado + checados personales | Relaciones independientes confirman antes de liberar gestión; cero mutex de tenant en marcajes |
| P54 | Revocación ajena + geolocalización activa | Sin bloqueo global indirecto por organización/FK; evidencia geográfica coherente |
| P55 | Fuente de terminal revocada | Operación dependiente ordenada antes/después del commit; ajenas continúan |
| P56 | Varios checados sobre misma relación | Serialización necesaria, una transición válida, idempotencia e incidencia preservadas |
| P57 | 1/10/50 clientes y dos tenants | Medir throughput/p95/p99/locks; tenant ajeno sin barrera global |
| P58 | Política geográfica concurrente | Sin mezcla de versiones ni pérdida de guardas al revisar locks |
| P59 | Recursos compartidos y reintento | Separar contención previa de nueva; detectar deadlocks y recuperar mismo comando |
| P60 | Límites 200/10.000 y exceso | Conteo exacto, rechazo previo sin parcialidad; no afirmar capacidad sin medir |

Regresiones focalizadas: AccessAdministrationV02, AuthorityProfilesV02, LaborPrivacy503, LaborNavigationCompatibility y suites afectadas de vinculación, terminales, offline, horarios, jornadas, incidencias e identidad. No auditoría general ni presentar la matriz como pruebas ya superadas.

## 13. Esfuerzo y reutilización posterior

| Tramo | Esfuerzo relativo (1 pequeño, 5 muy alto) | Dependencia |
| --- | --- | --- |
| Esquema/preservación | 4 | Contrato aprobado |
| Resolver/legacy/proyección | 5 | Esquema y equivalencia |
| Propagación/concurrencia | 5 | Procedencia validada |
| Vistas e impacto UX | 3 | Servicios de comandos |
| Transición/offline/recuperación | 5 | Resolución integral |
| Regresiones/rendimiento/manual | 4 | Todos |

Complejidad alta, orientativamente 2–3 veces el ajuste de accesos V02, sin compromiso de calendario. Probar por tramos; aceptar juntos lector, fuentes, null y consumidores, sin activar motores parciales contradictorios.

Reutilizables después: perfiles versionados, pertenencias, scopes tipados, revisión de cambios y pruebas de autorización. Mantener namespace laboral ahora. Otros módulos requerirán sus políticas y autorización transversal: no reutilizar perfil laboral para Billing, descuentos o roles internos ni introducir tabla universal de roles hoy.

## 14. Decisiones conjuntas y evidencia del diseño

La aprobación conjunta comprende: proyección vinculada/resolución única; once tablas/tres migraciones previstas; grupos opcionales sin anidamiento; scopes de relación explícitos; NULL sin renovación histórica; adopción explícita de plantillas; administración central de fuentes derivadas separada del poder de otorgar; snapshots nuevos; offline v2 compatible; conversión autorizada bloqueada si hay dependientes; recuperación con lector compatible. **No aplicado al motor actual.**

Esta entrega valida fuentes, consistencia documental, navegación del prototipo y hashes del código. [Evidencia de diseño](ux/perfiles-grupos-20261130/validacion.json). Comprobados 1.522 archivos operativos sin cambios, 50 capturas de diez estados en cinco anchos y ocho comprobaciones del prototipo. La galería conserva los históricos y distingue estas pantallas como Prototipo. No se ejecutó P01–P60 ni migraciones/suite de aplicación porque sólo se diseñó. No se observó ni intervino la sesión del propietario. La adenda de simplicidad amplía la matriz a 60 casos previstos y añade designación, asignación/retirada masiva y concurrencia; sus capturas y comprobaciones están en [validación de la adenda](ux/perfiles-grupos-20261130/simplicidad/validacion.json).

## 15. Único prompt posterior de implementación local

> ACERCA — Implementación local conjunta de perfiles persistentes, grupos y vigencias indefinidas
>
> Apruebo `docs/asistencia/PROPUESTA_ARQUITECTURA_PERFILES_Y_GRUPOS.md`, incluidas las decisiones de §14. Autorizo implementar exclusivamente en un laboratorio desechable derivado de la copia refinada, preservando 8830 y sus fuentes compartidas hasta autorización posterior de incorporación.
>
> Implementa las once tablas, las tres migraciones previstas 000031–000033 y 91→94, revalidando numeración si hubo cambios. No modifiques migraciones históricas. Ejecútalas sólo en SQLite y PostgreSQL 18.7 desechables de identidad/aislamiento comprobados. No migrar aceptación persistente 8830/8831 ni ninguna base habitual.
>
> Conserva LaborControl como fachada única, LaborAuthorities y guardas; integra legacy explícito, proyección vinculada, grupos sin anidamiento, scopes relación/expediente, NULL real y procedencia histórica. No otorgues por semejanza, rol comercial ni capacidad de editar. Conserva plazos de credenciales, invitaciones, terminales y offline, originales y revocación transitiva. Compatibilidad offline v1/v2 sin envíos reales. No introducir mutex del tenant en marcajes: aplicar §8 y medir carreras reales durante cambios/revocaciones; revisar en el laboratorio la interacción puntual del lock geográfico existente con las FK, sin alterar políticas ni recursos compartidos reales.
>
> Implementa Perfiles y grupos / Usuarios con impacto previo, autorización de todos los afectados, idempotencia y concurrencia. Designación inicial explícita del responsable con su complemento administrativo acotado; operaciones ordinarias sin administrador interno. Versiones, dependencias y excepciones bajo detalle progresivo; asignación y retirada masiva de perfiles completos sin grupos obligatorios. Sin poderes extraordinarios implícitos.
>
> Ejecuta P01–P60, regresiones afectadas, comparación de derechos, preservación 91→94, fallos de proyección y recuperación compatible en laboratorios. No conviertas concesiones de aceptación: sólo fixtures. Entrega capturas en cinco anchos, manual, guiones, resultados y límites. Actualiza marcador sólo en código de laboratorio implementado.
>
> No modificar original, worktree auxiliar, acerca_dev, DEMO, producción, notificaciones reales ni datos del propietario. Sin commits, push, despliegues, pagos, instalaciones remotas o refactor global. No incorporar a 8830 por inferencia. Entrega informe e inventario revisable para autorización posterior de incorporación y detente antes de incorporarlo/publicarlo.
