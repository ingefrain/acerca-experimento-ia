<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\StaffMember;
use App\Services\AgendaConfigurationService;
use App\Services\AgendaStaffCapacity;
use App\Services\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class AgendaStaffCapacityTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->contractSolutions(['appointments']);
        $this->a->currentSubscription()->first()->solutions()->first()->update(['limits' => ['staff_count' => 3]]);
        $this->actingAs($this->client);
    }

    private function fields(array $extra = []): array
    {
        return $extra + ['organization_id' => $this->a->id, 'name' => 'Profesional ficticio', 'is_active' => 1, 'assigned_ids' => []];
    }

    public function test_approved_individual_offers_contract_and_enforce_one_three_and_ten_staff(): void
    {
        $catalog = app(\App\Services\CommercialCatalogInitializer::class);
        $catalog->initialize(); $catalog->initializeOffers();
        foreach (['agenda'=>1, 'agenda-negocio'=>3, 'agenda-superior'=>10] as $slug=>$capacity) {
            $org = \App\Models\Organization::create(['name'=>$slug,'slug'=>$slug]);
            $org->users()->attach($this->client,['role'=>'organization_admin','is_active'=>true]);
            $plan = \App\Models\Plan::where('slug',$slug)->firstOrFail();
            app(\App\Services\BillingService::class)->subscribe($org,['plan_id'=>$plan->id,'status'=>'active','starts_at'=>now(),'renews_at'=>now()->addMonth()]);
            for ($i=0;$i<$capacity;$i++) {
                app(AgendaConfigurationService::class)->saveResource(new StaffMember,['organization_id'=>$org->id,'name'=>'Profesional '.$i,'is_active'=>true,'assigned_ids'=>[]]);
            }
            $this->assertSame($capacity,app(AgendaStaffCapacity::class)->summary($org)['used']);
            try {
                app(AgendaConfigurationService::class)->saveResource(new StaffMember,['organization_id'=>$org->id,'name'=>'Exceso','is_active'=>true,'assigned_ids'=>[]]);
                $this->fail('No debe permitir exceder la capacidad contratada.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('is_active',$error->errors());
            }
        }
    }

    public function test_capacity_counts_active_staff_across_branches_and_blocks_only_new_activations(): void
    {
        $this->post(route('admin.staff.store'), $this->fields())->assertSessionHasNoErrors();
        $branch = $this->a->branches()->create(['name' => 'Otra sucursal', 'slug' => 'otra']);
        $this->post(route('admin.staff.store'), $this->fields(['branch_id' => $branch->id]))->assertSessionHasNoErrors();
        $this->post(route('admin.staff.store'), $this->fields())->assertSessionHasErrors('is_active');
        $this->put(route('admin.staff.update', $this->ra['staff']), $this->fields(['name' => 'Editado']))->assertSessionHasNoErrors();
        $this->post(route('admin.staff.store'), $this->fields(['is_active' => 0]))->assertSessionHasNoErrors();
        $this->assertSame(3, app(AgendaStaffCapacity::class)->summary($this->a)['used']);
    }

    public function test_reactivation_via_toggle_and_edit_requires_space(): void
    {
        $inactive = $this->a->staffMembers()->create(['name' => 'Inactivo', 'is_active' => false]);
        $this->post(route('admin.staff.toggle', $inactive), ['is_active' => 1])->assertSessionHasNoErrors();
        $this->a->staffMembers()->create(['name' => 'Último lugar']);
        $another = $this->a->staffMembers()->create(['name' => 'Otro inactivo', 'is_active' => false]);
        $this->post(route('admin.staff.toggle', $another), ['is_active' => 1])->assertSessionHasErrors('is_active');
        $this->put(route('admin.staff.update', $another), $this->fields())->assertSessionHasErrors('is_active');
        $this->post(route('admin.staff.toggle', $inactive), ['is_active' => 0])->assertSessionHasNoErrors();
        $this->put(route('admin.staff.update', $another), $this->fields())->assertSessionHasNoErrors();
    }

    public function test_missing_and_null_capacity_never_allow_new_active_staff_but_allow_editing(): void
    {
        foreach ([[], ['staff_count' => null]] as $limits) {
            $this->a->currentSubscription()->first()->solutions()->first()->update(['limits' => $limits]);
            $this->get(route('admin.staff.index'))->assertSee('Capacidad pendiente de regularización')
                ->assertSee('Tu contrato no tiene una capacidad de Agenda definida');
            $this->post(route('admin.staff.store'), $this->fields())->assertSessionHasErrors('is_active');
            $this->put(route('admin.staff.update', $this->ra['staff']), $this->fields())->assertSessionHasNoErrors();
        }
    }

    public function test_deactivation_requires_confirmation_cancels_future_only_and_is_idempotent(): void
    {
        $future = $this->ra['appointments'];
        $confirmed = $future->replicate();
        $confirmed->status = 'confirmed';
        $confirmed->save();
        $history = [];
        foreach (['completed', 'cancelled', 'pending'] as $status) {
            $row = $future->replicate();
            $row->status = $status;
            $row->starts_at = now()->subDays(2);
            $row->ends_at = now()->subDays(2)->addMinutes(30);
            $row->save();
            $history[$row->id] = $status;
        }
        $url = route('admin.staff.toggle', $this->ra['staff']);
        $this->post($url, ['is_active' => 0])->assertSessionHasErrors('is_active');
        $this->assertTrue($this->ra['staff']->fresh()->is_active);
        $this->assertSame('pending', $future->fresh()->status);
        $data = ['is_active' => 0, 'confirm_cancellations' => 1, 'expected_future_count' => 2];
        $this->post($url, $data)->assertSessionHasNoErrors();
        foreach ([$future, $confirmed] as $row) {
            $this->assertSame('cancelled', $row->fresh()->status);
            $this->assertSame($this->client->id, $row->fresh()->cancelled_by);
            $this->assertSame('Profesional ya no disponible', $row->fresh()->cancellation_reason);
            $this->assertSame('manual', $row->fresh()->cancellation_notice_status);
        }
        foreach ($history as $id => $status) $this->assertSame($status, Appointment::find($id)->status);
        $before = $future->fresh()->getAttributes();
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->assertFalse($this->ra['staff']->fresh()->is_active);
        $this->assertSame($before, $future->fresh()->getAttributes());
    }

    public function test_stale_confirmation_is_rejected_and_edit_cannot_bypass_confirmation(): void
    {
        $this->put(route('admin.staff.update', $this->ra['staff']), $this->fields(['is_active' => 0]))->assertSessionHasErrors('is_active');
        $this->post(route('admin.staff.toggle', $this->ra['staff']), ['is_active' => 0, 'confirm_cancellations' => 1, 'expected_future_count' => 0])->assertSessionHasErrors('is_active');
        $this->assertSame('pending', $this->ra['appointments']->fresh()->status);
        $this->put(route('admin.staff.update', $this->ra['staff']), $this->fields(['is_active' => 0, 'confirm_cancellations' => 1, 'expected_future_count' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $this->ra['appointments']->fresh()->status);
    }

    public function test_failure_rolls_back_staff_cancellation_and_dispatch(): void
    {
        $dispatcher = $this->mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('appointmentCancelled')->once()->andThrow(new \RuntimeException('test rollback'));
        try {
            app(AgendaConfigurationService::class)->toggle($this->ra['staff'], ['is_active' => 0, 'confirm_cancellations' => 1, 'expected_future_count' => 1]);
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('test rollback', $e->getMessage());
        }
        $this->assertTrue($this->ra['staff']->fresh()->is_active);
        $this->assertSame('pending', $this->ra['appointments']->fresh()->status);
        $this->assertNull($this->ra['appointments']->fresh()->cancelled_at);
    }

    public function test_invalid_email_is_marked_for_manual_follow_up(): void
    {
        $this->ra['appointments']->update(['customer_email' => 'not-an-email']);
        $this->post(route('admin.staff.toggle', $this->ra['staff']), ['is_active' => 0, 'confirm_cancellations' => 1, 'expected_future_count' => 1])->assertSessionHas('status', fn ($text) => str_contains($text, '1 citas requieren seguimiento manual'));
        $this->assertSame('manual', $this->ra['appointments']->fresh()->cancellation_notice_status);
    }

    public function test_permissions_and_other_organization_remain_enforced(): void
    {
        $this->post(route('admin.staff.toggle', $this->rb['staff']), ['is_active' => 0])->assertNotFound();
        $this->post(route('admin.staff.store'), $this->fields(['organization_id' => $this->b->id]))->assertForbidden();
        $this->role('organization_viewer');
        $this->post(route('admin.staff.toggle', $this->ra['staff']), ['is_active' => 0])->assertForbidden();
        $this->post(route('admin.staff.store'), $this->fields())->assertForbidden();
        $this->assertSame('pending', $this->rb['appointments']->fresh()->status);
    }

    public function test_no_future_appointments_deactivation_releases_space(): void
    {
        $this->ra['appointments']->update(['status' => 'completed']);
        $this->post(route('admin.staff.toggle', $this->ra['staff']), ['is_active' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, app(AgendaStaffCapacity::class)->summary($this->a)['used']);
        $this->assertSame('completed', $this->ra['appointments']->fresh()->status);
    }

    public function test_capacity_and_accessible_confirmation_render_in_list_and_configuration(): void
    {
        $response = $this->get(route('admin.staff.index'))->assertOk()->assertSee('1 de 3 profesionales')
            ->assertSee('staff-deactivation-dialog')->assertSee('data-future-count="1"', false);
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//dialog[@id="staff-deactivation-dialog"][@aria-labelledby]')->length);
        $this->get(route('admin.staff.edit', $this->ra['staff']))->assertOk()->assertSee('1 de 3 profesionales');
        $this->get(route('admin.appointments.setup'))->assertOk()->assertSee('1 de 3 profesionales');
        if ($path = getenv('AGENDA_VISUAL_OUTPUT')) {
            file_put_contents($path, str_replace('http://localhost/', 'http://localhost/acerca/site/public/', $response->getContent()));
        }
    }
}
