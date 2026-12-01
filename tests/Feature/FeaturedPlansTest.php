<?php
namespace Tests\Feature;

use App\Models\{Plan, CommercialSolution, Organization, User};
use App\Services\{FreeTrial, CommercialPlanPresentation};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Schema};
use Tests\TestCase;

class FeaturedPlansTest extends TestCase
{
    use RefreshDatabase;
    private Plan $loyalty;
    private Plan $sheets;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach (\App\Services\CommercialCapabilities::CATALOG as $slug=>$fields) CommercialSolution::create(['slug'=>$slug]+$fields);
        $this->admin=User::factory()->superAdmin()->create();
        $this->loyalty=$this->offer('Esencial','loyalty','Fidelización','active_customers',500);
        $this->sheets=$this->offer('Esencial','product-sheets','Fichas de producto','active_product_sheets',100);
    }
    private function offer(string $name,string $slug,string $service,string $metric,int $limit): Plan
    {
        $solution=CommercialSolution::firstOrCreate(['slug'=>$slug],['name'=>$service,'commercial_layer'=>'conversion']);
        $p=Plan::create(['name'=>$name,'slug'=>$slug.'-'.bin2hex(random_bytes(3)),'price'=>99,'currency'=>'MXN','billing_interval'=>'monthly','is_active'=>true]);
        $p->solutions()->create(['commercial_solution_id'=>$solution->id,'limits'=>[$metric=>$limit]]);
        return $p->fresh();
    }
    private function pin(Plan $p,bool $state): void
    {
        $this->actingAs($this->admin)->patch(route('admin.plans.featured',$p),['is_featured'=>$state])->assertRedirect()->assertSessionHasNoErrors();
    }
    private function noDebt(): void
    {
        foreach(['charges','payments','billing_operations'] as $table)$this->assertDatabaseCount($table,0);
        Http::assertNothingSent();
    }
    private function dom(string $html): \DOMXPath
    {
        $doc=new \DOMDocument; @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);return new \DOMXPath($doc);
    }
    public function test_p01_p02_order_is_featured_then_name_then_id(): void
    {
        $a=$this->offer('A','appointments','Agenda','staff_count',1);
        $this->assertSame([$a->id,$this->loyalty->id,$this->sheets->id],Plan::commercialOrder()->pluck('id')->all());
        $this->pin($this->sheets,true);
        $this->assertSame([$this->sheets->id,$a->id,$this->loyalty->id],Plan::commercialOrder()->pluck('id')->all());
        $this->pin($this->loyalty,true);
        for($i=0;$i<2;$i++)$this->assertSame([$this->loyalty->id,$this->sheets->id,$a->id],Plan::commercialOrder()->pluck('id')->all());
        $this->noDebt();
    }
    public function test_p03_requested_state_is_idempotent_and_unpin_restores_order(): void
    {
        $this->pin($this->sheets,true);$this->pin($this->sheets,true);$this->assertTrue($this->sheets->fresh()->is_featured);
        $this->pin($this->sheets,false);$this->pin($this->sheets,false);
        $this->assertFalse($this->sheets->fresh()->is_featured);
        $this->assertSame([$this->loyalty->id,$this->sheets->id],Plan::commercialOrder()->pluck('id')->all());
    }
    public function test_p04_inactive_and_internal_plans_do_not_become_trial_choices(): void
    {
        $this->pin($this->sheets,true);$this->sheets->update(['is_active'=>false]);
        $internal=app(FreeTrial::class)->initializeOffer();
        $this->actingAs($this->admin)->patch(route('admin.plans.featured',$internal),['is_featured'=>true])->assertStatus(422);
        $page=$this->get(route('admin.clients.create'))->assertOk();$x=$this->dom($page->getContent());
        $path='//select[@name="trial_offer_plan_id"]/option';
        $this->assertSame(0,$x->query($path.'[@value="'.$this->sheets->id.'"]')->length);
        $this->assertSame(0,$x->query($path.'[@value="'.$internal->id.'"]')->length);
        $this->assertSame(1,$x->query($path.'[@value="'.$this->loyalty->id.'"]')->length);
    }
    public function test_p05_only_internal_active_superadmin_can_pin(): void
    {
        $org=Organization::create(['name'=>'Ficticio','slug'=>'ficticio']);
        $member=User::factory()->create();$org->users()->attach($member,['role'=>'organization_admin','is_active'=>true]);
        foreach([$member,User::factory()->create(['internal_role'=>'commercial_executive'])] as $user) {
            $this->actingAs($user)->patch(route('admin.plans.featured',$this->loyalty),['is_featured'=>true])->assertForbidden();
            $this->assertFalse($this->loyalty->fresh()->is_featured);
        }
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser(User::factory()->superAdmin()->create(['is_active'=>false]))->allows('internal'));
        $this->pin($this->loyalty,true);$this->noDebt();
    }
    public function test_p06_labels_distinguish_equal_price_and_selection_keeps_real_id(): void
    {
        $labels=app(CommercialPlanPresentation::class);
        $this->assertStringContainsString('Fidelización',$labels->label($this->loyalty));
        $this->assertStringContainsString('500',$labels->label($this->loyalty));
        $this->assertStringContainsString('Fichas de producto',$labels->label($this->sheets));
        $this->assertStringContainsString('100',$labels->label($this->sheets));
        $org=Organization::create(['name'=>'Ficticio','slug'=>'ficticio']);
        $trial=app(FreeTrial::class)->start($org,$this->loyalty->id);
        $before=$trial->fresh()->getAttributes();$this->pin($this->sheets,true);
        $member=User::factory()->create();$org->users()->attach($member,['role'=>'organization_admin','is_active'=>true]);
        $this->actingAs($member)->post(route('admin.trial.select'),['plan_id'=>$this->loyalty->id])->assertRedirect()->assertSessionHasNoErrors();
        $selection=$org->subscriptions()->whereNotNull('trial_subscription_id')->sole();
        $this->assertSame($this->loyalty->id,$selection->plan_id);
        $this->pin($this->loyalty,true);
        $this->assertSame($selection->id,app(FreeTrial::class)->select($org,$this->loyalty->id)->id);
        $this->assertSame($before,$trial->fresh()->getAttributes());$this->noDebt();
    }
    public function test_p07_pin_does_not_change_commercial_terms_or_contract_snapshots(): void
    {
        $org=Organization::create(['name'=>'Ficticio','slug'=>'ficticio']);
        app(FreeTrial::class)->start($org,$this->loyalty->id);app(FreeTrial::class)->select($org,$this->sheets->id);
        $before=[];foreach(['subscriptions','subscription_solutions','plan_solutions'] as $table)$before[$table]=DB::table($table)->orderBy('id')->get()->toJson();
        $price=$this->loyalty->price;$this->pin($this->loyalty,true);
        foreach($before as $table=>$snapshot)$this->assertSame($snapshot,DB::table($table)->orderBy('id')->get()->toJson());
        $this->assertSame($price,$this->loyalty->fresh()->price);$this->noDebt();
    }
    public function test_p08_new_selection_blank_and_existing_or_old_selection_stays_by_id(): void
    {
        $this->pin($this->sheets,true);
        $page=$this->get(route('admin.clients.create'))->assertOk();$x=$this->dom($page->getContent());
        $this->assertSame('', $x->query('//select[@name="trial_offer_plan_id"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertSame('', $x->query('//select[@name="subscription[plan_id]"]/option[@selected]')->item(0)->getAttribute('value'));
        $page=$this->withSession(['_old_input'=>['trial_offer_plan_id'=>$this->loyalty->id]])->get(route('admin.clients.create'))->assertOk();
        $this->assertSame((string)$this->loyalty->id,$this->dom($page->getContent())->query('//select[@name="trial_offer_plan_id"]/option[@selected]')->item(0)->getAttribute('value'));
        $html=view('admin.commercial.plan-select',['selectorPlans'=>Plan::commercialOrder()->get(),'selectorName'=>'plan_id','selectorTitle'=>'Plan que desea contratar después','selectedPlanId'=>$this->loyalty->id])->render();
        $this->assertSame((string)$this->loyalty->id,$this->dom($html)->query('//option[@selected]')->item(0)->getAttribute('value'));
    }
    public function test_p09_additive_migration_preserves_existing_plans_and_defaults_false(): void
    {
        $migration=require database_path('migrations/2026_10_27_000002_add_is_featured_to_plans.php');
        $migration->down();$before=DB::table('plans')->orderBy('id')->get()->toJson();$migration->up();
        $this->assertSame(0,Plan::where('is_featured',true)->count());
        $rows=DB::table('plans')->orderBy('id')->get()->map(function($row){unset($row->is_featured);return $row;});
        $this->assertSame($before,$rows->toJson());
        $column=collect(\Illuminate\Support\Facades\Schema::getColumns('plans'))->firstWhere('name','is_featured');
        $this->assertFalse($column['nullable']);
        $this->assertContains(strtolower(trim((string) $column['default'], "'()")), ['0','false']);
    }
    public function test_p10_render_real_mobile_pages_with_readable_summaries(): void
    {
        $this->pin($this->loyalty,true);
        $pages=['onboarding'=>$this->get(route('admin.clients.create'))->assertOk(),'catalogue'=>$this->get(route('admin.plans.index'))->assertOk()];
        $pages['onboarding']->assertSee('Oferta que probará durante 30 días')->assertSee('Fidelización')->assertSee('Fichas de producto');
        $pages['catalogue']->assertSee('Desfijar')->assertSee('Fijado')->assertSee('Fidelización')->assertSee('Fichas de producto');
        foreach (['plans.css', 'plans.js', 'plan-selection.css', 'commercial.css'] as $asset) {
            $pages['catalogue']->assertSee('assets/admin/'.$asset.'?v='.filemtime(public_path('assets/admin/'.$asset)), false);
        }
        foreach (['plan-selection.css', 'plan-selection.js'] as $asset) {
            $pages['onboarding']->assertSee('assets/admin/'.$asset.'?v='.filemtime(public_path('assets/admin/'.$asset)), false);
        }
        $org=Organization::create(['name'=>'Negocio ficticio','slug'=>'preview']);
        app(FreeTrial::class)->start($org,$this->loyalty->id);
        $pages['assisted']=$this->get(route('admin.organizations.show',$org).'?section=subscription')->assertOk();
        $member=User::factory()->create();$org->users()->attach($member,['role'=>'organization_admin','is_active'=>true]);
        $pages['future']=$this->actingAs($member)->get(route('admin.subscription'))->assertOk();
        $pages['future']->assertSee('Plan que desea contratar después')->assertSee('No se generarán cargos ni checkout.')
            ->assertSee('Esencial · $99.00 MXN · Mensual · Fijado')->assertSee('Consumidores activos: 500');
        if($dir=getenv('FEATURED_PREVIEW_DIRECTORY'))foreach($pages as $name=>$response)file_put_contents($dir.'/'.$name.'.html',\Tests\Fixtures\VisualPageExporter::render($response->getContent(),[]));
    }
    public function test_all_plan_selectors_show_name_price_interval_featured_status_and_services_in_order(): void
    {
        $this->loyalty->forceFill(['name'=>'Básico','price'=>'399.00','is_featured'=>true])->save();
        foreach ([
            'reviews' => [], 'smart-links' => [], 'microsite' => [],
            'appointments' => ['staff_count'=>1], 'leads' => [],
        ] as $slug=>$limits) {
            $this->loyalty->solutions()->create([
                'commercial_solution_id'=>CommercialSolution::where('slug',$slug)->value('id'),
                'limits'=>$limits,
            ]);
        }

        $expected = 'Básico · $399.00 MXN · Mensual - Fijado · Reseñas NFC + Smart Links + Micrositio · Capacidad histórica de fichas (no habilita Fichas de producto): Sin definir + Agenda · Profesionales: 1 + Leads + Fidelización · Consumidores activos: 500';
        foreach (['trial_offer_plan_id', 'plan_id', 'subscription[plan_id]'] as $selectorName) {
            $html = view('admin.commercial.plan-select', [
                'selectorPlans'=>Plan::whereKey($this->loyalty->id)->get(),
                'selectorName'=>$selectorName, 'selectorTitle'=>'Plan', 'selectedPlanId'=>$this->loyalty->id,
                'errors'=>new \Illuminate\Support\ViewErrorBag(),
            ])->render();
            $dom = $this->dom($html);
            $option = $dom->query('//select[@name="'.$selectorName.'"]/option[@value="'.$this->loyalty->id.'"]')->item(0);
            $this->assertSame('Básico · $399.00 MXN', trim($option->textContent));
            $this->assertFalse($option->hasAttribute('hidden'));
            $this->assertSame('Básico · $399.00 MXN · Mensual · Fijado', trim($dom->query('//p[@data-plan-summary]')->item(0)->textContent));
            $featureNames = array_map(fn ($node) => trim($node->textContent), iterator_to_array($dom->query('//*[@data-plan-feature-list]/li/descendant::strong[1]')));
            $this->assertSame(['Reseñas NFC', 'Smart Links', 'Micrositio', 'Agenda', 'Leads', 'Fidelización'], $featureNames);
        }

        $unfeatured = $this->loyalty->fresh()->forceFill(['is_featured'=>false]);
        $this->assertSame(str_replace(' - Fijado ·', ' -', $expected), app(CommercialPlanPresentation::class)->label($unfeatured));
    }
    public function test_csrf_and_required_state_are_enforced(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.plans.featured',$this->loyalty),[])->assertSessionHasErrors('is_featured');
        $middleware = new class($this->app, $this->app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {
            protected function runningUnitTests() { return false; }
        };
        $this->app->instance(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $middleware);
        $this->patch(route('admin.plans.featured',$this->loyalty),['is_featured'=>true])->assertStatus(419);
        $this->assertFalse($this->loyalty->fresh()->is_featured);
    }
    public function test_package_summary_includes_each_real_component(): void
    {
        $this->loyalty->solutions()->create(['commercial_solution_id'=>$this->sheets->solutions()->sole()->commercial_solution_id,'limits'=>['active_product_sheets'=>100]]);
        $label=app(CommercialPlanPresentation::class)->label($this->loyalty->fresh());
        $this->assertStringContainsString('Fidelización',$label);$this->assertStringContainsString('Fichas de producto',$label);
        $this->assertStringContainsString('500',$label);$this->assertStringContainsString('100',$label);
    }
}
