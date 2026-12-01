# Auditoría billing_grace_days — 26 de septiembre de 2026

Auditoría del código local. No se modificaron config/acerca.php, config/mercadopago.php ni servicios de facturación. No hubo interacción con Mercado Pago remoto.

## J. Consumidores y cálculo exacto

`config/acerca.php` define **billing_grace_days = 10**. La búsqueda por clave encuentra un solo consumidor directo de cálculo: `App/Billing/MercadoPagoEventProcessor::receiveMoney()`.

1. El procesador valida correlación organización/operación/suscripción/factura, importe y moneda, y exige un pago **approved**. Pendiente/rechazado/cancelado no genera un Payment ni activa una suscripción.
2. `periodStart()` obtiene la fecha del ciclo de la factura. Se calcula el siguiente mes/año con `addMonthNoOverflow()` / `addYearNoOverflow()` y se conserva el día contractual ajustado al mes (`min(starts_at->day, daysInMonth)`).
3. Si el fin del ciclo `$end` amplía paid_through, persiste:
   - paid_through = end;
   - renews_at = end;
   - grace_ends_at = end + config(acerca.billing_grace_days);
   - ends_at = end si está cancelada al cierre del periodo, en otro caso null;
   - status = active, salvo suspensión explícita que se conserva.
4. Los diez días empiezan en **el fin del periodo pagado**, no en la fecha del webhook, el primer rechazo, el due_date del cargo ni el día de creación del cliente. El timestamp se almacena por adelantado al reconocer el pago.
5. Son días calendario añadidos a un timestamp CarbonImmutable; no días hábiles ni prórroga hasta medianoche local.
6. Cambiar el valor de configuración no reescribe grace_ends_at existentes. Afectaría el cálculo de futuros ciclos que amplíen paid_through. El pago duplicado no concede días adicionales.

Otros consumidores indirectos:

| Clase / punto | Papel |
|---|---|
| Models/Subscription | Campo fillable y cast immutable_datetime de grace_ends_at |
| Services/SubscriptionStatusService::status | Compara fechas y devuelve estado efectivo; no persiste la transición por reloj |
| Services/ClientOperationsQuery::commercial | Replica esa precedencia en SQL para tabla/filtros/indicadores |
| SubscriptionStatusService::canWrite/message/dueSoon | Permisos comerciales, mensajes y aviso de próximos siete días (ese 7 es independiente) |
| Policies/TenantResourcePolicy | Escrituras del tenant exigen canWrite y organización/rol activos; superadmin conserva su excepción |
| Middleware/AuthorizeAdmin | Sólo suspensión explícita provoca bloqueo amplio del portal; permite cuenta, suscripción, cambio de contexto y demás excepciones existentes |
| Middleware/EnsurePublicBookingAccess | Bloquea show/review/store/slots de reserva pública si hay contrato vigente y canWrite es false |
| Services/AppointmentBookingService | Recomprueba acceso comercial dentro de la transacción de reserva |
| Console/Commands/NotifySubscriptionExpirations | Emite avisos internos según estado/fecha, sin cambiar contratos ni cobros |
| Services/OnboardingProgressService | Representa advertencias comerciales; no calcula otra gracia |
| Sandbox/DemoReset | Incluye config(acerca) completo en huella del plan; no calcula ni concede gracia |

## Precedencia real de estados

Para cualquier contrato: falta de contrato → missing; status suspended explícito → suspended; inicio futuro → scheduled.

En **automatic**, a continuación:

1. paid_through en futuro → active.
2. trial_ends_at en futuro → trial.
3. cancel_at_period_end → cancelled.
4. grace_ends_at en futuro → past_due.
5. En otro caso → expired.

En el instante exacto de grace_ends_at ya no es futuro: pasa a expired. No hay un cron que deba actualizar status para aplicar ese resultado. La columna status puede seguir diciendo active mientras el estado efectivo es expired.

En **manual**: cancelada con ends_at futura aún se considera active; cancelada sin cobertura → cancelled; status expired o ends_at pasada → expired; renews_at pasada → expired si era trial, de lo contrario past_due. Si no hay vencimiento aplicable se devuelve status. **Esta rama no consulta grace_ends_at ni billing_grace_days.** Un contrato manual past_due sin ends_at ni cambio explícito de estado puede continuar indefinidamente.

## Efectos durante y después de la gracia

| Área | Durante past_due automático | Al vencer la gracia |
|---|---|---|
| Escritura del tenant | Permitida comercialmente, sujeta a rol, tenant y organización activa | canWrite=false; políticas bloquean modificaciones |
| Portal / lectura | Disponible con aviso de renovación vencida | Lectura disponible con aviso; no equivale a expulsar del login |
| Suspensión | Sólo si se estableció explícitamente | No se establece suspended automáticamente |
| Nueva reserva pública | Permitida si cumple demás reglas | Show/review/store/slots responden indisponibilidad 403; también hay comprobación dentro del servicio |
| Confirmación/verificación de cita existente | No están detrás de EnsurePublicBookingAccess | No se añade bloqueo por gracia a esas rutas |
| Micrositio / menú públicos | Visibles según is_active del recurso | Siguen visibles; PublicMicrositeController/PublicMenuController no verifican estado comercial |
| Smart Links y demás rutas públicas | No consumen billing_grace_days | No hay corte general de rutas públicas por esta configuración |
| Cargos y pagos | Conservan sus reglas propias | No se cancelan, eliminan ni modifican automáticamente por expirar la gracia |
| Renovación | Un pago validado del siguiente ciclo amplía paid_through/grace_ends_at | Un pago posterior válido puede restablecer cobertura; suspensión explícita no se levanta automáticamente |
| Mercado Pago | La gracia es tolerancia local | No ordena por sí misma pausa, cancelación, reintento o cobro remoto |

El inicio de cancelación al cierre tiene prioridad sobre la gracia una vez terminada la cobertura. Tampoco hay gracia automática adicional al final de un trial local sin periodo pagado.

`BillingService::pay()` registra un pago manual y puede liquidar un cargo; **no renueva automáticamente** las fechas de la suscripción. `updateSubscription()` permite gestión manual y rechaza modificar por esa vía una automática.

## Tests y hardcodes

- `MercadoPagoTest::test_automatic_grace_period_has_same_status_in_service_and_operations_query`: coteja servicio y SQL en active / past_due / expired, incluyendo 11 de noviembre como fin.
- El test de pago aprobado verifica explícitamente grace_ends_at = 2026-11-11 para el ciclo hasta 2026-11-01. Es una expectativa fija para el default 10, no otro cálculo productivo.
- Los casos de pago duplicado, pendiente/rechazado/cancelado verifican que no generen cobertura monetaria falsa.
- `SaasBillingTest` cubre escrituras active/trial/past_due, lectura expired/cancelled/missing, suspensión, fechas efectivas, bloqueo público de reservas y revalidación transaccional.
- `PrelaunchPlanCatalogTest` cubre congelar 30 días de trial en fechas, independencia ante cambios futuros de configuración y catálogo.
- No se encontró otro `addDays(10)` ni otra implementación hardcodeada de la gracia en app. Las fechas esperadas de tests dependen del default. `addDays(30)` de NotificationDispatcher es TTL de deduplicación, no un trial ni una gracia.

Las pruebas de esta auditoría se ejecutaron con SQLite en memoria y HTTP fake. No se agregaron cambios de comportamiento comercial.

## K. Trial vs grace: conceptos y recorrido real

**Son independientes.** `config/mercadopago.php` define trial_days=30, aunque el nombre del archivo no limita su uso a MP:

- `BillingService::subscribe()` con status=trial congela trial_ends_at = starts_at +30 días y fija renews_at a ese fin. Lo hace sobre un contrato local manual. Cambiar el default no altera las fechas ya guardadas.
- `BillingOperations::syncPlan()` incluye trial_days=30 sólo cuando se solicita plan remoto con trial; en caso contrario usa 0. Crea versiones inmutables y lo envía como free_trial.frequency / frequency_type=days. Las pruebas fingen estas solicitudes.
- Autorizar una preapproval de MP **no crea/activa un contrato local automático ni prueba pago**: completeSubscription mantiene el contrato comercial actual. `MercadoPagoEventProcessor::activate()` lo crea sólo ante factura+pago aprobado. No hay copia automática del trial remoto a trial_ends_at local en ese flujo.

Por eso la secuencia uniforme “trial → activa → fallo → diez días → suspensión” **no describe el código**.

Recorridos reales:

```text
Trial local manual de 30 días
  → al vencer renews_at: expired, sin diez días adicionales
  → asignación/gestión comercial o pago automático validado, según el flujo elegido

Contrato automático con pago aprobado
  → active hasta paid_through
  → sin renovación: past_due hasta grace_ends_at
  → expired (no suspended)
  → nuevo pago de ciclo válido puede devolver active

Contrato manual activo
  → renews_at vencida: past_due sin límite de diez días
  → ends_at vencida / estado cambiado por operación: expired, cancelled o suspended
```

Estas asimetrías son hechos auditados, no decisiones nuevas introducidas aquí.

## L. Recomendación comercial

**Mantener 10 días por ahora**, sin vincularlos a la duración del trial. Para pequeños negocios es una tolerancia comprensible para retrasos bancarios, fines de semana o coordinación de pagos, reduce interrupciones bruscas y evita añadir múltiples reglas en pre-MVP.

Es una recomendación de producto, no evidencia de que los costos actuales sean bajos: no se midieron consumo ni costo marginal. Revaluar después con morosidad, cobros recuperados durante la gracia y costo real de servir cuentas impagadas.

Antes de prometer públicamente una política uniforme de corte, decidir por separado: plazo de cobranza manual; comportamiento de fin de trial; qué debe pasar con páginas públicas; y si expired debe permanecer sólo lectura. Los diez días actuales no resuelven esas preguntas. No propongo cambiar aquí la configuración a 30 ni a otro valor por la longitud del trial.
