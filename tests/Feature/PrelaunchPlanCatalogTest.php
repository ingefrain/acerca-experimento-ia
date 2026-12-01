<?php

namespace Tests\Feature;

use App\Models\CommercialSolution;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\BillingService;
use App\Services\CommercialCatalogInitializer;
use App\Services\CommercialTerms;
use App\Services\OnboardingProgressService;
use App\Services\PrelaunchPlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PrelaunchPlanCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(CommercialCatalogInitializer::class)->initialize();
        app(PrelaunchPlanCatalog::class)->create();
    }

    public function test_exact_offers_contracts_and_onboarding_are_frozen_and_isolated(): void
    {
        $expected = [
            'presencia' => [229, ['reviews' => [], 'smart-links' => [], 'microsite' => []]],
            'menu-esencial' => [129, ['menu' => ['branch_count' => 1, 'menu_views_monthly' => 1000]]],
            'menu-negocio' => [229, ['menu' => ['branch_count' => 1, 'menu_views_monthly' => 5000]]],
            'agenda' => [349, ['appointments' => ['staff_count' => 3]]],
            'conversion' => [449, ['menu' => ['branch_count' => 1, 'menu_views_monthly' => 5000], 'appointments' => ['staff_count' => 5], 'leads' => []]],
            'pro' => [649, ['reviews' => [], 'smart-links' => [], 'microsite' => [], 'menu' => ['branch_count' => 3, 'menu_views_monthly' => 20000], 'appointments' => ['staff_count' => 10], 'leads' => []]],
        ];
        $this->assertDatabaseCount('plans', 6);
        $this->assertDatabaseCount('plan_solutions', 15);
        $this->assertSame(30, config('mercadopago.trial_days'));
        $actor = User::factory()->superAdmin()->create();
        $this->actingAs($actor);
        $contracts = [];
        foreach ($expected as $slug => [$price, $limits]) {
            $plan = Plan::where('slug', $slug)->firstOrFail();
            $this->assertSame(number_format($price, 2, '.', ''), $plan->price);
            $org = Organization::create(['name' => $slug, 'slug' => $slug]);
            $contract = app(BillingService::class)->subscribe($org, ['plan_id' => $plan->id, 'status' => 'trial', 'starts_at' => '2026-01-31']);
            $this->assertSame($plan->price, $contract->amount);
            $this->assertSame('MXN', $contract->currency);
            $this->assertSame('monthly', $contract->billing_interval);
            $this->assertSame(2592000, $contract->trial_ends_at->getTimestamp() - $contract->starts_at->getTimestamp());
            $this->assertTrue($contract->renews_at->equalTo($contract->trial_ends_at));
            $this->assertSame('2026-03-02', $contract->trial_ends_at->setTimezone(config('acerca.timezone'))->toDateString());
            $this->assertNotNull($contract->commercial_terms_confirmed_at);
            $this->assertSame($actor->id, $contract->commercial_terms_confirmed_by);
            $this->assertSame(config('acerca.timezone'), $contract->usage_timezone);
            $this->assertCount(count($limits), $contract->solutions);
            foreach ($contract->solutions as $row) {
                $capability = $row->commercialSolution;
                $this->assertSame($contract->id, $row->subscription_id);
                $this->assertSame($capability->name, $row->solution_name_snapshot);
                $this->assertSame(1, $row->limits_schema_version);
                $this->assertEquals($limits[$capability->slug], (array) $row->limits);
            }
            $this->assertEqualsCanonicalizing(array_keys($limits), array_keys(app(OnboardingProgressService::class)->contractedSolutions($org->fresh())));
            $contracts[] = [$contract, $contract->toArray(), $contract->solutions->toArray(), $org, array_keys($limits)];
            $plan->update(['price' => '9999.00']);
            $menu = CommercialSolution::where('slug', 'menu')->firstOrFail();
            app(CommercialTerms::class)->savePlan($plan, ['solutions' => [$menu->id => ['included' => true, 'metrics' => ['branch_count' => ['mode' => 'value', 'value' => '99']]]]]);
        }
        config(['mercadopago.trial_days' => 45]);
        foreach ($contracts as [$contract, $before, $rows, $org, $slugs]) {
            $this->assertEquals($before, $contract->fresh()->load('solutions.commercialSolution')->toArray());
            $this->assertEquals($rows, $contract->fresh()->solutions->load('commercialSolution')->toArray());
            $this->assertEqualsCanonicalizing($slugs, array_keys(app(OnboardingProgressService::class)->contractedSolutions($org->fresh())));
        }
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_contract_failure_rolls_back_new_subscription_and_keeps_previous_current(): void
    {
        $org = Organization::create(['name' => 'Rollback', 'slug' => 'rollback']);
        $data = ['plan_id' => Plan::where('slug', 'pro')->value('id'), 'status' => 'trial', 'starts_at' => '2026-09-26'];
        $old = app(BillingService::class)->subscribe($org, $data);
        $event = 'eloquent.creating: App\\Models\\SubscriptionSolution';
        Event::listen($event, fn () => throw new \RuntimeException('Simulated snapshot failure'));
        try {
            app(BillingService::class)->subscribe($org, $data);
            $this->fail('Expected snapshot failure');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated snapshot failure', $error->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertTrue($old->fresh()->is_current);
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_solutions', 6);
    }

    public function test_existing_catalog_is_never_overwritten(): void
    {
        $before = Plan::all()->toArray();
        try {
            app(PrelaunchPlanCatalog::class)->create();
            $this->fail('Expected existing-catalog protection');
        } catch (\LogicException $error) {
            $this->assertSame($before, Plan::all()->toArray());
        }
    }
}
