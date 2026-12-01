# Forms & Notifications Foundation V1

Implementado en `feature/mercadopago`. Trabajo local, sin commit ni despliegue. No se modificaron `.env`, producción, servicios remotos ni el worker de billing. Sin dependencias nuevas.

## Auditoría previa y decisiones

Antes de editar se revisaron rutas, controladores, Form Requests, Blade, servicios de persistencia, permisos, colas y tests. No había notificaciones transaccionales ni tabla `notifications`. Había seis Form Requests; muchos formularios validaban en el controlador. La landing ya tenía errores inline y Agenda tenía un script de submit propio. Varios formularios repetidos mostraban sólo valores del modelo; los errores y `old()` podían mezclarse entre registros. Organizations y onboarding usaban texto para algunos teléfonos. No había inputs numéricos de teléfono. Las comprobaciones monetarias y de pertenencia ya existían y se conservan.

| Módulo | Antes | Validación / campos requeridos conservados |
|---|---|---|
| Organizations / Mi negocio | Validación en controlador; teléfono sin regla de formato | Form Requests; nombre y slug; estado enviado en formulario interno. Contacto, teléfono, email, dirección, giro y notas siguen opcionales. Mi negocio sigue prohibiendo campos comerciales/internos. |
| Branches | Alta dentro del onboarding; no existe CRUD independiente | `StoreClientRequest`: nombre y slug sólo al habilitar sucursal; contacto opcional. No se añadió otro CRUD. |
| Users | Validación en MemberController | Requests de alta/actualización; nombre y email para cuenta nueva, usuario para vinculación, rol permitido y estado. Se conservan restricciones sobre administradores, último administrador y acceso propio. |
| Leads | Request propio, teléfono libre | Nombre, teléfono y consentimiento; email e interés siguen opcionales. Honeypot y throttle conservados. Estado administrativo con Request. |
| Smart Links | Validación en controlador | Organización, nombre, tipo redirect, URL y estado; código opcional al crear (automático), obligatorio al editar; sucursal opcional del mismo negocio. |
| Microsites / links | Validación en controlador | Organización, slug, título, estado; enlaces con tipo, etiqueta, URL, orden y estado. Descripción, colores, logo/portada/icono opcionales. |
| Menus | Validación en controlador | Organización, slug, nombre, MXN y estado; sucursal/descripción opcionales. |
| Menu Categories | Validación en controlador | Nombre, orden y estado; descripción opcional. |
| Menu Items | Validación en controlador | Nombre, orden y estado; precio no negativo, imagen y descripción opcionales. Imágenes conservan máximo 2 MB y formatos existentes. |
| Services | Request existente | Organización, nombre, duración positiva y estado; precio no negativo opcional; sucursal y descripción opcionales. |
| Staff | Request existente, teléfono libre | Organización, nombre y estado; teléfono, email, sucursal y biografía opcionales. |
| Working Hours | Request existente | Día, inicio, fin posterior al inicio y estado; sucursal opcional. Se conservan bloqueos y comprobaciones de citas existentes. |
| Schedule Blocks | Request existente | Inicio y fin posterior al inicio; motivo/sucursal opcionales. |
| Appointments | BookingRequest y servicio con bloqueo por organización | Servicio, profesional, fecha, hora, nombre y teléfono; email opcional. Estado administrativo validado en Request. Sin cambios a la exclusión de horarios. |
| Plans | Validación en controlador | Nombre, slug, periodo permitido, precio >= 0, MXN y estado; descripción opcional. |
| Subscriptions | Validación en controlador | Alta: plan, estado e inicio. Actualización: estado; fechas coherentes opcionales. Importe/moneda siguen viniendo del plan; contratos automáticos conservan su protección. |
| Charges | Validación en controlador | Importe > 0, vencimiento y concepto; suscripción opcional perteneciente a la organización. Moneda fijada por el backend. |
| Payments | Validación en controlador y BillingService | Importe > 0 sin superar saldo, fecha no futura, método, concepto y UUID de idempotencia; referencia/notas opcionales. Moneda heredada del cargo. |
| Client Onboarding | Request existente; errores globales | Negocio, usuario y suscripción; sucursal y primer cargo condicionados a sus switches. Validación HTML condicional y validación servidor independientes. |
| Account Activation / login | Validación en controlador | Email válido y contraseña; activación exige confirmación y mantiene la política de contraseña existente. Enlaces vencidos siguen respondiendo 410. |
| Mercado Pago | Validación en controlador | Alta sandbox con Request y email normalizado; versión, token transitorio y UUID requeridos. Sync conserva validación booleana inline. No cambia la operación financiera. |

Los filtros GET, cambios de contexto y operaciones simples sin datos de contacto conservan validación inline donde no aporta valor moverla. No se inventaron nuevos campos de negocio obligatorios. Los switches envían siempre 0/1; nunca se usa HTML `required` en un switch de estado, porque eso obligaría a activarlo.

## Teléfono, email y normalización

- `FoundationRequest` aplica `ContactInput` antes de validar. El middleware estándar de Laravel conserva el trim de texto y la conversión de vacío a null, excluyendo contraseñas.
- Emails: trim, minúsculas, validación servidor `email` y límites existentes de 160/255 caracteres. Login resuelve correos antiguos con mayúsculas sin reescribir usuarios.
- Teléfonos: strings, nunca enteros. Se limpian espacios, guiones y paréntesis. `MexicanPhone` acepta `3531732687` y `+523531732687`; no acepta letras ni longitudes distintas para datos nuevos.
- Teléfonos opcionales siguen siendo nullable. Organizations/Mi negocio/Staff admiten conservar un teléfono legado del mismo registro, comparado después de limpiar separadores; cualquier valor nuevo debe cumplir la regla. No se actualizaron registros masivamente.
- No se deduce país ni se convierte automáticamente el número nacional a E.164. WhatsApp futuro debe introducir una normalización internacional explícita y consentimiento apropiado, manteniendo la cadena original cuando haga falta.
- Mensajes de validación de formularios en español en `lang/es/validation.php`, sin cambiar el idioma global del proyecto.

## Formularios y guardado

- `@formStart`, `@fieldAttributes` y `@fieldError` centralizan identidad del formulario, atributos ARIA y errores escapados. `FormState` aísla `old input` por formulario mediante `_form` (hash, sólo presentación; nunca autoriza ni modifica entidades).
- Campos requeridos muestran `*`; los opcionales no se vuelven obligatorios. Los formularios de captura indican `* Campos obligatorios`. Campos condicionales de onboarding se marcan cuando se habilitan.
- Inputs email/tel adecuados; etiquetas asociadas o envolviendo al control, `aria-invalid`, `aria-describedby`, foco visible y errores junto al campo. El resumen general permanece para conflictos de negocio/campos ocultos. Las secciones colapsadas con errores se abren.
- Se conservan texto, selects, switches y selecciones. El navegador no permite repoblar archivos ni contraseñas; tampoco se recuperan tokens de tarjeta ni payer_email (protección preexistente de Mercado Pago).
- `public/assets/forms/forms.js` se carga en layouts público, admin y activación. Reemplaza el script exclusivo de Agenda.
- Sólo bloquea formularios POST; GET, enlaces y botones locales no se bloquean. Muestra `Espere…`, deshabilita submit y marca `aria-busy`/`aria-disabled`. Conserva el name/value del botón enviado mediante un hidden temporal. Recupera el estado al cancelar el evento y al volver con la caché del navegador.
- Conserva confirmaciones existentes; añade confirmaciones de desactivación/cancelación/suspensión y eliminación de horarios/bloqueos donde faltaban. El bloqueo del navegador complementa la idempotencia financiera y los locks existentes; no sustituye las reglas del servidor.
- Alerts administrativos aceptan `success`, `error`, `warning`, `info` y el `status` existente. No se rediseñó UI Polish V2.

## Arquitectura de notificaciones

`FoundationNotification` usa Laravel Notifications, `ShouldQueue` y `ShouldBeEncrypted`. Cada canal tiene su propio job en `notifications`, conexión durable configurable (database por defecto). Se rechazan sync y `billing_database` en el dispatcher. Middleware de jobs limpia y restaura el contexto de organización; las consultas de citas siguen sujetas a ID de cita, organización y destinatario.

`NotificationDispatcher` agenda después del commit exterior y captura fallos de preparación/encolado. Un rollback no envía. El dato de negocio persiste primero y es la fuente principal. Un canal fallido se reintenta por separado (3 intentos, pausas 60/300 segundos; timeout 20 segundos, HTTP/SMTP 10 segundos).

Eventos implementados:

| Evento | Email al cliente | Base interna / Telegram |
|---|---|---|
| Cita creada | Sí, si hay email y el canal está habilitado | No; evita ruido por cada cita |
| Invitación / regeneración de activación | Sí, opcional | No se expone el token |
| Nuevo lead | No | Aviso interno opcional |
| Pago recibido, manual o Mercado Pago | No | Aviso interno opcional |
| Pago rechazado validado por Mercado Pago | No | Aviso interno opcional, deduplicado por pago/cuenta/entorno |
| Suscripción próxima a vencer o vencida | No | Revisión diaria opcional, sin alterar contrato ni cobros |
| Webhook con fallo persistente | No | Desde el tercer intento de procesamiento; nunca por tráfico sin firma |

`InternalAlert` guarda datos mínimos en la tabla estándar `notifications` para superadministradores activos exclusivamente. No crea un nuevo centro de notificaciones en UI ni entrega alertas globales a usuarios cliente. Se pueden consultar mediante `User::notifications`/`unreadNotifications`. Telegram recibe un único aviso interno global, no uno por administrador. Los mensajes sólo contienen tipo de evento e IDs internos, no nombres, teléfonos, emails, tarjetas ni payloads del proveedor.

Deduplicación de avisos por evento/canal/destinatario en caché durante 30 días. Si falla el encolado se libera la marca. Los vencimientos se distinguen por suscripción, fecha y tipo de aviso. Es una base transaccional de mejor esfuerzo: no es un outbox durable ni ofrece exactamente una entrega. Caída de cola antes del encolado requiere revisar la operación; un timeout externo puede producir repetición al reintentar. El panel conserva los datos aunque no llegue el aviso. Los retries de jobs se gestionan con los comandos estándar de Laravel.

## Activación y correo

`AccountActivationInvitation` contiene el enlace en un payload de cola cifrado con APP_KEY. Antes de entregar, se revalida vigencia, destinatario y permisos actuales; enlaces revocados/usados no se envían. La regeneración no cambia contraseñas. `AppointmentCreated` incluye negocio, servicio, profesional, fecha/hora de Ciudad de México y referencia, sin teléfono ni notas privadas. Si la cita se canceló antes de procesar, no se entrega confirmación.

La notificación opcional no sustituye el enlace copiable del panel. Sin correo configurado o con una falla, el enlace manual continúa funcionando. No se utiliza el mailer log/failover para estas notificaciones, evitando que un enlace de activación aparezca en logs. Se permite SMTP y array para pruebas. Otros transportes requieren incorporarlos de manera explícita.

`SafeMailChannel` y `TelegramChannel` reemplazan excepciones del transporte por códigos fijos sin encadenar la excepción original. Los logs contienen únicamente canal y resultado; no se registran URL con token, respuesta cruda, destinatario ni secreto. Los jobs cifrados requieren conservar APP_KEY al reiniciar workers. No habilitar trazas externas del HTTP client que registren URLs de Telegram.

## Configuración local o sandbox

Primero aplicar la nueva migración y preparar la cola en el entorno elegido (no ejecutado en producción por esta tarea):

```sh
php artisan migrate
```

Añadir únicamente en el `.env` independiente del entorno:

```dotenv
NOTIFICATIONS_EMAIL_ENABLED=false
NOTIFICATIONS_INTERNAL_ENABLED=false
NOTIFICATIONS_QUEUE_CONNECTION=database
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=tls
MAIL_SCHEME=null
MAIL_FROM_ADDRESS=notifications@example.com
MAIL_FROM_NAME="ACERCA"
TELEGRAM_ENABLED=false
TELEGRAM_BOT_TOKEN=
TELEGRAM_CHAT_ID=
```

Host, remitente y credenciales son placeholders. No se hardcodeó `referencia@example.test`. Para puerto 587 usar TLS/STARTTLS; para 465 usar `MAIL_ENCRYPTION=ssl` o `MAIL_SCHEME=smtps` según proveedor. Se conserva detección estándar de esquema por puerto si no hay esquema/cifrado explícito. Nunca deshabilitar verificación de certificados.

Después de configurar, refrescar caché de configuración y reiniciar exclusivamente el worker del entorno que se esté preparando. Para desarrollo:

```sh
php artisan config:clear
php artisan queue:work database --queue=notifications --sleep=3 --tries=3 --timeout=20
```

La conexión debe tener retry_after mayor que 20 segundos; database ya usa 90. `--queue=billing` no procesa notificaciones. No se creó ni reinició ningún worker remoto. Si después se opera en efra.biz, usar su usuario efrabiz, su directorio y `/opt/plesk/php/8.2/bin/php`, con un servicio separado aprobado para notifications; no modificar acerca.mx.

### Probar SMTP sandbox

1. Configurar una cuenta SMTP de prueba y un remitente autorizado en el `.env` sandbox; comprobar DNS/remitente según el proveedor.
2. Aplicar migración, habilitar `NOTIFICATIONS_EMAIL_ENABLED=true`, refrescar config y ejecutar worker `notifications`.
3. Crear un usuario de prueba desde el panel: verificar que permanece visible el enlace manual y llega la invitación al buzón controlado. Regenerar y comprobar que la invitación anterior queda inválida y la contraseña no cambia.
4. Reservar una cita con un email de prueba propio; comprobar fecha/hora, servicio, profesional y referencia. Reservar sin email: no debe generarse correo.
5. Ante error SMTP, comprobar que el registro existe y el fallo está sanitizado. Revisar `php artisan queue:failed`; corregir SMTP antes de reintentar el UUID concreto mediante `queue:retry`.

### Configurar Telegram

1. Crear un bot propio mediante BotFather y obtener su token de forma privada.
2. Añadirlo al chat interno de prueba y obtener el chat ID por un medio privado; no pegar tokens en consola/logs/chat de desarrollo.
3. Configurar TELEGRAM_BOT_TOKEN y TELEGRAM_CHAT_ID sólo en `.env`, habilitar TELEGRAM_ENABLED y refrescar config/worker.
4. Crear un lead ficticio desde landing. Debe existir en PostgreSQL y llegar un aviso sin datos personales. Con Telegram deshabilitado no se hace HTTP.
5. Para la base interna activar además NOTIFICATIONS_INTERNAL_ENABLED. Son canales independientes.

### Vencimientos

```sh
php artisan notifications:subscriptions
php artisan schedule:run
```

El comando está registrado diariamente a las 08:00 de Ciudad de México mediante Schedule y withoutOverlapping. El cron/scheduler remoto debe ser configurado posteriormente por el operador; esta tarea no lo instala. Puede ejecutarse manualmente. Si ambos canales internos están apagados no envía nada. No crea cargos, no renueva y no cambia estados comerciales.

## Seguridad y límites

- Policies, middleware de organización, reglas de rol, ownership anidado, locks de Agenda y validación financiera permanecen vigentes.
- Requests usan sólo `validated()`; `_form` nunca se guarda en modelos. No se ampliaron fillable ni permisos.
- Credenciales sólo en entorno. `.env.example` contiene ejemplos y banderas desactivadas. PHPUnit fuerza los canales externos apagados; cada prueba habilita sólo su fake.
- Sin email marketing, campañas, SMS, push, WhatsApp, IA, preferencias complejas ni cancelación por email.
- WhatsApp futuro: añadir un canal Laravel y su método de presentación (`toWhatsapp` o equivalente), configuración y reglas E.164/consentimiento, manteniendo los mismos eventos y dispatch posterior al commit. No acoplar eventos a SMTP o Telegram.
- Preferencias individuales, inbox UI, outbox durable y garantías de entrega son fases posteriores; aquí hay configuración por entorno.

## Validación

Resultados finales:

| Comando | Resultado |
|---|---|
| `php artisan test --compact` | 251 tests, 2,067 aserciones; todos aprobados |
| `php vendor/bin/phpunit -c phpunit.agenda-postgres.xml` | 1 test, 10 aserciones; aprobado |
| `php vendor/bin/phpunit -c phpunit.billing-postgres.xml` | 1 test, 23 aserciones; aprobado |
| `php vendor/bin/pint --test` | Aprobado globalmente |
| `git diff --check` | Sin errores |
| `php artisan view:cache` | Compilación Blade correcta |

Total: 253 tests, 2,100 aserciones. Se añaden 30 tests y 144 aserciones a la suite principal. Las pruebas PostgreSQL usan esquemas aislados temporales; no modifican datos de negocio. Se corrigió exclusivamente formato seguro en los archivos preexistentes señalados por Pint; no se cambiaron sus expectativas de tests.

Además de PHPUnit, se probó en navegador el JavaScript real con un servidor local temporal: validación HTML mantiene el botón disponible; validación JS tardía cancela y restaura el botón; campos condicionales se vuelven obligatorios; doble clic produce una solicitud y conserva name/value del submitter. Servidor temporal detenido después de verificar.

Referencias técnicas: [Laravel Notifications 12](https://laravel.com/docs/12.x/notifications), [Telegram Bot API sendMessage](https://core.telegram.org/bots/api#sendmessage). La implementación también se contrastó con el framework instalado, sin actualizar paquetes.

## Archivos de esta fase

Inventario de esta fase: **42 archivos nuevos y 72 modificados**. `docs/EFRA_SANDBOX_READINESS.md` ya existía sin seguimiento antes de esta tarea y se conserva intacto.

### Nuevos

- `app/Console/Commands/NotifySubscriptionExpirations.php`
- `app/Http/Requests/ActivateAccountRequest.php`
- `app/Http/Requests/FoundationRequest.php`
- `app/Http/Requests/LoginRequest.php`
- `app/Http/Requests/SaveMenuCategoryRequest.php`
- `app/Http/Requests/SaveMenuItemRequest.php`
- `app/Http/Requests/SaveMenuRequest.php`
- `app/Http/Requests/SaveMicrositeLinkRequest.php`
- `app/Http/Requests/SaveMicrositeRequest.php`
- `app/Http/Requests/SaveMyBusinessRequest.php`
- `app/Http/Requests/SaveOrganizationRequest.php`
- `app/Http/Requests/SavePlanRequest.php`
- `app/Http/Requests/SaveSmartLinkRequest.php`
- `app/Http/Requests/StartMercadoPagoRequest.php`
- `app/Http/Requests/StoreChargeRequest.php`
- `app/Http/Requests/StoreMemberRequest.php`
- `app/Http/Requests/StorePaymentRequest.php`
- `app/Http/Requests/StoreSubscriptionRequest.php`
- `app/Http/Requests/UpdateAppointmentStatusRequest.php`
- `app/Http/Requests/UpdateLeadStatusRequest.php`
- `app/Http/Requests/UpdateMemberRequest.php`
- `app/Http/Requests/UpdateSubscriptionRequest.php`
- `app/Notifications/AccountActivationInvitation.php`
- `app/Notifications/AppointmentCreated.php`
- `app/Notifications/Channels/SafeMailChannel.php`
- `app/Notifications/Channels/TelegramChannel.php`
- `app/Notifications/FoundationNotification.php`
- `app/Notifications/InternalAlert.php`
- `app/Notifications/Middleware/WithoutOrganizationContext.php`
- `app/Rules/MexicanPhone.php`
- `app/Services/NotificationDispatcher.php`
- `app/Support/ContactInput.php`
- `app/Support/FormState.php`
- `config/notifications.php`
- `database/migrations/2026_09_21_000001_create_notifications_table.php`
- `docs/FORMS_NOTIFICATIONS_V1.md`
- `lang/es/validation.php`
- `public/assets/forms/forms.css`
- `public/assets/forms/forms.js`
- `tests/Feature/BillingNotificationsTest.php`
- `tests/Feature/FormsFoundationTest.php`
- `tests/Feature/NotificationsFoundationTest.php`

### Modificados

- `.env.example`
- `app/Billing/MercadoPagoEventProcessor.php`
- `app/Http/Controllers/AccountActivationController.php`
- `app/Http/Controllers/Admin/AppointmentController.php`
- `app/Http/Controllers/Admin/BillingController.php`
- `app/Http/Controllers/Admin/LeadController.php`
- `app/Http/Controllers/Admin/MemberController.php`
- `app/Http/Controllers/Admin/MenuCategoryController.php`
- `app/Http/Controllers/Admin/MenuController.php`
- `app/Http/Controllers/Admin/MenuItemController.php`
- `app/Http/Controllers/Admin/MercadoPagoController.php`
- `app/Http/Controllers/Admin/MicrositeController.php`
- `app/Http/Controllers/Admin/MicrositeLinkController.php`
- `app/Http/Controllers/Admin/MyBusinessController.php`
- `app/Http/Controllers/Admin/OrganizationController.php`
- `app/Http/Controllers/Admin/PlanController.php`
- `app/Http/Controllers/Admin/SmartLinkController.php`
- `app/Http/Controllers/Admin/SubscriptionController.php`
- `app/Http/Controllers/AuthController.php`
- `app/Http/Requests/BookingRequest.php`
- `app/Http/Requests/SaveAgendaResourceRequest.php`
- `app/Http/Requests/ScheduleBlockRequest.php`
- `app/Http/Requests/StoreClientRequest.php`
- `app/Http/Requests/StoreLeadRequest.php`
- `app/Http/Requests/WorkingHourRequest.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/AccountActivationService.php`
- `app/Services/SmartLinkQrService.php`
- `config/mail.php`
- `phpunit.agenda-postgres.xml`
- `phpunit.billing-postgres.xml`
- `phpunit.xml`
- `resources/views/admin/agenda/appointments/show.blade.php`
- `resources/views/admin/agenda/resources/actions.blade.php`
- `resources/views/admin/agenda/resources/form.blade.php`
- `resources/views/admin/agenda/staff-schedule.blade.php`
- `resources/views/admin/leads/show.blade.php`
- `resources/views/admin/menus/form.blade.php`
- `resources/views/admin/menus/item-form.blade.php`
- `resources/views/admin/menus/show.blade.php`
- `resources/views/admin/microsites/form.blade.php`
- `resources/views/admin/microsites/show.blade.php`
- `resources/views/admin/onboarding/client-readiness.blade.php`
- `resources/views/admin/onboarding/create.blade.php`
- `resources/views/admin/onboarding/my-business.blade.php`
- `resources/views/admin/onboarding/welcome.blade.php`
- `resources/views/admin/operations/activations.blade.php`
- `resources/views/admin/operations/client-history.blade.php`
- `resources/views/admin/operations/followup-row.blade.php`
- `resources/views/admin/organizations/form.blade.php`
- `resources/views/admin/saas/account.blade.php`
- `resources/views/admin/saas/charge.blade.php`
- `resources/views/admin/saas/members.blade.php`
- `resources/views/admin/saas/mercadopago.blade.php`
- `resources/views/admin/saas/organization-sections.blade.php`
- `resources/views/admin/saas/plans.blade.php`
- `resources/views/admin/smart-links/actions.blade.php`
- `resources/views/admin/smart-links/form.blade.php`
- `resources/views/admin/smart-links/state.blade.php`
- `resources/views/auth/activate.blade.php`
- `resources/views/auth/login.blade.php`
- `resources/views/booking/flow.blade.php`
- `resources/views/booking/layout.blade.php`
- `resources/views/booking/review.blade.php`
- `resources/views/components/admin/switch.blade.php`
- `resources/views/layouts/admin.blade.php`
- `resources/views/layouts/public.blade.php`
- `resources/views/partials/contact-form.blade.php`
- `routes/console.php`
- `tests/Feature/AccountActivationTest.php`
- `tests/Feature/ClientOnboardingTest.php`
- `tests/Feature/ProductReadinessTest.php`
