<?php

namespace Tests\Postgres;

use App\Models\CommercialSolution;
use App\Models\LegalDocument;
use App\Models\LoyaltyBinding;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyConsumerDevice;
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
use App\Services\LoyaltyConsumerDevices;
use App\Services\LoyaltyDeviceCookies;
use App\Services\LoyaltyOperations;
use App\Tenancy\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\Support\LoyaltyRequestPostgresEnvironment;

class LoyaltyConsumerDevicesTest extends TestCase
{
    private string $schema;

    private Organization $org;

    private LoyaltyCustomer $customer;

    private User $user;

    private LoyaltySelfServicePortal $portal;

    private LegalDocument $notice;

    private LoyaltyBindings $bindings;

    private User $admin;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow();
        LoyaltyRequestPostgresEnvironment::boot();
        app('url')->forceRootUrl('http://localhost');
        $this->schema = 'loyalty_requests_test_'.bin2hex(random_bytes(6));
        DB::statement('CREATE SCHEMA "'.$this->schema.'"');
        config(['database.connections.pgsql.search_path' => $this->schema]);
        DB::purge('pgsql');
        self::assertSame($this->schema, DB::selectOne('SELECT current_schema() AS name')->name);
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
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app(OrganizationContext::class)->clear();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        // Only this test's newly-created schema; never public or pre-existing data.
        if (isset($this->schema) && preg_match('/\Aloyalty_requests_test_[a-f0-9]{12}\z/', $this->schema)) {
            self::assertSame('acerca_loyalty_dev', DB::selectOne('SELECT current_database() AS db')->db);
            DB::statement('DROP SCHEMA "'.$this->schema.'" CASCADE');
        }
        DB::purge('pgsql');
        HandleExceptions::flushState($this);
        parent::tearDown();
    }

    private function requestBinding(?string $phone = null, ?string $secret = null, ?string $key = null): LoyaltyBinding
    {
        return $this->bindings->request($this->portal->code, $secret ?? $this->secret, '127.0.0.1', $key ?? (string) Str::uuid(),
            'Nombre propuesto', $phone ?? '0000000042', $this->notice->noticeEvidence());
    }

    private function resolve(LoyaltyBinding $binding, ?User $actor = null, string $decision = 'authorized', bool $recovery = true): LoyaltyBinding
    {
        return $this->bindings->resolve($this->org->id, $binding->id, $actor ?? $this->admin, $decision, $binding->confirmation_number, $recovery);
    }

    private function denied(callable $operation, string $class = ValidationException::class): void
    {
        try {
            $operation();
        } catch (\Throwable $error) {
            self::assertInstanceOf($class, $error);

            return;
        }
        self::fail('Expected rejection '.$class);
    }

    private function noCredit(): void
    {
        self::assertSame(0, LoyaltyVisit::count());
        self::assertSame(0, LoyaltyReward::count());
    }

    private function concurrent(array $jobs): array
    {
        $workers = [];
        $names = [];
        DB::beginTransaction();
        Organization::whereKey($this->org->id)->lockForUpdate()->firstOrFail();
        try {
            foreach ($jobs as $i => $job) {
                $names[] = $name = $this->schema.'_worker_'.$i;
                $worker = new Process([PHP_BINARY, base_path('tests/Support/loyalty-device-worker.php')], base_path());
                $worker->setInput(json_encode($job + ['schema' => $this->schema, 'name' => $name, 'org' => $this->org->id, 'actor' => $this->admin->id, 'portal' => $this->portal->code, 'now' => now()->toIso8601String()]));
                $worker->setTimeout(40)->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true) + 25;
            do {
                DB::select('select pg_stat_clear_snapshot()');
                $waiting = (int) DB::selectOne("select count(*) as n from pg_stat_activity where application_name in (?,?) and wait_event_type='Lock'", $names)->n;
                if ($waiting < 2) {
                    usleep(50000);
                }
            } while ($waiting < 2 && microtime(true) < $deadline);
            self::assertSame(2, $waiting);
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                self::assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
                $results[] = json_decode($worker->getOutput(), true);
            }

            return $results;
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }

    private function candidateFor(string $kind, int $id, int $generation = 0): array
    {
        return ['org' => $this->org->id, 'kind' => $kind, 'id' => $id, 'generation' => $generation, 'token' => bin2hex(random_bytes(32)), 'key' => (string) Str::uuid(), 'until' => now()->addMinutes(10)->timestamp];
    }

    private function issued(): array
    {
        $b = $this->requestBinding($this->customer->phone_normalized);
        $this->resolve($b);
        $c = $this->candidateFor('issue', $b->id);
        $d = app(LoyaltyConsumerDevices::class)->issue($this->portal->code, $this->secret, $c);

        return [$d, $c, $b];
    }

    public function test_issue_is_unique_hash_only_and_retry_does_not_extend(): void
    {
        [$d,$c,$b] = $this->issued();
        $service = app(LoyaltyConsumerDevices::class);
        self::assertSame(hash('sha256', $c['token']), $d->token_hash);
        self::assertArrayNotHasKey('token_hash', $d->toArray());
        self::assertEquals($d->issued_at->addDays(180), $d->expires_at);
        Carbon::setTestNow(now()->addMinute());
        $retry = $service->issue($this->portal->code, $this->secret, $c);
        self::assertSame($d->id, $retry->id);
        self::assertEquals($d->expires_at, $retry->expires_at);
        self::assertSame(1, LoyaltyConsumerDevice::count());
        self::assertNotNull($b->fresh()->revoked_at);
        $this->noCredit();
        $service->forget($this->portal->code, $c['token']);
        $this->denied(fn () => $service->issue($this->portal->code, $this->secret, $c), HttpException::class);
    }

    public function test_legacy_bridge_is_not_promoted_and_another_browser_cannot_issue(): void
    {
        $b = $this->requestBinding();
        $this->resolve($b);
        $c = $this->candidateFor('issue', $b->id);
        $svc = app(LoyaltyConsumerDevices::class);
        $this->denied(fn () => $svc->issue($this->portal->code, bin2hex(random_bytes(32)), $c), HttpException::class);
        $this->bindings->redeem($this->portal->code, $this->secret);
        $this->denied(fn () => $svc->issue($this->portal->code, $this->secret, $c), HttpException::class);
        self::assertSame(0, LoyaltyConsumerDevice::count());
    }

    public function test_recognition_requires_live_token_owner_and_coverage(): void
    {
        [$d,$c] = $this->issued();
        $svc = app(LoyaltyConsumerDevices::class);
        self::assertSame($d->id, $svc->recognize($this->portal->code, $c['token'])->id);
        foreach (['', '00', bin2hex(random_bytes(32))] as $token) {
            self::assertNull($svc->recognize($this->portal->code, $token));
        }
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $p = LoyaltySelfServicePortal::create(['organization_id' => $other->id, 'is_enabled' => true]);
        self::assertNull($svc->recognize($p->code, $c['token']));
        $this->customer->update(['is_active' => false]);
        self::assertNull($svc->recognize($this->portal->code, $c['token']));
        $this->customer->update(['is_active' => true]);
        $this->org->currentSubscription()->firstOrFail()->update(['status' => 'suspended']);
        self::assertNull($svc->recognize($this->portal->code, $c['token']));
        self::assertNull($d->fresh()->revoked_at);
        $svc->forget($this->portal->code, $c['token']);
        self::assertNotNull($d->fresh()->revoked_at);
        $this->noCredit();
    }

    public function test_expiration_and_admin_revocation_cannot_be_bypassed(): void
    {
        [$d,$c] = $this->issued();
        $svc = app(LoyaltyConsumerDevices::class);
        $this->denied(fn () => $svc->revoke($this->org->id, $this->customer->id, $d->id, $this->user), AuthorizationException::class);
        $svc->revoke($this->org->id, $this->customer->id, $d->id, $this->admin);
        self::assertSame($this->admin->id, $d->fresh()->revoked_by);
        self::assertNull($svc->recognize($this->portal->code, $c['token']));
        $d->forceFill(['revoked_at' => null])->save();
        Carbon::setTestNow($d->expires_at);
        self::assertNull($svc->recognize($this->portal->code, $c['token']));
    }

    public function test_renew_rotates_same_row_and_lost_response_is_recoverable(): void
    {
        [$d,$c] = $this->issued();
        $svc = app(LoyaltyConsumerDevices::class);
        $early = $this->candidateFor('renew', $d->id, 1);
        $this->denied(fn () => $svc->renew($this->portal->code, $c['token'], $early));
        Carbon::setTestNow($d->expires_at->subDays(30));
        $this->org->currentSubscription()->firstOrFail()->update(['renews_at' => now()->addYear()]);
        $next = $this->candidateFor('renew', $d->id, 1);
        $renewed = $svc->renew($this->portal->code, $c['token'], $next);
        self::assertSame(2, $renewed->generation);
        self::assertEquals(now()->addDays(180), $renewed->expires_at);
        self::assertNull($svc->recognize($this->portal->code, $c['token']));
        Carbon::setTestNow(now()->addMinute());
        $retry = $svc->renew($this->portal->code, $c['token'], $next);
        self::assertEquals($renewed->expires_at, $retry->expires_at);
        self::assertSame(1, LoyaltyConsumerDevice::count());
        $svc->forget($this->portal->code, $next['token']);
        $this->denied(fn () => $svc->renew($this->portal->code, $c['token'], $next), HttpException::class);
        $this->noCredit();
    }

    public function test_renewal_rechecks_privacy_and_inactive_owner(): void
    {
        [$d,$c] = $this->issued();
        Carbon::setTestNow($d->expires_at->subDays(10));
        // Keep commercial coverage valid at the simulated date.
        $this->org->currentSubscription()->firstOrFail()->update(['renews_at' => now()->addYear()]);
        $svc = app(LoyaltyConsumerDevices::class);
        $next = $this->candidateFor('renew', $d->id, 1);
        DB::table('legal_documents')->where('id', $this->notice->id)->update(['content' => 'Changed notice']);
        $this->denied(fn () => $svc->renew($this->portal->code, $c['token'], $next));
        $svc->acknowledge($this->portal->code, $c['token'], $svcNotice = $this->bindings->notice($this->org));
        $this->customer->update(['is_active' => false]);
        $this->denied(fn () => $svc->renew($this->portal->code, $c['token'], $next), HttpException::class);
    }

    public function test_concurrent_renewals_rotate_once(): void
    {
        [$d,$c] = $this->issued();
        Carbon::setTestNow($d->expires_at->subDays(20));
        $this->org->currentSubscription()->firstOrFail()->update(['renews_at' => now()->addYear()]);
        $next = $this->candidateFor('renew', $d->id, 1);
        $job = ['action' => 'renew', 'token' => $c['token'], 'candidate' => $next];
        $r = $this->concurrent([$job, $job]);
        self::assertSame(['ok', 'ok'], array_column($r, 'result'));
        self::assertSame(2, $d->fresh()->generation);
        self::assertSame(1, LoyaltyConsumerDevice::count());
        $this->noCredit();
    }

    public function test_renewal_racing_admin_revocation_stays_revoked(): void
    {
        [$d,$c] = $this->issued();
        Carbon::setTestNow($d->expires_at->subDays(20));
        $this->org->currentSubscription()->firstOrFail()->update(['renews_at' => now()->addYear()]);
        $next = $this->candidateFor('renew', $d->id, 1);
        $r = $this->concurrent([['action' => 'renew', 'token' => $c['token'], 'candidate' => $next], ['action' => 'revoke', 'device' => $d->id, 'customer' => $this->customer->id]]);
        self::assertNotNull($d->fresh()->revoked_at);
        self::assertNull(app(LoyaltyConsumerDevices::class)->recognize($this->portal->code, $next['token']));
        $this->noCredit();
    }

    public function test_recovery_racing_renewal_revokes_old_access(): void
    {
        [$d,$c] = $this->issued();
        Carbon::setTestNow($d->expires_at->subDays(20));
        $this->org->currentSubscription()->firstOrFail()->update(['renews_at' => now()->addYear()]);
        $newSecret = bin2hex(random_bytes(32));
        $b = $this->requestBinding($this->customer->phone_normalized, $newSecret);
        $this->resolve($b);
        $issue = $this->candidateFor('issue', $b->id);
        $renew = $this->candidateFor('renew', $d->id, 1);
        $r = $this->concurrent([['action' => 'renew', 'token' => $c['token'], 'candidate' => $renew], ['action' => 'issue', 'secret' => $newSecret, 'candidate' => $issue]]);
        self::assertNotNull($d->fresh()->revoked_at);
        self::assertSame(1, LoyaltyConsumerDevice::whereNull('revoked_at')->count());
        self::assertNotNull(app(LoyaltyConsumerDevices::class)->recognize($this->portal->code, $issue['token']));
        $this->noCredit();
    }

    public function test_concurrent_issuance_is_unique(): void
    {
        $b = $this->requestBinding($this->customer->phone_normalized);
        $this->resolve($b);
        $c = $this->candidateFor('issue', $b->id);
        $job = ['action' => 'issue', 'secret' => $this->secret, 'candidate' => $c];
        $r = $this->concurrent([$job, $job]);
        self::assertSame(['ok', 'ok'], array_column($r, 'result'));
        self::assertSame(1, LoyaltyConsumerDevice::count());
        $this->noCredit();
    }

    public function test_cookie_policy_is_host_only_scoped_and_secure(): void
    {
        $cookies = app(LoyaltyDeviceCookies::class);
        foreach (['https://example.test', 'http://127.0.0.1', 'http://localhost'] as $host) {
            $r = Request::create($host);
            $cookie = $cookies->make($r, $this->portal, 'device', bin2hex(random_bytes(32)), 259200);
            self::assertTrue($cookie->isHttpOnly());
            self::assertSame('lax', $cookie->getSameSite());
            self::assertNull($cookie->getDomain());
            self::assertSame('/fidelizacion/negocio/'.$this->portal->code, $cookie->getPath());
            self::assertSame(str_starts_with($host, 'https'), $cookie->isSecure());
        }
        $this->denied(fn () => $cookies->transport(Request::create('http://example.test')), HttpException::class);
        app()->instance('env', 'production');
        $this->denied(fn () => $cookies->transport(Request::create('http://localhost')), HttpException::class);
        app()->instance('env', 'testing');
    }

    private array $jar = [];

    private function web(string $method, string $suffix, array $data = [], bool $drop = false)
    {
        app('auth')->forgetGuards();
        app(OrganizationContext::class)->clear();
        $r = Request::create('http://localhost/fidelizacion/negocio/'.$this->portal->code.'/'.$suffix, $method, $data, $drop ? [] : $this->jar, [], ['HTTP_ACCEPT' => 'text/html']);
        $response = app(Kernel::class)->handle($r);
        app(Kernel::class)->terminate($r, $response);
        if (! $drop) {
            foreach ($response->headers->getCookies() as $cookie) {
                if ($cookie->getExpiresTime() && $cookie->getExpiresTime() < now()->timestamp) {
                    unset($this->jar[$cookie->getName()]);
                } else {
                    $this->jar[$cookie->getName()] = $cookie->getValue();
                }
            }
        }

        return $response;
    }

    public function test_cookie_roundtrip_needs_no_session_and_changes_no_business_data(): void
    {
        $start = $this->web('GET', 'cookies/iniciar');
        self::assertSame(200, $start->getStatusCode());
        self::assertArrayNotHasKey(config('session.cookie'), $this->jar);
        self::assertSame('missing', json_decode($this->web('GET', 'cookies/comprobar', [], true)->getContent(), true)['status']);
        self::assertSame('ok', json_decode($this->web('GET', 'cookies/comprobar')->getContent(), true)['status']);
        self::assertArrayNotHasKey('acerca_loyalty_probe_'.$this->portal->id, $this->jar);
        self::assertArrayHasKey('acerca_loyalty_checked_'.$this->portal->id, $this->jar);
        self::assertSame(0, LoyaltyBinding::count());
        self::assertSame(0, LoyaltyConsumerDevice::count());
        self::assertSame(1, LoyaltyCustomer::count());
        self::assertSame(0, LoyaltyCard::count());
        $this->noCredit();
    }

    public function test_cookie_gate_blocks_registration_and_separates_invalid_cookie(): void
    {
        $first = $this->web('GET', 'registro');
        self::assertStringContainsString('data-cookie-check', $first->getContent());
        // Valid CSRF alone cannot replace cookie verification.
        $this->web('POST', 'registro', ['name' => 'Ficticio', 'phone' => '0000000042', 'key' => (string) Str::uuid(), 'privacy_accepted' => '1', 'notice_version' => $this->notice->version, '_token' => session()->token()]);
        self::assertSame(0, LoyaltyBinding::count());
        $this->web('GET', 'cookies/iniciar');
        Carbon::setTestNow(now()->addMinutes(3));
        self::assertSame('invalid', json_decode($this->web('GET', 'cookies/comprobar')->getContent(), true)['status']);
        Carbon::setTestNow();
        $this->web('GET', 'cookies/iniciar');
        self::assertSame('ok', json_decode($this->web('GET', 'cookies/comprobar')->getContent(), true)['status']);
        self::assertStringContainsString('Solicitar registro', $this->web('GET', 'registro')->getContent());
        self::assertSame(302, $this->web('POST', 'registro', ['name' => 'Ficticio', 'phone' => '0000000042', 'key' => (string) Str::uuid(), 'privacy_accepted' => '1', 'notice_version' => $this->notice->version, '_token' => session()->token()])->getStatusCode());
        self::assertSame(1, LoyaltyBinding::count());
    }

    public function test_card_reuses_existing_markup_and_repeats_available_reward_celebration(): void
    {
        $ops = app(LoyaltyOperations::class);
        $v = $ops->visit($this->org->id, $this->customer->id, $this->admin->id, (string) Str::uuid());
        $ops->visit($this->org->id, $this->customer->id, $this->admin->id, (string) Str::uuid(), $v->id);
        [$d,$c] = $this->issued();
        $before = [LoyaltyCard::first()->getAttributes(), LoyaltyVisit::count(), LoyaltyReward::first()->getAttributes()];
        $name = 'acerca_loyalty_device_'.$this->portal->id;
        $this->jar[$name] = app('encrypter')->encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$c['token'], false);
        for ($i = 0; $i < 2; $i++) {
            $r = $this->web('GET', 'tarjeta');
            self::assertSame(200, $r->getStatusCode());
            self::assertStringContainsString('loyalty-circle is-visited', $r->getContent());
            self::assertStringContainsString('Premio original', $r->getContent());
            self::assertStringContainsString('data-loyalty-celebration', $r->getContent());
            self::assertStringContainsString('assets/admin/loyalty-public.js', $r->getContent());
        }
        self::assertSame($before, [LoyaltyCard::first()->getAttributes(), LoyaltyVisit::count(), LoyaltyReward::first()->getAttributes()]);
    }

    public function test_http_issuance_and_renewal_recover_lost_responses_without_extending(): void
    {
        $this->web('GET', 'cookies/iniciar');
        $this->web('GET', 'cookies/comprobar');
        $this->web('GET', 'registro');
        self::assertSame(302, $this->web('POST', 'registro', ['name' => 'Ana', 'phone' => $this->customer->phone_normalized, 'key' => (string) Str::uuid(), 'privacy_accepted' => '1', 'notice_version' => $this->notice->version, '_token' => session()->token()])->getStatusCode());
        $binding = LoyaltyBinding::firstOrFail();
        $this->resolve($binding);
        $this->web('GET', 'estado');
        $before = $this->jar;
        $response = $this->web('POST', 'completar', ['_token' => session()->token()]);
        self::assertSame(302, $response->getStatusCode());
        $d = LoyaltyConsumerDevice::firstOrFail();
        $expiry = $d->expires_at;
        $this->jar = $before;
        Carbon::setTestNow(now()->addMinute());
        self::assertTrue(str_contains($this->web('GET', 'estado')->getContent(), 'Completar acceso'));
        self::assertSame(302, $this->web('POST', 'completar', ['_token' => session()->token()])->getStatusCode());
        self::assertEquals($expiry, $d->fresh()->expires_at);
        self::assertSame(200, $this->web('GET', 'tarjeta')->getStatusCode());
        Carbon::setTestNow($expiry->copy()->subDays(20));
        $this->org->currentSubscription()->firstOrFail()->update(['renews_at' => now()->addYear()]);
        self::assertSame(200, $this->web('GET', 'acceso/renovar')->getStatusCode());
        $before = $this->jar;
        self::assertSame(302, $this->web('POST', 'acceso/renovar', ['_token' => session()->token()])->getStatusCode());
        $expiry = $d->fresh()->expires_at;
        $this->jar = $before;
        Carbon::setTestNow(now()->addMinute());
        self::assertStringContainsString('Renovar acceso',$this->web('GET','acceso/renovar')->getContent());
        self::assertSame(302,$this->web('POST','acceso/renovar',['_token' => session()->token()])->getStatusCode());
        self::assertSame(2,$d->fresh()->generation);
        self::assertEquals($expiry,$d->fresh()->expires_at);
        self::assertSame(1,LoyaltyConsumerDevice::count());
        self::assertSame(302,$this->web('POST','acceso/olvidar',['confirmed' => '1', '_token' => session()->token()])->getStatusCode());
        self::assertNotNull($d->fresh()->revoked_at);
        self::assertArrayNotHasKey('acerca_loyalty_device_'.$this->portal->id,$this->jar);
        $this->noCredit();
    }
    private function httpAdmin(User $user, string $method, string $path, array $data = [])
    {
        app('auth')->forgetGuards();
        app('auth')->guard()->setUser($user->fresh());
        $session = app('session')->driver();
        $session->start();
        $session->put('password_hash_web', $user->getAuthPassword());
        $session->save();
        $name = config('session.cookie');
        $encrypted = app('encrypter')->encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$session->getId(), false);
        $request = Request::create('http://127.0.0.1:8011'.$path, $method, $data, [$name => $encrypted], [], ['HTTP_ACCEPT' => 'text/html']);
        $request->setLaravelSession(app('session')->driver());

        return app(Kernel::class)->handle($request);
    }

    public function test_admin_http_revocation_requires_operational_role_and_organization(): void {
        [$d,$c]=$this->issued();
        $path='/admin/loyalty/customers/'.$this->customer->id.'/devices/'.$d->id.'/revoke';
        $data=['organization_id'=>$this->org->id,'confirmed'=>'1'];
        self::assertSame(403,$this->httpAdmin($this->user,'POST',$path,$data)->getStatusCode());
        $outsider=User::factory()->create();
        self::assertContains($this->httpAdmin($outsider,'POST',$path,$data)->getStatusCode(),[302,403,404]);
        self::assertNull($d->fresh()->revoked_at);
        $wrong=$data;$wrong['organization_id']=$this->org->id+99;
        self::assertSame(403,$this->httpAdmin($this->admin,'POST',$path,$wrong)->getStatusCode());
        self::assertSame(302,$this->httpAdmin($this->admin,'POST',$path,$data)->getStatusCode());
        self::assertSame($this->admin->id,$d->fresh()->revoked_by);$this->noCredit();
    }
    public function test_device_mutations_require_csrf_and_forget_works_without_coverage(): void {
        [$d,$c]=$this->issued();
        $name='acerca_loyalty_device_'.$this->portal->id;
        $this->jar[$name]=app('encrypter')->encrypt(CookieValuePrefix::create($name,app('encrypter')->getKey()).$c['token'],false);
        app()->instance('env','local');
        $this->web('GET','acceso/olvidar');
        self::assertSame(419,$this->web('POST','acceso/olvidar',['confirmed'=>'1'])->getStatusCode());
        self::assertSame(419,$this->web('POST','acceso/renovar')->getStatusCode());
        self::assertNull($d->fresh()->revoked_at);
        $this->org->currentSubscription()->firstOrFail()->update(['status'=>'suspended']);
        self::assertSame(200,$this->web('GET','acceso/olvidar')->getStatusCode());
        self::assertSame(302,$this->web('POST','acceso/olvidar',['confirmed'=>'1','_token'=>session()->token()])->getStatusCode());
        self::assertNotNull($d->fresh()->revoked_at);$this->noCredit();
    }
}
