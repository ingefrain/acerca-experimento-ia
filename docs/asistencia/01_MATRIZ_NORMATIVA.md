# ACERCA Asistencia — Matriz normativa inicial

**Versión:** 0.2 · **Corte:** 28-11-2026 · **Estado:** preliminar; no constituye dictamen jurídico ni certificación de cumplimiento.  
**Destino:** `docs/asistencia/01_MATRIZ_NORMATIVA.md`

## 1. Fuentes y alcance de verificación

Verificación web del 28-11-2026: decreto DOF de 01-05-2026 (texto HTML oficial: https://sidof.segob.gob.mx/notas/5786537 y https://sidof.segob.gob.mx/notas/docFuente/5786537). Se confirmó artículo 132 fr. XXXIV, art. 994 fr. IV Bis y transitorios. No se localizó publicación oficial definitiva de las disposiciones generales de STPS en búsquedas dirigidas; ello no prueba su inexistencia. Reconsultar DOF/STPS antes de aprobar SRS, piloto y lanzamiento. No asumir periodo de gracia ni exenciones por declaraciones.

Para otras referencias se parte de la matriz I de `docs/AUDITORIA_INTEGRACION_CONTROL_ASISTENCIA.md` de 27-11-2026, que declara haber consultado LFT (https://www.diputados.gob.mx/LeyesBiblio/pdf/LFT.pdf) y LFPDPPP (https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf). Los artículos distintos del decreto no se revalidaron íntegramente en esta entrega; verificar texto consolidado vigente y aplicabilidad antes de cerrar requisito. No se fija política final de conservación. Mantener historial de versiones y evidencia de cada revisión.

## 2. Matriz de trazabilidad preliminar

| ID | Fuente / naturaleza | Necesidad | Respuesta propuesta | Criterio de aceptación candidato / pendiente |
|---|---|---|---|---|
| RN-001 | LFT art. 132 XXXIV, decreto verificado | Registro electrónico individual de jornada con inicio y fin. | RF-EMP, RF-MAR: eventos originales por relación laboral, identidad, hora, folio. | Cada evento es individual y recuperable; originales no se sobrescriben. Identidad no depende de email. |
| RN-002 | Misma fracción, decreto verificado | Facilitar registro a autoridad a solicitud. | RF-REP: consulta/exportación autorizada, trazabilidad y versión. | Recuperar periodo y persona sin alterar evidencia; formato oficial pendiente. |
| RN-003 | Misma fracción, decreto verificado | Prueba plena condicionada a acreditar acuerdo de las partes. | RF-CON/RF-ACL: manifestación explícita sobre versión determinada, ajustes, desacuerdo. | Conservar autor, fecha, versión y estado; silencio no implica acuerdo. Método/periodicidad y valoración jurídica pendientes. |
| RN-004 | Transitorio quinto, decreto verificado | Disposiciones generales STPS con vigencia prevista desde 01-01-2027. | Reglas de aplicabilidad y políticas versionadas; no imponer tecnologías. | Revisión de disposiciones oficiales y excepciones antes de cierre. |
| RN-005 | Art. 59 y transitorio segundo, decreto verificado | Reducción gradual de jornada ordinaria semanal. | RF-HOR/RF-JOR: parámetros efectivos por fecha. | Aplicar tabla vigente sin eliminar tiempo excedente; validar regímenes y límites diarios. |
| RN-006 | Art. 66 y transitorio cuarto, decreto verificado | Gradualidad del límite de jornada extraordinaria. | RF-JOR: clasificación y alertas versionadas. | Probar límites semanales y su interacción con reglas diarias; no confundir clasificación con pago de nómina. |
| RN-007 | LFT arts. 58, 60–75; referencia de auditoría | Jornada, descansos y extraordinarias; algunos descansos cuentan como tiempo efectivo. | Horarios/asignaciones históricos, eventos y motor versionado. | Casos aprobados de cruces de medianoche, descansos y exceso; revalidar texto e interpretación. |
| RN-008 | LFT art. 804; referencia de auditoría | Conservación y exhibición de controles de asistencia. | RF-REP/RF-PRI: conservación por categoría, exportación, acceso histórico, bloqueo por litigio. | No borrar por baja o cancelación; plazo final y excepciones a definir. |
| RN-009 | LFT arts. 776 VIII, 836-A–D; referencia de auditoría | Evidencia electrónica y valoración/desahogo. | RF-AUD: integridad, trazabilidad, historial, restauración y reportes reproducibles. | Evidencia verificable y procedimiento de revisión; no afirmar validez automática por hash. |
| RN-010 | LFPDPPP arts. 5, 9, 14–18; referencia de auditoría | Finalidad, información, proporcionalidad, seguridad y base de tratamiento. | Aviso laboral por finalidad/entidad, recepción separada de consentimiento/acuerdo, permisos. | Validar aviso, base y responsabilidades; geolocalización puntual sólo si justificada. |
| RN-011 | LFPDPPP arts. 10–12, 21–34; referencia de auditoría | Calidad, conservación/bloqueo y derechos ARCO. | Acceso y procedimiento de derechos, retención diferenciada. | Canal de recuperación incluso sin correo; revisar plazos, responsables y eliminación autorizada. |
| RN-012 | LFT art. 994 IV Bis, decreto verificado | Sanción por incumplimiento de empleador obligado: 250–5,000 UMA. | Informar alcance del servicio; control de cumplimiento y evidencia, sin prometer evitar multas. | Comunicación comercial revisada; no se trata de un requisito de cálculo de multa en software. |
| RN-013 | Decisión de producto, no obligación acreditada | QR, NFC, geocercas, PIN, QR dinámico, cookies, usuario. | RF-AUT/VIN/GEO/TER: modalidades configurables. | No confundir posesión con identidad física; alternativa por GPS/red, sin vigilancia continua. |
| RN-014 | Recomendación técnica, no obligación textual acreditada | Integridad, idempotencia, respaldo, control de cambios. | Libro append-only, ajustes y roles mínimos, copias restaurables. | Pruebas de concurrencia, aislamiento y recuperación; sin afirmar certificación por diseño. |

## 3. Tabla transitoria del decreto (horas por semana)

| Año | Jornada ordinaria | Jornada extraordinaria de la tabla transitoria |
|---|---:|---:|
| 2026 | 48 | 9 |
| 2027 | 46 | 9 |
| 2028 | 44 | 10 |
| 2029 | 42 | 11 |
| 2030 | 40 | 12 |

No utilizar la tabla como única regla de cálculo. Interpretación de jornada nocturna, mixta, descansos, distribución, límites diarios, condiciones especiales, autorización y pago requiere revisión. El sistema conserva lo registrado y distingue reconocimiento y clasificación, no trunca minutos.

## 4. Pendientes antes del SRS definitivo

Localizar disposiciones STPS oficiales, ámbito/fecha/excepciones, formato, contenido mínimo y método aceptable de acuerdo si se especifican. Validar conservación, privacidad, relación responsable/encargado y regímenes del piloto. Confirmar con asesoría laboral la interpretación de descansos, reglas de extraordinarias y periodos de conformidad. Convertir cada obligación verificada en RF, flujo, permiso, pantalla, prueba y evidencia; toda recomendación técnica debe quedar etiquetada como tal. DA-01A no depende de cerrar estas reglas, pero no puede comercializarse como solución de cumplimiento terminada.

## 5. Ampliación de descanso, obras y conformidad (28-11-2026)

Se volvió a verificar el decreto HTML oficial de 01-05-2026 (https://sidof.segob.gob.mx/notas/docFuente/5786537). El texto no modifica los arts. 63 y 64. Se consultó también la versión oficial histórica consolidada al 21-02-2025 en https://www.ordenjuridico.gob.mx/Documentos/Federal/html/wo125151.html para esos artículos; no sustituye la revisión integral del texto vigente posterior. Búsquedas recientes no localizaron disposiciones generales oficiales definitivas; referencia secundaria fechada 25-11-2026: https://checkingoapp.com/mx/lineamientos-stps-registro-jornada. No se afirma ausencia exhaustiva ni excepciones/plazos especiales confirmados.

| ID | Naturaleza | Respuesta y criterio |
|---|---|---|
| RN-015 | LFT art. 63; validar aplicación al caso | Jornada continua: mínimo de descanso de media hora. RF-HOR-003 y RF-JOR-003: comprobar políticas fijas y flexibles, no concluir cumplimiento sólo por sumar fracciones. |
| RN-016 | LFT art. 64; validar hechos y reglas | Si trabajador no puede salir del lugar durante reposo/comida, ese tiempo cuenta como jornada efectiva. RF-JOR-003: no descontar indiscriminadamente pausas. Registrar duración y clasificación separadas; revisar condiciones reales. |
| RN-017 | Decisión de producto D-024/D-025 | Bolsa de descanso y aviso de agotamiento (RF-DES/RF-NOT); no equivalen a límites legales ni autorizan truncar, cerrar automáticamente o sancionar. |
| RN-018 | Decisión de producto D-018/D-026 y privacidad RN-010 | Obras temporales y ubicación puntual; conservar identidad patronal, asignación y centro históricos. Sin rastreo continuo; determinar aplicación sectorial/contingencia. |
| RN-019 | RN-003 y decisión D-021 | Periodicidad configurable semanal por defecto; acreditar acuerdo de ambas partes sobre versión exacta, no equiparar silencio o cookie con prueba plena. Mecanismo final sujeto a revisión jurídica. |

No imponer la política de Grupo Talento a CPQ Concreto. El descanso mínimo, su distribución y computabilidad, reglas por tipo de jornada y cualquier régimen de construcción requieren casos revisados antes del piloto.
