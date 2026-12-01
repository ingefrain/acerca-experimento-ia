<?php

namespace Tests\Feature;

use App\Models\{Organization, OrganizationNote, Plan, User};
use App\Services\CommercialCatalogInitializer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{DB, Notification};
use Tests\TestCase;

class CommercialAcquisitionTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;
    protected User $super;
    protected User $seller;
    protected User $other;

    protected function prepareDatabase(): void
    {
        $this->assertIsolatedDatabase();
        $this->artisan('migrate', ['--force'=>true])->assertExitCode(0);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareDatabase();
        Notification::fake();
        $this->super = User::factory()->superAdmin()->create();
        $this->seller = User::factory()->create();
        $this->seller->forceFill(['internal_role'=>'commercial_executive'])->save();
        $this->other = User::factory()->create();
        $this->other->forceFill(['internal_role'=>'commercial_executive'])->save();
    }

    protected function createOrganization(array $extra = []): Organization
    {
        return Organization::create(['name'=>'Negocio ficticio','slug'=>'acquisition-test'] + $extra);
    }

    public function test_executive_creation_is_automatic_and_http_spoofing_is_rejected(): void
    {
        $this->actingAs($this->seller);
        $this->get(route('admin.organizations.create'))->assertOk()->assertSee('Captación atribuida a ti');
        $fields = ['name'=>'Alta del vendedor','is_active'=>1];
        foreach ([['acquired_by'=>$this->other->id],['acquired_by'=>null],['acquisition_type'=>'directa'],['organization'=>['acquired_by'=>$this->other->id]]] as $bad) {
            $this->postJson(route('admin.organizations.store'), $fields+$bad)->assertUnprocessable();
        }
        $this->assertSame(0, Organization::count());
        $this->postJson(route('admin.organizations.store'), $fields)->assertRedirect();
        $org = Organization::firstOrFail();
        $this->assertSame('vendedor', $org->acquisition_type);
        $this->assertSame($this->seller->id, $org->acquired_by);
        $this->assertSame($this->seller->id, $org->created_by);
        $this->assertSame(0, $org->users()->count());
        $this->get(route('admin.organizations.show', $org))->assertOk()->assertSee($this->seller->name)->assertDontSee('Corregir atribución');
        $this->get(route('admin.loyalty.index'))->assertForbidden();
    }

    public function test_superadmin_selects_direct_or_active_executive_and_creator_remains_distinct(): void
    {
        $this->actingAs($this->super);
        $this->get(route('admin.organizations.create'))->assertOk()->assertSee('Captación directa');
        $this->postJson(route('admin.organizations.store'), ['name'=>'Directa','is_active'=>1])->assertRedirect();
        $direct = Organization::where('name','Directa')->firstOrFail();
        $this->assertSame('directa', $direct->acquisition_type);
        $this->assertNull($direct->acquired_by);
        $this->postJson(route('admin.organizations.store'), ['name'=>'Captada','is_active'=>1,'acquired_by'=>$this->seller->id])->assertRedirect();
        $captured = Organization::where('name','Captada')->firstOrFail();
        $this->assertSame($this->super->id, $captured->created_by);
        $this->assertSame($this->seller->id, $captured->acquired_by);
        $this->postJson(route('admin.organizations.store'), ['name'=>'No permitido','is_active'=>1,'acquired_by'=>$this->super->id])->assertUnprocessable();
        $this->seller->forceFill(['is_active'=>false])->save();
        $this->postJson(route('admin.organizations.store'), ['name'=>'Desactivado','is_active'=>1,'acquired_by'=>$this->seller->id])->assertUnprocessable();
        $this->assertSame($this->seller->id, $captured->fresh()->acquired_by);
        $this->get(route('admin.organizations.show',$captured))->assertOk()->assertSee('Cuenta desactivada');
    }

    public function test_guided_creation_uses_same_attribution_without_membership_for_seller(): void
    {
        app(CommercialCatalogInitializer::class)->initialize();
        app(CommercialCatalogInitializer::class)->initializeOffers(false,true);
        $fields = [
            'organization'=>['name'=>'Alta guiada ficticia','is_active'=>1], 'branch'=>['enabled'=>0],
            'trial_offer_plan_id' => Plan::where('slug', 'agenda')->value('id'),
            'user'=>['name'=>'Cliente ficticio','email'=>'acquisition@example.test','is_active'=>1],
            'subscription'=>['plan_id'=>Plan::where('is_active',true)->value('id'),'status'=>'active','starts_at'=>now(config('acerca.timezone'))->toDateString()],
            'charge'=>['enabled'=>0], 'acquired_by'=>$this->seller->id,
        ];
        $this->actingAs($this->super)->get(route('admin.clients.create'))->assertOk()->assertSee('Captación directa');
        $this->postJson(route('admin.clients.store'), $fields)->assertRedirect();
        $org = Organization::where('name','Alta guiada ficticia')->firstOrFail();
        $this->assertSame($this->super->id,$org->created_by);
        $this->assertSame($this->seller->id,$org->acquired_by);
        $this->assertFalse($org->users()->whereKey($this->seller->id)->exists());
        $this->actingAs($this->seller)->get(route('admin.clients.create'))->assertOk()->assertSee('Captación atribuida a ti');
        $this->postJson(route('admin.clients.store'),$fields)->assertUnprocessable();
        unset($fields['acquired_by']);
        $fields['organization']['name']='Alta guiada del vendedor'; $fields['user']['email']='seller-acquisition@example.test';
        $this->postJson(route('admin.clients.store'),$fields)->assertRedirect();
        $this->assertSame($this->seller->id,Organization::where('name','Alta guiada del vendedor')->value('acquired_by'));
    }

    public function test_general_edits_preserve_creator_and_acquisition(): void
    {
        $org=$this->createOrganization();
        $org->forceFill(['created_by'=>$this->super->id,'acquired_by'=>$this->seller->id,'acquisition_type'=>'vendedor'])->save();
        $editor=User::factory()->superAdmin()->create();
        $this->actingAs($editor)->putJson(route('admin.organizations.update',$org),['name'=>'Nombre editado','is_active'=>1])->assertRedirect();
        $this->assertSame($this->super->id,$org->fresh()->created_by);
        $this->assertSame($this->seller->id,$org->fresh()->acquired_by);
        foreach ([['created_by'=>$editor->id],['acquired_by'=>$this->other->id],['acquisition_type'=>'directa']] as $bad) {
            $this->putJson(route('admin.organizations.update',$org),['name'=>'Nombre editado','is_active'=>1]+$bad)->assertUnprocessable();
        }
    }

    public function test_only_superadmin_can_correct_with_reason_and_persistent_history(): void
    {
        $org=$this->createOrganization();
        $this->assertNull($org->acquisition_type);
        $this->actingAs($this->seller)->patchJson(route('admin.organizations.acquisition',$org),['acquired_by'=>null,'reason'=>'Intento'])->assertForbidden();
        $this->actingAs($this->super)->patchJson(route('admin.organizations.acquisition',$org),['acquired_by'=>$this->seller->id])->assertUnprocessable();
        $this->patchJson(route('admin.organizations.acquisition',$org),['acquired_by'=>$this->seller->id,'reason'=>'Captación confirmada'])->assertRedirect();
        $note=$org->internalNotes()->firstOrFail();
        $this->assertSame($this->super->id,$note->user_id);
        foreach (['Sin clasificar',$this->seller->name,'Captación confirmada',$this->super->name,'Fecha UTC:'] as $text) $this->assertStringContainsString($text,$note->note);
        $this->patchJson(route('admin.organizations.acquisition',$org),['acquired_by'=>null,'reason'=>'Se confirmó venta directa'])->assertRedirect();
        $this->assertSame('directa',$org->fresh()->acquisition_type);
        $this->assertNull($org->fresh()->acquired_by);
        $this->assertSame(2,$org->internalNotes()->count());
        $this->assertStringContainsString($this->seller->name,$org->internalNotes()->latest('id')->first()->note);
    }

    public function test_correction_rolls_back_if_history_cannot_be_saved(): void
    {
        $org=$this->createOrganization();
        OrganizationNote::saving(fn () => throw new \RuntimeException('Test note failure'));
        try {
            app(\App\Services\CommercialAcquisition::class)->correct($org,$this->super,['acquired_by'=>$this->seller->id,'reason'=>'Prueba de atomicidad']);
            $this->fail('Expected note failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Test note failure',$e->getMessage());
        }
        $this->assertNull($org->fresh()->acquisition_type);
        $this->assertNull($org->fresh()->acquired_by);
        $this->assertSame(0,$org->internalNotes()->count());
    }

    public function test_database_rejects_inconsistent_attribution_and_deleting_a_referenced_seller(): void
    {
        $org=$this->createOrganization();
        foreach ([['acquired_by'=>$this->seller->id,'acquisition_type'=>null],['acquired_by'=>null,'acquisition_type'=>'vendedor'],['acquired_by'=>$this->seller->id,'acquisition_type'=>'directa'],['acquired_by'=>null,'acquisition_type'=>'otra'],['acquired_by'=>999999,'acquisition_type'=>'vendedor']] as $bad) {
            $this->assertDatabaseRejects(fn () => DB::table('organizations')->where('id',$org->id)->update($bad));
        }
        $org->forceFill(['acquired_by'=>$this->seller->id,'acquisition_type'=>'vendedor'])->save();
        $this->assertDatabaseRejects(fn () => $this->seller->delete());
        $this->assertSame($this->seller->id,$org->fresh()->acquired_by);
    }

    protected function assertDatabaseRejects(callable $operation): void
    {
        try {
            DB::transaction($operation);
            $this->fail('Expected database integrity rejection');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
    }

    public function test_filter_includes_disabled_captors_and_does_not_grant_organization_access(): void
    {
        $org=$this->createOrganization();$org->forceFill(['acquired_by'=>$this->seller->id,'acquisition_type'=>'vendedor'])->save();
        Organization::create(['name'=>'Otro negocio ficticio','slug'=>'other-acquisition']);
        $this->actingAs($this->other)->get(route('admin.clients.index',['acquired_by'=>$this->seller->id]))->assertOk()->assertSee('Negocio ficticio')->assertDontSee('Otro negocio ficticio');
        $this->seller->forceFill(['is_active'=>false])->save();
        $this->get(route('admin.clients.index',['acquired_by'=>$this->seller->id]))->assertOk()->assertSee('Desactivado');
        $client=User::factory()->create();$this->actingAs($client)->get(route('admin.clients.index'))->assertForbidden();
        $this->patchJson(route('admin.organizations.acquisition',$org),['acquired_by'=>null,'reason'=>'Intento cliente'])->assertForbidden();
    }
}
