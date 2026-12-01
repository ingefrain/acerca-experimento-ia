# ACERCA Asistencia — Recorrido UX de aclaraciones, ajustes, reportes y confirmación bilateral

**Versión:** V01 · **Fecha:** 28-11-2026 · **Estado:** diseño de baja fidelidad para revisión, no autorización de implementación. **Destino:** `docs/asistencia/`. Se preservan IDs y contratos conceptuales de los documentos anteriores. Esta entrega no reemplaza el SRS, la matriz de permisos, el inventario ni el Plan Maestro. No introduce decisiones de producto aprobadas adicionales a las ya comunicadas. Los datos, fechas y folios de las pantallas son ficticios; ilustran escenarios, no expedientes reales de CPQ.

## 1. Objetivo y alcance

Transformar marcajes en evidencia consultable: gestionar omisiones/discrepancias, documentar una resolución, recalcular una versión, obtener manifestaciones explícitas e independientes y generar exportaciones privadas. La aprobación de una aclaración, la publicación de un reporte, su confirmación patronal y la manifestación del trabajador son operaciones distintas. No confundir una captura asistida ni una cookie laboral con el acuerdo sobre un reporte. D-021: periodicidad configurable por empresa, semanal por defecto; D-034: confirmaciones bilaterales de la misma versión. D-051–054: conservar tiempos reales, horario vigente, clasificación y continuidad entre obras. D-045–047: recibir y conciliar capturas locales del residente, sin asumir que ya existen o que su hora declarada es una hora acreditada por el servidor.

## 2. Inventario de pantallas y trazabilidad

Todos los SVG se encuentran en `ux/wireframes/evidencia/`. Seis archivos de escritorio a 1280 × 800, cinco móviles a 390 × 844. Son vectores importables a Figma, no pantallas funcionales. Las dos vistas de revisión PNG agrupan los diseños. Se conservan los seis IDs del inventario V05: estas son variantes, no nuevas pantallas lógicas.

| Archivo | Actor / finalidad | Requisitos | Flujos / estado |
|---|---|---|---|
| UI-ACL-001_v01_solicitud.svg | Empleado; aclaración propia | RF-ACL-001, RF-INC-001 | FL-12; omisión, propuesta, evidencia opcional |
| UI-ACL-001_v01_seguimiento.svg | Empleado; consulta de resolución | RF-ACL-001, RF-REP-001 | FL-12/13; resuelta, desacuerdo posible |
| UI-ACL-002_v01_bandeja.svg | RH/residente sólo con facultad de revisión | RF-ACL-001, RF-INC-001 | FL-11/13; filtros, pendientes y revisión |
| UI-ACL-002_v01_resolucion.svg | Responsable con facultad expresa; reconocer/rechazar | RF-ACL-001, RF-AUD-001/002 | FL-13; ajuste independiente, motivo |
| UI-CON-001_v01_preparacion.svg | Representante patronal; preparar/publicar | RF-CON-001, RF-JOR-001/002/003 | FL-14; borrador, incompletitud y publicación |
| UI-CON-001_v01_nueva_version.svg | Representante patronal; revisar cambio, confirmar V2 | RF-CON-001, RF-OFF-004 | FL-14/28; V1 histórica, V2 sin confirmar |
| UI-CON-002_v01_revision.svg | Empleado titular; conformidad sobre versión exacta | RF-CON-001, RF-REP-001 | FL-14; estado bilateral, casilla sin marcar |
| UI-CON-002_v01_desacuerdo.svg | Empleado; discrepancia propia | RF-CON-001, RF-ACL-001 | FL-14/12; manifestación de desacuerdo |
| UI-REP-001_v01_exportacion.svg | RH autorizado; consulta y exportación | RF-REP-002, RF-AUD-001/002 | FL-15; filtros, versiones, descarga privada |
| UI-REP-001_v01_personal.svg | Empleado; consulta/descarga propias | RF-REP-001, RF-PRI-002 | FL-15/16/17; actual e histórico |
| UI-AUD-001_v01_trazabilidad.svg | Operador con permiso específico de auditoría | RF-AUD-001/002, RF-OFF-004 | FL-13/15/28; trazabilidad sin edición |

## 3. Aclaraciones y ajustes

- Una incidencia técnica o una falta de marcaje no equivale por sí sola a ausencia laboral. Una solicitud puede referirse a evento existente, omisión, pausa abierta, horario o clasificación. Mostrar original, fecha laboral, zona y procedencia. En caso de omisión, la hora propuesta es declaración, no evento capturado en ese instante.
- El trabajador usa sesión convencional y el contexto laboral propio. No permitir consulta de reportes/solicitudes mediante cookie de asistencia. El responsable resuelve sólo relaciones dentro de su alcance. La captura asistida se atribuye al operador, no al trabajador. No puede utilizarse para simular su conformidad.
- Propuesta de estados: pendiente, en revisión, resuelta con ajuste, rechazada motivadamente, retirada por titular antes de resolver. Esta taxonomía y las facultades de retiro requieren cierre técnico; no borrar el historial al cambiar estado. Desacuerdo posterior se conserva como actuación nueva. No sustituye ni oculta la resolución anterior.
- Evidencia opcional en UI: texto/referencia y, si se autoriza soporte de adjuntos, archivo privado con límites, validación y retención; no presupone una nueva dependencia de almacenamiento ni obligación de aportar fotografía. No guardar secretos ni documentos identificativos innecesarios.
- Resolver requiere motivo, versión vigente de solicitud y comprobación de autorización en servidor. Ajuste, resolución, auditoría y nueva entrada de cálculo deben quedar atómicos o con mecanismo transaccional durable para la proyección. El original es append-only. Una propuesta concurrente con revisión obsoleta no se aplica silenciosamente; mostrar estado actualizado. Los avisos de resolución no equivalen a acuerdo.

## 4. Reporte y confirmación bilateral

D-034 exige manifestaciones explícitas e independientes de ambas partes sobre la misma versión. El reporte debe identificar organización, entidad patronal, trabajador/relación, periodo, zona, fuentes, reglas de cálculo, originales, ajustes, clasificaciones, estado de revisión y versión. La vista de preparación ilustra un borrador con faltantes. Publicar para revisión puede hacer visible un reporte provisional, pero no significa confirmar, ni presentar como definitivo un cálculo incompleto. La política exacta de publicación provisional y cierre definitivo requiere aprobación; propuesta conservadora: impedir el cierre definitivo mientras existan incidencias materiales conocidas sin resolver y exponer todo pendiente. No se presume que ausencia de una cola local visible pruebe que no haya capturas desconectadas.

| Estado lógico propuesto | Interpretación |
|---|---|
| Borrador | No disponible aún para manifestación bilateral; puede recalcularse como candidato. |
| Publicado para revisión | Versión identificada e inalterable; se indica si es provisional. Publicar no confirma. |
| Pendiente de una o ambas partes | Cada lado tiene estado propio; no hay aprobación tácita. |
| Desacuerdo | Al menos una parte discrepa; conservar manifestación, motivo cuando corresponda y vía de aclaración. |
| Ambas partes de acuerdo | Dos manifestaciones explícitas válidas sobre la misma versión; distinguir de una conclusión jurídica de prueba plena. |
| Sustituido | Versión histórica con sus manifestaciones intactas; la versión nueva requiere nuevas manifestaciones. |

- En UI-CON-001 y UI-CON-002, casilla de conformidad sin marcar; activar confirmación sólo al manifestar explícitamente. Mostrar versión y contenido previo a POST. Reautenticación reciente según política aprobada; por defecto proponer confirmación con sesión y comprobación reciente. No considerar que la sola cookie, el PIN de kiosco o la recepción del aviso de privacidad sean una firma electrónica avanzada ni garanticen prueba plena.
- Guardar actor, lado (patronal/trabajador), objeto, versión exacta, decisión, hora de servidor, medio de autenticación y referencia verificable al contenido. Usar restricción/idempotencia por identidad, lado y versión según contrato; cambios de manifestación deben conservarse como actuaciones, no reescribir la evidencia. Si hay doble rol, una misma persona no debe confirmar ambas partes de su propio reporte: derivar lado patronal a otro representante autorizado. Esta separación es una recomendación de seguridad para aprobación en fase técnica, no una obligación normativa textual verificada.
- Un desacuerdo no bloquea futuros marcajes, no modifica horas automáticamente y no se interpreta como renuncia. Permitir revisión posterior. Si cambia contenido por ajuste o captura tardía, publicar nueva versión e invalidar el carácter vigente de las manifestaciones previas, conservándolas históricamente. Si no cambia contenido, no duplicar versiones sin motivo. No borrar un reporte ni sus desacuerdos para obtener acuerdo bilateral.
- Diferenciar reportes individuales de agregados de gestión. La manifestación se refiere al registro individual/versionado, no a una tabla editable colectiva. La periodicidad semanal es valor inicial configurable, no conclusión sobre un requisito de firma legal. La pantalla móvil deberá permitir consultar el contenido íntegro, no sólo el resumen, antes de confirmar.

## 5. Consulta, exportación y auditoría

- Los permisos de consulta, exportación, auditoría y resolución son independientes. Consultas por organización/entidad/centro/relación y vigencia. Un supervisor o residente sólo ve personal y operaciones de su alcance expresamente concedido; el permiso de DA-01A de gestión organizacional no se asigna automáticamente. Un superadministrador/comercial no obtiene acceso nominativo por defecto. La baja o suspensión no impide indebidamente recuperar historia conforme a la política aprobada.
- Propuesta de salida inicial: CSV más manifiesto verificable y documento imprimible, sin afirmar formato exigido por STPS ni homologación. Incluir fecha/zona/filtros, versión de cálculo/reporte, eventos originales, ajustes, manifestaciones y estados, y distinguir horas de captura y recepción. Para exportaciones de alcance amplio, generar por cola después de autorizar y revalidar al descargar; evitar exponer datos privados por URL pública, caché o logs. Neutralizar fórmulas CSV, conservar trazabilidad de la exportación y limitar archivos temporales. El manifiesto/hash ayuda a verificar integridad, no demuestra por sí solo autenticidad o cumplimiento.
- UI-AUD-001 muestra secuencia de actuaciones y referencias a evidencia autorizada; sin edición o borrado ordinario. Ejemplo: captura offline 02/12 a las 17:05 (hora declarada), recepción 07/12 10:05 (hora servidor), resolución 10:15 y V2 10:20. Es una ilustración de conciliación tardía, no una autorización de operar offline cinco días. D-047 conserva autorización inicial de 24 horas sujeta a pruebas; un envío tardío se evalúa y no se acepta automáticamente. No exhibir coordenadas precisas ni credenciales cuando no sean necesarias.
- Las manifestaciones y solicitudes de aclaración requieren conexión y sesión válida en la primera versión; la terminal offline del residente no las emite en nombre del trabajador. Los recordatorios por Web Push/correo se deduplican, revalidan alcance y estado, y no prueban recepción ni aceptación. El fallo de notificación no cancela una resolución.

## 6. Diagramas complementarios

### FL-12/13 — Solicitud y resolución con versión

```mermaid
flowchart TD
 A[Consultar jornada propia con sesión] --> B[Seleccionar omisión o discrepancia]
 B --> C[Declarar propuesta y evidencia mínima]
 C --> D[POST con autorización y clave de solicitud]
 D --> E[Crear folio y revisión]
 E --> F[Responsable consulta dentro de alcance]
 F --> G{Permiso y revisión vigentes?}
 G -- No --> H[Rechazar operación y recargar estado]
 G -- Sí --> I{Procede ajuste?}
 I -- No --> J[Registrar rechazo motivado]
 I -- Sí --> K[Persistir resolución y ajuste independiente]
 K --> L[Recalcular nueva versión si cambia contenido]
 J --> M[Notificar si es posible y permitir discrepancia]
 L --> M
```

### FL-14 — Confirmación independiente y rectificación

```mermaid
flowchart TD
 A[Preparar reporte] --> B{Datos suficientes para cierre?}
 B -- No --> C[Resolver pendientes o publicar provisional explícito]
 C --> A
 B -- Sí --> D[Publicar versión identificada]
 D --> E[Representante autorizado manifiesta decisión]
 D --> F[Trabajador autenticado manifiesta decisión]
 E --> G{Decisiones sobre la misma versión?}
 F --> G
 G -- No --> H[Recargar versión vigente]
 G -- Sí --> I{Estado de ambas partes}
 I -- Acuerdo bilateral --> J[Conservar manifestaciones]
 I -- Pendiente --> K[Mostrar pendiente y aviso opcional]
 I -- Desacuerdo --> L[Conservar desacuerdo y aclaración]
 L --> M{Cambió contenido?}
 J --> M
 M -- Sí --> N[Conservar versión previa y crear nueva]
 N --> A
 M -- No --> O[Conservar estado y evidencia]
```

### FL-15/28 — Captura tardía, historial y exportación

```mermaid
flowchart TD
 A[Servidor recibe lote offline] --> B[Validar identidad y procedencia; deduplicar]
 B --> C[Conciliar conflicto si corresponde]
 C --> D{Cambia reporte vigente?}
 D -- Sí --> E[Crear versión revisada y requerir nuevas manifestaciones]
 D -- No --> F[Conservar versión actual]
 E --> G[Consulta de reportes autorizada]
 F --> G
 G --> H[Seleccionar versión y alcance]
 H --> I[Generar archivo privado y manifiesto]
 I --> J{Autorización vigente al descargar?}
 J -- No --> K[Denegar descarga]
 J -- Sí --> L[Entregar y auditar]
```

## 7. Matriz de permisos complementaria

| Operación | Empleado | RH/responsable | Residente | Terminal/cookie laboral |
|---|---|---|---|---|
| Solicitar aclaración y consultar su estado | Propio, sesión | Según permiso | Sólo delegación y actor real | No |
| Resolver ajuste o rechazar | No | Permiso específico | Sólo si se delega expresamente | No |
| Publicar versión / manifestación patronal | No por perfil empleado | Permisos diferenciados | Sólo si se delega lado patronal | No |
| Manifestación del trabajador | Sólo titular propio | No por cargo | No en nombre de otros | No |
| Consultar/descargar reportes | Propio/histórico autorizado | Según permiso y ámbito | Sólo ámbito y permiso de exportación separado | No |
| Consultar auditoría | Evidencia propia autorizada | Permiso específico | Según delegación | No |
| Editar o eliminar originales | No | No | No | No |

Una cuenta con doble función puede acceder a las operaciones propias que correspondan, no confirmar automáticamente ambos lados. Acceso de plataforma excepcional sólo conforme a procedimiento específico, temporal y auditado. Revocar una concesión no revoca indiscriminadamente la cuenta global. Las políticas se revalidan en cada mutación, descarga y trabajo asíncrono.

## 8. Criterios de aceptación candidatos

| ID propuesto | Caso / resultado |
|---|---|
| UX-ACL-01 | Una omisión genera solicitud y folio sin inventar marca; el horario previsto permanece distinto. |
| UX-ACL-02 | Reconocer ajuste conserva original byte/lógicamente inalterado y liga motivo, actor, revisión y fuente. Rechazo motivado no crea ajuste. |
| UX-ACL-03 | Dos revisiones concurrentes: una resolución válida, otra conflicto explícito; no duplicar ajuste ni perder auditoría. |
| UX-ACL-04 | Empleado de otra relación/tenant o residente fuera de obra no puede leer ni resolver, incluso alterando IDs. |
| UX-CON-01 | Publicar V1 no confirma ninguna parte; dos decisiones independientes sobre la misma versión completan estado bilateral. |
| UX-CON-02 | Sin respuesta o desacuerdo no equivale a acuerdo ni bloquea checado. |
| UX-CON-03 | Confirmación de versión obsoleta falla sin trasladar el acuerdo; un ajuste/captura tardía que cambie contenido exige nuevas manifestaciones. |
| UX-CON-04 | No permitir a operador confirmar por otro trabajador, ni aceptar cookie laboral como sesión. Verificar doble función y representación patronal. |
| UX-REP-01 | Exportar una versión histórica reproduce su contenido y estados; distinguir manifiesto de integridad y certificación jurídica. |
| UX-REP-02 | Revocación posterior a generación impide descarga no autorizada; datos de otro tenant, secretos y fórmulas ejecutables excluidos. |
| UX-REP-03 | Baja o suspensión conserva canal de historia/salida autorizado según política, sin habilitar captura nueva. |
| UX-AUD-01 | Captura local, recepción, ajuste y manifestaciones son distinguibles y recuperables; auditoría de acceso sin secretos. |

Pruebas futuras, no ejecutadas contra Acerca. Probar también concurrencia PostgreSQL, trabajos sin contexto HTTP, pérdida de respuesta, reintento, restauración, versiones de reglas, turno nocturno y retención. Definir límites de cierre, plazos de aclaración, representación y retención con asesoría jurídica antes de operación real. No se revisaron lineamientos STPS en esta entrega.

## 9. Integración con el trabajo de Codex

Agregar este documento y las variantes SVG al inventario de pantallas al finalizar la actividad autorizada de DA-01B. No crear IDs alternativos, ni sustituir las decisiones existentes por hipótesis de diseño. No implementar aclaraciones/reportes ni ampliar DA-01B sólo por recibir wireframes. DA-01A está validada localmente; DA-01B en trabajo según el usuario, sin cierre recibido. Los diseños se entregan como archivos nuevos para no interferir con la consolidación de Codex. Próximos recorridos: configuración patronal, privacidad, delegación, terminales/dispositivos y habilitación comercial; luego revisar cobertura de los IDs e iniciar mockups con los componentes reales de Acerca.
