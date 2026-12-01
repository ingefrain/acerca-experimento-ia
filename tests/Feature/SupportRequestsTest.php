<?php

namespace Tests\Feature;

use App\Models\SupportRequest;
use App\Models\User;
use App\Notifications\Channels\SafeMailChannel;
use App\Notifications\SupportRequestReceived;
use App\Services\SupportRequests;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class SupportRequestsTest extends TestCase
{
    use CreatesSaas, DatabaseMigrations;

    public function runDatabaseMigrations(): void
    {
        // Each app uses an isolated in-memory database. Avoid rolling back unrelated
        // historical migrations: discarding the connection already discards the data.
        $this->artisan('migrate:fresh', ['--force' => true]);
        // This suite commits fixtures. A subsequent RefreshDatabase suite must
        // rebuild its owned test schema rather than inherit those fixtures.
        $this->beforeApplicationDestroyed(function () {
            \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
        });
    }

    private function payload(): array
    {
        $this->get('/admin/support?origin=account')->assertOk();

        return ['type' => 'problem', 'area' => 'appointments', 'subject' => 'Consulta de prueba',
            'description' => 'Descripción de prueba suficientemente detallada.', 'origin' => 'account',
            'submission_token' => session('support_submission.'.$this->a->id)];
    }

    public function test_request_is_persisted_once_with_server_identity_and_snapshot(): void
    {
        $this->actingAs($this->client);
        $this->contractSolutions(['appointments', 'loyalty']);
        $payload = $this->payload();
        $this->post('/admin/support', $payload)->assertRedirect();
        $support = SupportRequest::firstOrFail();
        $this->assertSame($this->a->id, (int) $support->organization_id);
        $this->assertSame($this->client->id, (int) $support->user_id);
        $this->assertSame($this->client->email, $support->contact_email);
        $this->assertSame('open', $support->status);
        $this->assertSame(['appointments', 'loyalty'], array_keys($support->commercial_context['solutions']));
        $this->assertSame('/admin/account', $support->origin_path);
        $this->assertTrue(Str::isUlid($support->folio));
        $this->post('/admin/support', $payload)->assertRedirect(route('admin.support.show', $support->folio));
        $this->assertDatabaseCount('support_requests', 1);
    }

    public function test_identity_injection_and_arbitrary_origins_are_rejected(): void
    {
        $this->actingAs($this->client);
        $payload = $this->payload();
        $this->post('/admin/support', $payload + ['organization_id' => $this->b->id, 'contact_email' => 'other@example.test'])->assertSessionHasErrors(['organization_id', 'contact_email']);
        $payload['origin'] = 'https://example.test/reset-password/secret?token=private';
        $this->post('/admin/support', $payload)->assertSessionHasErrors('origin');
        $this->assertDatabaseCount('support_requests', 0);
    }

    public function test_validation_and_unissued_submission_token_prevent_writes(): void
    {
        $this->actingAs($this->client);
        $payload = $this->payload();
        $this->post('/admin/support', array_replace($payload, ['type' => 'invalid', 'description' => 'x', 'subject' => str_repeat('x', 161)]))->assertSessionHasErrors(['type', 'description', 'subject']);
        $this->post('/admin/support', array_replace($payload, ['submission_token' => (string) Str::uuid()]))->assertStatus(419);
        $this->assertDatabaseCount('support_requests', 0);
    }

    public function test_viewer_sees_only_own_requests_and_admin_sees_organization_without_cross_tenant_access(): void
    {
        $this->actingAs($this->client);
        $this->post('/admin/support', $this->payload());
        $support = SupportRequest::firstOrFail();
        $viewer = User::factory()->create();
        $this->a->users()->attach($viewer, ['role' => 'organization_viewer', 'is_active' => true]);
        $this->flushSession();
        $this->actingAs($viewer);
        $this->get('/admin/support')->assertOk()->assertDontSee($support->folio);
        $this->get('/admin/support/'.$support->folio)->assertForbidden();
        $own = $this->payload();
        $own['subject'] = 'Solicitud del lector';
        $this->post('/admin/support', $own)->assertRedirect();
        $this->actingAs($this->client);
        $this->get('/admin/support')->assertOk()->assertSee('Solicitud del lector')->assertSee($support->folio);
        $foreign = User::factory()->create();
        $this->b->users()->attach($foreign, ['role' => 'organization_admin', 'is_active' => true]);
        $this->flushSession();
        $this->actingAs($foreign);
        $this->get('/admin/support/'.$support->folio)->assertNotFound();
        $this->get('/admin/support')->assertDontSee($support->folio)->assertDontSee($this->a->name);
    }

    public function test_executive_cannot_access_support_and_only_internal_admin_can_change_status(): void
    {
        $this->actingAs($this->client);
        $this->post('/admin/support', $this->payload());
        $support = SupportRequest::firstOrFail();
        $this->patch('/admin/support/'.$support->folio, ['status' => 'resolved'])->assertForbidden();
        $executive = User::factory()->create(['internal_role' => 'commercial_executive']);
        $this->actingAs($executive)->get('/admin/support')->assertForbidden();
        $this->get('/admin/support/'.$support->folio)->assertForbidden();
        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin)->get('/admin/support')->assertOk()->assertSee($support->folio);
        $this->patch('/admin/support/'.$support->folio, ['status' => 'in_progress'])->assertRedirect();
        $this->assertSame('in_progress', $support->fresh()->status);
        $this->assertSame($admin->id, (int) $support->fresh()->handled_by);
        $this->patch('/admin/support/'.$support->folio, ['status' => 'resolved'])->assertRedirect();
        $this->patch('/admin/support/'.$support->folio, ['status' => 'arbitrary'])->assertSessionHasErrors('status');
        $this->post('/admin/support', [])->assertForbidden();
    }

    public function test_support_remains_accessible_when_subscription_is_suspended(): void
    {
        $this->a->currentSubscription()->first()->update(['status' => 'suspended']);
        $this->actingAs($this->client);
        $this->post('/admin/support', $this->payload())->assertRedirect();
        $this->assertDatabaseCount('support_requests', 1);
    }

    public function test_notifications_are_after_commit_and_never_include_free_text_or_tokens(): void
    {
        Notification::fake();
        config(['notifications.email_enabled' => true, 'mail.default' => 'array']);
        $this->actingAs($this->client);
        $payload = $this->payload();
        $org = $this->a;
        $user = $this->client;
        DB::transaction(function () use ($org, $user, $payload) {
            app(SupportRequests::class)->submit($org, $user, $payload, $payload['submission_token']);
            Notification::assertNothingSent();
        });
        Notification::assertSentOnDemandTimes(SupportRequestReceived::class, 2);
        Notification::assertSentOnDemand(SupportRequestReceived::class, fn ($notice, $channels, $recipient) => ! $notice->acknowledgement && $recipient->routes['mail'] === 'admin@acerca.mx');
        Notification::assertSentOnDemand(SupportRequestReceived::class, fn ($notice, $channels, $recipient) => $notice->acknowledgement && $recipient->routes['mail'] === $this->client->email);
        $support = SupportRequest::firstOrFail();
        foreach ([false, true] as $ack) {
            $notification = new SupportRequestReceived($support->id, $ack);
            $this->assertSame('es', $notification->locale);
            $this->assertSame(['notifications'], [$notification->queue]);
            $mail = $notification->toMail(new AnonymousNotifiable);
            $previousLocale = app()->getLocale();
            app()->setLocale($notification->locale);
            try {
                $html = (string) $mail->render();
            } finally {
                app()->setLocale($previousLocale);
            }
            $this->assertStringContainsString($support->folio, $html);
            if (! $ack) {
                $this->assertStringContainsString('Organización:', $html);
                $this->assertStringContainsString($this->a->name, $html);
                $this->assertStringContainsString('Reportar problema', $html);
                $this->assertStringContainsString('Agenda', $html);
                $this->assertStringContainsString($payload['subject'], $html);
            } else {
                $this->assertStringNotContainsString('Organización:', $html);
                $this->assertStringNotContainsString($payload['subject'], $html);
            }
            $this->assertSame(route('admin.support.show', $support->folio), $mail->actionUrl);
            $this->assertStringNotContainsString($payload['description'], $html);
            $this->assertStringNotContainsString($payload['submission_token'], $html);
            $this->assertStringNotContainsString('having trouble clicking', $html);
        }
        $this->post('/admin/support', $payload)->assertRedirect();
        Notification::assertSentOnDemandTimes(SupportRequestReceived::class, 2);
    }

    public function test_internal_email_renders_saved_subject_and_organization_as_literal_text(): void
    {
        Notification::fake();
        $this->actingAs($this->client);
        $this->post('/admin/support', $this->payload())->assertRedirect();
        $support = SupportRequest::firstOrFail();
        $subject = '[Abrir](https://untrusted.example) <img src="x" onerror="alert(1)"> **urgente**';
        $support->update(['subject' => $subject]);
        $this->a->update(['name' => 'Negocio <script>alert(1)</script>']);
        $mail = (new SupportRequestReceived($support->id))->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();
        $this->assertStringNotContainsString('href="https://untrusted.example"', $html);
        $this->assertStringNotContainsString('<img src="x"', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<strong>urgente</strong>', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        $this->assertStringContainsString($subject, $text);
        $this->assertStringContainsString('Negocio <script>alert(1)</script>', $text);
        $this->assertStringNotContainsString($support->description, $html);
        $this->assertSame(route('admin.support.show', $support->folio), $mail->actionUrl);
    }

    public function test_rollback_does_not_enqueue_and_dispatch_failure_does_not_lose_request(): void
    {
        Notification::fake();
        config(['notifications.email_enabled' => true, 'mail.default' => 'array']);
        $this->actingAs($this->client);
        $payload = $this->payload();
        try {
            DB::transaction(function () use ($payload) {
                app(SupportRequests::class)->submit($this->a, $this->client, $payload, $payload['submission_token']);
                throw new \RuntimeException('rollback-test');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('rollback-test', $e->getMessage());
        }
        Notification::assertNothingSent();
        $this->assertDatabaseCount('support_requests', 0);
        config(['notifications.queue_connection' => 'billing_database']);
        $this->post('/admin/support', $payload)->assertRedirect();
        $this->post('/admin/support', $payload)->assertRedirect();
        $this->assertDatabaseCount('support_requests', 1);
        Notification::assertNothingSent();
    }

    public function test_queue_uses_encrypted_durable_jobs_and_smtp_failure_keeps_request(): void
    {
        config(['notifications.email_enabled' => true, 'mail.default' => 'array', 'notifications.queue_connection' => 'database']);
        $this->actingAs($this->client);
        $payload = $this->payload();
        $this->post('/admin/support', $payload)->assertRedirect();
        $this->assertSame(2, DB::table('jobs')->where('queue', 'notifications')->count());
        $this->assertStringNotContainsString($payload['description'], DB::table('jobs')->value('payload'));
        $support = SupportRequest::firstOrFail();
        $this->mock(MailChannel::class)->shouldReceive('send')->once()->andThrow(new \RuntimeException('smtp-private-detail'));
        try {
            app(SafeMailChannel::class)->send(new AnonymousNotifiable, new SupportRequestReceived($support->id));
            $this->fail('Expected sanitized delivery error');
        } catch (\RuntimeException $e) {
            $this->assertSame('notification_mail_delivery_failed', $e->getMessage());
        }
        $this->assertDatabaseCount('support_requests', 1);
    }

    public function test_rate_limit_and_escaped_text(): void
    {
        $this->actingAs($this->client);
        $payload = $this->payload();
        $payload['subject'] = '<script>alert(1)</script>';
        $this->post('/admin/support', $payload)->assertRedirect();
        $support = SupportRequest::firstOrFail();
        $this->get('/admin/support/'.$support->folio)->assertOk()->assertSee(e($payload['subject']), false)->assertDontSee($payload['subject'], false);
        for ($i = 0; $i < 4; $i++) {
            $this->post('/admin/support', $payload)->assertRedirect();
        }
        $this->post('/admin/support', $payload)->assertStatus(429);
    }

    public function test_csrf_is_required_for_authenticated_support_submission(): void
    {
        $this->actingAs($this->client);
        $payload = $this->payload();
        $this->app->instance(ValidateCsrfToken::class,
            new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
            {
                protected function runningUnitTests()
                {
                    return false;
                }
            });
        $this->post('/admin/support', $payload)->assertStatus(419);
        $this->assertDatabaseCount('support_requests', 0);
        $this->post('/admin/support', $payload + ['_token' => session()->token()])->assertRedirect();
        $this->assertDatabaseCount('support_requests', 1);
    }

    public function test_persistence_errors_do_not_log_private_sql_bindings(): void
    {
        $this->actingAs($this->client);
        $payload = $this->payload();
        Log::spy();
        $manager = DB::getFacadeRoot();
        DB::partialMock()->shouldReceive('transaction')->once()->andThrow(new QueryException(
            'sqlite', 'insert into support_requests values (?)', [$payload['description']], new \RuntimeException('private-database-error')
        ));
        $this->post('/admin/support', $payload)->assertSessionHasErrors('support');
        DB::swap($manager);
        Log::shouldHaveReceived('warning')->once()->with('support.persistence', ['result' => 'database_error']);
        $this->assertDatabaseCount('support_requests', 0);
    }
}
