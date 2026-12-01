<?php

namespace Tests\Feature;

use App\Services\ClientDashboardAgenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ClientOperationalDashboardTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_calendar_and_day_are_tenant_scoped_and_navigable(): void
    {
        $this->actingAs($this->client);
        $this->contractSolutions(['appointments']);
        $this->get('/admin/dashboard')->assertOk()->assertSee('Citas de hoy')->assertSee('AAA')->assertDontSee('BBB')->assertSee('Puesta en marcha')->assertSee('Ver qué falta')
            ->assertSee('data-public-qr-open',false)->assertSee(route('booking.show',$this->a->slug));
        $data=app(ClientDashboardAgenda::class)->forOrganization($this->a);
        $this->assertSame(1,$data['todayCount']);
        $this->assertFalse($data['setup']['ready']);
        $this->get('/admin/dashboard?month=2026-11&day=2026-11-02')->assertOk()->assertSee('No hay citas para este día.');
        $this->get('/admin/dashboard?month=2026-11&day=2026-10-01')->assertStatus(422);
        $this->get('/admin/dashboard?month=bad')->assertSessionHasErrors('month');
    }

    public function test_agenda_navigation_reuses_qr_modal_for_active_organization(): void
    {
        $this->actingAs($this->client);$this->contractSolutions(['appointments']);
        foreach (['/admin/appointments','/admin/appointments/calendar'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('data-public-qr-open',false)
                ->assertSee(route('booking.show',$this->a->slug))
                ->assertDontSee(route('booking.show',$this->b->slug));
            $this->get($path.'?organization_id='.$this->b->id)->assertForbidden();
        }
    }

    public function test_no_agenda_coverage_means_no_calendar_or_appointment_data(): void
    {
        $this->actingAs($this->client);
        $this->contractSolutions(['leads']);
        $this->get('/admin/dashboard')->assertOk()->assertDontSee('client-calendar-days',false)
            ->assertDontSee('Citas de hoy')->assertDontSee('Crear servicio')->assertDontSee('data-public-qr-open',false)->assertSee('Contactos por atender');
    }

    public function test_quick_actions_only_link_to_enabled_services_and_keep_agenda_sharing(): void
    {
        $this->actingAs($this->client);
        $this->contractSolutions(['appointments', 'loyalty']);
        $response = $this->get('/admin/dashboard')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $links = $xpath->query('//nav[@aria-label="Acciones rápidas"]/a');
        $this->assertSame(['Ver agenda', 'Fidelización'], array_map(fn ($link) => trim($link->textContent), iterator_to_array($links)));
        $quickActions = $document->saveHTML($xpath->query('//nav[@aria-label="Acciones rápidas"]')->item(0));
        $this->assertStringContainsString('Compartir agenda / QR', $quickActions);
        foreach (['admin.services.create', 'admin.staff.create', 'admin.appointments.setup', 'admin.my-business.show'] as $route) {
            $this->assertStringNotContainsString(route($route), $quickActions);
        }
    }

    public function test_renewal_without_pending_charge_and_trial_deadline_are_distinct(): void
    {
        $this->actingAs($this->client);$this->contractSolutions(['appointments']);
        $this->get('/admin/dashboard')->assertOk()->assertSee('Próxima renovación')->assertSee('Al corriente');
        $s=$this->a->currentSubscription()->first();
        $s->forceFill(['status'=>'trial','is_free_trial'=>true,'trial_ends_at'=>now()->addDays(8),'renews_at'=>now()->addDays(90)])->save();
        $response=$this->get('/admin/dashboard')->assertOk()->assertSee('Tu prueba termina');
        $financial=$response->viewData('financial');
        $this->assertNull($financial['next_due']);
        $this->assertNotNull($financial['contract_date']);
    }

    public function test_calendar_counts_each_state_without_counting_cancelled_today(): void
    {
        $this->actingAs($this->client);$this->contractSolutions(['appointments']);
        foreach (['confirmed','completed','cancelled','no_show'] as $state) {
            $copy=$this->ra['appointments']->replicate();$copy->status=$state;$copy->public_reference=null;$copy->save();
        }
        $data=app(ClientDashboardAgenda::class)->forOrganization($this->a);
        $this->assertSame(4,$data['todayCount']);
        $this->assertSame(5,array_sum($data['counts'][$data['today']->toDateString()]));
    }

    public function test_setup_readiness_uses_existing_engine_and_does_not_claim_free_slots(): void
    {
        $this->actingAs($this->client);$this->contractSolutions(['appointments']);
        \App\Models\WorkingHour::create(['organization_id'=>$this->a->id,'staff_member_id'=>$this->ra['staff']->id,
            'day_of_week'=>1,'start_time'=>'08:00','end_time'=>'08:05','is_active'=>true]);
        $this->assertFalse(app(ClientDashboardAgenda::class)->forOrganization($this->a)['setup']['ready']);
        \App\Models\WorkingHour::query()->where('organization_id',$this->a->id)->update(['end_time'=>'18:00']);
        $data=app(ClientDashboardAgenda::class)->forOrganization($this->a);
        $this->assertTrue($data['setup']['ready']);
        $this->get('/admin/dashboard')->assertOk()->assertDontSee('Disponibilidad comprobada');
    }

    public function test_cancelled_subscription_shows_coverage_without_promising_renewal(): void
    {
        $this->actingAs($this->client);$this->contractSolutions(['leads']);
        $this->a->currentSubscription()->first()->forceFill(['cancel_at_period_end'=>true,'paid_through'=>now()->addDays(5)])->save();
        $this->get('/admin/dashboard')->assertOk()->assertSee('Cobertura hasta')->assertSee('Cobertura pagada hasta');
    }
}
