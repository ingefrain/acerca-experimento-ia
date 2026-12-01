<?php

namespace Tests\BillingPostgres;

use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingTimeFirstTest extends TestCase
{
    public function test_time_first_availability_and_booking(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame('acerca_test', DB::selectOne('select current_database() as n')->n);
        $schema = 'billing_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.pgsql');
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path' => $schema, 'app.url' => 'http://localhost', 'acerca.site_mode' => 'production']);
            DB::purge('pgsql');
            $this->assertSame($schema, DB::selectOne('select current_schema() as n')->n);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
            $this->travelTo(CarbonImmutable::parse('2026-10-05 08:00', config('acerca.timezone')));
            $org = Organization::create(['name' => 'Agenda', 'slug' => 'agenda-test']);
            $service = $org->services()->create(['name' => 'Corte', 'duration_minutes' => 30]);
            $staff = [];
            foreach (['Ana', 'Luis'] as $name) {
                $person = $org->staffMembers()->create(['name' => $name]);
                $person->services()->attach($service);
                $person->workingHours()->create(['organization_id' => $org->id, 'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '10:00']);
                $staff[] = $person;
            }
            $selection = ['organizationSlug' => $org->slug, 'service_id' => $service->id, 'date' => '2026-10-05'];
            $this->get(route('booking.show', $selection))->assertOk()->assertViewHas('step', 2)->assertSee('Fecha y hora');
            $this->getJson(route('booking.slots', $selection))->assertOk()->assertJsonPath('slots.0', '09:00');
            $this->get(route('booking.show', $selection + ['time' => '09:00']))->assertOk()->assertViewHas('step', 3)
                ->assertViewHas('professionals', fn ($p) => $p->count() === 2);
            $start = CarbonImmutable::parse('2026-10-05 09:00', config('acerca.timezone'))->utc();
            $staff[0]->scheduleBlocks()->create(['organization_id' => $org->id, 'starts_at' => $start, 'ends_at' => $start->addHour(), 'reason' => 'Ausente']);
            $this->get(route('booking.show', $selection + ['time' => '09:00']))->assertOk()->assertViewHas('step', 4)
                ->assertViewHas('staff', fn ($p) => $p->id === $staff[1]->id);
            $this->get(route('booking.show', $selection + ['time' => '09:00', 'staff_member_id' => $staff[0]->id]))
                ->assertOk()->assertViewHas('step', 3)->assertViewHas('staff', null);
            $data = ['service_id' => $service->id, 'staff_member_id' => $staff[1]->id, 'date' => '2026-10-05', 'time' => '09:00',
                'customer_name' => 'Cliente', 'customer_phone' => '5512345678'];
            $this->post(route('booking.store', $org->slug), $data)->assertRedirect()->assertSessionHasNoErrors();
            $this->getJson(route('booking.slots', $selection))->assertOk()->assertJsonMissing(['09:00']);
            $this->post(route('booking.store', $org->slug), $data)->assertSessionHasErrors('time');
            $this->get(route('booking.show', $selection + ['time' => '09:00']))->assertOk()->assertViewHas('step', 2);
            $staff[1]->update(['is_active' => false]);
            $this->getJson(route('booking.slots', $selection))->assertOk()->assertExactJson(['slots' => []]);
            $other = Organization::create(['name' => 'Otro', 'slug' => 'otro-negocio']);
            $this->getJson(route('booking.slots', array_replace($selection, ['organizationSlug' => $other->slug])))->assertUnprocessable();
            $this->getJson(route('booking.slots', array_replace($selection, ['date' => '2026-01-01'])))->assertUnprocessable();

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }
}
