<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ClientOperationsQuery;
use App\Services\SubscriptionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class SubscriptionCancellationTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_manual_cancellation_preserves_access_and_is_idempotent(): void
    {
        $this->actingAs($this->client);
        $subscription = $this->a->currentSubscription;
        $date = $subscription->renews_at;
        $this->post(route('admin.subscription-cancellation', $subscription), ['confirm' => 1])->assertSessionHasNoErrors();
        $subscription->refresh();
        $requested = $subscription->cancel_requested_at;
        $this->assertTrue($subscription->cancel_at_period_end);
        $this->assertTrue($date->equalTo($subscription->ends_at));
        $this->assertSame('active', app(SubscriptionStatusService::class)->status($this->a->fresh()));
        $this->travel(1)->hours();
        $this->post(route('admin.subscription-cancellation', $subscription), ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($requested->equalTo($subscription->fresh()->cancel_requested_at));
        $this->assertDatabaseCount('subscription_state_changes', 1);
        $event = \App\Models\SubscriptionStateChange::sole();
        $this->assertSame('cancellation_requested', $event->metadata['operation_type']);
        $this->assertTrue($event->metadata['after']['cancel_at_period_end']);
        $this->assertDatabaseCount('payments', 0);
        $this->travelTo($date);
        $this->assertSame('cancelled', app(SubscriptionStatusService::class)->status($this->a->fresh()));
        $this->assertSame('cancelled', app(ClientOperationsQuery::class)->commercial()->where('organizations.id', $this->a->id)->first()->effective_status);
    }

    public function test_cancellation_requires_confirmation_role_and_ownership(): void
    {
        $this->actingAs($this->client);
        $subscription = $this->a->currentSubscription;
        $this->post(route('admin.subscription-cancellation', $subscription))->assertSessionHasErrors('confirm');
        $this->post(route('admin.subscription-cancellation', $this->b->currentSubscription), ['confirm' => 1])->assertNotFound();
        $this->post(route('admin.subscription-cancellation', $subscription), ['confirm' => 1, 'paid_through' => '2099-01-01', 'status' => 'active'])->assertSessionHasErrors(['paid_through', 'status']);
        foreach (['organization_editor', 'organization_viewer'] as $role) {
            $this->role($role);
            $this->post(route('admin.subscription-cancellation', $subscription), ['confirm' => 1])->assertForbidden();
            $this->get('/admin/my-subscription')->assertOk()->assertDontSee('Confirmar cancelación al finalizar');
        }
        $this->assertFalse($subscription->fresh()->cancel_at_period_end);
    }

    public function test_undated_manual_contract_requires_an_effective_boundary(): void
    {
        $this->actingAs($this->client);
        $subscription = $this->a->currentSubscription;
        $subscription->update(['renews_at' => null]);
        $this->post(route('admin.subscription-cancellation', $subscription), ['confirm' => 1])->assertSessionHasErrors('cancellation');
        $this->assertFalse($subscription->fresh()->cancel_at_period_end);
    }

    public function test_cancellation_never_lifts_suspension(): void
    {
        $this->actingAs($this->client);
        $subscription = $this->a->currentSubscription;
        $subscription->update(['status' => 'suspended']);
        $this->post(route('admin.subscription-cancellation', $subscription), ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame('suspended', app(SubscriptionStatusService::class)->status($this->a->fresh()));
    }

    public function test_normal_creation_omits_terminal_date_and_rejects_injected_end(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = ['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => '2026-10-05', 'renews_at' => '2026-11-05'];
        $this->configurePlan();
        $this->post(route('admin.subscriptions.store', $this->a), $data)->assertSessionHasNoErrors();
        $this->assertNull($this->a->fresh()->currentSubscription->ends_at);
        $this->post(route('admin.subscriptions.store', $this->a), $data + ['ends_at' => '2026-12-01'])->assertSessionHasErrors('ends_at');
        $this->get('/admin/clients/create')->assertOk()->assertDontSee('subscription[ends_at]', false)->assertSee('Próxima renovación');
    }
}
