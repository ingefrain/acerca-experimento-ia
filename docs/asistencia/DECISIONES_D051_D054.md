# ACERCA Asistencia — Adenda de decisiones D-051–D-054

**Fecha de referencia:** 28-11-2026. **Estado:** decisiones de producto confirmadas por el propietario. Diseño técnico aún no aprobado. Destino: `docs/asistencia/DECISIONES_D051_D054.md`.

## Decisiones aprobadas

| ID | Decisión | Impacto |
|---|---|---|
| D-051 | Crear plantillas de horarios reutilizables y permitir excepciones individuales con vigencia. | RF-HOR-001/003, FL-02/20, UI-HOR-001; versiones y asignaciones temporales. |
| D-052 | Tolerancia de entrada y salida configurable por empresa u horario, conservando siempre la hora real del marcaje. | RF-HOR-002, RF-JOR-001/003, FL-20/11, UI-HOR-001 y UI-JOR-001; clasificación de incidencias sin alterar tiempos. |
| D-053 | Registrar el tiempo real, identificar posibles horas extraordinarias y permitir su revisión y clasificación. | RF-JOR-001/002/003, RF-INC-001, FL-20/11/13, UI-JOR-001/002; candidatos y resolución documentada. |
| D-054 | Permitir un registro opcional de cambio de obra sin cerrar la jornada. | RF-CEN-002, RF-JOR-002, FL-29, UI-CEN-004; conservar continuidad de jornada y bolsa de descanso. |

D-020 (horarios fijos y nocturnos), D-021/034 (confirmación bilateral sobre versión exacta), D-031 (obras asignadas o cualquier obra permitida según política), D-032 (descanso fijo y flexible acumulativo) y D-044–047 (Web Push, terminal portátil y offline del residente) se mantienen. No reinterpretar D-050 como autorización de recuperación ni vinculación laboral automática universal.

## Criterios derivados propuestos

- Plantillas publicadas, asignaciones, excepciones y políticas con vigencia; no sobrescribir histórico. Distinguir borrador, versión vigente y retirada. Una excepción aprobada afecta sólo su intervalo; impedir solapamiento ambiguo. Propuesta de precedencia: excepción individual vigente > asignación de plantilla vigente > valor de empresa cuando exista. La política legal no puede ser anulada por una configuración empresarial. Los detalles de precedencia y frontera de día/semana requieren diseño técnico.
- Tolerancias separadas de entrada y salida; por defecto se hereda política empresarial y la plantilla puede especificar valores. No redondear ni cambiar el instante original, ni recortar minutos efectivos o extraordinarios. Retardo y hora extra son conceptos diferentes; no autorizar descuentos automáticos. Umbrales y reglas por definir con responsables laborales.
- Clasificar posibles horas extra a partir de hechos, descansos computables, reglas vigentes, distribución y acumulado; revisión con motivo, actor y versión. Un horario excedido no equivale necesariamente a hora extraordinaria reconocida ni un horario programado prueba trabajo. No omitir tiempo no autorizado.
- Cambio de obra opcional con selección de destino autorizado y registro explícito. No cerrar/reabrir jornada, duplicar tiempo, resetear bolsa de descansos ni exigir un nuevo marcaje de entrada. Conserva centro en cada evento y procedencia. Sin registro de traslado, los marcajes posteriores pueden identificar otra obra según política; no inferir ruta ni duración de traslado. Contingencia offline sujeta a paquete válido del residente y conciliación posterior.
- Cambio retroactivo de plantilla o llegada de captura tardía produce nueva versión calculada/reconocida, no nueva hora original. Si un reporte confirmado cambia, nueva versión y ambas manifestaciones de nuevo; conservar anteriores.

## Consolidación local

Esta adenda es aditiva para evitar sobrescribir los cambios documentales que Codex ya realizó en el repositorio. Al cerrar la actividad autorizada, incorporar D-048–050 si faltan y D-051–054 en `REGISTRO_DECISIONES.md`. Actualizar RF-HOR-001/002/003, RF-DES-001/002, RF-JOR-001/002/003, RF-CEN-002, RF-INC-001 y sus criterios sin renumerar; extender FL-20/29 y los casos vinculados de FL-02/11/13/14/15. Revisar la matriz de permisos e inventario de pantallas con `02_WIREFRAMES_HORARIOS_JORNADAS.md`. No reemplazar el Plan Maestro ni los documentos actualizados por Codex.

DA-01A está cerrado localmente según el informe del 28-11-2026: PostgreSQL 18.6, 98 pruebas/1.394 aserciones, regresión SQLite 33/600; sin publicación ni ensayo en PostgreSQL 14. DA-01B es propuesta técnica pendiente de implementación al corte de esta adenda. Estos requisitos no autorizan desarrollar horarios, modificar esquemas ni desplegar. La programación se asignará a 5.09–5.14 conforme al Plan Maestro.
