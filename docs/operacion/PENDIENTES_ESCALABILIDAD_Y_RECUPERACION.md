# Evaluaciones futuras: escalabilidad y recuperación

29/11/2026. Registro solicitado; **sin auditoría, implementación ni cambios operativos**. No modificar respaldos actuales, programación, notificaciones ni PRESERVE_ALL por este documento.

| Evaluación pendiente | Evidencia que deberá solicitarse en un alcance posterior |
|---|---|
| Reposición profesional de Acerca | Inventario y costo de reconstrucción, mantenimiento y transferencia de conocimiento; no estimados actuales |
| Almacenamiento por marcaje | Originales, índices, recibos, auditoría, contexto, ajustes y versiones calculadas; datos ficticios representativos |
| Capacidad con 4/8/16 GB | CPU/memoria/IO, conexiones, latencias, concurrencia en cambios de turno y límites observados |
| Historias de varios años | Tamaño real de consultas e índices, duración de cálculos y acceso histórico |
| Cálculo incremental | Jornadas/periodos afectados y dependencias verificables, sin perder reproducción histórica |
| Digest v2 | Delimitar dependencias para evitar proliferación innecesaria de versiones; conservar interpretación histórica; incluir impacto de v3 offline |
| CSV por streaming | Memoria acotada, paginación estable, permisos y consistencia |
| Full semanal/mensual + incremental | Dependencias de cadena, protección del respaldo base, caducidad y restauración completa comprobada |
| WAL/PITR | Archivado, verificación, pérdida de segmentos y recuperación a instante elegido |
| Comparación de estrategias | Almacenamiento, transferencia, tiempo de restauración, RPO y RTO medidos; contingencia ante cadenas incompletas |

Las decisiones visuales sobre ocho paletas corporativas, persistencia de marca/modo oscuro y cartografía externa permanecen separadas en D-060 y la documentación UX. Este registro no autoriza evaluarlas ni implementarlas ahora.


## Recepción y procesamiento de asistencia — evaluación posterior

Añadido en la aceptación local del 29/11/2026. **Hipótesis, no implementación ni capacidad prometida.** Comparar el procesamiento inmediato actual y los lotes colectivos/offline existentes con:

| Alternativa | Pregunta y criterio de aceptación futuro |
|---|---|
| Escrituras agrupadas PostgreSQL | Ensayar tamaño configurable; **20 elementos** es sólo hipótesis. Mantener resultado individual, orden por relación, autoría e idempotencia; un error no debe perder evidencia de otros elementos. |
| Ventanas de procesamiento | **5 segundos** es sólo hipótesis inicial: medir demora añadida, expiraciones y UX frente a recepción inmediata. No cambiar la hora original por la hora de procesamiento. |
| Group commit / sincronización WAL | Medir esperas de fsync y oportunidades reales de agrupación. No desactivar durabilidad ni alterar synchronous_commit, WAL, respaldos o infraestructura en este alcance. |
| Cola durable de recepción y procesamiento | Separar acuse de recepción durable de resolución definitiva del marcaje. Probar caída entre ambas, duplicados, reentrega y reconciliación; no presentar recepción como asistencia aplicada. |
| Concurrencia y backpressure | Límites por organización/relación, orden causal, presupuesto de conexiones, rechazo temporal recuperable y distribución justa; conservar comando durante saturación. |
| Cola persistente en dispositivos | Absorber indisponibilidad/saturación con recibos verificables; probar cuotas, desalojo, teléfono perdido, credencial revocada y reinicio. No equivale a autorización para checar offline sin vigencia. |

Matriz futura: cargas ficticias normales/picos, conexiones lentas, duplicados, cortes y recuperación; medir p50/p95/p99 de recepción **y** resolución, throughput, CPU, memoria, I/O, conexiones, bloqueos, WAL generado y recuperación de cola. Comparar igual conjunto de datos y garantías. Ningún umbral se aprueba sin medición. Preservar aislamiento, horas originales, evidencias, comprobantes y revisiones individuales.

## Continuidad tras reinicio offline — puerta de diseño posterior

La captura actual necesita anclaje monotónico de servidor en cada carga: después de reiniciar sin red se conservan originales y acuses en IndexedDB, pero **no** se autoriza nueva captura. beforeunload no garantiza ejecución móvil.

Alternativas a comparar, sin adoptarlas ahora: (1) mantener la restricción y mejorar contingencia manual; (2) ticket firmado de vigencia corta más registro local encadenado y límites de incertidumbre, sin asumir que el reloj del dispositivo es confiable; (3) aplicación o plataforma con reloj/almacenamiento protegidos y evaluación de su modelo de amenazas; (4) permitir únicamente declaraciones adicionales marcadas inciertas para revisión, con autorización expresa y sin tratarlas como marcajes confirmados. Un ticket firmado por sí solo no demuestra tiempo transcurrido ni revocación durante desconexión.

Ensayar en Android/iOS físicos: proceso terminado, reinicio del teléfono, suspensión prolongada, cambio de reloj/zona, restauración del navegador, varios tabs, pérdida de almacenamiento y revocación durante desconexión. Definir límite de riesgo, retención, acuse y recuperación antes de modificar la guarda; no publicar como continuidad disponible.

## Perfiles persistentes — propagación y checados concurrentes

30/11/2026 · Precisiones de diseño; **pendiente de implementación y medición en laboratorios desechables**. Referencia: [arquitectura de perfiles, §8 y P49–P60](../asistencia/PROPUESTA_ARQUITECTURA_PERFILES_Y_GRUPOS.md). No autoriza ejecutar cargas sobre 8830/8831 persistentes, acerca_dev, DEMO o producción.

| Pendiente | Límite/hipótesis inicial y evidencia exigida |
| --- | --- |
| Propagación por cambio | Máximo propuesto **200 personas y 10.000 fuentes afectadas**; ambos límites se cumplen. Contar usuarios distintos y fuentes añadidas/retiradas/dependientes antes de aplicar. Rechazar exceso sin truncar, fragmentar ni aplicar parcialmente. No es capacidad medida. |
| Ventana de locks | Preparar impacto fuera de transacción; revalidar al confirmar. Medir duración crítica, fuentes bloqueadas y espera de afectados/no afectados; nunca mantener lock durante revisión humana. |
| Estado administrativo | Mutex de escritores de gestión sólo; marcajes personales no escriben ni bloquean labor_authorization_state. Las consultas de revisión no son locks de escritura. |
| Contención previa geográfica | LaborGeolocation::evaluate toma FOR UPDATE de organizations al habilitar geolocalización. Medir bloqueo directo y conflictos con locks implícitos de FK de la proyección; un nuevo servicio sin lock explícito de tenant no basta para descartar espera global. Revisar protección compartida/versionada mínima sin debilitar política/tenant. |
| Otros recursos compartidos | Centro, punto, placa, asignación, terminal y titular/relación tienen locks existentes. Separar su baseline del coste añadido por perfiles; no eliminar guardas ni hacer refactor general por inferencia. |
| Lecturas de autoridad | Candidatos FOR SHARE por fuentes realmente usadas, compatibles entre consumidores; FOR KEY SHARE no protege por sí solo cambios de revocación. Revalidar ruta y controlar orden/deadlocks en PostgreSQL 18.7. |
| Cargas concurrentes | 1/10/50 clientes; una y varias obras/terminales, tenants distintos, geolocalización on/off; 200 usuarios/20 perfiles/hasta 10.000 fuentes. Aumentos posteriores sólo con evidencia, sin incrementar recursos indiscriminadamente. |
| Métricas | p50/p95/p99, throughput, queries, esperas, pg_locks/pg_blocking_pids/wait_event, conexiones, CPU/memoria/IO, reintentos/deadlocks, orden de commit y duplicados. Misma fixture/configuración antes/después, calentamiento y repeticiones. Sin contraseñas, secretos ni payloads personales en trazas. |
| Criterio funcional de no serialización global | Con cambio de perfiles retenido en una barrera, checados personales independientes deben confirmar antes de liberarlo, incluso con geo activa; no cadenas de bloqueo por revisión de tenant. Operaciones que usan la fuente revocada sí esperan/rechazan de acuerdo con orden de commit. |
| Consistencia de marcajes | Misma relación conserva serialización legítima; reintento mismo comando sin duplicados, incompatibles conservan incidencia, recibos/originales idénticos. No usar éxito HTTP agregado como prueba suficiente. |
| SQLite frente a PostgreSQL | SQLite verifica semántica/reintentos ante busy. Su escritor único no demuestra concurrencia de filas de PostgreSQL; las carreras y lock graph deben acreditarse en PostgreSQL 18.7 aislado. |
| Escalado futuro | Evaluar generaciones preparadas y activación atómica si se superan límites medidos; no cola de permisos retirados aún válidos. Presupuestos máximos de duración y tolerancia de regresión se fijan con baseline, no como latencia inventada. |

Secuencia de ensayo futuro: barrera A confirma que el editor/revocador tomó su lock; B lanza checados independientes y dependientes; C registra locks/esperas sin liberar A; verificar que los independientes terminaron; liberar A; comprobar orden de los dependientes y recibos. Repetir invirtiendo orden de revocación/checado y con fallo/reintento. Usar conexiones separadas y puntos de sincronización del laboratorio, no sleeps como prueba de causalidad. El hallazgo del lock geográfico es inspección de código, no resultado de benchmark.

Estado de cierre requerido: resultados reproducibles, trazas de esperas y diferencias de derechos/caducidad nulas salvo cambio expresamente probado. Si la interacción geográfica requiere ampliar contrato, documentar y separar esa decisión; no aplicar a aceptación ni prometer ausencia de serialización antes de completar la prueba.


## Resultado del laboratorio de perfiles — 30/11/2026

La implementación autorizada se validó exclusivamente en `security-profiles-lab-20261130`, SQLite en memoria y PostgreSQL 18.7 privado. [Informe y mediciones](../asistencia/IMPLEMENTACION_PERFILES_PERSISTENTES_Y_GRUPOS.md#concurrencia-y-rendimiento-observado). Los apartados previos conservan su carácter histórico de hipótesis.

Comprobados 200 usuarios / 10.000 fuentes afectadas (200 raíces proyectadas + 9.800 dependientes históricos, 20 perfiles definidos), rechazo de 201/10.001 y cero parcialidad. No es medición de 10.000 altas proyectadas ni SLA. Tres muestras de revisión y una confirmación crítica figuran en el informe; volver a evaluar con mayores catálogos/propagaciones y presupuestos explícitos antes de ampliar.

1/10/50 clientes personales, dos tenants y tres obras, geolocalización on/off: confirmaron antes de liberar el editor. Revocación de terminal dependiente y orden inverso comprobados. Misma relación conserva su serialización e idempotencia. SQLSTATE 40001 inyectado reintenta la transacción una vez; no se observó deadlock natural.

Corrección puntual del bloqueo geográfico: FOR SHARE sobre organizations permite concurrir con FK y sigue excluyendo actualización de política; la consulta FOR UPDATE anterior se reprodujo esperando al cambio administrativo. No se modificaron otras guardas de centro/punto/placa ni infraestructura. Los ancestros del resolver se deduplican sólo durante una decisión; no hay caché positiva entre peticiones.

Pendientes: carga sostenida, terminales múltiples, propagación de 10.000 nuevas fuentes, impacto de historias grandes y lectura completa de fingerprint/catálogos, percentiles de cambios administrativos repetidos, profundidad y abanico de delegación, índices y paginación efectiva, distribución de presupuestos por empresa. Recursos registrados: CPU de procesos hijos de prueba, RSS máximo de un hijo y estadísticas de bloques de la base privada; no atribuir esos datos a memoria agregada o IO físico por marcaje. La nueva gestión no debe reutilizar estos resultados como aprobación de escala ilimitada.

Sin cambios sobre 8830/8831, acerca_dev, DEMO, producción, respaldos, notificaciones ni programación. La incorporación y publicaciones continúan pendientes de autorización.
