# Implementación local de perfiles persistentes y grupos de seguridad

30/11/2026 · **Completada y validada exclusivamente en laboratorio aislado. Detenida antes de incorporar a la evaluación del propietario.**

Código: `C:\Users\ing_e\AppData\Local\Acerca\ux-refinamiento-20261129\security-profiles-lab-20261130`. Origen refinado preservado: 1.522 archivos operativos comparados por SHA-256, cero diferencias. No se modificaron 8830/8831, checkout original, worktree auxiliar, acerca_dev, DEMO ni producción. Sin commits, push, despliegues, migraciones persistentes, pagos o notificaciones reales. [Evidencia de aislamiento — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

## Resultado funcional

- **Usuarios** como recorrido principal: seleccionar usuario, perfil, ámbito y guardar; asignación y retirada de perfiles directos a varios usuarios. No necesita grupos.
- **Perfiles** reutilizables por empresa, personalizables y modificables centralmente con impacto previo. Versiones automáticas e inmutables; fuentes sin cambio conservan ID; retirar y reañadir crea ID nuevo.
- **Grupos** opcionales, sin anidamiento; pertenencias con vigencias y revisión de todas sus asignaciones al incorporar personas.
- Designación inicial explícita integrada en incorporación empresarial: Responsable laboral + Administración de accesos laborales. Una sola vez; sin ampliar responsables existentes ni conceder resolución, corrección o recuperación extraordinarias implícitas.
- Vigencia administrativa habitual indefinida (`NULL`) sólo cuando la autoridad de origen la permite. Conservación de fechas históricas; origen finito limita derivados. Ámbitos de organización, entidad patronal, obra, expediente o relación laboral exacta.
- Retirada de asignación separada de retirada total de cuenta; fuentes independientes, acceso personal, credenciales y roles comerciales se conservan.
- Fachada `LaborControl`, adaptador legacy explícito y proyección vinculada con dependencias concretas. Revocación transitiva, no autoampliación ni ampliación por semejanza. Cuenta/miembro/origen suspendido deja de autorizar. Proyección ausente/obsoleta y ciclos fallan cerrados.
- Las evaluaciones comparten ancestros **sólo dentro de una decisión**; no hay caché favorable entre peticiones. Prueba de ocho niveles de delegación, proof compacto y revocación posterior.
- Snapshots inmutables en nuevas proyecciones y operaciones instrumentadas de vinculación/consumo, terminal, preparación/recepción offline, horarios, cálculo e incidencias. Se conserva hash del JSON exacto y UUID cuando la operación dispone de él. No hay escrituras por GET ni reconstrucción ficticia del pasado.
- Offline v1 conserva bytes/firma; v2 añade procedencia concreta. Paquetes siempre finitos (12 h habitual, máximo 24 h y límites de origen). Revocación no borra evidencia ni permite sustituir silenciosamente su fuente por otra equivalente.

Marcador **sólo del código de laboratorio: #6D28D9 🛡️**. La nueva gestión está apagada por defecto. No se ha publicado ese marcador.

## Contrato y tablas

Tres migraciones nuevas, sin modificar las 91 anteriores:

| Migración | Efecto |
|---|---|
| `2026_11_30_000031_extend_labor_authority_sources` | `expires_at` nullable explícito, `origin_kind` y ámbito `employment_id` sobre concesiones existentes; preserva IDs, índices, triggers y secuencia. |
| `2026_11_30_000032_create_labor_profiles_and_groups` | Seis tablas: `labor_security_profiles`, `labor_security_profile_versions`, `labor_security_profile_capabilities`, `labor_security_groups`, `labor_security_memberships`, `labor_profile_assignments`. |
| `2026_11_30_000033_create_labor_authority_provenance` | Cinco tablas: `labor_access_changes`, `labor_authority_sources`, `labor_authority_dependencies`, `labor_authorization_decisions`, `labor_authorization_state`. |

Contrato **91→94**, once tablas. FK por tenant, unicidad de asignaciones no retiradas, ventanas de vigencia, procedencia coherente y evidencia sellada. Los `down()` rechazan destruir historia. La recuperación usa código compatible, no rollback ni restauración automática. Apagar gestión conserva resolución efectiva y lectura de `NULL`/fuentes.

Las concesiones existentes siguen siendo individuales. Conversión disponible en el servicio de cambio explícito: conjunto, persona, ámbito, fecha y concedente exactos; bloqueada si tiene hijos, vinculaciones aprobadas pendientes o paquetes offline dependientes. No hay conversión automática ni botón de conversión masiva en la interfaz habitual.

## Rutas e interfaces

| Método | Ruta |
|---|---|
| GET | `/laboral/{org}/accesos/usuarios` y `/usuarios/{user}` |
| GET | `/laboral/{org}/accesos/perfiles` |
| GET | `/laboral/{org}/accesos/grupos` y `/grupos/{group}` |
| POST | `/laboral/{org}/accesos/revisar` |
| POST | `/laboral/{org}/accesos/confirmar` |

Autenticación/sesión, CSRF, Origin, actor/tenant, sello de revisión, vigencia y autorización efectiva se comprueban del lado del servidor. Sello de diez minutos; cambio concurrente exige revisar nuevamente. UUID igual devuelve el mismo resultado, contenido distinto se rechaza. Durante actualización AJAX no se permite operar sobre el listado obsoleto; resultado desconocido conserva el comando.

CTA en cabecera, listados, paginación de usuarios, modales, AJAX, notificaciones flotantes y detalle progresivo. Los campos y las decisiones técnicas quedan fuera del recorrido ordinario. [Galería real de 75 capturas](GALERIA_PERFILES_PERSISTENTES_Y_GRUPOS.html): 15 estados × 320/390/768/1440/1920 px; ocho verificaciones de interacción, cero excepciones JS y sin overflow horizontal de página. Tab, Escape, retorno de foco, asignación/retirada masiva y conservación del grupo fueron comprobados. Inspección visual de capturas móviles y de escritorio realizada; no se afirma una prueba humana de lector de pantalla o teléfono físico.

## Pruebas finales

| Entorno | Resultado |
|---|---|
| SQLite `:memory:` — regresión afectada y nueva aceptación | **325 pruebas, 3.147 aserciones**, correctas. |
| SQLite focalizada tras últimos ajustes | **55 pruebas, 507 aserciones**, correctas; incluidas en la cobertura anterior, no sumar como casos distintos. |
| PostgreSQL 18.7 privado — perfiles, límites, offline y actualización 91→94 | **39 pruebas, 229 aserciones**, correctas. |
| PostgreSQL 18.7 privado — regresión | **279 pruebas, 2.292 aserciones**, correctas. |
| PostgreSQL 18.7 privado — carreras | **7 pruebas, 924 aserciones**, correctas. |

[Matriz P01–P60](MATRIZ_ACEPTACION_PERFILES_PERSISTENTES.md). Registros completos: [SQLite — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [focalizadas PG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [regresión PG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [carreras PG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [navegador](evidencias/perfiles-persistentes-20261130/browser.json).

No se repitió una auditoría general. Se corrigieron dos expectativas del propio ensayo: `EmployeeAccessTest` comprueba el texto actual de asistencia deshabilitada, conservando las denegaciones administrativas, membresía, redirección y cabeceras; `AuthorityProfilesV02Test` compara el mismo instante UTC aunque PostgreSQL devuelva `+00`. `AdminNavigationTest` se ejecutó sin reducir aserciones; `.env.example` se incluyó en el laboratorio porque el test lo lee. La comparación de streams en la actualización usa su clave real `employment_id`, no una columna `id` inexistente en PostgreSQL.

## Concurrencia y rendimiento observado

`labor_authorization_state` serializa sólo escritores de administración. Los checados personales no adquieren ese mutex. Se corrigió focalizadamente `LaborGeolocation::evaluate`: **FOR SHARE de organizations** reemplaza al FOR UPDATE anterior. Protege contra cambios concurrentes de política/organización y es compatible con FK de la gestión. Las escrituras geográficas conservan sus exclusiones. Se ensayó la consulta exclusiva anterior: esperaba al cambio administrativo; el marcaje actual con geo confirmó antes. No se optimizó PostgreSQL ni se alteró infraestructura compartida.

Con dos tenants, tres obras y barrera administrativa retenida, todos los checados independientes confirmaron antes de liberarla:

| Clientes | Geo | p50 ms | p95 ms | p99 ms | Checados/s observados |
|---|---|---:|---:|---:|---:|
| 1 | No | 36.9 | 36.9 | 36.9 | 15.387 |
| 10 | No | 172.926 | 311.316 | 311.316 | 27.568 |
| 50 | No | 1146.88 | 1790.6 | 1872.566 | 25.132 |
| 1 | Sí | 35.543 | 35.543 | 35.543 | 16.01 |
| 10 | Sí | 217.962 | 356.036 | 356.036 | 23.838 |
| 50 | Sí | 1116.096 | 1815.032 | 1884.476 | 25.294 |


Son lotes pequeños de laboratorio, no SLA ni capacidad global; el percentil de un solo cliente es su única muestra. Se conservaron los bloqueos legítimos de centro/punto/placa, titular, relación y terminal. La operación que dependía de la fuente revocada esperó y fue denegada después; el orden inverso pudo terminar antes de la revocación. Misma relación/comando produjo un original; un nuevo evento incompatible conservó incidencia.

SQLSTATE 40001 inyectado en PostgreSQL provocó reintento completo y un solo cambio confirmado. Cero deadlocks naturales observados. Cambio geográfico concurrente conserva la evidencia de contexto adquirido anteriormente. [Trazas, locks, query count y recursos — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

Límite inicial simultáneo: **200 personas y 10.000 fuentes afectadas**, sin truncar. Ensayo: 20 perfiles definidos, 200 raíces proyectadas y 9.800 dependientes históricos. Asignar las 200 raíces: 3133.817 ms / 5448 consultas. Revisión 10.000 fuentes, tres muestras: 1666.662, 1692.48, 1721.593 ms, 622 consultas por muestra. Confirmación crítica: **2284.352 ms / 1439 consultas**. 10.001 fuentes y 201 personas se rechazaron íntegramente. No equivale a medir 10.000 proyecciones nuevas ni veinte perfiles simultáneamente propagados.

## Límites y siguiente paso

- El límite es una guarda, no garantía de latencia. El plan/fingerprint y los listados aún leen conjuntos completos de la empresa; la paginación visual no convierte todo el backend en paginado. Evaluar presupuesto de revisión, índices y paginación de catálogos antes de ampliar escala.
- Carga personal medida hasta 50 clientes; carrera de terminal individual. Falta caracterización sostenida de muchas terminales, organizaciones mayores y generaciones de propagación preparadas. No se aumentarán límites por inferencia.
- La evidencia de recursos separa CPU de hijos del ensayo y máximo RSS de un hijo; no mide memoria total de todos los procesos ni IO físico por marcaje. El clúster privado usó presupuesto temporal de 64 conexiones para 50 clientes; ningún clúster de aplicaciones cambió.
- SQLite acredita funcionalidad, no escalabilidad multiwriter. La carrera y el orden de locks se acreditan en PostgreSQL 18.7 aislado, socket privado y namespace de red sin acceso a servicios externos.
- La comparación de derechos anteriores cubre fixtures/adaptador y actualización; no se inventarió ni convirtió ninguna concesión del propietario.
- Falta autorización de incorporación a la evaluación, prueba humana con tecnologías asistivas/teléfono y posterior plan de publicación separado. DEMO no está en el contrato 91; no publicar este incremento aislado sobre 84.

[Manual ilustrado y guiones](manual/PERFILES_PERSISTENTES_Y_GRUPOS.md) · [Procedimiento de incorporación segura](manual/INCORPORACION_SEGURA_PERFILES.md) · [Inventario SHA-256 — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

**Siguiente paso recomendado:** revisar informe, galería e inventario y autorizar, si corresponde, una incorporación controlada a una copia de evaluación. Esta entrega se detiene antes de hacerlo.


## Cierre del laboratorio

Se detuvieron el clúster PostgreSQL privado, el servidor HTTP 8842 con SQLite en memoria y el Edge propio de capturas. Se conservan fuentes y evidencias privadas; no se eliminó ningún laboratorio o respaldo anterior. [PostgreSQL detenido — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) · [Procesos locales cerrados — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). 8830/8831 permanecen fuera de esta intervención.
