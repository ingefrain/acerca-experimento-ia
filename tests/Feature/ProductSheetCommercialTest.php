<?php
namespace Tests\Feature;
use App\Models\{CommercialSolution, Microsite, Plan, Organization, User, LegalDocument, Lead};
use App\Services\{CommercialCatalogInitializer, ProductSheetCapacity, BillingService, CommercialTerms, FreeTrial, SubscriptionStatusService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;
class ProductSheetCommercialTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;
    private function contract(int $capacity = 100): void
    {
        $this->contractSolutions(['product-sheets']);
        $this->a->currentSubscription()->first()->solutions()->sole()->update(['limits'=>['active_product_sheets'=>$capacity]]);
        $this->a->unsetRelation('currentSubscription');
        $this->actingAs($this->client);
    }
    private function fields(string $slug, array $extra=[]): array
    {
        return $extra + ['organization_id'=>$this->a->id,'slug'=>$slug,'title'=>'Obra ficticia','kind'=>'product','is_active'=>1];
    }
    private function fill(int $count): void
    {
        for ($i=0;$i<$count;$i++) Microsite::create(['organization_id'=>$this->a->id,'slug'=>'fixture-'.$i,'title'=>'Obra '.$i,'kind'=>'product','is_active'=>true]);
    }
    public function test_individual_offers_are_idempotent_and_preserve_existing_packages_and_contracts(): void
    {
        $catalog=app(CommercialCatalogInitializer::class);$catalog->initialize();
        $history=$this->a->currentSubscription()->first()->getAttributes();
        $offers=$catalog->initializeOffers();$ids=Plan::orderBy('id')->pluck('id')->all();
        $catalog->initializeOffers();$this->assertSame($ids,Plan::orderBy('id')->pluck('id')->all());
        foreach(['esencial'=>[100,99],'negocio'=>[500,199],'superior'=>[2000,349]] as $key=>[$capacity,$price]) {
            $plan=$offers['fichas-'.$key];$this->assertSame($price*100,\App\Services\Money::cents($plan->price));
            $this->assertSame($capacity,$plan->solutions()->sole()->limits->active_product_sheets);
            $this->assertSame('product-sheets',$plan->solutions()->sole()->commercialSolution->slug);
        }
        $this->assertSame($history,$this->a->currentSubscription()->first()->getAttributes());
        $this->assertArrayNotHasKey('product-sheets',CommercialCatalogInitializer::BASIC_SOLUTIONS);
        $this->assertDatabaseCount('charges',0);$this->assertDatabaseCount('payments',0);
        $this->actingAs(User::factory()->superAdmin()->create())->post(route('admin.subscriptions.store',$this->a),['plan_id'=>$offers['fichas-esencial']->id,'status'=>'active','starts_at'=>now()->toDateString()])->assertRedirect();
        $this->a->unsetRelation('currentSubscription');$this->assertSame(100,app(ProductSheetCapacity::class)->summary($this->a)['capacity']);
    }
    public function test_all_capacities_and_exact_boundary_republication_and_conversion(): void
    {
        foreach([100,500,2000] as $capacity){$this->contract($capacity);$this->assertSame($capacity,app(ProductSheetCapacity::class)->summary($this->a)['capacity']);}
        $this->contract();$this->fill(99);
        $this->post(route('admin.microsites.store'),$this->fields('last-slot'))->assertSessionHasNoErrors();
        $last=Microsite::where('slug','last-slot')->sole();
        $this->post(route('admin.microsites.store'),$this->fields('overflow'))->assertSessionHasErrors('is_active');
        $this->assertDatabaseMissing('microsites',['slug'=>'overflow']);
        $this->put(route('admin.microsites.update',$last),$this->fields('last-slot',['title'=>'Editada']))->assertSessionHasNoErrors();
        $this->put(route('admin.microsites.update',$last),$this->fields('last-slot',['is_active'=>0]))->assertSessionHasNoErrors();
        $this->post(route('admin.microsites.store'),$this->fields('replacement'))->assertSessionHasNoErrors();
        $this->put(route('admin.microsites.update',$last),$this->fields('last-slot'))->assertSessionHasErrors('is_active');
        $this->contractSolutions(['microsite','product-sheets']);
        $normal=$this->ra['microsites'];
        $this->put(route('admin.microsites.update',$normal),$this->fields($normal->slug))->assertSessionHasErrors('is_active');
        $this->assertNotSame('product',$normal->fresh()->kind);
        $this->assertSame(100,app(ProductSheetCapacity::class)->summary($this->a)['used']);
    }
    public function test_downgrade_through_existing_contract_flow_keeps_pages_leads_images_and_old_terms(): void
    {
        $catalog=app(CommercialCatalogInitializer::class);$catalog->initialize();$offers=$catalog->initializeOffers();
        $billing=app(BillingService::class);$old=$billing->subscribe($this->a,['plan_id'=>$offers['fichas-negocio']->id,'status'=>'active','starts_at'=>now()->toDateString()]);
        $snapshot=$old->solutions()->sole()->getAttributes();$this->fill(101);$lead=$this->ra['leads']->fresh()->getAttributes();
        $page=Microsite::where('slug','fixture-0')->first();$page->update(['photos'=>['microsites/'.$page->id.'/photos/historical.webp']]);
        $billing->subscribe($this->a,['plan_id'=>$offers['fichas-esencial']->id,'status'=>'active','starts_at'=>now()->toDateString()]);
        $this->a->unsetRelation('currentSubscription');$this->actingAs($this->client);
        $this->assertSame($snapshot,$old->solutions()->sole()->getAttributes());
        $this->assertSame($lead,$this->ra['leads']->fresh()->getAttributes());$this->assertCount(1,$page->fresh()->photos);
        $this->post(route('admin.microsites.store'),$this->fields('blocked-after-downgrade'))->assertSessionHasErrors('is_active');
        $this->assertSame(101,app(ProductSheetCapacity::class)->summary($this->a)['used']);
        $this->put(route('admin.microsites.update',$page),$this->fields($page->slug,['title'=>'Edición permitida']))->assertSessionHasNoErrors();
    }
    public function test_microsite_contract_and_legacy_metric_never_grant_product_entitlement(): void
    {
        $this->contractSolutions(['microsite']);$this->actingAs($this->client);
        $row=$this->a->currentSubscription()->first()->solutions()->sole();$row->update(['limits'=>['active_product_sheets'=>2000]]);
        $this->post(route('admin.microsites.store'),$this->fields('uncontracted'))->assertSessionHasErrors('is_active');
        $legacy=$this->ra['microsites'];$legacy->update(['kind'=>'product']);
        $this->get(route('microsites.public',$legacy->slug))->assertStatus(503);
        $this->put(route('admin.microsites.update',$legacy),$this->fields($legacy->slug,['is_active'=>0]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('microsites',['id'=>$legacy->id,'is_active'=>false]);
        $this->post(route('admin.microsites.store'),$this->fields('normal',['kind'=>'standard']))->assertSessionHasNoErrors();
        $this->get(route('microsites.public','normal'))->assertOk();
    }
    public function test_expiry_grace_suspension_undefined_capacity_and_tenant_isolation(): void
    {
        $this->contract();$sub=$this->a->currentSubscription()->first();
        $this->get(route('admin.leads.index'))->assertOk();
        $this->get(route('admin.microsites.show',$this->rb['microsites']))->assertNotFound();
        $this->post(route('admin.microsites.store'),$this->fields('foreign',['organization_id'=>$this->b->id]))->assertForbidden();
        $this->post(route('admin.microsites.store'),$this->fields('normal-denied',['kind'=>'standard']))->assertForbidden();
        foreach(['suspended','expired'] as $state){$sub->update(['status'=>$state]);$this->a->unsetRelation('currentSubscription');$this->assertFalse(app(SubscriptionStatusService::class)->canUseSolution($this->a,'product-sheets'));}
        $sub->update(['status'=>'active','renews_at'=>now()->subDay(),'paid_through'=>now()->subDay(),'grace_ends_at'=>now()->addDay()]);$this->a->unsetRelation('currentSubscription');
        $this->assertTrue(app(SubscriptionStatusService::class)->canUseSolution($this->a,'product-sheets'));
        $sub->solutions()->sole()->update(['limits'=>[]]);$this->a->unsetRelation('currentSubscription');
        $this->assertFalse(app(SubscriptionStatusService::class)->canUseSolution($this->a,'product-sheets'));
    }
    public function test_historical_trial_sheet_snapshots_do_not_change(): void
    {
        app(CommercialCatalogInitializer::class)->initialize();$trial=app(FreeTrial::class);
        $this->a->subscriptions()->delete();$old=\Tests\Fixtures\HistoricalTrialFixture::start($this->a);
        $old->solutions()->whereHas('commercialSolution',fn($q)=>$q->where('slug','product-sheets'))->delete();
        $snapshot=$old->solutions()->get()->toJson();$trial->initializeOffer();
        $this->assertSame($snapshot,$old->solutions()->get()->toJson());
        $this->a->unsetRelation('currentSubscription');$this->assertFalse(app(SubscriptionStatusService::class)->canUseSolution($this->a,'product-sheets'));
        $new=Organization::create(['name'=>'Nueva prueba','slug'=>'new-trial-sheets']);\Tests\Fixtures\HistoricalTrialFixture::start($new);
        $this->assertSame(100,app(ProductSheetCapacity::class)->summary($new)['capacity']);
    }
}
