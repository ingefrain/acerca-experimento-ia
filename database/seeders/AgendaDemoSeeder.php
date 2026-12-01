<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Services\AgendaTransaction;
use App\Services\AppointmentAvailabilityService;
use App\Services\AppointmentBookingService;
use Illuminate\Database\Seeder;

class AgendaDemoSeeder extends Seeder
{
    public function run(): void
    {
        $organization = Organization::firstOrCreate(['slug' => 'barberia-acerca'], [
            'name' => 'Barbería Acerca', 'business_type' => 'Barbería',
            'notes' => 'Negocio de demostración. Datos y precios ficticios.', 'is_active' => true,
        ]);
        app(AgendaTransaction::class)->run($organization->id, function () use ($organization) {
            $branch = $organization->branches()->firstOrCreate(['slug' => 'centro'], ['name' => 'Centro', 'address' => 'Ubicación de demostración', 'is_active' => true]);
            $services = collect();
            foreach ([['Corte', 30, '180.00'], ['Barba', 30, '120.00'], ['Corte + barba', 60, '280.00']] as [$name, $duration, $price]) {
                $services->push($organization->services()->firstOrCreate(['name' => $name], [
                    'branch_id' => $branch->id, 'description' => 'Servicio de demostración. Precio de ejemplo.',
                    'duration_minutes' => $duration, 'price' => $price, 'is_active' => true,
                ]));
            }
            foreach (['Diego', 'Carlos'] as $name) {
                $staff = $organization->staffMembers()->firstOrCreate(['name' => $name], [
                    'branch_id' => $branch->id, 'bio' => 'Profesional de demostración de Barbería Acerca.', 'is_active' => true,
                ]);
                $staff->services()->syncWithoutDetaching($services->pluck('id')->all());
                foreach (range(1, 6) as $day) {
                    foreach ([['09:00:00', '14:00:00'], ['16:00:00', '20:00:00']] as [$start, $end]) {
                        $staff->workingHours()->firstOrCreate(['day_of_week' => $day, 'start_time' => $start, 'end_time' => $end], [
                            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'is_active' => true,
                        ]);
                    }
                }
            }

            if (! $organization->appointments()->where('notes', 'Cita ficticia creada por AgendaDemoSeeder.')->exists()) {
                $staff = $organization->staffMembers()->where('name', 'Diego')->firstOrFail();
                $service = $services->first();
                $availability = app(AppointmentAvailabilityService::class);
                for ($offset = 1; $offset <= 7; $offset++) {
                    $date = $availability->now()->addDays($offset)->toDateString();
                    $slots = $availability->slots($organization->id, $service->id, $staff->id, $branch->id, $date);
                    if ($slots) {
                        $appointment = app(AppointmentBookingService::class)->book($organization->id, [
                            'branch_id' => $branch->id, 'service_id' => $service->id, 'staff_member_id' => $staff->id,
                            'date' => $date, 'time' => $slots[0], 'customer_name' => 'Cliente de demostración',
                            'customer_phone' => '0000000000', 'customer_email' => 'demo@example.com',
                        ], 'admin');
                        $appointment->update(['notes' => 'Cita ficticia creada por AgendaDemoSeeder.']);
                        break;
                    }
                }
            }
        });
    }
}
