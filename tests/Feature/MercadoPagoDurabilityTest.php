<?php

namespace Tests\Feature;

use App\Billing\BillingEventInbox;
use App\Models\BillingEvent;
use Tests\Concerns\RebuildsDisposableDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\MercadoPagoFixtures;
use Tests\TestCase;

class MercadoPagoDurabilityTest extends TestCase
{
    use RebuildsDisposableDatabase, MercadoPagoFixtures;

    public function test_signed_webhook_enqueues_real_durable_job_with_exact_csrf_exemption(): void
    {
        $this->billingFixture();
        // Exercise CSRF without changing the application's local site identity.
        $middleware = new class($this->app, $this->app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {
            protected function runningUnitTests() { return false; }
        };
        $this->app->instance(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $middleware);
        $hash = hash_hmac('sha256', 'id:12345;request-id:durability123;ts:100;', config('mercadopago.webhook_secret'));
        $this->withHeaders(['x-request-id' => 'durability123', 'x-signature' => 'ts=100,v1='.$hash])
            ->postJson('/webhooks/mercadopago?data.id=12345', ['type' => 'payment', 'data' => ['id' => 12345]])->assertOk();
        $this->assertDatabaseCount('billing_events', 1);
        $this->assertDatabaseHas('jobs', ['queue' => 'billing']);
        $this->assertSame('received', BillingEvent::firstOrFail()->status);
        Http::assertNothingSent();
        $this->post('/login', [])->assertStatus(419);
        $this->post('/webhooks/other', [])->assertNotFound();
        $this->app->instance('env', 'testing');
    }

    public function test_inbox_survives_queue_unavailability_and_retry_command_recovers_it(): void
    {
        $this->billingFixture();
        config(['mercadopago.queue_connection' => 'sync']);
        $event = $this->billingEvent();
        app(BillingEventInbox::class)->dispatch($event);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame('received', $event->fresh()->status);
        Http::assertNothingSent();
        config(['mercadopago.queue_connection' => 'billing_database']);
        $this->artisan('billing:retry-events')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertStringNotContainsString('TEST-fake', DB::table('jobs')->value('payload'));
    }
}
