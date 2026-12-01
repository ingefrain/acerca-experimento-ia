# CHECADOR ACERCA — Mockups 06: reportes, exportación y confirmación bilateral

**Fase 03 · Versión 0.1 · 28-11-2026**  
**Estado:** propuesta visual estática. No autoriza programación, migraciones, publicación, reglas legales ni acceso a expedientes reales.  
**Destino:** `docs/asistencia/03_MOCKUPS_REPORTES_CONFIRMACION.md` y `docs/asistencia/ux/mockups/reportes_confirmacion/`.

## 1. Objetivo y trazabilidad

Continuación de los lotes 01–05, reutilizando tokens, identidad, navegación del centro de control y portal personal. Se incorpora Reportes como pestaña interna del módulo, no como opción nueva del sidebar principal. Es una propuesta de navegación, sin crear rutas ni permisos. Fuentes consultadas: `00_PLAN_MAESTRO.md`, `01_ESPECIFICACION_REQUISITOS.md` V05 (RF-CON-001, RF-REP-001/002, RF-PRI-002), `02_WIREFRAMES_ACLARACIONES_REPORTES.md`, `03_MOCKUPS_JORNADAS_ACLARACIONES.md`, y SVG/tokens de los lotes previos. D-021: periodicidad configurable, semanal inicial; D-034: manifestaciones explícitas independientes de empleador y trabajador sobre la misma versión; D-056: complejidad progresiva. Fases 5.12–5.14 pendientes de implementación. El dominio laboral de 5.02 validado localmente no constituye un motor de jornadas ni un generador de reportes publicado.

19 SVG: 10 escritorio (1440 × 920) y 9 móviles (390 × 844), seis láminas PNG, manifiesto de hashes. Mantener los IDs de pantalla originales; variantes, no nuevas rutas. Todos los nombres, periodos, centros, folios y manifestaciones son sintéticos. Los días de emisión posteriores a la fecha de esta entrega representan un escenario de diseño futuro; no son hechos ocurridos.

| SVG | Propósito | Referencia |
|---|---|---|
| UI-CON-001_v01_mockup_bandeja.svg | Bandeja de reportes individuales, estados por lado | RF-CON-001; FL-14; 5.12/5.14 |
| UI-CON-001_v01_mockup_preparacion.svg | Borrador con faltantes y cierre bloqueado | RF-CON-001, RF-JOR-001/002/003; 5.12 |
| UI-CON-001_v01_mockup_reporte.svg | Reporte publicado, resumen y fuentes | RF-CON-001, RF-REP-002; 5.12 |
| UI-CON-001_v01_mockup_manifestacion_patronal.svg | Manifestación explícita por representante | RF-CON-001; FL-14; 5.12 |
| UI-CON-001_v01_mockup_revision_desacuerdo.svg | Discrepancia y acceso a aclaración | RF-CON-001, RF-ACL-001; 5.11/5.12 |
| UI-CON-001_v01_mockup_nueva_version.svg | Comparación y efecto en manifestaciones | RF-CON-001; FL-14; 5.12 |
| UI-CON-001_v01_mockup_publicacion_v2.svg | Publicar sin confirmar por ninguna parte | RF-CON-001; FL-14; 5.12 |
| UI-REP-001_v01_mockup_exportacion.svg | Exportar versión y alcance autorizados | RF-REP-002, RF-AUD-001/002; 5.14 |
| UI-REP-001_v01_mockup_exportaciones.svg | Solicitudes, estados y descarga privada | RF-REP-002; FL-15; 5.14 |
| UI-REP-001_v01_mockup_documento.svg | Vista de documento imprimible con anexo | RF-REP-002; FL-15; 5.14 |
| UI-REP-001_v01_mockup_personal.svg | Historial de reportes propios y versiones | RF-REP-001, RF-PRI-002; 5.13 |
| UI-CON-002_v01_mockup_revision.svg | Resumen propio, estado de ambos lados | RF-CON-001, RF-REP-001; 5.12/5.13 |
| UI-CON-002_v01_mockup_contenido.svg | Contenido semanal y acceso por día | RF-REP-001; FL-15; 5.13 |
| UI-CON-002_v01_mockup_manifestacion.svg | Decisión personal sin opción marcada | RF-CON-001; FL-14; 5.12 |
| UI-CON-002_v01_mockup_desacuerdo.svg | Manifestación motivada de discrepancia | RF-CON-001, RF-ACL-001; 5.12 |
| UI-CON-002_v01_mockup_acuse.svg | Acuse de servidor y estado bilateral | RF-CON-001; FL-14; 5.12 |
| UI-CON-002_v01_mockup_version_obsoleta.svg | Conflicto de versión, sin mutación | RF-CON-001, RF-AUD-002; 5.12 |
| UI-REP-001_v01_mockup_historico.svg | Versión sustituida y manifestaciones históricas | RF-REP-001, RF-PRI-002; 5.13 |
| UI-CON-002_v01_mockup_detalle_diario_v2.svg | Originales, ajuste y cómputo de día revisado | RF-REP-001, RF-CON-001; 5.13 |

## 2. Escenario coherente de referencia

Reporte REP-023, empleado ficticio Luis Ríos 002, relación #23, Patronal Alfa Uno, periodo 23–29 nov, zona America/Mexico_City. La omisión de salida de 25 nov y el ajuste AJ-028 (ACL-028) provienen del ejemplo del lote 05; se conserva el horario de salida declarado 16:55 y la ausencia de marcaje original. Para el nuevo escenario se agregan jornadas sintéticas de otros días y se supone una revisión posterior de las pausas. No se pretende describir las condiciones reales de CPQ ni una resolución jurídica definitiva. La versión de reporte y las versiones del cálculo diario son independientes.

| Día | Entrada / salida | Pausa observada | Computable v1 | Computable v2 |
|---|---|---:|---:|---:|
| 23 nov | 07:00–15:30 | 30 min | 480 min | 480 min |
| 24 nov | 07:00–15:30 | 30 min | 480 min | 480 min |
| 25 nov | 07:04–16:55 (ajuste) | 60 min | 531 min | 546 min |
| 26 nov | 07:00–15:30 | 30 min | 480 min | 480 min |
| 27 nov | 07:00–14:30 | 30 min | 420 min | 420 min |
| 28–29 nov | No programados, sin registros en este ejemplo | — | — | — |
| Total de días calculados | | | **2391 min (39 h 51)** | **2406 min (40 h 06)** |

En v1 se supone que toda la pausa del día 25 fue no computable. El trabajador manifiesta desacuerdo con ese supuesto; se revisa evidencia mediante ACL-031, y el ejemplo v2 considera 15 minutos computables y 45 no computables (cálculo diario v3). Los eventos originales y AJ-028 permanecen intactos. No se deduce automáticamente el cómputo de una declaración; se presupone una revisión autorizada de la evidencia y de las reglas aplicables. La diferencia aritmética es 15 minutos; no determina clasificación ordinaria/extraordinaria, salario ni sanción. No se programan jornadas con este documento. Días sin horario previsto y sin registros no acreditan por sí solos ausencia de trabajo.

La bandeja, resumen v1 antes de confirmar, desacuerdo, borrador v2, publicación y acuse bilateral v2 muestran distintos momentos del ejemplo; no son estados simultáneos de la misma versión. La pantalla de conflicto es una variante de concurrencia, no una actuación adicional ocurrida en la historia principal. El caso de Diego es independiente: falta salida y existe pausa abierta, por lo que no se muestra total definitivo.

## 3. Contrato de manifestaciones y publicación

- Preparar un candidato de reporte por relación y periodo, fijar organización, entidad/versiones patronales, sujeto, zona, fuentes, reglas, corte de conocimiento, eventos, ajustes, cálculos, clasificación y estado de revisión. Un resumen no sustituye el contenido íntegro. Un borrador puede recalcularse; una publicación identifica y preserva contenido inalterable y su referencia de integridad. No publicar como definitivo si faltan datos materiales. La posibilidad y efectos de publicación provisional requieren cierre técnico; esta propuesta sólo muestra el bloqueo del cierre y una explicación.
- Publicar no constituye conformidad. La manifestación patronal requiere un representante con facultad explícita y vigente. La del trabajador es una acción personal del titular autenticado. No utilizar PIN de kiosco, cookie laboral, captura asistida, aviso de privacidad, push, silencio ni vencimiento de un plazo como manifestación. No conceder acceso o facultad por ser administrador general, residente o superadministrador. En caso de doble función, proponer que otro representante autorizado actúe por el empleador en el reporte propio del primero. La separación de actor es una medida de seguridad propuesta, no una afirmación de requisito jurídico textual.
- Presentar las dos opciones con igual claridad y sin preselección. Facilitar consulta de todos los días y fuentes antes de decidir. Reautenticar según política aprobada; la sesión convencional y comprobación reciente son propuestas. Revalidar versión, identidad, relación, lado, alcance y facultad al recibir el POST. Conservar decisión, actor, lado, versión, instante servidor, método de autenticación y referencia verificable al contenido. Reintentos idempotentes y control de concurrencia. No trasladar una manifestación a una versión diferente; no mutar en GET ni por abrir un enlace de aviso.
- Desacuerdo no bloquea marcajes, no es renuncia y no cambia horas por sí solo. Mostrar motivo y vía de aclaración; conservar actuación, resolución y cualquier revisión posterior. Si el contenido cambia, generar una nueva versión con ambas posiciones inicialmente pendientes; conservar las decisiones y contenido de la anterior. Si no cambia, no duplicar versiones sólo para ocultar un desacuerdo. Cambios de manifestación sobre la misma versión, si son admisibles, deben registrarse como nuevas actuaciones, no sobrescribir evidencia. Definir política con revisión jurídica y técnica.
- Distinguir estado agregado de dos manifestaciones válidas, acuerdo bilateral sobre contenido, clasificación laboral y valor jurídico. No afirmar firma electrónica avanzada, prueba plena automática, formato oficial ni certificación STPS. El número de reportes bilaterales en la bandeja es una métrica de revisión, no de cumplimiento normativo.

```mermaid
flowchart TD
 A[Preparar reporte y fuentes] --> B{Faltantes materiales?}
 B -- Si --> C[Revisar incidencias y conservar borrador]
 C --> A
 B -- No --> D[Publicar version identificada]
 D --> E[Manifestacion patronal]
 D --> F[Manifestacion personal]
 E --> G[Estado por lado sobre la misma version]
 F --> G
 G --> H{Discrepancia o captura tardia?}
 H -- No --> I[Consultar y exportar con permisos]
 H -- Si --> J[Revisar evidencia y recalcular]
 J --> K{Cambio de contenido?}
 K -- No --> I
 K -- Si --> L[Conservar version anterior y publicar nueva]
 L --> E
 L --> F
```

## 4. Exportación y acceso histórico

Propuesta inicial: CSV, documento imprimible y manifiesto de integridad, con referencias completas a fuentes, versiones de cálculo y manifestaciones. El diseño del documento es una vista resumida con anexo, no un PDF definitivo ni una constancia oficial. Permitir exportar por entidad, centro, relación, periodo y versión, respetando alcance. Agregados de gestión no sustituyen reportes individuales. No prometer compatibilidad con un formato oficial aún no validado. Incluir fecha de generación, fecha de corte, versión del reporte, estados de manifestación al corte y versión/huella de cada artefacto. Las manifestaciones históricas se conservan por versión; un archivo ya generado no cambia silenciosamente si se registra una decisión posterior. Distinguir contenido reproducible del reporte y estado de manifestaciones al momento de exportar.

Generar exportaciones extensas por cola si se aprueba esa arquitectura, con autorización al solicitar, al procesar y al descargar; si cambia la autorización, denegar, sin exponer contenido ni metadatos ajenos. Entrega privada autenticada, enlaces no públicos, no-store, expiración de archivos temporales, registros de auditoría mínimos, neutralización de fórmulas CSV y validación de entradas. La integridad mediante hash no demuestra por sí sola autenticidad jurídica. No introducir coordenadas exactas, credenciales, tokens, ni datos personales ajenos en documentos, logs o manifiestos. No prometer que la cuenta suspendida puede descargar mediante un bypass: definir acceso de salida y canal de entrega autorizada conforme a privacidad, conservación y 5.15. La baja laboral no cancela la cuenta global ni borra historia.

## 5. Pruebas de aceptación candidatas

1. Borrador incompleto: no mostrar total ni cierre definitivo; verificar visibilidad de faltantes. La regla exacta de publicación provisional queda pendiente.
2. Publicar v1 deja las dos manifestaciones pendientes. Confirmar cada lado sólo por su actor y permiso sobre esa versión; doble rol, otro tenant, rol revocado, cookie laboral y captura asistida denegados.
3. Acuerdo de un lado y silencio del otro; desacuerdo explícito; acuse sin conexión o respuesta perdida; ninguna aceptación tácita ni bloqueo de checado. Reintentos idempotentes y servidor como autoridad de confirmación.
4. Ajuste, revisión de pausa o recepción tardía que cambie contenido: v2 nueva, v1 preservada con decisiones previas; conflicto de versión/revisión, publicación concurrente, revocación de autoridad y fallo de cálculo sin éxito falso. Probar también recepción tardía sin cambio de contenido.
5. Acceso íntegro a datos propios, detalle por día, relación histórica, distintos empleadores, zona y cruce de medianoche. Separar manifestación, cálculo, clasificación y ajuste.
6. Exportación reproducible de una versión histórica; permisos en solicitud/cola/descarga, archivo caducado, aislamiento, no-store, CSV injection, auditoría y manifiesto coherente; pruebas con varias versiones y estados de confirmación posteriores a generación. No realizar exportación real de datos de producción para validar diseño.
7. Responsive 320/390, tablet/escritorio, teclado, foco, lectores de pantalla, zoom, textos extensos y estados sin depender del color. Las vistas estáticas no acreditan estas pruebas. Confirmar identidad visual real y recursos oficiales de Acerca antes de implementación.

## 6. Entrega y pendientes

Se generaron y renderizaron los 19 SVG; las láminas muestran escenarios estáticos. Se revisaron las composiciones, tamaños básicos de textos y botones, coherencia de las sumas y se añadió la pantalla de detalle diario revisado. El manifiesto `ux/mockups/reportes_confirmacion/manifest_mockups_06.json` registra los archivos, dimensiones y SHA-256. Logo temporal raster heredado de los lotes anteriores; sustituir por activo original. La navegación interna, autenticación reciente, estados, política provisional, formatos y permisos detallados requieren aprobación técnica. No se revisó nueva normativa ni se certifica cumplimiento. No se modificaron archivos anteriores, datos, código, bases, VPS ni trabajo de Codex.

Próximo lote: privacidad, auditoría y seguridad (consentimientos/avisos cuando correspondan, facultades, dispositivos, evidencias y acceso de salida), seguido de configuración comercial. No implementar funciones ni adelantar fases por recibir este paquete.
