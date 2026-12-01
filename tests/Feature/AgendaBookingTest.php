<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Organization;
use App\Services\AppointmentBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAgenda;
use Tests\TestCase;

class AgendaBookingTest extends TestCase
{
    use CreatesAgenda, RefreshDatabase;

    private function url(): string
    {
        return route('booking.show', $this->organization->slug);
    }

    public function test_saved_lunch_break_is_respected_by_public_slots_review_and_booking(): void
    {
        $this->service->update(['duration_minutes'=>60]);
        app(\App\Services\AgendaConfigurationService::class)->saveWeek($this->staff, [
            'branch_id'=>$this->branch->id,'days'=>[1],'replace_existing'=>1,
            'ranges'=>[['start_time'=>'09:00','end_time'=>'19:00','break_start'=>'14:00','break_end'=>'15:00']],
        ]);
        $selection=array_intersect_key($this->bookingData(),array_flip(['branch_id','service_id','staff_member_id','date']));
        $slots=$this->getJson(route('booking.slots',$this->organization->slug).'?'.http_build_query($selection))->assertOk()->json('slots');
        foreach (['09:00','13:00','15:00','18:00'] as $time) $this->assertContains($time,$slots);
        foreach (['13:15','13:30','14:00','14:45','18:15'] as $time) $this->assertNotContains($time,$slots);
        foreach (['13:30','14:00'] as $time) {
            $this->post(route('booking.review',$this->organization->slug),$this->bookingData(['time'=>$time]))->assertSessionHasErrors('time');
            $this->post($this->url(),$this->bookingData(['time'=>$time]))->assertSessionHasErrors('time');
        }
        $this->assertDatabaseCount('appointments',0);
        $this->post($this->url(),$this->bookingData(['time'=>'15:00']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('appointments',1);
        $this->assertSame('16:00',Appointment::first()->ends_at->setTimezone(config('acerca.timezone'))->format('H:i'));
    }

    public function test_continuous_saved_hours_keep_midday_available(): void
    {
        app(\App\Services\AgendaConfigurationService::class)->saveWeek($this->staff, [
            'branch_id'=>$this->branch->id,'days'=>[1],'replace_existing'=>1,
            'ranges'=>[['start_time'=>'09:00','end_time'=>'18:00']],
        ]);
        $this->assertContains('14:00',$this->slots());
        $this->post($this->url(),$this->bookingData(['time'=>'14:00']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('appointments',1);
    }

    public function test_privacy_presentation_uses_business_url_without_blocking_when_notice_is_absent(): void
    {
        $data = $this->bookingData();
        $selection = array_intersect_key($data, array_flip(['branch_id','service_id','staff_member_id','date','time']));
        $this->get($this->url().'?'.http_build_query($selection))->assertOk()->assertSee('Tus datos')
            ->assertSee(route('legal.organization', [$this->organization->slug,'privacy']), false)
            ->assertSee('Consultarlo no registra una aceptación contractual.');
        $this->get(route('legal.organization', [$this->organization->slug,'privacy']))->assertNotFound();
        $this->assertDatabaseCount('appointments', 0);
        $this->assertDatabaseCount('legal_acceptances', 0);
    }

    public function test_slots_endpoint_updates_dates_excludes_busy_times_and_scopes_resources(): void
    {
        $selection = array_intersect_key($this->bookingData(), array_flip(['branch_id', 'service_id', 'staff_member_id', 'date']));
        $url = route('booking.slots', $this->organization->slug);
        $this->getJson($url.'?'.http_build_query($selection))->assertOk()->assertJsonPath('slots.0', '09:00')->assertHeader('Cache-Control', 'no-store, private');
        $this->makeAppointment();
        $response = $this->getJson($url.'?'.http_build_query($selection))->assertOk()->assertJsonPath('slots.0', '09:30');
        $this->assertNotContains('09:15', $response->json('slots'));
        $response->assertDontSee('privado@example.com')->assertDontSee('Cliente privado');
        $this->getJson($url.'?'.http_build_query(array_replace($selection, ['date' => '2026-10-06'])))->assertOk()->assertExactJson(['slots' => []]);
        $this->getJson($url.'?'.http_build_query(array_replace($selection, ['date' => '2026-12-05'])))->assertUnprocessable();
        $other = Organization::create(['name' => 'Otra', 'slug' => 'otra']);
        $this->getJson(route('booking.slots', $other->slug).'?'.http_build_query($selection))->assertUnprocessable();
        $page = $this->get($this->url().'?'.http_build_query($selection))->assertOk()->assertSee('Paso 2 de 5')->assertSee('Horario disponible')->assertSee('data-booking-slots', false);
        $page->assertDontSee('value="09:00"', false)->assertDontSee('value="09:15"', false);
        $this->get($this->url().'?'.http_build_query($selection + ['time' => '09:15']))->assertOk()->assertSee('Paso 2 de 5');
    }

    public function test_public_flow_has_five_steps_and_review(): void
    {
        $this->get($this->url())->assertOk()->assertSee('Elige tu servicio')->assertSee('Corte');
        $data = $this->bookingData();
        $selection = ['branch_id' => $data['branch_id'], 'service_id' => $data['service_id']];
        $this->get($this->url().'?'.http_build_query($selection))->assertOk()->assertSee('Fecha y hora')->assertSee('09:00');
        $selection['staff_member_id'] = $data['staff_member_id'];
        $this->get($this->url().'?'.http_build_query($selection))->assertOk()->assertSee('Fecha y hora');
        $selection['date'] = $data['date'];
        $this->get($this->url().'?'.http_build_query($selection))->assertOk()->assertSee('Fecha y hora')->assertSee('09:00');
        $selection['time'] = '09:00';
        $this->get($this->url().'?'.http_build_query($selection))->assertOk()->assertSee('Tus datos');
        $this->post(route('booking.review', $this->organization->slug), $data)->assertOk()->assertSee('Paso 5 de 5')->assertSee('Confirmar reserva')->assertSee('Cliente Prueba');
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_booking_derives_duration_end_status_and_source_from_server_and_confirmation_is_private(): void
    {
        $this->service->update(['duration_minutes' => 60]);
        $response = $this->post($this->url(), $this->bookingData(['duration_minutes' => 5, 'ends_at' => '2099-01-01', 'status' => 'confirmed', 'source' => 'whatsapp']));
        $appointment = Appointment::firstOrFail();
        $response->assertRedirect(route('booking.confirmation', [$this->organization->slug, $appointment->public_reference]));
        $this->assertSame(60, $appointment->duration_minutes);
        $this->assertSame('2026-10-05 16:00', $appointment->ends_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('pending', $appointment->status);
        $this->assertSame('web', $appointment->source);
        $this->assertSame(40, strlen($appointment->public_reference));
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Tu cita está registrada')->assertSee('09:00–10:00')
            ->assertDontSee('cliente@example.com')->assertDontSee('5512345678')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(route('booking.confirmation', [$this->organization->slug, 'guess']))->assertNotFound();
        $this->service->update(['duration_minutes' => 15]);
        $this->assertSame(60, $appointment->fresh()->duration_minutes);
    }

    public function test_two_attempts_and_overlapping_starts_create_only_one_appointment(): void
    {
        $this->post($this->url(), $this->bookingData())->assertRedirect();
        $this->post($this->url(), $this->bookingData())->assertSessionHasErrors('time');
        $this->post($this->url(), $this->bookingData(['time' => '09:15']))->assertSessionHasErrors('time');
        $this->assertDatabaseCount('appointments', 1);
        $this->post($this->url(), $this->bookingData(['time' => '09:30']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('appointments', 2);
    }

    public function test_review_does_not_hold_a_slot_and_post_revalidates(): void
    {
        $this->post(route('booking.review', $this->organization->slug), $this->bookingData())->assertOk();
        app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData());
        $response = $this->post($this->url(), $this->bookingData())->assertSessionHasErrors('time');
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Ese horario ya no está disponible');
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_unknown_and_inactive_organizations_are_not_public(): void
    {
        $this->get('/book/no-existe')->assertNotFound();
        $this->post('/book/no-existe', $this->bookingData())->assertNotFound();
        $this->organization->update(['is_active' => false]);
        $this->get($this->url())->assertNotFound();
    }

    public function test_post_rejects_inactive_service_staff_and_missing_assignment(): void
    {
        $this->service->update(['is_active' => false]);
        $this->post($this->url(), $this->bookingData())->assertSessionHasErrors('service_id');
        $this->service->update(['is_active' => true]);
        $this->staff->update(['is_active' => false]);
        $this->post($this->url(), $this->bookingData())->assertSessionHasErrors('service_id');
        $this->staff->update(['is_active' => true]);
        $this->staff->services()->detach();
        $this->post($this->url(), $this->bookingData())->assertSessionHasErrors('staff_member_id');
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_public_availability_exposes_no_other_customers_data_and_handles_empty_dates(): void
    {
        $this->makeAppointment();
        $selection = array_intersect_key($this->bookingData(), array_flip(['service_id', 'staff_member_id', 'branch_id', 'date']));
        $this->get($this->url().'?'.http_build_query($selection))->assertOk()->assertDontSee('Cliente privado')->assertDontSee('privado@example.com')->assertDontSee('5598765432');
        $selection['date'] = '2026-10-06';
        $this->get($this->url().'?'.http_build_query($selection))->assertOk()->assertSee('No hay horarios disponibles');
    }

    public function test_public_post_validates_contact_time_horizon_and_notice(): void
    {
        $this->post($this->url(), $this->bookingData(['customer_name' => '', 'customer_phone' => 'abc', 'customer_email' => 'invalid']))->assertSessionHasErrors(['customer_name', 'customer_phone', 'customer_email']);
        $this->post($this->url(), $this->bookingData(['time' => '08:45']))->assertSessionHasErrors('time');
        $this->post($this->url(), $this->bookingData(['time' => '09:01']))->assertSessionHasErrors('time');
        $this->post($this->url(), $this->bookingData(['date' => '2026-12-05']))->assertSessionHasErrors('date');
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_multiple_branches_require_explicit_selection_and_do_not_leak_other_branch_services(): void
    {
        $branch = $this->organization->branches()->create(['name' => 'Norte', 'slug' => 'norte']);
        $this->organization->services()->create(['branch_id' => $branch->id, 'name' => 'Servicio exclusivo Norte', 'duration_minutes' => 30]);
        $this->get($this->url())->assertOk()->assertSee('Selecciona una sucursal');
        $this->get($this->url().'?branch_id='.$this->branch->id)->assertOk()->assertSee('Corte')->assertDontSee('Servicio exclusivo Norte');
        $this->post($this->url(), $this->bookingData(['branch_id' => null]))->assertSessionHasErrors('branch_id');
    }

    public function test_expired_date_returns_to_date_selection_without_a_redirect_loop(): void
    {
        $selection = array_intersect_key($this->bookingData(['date' => '2026-10-04']), array_flip(['branch_id', 'service_id', 'staff_member_id', 'date']));
        $response = $this->get($this->url().'?'.http_build_query($selection))->assertSessionHasErrors('date');
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Fecha y hora');
    }

    public function test_contact_validation_returns_to_contact_step_with_previous_values(): void
    {
        $response = $this->post($this->url(), $this->bookingData(['customer_email' => 'bad-email']))->assertSessionHasErrors('customer_email');
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Tus datos')->assertSee('Cliente Prueba')->assertSee('bad-email');
        $this->assertStringNotContainsString('customer_', $response->headers->get('Location'));
    }
}
