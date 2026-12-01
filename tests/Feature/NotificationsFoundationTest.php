<?php

namespace Tests\Feature;

use App\Models\CommercialSolution;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\AccountActivationInvitation;
use App\Notifications\AppointmentCreated;
use App\Notifications\AppointmentCreatedForBusiness;
use App\Notifications\Channels\SafeMailChannel;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\InternalAlert;
use App\Services\AccountActivationService;
use App\Services\AppointmentBookingService;
use App\Services\BillingService;
use App\Services\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\CreatesAgenda;
use Tests\TestCase;

class NotificationsFoundationTest extends TestCase
{
    use CreatesAgenda, RefreshDatabase;

    public function test_new_appointment_notifies_business_separately_with_details_and_private_admin_link(): void
    {
        config(['notifications.email_enabled' => true]);
        $this->organization->update(['email' => 'negocio@example.com']);
        Notification::fake();
        $appointment = app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData());
        Notification::assertSentOnDemandTimes(AppointmentCreated::class, 1);
        Notification::assertSentOnDemandTimes(AppointmentCreatedForBusiness::class, 1);
        Notification::assertSentOnDemand(AppointmentCreatedForBusiness::class, function ($notification, $channels, $recipient) use ($appointment) {
            $this->assertSame('negocio@example.com', $recipient->routeNotificationFor('mail'));
            $this->assertSame('notifications', $notification->queue);
            $this->assertSame('database', $notification->connection);
            $this->assertTrue($notification->shouldSend($recipient, SafeMailChannel::class));
            $mail = $notification->toMail($recipient);
            $text = implode(' ', $mail->introLines);
            foreach (['Cliente Prueba', '5512345678', 'cliente@example.com', 'Corte', 'Diego', 'Centro', '05/10/2026 09:00', 'Pendiente'] as $detail) {
                $this->assertStringContainsString($detail, $text);
            }
            $this->assertSame(route('admin.appointments.show', $appointment), $mail->actionUrl);
            $this->assertStringNotContainsString($appointment->public_reference, $text);
            $this->get($mail->actionUrl)->assertRedirect(route('login'));

            return $channels === [SafeMailChannel::class];
        });
    }

    public function test_business_is_notified_even_without_customer_email_and_recipient_is_revalidated(): void
    {
        config(['notifications.email_enabled' => true]);
        $this->organization->update(['email' => 'negocio@example.com']);
        Notification::fake();
        $appointment = app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData(['customer_email' => null]));
        Notification::assertSentOnDemandTimes(AppointmentCreated::class, 0);
        Notification::assertSentOnDemandTimes(AppointmentCreatedForBusiness::class, 1);
        $notification = new AppointmentCreatedForBusiness($appointment->id, $this->organization->id);
        $recipient = (new AnonymousNotifiable)->route('mail', 'negocio@example.com');
        $this->assertTrue($notification->shouldSend($recipient, SafeMailChannel::class));
        $this->assertFalse($notification->shouldSend((new AnonymousNotifiable)->route('mail', 'otro@example.com'), SafeMailChannel::class));
        $this->assertFalse((new AppointmentCreatedForBusiness($appointment->id, $this->organization->id + 1))->shouldSend($recipient, SafeMailChannel::class));
        $this->organization->update(['email' => 'nuevo@example.com']);
        $this->assertFalse($notification->shouldSend($recipient, SafeMailChannel::class));
        $this->organization->update(['email' => 'negocio@example.com']);
        $appointment->update(['status' => 'cancelled']);
        $this->assertFalse($notification->shouldSend($recipient, SafeMailChannel::class));
    }

    public function test_appointment_emails_include_business_service_professional_date_without_technical_reference(): void
    {
        config(['notifications.email_enabled' => true]);
        Notification::fake();
        $appointment = app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData());
        Notification::assertSentOnDemand(AppointmentCreated::class, function ($notification, $channels, $recipient) use ($appointment) {
            $this->assertSame('cliente@example.com', $recipient->routeNotificationFor('mail'));
            $mail = $notification->toMail($recipient);
            $text = implode(' ', $mail->introLines);
            foreach (['Barbería Prueba', 'Corte', 'Diego', '05/10/2026 09:00'] as $detail) {
                $this->assertStringContainsString($detail, $text);
            }
            $this->assertStringNotContainsString($appointment->customer_phone, $text);

            return $channels === [SafeMailChannel::class];
        });
    }

    public function test_appointment_without_email_does_not_notify_and_telegram_failure_cannot_affect_booking(): void
    {
        config(['notifications.email_enabled' => true, 'notifications.telegram.enabled' => true]);
        Notification::fake();
        Http::fake(fn () => throw new RuntimeException('telegram unavailable'));
        $appointment = app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData(['customer_email' => null]));
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_rollback_never_sends_an_appointment_confirmation(): void
    {
        config(['notifications.email_enabled' => true]);
        $this->organization->update(['email' => 'negocio@example.com']);
        Notification::fake();
        try {
            DB::transaction(function () {
                app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData());
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }
        Notification::assertNothingSent();
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_activation_email_and_regeneration_preserve_manual_link_and_password(): void
    {
        config(['notifications.email_enabled' => true]);
        Notification::fake();
        $issuer = User::factory()->superAdmin()->create();
        [$user, $url] = app(AccountActivationService::class)->createMember($this->organization, ['name' => 'Ana', 'email' => 'ana@example.test'], 'organization_editor', $issuer->id);
        $hash = $user->password;
        $next = app(AccountActivationService::class)->issue($this->organization, $user, $issuer->id);
        Notification::assertSentOnDemandTimes(AccountActivationInvitation::class, 2);
        $this->assertNotSame($url, $next);
        $this->assertSame($hash, $user->fresh()->password);
        $recipient = (new AnonymousNotifiable)->route('mail', $user->email);
        $this->assertFalse((new AccountActivationInvitation($url, 'Negocio'))->shouldSend($recipient, SafeMailChannel::class));
        $this->assertTrue((new AccountActivationInvitation($next, 'Negocio'))->shouldSend($recipient, SafeMailChannel::class));
    }

    public function test_disabled_email_or_log_mailer_retains_manual_activation_without_logging_token(): void
    {
        config(['notifications.email_enabled' => true, 'mail.default' => 'log']);
        Notification::fake();
        Log::spy();
        $issuer = User::factory()->superAdmin()->create();
        [, $url] = app(AccountActivationService::class)->createMember($this->organization, ['name' => 'Ana', 'email' => 'ana@example.test'], 'organization_editor', $issuer->id);
        $this->assertNotNull(app(AccountActivationService::class)->inspect(basename($url)));
        Notification::assertNothingSent();
        Log::shouldNotHaveReceived('debug');
    }

    public function test_lead_persists_when_queue_dispatch_fails(): void
    {
        config(['notifications.telegram.enabled' => true]);
        Queue::shouldReceive('connection')->andThrow(new RuntimeException('secret-token-do-not-log'));
        Log::spy();
        $this->post('/contact', ['name' => 'Ana', 'phone' => '3531732687', 'consent' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('leads', 1);
        Log::shouldHaveReceived('warning')->with('notifications.dispatch', ['result' => 'dispatch_failed']);
    }

    public function test_lead_persists_and_uncertain_telegram_is_sanitized_without_blind_retry(): void
    {
        config(['notifications.telegram.enabled' => true, 'notifications.telegram.bot_token' => 'fake-secret', 'notifications.telegram.chat_id' => '123']);
        Queue::fake();
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;
            throw new RuntimeException('https://api.telegram.org/botfake-secret private payload');
        });
        Log::spy();
        $this->post('/contact', ['name' => 'Ana', 'phone' => '3531732687', 'consent' => 1])->assertSessionHasNoErrors();
        Queue::assertPushed(SendQueuedNotifications::class, function ($job) {
            $job->handle(app(ChannelManager::class));
            $job->handle(app(ChannelManager::class));

            return $job->queue === 'notifications' && $job->connection === 'database';
        });
        $this->assertDatabaseCount('leads', 1);
        $this->assertSame(1, $attempts);
        Log::shouldHaveReceived('warning')->once()->with('notifications.delivery', ['channel' => 'telegram', 'result' => 'uncertain', 'code' => 'acceptance_unknown']);
    }

    public function test_telegram_disabled_never_makes_requests(): void
    {
        Http::fake();
        app(TelegramChannel::class)->send(new AnonymousNotifiable, new InternalAlert('lead_created', 1));
        Http::assertNothingSent();
    }

    public function test_telegram_uses_fixed_endpoint_plain_minimal_message_and_no_customer_data(): void
    {
        config(['notifications.telegram.enabled' => true, 'notifications.telegram.bot_token' => '123:FAKE', 'notifications.telegram.chat_id' => '-456']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 17, 'chat' => ['id' => -456]]])]);
        app(TelegramChannel::class)->send(new AnonymousNotifiable, new InternalAlert('lead_created', 4, 2));
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'https://api.telegram.org/bot123:FAKE/sendMessage'
            && $request['chat_id'] === '-456' && $request['text'] === "ACERCA · Hay una alerta interna pendiente.\nConsulta el panel administrativo."
            && ! isset($request['parse_mode']));
    }

    public function test_internal_notifications_go_only_to_active_superadmins_and_are_deduplicated(): void
    {
        config(['notifications.internal_enabled' => true]);
        Queue::fake();
        $admin = User::factory()->superAdmin()->create();
        $client = User::factory()->create();
        $inactive = User::factory()->superAdmin()->create(['is_active' => false]);
        $lead = Lead::create(['name' => 'Persona privada', 'phone' => '3531732687']);
        app(NotificationDispatcher::class)->internal('lead_created', $lead->id);
        Queue::assertPushed(SendQueuedNotifications::class, 1);
        Queue::assertPushed(SendQueuedNotifications::class, function ($job) {
            $job->handle(app(ChannelManager::class));

            return true;
        });
        $this->assertSame(1, $admin->notifications()->count());
        $this->assertSame(0, $client->notifications()->count());
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertStringNotContainsString('Persona privada', json_encode($admin->notifications()->first()->data));
    }

    public function test_payment_retries_do_not_send_duplicate_internal_alerts(): void
    {
        config(['notifications.internal_enabled' => true]);
        Notification::fake();
        $admin = User::factory()->superAdmin()->create();
        $billing = app(BillingService::class);
        $charge = $billing->charge($this->organization, ['amount' => 100, 'concept' => 'Prueba', 'due_date' => now()->toDateString()]);
        $data = ['amount' => 100, 'concept' => 'Pago', 'paid_at' => now()->toDateString(), 'payment_method' => 'cash', 'idempotency_key' => (string) Str::uuid()];
        $billing->pay($charge, $data, $admin->id);
        $billing->pay($charge, $data, $admin->id);
        Notification::assertSentToTimes($admin, InternalAlert::class, 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_expiration_scan_does_not_change_business_state_or_repeat_alerts(): void
    {
        config(['notifications.internal_enabled' => true]);
        Notification::fake();
        $admin = User::factory()->superAdmin()->create();
        $plan = Plan::create(['name' => 'Plan', 'slug' => 'plan', 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $solution = CommercialSolution::create(['name' => 'Menú', 'slug' => 'menu', 'commercial_layer' => 'conversion']);
        $plan->solutions()->create(['commercial_solution_id' => $solution->id, 'limits' => []]);
        $subscription = app(BillingService::class)->subscribe($this->organization, ['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now()->subMonth()->toDateString(), 'renews_at' => now()->addDays(2)->toDateString()]);
        $this->artisan('notifications:subscriptions')->assertSuccessful();
        $this->artisan('notifications:subscriptions')->assertSuccessful();
        Notification::assertSentToTimes($admin, InternalAlert::class, 1);
        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertDatabaseCount('charges', 0);
    }

    public function test_activation_queue_payload_is_encrypted_and_separate_from_billing(): void
    {
        config(['notifications.email_enabled' => true]);
        Mail::fake();
        $issuer = User::factory()->superAdmin()->create();
        [, $url] = app(AccountActivationService::class)->createMember($this->organization, ['name' => 'Ana', 'email' => 'ana@example.test'], 'organization_editor', $issuer->id);
        $job = DB::table('jobs')->sole();
        $this->assertSame('notifications', $job->queue);
        $this->assertStringNotContainsString(basename($url), $job->payload);
        $command = json_decode($job->payload, true)['data']['command'];
        $this->assertStringContainsString(basename($url), Crypt::decryptString($command));
        Mail::assertNothingSent();
    }

    public function test_smtp_error_is_sanitized_and_does_not_remove_the_appointment(): void
    {
        config(['notifications.email_enabled' => true]);
        Queue::fake();
        Mail::fake();
        Log::spy();
        $this->mock(MailChannel::class)->shouldReceive('send')->once()
            ->andThrow(new RuntimeException('SMTP password=DO-NOT-LOG recipient@example.test'));
        $appointment = app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData());
        Queue::assertPushed(SendQueuedNotifications::class, function ($job) {
            try {
                $job->handle(app(ChannelManager::class));
                $this->fail('Expected sanitized SMTP error');
            } catch (RuntimeException $error) {
                $this->assertSame('notification_mail_delivery_failed', $error->getMessage());
                $this->assertNull($error->getPrevious());
            }

            return true;
        });
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);
        Log::shouldHaveReceived('warning')->once()->with('notifications.delivery', ['channel' => 'mail', 'result' => 'delivery_failed']);
    }

    public function test_pending_activation_link_stays_available_when_dispatch_fails(): void
    {
        config(['notifications.email_enabled' => true]);
        Queue::shouldReceive('connection')->andThrow(new RuntimeException('SMTP/queue not ready'));
        $issuer = User::factory()->superAdmin()->create();
        [$user, $url] = app(AccountActivationService::class)->createMember($this->organization, ['name' => 'Ana', 'email' => 'ana@example.test'], 'organization_editor', $issuer->id);
        $this->assertNotNull(app(AccountActivationService::class)->inspect(basename($url)));
        $this->assertTrue($user->fresh()->activation_pending);
    }

    public function test_notification_queue_rejects_billing_connection_without_losing_lead(): void
    {
        config(['notifications.telegram.enabled' => true, 'notifications.queue_connection' => 'billing_database']);
        Queue::fake();
        $this->post('/contact', ['name' => 'Ana', 'phone' => '3531732687', 'consent' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('leads', 1);
        Queue::assertNothingPushed();
    }
}
