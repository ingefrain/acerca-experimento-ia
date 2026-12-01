# Agenda V1 — inventario de cambios

7 archivos modificados y 48 archivos creados. No se modificaron migraciones históricas ni dependencias.

## Modificados

- `app/Models/Branch.php`
- `app/Models/Organization.php`
- `config/acerca.php`
- `config/database.php`
- `resources/views/admin/dashboard.blade.php`
- `resources/views/layouts/admin.blade.php`
- `routes/web.php`

## Creados

- `app/Http/Controllers/Admin/AgendaResourceController.php`
- `app/Http/Controllers/Admin/AppointmentController.php`
- `app/Http/Controllers/Admin/ServiceController.php`
- `app/Http/Controllers/Admin/StaffMemberController.php`
- `app/Http/Controllers/Admin/StaffScheduleController.php`
- `app/Http/Controllers/BookingController.php`
- `app/Http/Requests/BookingRequest.php`
- `app/Http/Requests/SaveAgendaResourceRequest.php`
- `app/Http/Requests/ScheduleBlockRequest.php`
- `app/Http/Requests/WorkingHourRequest.php`
- `app/Models/Appointment.php`
- `app/Models/ScheduleBlock.php`
- `app/Models/Service.php`
- `app/Models/StaffMember.php`
- `app/Models/WorkingHour.php`
- `app/Services/AgendaConfigurationService.php`
- `app/Services/AgendaTransaction.php`
- `app/Services/AppointmentAvailabilityService.php`
- `app/Services/AppointmentBookingService.php`
- `database/migrations/2026_09_18_000001_create_agenda_tables.php`
- `database/seeders/AgendaDemoSeeder.php`
- `docs/AGENDA_V1.md`
- `docs/AGENDA_V1_ARCHIVOS.md`
- `phpunit.agenda-postgres.xml`
- `public/assets/admin/agenda.css`
- `public/assets/booking/booking.css`
- `resources/views/admin/agenda/appointments/calendar.blade.php`
- `resources/views/admin/agenda/appointments/card.blade.php`
- `resources/views/admin/agenda/appointments/filters.blade.php`
- `resources/views/admin/agenda/appointments/index.blade.php`
- `resources/views/admin/agenda/appointments/show.blade.php`
- `resources/views/admin/agenda/errors.blade.php`
- `resources/views/admin/agenda/resources/actions.blade.php`
- `resources/views/admin/agenda/resources/form.blade.php`
- `resources/views/admin/agenda/resources/index.blade.php`
- `resources/views/admin/agenda/resources/show.blade.php`
- `resources/views/admin/agenda/staff-schedule.blade.php`
- `resources/views/booking/confirmation.blade.php`
- `resources/views/booking/flow.blade.php`
- `resources/views/booking/layout.blade.php`
- `resources/views/booking/review.blade.php`
- `resources/views/components/admin/appointment-status.blade.php`
- `tests/Concerns/CreatesAgenda.php`
- `tests/Feature/AgendaAdminTest.php`
- `tests/Feature/AgendaAvailabilityTest.php`
- `tests/Feature/AgendaBookingTest.php`
- `tests/Postgres/AgendaConcurrencyTest.php`
- `tests/Support/agenda-booking-worker.php`

