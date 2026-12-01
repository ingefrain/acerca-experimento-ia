<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Microsite;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\SmartLink;
use App\Models\Subscription;
use App\Models\User;
use App\Services\BillingService;
use App\Services\SubscriptionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAgenda;
use Tests\TestCase;

class PublicServiceAccessTest extends TestCase
{
    use CreatesAgenda { setUp as private setUpAgenda; }
    use RefreshDatabase;

    private Plan $plan;

    private Subscription $subscription;

    private Microsite $microsite;

    private Menu $menu;

    private SmartLink $smartLink;

    protected function setUp(): void
    {
        $this->setUpAgenda();
        $this->plan = Plan::create([
            'name' => 'Plan público', 'slug' => 'publico', 'price' => '100.00', 'currency' => 'MXN',
            'billing_interval' => 'monthly', 'is_active' => true,
        ]);
        $this->subscription = $this->organization->subscriptions()->create([
            'plan_id' => $this->plan->id, 'is_current' => true, 'status' => 'active',
            'starts_at' => now()->subMonth(), 'renews_at' => now()->addMonth(),
            'paid_through' => now()->addMonth(), 'grace_ends_at' => now()->addMonth()->addDays(5),
            'amount' => '100.00', 'currency' => 'MXN', 'billing_interval' => 'monthly', 'billing_mode' => 'manual',
        ]);
        // Public availability now also requires explicit contracted inclusions.
        foreach (['microsite', 'menu', 'smart-links', 'appointments', 'leads'] as $slug) {
            $solution = \App\Models\CommercialSolution::firstOrCreate(['slug' => $slug], \App\Services\CommercialCapabilities::CATALOG[$slug]);
            $this->plan->solutions()->create(['commercial_solution_id' => $solution->id, 'limits' => []]);
        }
        app(\App\Services\CommercialTerms::class)->apply($this->subscription, app(\App\Services\CommercialTerms::class)->freeze($this->plan), null);
        $this->microsite = Microsite::create([
            'organization_id' => $this->organization->id, 'slug' => 'negocio-publico',
            'title' => 'MARCADOR MICROSITIO PRIVADO', 'description' => 'Descripción pública', 'is_active' => true,
        ]);
        $this->menu = Menu::create([
            'organization_id' => $this->organization->id, 'slug' => 'menu-publico',
            'name' => 'MARCADOR MENÚ PRIVADO', 'currency' => 'MXN', 'is_active' => true,
        ]);
        $this->smartLink = SmartLink::create([
            'organization_id' => $this->organization->id, 'code' => 'PUBLIC1', 'name' => 'Enlace público',
            'destination_url' => 'https://example.com/destino-privado', 'is_active' => true,
        ]);
    }

    public function test_active_trial_and_past_due_keep_public_resources_available(): void
    {
        $category = $this->menu->categories()->create(['name' => 'Cafés', 'is_active' => true]);
        $category->items()->create(['name' => 'Café americano', 'price' => '35.00', 'is_active' => true]);

        foreach (['active', 'trial', 'past_due'] as $status) {
            $this->setEffectiveStatus($status);

            $this->get('/c/'.$this->microsite->slug)
                ->assertOk()->assertSee('MARCADOR MICROSITIO PRIVADO')->assertHeader('Cache-Control', 'no-store, private');
            $this->get('/m/'.$this->menu->slug)
                ->assertOk()->assertSee('MARCADOR MENÚ PRIVADO')->assertHeader('Cache-Control', 'no-store, private');
            $this->get('/t/'.$this->smartLink->code)
                ->assertRedirect('https://example.com/destino-privado')->assertHeader('Cache-Control', 'no-store, private');
        }

        $this->assertDatabaseCount('analytics_events', 3);
    }

    public function test_expired_suspended_and_ended_trial_use_neutral_temporary_response(): void
    {
        foreach (['expired', 'suspended', 'ended_trial'] as $status) {
            $this->setEffectiveStatus($status);

            foreach (['/c/'.$this->microsite->slug, '/m/'.$this->menu->slug, '/t/'.$this->smartLink->code] as $url) {
                $this->get($url)
                    ->assertStatus(503)
                    ->assertSee('Temporalmente no disponible')
                    ->assertDontSee('MARCADOR MICROSITIO PRIVADO')
                    ->assertDontSee('MARCADOR MENÚ PRIVADO')
                    ->assertDontSee('destino-privado')
                    ->assertHeader('Cache-Control', 'no-store, private')
                    ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            }
        }

        $this->assertDatabaseCount('analytics_events', 3);
        $this->assertSame(
            [['resolution' => 'temporarily_unavailable'], ['resolution' => 'temporarily_unavailable'], ['resolution' => 'temporarily_unavailable']],
            $this->smartLink->analyticsEvents()->orderBy('id')->pluck('metadata')->all(),
        );
    }

    public function test_missing_contract_preserves_legacy_public_behavior(): void
    {
        $this->subscription->solutions()->delete();
        $this->subscription->delete(); // Isolated fixture with no commercial history.

        $this->get('/c/'.$this->microsite->slug)->assertOk();
        $this->get('/m/'.$this->menu->slug)->assertOk();
        $this->get('/t/'.$this->smartLink->code)->assertRedirect('https://example.com/destino-privado');
        $this->get('/book/'.$this->organization->slug)->assertOk();
    }

    public function test_missing_current_contract_with_history_does_not_reenable_public_services(): void
    {
        $this->subscription->update(['is_current' => false]);
        $this->get('/c/'.$this->microsite->slug)->assertStatus(503);
        $this->get('/m/'.$this->menu->slug)->assertStatus(503);
        $this->get('/t/'.$this->smartLink->code)->assertStatus(503);
        $this->get('/book/'.$this->organization->slug)->assertStatus(503);
    }

    public function test_booking_accepts_past_due_and_rejects_expired_without_creating_an_appointment(): void
    {
        $this->setEffectiveStatus('past_due');
        $this->post('/book/'.$this->organization->slug, $this->bookingData())->assertRedirect();
        $this->assertDatabaseCount('appointments', 1);

        $this->setEffectiveStatus('expired');
        $this->post('/book/'.$this->organization->slug, $this->bookingData(['time' => '09:30']))
            ->assertStatus(503)->assertSee('Temporalmente no disponible');
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_manual_contract_payment_reactivates_all_public_services_without_mutating_resources(): void
    {
        $this->setEffectiveStatus('expired');
        $this->get('/c/'.$this->microsite->slug)->assertStatus(503);
        $this->get('/m/'.$this->menu->slug)->assertStatus(503);
        $this->get('/t/'.$this->smartLink->code)->assertStatus(503);
        $this->get('/book/'.$this->organization->slug)->assertStatus(503);

        $billing = app(BillingService::class);
        $charge = $billing->charge($this->organization, [
            'kind' => 'subscription', 'subscription_id' => $this->subscription->id,
            'amount' => '100.00', 'due_date' => '2026-10-05', 'concept' => 'Mensualidad contractual',
        ]);
        $billing->pay($charge, [
            'amount' => '100.00', 'paid_at' => '2026-10-05 08:00:00', 'payment_method' => 'transfer',
            'reference' => 'REACTIVACION', 'concept' => 'Pago de mensualidad', 'notes' => null,
            'idempotency_key' => '7ab0cf47-9667-4fd4-9a3a-9279aa37aa0c',
        ], User::factory()->superAdmin()->create()->id);

        $this->assertSame('active', app(SubscriptionStatusService::class)->status($this->organization->fresh()));
        $this->get('/c/'.$this->microsite->slug)->assertOk();
        $this->get('/m/'.$this->menu->slug)->assertOk();
        $this->get('/t/'.$this->smartLink->code)->assertRedirect('https://example.com/destino-privado');
        $this->post('/book/'.$this->organization->slug, $this->bookingData())->assertRedirect();

        $this->assertTrue($this->microsite->fresh()->is_active);
        $this->assertTrue($this->menu->fresh()->is_active);
        $this->assertTrue($this->smartLink->fresh()->is_active);
        $this->assertTrue($this->service->fresh()->is_active);
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_public_access_is_isolated_by_tenant(): void
    {
        $this->setEffectiveStatus('expired');
        $other = Organization::create(['name' => 'Otro negocio', 'slug' => 'otro-negocio']);
        $otherMicrosite = Microsite::create([
            'organization_id' => $other->id, 'slug' => 'otro-publico', 'title' => 'OTRO TENANT VISIBLE', 'is_active' => true,
        ]);

        $this->get('/c/'.$this->microsite->slug)->assertStatus(503)->assertDontSee('OTRO TENANT VISIBLE');
        $this->get('/c/'.$otherMicrosite->slug)->assertOk()->assertSee('OTRO TENANT VISIBLE');
    }

    public function test_lead_policy_tracks_tenant_status_while_global_acerca_contact_stays_available(): void
    {
        $policy = app(SubscriptionStatusService::class);
        $this->setEffectiveStatus('past_due');
        $this->assertTrue($policy->canAcceptLeads($this->organization->fresh()));
        $this->setEffectiveStatus('expired');
        $this->assertFalse($policy->canAcceptLeads($this->organization->fresh()));

        $this->post('/contact', [
            'name' => 'Prospecto global', 'phone' => '5512345678', 'email' => 'prospecto@example.com',
            'interested_service' => 'menu', 'message' => 'Quiero información', 'consent' => '1',
        ])->assertRedirect(route('landing').'#contacto');
        $this->assertDatabaseHas('leads', ['organization_id' => null, 'name' => 'Prospecto global', 'source' => 'website']);
    }

    public function test_inactive_smart_link_keeps_gone_semantics_and_does_not_record_analytics(): void
    {
        $this->setEffectiveStatus('expired');
        $this->smartLink->update(['is_active' => false]);

        $this->get('/t/'.$this->smartLink->code)->assertStatus(410);
        $this->assertDatabaseCount('analytics_events', 0);
    }

    private function setEffectiveStatus(string $status): void
    {
        $base = [
            'status' => 'active', 'starts_at' => now()->subMonth(), 'renews_at' => now()->addMonth(),
            'paid_through' => now()->addMonth(), 'trial_ends_at' => null,
            'grace_ends_at' => now()->addMonth()->addDays(5), 'ends_at' => null,
            'cancel_at_period_end' => false,
        ];
        $changes = match ($status) {
            'active' => [],
            'trial' => ['status' => 'trial', 'paid_through' => null, 'trial_ends_at' => now()->addDays(5), 'renews_at' => now()->addDays(5)],
            'past_due' => ['paid_through' => now()->subDay(), 'renews_at' => now()->subDay(), 'grace_ends_at' => now()->addDays(5)],
            'expired' => ['status' => 'expired', 'paid_through' => now()->subMonth(), 'renews_at' => now()->subMonth(), 'grace_ends_at' => now()->subDays(5)],
            'suspended' => ['status' => 'suspended'],
            'ended_trial' => ['status' => 'trial', 'paid_through' => null, 'trial_ends_at' => now()->subDay(), 'renews_at' => now()->subDay(), 'grace_ends_at' => null],
        };

        $this->subscription->update(array_merge($base, $changes));
        $this->organization->unsetRelation('currentSubscription');
    }
}
