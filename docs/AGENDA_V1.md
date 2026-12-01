# Agenda V1

Agenda comercial en Laravel, Blade, Eloquent y PostgreSQL. No se añadieron dependencias. Los servicios y profesionales son recursos del negocio; un profesional no necesita cuenta de usuario.

## Puesta en marcha

Desde la raíz del proyecto:

```sh
php artisan migrate
php artisan db:seed --class=AgendaDemoSeeder
```

Ambos comandos se ejecutaron en PostgreSQL local. El seeder crea **Barbería Acerca**, sucursal Centro, Corte (30 minutos), Barba (30 minutos), Corte + barba (60 minutos), Diego y Carlos. Los precios y contactos son ficticios. Horarios de lunes a sábado: 09:00–14:00 y 16:00–20:00.

El seeder usa `firstOrCreate` y conserva cambios posteriores. Crea una sola cita identificada como demo, en el primer horario disponible de los siguientes siete días; volver a ejecutarlo no duplica recursos ni citas. No debe usarse para restablecer una demo que se haya desactivado o reconfigurado manualmente.

URL local verificada: `http://localhost/acerca/site/public/book/barberia-acerca`.

En otro entorno: `{APP_URL}/book/barberia-acerca`, con `APP_URL` configurado para la URL base de ese despliegue. No hay dominios fijos en la implementación.

## Modelo de datos

| Tabla / modelo | Contenido y relaciones |
| --- | --- |
| `services` / `Service` | Organización obligatoria, sucursal opcional, nombre, descripción, duración positiva, precio opcional y estado. Pertenece a Organization/Branch; belongsToMany StaffMember y hasMany Appointment. |
| `staff_members` / `StaffMember` | Organización, sucursal opcional, nombre, email, teléfono, biografía, avatar_path preparado y estado. Pertenece a Organization/Branch; belongsToMany Service; hasMany WorkingHour, ScheduleBlock y Appointment. |
| `service_staff_member` | Pivote con timestamps y par servicio/profesional único. |
| `working_hours` / `WorkingHour` | Organización, sucursal opcional, profesional, día ISO **1=lunes … 7=domingo**, inicio, fin y estado. Varios rangos por día; no duplicados ni superposición de rangos activos del mismo profesional. |
| `schedule_blocks` / `ScheduleBlock` | Organización, sucursal opcional, profesional, inicio/fin absolutos y motivo. Permite varios días. |
| `appointments` / `Appointment` | Organización, sucursal, servicio, profesional, nombre/teléfono/email del cliente, inicio/fin, duración reservada, estado, origen, notas y referencia pública única. La duración es una copia del servicio al reservar y se conserva después. |

Organization y Branch tienen las relaciones inversas. Todas las referencias usan foreign keys. Pivotes y horarios se eliminan en cascada con su recurso. Las referencias desde citas a servicio/profesional y desde recursos a sucursal restringen borrados que comprometerían la historia. No hay eliminación administrativa de servicios, profesionales o citas.

PostgreSQL también verifica duración positiva, rangos temporales válidos, día de semana válido y estados de cita permitidos. Las validaciones HTTP comprueban pertenencia, asignaciones y compatibilidad de sucursal.

## Disponibilidad y tiempo

Configuración central en `config/acerca.php`:

- `timezone`: `America/Mexico_City`.
- `booking_horizon_days`: 60, incluyendo hoy y el día 60.
- `minimum_booking_notice_minutes`: 60, límite inclusivo.
- `booking_slot_interval_minutes`: 15; inicios alineados al reloj (09:00, 09:15…).

Los horarios semanales son horas locales. Citas y bloqueos usan `timestamptz`, se escriben en UTC y se presentan en Ciudad de México. La conexión PostgreSQL fija UTC y aislamiento READ COMMITTED; la zona general de Laravel sigue siendo UTC.

`AppointmentAvailabilityService` concentra las reglas: organización, servicio, profesional y sucursal activos, asignación válida, fecha admisible, anticipación, duración completa dentro de **un** rango activo, ausencia de bloqueos y de citas que ocupen el intervalo. Las fronteras son semiabiertas: una cita puede comenzar exactamente cuando termina otra.

- **pending / confirmed** ocupan horario.
- **cancelled** libera horario.
- **completed / no_show** son históricos y no ocupan disponibilidad. El admin sólo puede aplicarlos después de la hora de fin.
- Reactivar una cita cancelada/histórica revalida actividad, compatibilidad, horarios, bloqueos y conflictos usando su duración original. No se reactiva una cita pasada. La anticipación y el horizonte son reglas de nuevas reservas; confirmar una cita ya pendiente no aplica nuevamente esos límites.

### Sucursales

Un servicio o profesional con sucursal nula es general para la organización; con sucursal definida sólo puede reservarse allí. Si hay una sola sucursal activa se preselecciona; si hay varias debe elegirse una; sin sucursales activas sólo pueden operar recursos generales y sin sucursal.

Un horario general se aplica a las sucursales compatibles; uno específico sólo a esa sucursal. Citas y bloqueos ocupan al profesional en **todas** las sucursales: no puede atender dos citas simultáneas cambiando la ubicación. Un bloqueo puede registrar sucursal como contexto, pero impide reservar el recurso completo.

La organización de un recurso es inmutable desde su creación. La sucursal de un servicio con citas, o de un profesional con citas/horarios/bloqueos, también se conserva. Para otra ubicación se crea otro recurso. Desactivar recursos conserva las citas existentes.

## Protección ante doble reserva

`AgendaTransaction` abre una transacción PostgreSQL y adquiere `SELECT … FOR UPDATE` sobre la fila **Organization** existente. Se eligió bloquear por organización por sencillez y por el volumen inicial: también protege la primera cita, cuando aún no existe ninguna fila de appointment que bloquear.

1. Cada escritura de agenda obtiene ese mismo bloqueo: reserva, edición de recursos/asignaciones, horarios, bloqueos y cambio de estado.
2. Después de obtenerlo, se leen de nuevo los recursos y la disponibilidad.
3. Se calcula inicio/fin usando la duración del servicio en servidor y se inserta la cita.
4. Al confirmar la transacción se libera el bloqueo. Otra reserva de esa organización lee el estado actualizado y rechaza el intervalo ocupado.

No se confía en lo mostrado anteriormente en el navegador. El paso de resumen no retiene un horario; al confirmar siempre se recalcula. El formulario no controla `duration_minutes`, `ends_at`, `status`, `organization_id` ni `source`.

El mismo mecanismo evita carreras al reactivar citas y al cambiar horarios. Se rechaza un bloqueo que cruce una cita pendiente/confirmada, y se revierte un cambio/eliminación de horario que dejaría citas vigentes sin cobertura.

**Límite de esta estrategia:** las escrituras de agenda de una misma organización se serializan brevemente, incluso entre profesionales distintos. Las organizaciones diferentes no se bloquean entre sí. Futuras escrituras/importaciones deben pasar por estos servicios y el mismo bloqueo; SQL directo que lo omita no tiene una exclusion constraint adicional. No hay extensiones PostgreSQL ni paquetes nuevos.

## Rutas

Todas las rutas administrativas están dentro del middleware `auth` actual, con CSRF para las escrituras.

| Método | Ruta | Operación |
| --- | --- | --- |
| GET | `/admin/services` y `/admin/staff` | Listado paginado, tabla desktop/cards móvil |
| GET | `/admin/services/create` y `/admin/staff/create` | Crear |
| POST | `/admin/services` y `/admin/staff` | Guardar recurso y asignaciones |
| GET | `/admin/services/{service}` y `/admin/staff/{staff}` | Detalle |
| GET | `/admin/services/{service}/edit` y `/admin/staff/{staff}/edit` | Editar |
| PUT/PATCH | `/admin/services/{service}` y `/admin/staff/{staff}` | Actualizar |
| POST | `/admin/services/{service}/toggle` y `/admin/staff/{staff}/toggle` | Activar/desactivar |
| POST | `/admin/staff/{staff}/hours` | Crear rango semanal |
| PUT | `/admin/staff/{staff}/hours/{hour}` | Editar rango/estado |
| DELETE | `/admin/staff/{staff}/hours/{hour}` | Eliminar rango si conserva cobertura de citas |
| POST | `/admin/staff/{staff}/blocks` | Crear bloqueo |
| DELETE | `/admin/staff/{staff}/blocks/{block}` | Quitar bloqueo |
| GET | `/admin/appointments` | Citas, filtros y paginación de 20 |
| GET | `/admin/appointments/calendar` | Semana, navegación y filtros; lista por día en móvil |
| GET | `/admin/appointments/{appointment}` | Detalle y contacto |
| PATCH | `/admin/appointments/{appointment}/status` | Cambiar estado |
| GET | `/book/{organizationSlug}` | Pasos 1–5 de reserva |
| POST | `/book/{organizationSlug}/review` | Validar datos y mostrar resumen, paso 6 |
| POST | `/book/{organizationSlug}` | Revalidar y crear cita, `source=web` |
| GET | `/book/{organizationSlug}/confirmation/{reference}` | Comprobante con referencia aleatoria de 40 caracteres |

El dashboard suma citas de hoy (fecha local), pendientes, confirmadas y próximas. Las consultas públicas no exponen otras citas ni contactos. La confirmación muestra sólo los datos necesarios y tiene `no-store`, `noindex` y `no-referrer`; su URL funciona como referencia privada, por lo que debe conservarse sin publicarla. No se muestran teléfono/email en el comprobante público. Los POST públicos tienen límites de frecuencia.

## Prueba manual

1. Inicia sesión con el administrador existente y abre `/admin/services`: verifica la duración y asignaciones de los tres servicios demo.
2. Abre `/admin/staff`, entra a Diego y revisa sus rangos por día. Crea/edita un rango, cambia su estado y elimina un rango sin citas comprometidas.
3. Añade un bloqueo futuro. Si cruza una cita pendiente o confirmada, se mostrará un error; el bloqueo no se guarda.
4. Abre `/book/barberia-acerca` en móvil: Corte → Diego → una fecha de lunes a sábado → horario libre → nombre/teléfono ficticios → revisar → confirmar. Comprueba referencia, fecha y hora.
5. Abre la misma reserva en otra pestaña y trata de confirmar ese mismo horario: debe aparecer el aviso de falta de disponibilidad, sin una segunda cita.
6. En `/admin/appointments`, filtra por fecha, estado, organización, sucursal, servicio, profesional o nombre de cliente. Abre la cita y confírmala.
7. Cancélala y vuelve a consultar la disponibilidad pública: el horario vuelve a estar libre. Si otra cita lo ocupa, reactivar la anterior debe fallar.
8. Abre `/admin/appointments/calendar`, cambia de semana y comprueba la disposición de lista por día en móvil.
9. En un micrositio añade un link existente de tipo `appointment`, etiqueta **Reservar cita** y URL `{APP_URL}/book/barberia-acerca`. Un Smart Link también puede redirigir a esa URL sin modificar su arquitectura.

## Pruebas automatizadas

```sh
php artisan test --compact
php vendor/bin/phpunit -c phpunit.agenda-postgres.xml
```

La suite habitual usa SQLite en memoria y conserva los tests anteriores. La prueba separada usa PostgreSQL de `.env`, crea un esquema temporal `agenda_test_<aleatorio>`, migra allí y lo elimina al terminar; nunca ejecuta `migrate:fresh` sobre `public`. Requiere permiso para crear esquemas y consultar sus propias conexiones.

La prueba PostgreSQL inicia dos procesos PHP con conexiones independientes. Comprueba en `pg_stat_activity` que ambos esperan simultáneamente el bloqueo; al liberarlo verifica una reserva creada, otra rechazada y exactamente una fila. Las credenciales se pasan por stdin, sin mostrarse ni escribirse a archivos.

### Resultado de la validación

- Suite completa: **106 tests aprobados, 715 aserciones**.
- Concurrencia PostgreSQL: **1 test aprobado, 10 aserciones**.
- Total de ambas ejecuciones: **107 tests, 725 aserciones**, sin fallos.
- Laravel Pint y `git diff --check`: correctos.
- Migración de agenda aplicada como batch 6 y demo cargada en la base PostgreSQL local.
- Reserva pública verificada por HTTP y en navegador a 390 px de ancho: selección de servicio, profesional, fecha y disponibilidad real.

## Decisiones y alcance pendiente

- La creación manual desde admin quedó fuera de esta V1. El servicio de reserva admite `source` proporcionado por código servidor para poder reutilizarse posteriormente.
- `avatar_path` está preparado, sin subida de avatar.
- No hay reprogramación ni cancelación pública, notificaciones, pagos, integraciones ni nuevos roles.
- No hay rangos semanales que crucen medianoche. Los bloques sí pueden abarcar varios días.
- Duración entre 1 y 1440 minutos; precios opcionales en MXN sólo informativos. Sin cobro ni reglas fiscales.
- Los rangos semanales activos de un mismo profesional no se superponen, incluso si cambian de sucursal. Se admiten varios rangos separados y generales.
- No se copió código ni arquitectura de FluxSalud.

## Archivos

El inventario completo de archivos creados/modificados está en `AGENDA_V1_ARCHIVOS.md`.
