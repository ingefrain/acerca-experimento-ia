<?php

namespace Tests\BillingPostgres;

use App\Models\CommercialSolution;
use App\Models\LegalDocument;
use App\Models\LoyaltyBinding;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltySelfServicePortal;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\CommercialCapabilities;
use App\Services\LoyaltyBindings;
use App\Tenancy\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LoyaltyAutomaticRewardsTest extends \Tests\TestCase
{
    private Organization $org;

    private LoyaltyCustomer $customer;

    private User $user;

    private LoyaltySelfServicePortal $portal;

    private LegalDocument $notice;

    private LoyaltyBindings $bindings;

    private User $admin;

    private string $secret;


    public function test_rewards_apply_atomically_preserve_pending_and_block_voids(): void
    {
        $this->assertSame('acerca_test', DB::selectOne('select current_database() as n')->n);
        $schema = 'loyalty_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.pgsql');
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path' => $schema]);
            DB::purge('pgsql');
            self::assertSame($schema, DB::selectOne('select current_schema() as n')->n);
            self::assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
        $this->org = Organization::create(['name' => 'Fixture', 'slug' => 'fixture']);
        $plan = Plan::create(['name' => 'Fixture', 'slug' => 'fixture', 'price' => 99, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $solution = CommercialSolution::create(['slug' => 'loyalty'] + CommercialCapabilities::CATALOG['loyalty']);
        $subscription = $this->org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active',
            'starts_at' => now()->subDay(), 'renews_at' => now()->addMonth(), 'amount' => 99, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $subscription->forceFill(['commercial_terms_confirmed_at' => now()])->save();
        $subscription->solutions()->create(['commercial_solution_id' => $solution->id,
            'solution_name_snapshot' => $solution->name, 'limits' => ['active_customers' => 500]]);
        $this->user = User::factory()->create();
        $this->org->users()->attach($this->user, ['role' => 'organization_editor', 'is_active' => true]);
        $this->customer = LoyaltyCustomer::create(['organization_id' => $this->org->id, 'name' => 'Ana', 'phone_normalized' => '3312345678']);
        $program = LoyaltyProgram::create(['organization_id' => $this->org->id, 'visits_required' => 2]);
        $program->milestones()->create(['organization_id' => $this->org->id, 'position' => 2, 'description' => 'Premio original']);
        $this->portal = LoyaltySelfServicePortal::create(['organization_id' => $this->org->id, 'is_enabled' => true]);
        $this->notice = LegalDocument::create(['organization_id' => $this->org->id,
            'scope_key' => 'organization:'.$this->org->id, 'type' => 'privacy_notice', 'title' => 'Aviso ficticio',
            'version' => 1, 'content' => 'Aviso de prueba sin datos reales.', 'effective_at' => now()->subDay(),
            'status' => 'published', 'published_at' => now(), 'responsible_name' => 'Responsable ficticio',
            'privacy_email' => 'privacy@example.test', 'delivery_mode' => 'internal', 'created_by' => $this->user->id]);
        $this->bindings = app(LoyaltyBindings::class);
        $this->admin = User::factory()->create();
        $this->org->users()->attach($this->admin, ['role' => 'organization_admin', 'is_active' => true]);
        $this->secret = bin2hex(random_bytes(32));


            $ops = app(\App\Services\LoyaltyOperations::class);
            $first = $ops->visit($this->org->id, $this->customer->id, $this->admin->id, (string) Str::uuid());
            self::assertNull($first->reward);
            $key = (string) Str::uuid();
            $second = $ops->visit($this->org->id, $this->customer->id, $this->admin->id, $key, $first->id);
            $reward = $second->reward;
            self::assertNotNull($reward->redeemed_at);
            self::assertTrue($reward->earned_at->equalTo($reward->redeemed_at));
            self::assertSame($this->admin->id, $reward->redeemed_by);
            self::assertSame($key, $reward->redemption_idempotency_key);
            self::assertSame($second->id, $ops->visit($this->org->id, $this->customer->id, $this->admin->id, $key)->id);
            self::assertSame(1, LoyaltyReward::count());
            try {
                $ops->void($this->org->id, $this->customer->id, $second->id, $this->admin->id, 'Error');
                self::fail('Applied reward must prevent voiding');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertArrayHasKey('visit', $e->errors());
            }
            self::assertNull($second->fresh()->voided_at);
            $page = app(\App\Services\LoyaltyCardPresentation::class)->page($this->customer, $program);
            self::assertTrue($page['celebration']['events'][0]['redeemed']);
            // Model a reward earned before automatic application was introduced.
            $reward->update(['redeemed_at' => null, 'redeemed_by' => null, 'redemption_idempotency_key' => null]);
            $third = $ops->visit($this->org->id, $this->customer->id, $this->admin->id, (string) Str::uuid(), $second->id);
            $fourth = $ops->visit($this->org->id, $this->customer->id, $this->admin->id, (string) Str::uuid(), $third->id);
            self::assertNull($reward->fresh()->redeemed_at);
            self::assertNotNull($fourth->reward->redeemed_at);
            self::assertSame(2, LoyaltyReward::count());
            $page = app(\App\Services\LoyaltyCardPresentation::class)->page($this->customer, $program);
            self::assertSame([false, true], array_column($page['celebration']['events'], 'redeemed'));
            $ops->redeem($this->org->id, $this->customer->id, $reward->id, $this->admin->id, (string) Str::uuid());
            self::assertNotNull($reward->fresh()->redeemed_at);
            // A reward insert failure must roll back the visit and card progress.
            $fifth = $ops->visit($this->org->id, $this->customer->id, $this->admin->id, (string) Str::uuid(), $fourth->id);
            $conflict = (string) Str::uuid();
            $reward->update(['redemption_idempotency_key' => $conflict]);
            try {
                $ops->visit($this->org->id, $this->customer->id, $this->admin->id, $conflict, $fifth->id);
                self::fail('Expected reward uniqueness conflict');
            } catch (\Illuminate\Database\QueryException $e) {
                self::assertSame('23505', (string) $e->getCode());
            }
            self::assertSame(5, LoyaltyVisit::count());
            self::assertSame(1, $fifth->card->fresh()->visits_count);
        } finally {
            Carbon::setTestNow();
            app(OrganizationContext::class)->clear();
            DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }
}
