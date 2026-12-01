# Auditoría global de submit

## Alcance y hallazgos

Se revisaron 66 definiciones de formularios POST en 39 archivos Blade. Incluyen las operaciones PUT/PATCH/DELETE mediante `_method`; los bucles pueden generar varias instancias de una definición. Se localizaron también seis definiciones GET, incluido el componente reutilizable de filtros.

Todos los POST revisados cargan `forms.js`: mediante el layout administrativo, el público (incluida Agenda) o directamente en activación. No se encontró una vista POST sin el script, ni botones externos, `formaction`/`formmethod` o submitters con `name/value` en las vistas actuales. Estos últimos casos sí tenían brechas en el manejador y ahora se prueban para conservar su comportamiento nativo.

### Activación

Antes de modificar código se renderizó la vista real con datos SQLite en memoria y un receptor HTTP local sin efectos sobre cuentas. Al enviar campos válidos, el código original sí mostró el estado de espera, `disabled`, `aria-disabled="true"` y `aria-busy="true"`. Por tanto, la causa concreta del fallo observado por el usuario **no quedó reproducida**; no se atribuye a la ausencia de `forms.js`.

La URL del script no tenía versión. Se añadió `filemtime` en sus tres puntos de carga para que una actualización renueve su caché. Esto corrige el riesgo de ejecutar un asset anterior, sin afirmar que fuera la causa del incidente. Una validación HTML inválida tampoco dispara `submit`: el botón debe seguir disponible en ese caso.

Sí había un fallo reproducible de inicialización general: un campo requerido anidado dentro de un `label` podía provocar `NotFoundError` en `insertBefore` e impedir registrar el listener global. Se corrigió el anclaje y se registran los listeners antes de anotar campos. No se encontró ese marcado en la activación actual.

## Correcciones

- Un solo registro global, incluso si el archivo se carga dos veces.
- Métodos efectivos obtenidos del submitter (`formmethod`) y del form; GET queda libre. Laravel conserva `_method`.
- Botones asociados mediante `form.elements`, incluidos los externos; no se deshabilitan campos de datos.
- `data-loading-text` por botón y compatibilidad con `data-busy-label`. Default global: `Espere…`.
- Activación y login usan el default global `Espere…`, sin overrides innecesarios.
- `button` e `input[type=submit]` cambian su etiqueta y estado. Los botones previamente deshabilitados permanecen así.
- Se conserva exactamente el `name/value` del submitter mediante un único input temporal. No se llama a `submit()` ni se reenvía recursivamente.
- `formaction`, `formmethod`, `formtarget`, encoding y validación nativa continúan a cargo del navegador.
- Un segundo submit mientras el primero está pendiente se cancela. Confirmaciones inline y `data-confirm` se conservan.
- Cancelación síncrona por otro listener y `pageshow` restauran HTML/value, disabled y los atributos ARIA originales, eliminando el input temporal.
- La validación nativa fallida no activa el bloqueo. El foco visible existente no se modifica.

No se modificaron rutas, reglas de validación, modelos, servicios de negocio, configuración ni `.env`.

## Inventario de formularios

Todos los siguientes quedan bajo el mismo listener; el número cuenta definiciones en plantilla, no instancias renderizadas.

| Archivo bajo resources/views | POST |
| --- | ---: |
| `admin/agenda/staff-schedule.blade.php` | 5 |
| `admin/agenda/appointments/show.blade.php` | 1 |
| `admin/agenda/resources/actions.blade.php` | 1 |
| `admin/agenda/resources/form.blade.php` | 1 |
| `admin/leads/show.blade.php` | 1 |
| `admin/legal/index.blade.php` | 4 |
| `admin/menus/form.blade.php` | 1 |
| `admin/menus/item-form.blade.php` | 1 |
| `admin/menus/show.blade.php` | 4 |
| `admin/microsites/form.blade.php` | 1 |
| `admin/microsites/show.blade.php` | 3 |
| `admin/onboarding/client-access.blade.php` | 1 |
| `admin/onboarding/create.blade.php` | 1 |
| `admin/onboarding/my-business.blade.php` | 1 |
| `admin/onboarding/welcome.blade.php` | 1 |
| `admin/onboarding/wizard.blade.php` | 3 |
| `admin/operations/activations.blade.php` | 1 |
| `admin/operations/client-followup.blade.php` | 2 |
| `admin/operations/followup-row.blade.php` | 1 |
| `admin/organizations/form.blade.php` | 1 |
| `admin/privacy/account.blade.php` | 3 |
| `admin/privacy/request-list.blade.php` | 1 |
| `admin/saas/account.blade.php` | 2 |
| `admin/saas/cancellation.blade.php` | 1 |
| `admin/saas/charge.blade.php` | 2 |
| `admin/saas/client-billing.blade.php` | 1 |
| `admin/saas/client-subscription.blade.php` | 2 |
| `admin/saas/members.blade.php` | 5 |
| `admin/saas/mercadopago.blade.php` | 2 |
| `admin/saas/plans.blade.php` | 2 |
| `admin/smart-links/actions.blade.php` | 2 |
| `admin/smart-links/form.blade.php` | 1 |
| `admin/smart-links/state.blade.php` | 1 |
| `auth/activate.blade.php` | 1 |
| `auth/login.blade.php` | 1 |
| `booking/flow.blade.php` | 1 |
| `booking/review.blade.php` | 1 |
| `layouts/admin.blade.php` | 1 |
| `partials/contact-form.blade.php` | 1 |

### Operaciones sensibles

- Pago y cancelación de cargo: `admin/saas/charge`; creación de cargo: `client-billing`.
- Mercado Pago: sincronización de planes y operaciones, inicio y cancelación de suscripción en `plans`, `mercadopago` y `client-subscription`.
- Asignar/editar/cancelar suscripción: `client-subscription` y `cancellation`.
- Crear cita: `booking/flow` (revisión) y `booking/review` (confirmación); cambiar estado: `agenda/appointments/show`.
- Activar cuenta: `auth/activate`.
- Publicar/archivar documento: `admin/legal/index`.
- Todas conservan el POST y sus confirmaciones; no se ejercitaron operaciones financieras o publicación legal contra datos reales.

### JavaScript propio

`admin.js` usa `requestSubmit()` para el switch rápido de Smart Links. Este evento sí pasa por el bloqueo global. Es un checkbox, sin botón visible: tiene estado ocupado en el form y bloqueo de segundo POST, pero no una etiqueta de espera. No se deshabilita el campo antes de serializar, para conservar su valor. El resto del JS propio filtra opciones o genera códigos, sin reemplazar el submit.

## Pruebas reproducibles

Feature: `tests/Feature/FormSubmitCoverageTest.php` verifica activación, login, landing/contacto y 29 páginas administrativas con un único script diferido y versionado. Se suma a las pruebas de negocio existentes.

Batería nativa sin dependencias:

```powershell
php -S 127.0.0.1:8772 tests/Browser/forms-router.php
```

Abrir `http://127.0.0.1:8772/` y pulsar **Ejecutar pruebas**. El servidor sólo sirve una lista explícita de fixtures/assets y un receptor que devuelve el payload; no arranca Laravel ni usa base de datos/correo. Detener con Ctrl+C.

15 casos: label anidado; POST/doble clic/requestSubmit repetido; name/value/_method/checkbox; input submit; botón externo y overrides; GET; validación nativa fallida y corregida; cancelación posterior; onsubmit cancelado; confirmación cancelada/aceptada; textos configurables; pageshow con persisted; carga duplicada; opt-out; switch sin submitter.

Además se renderizaron las vistas reales de activación y login con fixtures aislados: una activación inválida mantuvo el botón disponible; los envíos válidos mostraron `Espere…`, `disabled`, `aria-disabled` y `aria-busy`. No se modificaron cuentas reales. También se probó Enter con el campo visible de la batería y volver con Atrás. En esa navegación el navegador recargó el documento; la restauración de un documento persistido se verifica adicionalmente mediante `PageTransitionEvent('pageshow', { persisted: true })`.

## Casos fuera del bloqueo

- GET, enlaces de navegación y acciones con `type=button` que no envían formularios.
- `data-submit-local`: contrato de exclusión para un manejador propio; no hay usos actuales.
- `form.submit()` directo no dispara submit/validación nativa; no se encontró ningún uso. Usar `requestSubmit()`.
- No hay `input[type=image]` en el sistema; no se añadió soporte de sus coordenadas x/y.
- JavaScript deshabilitado y POST fuera del navegador no pueden recibir este bloqueo visual. No se cambió la idempotencia del servidor ni la lógica de negocio.

## Correo local

La configuración efectiva ya tiene habilitado el correo y SMTP con TLS. Se intentó **un único correo** a `referencia@example.test` mediante el canal real y una cola temporal aislada. SMTP no lo aceptó: persiste un fallo de verificación del certificado TLS en PHP. El diagnóstico anterior identificó una cadena interceptada por Avast; no se deshabilitó verificación TLS ni se cambió `.env`.

La prueba temporal en `notifications` no fue consumida en 12 segundos; no se encontró un worker PHP de notificaciones activo en esa comprobación. Los jobs de diagnóstico se retiraron de forma selectiva. No se alteraron cuentas ni contraseñas. El correo **no está resuelto** aún.

## Validación final

| Comando / prueba | Resultado |
| --- | --- |
| `php artisan test --compact` | 291 tests, 2,654 aserciones, aprobado |
| `php vendor/bin/phpunit -c phpunit.agenda-postgres.xml` | 1 test, 10 aserciones, aprobado |
| `php vendor/bin/phpunit -c phpunit.billing-postgres.xml` | 1 test, 23 aserciones, aprobado |
| `php vendor/bin/pint --test` | Aprobado |
| `git diff --check` | Aprobado |
| `php artisan view:cache` | Vistas compiladas correctamente |
| Batería nativa de navegador | 15/15 aprobadas |

Las pruebas PostgreSQL existentes usan sus propios schemas temporales y los limpian al terminar. Sin commit ni despliegue.
