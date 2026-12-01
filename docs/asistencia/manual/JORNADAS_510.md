# Consultar jornadas y entender resultados — 5.10

29/11/2026. **Disponible sólo en implementación local de revisión. No publicado en DEMO.** DEMO conserva esquema 84. Las capturas usan Constructora Horizonte y personas ficticias; no representan información laboral real.

## Responsable autorizado

1. Abrir Control de asistencia → Jornadas. Se necesita facultad expresa de consulta sobre la relación completa; un rol comercial o una terminal no la concede.
2. Elegir trabajador/relación y, opcionalmente, fecha operativa. «Consultar» sólo lee resultados existentes. Si no aparecen resultados, no significa ausencia.
3. Abrir «Actualizar cálculos», elegir trabajador y pulsar «Actualizar cálculo». Requiere facultad específica. Repetir sin hechos nuevos conserva la misma versión; no cierra jornadas ni modifica marcajes.
4. Pulsar «Ver jornada». Revisar el estado, tiempo transcurrido, descansos cerrados y resta técnica. Abrir el detalle del descanso y cada episodio cuando sea necesario.

[Lista local de jornadas, 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Interpretar los cuatro conceptos

- **Previsto:** horario y descanso programados conservados por 5.09 cuando se registró la entrada. No reemplazan una hora faltante.
- **Registrado:** hechos recibidos con sus comprobantes. Una declaración pendiente de revisión se distingue y no se suma como tiempo aplicado.
- **Calculado:** segundos entre entrada/salida, suma de descansos cerrados y diferencia técnica. Restar descansos no determina si son remunerados.
- **Reconocido:** todavía no disponible. Consultar un resultado o registrar un evento no significa aceptarlo por las partes.

### Descanso fijo — ejemplo Glop ficticio

Previsto 08:00–18:00 y descanso 14:00–16:00. Registrado 14:10–16:05: descanso de 1 h 55 min, regreso 5 min después de lo previsto. Transcurrido 10 h; resta técnica 8 h 05 min. No se deducen automáticamente las dos horas programadas ni se produce un descuento.

[Resultado fijo local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

### Acumulativo y nocturno — ejemplo Grupo Talento ficticio

La misma fecha operativa puede tener varios episodios. En el ejemplo, uno antes del turno y otro 22:00–06:00; descansos de 20 + 50 min consumen 70 de una bolsa prevista de 60. Exceso informativo: 10 min. El cambio de obra o medianoche no reinicia el contexto de una jornada abierta. Un regreso siempre sigue siendo un hecho registrable.

[Bolsa acumulada local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Jornada incompleta e incidencias

Una entrada sin salida o un descanso sin regreso mantiene el estado incompleto. «Sin determinar» no equivale a cero. El detalle puede mostrar una estimación a una hora de observación explícita; no es una salida registrada ni un resultado completo. No aparece una bolsa definitivamente disponible si falta el contexto o hay un intervalo abierto.

Una salida declarada durante descanso activo conserva la declaración pendiente y su motivo; no cierra el estado válido. No intentes regularizarla inventando otro marcaje. La gestión de solicitudes y ajustes 5.11 todavía no está disponible; mantener la evidencia y solicitar revisión por el canal organizacional vigente.

[Jornada incompleta local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Línea temporal, diferencias e historia

Cada episodio muestra entrada/salida y línea temporal, con obra, punto y modalidad personal/PIN/asistida. La actuación asistida identifica al autor y no se presenta como aceptación del trabajador. Los intervalos fuera de horario aparecen como «por revisar», sin clasificación automática de horas extraordinarias.

En «Diferencias e intervalos» el signo negativo significa anterior al horario. El límite exacto de una tolerancia está incluido; superarlo un segundo queda fuera, conservando ambos instantes reales. Las tolerancias no redondean ni recortan tiempos.

[Línea temporal local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

Abrir «Versiones y evidencia original» sólo si se necesita consultar historial o comprobantes. Una versión antigua sigue conservada. Si cambian los hechos de esa jornada, se indica que hay información posterior. El administrador no administra números de versión ni publicaciones manuales.

[Evidencia versionada local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Trabajador

Iniciar sesión personal → Mis organizaciones / Mi expediente → organización autorizada → Mis jornadas. Consultar la relación/fecha y su detalle. La cookie de checado o un PIN en kiosco no permiten abrir estos resultados. La consulta propia puede conservarse históricamente cuando exista autorización; no permite leer a otros empleados.

## Todavía no disponible

Resolución de aclaraciones, ajustes admitidos, corrección del estado operativo, revisión bilateral, permisos y bolsa compensatoria. No hay nómina, sanciones, descuentos ni clasificación remunerada. El prototipo IndexedDB es una prueba sintética aparte, no una opción para checar offline.
