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

class LoyaltyStaffConfirmationTest extends \Tests\TestCase
{
    private Organization $org;

    private LoyaltyCustomer $customer;

    private User $user;

    private LoyaltySelfServicePortal $portal;

    private LegalDocument $notice;

    private LoyaltyBindings $bindings;

    private User $admin;

    private string $secret;


    public function test_staff_buttons_authorize_new_and_recovery_without_numbers(): void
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

            foreach ([false, true] as $recovery) {
                app(OrganizationContext::class)->clear();
                $b = $this->bindings->request($this->portal->code, bin2hex(random_bytes(32)), '127.0.0.1', (string) Str::uuid(),
                    'Solicitante', $recovery ? $this->customer->phone_normalized : '3312349999', $this->notice->noticeEvidence());
                $path = '/admin/loyalty/bindings/'.$b->id.'/resolve';
                $data = ['organization_id' => $this->org->id, 'decision' => 'authorized'];
                $this->actingAs($this->admin)->post($path, $data)->assertSessionHasErrors('confirmed');
                self::assertSame('pending', $b->fresh()->status);
                $data['confirmed'] = 1;
                if ($recovery) {
                    $this->post($path, $data)->assertSessionHasErrors('recovery');
                    self::assertSame('pending', $b->fresh()->status);
                    $data['recovery'] = 1;
                    $this->actingAs($this->user)->post($path, $data)->assertForbidden();
                }
                $this->actingAs($this->admin)->get('/admin/loyalty/bindings?organization_id='.$this->org->id)
                    ->assertOk()->assertSee('Confirmar')->assertSee('Rechazar')->assertDontSee('<details>', false)
                    ->assertDontSee('name="selection"', false);
                $this->post($path, $data)->assertRedirect();
                self::assertSame('authorized', $b->fresh()->status);
                self::assertSame($recovery ? 'recovery' : 'new', $b->fresh()->operation);
                $customer = $b->fresh()->loyalty_customer_id;
                $count = LoyaltyCustomer::count();
                $this->post($path, $data)->assertRedirect();
                self::assertSame($customer, $b->fresh()->loyalty_customer_id);
                self::assertSame($count, LoyaltyCustomer::count());
                self::assertSame(0, LoyaltyVisit::count());
                self::assertSame(0, LoyaltyReward::count());
            }

            foreach (['rejected', 'expired'] as $outcome) {
                app(OrganizationContext::class)->clear();
                $b = $this->bindings->request($this->portal->code, bin2hex(random_bytes(32)), '127.0.0.1', (string) Str::uuid(),
                    'Solicitante', '3312348888', $this->notice->noticeEvidence());
                if ($outcome === 'expired') Carbon::setTestNow(now()->addMinutes(11));
                $data = ['organization_id' => $this->org->id, 'decision' => $outcome === 'rejected' ? 'rejected' : 'authorized'];
                if ($outcome === 'expired') $data['confirmed'] = 1;
                $count = LoyaltyCustomer::count();
                $this->post('/admin/loyalty/bindings/'.$b->id.'/resolve', $data)->assertRedirect();
                self::assertSame($outcome, $b->fresh()->status);
                self::assertSame($count, LoyaltyCustomer::count());
            }
        } finally {
            Carbon::setTestNow();
            app(OrganizationContext::class)->clear();
            DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }
}
