# Atribución comercial mínima

Implementación local en master, sin usuarios reales, fixtures nuevos ni despliegue.
Marcador: `#B45309 🦊`.

## Datos y funcionamiento

Migración `2026_10_10_000009_add_organization_commercial_acquisition.php`:

- `organizations.acquired_by`: FK nullable a users, índice y ON DELETE RESTRICT.
- `organizations.acquisition_type`: nullable, restringido mediante CHECK.
- Estados válidos: ambos NULL (histórico sin clasificar); directa + captador NULL;
  vendedor + captador existente. No hay backfill ni inferencia desde created_by.
- El rollback se rechaza cuando existen atribuciones registradas.

`created_by` conserva el autor del alta administrativa. Los nuevos formularios de
alta simple y guiada muestran “Captación atribuida a ti” al ejecutivo; el servidor
resuelve su identidad. Campos de atribución enviados por el ejecutivo, incluidos
NULL o campos anidados, se rechazan. El superadministrador elige captación directa
o un ejecutivo activo y ya activado, sin privilegios de superadministración.
La selección determina el tipo en servidor, sin campo editable de tipo.

Los campos no pertenecen a la asignación masiva del modelo. Las ediciones
generales no alteran autor ni captador. Se muestra el captador en el detalle
comercial y se filtra el listado existente por su identificador. Captadores
desactivados conservan su referencia y siguen disponibles en el filtro histórico.
La atribución no crea membresías ni modifica permisos o contratos.

## Correcciones

PATCH `admin/organizations/{organization}/commercial-acquisition`, autorizado
exclusivamente por Gate internal. No forma parte de la lista del ejecutivo.
El formulario está en el detalle comercial existente; exige selección nueva y
motivo. Reutiliza AgendaTransaction para bloquear la organización y guardar
atribución y nota en una transacción. La nota interna registra valores anteriores
y nuevos, nombres e identificadores del captador y responsable, fecha UTC y
motivo. Las notas anteriores se conservan; no hay tabla de auditoría nueva.

## Validación y límites

- SQLite en memoria: 94 pruebas pertinentes aprobadas, 1,254 assertions.
  Atribución, ejecutivo, altas, miembros, aislamiento, operaciones y activación.
- PostgreSQL: preflight sin escrituras aprobado (1 prueba, 5 assertions), base
  efectiva acerca_test con usuario acerca_test_runner. Los ocho escenarios de
  atribución aprobaron (127 assertions), exclusivamente en esquemas temporales
  con el prefijo de pruebas vigente; public no se migró ni vació.
- Incluye integridad SQL, rechazo de borrado de captador, manipulación HTTP,
  conservación al editar, corrección con motivo y rollback por fallo de la nota.
- El test de ejecutivo utiliza la fecha local de ACERCA al iniciar un contrato,
  para evitar un inicio futuro durante las horas en que UTC y México difieren.
- Se conservaron las dos exclusiones previas documentadas en COMMERCIAL_EXECUTIVE.md
  (texto de Mi plan y estructura del formulario del catálogo); no se tocaron esas
  pantallas ni se ampliaron sus pruebas.
- Comparación sólo de lectura: las tablas de negocio de acerca_dev coinciden con
  la referencia anterior; sesiones permanece con 2 registros frente a 4 de aquella
  referencia. No se migró acerca_dev ni se ejecutaron seeders.

Antes de desplegar en efra.biz: autorización específica, respaldo válido y aplicar
las migraciones pendientes del rol interno y de atribución. Validar SMTP/worker y
crear la cuenta real únicamente con datos y autorización del administrador.
No se implementaron referidos, registros públicos, comisiones ni pagos a vendedores.

## Archivos

- `app/Http/Controllers/Admin/ClientController.php`
- `app/Http/Controllers/Admin/ClientOnboardingController.php`
- `app/Http/Controllers/Admin/OrganizationController.php`
- `app/Http/Middleware/AuthorizeAdmin.php`
- `app/Http/Requests/CorrectCommercialAcquisitionRequest.php`
- `app/Http/Requests/FoundationRequest.php`
- `app/Http/Requests/SaveOrganizationRequest.php`
- `app/Http/Requests/StoreClientRequest.php`
- `app/Models/Organization.php`
- `app/Models/User.php`
- `app/Services/ClientOnboardingService.php`
- `app/Services/ClientOperationsQuery.php`
- `app/Services/CommercialAcquisition.php`
- `config/acerca.php`
- `database/migrations/2026_10_10_000009_add_organization_commercial_acquisition.php`
- `docs/COMMERCIAL_ACQUISITION.md`
- `resources/views/admin/onboarding/acquisition.blade.php`
- `resources/views/admin/onboarding/create.blade.php`
- `resources/views/admin/organizations/form.blade.php`
- `resources/views/admin/organizations/show.blade.php`
- `resources/views/admin/saas/clients.blade.php`
- `routes/web.php`
- `tests/Feature/CommercialAcquisitionTest.php`
- `tests/Feature/CommercialExecutiveTest.php`
- `tests/Postgres/CommercialAcquisitionPostgresTest.php`
