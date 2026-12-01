# Agenda pública V2

El flujo público tiene cinco pasos: servicio, profesional, fecha y hora, datos y resumen. Conserva Blade y el calendario nativo. Un script sin dependencias consulta `GET /book/{organizationSlug}/slots`; toda disponibilidad sigue calculándose en `AppointmentAvailabilityService`. Cambiar fecha descarta el horario previo y cancela consultas anteriores. Sin cupo se oculta el selector; ante un error se permite reintentar. El POST final conserva el bloqueo de organización y la revalidación transaccional.

## Confirmación del cliente

Agenda → Configuración → Estado y disponibilidad → Confirmaciones permite exigir email y verificación para nuevas reservas públicas. La opción está desactivada por defecto y no modifica citas anteriores. Requiere correo transaccional habilitado y una conexión de cola durable compatible con `NotificationDispatcher`; esta condición también se revalida al reservar.

La migración `2026_09_24_000001_add_customer_confirmation_to_agenda.php` añade:

| Campo | Propósito |
| --- | --- |
| `organizations.requires_customer_confirmation` | Preferencia de la organización, inicialmente falsa. |
| `appointments.requires_customer_confirmation` | Copia de la política al reservar; cambios posteriores del negocio no alteran la reserva. |
| `appointments.customer_confirmed_at` | Momento UTC en que se verificó el cliente; nulo si no se verificó. |
| `appointments.confirmation_token_hash` | SHA-256 del token aleatorio de 64 caracteres, oculto en la serialización del modelo. |

No se añadieron tablas, folios ni estados operativos. `Appointment.status` conserva su significado. Las citas pendientes de verificación siguen ocupando horario, igual que las demás citas `pending` o `confirmed`.

`AppointmentCustomerConfirmation` prepara el token, construye el enlace y verifica su uso sin depender del transporte. `public_reference` sigue protegiendo la consulta de la reserva, pero no sirve para verificarla y no aparece como folio. El token específico sólo viaja en el enlace enviado mediante la notificación existente `AppointmentCreated`, en la cola cifrada `notifications`, después del commit. No se implementó WhatsApp.

El enlace está ligado a organización y referencia, compara el hash y verifica bajo el mismo bloqueo de organización. Vence al comenzar la cita; una cita cancelada tampoco admite una primera verificación. Los clics repetidos válidos muestran que ya fue verificada y conservan el timestamp original. Nunca cambian el estado operativo. Una reserva pendiente sigue indicando que el negocio revisará la solicitud.

La consulta pública y la respuesta de verificación ocultan nombre, teléfono, email completo y tokens. El email se muestra enmascarado sólo mientras se espera la verificación. Ambas respuestas usan `no-store`, `noindex` y `no-referrer`; las etiquetas SEO apuntan al inicio del negocio, sin secretos.

## Entrega y operación

Se reutilizan SMTP, `SafeMailChannel`, la política de reintentos, los eventos de Appointment y `NotificationDispatcher`. No se afirma que un correo ya fue entregado: el envío depende del worker y del proveedor. Las fallas conservan el manejo y registro sanitizado existentes; si el correo no llega, la pantalla indica revisar spam o contactar al negocio. Esta versión no añade reenvío ni otro sistema de notificaciones.

Para operar el envío se necesita el worker existente de `notifications`, el correo habilitado y SMTP configurado. Las pruebas usan notificaciones falsas, el mailer de pruebas o la cola cifrada; no envían correos reales.

## Validación

- Suite general: 334 pruebas, 3037 aserciones aprobadas.
- Concurrencia PostgreSQL: 1 prueba, 10 aserciones; dos procesos compiten por el mismo slot y sólo uno reserva. Usa un esquema temporal eliminado al terminar.
- Navegador: Blade real renderizado con datos aislados de prueba, 1440 px y 390 px; dos columnas/apilado, cambio de fecha, estado sin cupo, selección y resumen actualizado. La prueba visual usa respuestas de disponibilidad de fixture; el endpoint real se cubre en las pruebas HTTP.
- La migración se aplicó exclusivamente en testing y PostgreSQL local, comprobando entorno `local`, host local y ausencia de URL alternativa. No se ejecutaron migraciones remotas.

Para otros entornos, aplicar la migración mediante el proceso habitual de despliegue antes de servir esta versión.
