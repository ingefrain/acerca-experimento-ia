<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Security\LoginAttemptLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::setDefaultDriver('array');
    }

    public function test_super_admin_login_succeeds_and_regenerates_the_session(): void
    {
        $admin = User::factory()->superAdmin()->create([
            'email' => 'ADMIN@example.test',
            'password' => 'Strong-Passphrase-1',
        ]);

        $this->get('/login');
        $oldSessionId = $this->app['session']->driver()->getId();
        $ip = '198.51.100.10';
        $limiter = app(LoginAttemptLimiter::class);
        $keys = $limiter->keysFor('admin@example.test', $ip);
        $limiter->recordFailure($keys);

        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/login', [
                'email' => 'admin@EXAMPLE.test',
                'password' => 'Strong-Passphrase-1',
            ]);

        $response->assertRedirect(route('admin.smart-links.index'));
        $this->assertAuthenticatedAs($admin);
        $this->assertNotSame($oldSessionId, $this->app['session']->driver()->getId());
        $this->assertSame($admin->getAuthPassword(), session('password_hash_web'));
        $this->assertSame(0, RateLimiter::attempts($keys['identity_ip']));
        $this->assertSame(1, RateLimiter::attempts($keys['ip']));
    }

    public function test_organization_member_can_login(): void
    {
        $member = User::factory()->create([
            'email' => 'member@example.test',
            'password' => 'Strong-Passphrase-2',
            'welcome_seen_at' => now(),
        ]);
        $organization = Organization::create(['name' => 'Login Test', 'slug' => 'login-test']);
        $organization->users()->attach($member, [
            'role' => 'organization_admin',
            'is_active' => true,
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.11'])
            ->post('/login', [
                'email' => $member->email,
                'password' => 'Strong-Passphrase-2',
            ])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($member);
    }

    public function test_invalid_and_unknown_credentials_keep_the_same_generic_message_and_log_only_fingerprints(): void
    {
        $known = User::factory()->create([
            'email' => 'known@example.test',
            'password' => 'Correct-Passphrase-3',
        ]);
        Log::spy();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.12'])
            ->post('/login', ['email' => $known->email, 'password' => 'Never-Log-This-1'])
            ->assertSessionHasErrors(['email' => 'Las credenciales no son válidas.']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.13'])
            ->post('/login', ['email' => 'unknown@example.test', 'password' => 'Never-Log-This-2'])
            ->assertSessionHasErrors(['email' => 'Las credenciales no son válidas.']);

        Log::shouldHaveReceived('notice')->twice()->with(
            'Authentication attempt failed for login.',
            Mockery::on(function (array $context): bool {
                $serialized = json_encode($context);

                return isset($context['identity_ip_fingerprint'], $context['ip_fingerprint'])
                    && ! str_contains($serialized, 'known@example.test')
                    && ! str_contains($serialized, 'unknown@example.test')
                    && ! str_contains($serialized, 'Never-Log-This');
            }),
        );
    }

    public function test_five_failures_for_one_identity_and_ip_are_limited_for_one_minute_then_access_recovers(): void
    {
        $user = User::factory()->create([
            'email' => 'retry@example.test',
            'password' => 'Correct-Passphrase-4',
        ]);

        for ($attempt = 0; $attempt < LoginAttemptLimiter::IDENTITY_IP_MAX_ATTEMPTS; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
                ->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $limited = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        $limited->assertStatus(429);
        $retryAfter = (int) $limited->headers->get('Retry-After');
        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThanOrEqual(LoginAttemptLimiter::DECAY_SECONDS, $retryAfter);

        $this->travel(LoginAttemptLimiter::DECAY_SECONDS + 1)->seconds();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->post('/login', ['email' => $user->email, 'password' => 'Correct-Passphrase-4'])
            ->assertRedirect(route('admin.welcome.show'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_lockout_renders_the_login_form_with_real_retry_after_and_no_password(): void
    {
        $user = User::factory()->create([
            'email' => 'wait@example.test',
            'password' => 'Correct-Passphrase-5',
        ]);
        $ip = '198.51.100.21';

        for ($attempt = 0; $attempt < LoginAttemptLimiter::IDENTITY_IP_MAX_ATTEMPTS; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->travel(23)->seconds();
        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/login', ['email' => $user->email, 'password' => 'DoNotEchoThisPassword-6']);
        $body = $response->getContent();
        $retryAfter = (int) $response->headers->get('Retry-After');

        $response->assertStatus(429)
            ->assertHeader('Retry-After', (string) $retryAfter)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Acceso temporalmente limitado')
            ->assertSee(route('password.request'))
            ->assertSee('name="_token"', false)
            ->assertSee('wait@example.test')
            ->assertDontSee('DoNotEchoThisPassword-6');

        $this->assertMatchesRegularExpression('/role="alert"/', $body);
        $this->assertStringContainsString('>'.$retryAfter.'</span> segundos', $body);
        $this->assertStringContainsString('data-lockout-title>Acceso temporalmente limitado', $body);
        $this->assertStringContainsString('data-lockout-explanation', $body);
        $this->assertStringContainsString('data-lockout-countdown', $body);
        $this->assertStringContainsString('name="password" type="password"', $body);
        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThan(LoginAttemptLimiter::DECAY_SECONDS, $retryAfter);
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*data-login-submit[^>]*disabled/i', $body);
        $this->assertStringContainsString('data-lockout-seconds', $body);
        $this->assertStringContainsString('login-lockout.js', $body);
        $lockoutScript = file_get_contents(public_path('assets/auth/login-lockout.js'));
        $this->assertStringNotContainsString('fetch(', $lockoutScript);
        $this->assertStringNotContainsString('XMLHttpRequest', $lockoutScript);
        $this->assertSame(5, LoginAttemptLimiter::IDENTITY_IP_MAX_ATTEMPTS);
        $this->assertSame(30, LoginAttemptLimiter::IP_MAX_ATTEMPTS);

        $this->get(route('password.request'))->assertOk();
    }

    public function test_identity_and_ip_buckets_are_separate_and_cache_keys_do_not_contain_raw_values(): void
    {
        $limiter = app(LoginAttemptLimiter::class);
        $first = $limiter->keysFor('  Person@example.test ', '198.51.100.30');
        $normalized = $limiter->keysFor('person@EXAMPLE.test', '198.51.100.30');
        $otherIp = $limiter->keysFor('person@example.test', '198.51.100.31');
        $otherIdentity = $limiter->keysFor('another@example.test', '198.51.100.30');

        $this->assertSame($first['identity_ip'], $normalized['identity_ip']);
        $this->assertNotSame($first['identity_ip'], $otherIp['identity_ip']);
        $this->assertNotSame($first['identity_ip'], $otherIdentity['identity_ip']);
        $this->assertNotSame($first['ip'], $otherIp['ip']);
        $this->assertSame($first['ip'], $otherIdentity['ip']);
        $this->assertStringNotContainsString('Person@example.test', $first['identity_ip']);
        $this->assertStringNotContainsString('198.51.100.30', $first['identity_ip']);
        $this->assertStringNotContainsString('198.51.100.30', $first['ip']);

        for ($attempt = 0; $attempt < LoginAttemptLimiter::IDENTITY_IP_MAX_ATTEMPTS; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.30'])
                ->post('/login', ['email' => 'person@example.test', 'password' => 'wrong-password']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.31'])
            ->post('/login', ['email' => 'person@example.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.30'])
            ->post('/login', ['email' => 'another@example.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
    }

    public function test_ip_wide_limit_stops_spraying_across_many_identities(): void
    {
        $ip = '198.51.100.40';

        for ($attempt = 1; $attempt <= LoginAttemptLimiter::IP_MAX_ATTEMPTS; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post('/login', [
                    'email' => "spray-{$attempt}@example.test",
                    'password' => 'wrong-password',
                ])
                ->assertSessionHasErrors('email');
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/login', ['email' => 'spray-31@example.test', 'password' => 'wrong-password'])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_forwarded_for_header_does_not_override_the_direct_client_ip(): void
    {
        $identity = 'proxy-test@example.test';
        $directIp = '198.51.100.50';
        $forgedIp = '203.0.113.99';

        $this->withServerVariables(['REMOTE_ADDR' => $directIp])
            ->withHeader('X-Forwarded-For', $forgedIp)
            ->post('/login', ['email' => $identity, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');

        $limiter = app(LoginAttemptLimiter::class);
        $directKeys = $limiter->keysFor($identity, $directIp);
        $forgedKeys = $limiter->keysFor($identity, $forgedIp);

        $this->assertSame(1, RateLimiter::attempts($directKeys['identity_ip']));
        $this->assertSame(1, RateLimiter::attempts($directKeys['ip']));
        $this->assertSame(0, RateLimiter::attempts($forgedKeys['identity_ip']));
        $this->assertSame(0, RateLimiter::attempts($forgedKeys['ip']));
    }

    public function test_existing_password_activation_loyalty_and_webhook_protection_routes_are_unchanged(): void
    {
        $routes = Route::getRoutes();
        $middleware = fn (string $name): array => $routes->getByName($name)->gatherMiddleware();

        $this->assertContains('throttle:password-recovery', $middleware('password.email'));
        $this->assertContains('throttle:5,1', $middleware('password.update'));
        $this->assertContains('throttle:10,1', $middleware('activation.store'));
        $this->assertContains('throttle:loyalty-binding-write', $middleware('loyalty.binding.submit'));
        $this->assertNotContains('throttle:login', $middleware('webhooks.mercadopago'));
        $this->assertNotNull(RateLimiter::limiter('password-recovery'));
        $this->assertSame(60, LoginAttemptLimiter::DECAY_SECONDS);
    }
}
