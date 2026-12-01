<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Support\MercadoPagoFixtures;
use Tests\TestCase;

class LegalAutomaticCancellationTest extends TestCase
{
    use MercadoPagoFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 1)->setTime(12, 0));
        $this->billingFixture();
        $this->processBillingEvent();
        $user = User::factory()->create();
        $this->organization->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);
        $this->actingAs($user);
    }

    public function test_client_cancels_through_existing_gateway_preserving_paid_through(): void
    {
        $subscription = Subscription::firstOrFail();
        $paid = $subscription->paid_through;
        $this->post(route('admin.subscription-cancellation', $subscription), ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
        $this->assertTrue($paid->eq($subscription->fresh()->paid_through));
        $this->assertTrue($paid->eq($subscription->fresh()->ends_at));
        $this->assertSame('active', app(SubscriptionStatusService::class)->status($this->organization->fresh()));
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request['status'] === 'cancelled');
    }

    public function test_provider_failure_never_claims_cancellation_succeeded(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*/users/me' => Http::response(['id' => 1001, 'tags' => ['test_user']]), '*' => Http::response([], 503)]);
        $subscription = Subscription::firstOrFail();
        $this->post(route('admin.subscription-cancellation', $subscription), ['confirm' => 1])->assertSessionHasErrors('cancellation')->assertSessionMissing('success');
        $this->assertFalse($subscription->fresh()->cancel_at_period_end);
        $this->assertSame('active', app(SubscriptionStatusService::class)->status($this->organization->fresh()));
    }
}
