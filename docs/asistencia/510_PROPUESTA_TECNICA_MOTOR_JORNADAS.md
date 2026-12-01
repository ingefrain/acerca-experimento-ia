# 5.10 — Motor de jornadas: propuesta técnica

29-11-2026. Propuesta histórica **aprobada e implementada localmente** mediante el encargo posterior de 5.10. La descripción siguiente conserva el diseño de origen; el contrato concreto, decisiones y pruebas están en [510_IMPLEMENTACION_MOTOR_JORNADAS.md](510_IMPLEMENTACION_MOTOR_JORNADAS.md). No implica publicación ni cálculos remunerados.

## 1. Tres capas que deben permanecer separadas

1. Hechos registrados: originales de `labor_attendance_commands`, recibos, autoría/modalidad de terminal, evidencia geográfica y declaraciones pendientes. Inmutables; recepción UTC distinta de hora declarada.
2. Resultado calculado: interpretación versionada de esos hechos, política de cálculo explícita, contexto de horario 5.09 y advertencias. Reproducible; no significa pago ni aceptación.
3. Tiempo reconocido: versión que las partes revisaron y, en su caso, confirmaron por mecanismos posteriores autorizados. No se deduce de un checado, de un PIN o de la actuación asistida del residente.

No introducir sanciones, descuentos, clasificación remunerada de descansos, nómina ni reglas jurídicas por defecto. Los ejemplos siguientes son aritmética técnica con datos ficticios.

## 2. Entradas del cálculo

Unidad: organización + relación laboral + contexto de jornada/entrada de origen; nunca centro físico ni cuenta global. Incluir contexto histórico de horario, zona IANA, fecha operativa aprobada, política y versión de cálculo, secuencia estable de originales y conjunto explícito de ajustes autorizados (futuros).

Usar eventos `applied` para una proyección inicial. Conservar `pending_review`, rechazos técnicos e incertidumbre geográfica como advertencias y referencias; no sumarlos silenciosamente como horas acreditadas ni considerarlos ausencias. Una muestra “interior” expresa compatibilidad, no prueba legal de presencia. Si un ajuste posterior admite otra secuencia, generar nueva versión del resultado.

## 3. Algoritmo candidato determinista

- Congelar IDs/digests y versión de contexto al comenzar. Orden primario de hechos online: secuencia persistida; hora servidor preservada. La admisión offline futura conserva recepción distinta y requiere conciliación antes de usarse como cronología efectiva.
- Abrir episodio por entrada válida, mantenerlo hasta salida real. Medianoche, duración y cambio de obra no generan cierre.
- Emparejar cada inicio de descanso con su regreso válido; permitir múltiples pares. Jornada abierta y descanso abierto producen intervalos incompletos, no un total definitivo.
- Duración transcurrida registrada de episodio cerrado: diferencia entre instantes UTC de entrada/salida. Descanso cerrado registrado: suma de intervalos reales, sin solapar ni duplicar. “Tiempo excluyendo descansos registrados” puede ser una magnitud técnica opcional, **no tiempo remunerado**.
- Mostrar por separado intervalos abiertos estimados a una hora de observación explícita. No persistir el reloj cambiante como resultado final ni inventar extremos.
- Previsto: horario/contexto 5.09. Fijo: intervalo programado y diferencia frente al regreso real; flexible: bolsa por fecha operativa y consumo acumulado. Sin descanso programado: registrar descansos reales, saldo no aplicable.
- La bolsa de un mismo día operativo se comparte entre episodios compatibles según 5.09; un traslado no la renueva. Programación indeterminada: conservar hechos y saldo indeterminado. No elegir turno por proximidad.
- Tolerancias: parámetros de comparación versionados y aprobados; informar desvío bruto y comparación técnica. No redondear ni reducir duración automáticamente. Eventos exactamente en el umbral deben tener regla inclusiva documentada.
- Posible tiempo fuera de horario: diferencia entre intervalos registrados y previstos, etiquetada “fuera de horario, por revisar”. **No convertirla automáticamente en horas extraordinarias reconocidas**.
- Validar datos de zona/offset y cambios de horario; duración en instantes, presentación en zona histórica. Horas locales ambiguas o inexistentes no se normalizan en silencio.

## 4. Modelo candidato (sin DDL)

| Tabla conceptual | Responsabilidad |
|---|---|
| `labor_calculation_policy_versions` | Algoritmo/parámetros, vigencia, autor, digest. Sin fórmulas monetarias. |
| `labor_journey_result_versions` | Organización/relación/origen, número de versión interno, `input_digest`, política/algoritmo, contexto 5.09, estado completo/incompleto/conflicto, métricas tipadas y hora de observación. Único por digest de entradas y algoritmo. |
| `labor_journey_result_inputs` | IDs de originales, evidencias y ajustes que sustentan cada resultado. FK compuesta por tenant/relación. |
| `labor_journey_findings` | Extremo omitido, secuencia incompatible, ubicación incierta, tolerancia, exceso, programación desconocida; severidad informativa y resolución referenciada. |
| Ajustes y confirmaciones posteriores | Registros separados e inmutables ligados al digest exacto de resultado. Diseño definitivo de sus permisos y bilateralidad fuera del cálculo inicial. |

No modificar `labor_attendance_streams` desde el calculador. No escribir eventos automáticos en los originales. Reutilizar `ScheduleProjection` para contexto y bolsa informativa; extraer funciones puras compartidas cuando se implemente, evitando dos interpretaciones incompatibles.

## 5. Versionado, concurrencia y permisos

Procesar relación por relación; lock/acuerdo de revisión acotado, nunca bloquear toda organización. Si cambia la revisión de entradas durante el cálculo, descartar el candidato derivado y recalcular. Guardar versión + referencias + digest en una transacción, idempotente por conjunto de entradas/algoritmo. Un resultado posterior no elimina el anterior.

Facultades candidatas separadas: consultar resultados dentro del alcance; ejecutar/recalcular; proponer ajuste; revisar ajuste; confirmar personalmente. No otorgarlas por ser administrador comercial. Residente sólo ve centros/empleados delegados; una relación que se mueve entre obras exige decidir explícitamente qué subconjunto puede consultar. El trabajador consulta sus resultados, sin acceso a expedientes ajenos. El cálculo no confiere poder de aceptar por el trabajador.

Una versión confirmada no se sobrescribe. Un hecho tardío o ajuste crea otra versión, muestra diferencias y deja la anterior identificada como histórica; cualquier nueva confirmación se vincula al nuevo digest. La confirmación de responsable y trabajador debe ser independiente de la creación del ajuste; no inferirla del uso de terminal ni del recibo de privacidad.

## 6. Interfaz propuesta

Dentro de Control de asistencia: “Jornadas” (aún inexistente). Lista breve con persona, fecha operativa, previsto, registrado, descansos y estado de revisión. Detalle progresivo: línea temporal de hechos con lugar/autor real, comparación con lo previsto, explicación de cada métrica, incidencias, versiones y futuras manifestaciones de las partes. Siempre mostrar “incompleto” cuando falte un extremo. Sin totales monetarios, colores punitivos ni etiqueta automática de ausencia.

En el teléfono del trabajador, conservar estado y botones prioritarios del checador. El resumen 5.09 sigue siendo informativo; el cálculo detallado pertenecerá a una pantalla aparte. No bloquear un regreso por exceso ni una salida real por desviación del horario.

## 7. Aceptación con datos ficticios

| Caso | Resultado técnico esperado |
|---|---|
| Glop ficticio, 08–18, fijo 14–16, real 14:10–16:05 | Previsto fijo 120 min; real 115 min; regreso 5 min después del previsto. No inferir descuento ni tiempo pagado. |
| Talento ficticio, flexible 60, reales 20 + 50 min | Consumo 70, exceso informativo 10; regreso permitido; hechos y cálculo separados. |
| Sin descanso programado, descanso real 15 min | Intervalo conservado; saldo no aplicable; sin clasificación remunerada. |
| 22–06, regreso después de medianoche, traslado | Mismo episodio/contexto y fecha operativa de entrada; suma de descansos sin reinicio. |
| Entrada anticipada en día de turno nocturno | Programación del día conservada, fuera del intervalo; no reasignar por proximidad. |
| Nueva entrada fuera del turno nocturno anterior | No adjudicarla automáticamente a ese turno. Incertidumbre explícita cuando corresponda. |
| Jornada abierta de 30 horas | Incompleta hasta salida real; ninguna salida fabricada. |
| Salida sin entrada o descanso sin regreso | Hallazgo y datos incompletos; no suplir hora prevista. |
| Mismo UUID reintentado | Un original y un resultado idempotente por digest. |
| PIN/asistida/personal con misma relación | Un cálculo, modalidades/autoría conservadas. |
| Discrepancia geográfica | Declaración visible pendiente; no ausencia automática ni presencia certificada. |
| Offline tardío sobre versión ya confirmada | Conciliación previa, nueva versión y nuevas confirmaciones; original intacto. |
| Tenant o empleado ajeno | Sin lectura ni recálculo fuera de alcance. |
| Dos recálculos y nueva marca concurrente | Una versión por digest; revisión coherente, sin perder ninguna marca. |
| Cambio de política/horario | Reproducir historial con sus versiones; comparar nueva interpretación sin reescribirlo. |
| Cambio DST, reloj local ambiguo y zona distinta | Duración por UTC, presentación contextual e incertidumbre preservada. |

## 8. Puerta para implementación posterior

Aprobar fórmula y nombres de cada magnitud técnica, estrategia de períodos abiertos, tratamiento de contexto indeterminado, permisos de consulta para residentes que cambian de obra, y separación entre recálculo, ajustes y confirmación bilateral. Después emitir un único alcance local con migraciones y pruebas de laboratorio. No implica autorización de reglas jurídicas, nómina, producción ni publicación agrupada.
