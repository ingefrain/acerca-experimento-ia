# Permisos, recuperación acordada y tiempo compensatorio

29/11/2026. **Sólo diseño; sin migraciones ni gestión operativa.** Extensión futura de 5.11, opt-in por organización y apagada por defecto. No atribuye validez jurídica general al «tiempo por tiempo» ni convierte tiempo técnico en remuneración o derecho adquirido.

## 1. Modalidades independientes

- Permiso autorizado sin recuperación: acuerdo y ausencia prevista autorizada; no crea deuda.
- Permiso con recuperación posterior acordada: obligación acordada exacta, plazos/condiciones/versiones y participación de las partes según política aprobada. No se infiere de faltas o retardos.
- Permiso con tiempo compensatorio previamente reconocido: reserva y aplicación sobre saldo reconocido disponible; nunca sobre diferencias técnicas sin decisión.
- Reconocimiento expreso de tiempo compensatorio: decisión competente, procedencia y condiciones jurídicas aprobadas; vínculo con intervalos y versión del cálculo.

Ausencia, retardo, exceso de descanso y tiempo fuera de horario generan información; **ninguno produce un movimiento automático**. No sustituir obligaciones de remuneración o descansos obligatorios ni imponer recuperación no acordada.

## 2. Modelo futuro separado

Cuenta de tiempo por `(organización, entidad patronal, relación laboral, unidad=segundo)`; no fusionar por empleado global, cuenta de usuario u obra. Recontratación y cambio de empleador no trasladan saldo automáticamente. Historial append-only de solicitudes, versiones de acuerdos, autorizaciones, reservas, aplicaciones, cancelaciones, reconocimiento y rectificaciones. El saldo es una proyección del historial, nunca editable.

Entidades conceptuales: solicitudes y versiones; decisiones con actor/facultad/fecha/motivo; acuerdos de recuperación con participación y condiciones; fuentes de tiempo reconocido; asignaciones de intervalos a fuentes/acuerdos; movimientos de libro; reservas por permiso; aplicaciones parciales; revisiones de conciliación. Ninguna tabla se crea en este incremento.

Cada movimiento lleva organización/patronal/relación, UUID idempotente, secuencia, tipo, segundos enteros positivos, cuenta de origen/destino conceptual, movimiento compensado cuando corresponda, acuerdo, solicitud, resultado/digest y segmento de tiempo que lo sustenta. La recepción UTC no sustituye la fecha efectiva del acuerdo. No guardar floats de minutos ni redondear cada parcial.

## 3. Proyecciones y restricciones

Conservar por separado tiempo reconocido disponible, reservado, aplicado, tiempo acordado pendiente de recuperar y recuperado reconocido. No compensar automáticamente deuda y crédito. Los signos/efectos dependen del tipo, no de un número libre introducido por un usuario.

| Operación propuesta | Efecto conceptual |
|---|---|
| Reconocimiento aprobado | Añade segundos a fuente reconocida disponible |
| Reserva de permiso | Traslada disponible a reservado; no aumenta el total |
| Aplicación parcial | Consume parte de una reserva autorizada, con vínculo al permiso |
| Liberación/cancelación antes de uso | Devuelve sólo remanente reservado a disponible mediante movimiento |
| Acuerdo de recuperación | Crea pendiente acordado, sin descontar salario ni saldo disponible |
| Recuperación reconocida | Reduce pendiente por el intervalo efectivamente aprobado, no por todo exceso técnico |
| Rectificación | Movimiento compensatorio referenciado; no UPDATE/DELETE del anterior |

Bloqueos por cuenta y fuente en orden estable; validación de saldo bajo lock; únicos UUID/digest y aplicación/origen. Reserva ≤ disponible, aplicación ≤ reservado y restante autorizado, recuperación ≤ pendiente salvo reconocimiento independiente aprobado. Prohibir auto-compensación y cruces de tenant/patronal/relación en FK compuestas.

Para impedir doble uso del mismo tiempo, asignar segmentos UTC semiabiertos con extremos exactos y origen de cálculo. Evitar solapamientos entre asignaciones activas de una misma fuente, incluso cuando procedan de versiones distintas del mismo episodio. Un intervalo ya utilizado no se libera por recalcular: abrir revisión, conservar trazabilidad y resolver con movimientos compensatorios explícitos. No crear saldo duplicado al generar v2.

Los movimientos confirmados son inmutables; reservas vigentes pueden proyectarse mediante eventos de consumo/liberación. No editar un saldo ni eliminar un acuerdo usado. Terminación laboral o caducidad contractual genera revisión pendiente; no borrar, transferir, confiscar ni liquidar automáticamente. Plazos y efecto de caducidad requieren decisión aprobada.

## 4. Integración con 5.10

Usar intervalo/origen y resultado exacto `(organization_id, employment_id, result_id, input_digest)`. 5.10 ya conserva previsto, registrado, diferencias en segundos, intervalos antes/después del horario, contextos y versiones. Las listas `agreement_refs` y `adjustment_refs` permanecen vacías hasta implementar contratos autorizados. No volver a calcular horas en el libro: reutilizar los intervalos y decisiones de admisión.

Un permiso puede afectar la interpretación prevista en una versión futura, pero no transforma un original ni elimina su diferencia bruta. Mostrar valores anteriores y ajustados por acuerdo de forma separada. Un acuerdo no se aplica retroactivamente en silencio. Un nuevo resultado con intervalos diferentes requiere revisión de los reconocimientos vinculados; no redistribuir usos ya realizados automáticamente.

## 5. Interfaz propuesta

Trabajador: «Permisos y tiempo» dentro de su expediente/organización, fuera de los botones principales de checado. Tarjetas «Solicitar permiso», «Mis solicitudes», «Pendiente de recuperar», «Disponible» y «Movimientos». Formulario breve con fecha/intervalo, motivo y modalidad habilitada; explicar lo que se solicita y lo ya autorizado. Identificar «propuesto», «acordado», «reconocido», «reservado» y «aplicado» sin números internos.

Responsable: bandeja de solicitudes, revisión de cobertura/condiciones, «Autorizar / Rechazar», acuerdos pendientes y «Revisar recuperación». Antes de reconocer, mostrar intervalo, fuente y versión, segundos propuestos y usos previos; confirmación explícita con motivo. Historial y metadatos bajo detalle progresivo. Ocultar navegación y endpoints operativos en organizaciones sin habilitación.

## 6. Ejemplos ficticios y aceptación

- **Glop ficticio, permiso sin recuperación:** permiso de 2 h autorizado; pendiente de recuperar 0; no altera los marcajes ni crea movimiento de deuda.
- **Recuperación parcial:** acuerdo de 7.200 s; responsable reconoce 2.700 s de un intervalo autorizado y después 4.500 s de otro. Pendiente 4.500 s y luego 0. No reutilizar el primer segmento ni convertir un exceso incidental en recuperación.
- **Saldo a favor:** fuente reconocida de 5.400 s; permiso reserva 3.600. Disponible 1.800, reservado 3.600. Aplicación de 1.800 deja disponible 1.800 y reservado 1.800. Cancelar remanente libera 1.800: disponible 3.600, reservado 0, aplicado 1.800. Historial completo.
- **Concurrencia:** dos reservas de 3.600 sobre disponible 5.400; sólo una se admite; la otra conserva solicitud y recibe insuficiencia, no saldo negativo.
- **Reintento:** mismo UUID y hash devuelve el acto original; otro payload no sobrescribe ni duplica.
- **Nueva versión de jornada:** reducción técnica de una fuente utilizada abre revisión; no borra saldo ni crea deuda automática. La resolución genera rectificación compensatoria explícita.
- **Dos patronales/relaciones:** ningún consumo o reconocimiento cruzado, aunque coincida la persona.
- **Cancelación posterior al uso:** no «liberar» tiempo ya aplicado; procedimiento motivado de rectificación y revisión de las partes.
- **Fin de relación/vigencia:** bloqueo de usos nuevos según política aprobada y revisión del remanente; historial preservado.
- **Segundos fraccionados en presentación:** 20 s + 40 s = 60 s exactos antes de redondear visualmente; la API y el libro permanecen en segundos enteros.

## 7. Revisión previa a empresas reales

Determinar con revisión jurídica y contractual: modalidades permitidas en cada supuesto, sujetos con facultad para acordar/reconocer, consentimiento y prueba de participación, límites y vigencias, tratamiento de tiempo extraordinario y descansos obligatorios, efectos de terminación, cancelación y desacuerdo, conservación/privacidad y mecanismos de impugnación. Estos puntos son preguntas pendientes, no conclusiones jurídicas. No habilitar sanciones, descuentos ni sustitución de pagos por configuración técnica.

## 8. Subincremento posterior 5.11B — maestría los viernes

Arquitectura aceptada 29/11/2026. **Sólo diseño; implementación/migraciones de bolsa no autorizadas en 5.11.**

Caso Glop/Horizonte ficticio: Elena asiste a maestría y sale los viernes a las 15:00.

- **Horario semanal especial acordado:** programación permanente con viernes corto y distribución en otros días mediante 5.09, vigencia e historial. No generar permiso/deuda/crédito semanal. El motor compara hechos con previsto histórico; procedencia contractual antes de personas reales.
- **Permiso ocasional con recuperación:** un viernes sale dos horas antes del horario vigente. 5.11B conservará solicitud, autorización y acuerdo de 7.200 s. Recuperaciones de 1.800 s lunes + 3.600 s martes + 1.800 s jueves requieren reconocimiento expreso por intervalo, relación y versión. Permanecer más tiempo no genera saldo por sí solo.
- **Cancelación/parcial:** conservar acuerdo y aplicaciones; lo no reconocido queda pendiente. Rectificaciones futuras mediante movimientos compensatorios, nunca editar saldo/marcajes.

Criterios futuros: distinguir modalidades en UI; sin convertir retardos/salidas/descansos; concurrencia y no reutilización de segmentos ya consumidos, incluso entre versiones. Referenciar `(organization_id, employment_id, result_id, input_digest)` y extremos UTC exactos. 5.11 aporta `adjustment_refs` v2; `agreement_refs` sigue vacío. Sin reconocimiento jurídico/remunerativo automático.
