# Client Setup Wizard V1

## Alcance

Asistente de configuración y detalle operativo por pestañas sobre Laravel/Blade/Eloquent. Se reutilizan alta de clientes, activación segura, roles, planes, Smart Links, micrositios, menús, Agenda y cobranza existentes. No añade permisos de producto ni cambia precios.

## Datos y progreso

Migración `2026_09_22_000002_add_client_setup.php`: agrega a `organizations` `setup_modules` JSONB nullable, `setup_verifications` JSONB nullable y `setup_completed_at` timestamp nullable. Se excluyen de asignación masiva ordinaria y se rechazan explícitamente en formularios de negocio.

Selección interna explícita: `reviews`, `microsite`, `menu`, `appointments`, `website`. WhatsApp aparece deshabilitado como Próximamente. La selección no es un motor de entitlements ni una relación inferida del nombre del plan.

Seis pasos:

1. **Datos del negocio:** nombre, contacto, teléfono, email y dirección presentes; editar mediante el formulario existente.
2. **Plan:** negocio activo y suscripción efectiva activa o de prueba. Muestra precio, periodo, renovación y cancelación programada.
3. **Acceso:** administrador con membresía y usuario activos, cuenta activada. Una invitación pendiente no completa este paso.
4. **Soluciones:** al menos una selección explícita. No se seleccionan módulos por el mero hecho de tener registros históricos.
5. **Configuración:** comprobaciones de los módulos seleccionados exclusivamente.
6. **Verificación:** login manual y pruebas adicionales pertinentes; plan y recursos también se validan automáticamente antes de finalizar.

El porcentaje es `floor(comprobaciones completas / comprobaciones requeridas * 100)`. Cada dato básico, acceso, plan, selección, comprobación de configuración y verificación cuenta una unidad. Sin módulos se añade una comprobación pendiente para no dar por terminada la configuración vacía. No se obliga a usar cinco productos para llegar al 100%.

### Reglas por solución

| Solución | Comprobación automática | Verificación humana |
| --- | --- | --- |
| Reseñas NFC | Smart Link activo, tipo redirect y destino; URLs NFC/QR disponibles mediante el flujo existente | Destino, lectura de QR y tarjeta NFC |
| Micrositio | Micrositio activo con branding (logo o colores) y enlace activo en ese mismo micrositio | Login general; revisión visual por operador |
| Menú | Menú activo con categoría activa y producto activo en esa categoría | Login general; revisión de contenido por operador |
| Agenda | Servicio activo, profesional activo y un profesional con servicio asociado y horario activo | Probar disponibilidad en la agenda pública |
| Página web | Smart Link activo con URL de destino | Abrir y comprobar la página web |

No se hacen peticiones HTTP a destinos arbitrarios para “validar” páginas ni se afirma haber probado dispositivos automáticamente. Website no incorpora un editor de sitios. La disponibilidad de recursos no garantiza que haya un hueco libre en Agenda; por eso existe la prueba manual.

Las verificaciones guardan ID del operador y fecha del servidor. Editar la selección de soluciones reinicia verificaciones y finalización; guardar la misma selección no las borra. Guardar una nueva checklist permite corregir comprobaciones anteriores y exige finalizar de nuevo. La finalización comprueba datos actuales bajo bloqueo de organización y es repetible sin cambiar la fecha original.

## Estados

Precedencia operativa: Suspendido → Vencido/terminado → En configuración (sin finalización) → Sin actividad → Requiere atención → Listo.

Un cliente nuevo no se marca con atención por no tener menú/micrositio/agenda sin contratar. La atención después de la configuración conserva señales comerciales, activación pendiente, saldo y seguimiento, y cuenta recursos sólo para las soluciones seleccionadas. Listo es el resultado operativo sin alertas; la finalización queda conservada como hito.

El asistente recalcula su checklist al abrir el detalle. Tras finalizar se contrae y predomina la operación normal. Cambios posteriores en contenido pueden requerir volver a verificar; las marcas manuales son evidencia puntual, no monitoreo continuo ni garantía de disponibilidad externa. Los clientes existentes no reciben una finalización inventada: hay que seleccionar sus soluciones y confirmar el checklist.

## Pestañas y permisos

| Pestaña | Contenido |
| --- | --- |
| Resumen | Progreso cerca del encabezado, asistente, salud, actividad, datos y soluciones |
| Acceso | Usuarios, rol, activación pendiente/vigente, crear/regenerar, enlace de una sola visualización y copia |
| Suscripción | Plan, importe, periodo, renovación, cancelación y asignación interna |
| Cobranza | Cargos, pagos y saldos existentes |
| Seguimiento | Notas internas y followups paginados |
| Historial | Timeline paginado existente |
| Privacidad | Solicitudes al negocio y acceso a sus documentos |

Son enlaces de servidor `?section=...`, utilizables sin JavaScript y con pestaña actual marcada. Los paneles no seleccionados están ocultos. Notas, cobros, historial y datos internos nunca se renderizan para usuarios cliente. Un cliente puede consultar su organización con los permisos existentes, pero no abrir pestañas internas mediante parámetros.

La selección/finalización del wizard es interna. El cliente administra sus recursos bajo policies existentes, ve el progreso correspondiente en su bienvenida/dashboard y un administrador del negocio puede gestionar sus documentos y solicitudes de privacidad. Los IDs de otras organizaciones siguen devolviendo 404; no se concede acceso a finanzas mediante el wizard.

## Acceso y correo

Reutiliza `AccountActivationService`: creación de cuenta, token hasheado, enlace temporal, regeneración que revoca el anterior y copia desde aviso cifrado de sesión. Con email habilitado y SMTP se muestra “Regenerar y enviar email”; se solicita el envío por la cola de notificaciones existente. No se afirma entrega: esta versión no recibe confirmación del proveedor de correo. Con correo deshabilitado el enlace manual permanece.

## Interfaz y móvil

Acordeones nativos `<details>`, resúmenes táctiles, paso actual violeta, check verde, pendiente neutro y advertencia amarilla. Barra visible arriba. Pestañas con desplazamiento horizontal dentro de su propio contenedor. Formularios en una columna a anchos pequeños, labels y errores asociados. Reutiliza CSS/UI Polish y bloqueo de doble envío. No incorpora paquetes ni componentes de otro framework.

## Prueba manual

1. Crear cliente o abrir uno existente en `/admin/clients`. Debe aparecer En configuración y el asistente en Resumen.
2. Completar negocio, asignar plan (Inicio/Próxima renovación) y activar el administrador desde Acceso.
3. Seleccionar sólo Reseñas NFC. Crear Smart Link y probar URL, NFC y QR; marcar únicamente pruebas reales.
4. Guardar verificaciones y finalizar. Debe llegar a 100% sin exigir menú, micrositio o Agenda. El asistente se contrae.
5. Añadir Menú a soluciones: se reinicia verificación y se requieren menú/categoría/producto activos. Comprobar que un producto inactivo no completa el paso.
6. Abrir las siete pestañas. Paginar notas/cobros/historial y comprobar que se mantiene la sección. Probar a 360 y 390 px de ancho, teclado y navegador sin JS.
7. Entrar como cliente y verificar aislamiento y ausencia de datos internos; probar un ID de otro negocio debe fallar.

## Migraciones

- `2026_09_22_000001_create_legal_privacy_foundation.php`: documentos, aceptaciones y solicitudes ARCO, FK y unicidad.
- `2026_09_22_000002_add_client_setup.php`: selección, verificaciones y finalización.

No modifica migraciones anteriores, tablas de pagos ni índices de concurrencia de Agenda/Mercado Pago. Aplicar localmente con `php artisan migrate`; el seeder legal es opcional. No se ejecutó despliegue ni migración sobre producción.

## Validación final

| Comando | Resultado |
| --- | --- |
| `php artisan test --compact` | 280 tests, 2,348 aserciones, aprobados |
| `php vendor/bin/phpunit -c phpunit.agenda-postgres.xml` | 1 test, 10 aserciones, aprobado |
| `php vendor/bin/phpunit -c phpunit.billing-postgres.xml` | 1 test, 23 aserciones, aprobado |
| `php vendor/bin/pint --test` | Aprobado en todo el proyecto |
| `git diff --check` | Sin errores |
| `php artisan view:cache` | Vistas compiladas correctamente |

Total: **282 tests y 2,381 aserciones**. Se agregaron 29 feature tests. Dos pruebas existentes ajustan sus expectativas a la nueva definición de progreso/estado; no se retiraron pruebas. Los escenarios PostgreSQL usan esquemas temporales aislados y verifican contención real, unicidad de reserva/pago y consistencia de renovación. Las peticiones al proveedor en tests usan HTTP simulado, sin cobros ni cancelaciones reales.

Runtime local de validación: PHP 8.2.12. No se afirmó validar un runtime de producción.

## Limitaciones y revisión pendiente

La comprobación visual con navegador no pudo realizarse: el webview de la herramienta no se conectó. Se generaron vistas con datos sintéticos en SQLite en memoria y se revisó la estructura del HTML. Los casos de permisos, operaciones, datos y respuestas HTTP se verifican por feature tests. La revisión visual en móvil real sigue siendo recomendable antes de publicar.

Los documentos de trabajo y la operación ARCO requieren revisión legal humana: consultar `LEGAL_PRIVACY_V1.md`. No hay envío de documentos a producción, purgas, CFDI, WhatsApp ni IA.

## Inventario de archivos

45 creados y 32 modificados. No hay eliminaciones.

### Creados

- `app/Http/Controllers/Admin/ClientSetupController.php`
- `app/Http/Controllers/Admin/LegalDocumentController.php`
- `app/Http/Controllers/Admin/PrivacyController.php`
- `app/Http/Controllers/Admin/SubscriptionCancellationController.php`
- `app/Http/Controllers/LegalController.php`
- `app/Http/Requests/LegalPrivacyActionRequest.php`
- `app/Http/Requests/StoreLegalDocumentRequest.php`
- `app/Http/Requests/StorePrivacyRequest.php`
- `app/Models/LegalAcceptance.php`
- `app/Models/LegalDocument.php`
- `app/Models/PrivacyRequest.php`
- `app/Services/LegalDocumentService.php`
- `app/Services/PrivacyAccess.php`
- `app/Services/SubscriptionCancellationService.php`
- `database/migrations/2026_09_22_000001_create_legal_privacy_foundation.php`
- `database/migrations/2026_09_22_000002_add_client_setup.php`
- `database/seeders/LegalDocumentDraftSeeder.php`
- `docs/CLIENT_SETUP_WIZARD_V1.md`
- `docs/LEGAL_PRIVACY_V1.md`
- `public/assets/admin/setup.css`
- `public/assets/legal/legal.css`
- `resources/views/admin/legal/fields.blade.php`
- `resources/views/admin/legal/index.blade.php`
- `resources/views/admin/onboarding/client-access.blade.php`
- `resources/views/admin/onboarding/wizard.blade.php`
- `resources/views/admin/operations/client-followup.blade.php`
- `resources/views/admin/operations/client-timeline.blade.php`
- `resources/views/admin/privacy/account.blade.php`
- `resources/views/admin/privacy/index.blade.php`
- `resources/views/admin/privacy/request-list.blade.php`
- `resources/views/admin/saas/cancellation.blade.php`
- `resources/views/admin/saas/client-billing.blade.php`
- `resources/views/admin/saas/client-subscription.blade.php`
- `resources/views/components/admin/client-tabs.blade.php`
- `resources/views/components/admin/setup-progress.blade.php`
- `resources/views/components/admin/setup-step.blade.php`
- `resources/views/components/legal-document.blade.php`
- `resources/views/components/legal-links.blade.php`
- `resources/views/components/privacy-notice.blade.php`
- `resources/views/components/privacy-request-status.blade.php`
- `resources/views/legal/show.blade.php`
- `tests/Feature/ClientSetupWizardTest.php`
- `tests/Feature/LegalAutomaticCancellationTest.php`
- `tests/Feature/LegalPrivacyTest.php`
- `tests/Feature/SubscriptionCancellationTest.php`

### Modificados

- `app/Http/Controllers/Admin/OperationsController.php`
- `app/Http/Controllers/Admin/OrganizationController.php`
- `app/Http/Middleware/AuthorizeAdmin.php`
- `app/Http/Middleware/SetOrganizationContext.php`
- `app/Http/Requests/SaveMyBusinessRequest.php`
- `app/Http/Requests/SaveOrganizationRequest.php`
- `app/Http/Requests/StoreClientRequest.php`
- `app/Http/Requests/StoreSubscriptionRequest.php`
- `app/Models/Organization.php`
- `app/Services/BillingService.php`
- `app/Services/ClientOperationsQuery.php`
- `app/Services/OnboardingProgressService.php`
- `resources/views/admin/onboarding/client-readiness.blade.php`
- `resources/views/admin/onboarding/create.blade.php`
- `resources/views/admin/operations/client-history.blade.php`
- `resources/views/admin/operations/client-summary.blade.php`
- `resources/views/admin/operations/dashboard.blade.php`
- `resources/views/admin/operations/followup-row.blade.php`
- `resources/views/admin/organizations/show.blade.php`
- `resources/views/admin/saas/organization-sections.blade.php`
- `resources/views/admin/saas/subscription.blade.php`
- `resources/views/auth/activate.blade.php`
- `resources/views/booking/flow.blade.php`
- `resources/views/booking/review.blade.php`
- `resources/views/components/admin/health.blade.php`
- `resources/views/components/admin/onboarding-progress.blade.php`
- `resources/views/layouts/admin.blade.php`
- `resources/views/layouts/public.blade.php`
- `resources/views/partials/contact-form.blade.php`
- `routes/web.php`
- `tests/Feature/OperationsTest.php`
- `tests/Feature/ProductReadinessTest.php`
