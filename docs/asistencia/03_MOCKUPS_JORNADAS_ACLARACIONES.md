# CHECADOR ACERCA — Mockups 05: jornadas, incidencias y aclaraciones

**Fase 03 · Versión 0.1 · 28-11-2026**  
**Estado:** propuesta visual estática para revisión del propietario. No autoriza implementación, cambios de reglas laborales, migraciones ni publicación.  
**Destino:** `docs/asistencia/03_MOCKUPS_JORNADAS_ACLARACIONES.md` y `docs/asistencia/ux/mockups/jornadas_aclaraciones/`.

## 1. Objetivo, fuentes y alcance

Continuación de los lotes 01–04. Se reutilizan los tokens de `ux/mockups/checado_movil/tokens_propuesta.json`, la navegación administrativa de los lotes 03–04 y el encabezado del portal personal. Referencias consultadas: `00_PLAN_MAESTRO.md`, `01_ESPECIFICACION_REQUISITOS.md` V05, `02_INVENTARIO_PANTALLAS.md` V05, `02_WIREFRAMES_HORARIOS_JORNADAS.md`, `DECISIONES_D051_D054.md`, `02_WIREFRAMES_ACLARACIONES_REPORTES.md`, `03_MOCKUPS_PERSONAL_HORARIOS.md` y los SVG de referencia de los lotes anteriores. Se conserva D-056 (revelación progresiva). El dominio laboral de 5.02 se validó localmente; los marcajes, cálculos, incidencias y aclaraciones son funcionalidades previstas (5.06, 5.09–5.11 y consulta propia 5.13). No se declaran publicadas ni comercialmente disponibles. Las confirmaciones bilaterales y exportaciones completas se desarrollarán visualmente en el lote 06.

Los nombres, folios, relaciones, fechas, horarios, centros y datos son ficticios. Las pantallas muestran variantes ilustrativas, no el expediente de una persona real ni una cronología integral de la constructora. El ejemplo de salida omitida ACL-028 se mantiene coherente entre bandeja, solicitud, revisión, ajuste y nueva versión. Las variantes de conflicto, rechazo y desacuerdo no se interpretan como parte de esa misma operación exitosa. No se recopilan datos de CPQ ni se fijan sus políticas. La tipografía y el logo raster proceden de los lotes previos; usar el activo oficial y tokens reales en implementación.

## 2. Inventario y trazabilidad

12 SVG escritorio (1440 × 920), 7 SVG móviles (390 × 844), 5 láminas PNG. Conservar los IDs funcionales UI-JOR-001/002 y UI-ACL-001/002; las variantes no crean rutas ni permisos nuevos. El listado v02 amplía el mockup de equipo del lote 03; ambos se conservan. Los demás archivos son nuevos, sin sustituir wireframes. Manifiesto de dimensiones y SHA-256: `ux/mockups/jornadas_aclaraciones/manifest_mockups_05.json`.

| Archivo SVG | Propósito | Referencias / etapa |
|---|---|---|
| UI-JOR-001_v02_mockup_lista.svg | Filtros y estados de datos, por relación y fecha laboral | RF-JOR-001/002/003, RF-INC-001; FL-11/20; 5.10 |
| UI-JOR-001_v01_mockup_detalle.svg | Eventos originales, traslado, cálculo condicionado | RF-HOR-002, RF-JOR-001/002/003; D-052/053/054; 5.10 |
| UI-JOR-001_v01_mockup_incompleta.svg | Salida omitida, intervalo indeterminado | RF-MAR-002, RF-INC-001; FL-11; 5.10/5.11 |
| UI-JOR-001_v01_mockup_nocturna.svg | Fecha laboral y cruce de medianoche | RF-JOR-002/003; D-020; 5.09/5.10 |
| UI-JOR-001_v01_mockup_incidencias.svg | Bandeja de omisiones, GPS, descanso abierto y conciliación | RF-INC-001, RF-OFF-004; FL-11/18/28; 5.11 |
| UI-ACL-002_v01_mockup_bandeja.svg | Solicitudes y estados de revisión | RF-ACL-001; FL-12/13; 5.11 |
| UI-ACL-002_v01_mockup_resolucion.svg | Resolución motivada y contexto original | RF-ACL-001, RF-AUD-001/002; FL-13; 5.11 |
| UI-ACL-002_v01_mockup_revision_ajuste.svg | Comparar original y propuesta; confirmar explícitamente | RF-ACL-001, RF-JOR-001; FL-13/20; 5.11 |
| UI-ACL-002_v01_mockup_rechazada.svg | Negativa motivada, sin ajuste ni borrado | RF-ACL-001; FL-13; 5.11 |
| UI-ACL-002_v01_mockup_conflicto.svg | Revisión obsoleta; recarga y nueva revisión | RF-ACL-001, RF-AUD-002; FL-13; 5.11 |
| UI-JOR-001_v01_mockup_computabilidad.svg | Evidencia y revisión de pausa computable | RF-JOR-001/003; D-053; 5.10 |
| UI-JOR-001_v01_mockup_recalculada.svg | Cálculo v2 con ajuste independiente y v1 conservada | RF-JOR-001, RF-ACL-001, RF-AUD-001; FL-13/20; 5.10/5.11 |
| UI-JOR-002_v01_mockup_historial.svg | Historial propio por periodo y estado | RF-REP-001; FL-15/16; 5.13 |
| UI-JOR-002_v01_mockup_detalle.svg | Jornada propia incompleta y acceso a aclarar | RF-REP-001, RF-ACL-001; FL-12/15; 5.11/5.13 |
| UI-ACL-001_v01_mockup_solicitud.svg | Declarar hora omitida y motivo, evidencia opcional | RF-ACL-001; FL-12; 5.11 |
| UI-ACL-001_v01_mockup_pendiente.svg | Acuse de solicitud, no de marcaje | RF-ACL-001; FL-12; 5.11 |
| UI-ACL-001_v01_mockup_seguimiento.svg | Resultado motivado y ajuste separado | RF-ACL-001, RF-REP-001; FL-13/15; 5.11/5.13 |
| UI-ACL-001_v01_mockup_desacuerdo.svg | Nueva manifestación sobre resolución rechazada | RF-ACL-001; FL-12/13; 5.11 |
| UI-JOR-002_v01_mockup_ajuste.svg | Detalle propio recalculado, original y ajuste visibles | RF-REP-001, RF-ACL-001; FL-15; 5.13 |

## 3. Semántica del cálculo y de los estados

- La unidad de cálculo es la relación laboral y su fecha laboral, según las reglas/versiones vigentes. No sumar personas dos veces por traslado, ni asumir que el centro actual equivale a presencia física. Para jornadas nocturnas conservar instante UTC, zona, offset, fecha laboral y corte semanal. La consulta de equipo aplica filtros por relación/entidad/centro y facultades efectivas; los seis renglones de ejemplo son seis pares relación/fecha, no necesariamente seis personas únicas. Tres tienen inicio y fin, dos incompletas y una sin registros; ninguna de estas categorías acredita conformidad bilateral, presencia, falta, salario ni sanción.
- Separar horario programado, eventos originales (incluidos cambios de contexto), intervalo observado, pausa observada, tiempo no computable, tiempo computable calculado, clasificación y tiempo reconocido. Cuando falten datos, mostrar indeterminado o pendiente; nunca sustituir el dato por la hora prevista, restar el descanso programado ni truncar tiempo extraordinario. No calcular horas extraordinarias definitivas sin contexto semanal y reglas aprobadas. No se diseña un motor de nómina.
- Ejemplo Ana: 07:02–17:00 = 598 min (9 h 58 min). Descanso observado 13:00–14:00 = 60 min. Si toda la pausa es no computable, el resultado sería 538 min (8 h 58 min); si toda computa, 598 min; si sólo parte no computa, el resultado intermedio correspondiente. Ninguno de esos resultados se afirma como tiempo legalmente reconocido. El cambio de obra 10:25 es un evento de contexto y no abre/cierra la jornada ni reinicia el descanso. Conservar folios, método, centro/asignación y política aplicada.
- Ejemplo nocturno: 24 nov 22:00–25 nov 06:00, 480 min de intervalo observado. Ausencia de pausa registrada no demuestra su existencia ni inexistencia. No se califica la duración como legal. El día civil cambia, no se cierra la jornada automáticamente. 
- Ejemplo Luis: tres originales (entrada 07:04, inicio de pausa 13:00 y regreso 14:00). Sin salida original, intervalo indeterminado. Declaración de salida 16:55 el día 25, recibida el 26. Después de comprobar evidencia y aprobar el ajuste separado AJ-028, intervalo reconstruido 591 min (9 h 51 min). Si la pausa completa fuera no computable, 531 min (8 h 51 min). La versión calculada v2 queda pendiente de clasificación/tiempo reconocido; v1 conserva la omisión. La hora declarada no se convierte en hora de captura del servidor. El reconocimiento de un ajuste no es reconocimiento de la jornada completa.
- La pantalla de revisión de computabilidad propone opciones pendiente, íntegramente computable, no computable o parcialmente computable. La opción parcial requiere revelar campos de intervalo/duración y validación de evidencia y reglas; esa variante no se maqueta aquí. No dar discreción arbitraria de cambiar el cómputo contra la regla aplicable. La autoridad, documentación, precedencia, restricciones y política de clasificación deben cerrarse en 5.10/5.11. La pantalla muestra estado pendiente, no una decisión legal aprobada.
- Incidencia de GPS, falta de contacto, descanso abierto, secuencia inválida, omisión o intento no acreditado no equivalen a ausencia. Distinguir evidencia recibida de cola local desconocida. Una identidad inválida no crea un evento atribuido por inferencia. Una captura diferida recibida debe pasar conciliación conforme a AT-OFF-01; nunca usar hora local como hora confirmada del servidor. El lote 02 contiene el recorrido offline, que no se sustituye.

## 4. Flujo de aclaración y ajuste

```mermaid
flowchart TD
 A[Empleado autenticado consulta jornada propia] --> B[Declara discrepancia u omisión]
 B --> C[Servidor recibe solicitud con folio]
 C --> D[Responsable autorizado revisa evidencia]
 D --> E{Versión y permisos vigentes?}
 E -- No --> F[Conflicto: recargar sin modificar]
 F --> D
 E -- Sí --> G{Resolución motivada}
 G -- Rechazar --> H[Conservar resolución sin ajuste]
 G -- Reconocer --> I[Crear ajuste independiente y recalcular]
 I --> J[Conservar versión anterior y nueva]
 H --> K[Notificar y mostrar resultado]
 J --> K
 K --> L[Consulta propia o desacuerdo posterior]
 L --> M[Reporte versionado y confirmaciones independientes en fase 5.12]
```

- La sesión personal (no la cookie laboral ni el PIN de kiosco) habilita consulta y solicitud propias. Referenciar empleado, relación, fecha y evento si existe; la hora de omisión se declara con fecha y zona. El campo de evidencia opcional puede ser texto o referencia; cualquier archivo privado requiere diseño de acceso, límites, validación y retención separado. No exigir fotografías ni datos sensibles innecesarios.
- Los estados pendiente/en revisión/resuelta con ajuste/rechazada y el desacuerdo posterior son propuestas de UX; no crear catálogos de estado ni permisos automáticamente. Permitir retirar antes de resolver sólo si se aprueba el contrato técnico. El acuse de solicitud confirma recepción, no conformidad ni registro de salida. Las notificaciones no equivalen a lectura/acuerdo.
- La resolución exige alcance vigente, facultad expresa, revisión esperada, actor, motivo y evidencia mínima según operación. Conservar evento original append-only; un ajuste tiene identidad, procedencia, fecha declarada y fecha de resolución, y se referencia desde una versión de cálculo. Revisión obsoleta o autoridad revocada: no mutar; recargar sin sobrescribir. Reintentos idempotentes. El ajuste, su resolución y recálculo deben ser atómicos o usar proyección transaccional durable. Si falla recálculo, exponer estado pendiente, no presentar nueva versión como definitiva.
- Una negativa no modifica originales y puede ser objeto de desacuerdo documentado como actuación adicional. No confundir esta manifestación con la confirmación de reporte D-034. Ni desacuerdo ni silencio bloquean futuros marcajes. La aprobación de la aclaración no implica conformidad de trabajador/empleador; publicar una versión tampoco. Si cambia el contenido de un reporte ya publicado, conservar la versión previa y ambas manifestaciones y solicitar manifestaciones nuevas sobre la versión sustituta. El lote 06 desarrollará esas pantallas.

## 5. Facultades y experiencia

El administrador/RH consulta sólo entidades y relaciones autorizadas; la capacidad de resolver, reconocer tiempos, consultar historia o exportar es independiente de la lectura de equipo. El residente sólo opera en alcance delegado y vigencia expresa. No conceder bypass a un rol comercial, administrador general o superadministrador por inferencia. La cuenta personal consulta únicamente su expediente asociado y autorizado, incluso histórico según política. No exponer otras personas ni información de auditoría interna innecesaria. Mantener D-056: datos críticos, omisiones, estados de revisión, evidencia y acciones habituales visibles; referencias opcionales y reglas detalladas mediante expansión identificada. Mostrar valores completos y folios en la implementación, zona y versión aplicadas; no depender de colores. Conservar navegación y estilos oficiales de Acerca; el mockup no amplía el menú exterior ni determina rutas finales.

## 6. Criterios de aceptación para futuras fases

1. Entrada/salida y pausa completas, omisión de inicio o fin, descanso abierto, ausencia de registros, traslado, turno nocturno, hora local diferida y cambios de política.
2. Cómputo reproducible de versiones, descanso computable/no computable/parcial/indeterminado, acumulado semanal, tolerancia sin redondeo y posibles extraordinarias sin clasificación arbitraria.
3. Solicitud autenticada propia; sin cuenta o sesión ofrecer vía asistida autorizada sin fingir autoría. Bloquear consulta/mutación cruzada entre relaciones o tenants, cookies laborales insuficientes y facultad revocada.
4. Omisión y corrección de evento existente; conservar originales, folios, ajustes y motivos; idempotencia, concurrencia, revisión obsoleta, reintento y fallo del recálculo. Rechazo sin ajuste y desacuerdo independiente.
5. No presentar confirmación tácita; nueva versión de reporte y nuevas manifestaciones si cambia contenido. Separar fecha del evento, fecha declarada y recepción, fecha de solicitud y resolución.
6. Probar móvil 320/390 px, tablet/escritorio, zoom, navegación por teclado, foco y lector de pantalla; validar estados sin color, mensajes completos, acciones de regreso/cancelación y cambios de contexto. Las láminas no acreditan estas pruebas funcionales.

## 7. Evidencia y límites

Se generaron 19 SVG, cinco PNG, este documento y un manifiesto. XML y renderizado por SVG comprobados, dimensiones y límites horizontales/verticales básicos de los textos generados revisados; se inspeccionaron las láminas y corrigió el solapamiento del formulario de conflicto. Se añadieron revisión de computabilidad, jornada recalculada y consulta personal de ajuste. Los SVG son editables/importables a Figma (logo temporal raster integrado), no un prototipo funcional ni una prueba de accesibilidad o conformidad legal. Las políticas de clasificación, estados, evidencia y facultades son propuestas a validar; los ejemplos numéricos no prescriben jornadas ni acreditan horas extra. Sin cambios a archivos anteriores, código, datos, bases ni infraestructura. Próximo lote: reportes, exportación y confirmación bilateral sobre la misma versión.
