<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\InternalAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\MercadoPagoFixtures;
use Tests\TestCase;

class BillingNotificationsTest extends TestCase
{
    use MercadoPagoFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 1)->setTime(12, 0));
        $this->billingFixture();
        config(['notifications.internal_enabled' => true]);
        Notification::fake();
    }

    public function test_rejected_payment_topics_produce_one_alert_and_no_payment(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->remotePayment['status'] = 'rejected';
        $this->invoice['payment']['status'] = 'rejected';
        $this->processBillingEvent()->getAttribute('status');
        $this->processBillingEvent($this->billingEvent('subscription_authorized_payment', 'invoice123'));
        Notification::assertSentToTimes($admin, InternalAlert::class, 1);
        Notification::assertSentTo($admin, InternalAlert::class, fn ($alert) => $alert->event === 'payment_failed');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_persistent_webhook_failure_alerts_after_three_attempts_and_deduplicates(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->remotePayment['live_mode'] = true;
        $event = $this->billingEvent();
        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $event->update(['available_at' => now()]);
            $this->processBillingEvent($event);
            if ($attempt < 3) {
                Notification::assertNothingSent();
            }
        }
        Notification::assertSentToTimes($admin, InternalAlert::class, 1);
        Notification::assertSentTo($admin, InternalAlert::class, fn ($alert) => $alert->event === 'webhook_failed');
        $this->assertSame('failed', $event->fresh()->status);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_approved_payment_alerts_once_even_when_provider_repeats_event(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->processBillingEvent();
        $this->processBillingEvent();
        Notification::assertSentToTimes($admin, InternalAlert::class, 1);
        Notification::assertSentTo($admin, InternalAlert::class, fn ($alert) => $alert->event === 'payment_received');
        $this->assertDatabaseCount('payments', 1);
    }
}
