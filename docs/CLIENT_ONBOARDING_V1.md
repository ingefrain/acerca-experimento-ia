# ACERCA · Client Onboarding & Product Readiness V1

Guía de la implementación de onboarding ya presente en el commit `7075fb8`, completada documentalmente durante Operations V1. No requiere repetir su implementación ni migración.

## Flujo interno

Super_admin abre `/admin/clients/create` y completa negocio, sucursal opcional, primer administrador, plan activo, fechas de suscripción y cargo opcional. `ClientOnboardingService` crea todo dentro de una transacción. El importe/periodo se copia del plan mediante `BillingService`; para crear un plan nuevo se usa primero la pantalla Planes.

Organization ya tiene los campos de negocio necesarios. No se añadieron columnas comerciales redundantes. El primer usuario pertenece exclusivamente al negocio nuevo y recibe `organization_admin`. La cuenta se prepara sin contraseña temporal visible.

Tras guardar se abre el detalle: copiar activación, configurar módulos, crear cargos, registrar abonos y gestionar contrato/usuarios, sin SQL. Negocio o acceso inactivo prepara la cuenta sin emitir un enlace utilizable.

## Activación segura

- GET/POST `/activate-account/{token}`, sólo invitados.
- Token aleatorio de 64 caracteres, hash SHA-256 persistido, caducidad de 48 horas en `config/acerca.php`.
- Se guarda creación, expiración, uso y revocación en `account_activations`.
- El usuario confirma el email destinatario y define contraseña de 12–72 caracteres, mayúsculas/minúsculas, números, símbolos y confirmación; cast `hashed` nativo.
- Consumo de una sola vez, bloqueos de Organization/usuario/activación y revalidación dentro de la transacción. Verifica negocio, usuario, membresía y rol activos. Una cuenta activada no puede utilizar esta vía como recuperación de contraseña.
- Regenerar invalida las invitaciones pendientes de ese usuario. Desactivar, retirar acceso o cambiar el rol revoca invitaciones pendientes.
- La URL se construye desde `APP_URL`; no desde un Host enviado por quien solicita la página.
- El enlace completo sólo se muestra tras generarlo, con flash de sesión cifrado mediante Laravel Crypt. No se puede recuperar del hash posteriormente.
- Página sin metadatos sociales con token, no-store, no-referrer y noindex; solicitudes limitadas por tasa. No se envían emails.

No se acepta cambiar usuario, organización, rol o privilegios desde el formulario público. Un enlace inválido, usado, revocado o vencido responde 410. Un usuario pendiente no puede iniciar sesión con la contraseña aleatoria interna.

## Primer acceso y roles

Después de activar: login normal → bienvenida → dashboard. `welcome_seen_at` se marca al continuar. El checklist infiere cinco pasos de los registros existentes: negocio, micrositio, Smart Link, menú y agenda (servicio + profesional). Cada paso representa 20%; no obliga a completar módulos opcionales ni certifica todos los horarios.

Super_admin administra todos los roles cliente. Organization_admin sólo crea/gestiona editores y lectores de su organización; no modifica administradores ni su propio acceso. Sólo super_admin vincula usuarios existentes ya activados, conservando su contraseña. Se protege al último administrador activo. Editores y lectores mantienen permisos anteriores.

`/admin/my-business` permite al administrador cliente cambiar información pública razonable, nunca IDs internos, estado comercial, notas, plan, saldos o pagos. `/admin/my-subscription` muestra plan, importe, periodo, fechas, saldo propio y contacto ACERCA.

## Lifecycle y restricciones

Prospecto (Lead existente) → cliente creado → trial/active → past_due/expired/suspended/cancelled. No se introduce una entidad CRM.

- Trial/active operan; past_due conserva operación con aviso.
- Expired permite login y lectura, bloquea escritura y nuevas reservas según SaaS Core.
- Suspended bloquea módulos y conserva acceso a cuenta/plan.
- Cancelled opera hasta fin futuro; después lectura. Sin contrato o inicio futuro: lectura.
- Ninguna condición elimina contenido ni cambia contraseñas.

## Instalación y demo

Migración `2026_09_19_000002_create_account_activations.php`, ya aplicada localmente. Incluye `users.activation_pending` con default false (cuentas anteriores siguen funcionando) y `welcome_seen_at` nullable. No repetir migraciones históricas.

```bash
php artisan migrate
php artisan db:seed --class=ClientOnboardingDemoSeeder
```

El seeder sólo admite local/testing, reutiliza SaaS/Agenda y añade `activacion@example.test`, lector pendiente de Barbería. Muestra el enlace sólo al crear la cuenta; al repetirlo no cambia hashes ni regenera tokens. Para obtener otro enlace usar Usuarios en el panel. Las cuentas demo anteriores y sus contraseñas se conservan. No usar `AdminUserSeeder` como prueba de idempotencia de contraseñas: ese seeder configura explícitamente la contraseña interna del entorno.

`APP_URL` debe ser el origen/base real. Para esta instalación es `http://localhost/acerca/site/public`. `.env` continúa ignorado. `phpunit.xml` fija una URL raíz de pruebas para que una instalación local bajo subdirectorio no altere el enrutamiento de los tests.

## Prueba manual y límites

1. Como interno crear un cliente de prueba, elegir plan y copiar activación.
2. Abrir el enlace como invitado, definir contraseña y hacer login. Completar bienvenida es opcional para operar.
3. Reabrir el enlace usado debe fallar. Regenerar uno pendiente debe invalidar el anterior.
4. Invitar editor/lector como organization_admin; no deben ofrecerse privilegios internos ni administrador.
5. Probar Café vencido: consulta permitida, edición y reservas bloqueadas. Mi plan mantiene contacto ACERCA.
6. Repetir el seeder conserva usuarios, pagos, contraseñas y tokens existentes.

Se incorporaron 20 tests de onboarding/activación/product readiness sobre el SaaS previo; la suite base de esta fase quedó en 155 tests / 1,276 aserciones, más 1 / 10 de concurrencia PostgreSQL. [Operations V1](OPERATIONS_V1.md) documenta la validación posterior y su inventario.

Sin correo externo, restablecimiento de contraseña, automatización comercial ni integraciones. Entrega de enlaces manual y privada. La configuración inicial es orientativa. Recomendación posterior: recuperación de cuentas y medición de la experiencia de los primeros clientes.
