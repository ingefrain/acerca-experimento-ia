<?php

namespace Tests\BillingPostgres;

use App\Models\{Organization, User, Plan, CommercialSolution, Charge, Subscription};
use App\Services\{PermanentDemo, CommercialCapabilities, SubscriptionStatusService, BillingService};
use Illuminate\Support\Facades\{Artisan, DB, Http};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PermanentDemoTest extends TestCase
{
    public function test_conversion_preserves_data_and_blocks_billing_without_expiry(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame('acerca_test', DB::selectOne('select current_database() as name')->name);
        $schema = 'billing_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.pgsql');
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path' => $schema]);
            DB::purge('pgsql');
            $this->assertSame($schema, DB::selectOne('select current_schema() as name')->name);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
            Http::preventStrayRequests();
            foreach (CommercialCapabilities::CATALOG as $slug => $data) {
                CommercialSolution::firstOrCreate(['slug' => $slug], $data + ['is_active' => true]);
            }
            $actor = User::factory()->superAdmin()->create();
            $client = User::factory()->create();
            $org = Organization::create(['name' => 'Demo existente', 'slug' => 'demo-existing', 'notes' => 'Conservar']);
            $org->users()->attach($client->id, ['role' => 'organization_admin', 'is_active' => true]);
            $plan = Plan::create(['name' => 'Anterior', 'slug' => 'old', 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
            $old = $org->subscriptions()->create(['plan_id' => $plan->id, 'is_free_trial' => true, 'is_current' => true,
                'status' => 'trial', 'starts_at' => now()->subDays(31), 'trial_ends_at' => now()->subDay(),
                'amount' => 0, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'billing_mode' => 'manual']);
            $charge = $org->charges()->create(['kind' => 'manual', 'amount' => 10, 'currency' => 'MXN', 'due_date' => now(), 'concept' => 'Histórico', 'status' => 'pending']);
            $service = app(PermanentDemo::class);
            foreach (['http://localhost', 'https://acerca.mx'] as $url) {
                config(['app.url' => $url, 'acerca.site_mode' => $url === 'https://acerca.mx' ? 'production' : 'demo']);
                $this->assertFalse($service->available());
                try { $service->convert($org, $actor); $this->fail('Wrong site accepted'); }
                catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
            }
            config(['app.url' => 'https://efra.biz', 'acerca.site_mode' => 'demo']);
            try { $service->convert($org, $client); $this->fail('Client accepted'); }
            catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
            $path = route('admin.subscriptions.permanent-demo', $org, false);
            $this->actingAs($client)->post('https://efra.biz'.$path)->assertForbidden();
            $this->actingAs($actor)->post('https://efra.biz'.$path)->assertRedirect()->assertSessionHasNoErrors();
            $service->convert($org, $actor);
            $org = $org->fresh();
            $demo = $org->currentSubscription;
            $this->assertTrue($org->is_permanent_demo);
            $this->assertSame('Conservar', $org->notes);
            $this->assertSame(1, $org->users()->count());
            $this->assertSame(2, $org->subscriptions()->count());
            $this->assertFalse($old->fresh()->is_current);
            $this->assertTrue($old->fresh()->is_free_trial);
            $this->assertSame('10.00', $charge->fresh()->amount);
            $this->assertNull($demo->renews_at);
            $this->assertNull($demo->ends_at);
            $this->assertNull($demo->trial_ends_at);
            $this->assertSame('0.00', $demo->amount);
            $this->assertSame(count(CommercialCapabilities::CATALOG), $demo->solutions()->count());
            $this->travel(10)->years();
            $this->assertSame('active', app(SubscriptionStatusService::class)->status($org));
            foreach (array_keys(CommercialCapabilities::CATALOG) as $slug) {
                $this->assertTrue(app(SubscriptionStatusService::class)->canUseSolution($org, $slug), $slug);
            }
            $this->travelBack();
            foreach ([
                fn () => app(BillingService::class)->charge($org, ['amount' => 10, 'due_date' => now(), 'concept' => 'No']),
                fn () => app(BillingService::class)->subscribe($org, ['plan_id' => $plan->id]),
                fn () => app(BillingService::class)->updateSubscription($demo, ['status' => 'expired']),
                fn () => $org->charges()->create(['amount' => 10]),
                fn () => app(\App\Services\ManualPaymentApplicationService::class)->registerAndApply($charge, [], $actor->id),
                fn () => app(\App\Services\FreeTrial::class)->select($org, $plan->id),
            ] as $action) {
                try { $action(); $this->fail('Demo billing mutation accepted'); }
                catch (ValidationException $e) { $this->assertArrayHasKey('demo', $e->errors()); }
            }
            $this->assertSame(1, $org->charges()->count());
            $this->assertSame(0, $org->payments()->count());
            $other = Organization::create(['name' => 'Proveedor', 'slug' => 'provider']);
            $other->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now(), 'amount' => 100,
                'currency' => 'MXN', 'billing_interval' => 'monthly', 'billing_mode' => 'automatic']);
            try { $service->convert($other, $actor); $this->fail('Provider history accepted'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('demo', $e->errors()); }
            $this->assertFalse($other->fresh()->is_permanent_demo);
        } finally {
            $this->travelBack();
            while (DB::transactionLevel() > 0) DB::rollBack();
            DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }
}
