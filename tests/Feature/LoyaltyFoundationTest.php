<?php

namespace Tests\Feature;

use App\Models\CommercialSolution;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyMilestone;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\CommercialCapabilities;
use App\Tenancy\OrganizationContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LoyaltyFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function organization(string $slug): Organization
    {
        return Organization::create(['name' => $slug, 'slug' => $slug]);
    }

    private function customer(Organization $org, string $phone = '3312345678'): LoyaltyCustomer
    {
        return LoyaltyCustomer::create(['organization_id' => $org->id, 'name' => 'Cliente '.$org->name, 'phone_normalized' => $phone]);
    }

    private function records(Organization $org): array
    {
        $program = LoyaltyProgram::create(['organization_id' => $org->id, 'visits_required' => 5]);
        $customer = $this->customer($org);
        $milestone = $program->milestones()->create(['organization_id' => $org->id, 'position' => 1, 'description' => 'Café gratis']);
        $card = $customer->cards()->create(['organization_id' => $org->id, 'loyalty_program_id' => $program->id, 'cycle' => 1, 'visits_required' => 5]);
        $visit = $card->visits()->create(['organization_id' => $org->id, 'position' => 1, 'idempotency_key' => (string) Str::uuid(), 'visited_at' => now()]);
        $reward = $card->rewards()->create(['organization_id' => $org->id, 'loyalty_program_id' => $program->id,
            'loyalty_milestone_id' => $milestone->id, 'loyalty_visit_id' => $visit->id, 'position' => 1,
            'description_snapshot' => $milestone->description, 'earned_at' => now()]);

        return compact('program', 'customer', 'milestone', 'card', 'visit', 'reward');
    }

    private function context(Organization $org, User $user, string $role = 'organization_admin'): void
    {
        $context = app(OrganizationContext::class);
        $context->enabled = true;
        $context->user = $user;
        $context->organization = $org;
        $context->role = $role;
    }

    private function contract(Organization $org): void
    {
        $plan = Plan::firstOrCreate(['slug' => 'loyalty-test'], ['name' => 'Test', 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $subscription = $org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now()->subDay(),
            'renews_at' => now()->addMonth(), 'amount' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $solution = CommercialSolution::firstOrCreate(['slug' => 'loyalty'], CommercialCapabilities::CATALOG['loyalty']);
        $subscription->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => []]);
        $subscription->forceFill(['commercial_terms_confirmed_at' => now()])->save();
        $org->unsetRelation('currentSubscription');
    }

    public function test_phone_normalization_and_uniqueness_are_per_organization(): void
    {
        $a = $this->organization('a');
        $b = $this->organization('b');
        $first = $this->customer($a, '+52 33 1234 5678');
        $second = $this->customer($b);
        $this->assertSame('3312345678', $first->phone_normalized);
        $this->assertSame($first->phone_normalized, $second->phone_normalized);
        $this->assertNotSame($first->id, $second->id);
        $this->expectException(QueryException::class);
        $this->customer($a);
    }

    public function test_equivalent_phone_cannot_be_repeated_in_same_organization(): void
    {
        $a = $this->organization('a');
        $this->customer($a);
        $this->expectException(QueryException::class);
        $this->customer($a, '+52 33 1234 5678');
    }

    public function test_all_models_and_their_relations_are_isolated(): void
    {
        $a = $this->organization('a');
        $b = $this->organization('b');
        $own = $this->records($a);
        $foreign = $this->records($b);
        $this->context($a, User::factory()->create());
        foreach ($own as $key => $model) {
            $this->assertSame([$model->id], $model::query()->pluck('id')->all());
            $this->assertNull($model::find($foreign[$key]->id));
            $this->assertSame($a->id, $model->organization->id);
        }
        $this->assertSame($own['program']->id, $own['card']->program->id);
        $this->assertSame($own['customer']->id, $own['card']->customer->id);
        $this->assertSame($own['visit']->id, $own['reward']->visit->id);
        $this->assertSame($own['reward']->id, $own['visit']->reward->id);
        $this->assertCount(1, $own['customer']->cards);
        $this->assertSame(1, LoyaltyCustomer::where('phone_normalized', '3312345678')->count());
    }

    public function test_model_rejects_foreign_parent_even_without_tenant_context(): void
    {
        $a = $this->organization('a');
        $foreign = $this->records($this->organization('b'));
        $program = LoyaltyProgram::create(['organization_id' => $a->id, 'visits_required' => 5]);
        $this->expectException(ValidationException::class);
        LoyaltyCard::create(['organization_id' => $a->id, 'loyalty_program_id' => $program->id,
            'loyalty_customer_id' => $foreign['customer']->id, 'cycle' => 1, 'visits_required' => 5]);
    }

    public function test_tenant_trait_rejects_creation_in_foreign_organization(): void
    {
        $a = $this->organization('a');
        $b = $this->organization('b');
        $this->context($a, User::factory()->create());
        try {
            $this->customer($b);
            $this->fail('Cross-tenant creation was accepted.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
    }

    public static function duplicateRecords(): array
    {
        return [['program'], ['customer'], ['milestone'], ['card'], ['visit'], ['reward']];
    }

    #[DataProvider('duplicateRecords')]
    public function test_database_rejects_duplicates_without_model_events(string $key): void
    {
        $records = $this->records($this->organization('a'));
        $attributes = $records[$key]->getAttributes();
        unset($attributes['id']);
        $this->expectException(QueryException::class);
        DB::table($records[$key]->getTable())->insert($attributes);
    }

    public static function foreignRelations(): array
    {
        return [
            ['milestone', 'loyalty_program_id', 'program'],
            ['card', 'loyalty_program_id', 'program'],
            ['card', 'loyalty_customer_id', 'customer'],
            ['visit', 'loyalty_card_id', 'card'],
            ['reward', 'loyalty_card_id', 'card'],
            ['reward', 'loyalty_program_id', 'program'],
            ['reward', 'loyalty_milestone_id', 'milestone'],
            ['reward', 'loyalty_visit_id', 'visit'],
        ];
    }

    #[DataProvider('foreignRelations')]
    public function test_database_rejects_cross_tenant_links_without_model_events(string $key, string $column, string $parent): void
    {
        $a = $this->records($this->organization('a'));
        $b = $this->records($this->organization('b'));
        $this->expectException(QueryException::class);
        DB::table($a[$key]->getTable())->where('id', $a[$key]->id)->update([$column => $b[$parent]->id]);
    }

    public function test_cycles_and_reward_snapshot_remain_independent(): void
    {
        $records = $this->records($this->organization('a'));
        $records['milestone']->update(['description' => 'Otra recompensa']);
        $this->assertSame('Café gratis', $records['reward']->fresh()->description_snapshot);
        $this->assertNull($records['reward']->fresh()->redeemed_at);
        $records['card']->update(['visits_count' => 5, 'completed_at' => now()]);
        $second = $records['customer']->cards()->create(['organization_id' => $records['customer']->organization_id,
            'loyalty_program_id' => $records['program']->id, 'cycle' => 2, 'visits_required' => 5]);
        $this->assertSame(0, $second->visits_count);
        $this->assertCount(2, $records['customer']->cards()->get());
        $this->assertCount(1, $records['card']->visits()->get());
        $records['reward']->update(['redeemed_at' => now()->addMinute(), 'redemption_idempotency_key' => (string) Str::uuid()]);
        $this->assertNotNull($records['reward']->fresh()->redeemed_at);
        $this->assertSame(0, $second->fresh()->visits_count);
    }

    public function test_visit_operation_key_is_unique_across_cards_but_not_organizations(): void
    {
        $a = $this->records($this->organization('a'));
        $b = $this->records($this->organization('b'));
        $b['visit']->update(['idempotency_key' => $a['visit']->idempotency_key]);
        $second = $a['customer']->cards()->create(['organization_id' => $a['customer']->organization_id,
            'loyalty_program_id' => $a['program']->id, 'cycle' => 2, 'visits_required' => 5]);
        $this->expectException(QueryException::class);
        $second->visits()->create(['organization_id' => $second->organization_id, 'position' => 1,
            'idempotency_key' => $a['visit']->idempotency_key, 'visited_at' => now()]);
    }

    public function test_snapshot_cannot_be_overwritten(): void
    {
        $records = $this->records($this->organization('a'));
        $this->expectException(ValidationException::class);
        $records['reward']->update(['description_snapshot' => 'Reescrita']);
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->customer($this->organization('a'), 'invalid');
    }

    public function test_milestone_cannot_exceed_program_size(): void
    {
        $records = $this->records($this->organization('a'));
        $this->expectException(ValidationException::class);
        $records['milestone']->update(['position' => 6]);
    }

    public function test_panel_access_and_navigation_require_contracted_module(): void
    {
        $org = $this->organization('a');
        $user = User::factory()->create();
        $org->users()->attach($user, ['role' => 'organization_viewer', 'is_active' => true]);
        $this->actingAs($user)->get('/admin/loyalty')->assertForbidden();
        $this->contract($org);
        $this->get('/admin/loyalty')->assertOk()->assertSee('Fidelización');
        $this->get('/admin/dashboard')->assertOk()->assertSee(route('admin.loyalty.index'));
        $this->get('/admin/loyalty?organization_id=999')->assertForbidden();
        $org->currentSubscription()->firstOrFail()->update(['status' => 'suspended']);
        $this->get('/admin/loyalty')->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/loyalty')->assertOk();
    }

    public function test_existing_roles_control_writing_for_every_loyalty_model(): void
    {
        $org = $this->organization('a');
        $records = $this->records($org);
        $user = User::factory()->create();
        $this->contract($org);
        foreach (['organization_admin' => true, 'organization_editor' => true, 'organization_viewer' => false] as $role => $canWrite) {
            $this->context($org, $user, $role);
            foreach ($records as $model) {
                $this->assertTrue(Gate::forUser($user)->allows('view', $model));
                $this->assertSame($canWrite, Gate::forUser($user)->allows('create', $model::class));
                $this->assertSame($canWrite, Gate::forUser($user)->allows('update', $model));
            }
        }
        $org->currentSubscription()->firstOrFail()->update(['status' => 'expired']);
        $org->unsetRelation('currentSubscription');
        $this->context($org, $user);
        $this->assertFalse(Gate::forUser($user)->allows('create', LoyaltyProgram::class));
    }

    public function test_database_row_checks_reject_invalid_progress(): void
    {
        $records = $this->records($this->organization('a'));
        $this->expectException(QueryException::class);
        DB::table('loyalty_cards')->where('id', $records['card']->id)->update(['visits_count' => 6]);
    }

    public function test_database_prevents_deleting_history_parents(): void
    {
        $records = $this->records($this->organization('a'));
        $this->expectException(QueryException::class);
        DB::table('loyalty_visits')->where('id', $records['visit']->id)->delete();
    }

    public function test_database_rejects_noncanonical_phone_without_model_events(): void
    {
        $customer = $this->customer($this->organization('a'));
        $this->expectException(QueryException::class);
        DB::table('loyalty_customers')->where('id', $customer->id)->update(['phone_normalized' => 'abcdefghij']);
    }

    public function test_database_rejects_reward_from_another_card_in_same_organization(): void
    {
        $records = $this->records($this->organization('a'));
        $second = $records['customer']->cards()->create(['organization_id' => $records['customer']->organization_id,
            'loyalty_program_id' => $records['program']->id, 'cycle' => 2, 'visits_required' => 5]);
        $this->expectException(QueryException::class);
        DB::table('loyalty_rewards')->where('id', $records['reward']->id)->update(['loyalty_card_id' => $second->id]);
    }

    public function test_redemption_operation_cannot_be_reused_in_same_organization(): void
    {
        $records = $this->records($this->organization('a'));
        $key = (string) Str::uuid();
        $records['reward']->update(['redeemed_at' => now(), 'redemption_idempotency_key' => $key]);
        $second = $records['customer']->cards()->create(['organization_id' => $records['customer']->organization_id,
            'loyalty_program_id' => $records['program']->id, 'cycle' => 2, 'visits_required' => 5]);
        $visit = $second->visits()->create(['organization_id' => $second->organization_id, 'position' => 1,
            'idempotency_key' => (string) Str::uuid(), 'visited_at' => now()]);
        $attributes = $records['reward']->getAttributes();
        unset($attributes['id']);
        $attributes['loyalty_card_id'] = $second->id;
        $attributes['loyalty_visit_id'] = $visit->id;
        $this->expectException(QueryException::class);
        DB::table('loyalty_rewards')->insert($attributes);
    }

    public function test_persistence_can_be_rolled_back_atomically(): void
    {
        $org = $this->organization('a');
        try {
            DB::transaction(function () use ($org) {
                $this->records($org);
                throw new \RuntimeException('Abort loyalty operation');
            });
        } catch (\RuntimeException $error) {
            $this->assertSame('Abort loyalty operation', $error->getMessage());
        }
        foreach ([LoyaltyProgram::class, LoyaltyCustomer::class, LoyaltyMilestone::class, LoyaltyCard::class, LoyaltyVisit::class, LoyaltyReward::class] as $model) {
            $this->assertSame(0, $model::count());
        }
    }

    public function test_scheme_migration_backfills_existing_cards_without_losing_earned_text(): void
    {
        $records = $this->records($this->organization('scheme-a'));
        $records['milestone']->update(['description' => 'Descripción actual']);
        $migration = require database_path('migrations/2026_10_10_000005_snapshot_loyalty_schemes.php');
        $migration->down();
        $migration->up();
        $card = $records['card']->fresh();
        $this->assertSame(1, $card->scheme_version);
        $this->assertSame('Café gratis', $card->scheme_snapshot['milestones'][0]['description']);
        $this->assertSame($records['milestone']->id, $card->scheme_snapshot['milestones'][0]['id']);
        $this->assertSame('Café gratis', $records['reward']->fresh()->description_snapshot);
        $this->assertSame(1, LoyaltyVisit::count());
        $records['program']->update(['scheme_version' => 2]);
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_migration_can_be_reverted_and_reapplied(): void
    {
        // Roll back dependants before their referenced tables, with FK checks enabled.
        $files = glob(database_path('migrations/*loyalty*.php'));
        sort($files);
        foreach (array_reverse($files) as $file) { (require $file)->down(); }
        $this->assertFalse(Schema::hasTable('loyalty_programs'));
        foreach ($files as $file) { (require $file)->up(); }
        $this->assertTrue(Schema::hasTable('loyalty_rewards'));
        $this->records($this->organization('a'));
    }
}
