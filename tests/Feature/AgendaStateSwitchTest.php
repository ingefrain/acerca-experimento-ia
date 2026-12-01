<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class AgendaStateSwitchTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->contractSolutions(['appointments']);
        $this->a->currentSubscription()->first()->solutions()->first()->update(['limits'=>['staff_count'=>1]]);
        $this->actingAs($this->client);
    }

    public function test_setup_has_accessible_saved_states_and_viewer_has_no_switch_actions(): void
    {
        foreach ([true, false] as $active) {
            $this->ra['services']->update(['is_active'=>$active]);
            $this->ra['staff']->update(['is_active'=>$active]);
            $this->get(route('admin.appointments.setup', ['staff_member_id'=>$this->ra['staff']->id]))->assertOk()
                ->assertSee('data-agenda-toggle', false)->assertSee('role="switch"', false)
                ->assertSee('aria-checked="'.($active ? 'true' : 'false').'"', false)
                ->assertSee(route('admin.services.toggle', $this->ra['services']))
                ->assertSee(route('admin.staff.toggle', $this->ra['staff']));
        }
        $this->role('organization_viewer');
        $this->get(route('admin.appointments.setup'))->assertOk()->assertDontSee('data-agenda-toggle', false);
        $this->postJson(route('admin.services.toggle', $this->ra['services']))->assertForbidden();
        $this->postJson(route('admin.staff.toggle', $this->ra['staff']), ['is_active'=>1])->assertForbidden();
    }

    public function test_resource_editors_are_labelled_dialogs_and_switches_precede_names(): void
    {
        $response=$this->get(route('admin.appointments.setup',['staff_member_id'=>$this->ra['staff']->id]))->assertOk();
        $dom=new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath=new \DOMXPath($dom);
        $this->assertSame(4,$xpath->query('//dialog[@data-resource-dialog][@aria-labelledby]')->length);
        $this->assertSame(2,$xpath->query('//div[contains(@class,"agenda-resource-heading")]/form[@data-agenda-toggle]/following-sibling::div/strong')->length);
        $this->assertSame(2,$xpath->query('//button[contains(@class,"agenda-edit-button")][@data-open-editor][@aria-haspopup="dialog"]')->length);
        $this->assertSame(1,$xpath->query('//dialog[@id="new-service"]//form[@data-agenda-edit]')->length);
        $this->assertSame(1,$xpath->query('//dialog[@id="new-staff"]//form[@data-agenda-edit]')->length);
        $this->assertSame(1,$xpath->query('//button[@data-open-editor="new-staff"][@aria-haspopup="dialog"]')->length);
        $this->assertSame(1,$xpath->query('//button[@data-open-editor="new-service"][@aria-haspopup="dialog"]')->length);
        $this->assertSame(0,$xpath->query('//dialog[@data-resource-dialog]//form//form')->length);
        $this->role('organization_viewer');
        $this->get(route('admin.appointments.setup'))->assertOk()->assertDontSee('data-resource-dialog',false)->assertDontSee('data-close-resource',false);
    }

    public function test_services_return_confirmed_json_and_keep_legacy_redirect(): void
    {
        foreach ([false,true] as $active) {
            $this->postJson(route('admin.services.toggle', $this->ra['services']))->assertOk()->assertJsonPath('is_active',$active);
            $this->assertSame($active,$this->ra['services']->fresh()->is_active);
        }
        $this->post(route('admin.services.toggle',$this->ra['services']))->assertRedirect();
        $this->postJson(route('admin.services.toggle',$this->rb['services']))->assertNotFound();
    }

    public function test_server_error_does_not_change_saved_service_state(): void
    {
        $this->mock(\App\Services\AgendaConfigurationService::class)->shouldReceive('toggle')->once()
            ->andThrow(new \RuntimeException('Fallo simulado de servidor'));
        $this->postJson(route('admin.services.toggle',$this->ra['services']))->assertStatus(500);
        $this->assertTrue($this->ra['services']->fresh()->is_active);
    }

    public function test_staff_capacity_confirmation_and_repeated_desired_state_are_preserved(): void
    {
        $staff=$this->ra['staff'];
        $url=route('admin.staff.toggle',$staff);
        $this->postJson($url,['is_active'=>0])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->assertTrue($staff->fresh()->is_active);
        $this->postJson($url,['is_active'=>0,'confirm_cancellations'=>1,'expected_future_count'=>1])->assertOk()->assertJsonPath('is_active',false);
        $this->a->staffMembers()->create(['name'=>'Ocupa la capacidad']);
        $this->postJson($url,['is_active'=>1])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->assertFalse($staff->fresh()->is_active);
        $this->a->staffMembers()->where('id','!=',$staff->id)->update(['is_active'=>false]);
        $this->postJson($url,['is_active'=>1])->assertOk()->assertJsonPath('is_active',true);
        $this->postJson($url,['is_active'=>1])->assertOk()->assertJsonPath('is_active',true);
        $this->assertSame(1,$this->a->staffMembers()->where('is_active',true)->count());
        $this->postJson(route('admin.staff.toggle',$this->rb['staff']),['is_active'=>0])->assertNotFound();
    }
}
