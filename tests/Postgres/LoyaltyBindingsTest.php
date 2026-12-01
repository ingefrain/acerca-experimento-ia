<?php

namespace Tests\Postgres;

use App\Models\CommercialSolution;
use App\Models\LegalDocument;
use App\Models\LoyaltyBinding;
use App\Models\LoyaltyCard;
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
use App\Tenancy\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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

class LoyaltyBindingsTest extends TestCase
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

    public function test_pending_new_and_existing_are_uniform_encrypted_and_do_not_consume_capacity(): void
    {
        $new = $this->requestBinding();
        $existing = $this->requestBinding($this->customer->phone_normalized, bin2hex(random_bytes(32)));
        foreach ([$new, $existing] as $binding) {
            self::assertSame('pending', $binding->status);
            self::assertNull($binding->loyalty_customer_id);
            self::assertNull($binding->operation);
            self::assertEquals($binding->created_at->copy()->addMinutes(10), $binding->expires_at);
            self::assertNotSame('Nombre propuesto', $binding->getRawOriginal('proposed_name'));
            self::assertNotSame($binding->proposed_phone, $binding->getRawOriginal('proposed_phone'));
            self::assertArrayNotHasKey('browser_hash', $binding->toArray());
        }
        self::assertSame(hash('sha256', $this->secret), $new->browser_hash);
        self::assertSame(1, LoyaltyCustomer::count());
        self::assertSame(0, LoyaltyCard::count());
        $this->noCredit();
    }

    public function test_new_authorization_by_editor_creates_zero_card_and_replays_once(): void
    {
        $binding = $this->requestBinding('+520000000042');
        $result = $this->resolve($binding, $this->user);
        self::assertSame('authorized', $result->status);
        self::assertSame('new', $result->operation);
        self::assertSame($this->user->id, $result->resolved_by);
        self::assertSame(2, LoyaltyCustomer::count());
        self::assertSame(0, LoyaltyCard::firstOrFail()->visits_count);
        self::assertSame($result->loyalty_customer_id, $this->resolve($binding, $this->user)->loyalty_customer_id);
        self::assertSame(1, LoyaltyCard::count());
        $this->noCredit();
    }

    public function test_recovery_preserves_existing_card_name_and_requires_admin_confirmation(): void
    {
        $program = $this->org->loyaltyProgram;
        $card = LoyaltyCard::create(['organization_id' => $this->org->id, 'loyalty_customer_id' => $this->customer->id, 'loyalty_program_id' => $program->id, 'cycle' => 1, 'visits_required' => 2]);
        $before = $card->fresh()->getAttributes();
        $binding = $this->requestBinding($this->customer->phone_normalized);
        $this->denied(fn () => $this->resolve($binding, $this->user), AuthorizationException::class);
        $this->denied(fn () => $this->resolve($binding, $this->admin, 'authorized', false));
        self::assertSame('recovery', $this->resolve($binding)->operation);
        self::assertSame('Ana', $this->customer->fresh()->name);
        self::assertSame($before, $card->fresh()->getAttributes());
        self::assertSame(1, LoyaltyCustomer::count());
        self::assertSame(1, LoyaltyCard::count());
        $this->noCredit();
    }

    public function test_rejection_expiration_wrong_code_and_terminal_replay(): void
    {
        $binding = $this->requestBinding();
        self::assertSame('rejected', $this->bindings->resolve($this->org->id, $binding->id, $this->admin, 'authorized', 'XX')->status);
        self::assertNotNull($binding->fresh()->confirmation_failed_at);
        self::assertSame('rejected', $this->resolve($binding, null, 'rejected')->status);
        self::assertSame('rejected', $this->resolve($binding, null, 'rejected')->status);
        $this->denied(fn () => $this->resolve($binding));
        $next = $this->requestBinding();
        Carbon::setTestNow($next->expires_at);
        self::assertSame('expired', $this->resolve($next)->status);
        self::assertSame('expired', $next->fresh()->status);
        self::assertSame('pending', $this->requestBinding()->status);
        self::assertSame(1, LoyaltyCustomer::count());
        $this->noCredit();
    }

    public function test_both_authorization_and_redemption_check_expiration(): void
    {
        $binding = $this->requestBinding();
        $this->resolve($binding);
        Carbon::setTestNow($binding->expires_at);
        $this->denied(fn () => $this->bindings->redeem($this->portal->code, $this->secret));
        self::assertSame('expired', $this->bindings->current($this->portal->code, $this->secret)->status);
        $this->noCredit();
    }

    public function test_browser_secret_is_required_and_redeem_is_single_use_without_extension(): void
    {
        $binding = $this->requestBinding();
        $this->denied(fn () => $this->bindings->redeem($this->portal->code, $this->secret));
        $this->resolve($binding);
        $this->denied(fn () => $this->bindings->redeem($this->portal->code, bin2hex(random_bytes(32))), HttpException::class);
        $grant = $this->bindings->redeem($this->portal->code, $this->secret);
        self::assertSame('consumed', $grant->status);
        Carbon::setTestNow(now()->addMinute());
        self::assertEquals($grant->access_expires_at, $this->bindings->redeem($this->portal->code, $this->secret)->access_expires_at);
        self::assertSame(0, $this->bindings->card($this->portal->code, $this->secret)->visits_count);
        Carbon::setTestNow($grant->access_expires_at);
        $this->denied(fn () => $this->bindings->card($this->portal->code, $this->secret), HttpException::class);
        $this->noCredit();
    }

    public function test_recovery_revokes_previous_bridge_only_when_consumed(): void
    {
        $first = $this->requestBinding($this->customer->phone_normalized);
        $this->resolve($first);
        $this->bindings->redeem($this->portal->code, $this->secret);
        $secondSecret = bin2hex(random_bytes(32));
        $next = $this->requestBinding($this->customer->phone_normalized, $secondSecret);
        $this->resolve($next);
        self::assertNull($first->fresh()->revoked_at);
        $this->bindings->redeem($this->portal->code, $secondSecret);
        self::assertNotNull($first->fresh()->revoked_at);
        $this->denied(fn () => $this->bindings->card($this->portal->code, $this->secret), HttpException::class);
        self::assertSame($this->customer->id, $this->bindings->card($this->portal->code, $secondSecret)->loyalty_customer_id);
    }

    public function test_current_notice_is_required_on_submit_authorize_and_redeem(): void
    {
        $binding = $this->requestBinding();
        DB::table('legal_documents')->where('id', $this->notice->id)->update(['content' => 'Nueva versión ficticia']);
        $this->denied(fn () => $this->requestBinding());
        $this->denied(fn () => $this->resolve($binding));
        $current = $this->bindings->notice($this->org);
        $this->bindings->acknowledge($this->portal->code, $this->secret, $current);
        $this->resolve($binding);
        DB::table('legal_documents')->where('id', $this->notice->id)->update(['content' => 'Otro aviso ficticio']);
        $this->denied(fn () => $this->bindings->redeem($this->portal->code, $this->secret));
        $this->bindings->acknowledge($this->portal->code, $this->secret, $this->bindings->notice($this->org));
        self::assertSame('consumed', $this->bindings->redeem($this->portal->code, $this->secret)->status);
    }

    public function test_inactive_customer_is_not_reactivated(): void
    {
        $this->customer->update(['is_active' => false]);
        $binding = $this->requestBinding($this->customer->phone_normalized);
        self::assertSame('pending', $binding->status);
        $this->denied(fn () => $this->resolve($binding));
        self::assertFalse($this->customer->fresh()->is_active);
        self::assertSame(0, LoyaltyCard::count());
    }

    public function test_tenant_permissions_and_coverage_are_rechecked(): void
    {
        $binding = $this->requestBinding();
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $this->denied(fn () => $this->bindings->resolve($other->id, $binding->id, $this->admin, 'authorized', $binding->confirmation_number), ModelNotFoundException::class);
        foreach (['viewer', 'commercial', 'nonmember', 'inactive'] as $case) {
            $user = User::factory()->create();
            if ($case !== 'nonmember') {
                $this->org->users()->attach($user, ['role' => $case === 'viewer' ? 'organization_viewer' : 'organization_editor', 'is_active' => true]);
            }
            if ($case === 'commercial') {
                $user->forceFill(['internal_role' => 'commercial_executive'])->save();
            }
            if ($case === 'inactive') {
                $user->forceFill(['is_active' => false])->save();
            }
            $this->denied(fn () => $this->resolve($binding, $user), in_array($case, ['commercial', 'inactive']) ? HttpException::class : AuthorizationException::class);
        }
        $this->org->currentSubscription()->firstOrFail()->update(['status' => 'suspended']);
        $this->denied(fn () => $this->resolve($binding), AuthorizationException::class);
        self::assertSame('pending', $binding->fresh()->status);
    }

    public function test_browser_idempotency_frequency_and_personal_data_purge(): void
    {
        $key = (string) Str::uuid();
        $first = $this->requestBinding(null, null, $key);
        self::assertSame($first->id, $this->requestBinding(null, null, $key)->id);
        self::assertSame($first->id, $this->requestBinding()->id);
        for ($i = 0; $i < 3; $i++) {
            $b = $i === 0 ? $first : $this->requestBinding();
            $this->resolve($b, null, 'rejected');
        }
        $this->denied(fn () => $this->requestBinding());
        Carbon::setTestNow(now()->addDay()->addMinute());
        $this->bindings->maintain($this->org->id);
        self::assertNull($first->fresh()->proposed_name);
        self::assertNull($first->fresh()->proposed_phone);
        self::assertNull($first->fresh()->ip_hash);
        self::assertSame($this->admin->id, $first->fresh()->resolved_by);
        self::assertNotNull($first->fresh()->privacy_evidence);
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
                $worker = new Process([PHP_BINARY, base_path('tests/Support/loyalty-binding-worker.php')], base_path());
                $worker->setInput(json_encode($job + ['schema' => $this->schema, 'name' => $name, 'org' => $this->org->id, 'actor' => $this->admin->id, 'portal' => $this->portal->code]));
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

    public function test_concurrent_confirmations_and_redemptions_are_idempotent(): void
    {
        $b = $this->requestBinding();
        $job = ['action' => 'authorize', 'binding' => $b->id, 'code' => $b->confirmation_number];
        $r = $this->concurrent([$job, $job]);
        self::assertSame(['ok', 'ok'], array_column($r, 'result'));
        self::assertSame(2, LoyaltyCustomer::count());
        self::assertSame(1, LoyaltyCard::count());
        $job = ['action' => 'redeem', 'secret' => $this->secret];
        $r = $this->concurrent([$job, $job]);
        self::assertSame(['ok', 'ok'], array_column($r, 'result'));
        self::assertSame($r[0]['expires'], $r[1]['expires']);
        $this->noCredit();
    }

    public function test_concurrent_same_phone_creates_one_customer_and_card(): void
    {
        $a = $this->requestBinding();
        $b = $this->requestBinding(null, bin2hex(random_bytes(32)));
        $r = $this->concurrent([['action' => 'authorize', 'binding' => $a->id, 'code' => $a->confirmation_number], ['action' => 'authorize', 'binding' => $b->id, 'code' => $b->confirmation_number]]);
        self::assertSame(['ok', 'ok'], array_column($r, 'result'));
        self::assertSame(2, LoyaltyCustomer::count());
        self::assertSame(1, LoyaltyCard::count());
        self::assertSame($a->fresh()->loyalty_customer_id, $b->fresh()->loyalty_customer_id);
        self::assertEqualsCanonicalizing(['new', 'recovery'], [$a->fresh()->operation, $b->fresh()->operation]);
        $this->noCredit();
    }

    public function test_concurrent_last_commercial_slot_is_not_exceeded(): void
    {
        $rows = [];
        for ($i = 0; $i < 498; $i++) {
            $rows[] = ['organization_id' => $this->org->id, 'name' => 'Fixture', 'phone_normalized' => '100'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('loyalty_customers')->insert($rows);
        $a = $this->requestBinding('0000000042');
        $b = $this->requestBinding('0000000043', bin2hex(random_bytes(32)));
        self::assertSame(499, LoyaltyCustomer::count());
        $r = $this->concurrent([['action' => 'authorize', 'binding' => $a->id, 'code' => $a->confirmation_number], ['action' => 'authorize', 'binding' => $b->id, 'code' => $b->confirmation_number]]);
        self::assertEqualsCanonicalizing(['ok', 'rejected'], array_column($r, 'result'));
        self::assertSame(500, LoyaltyCustomer::count());
        self::assertSame(1, LoyaltyCard::count());
        $this->noCredit();
    }

    private array $browserCookies = [];

    private function http(string $method, string $suffix, string $secret, array $data = [])
    {
        app('auth')->forgetGuards();
        $session = app('session')->driver();
        $session->start();
        $session->save();
        $cookies = [];
        foreach ([config('session.cookie') => $session->getId(), 'loyalty_binding_'.$this->portal->id => $secret] as $name => $value) {
            $cookies[$name] = app('encrypter')->encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$value, false);
        }
        // This suite retains its binding focus; cookie verification itself is covered by the device suite.
        $proofName = 'acerca_loyalty_checked_'.$this->portal->id;
        $proof = json_encode(['org' => $this->org->id, 'until' => now()->addMinutes(10)->timestamp]);
        $cookies[$proofName] = app('encrypter')->encrypt(CookieValuePrefix::create($proofName, app('encrypter')->getKey()).$proof, false);
        $cookies = array_merge($cookies, $this->browserCookies[$secret] ?? []);
        $request = Request::create('/fidelizacion/negocio/'.$this->portal->code.'/'.$suffix, $method, $data, $cookies, [], ['HTTP_ACCEPT' => 'text/html']);
        $request->setLaravelSession($session);

        $response = app(Kernel::class)->handle($request);
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getExpiresTime() && $cookie->getExpiresTime() < time()) {
                unset($this->browserCookies[$secret][$cookie->getName()]);
            } else {
                $this->browserCookies[$secret][$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }

    public function test_public_http_uniformity_csrf_and_browser_isolation(): void
    {
        app()->instance('env', 'local');
        $first = $this->http('GET', 'registro', $this->secret);
        self::assertSame(200, $first->getStatusCode());
        self::assertStringContainsString('Solicitar registro', $first->getContent());
        $data = ['name' => 'Nombre propuesto', 'phone' => '0000000042', 'key' => (string) Str::uuid(), 'privacy_accepted' => '1', 'notice_version' => $this->notice->version];
        self::assertSame(419, $this->http('POST', 'registro', $this->secret, $data)->getStatusCode());
        $data['_token'] = session()->token();
        self::assertSame(302, $this->http('POST', 'registro', $this->secret, $data)->getStatusCode());
        $a = $this->http('GET', 'estado', $this->secret);
        $other = bin2hex(random_bytes(32));
        $this->http('GET', 'registro', $other);
        $data['phone'] = $this->customer->phone_normalized;
        $data['key'] = (string) Str::uuid();
        $data['_token'] = session()->token();
        self::assertSame(302, $this->http('POST', 'registro', $other, $data)->getStatusCode());
        $b = $this->http('GET', 'estado', $other);
        foreach ([$a, $b] as $response) {
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('Solicitud enviada', $response->getContent());
            self::assertStringNotContainsString('Ana', $response->getContent());
            self::assertStringNotContainsString('3312345678', $response->getContent());
            self::assertStringNotContainsString('Recuperación', $response->getContent());
        }
        $binding = $this->bindings->current($this->portal->code, $this->secret);
        $this->resolve($binding);
        self::assertSame(419, $this->http('POST', 'completar', $other, ['_token' => session()->token()])->getStatusCode());
        self::assertSame('authorized', $binding->fresh()->status);
        $this->http('GET', 'estado', $this->secret);
        self::assertSame(302, $this->http('POST', 'completar', $this->secret, ['_token' => session()->token()])->getStatusCode());
        self::assertSame('consumed', $binding->fresh()->status);
        self::assertSame(200, $this->http('GET', 'tarjeta', $this->secret)->getStatusCode());
        $this->noCredit();
        app()->instance('env', 'testing');
    }

    public function test_http_requires_explicit_consent_and_records_current_notice(): void
    {
        $this->http('GET', 'registro', $this->secret);
        $data = ['name' => 'Prueba', 'phone' => '0000000042', 'key' => (string) Str::uuid(), 'notice_version' => $this->notice->version, '_token' => session()->token()];
        $this->http('POST', 'registro', $this->secret, $data);
        self::assertSame(0, LoyaltyBinding::count());
        $data['privacy_accepted'] = '0';
        $this->http('POST', 'registro', $this->secret, $data);
        self::assertSame(0, LoyaltyBinding::count());
        $data['privacy_accepted'] = '1';
        $this->http('POST', 'registro', $this->secret, $data);
        $binding = LoyaltyBinding::firstOrFail();
        self::assertTrue($this->bindings->sameEvidence($this->notice->noticeEvidence(), $binding->privacy_evidence));
        self::assertSame('accepted_with_submission', $binding->privacy_history[0]['method']);
        self::assertNotEmpty($binding->privacy_history[0]['occurred_at']);
        $this->http('POST', 'registro', $this->secret, $data);
        self::assertSame(1, LoyaltyBinding::count());
        self::assertSame(1, LoyaltyCustomer::count());
        $this->noCredit();
    }

    public function test_http_rejects_notice_changed_during_registration_or_in_another_tab(): void
    {
        $this->http('GET', 'registro', $this->secret);
        $data = ['name' => 'Prueba', 'phone' => '0000000042', 'key' => (string) Str::uuid(), 'privacy_accepted' => '1', 'notice_version' => $this->notice->version, '_token' => session()->token()];
        DB::table('legal_documents')->where('id', $this->notice->id)->update(['version' => 2, 'content' => 'Aviso nuevo ficticio']);
        $this->http('POST', 'registro', $this->secret, $data);
        self::assertSame(0, LoyaltyBinding::count());
        $this->http('GET', 'registro', $this->secret);
        $data['_token'] = session()->token();
        $this->http('POST', 'registro', $this->secret, $data);
        self::assertSame(0, LoyaltyBinding::count());
        $data['notice_version'] = 2;
        $this->http('POST', 'registro', $this->secret, $data);
        self::assertSame(2, LoyaltyBinding::firstOrFail()->privacy_evidence['version']);
        $this->noCredit();
    }

    public function test_ip_and_organization_quotas_bound_pending_requests(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->requestBinding(null, bin2hex(random_bytes(32)));
        }
        $this->denied(fn () => $this->requestBinding(null, bin2hex(random_bytes(32))));
        $row = LoyaltyBinding::firstOrFail()->getAttributes();
        unset($row['id']);
        for ($i = 0; $i < 90; $i++) {
            $row['browser_hash'] = hash('sha256', random_bytes(32));
            $row['idempotency_key'] = (string) Str::uuid();
            $row['display_code'] = strtoupper(bin2hex(random_bytes(4)));
            DB::table('loyalty_bindings')->insert($row);
        }
        $this->denied(fn () => $this->bindings->request($this->portal->code, bin2hex(random_bytes(32)), '127.0.0.2', (string) Str::uuid(), 'Propuesto', '0000000042', $this->notice->noticeEvidence()));
        self::assertSame(100, LoyaltyBinding::count());
        self::assertSame(1, LoyaltyCustomer::count());
        $this->noCredit();
    }

    public function test_admin_panel_requires_recovery_permission_and_explicit_confirmation(): void
    {
        $binding = $this->requestBinding($this->customer->phone_normalized);
        $path = '/admin/loyalty/bindings?organization_id='.$this->org->id;
        $response = $this->httpAdmin($this->user, 'GET', $path);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Requiere administrador', $response->getContent());
        $post = '/admin/loyalty/bindings/'.$binding->id.'/resolve';
        $data = ['organization_id' => $this->org->id, 'decision' => 'authorized', 'confirmed' => 1, 'recovery' => 1];
        self::assertSame(403, $this->httpAdmin($this->user, 'POST', $post, $data)->getStatusCode());
        self::assertSame(200, $this->httpAdmin($this->admin, 'GET', $path)->getStatusCode());
        $invalid = $data;
        unset($invalid['recovery']);
        self::assertSame(302, $this->httpAdmin($this->admin, 'POST', $post, $invalid)->getStatusCode());
        self::assertSame('pending', $binding->fresh()->status);
        self::assertSame(302, $this->httpAdmin($this->admin, 'POST', $post, $data)->getStatusCode());
        self::assertSame('authorized', $binding->fresh()->status);
        $this->noCredit();
    }

    public function test_staff_confirmation_requires_explicit_action_and_is_idempotent(): void
    {
        $b = $this->requestBinding();
        $post = '/admin/loyalty/bindings/'.$b->id.'/resolve';
        $data = ['organization_id' => $this->org->id, 'decision' => 'authorized'];
        $this->httpAdmin($this->admin, 'POST', $post, $data);
        self::assertSame('pending', $b->fresh()->status);
        $data['confirmed'] = 1;
        $this->httpAdmin($this->admin, 'POST', $post, $data);
        self::assertSame('authorized', $b->fresh()->status);
        $customer = $b->fresh()->loyalty_customer_id;
        $this->httpAdmin($this->admin, 'POST', $post, $data);
        self::assertSame($customer, $b->fresh()->loyalty_customer_id);
        $this->noCredit();
    }

    public function test_challenges_preserve_two_digits_distinct_options_and_random_positions(): void
    {
        $positions = [];
        $leadingZero = false;
        for ($i = 0; $i < 300; $i++) {
            $c = $this->bindings->challenge();
            self::assertMatchesRegularExpression('/\A[0-9]{2}\z/', $c['confirmation_number']);
            self::assertCount(3, array_unique($c['confirmation_options']));
            foreach ($c['confirmation_options'] as $option) {
                self::assertIsString($option);
                self::assertMatchesRegularExpression('/\A[0-9]{2}\z/', $option);
            }
            $positions[array_search($c['confirmation_number'], $c['confirmation_options'], true)] = true;
            $leadingZero = $leadingZero || str_starts_with($c['confirmation_number'], '0');
        }
        self::assertCount(3, $positions);
        self::assertTrue($leadingZero);
    }

    public function test_wrong_selection_closes_request_and_all_other_options_cannot_be_tried(): void
    {
        $b = $this->requestBinding();
        $wrong = array_values(array_diff($b->confirmation_options, [$b->confirmation_number]))[0];
        $r = $this->bindings->resolve($this->org->id, $b->id, $this->admin, 'authorized', $wrong);
        self::assertSame('rejected', $r->status);
        self::assertNotNull($r->confirmation_failed_at);
        foreach ($b->confirmation_options as $option) {
            $this->denied(fn () => $this->bindings->resolve($this->org->id, $b->id, $this->admin, 'authorized', $option));
        }
        $this->denied(fn () => $this->bindings->redeem($this->portal->code, $this->secret));
        $this->denied(fn () => $this->bindings->redeem($this->portal->code, $b->confirmation_number), HttpException::class);
        self::assertSame(1, LoyaltyCustomer::count());
        self::assertSame(0, LoyaltyCard::count());
        $this->noCredit();
    }

    public function test_single_confirmation_replaces_numeric_options_for_existing_requests(): void
    {
        app('url')->forceRootUrl('http://localhost');
        $b = $this->requestBinding();
        $b->forceFill(['confirmation_number' => '00', 'confirmation_options' => ['42', '00', '97']])->save();
        $response = $this->httpAdmin($this->admin, 'GET', '/admin/loyalty/bindings?organization_id='.$this->org->id);
        self::assertSame(200, $response->getStatusCode());
        $html = $response->getContent();
        self::assertStringContainsString('Confirmar', $html);
        self::assertStringNotContainsString('name="selection"', $html);
        self::assertStringNotContainsString($b->display_code, $html);
        self::assertStringNotContainsString('confirmation_number', $html);
        self::assertStringNotContainsString('name="code"', $html);
        self::assertArrayNotHasKey('confirmation_number', $b->toArray());
        app(OrganizationContext::class)->clear();
        self::assertStringNotContainsString('<div class="binding-code">00</div>', $this->http('GET', 'estado', $this->secret)->getContent());
        self::assertSame('authorized', $this->resolve($b)->status);
        $this->noCredit();
    }

    public function test_concurrent_wrong_and_correct_choices_cannot_reverse_the_first_resolution(): void
    {
        $b = $this->requestBinding();
        $wrong = array_values(array_diff($b->confirmation_options, [$b->confirmation_number]))[0];
        $results = $this->concurrent([
            ['action' => 'authorize', 'binding' => $b->id, 'code' => $wrong],
            ['action' => 'authorize', 'binding' => $b->id, 'code' => $b->confirmation_number],
        ]);
        self::assertCount(2, $results);
        $b->refresh();
        self::assertContains($b->status, ['authorized', 'rejected']);
        self::assertSame($b->status === 'authorized' ? 2 : 1, LoyaltyCustomer::count());
        self::assertSame($b->status === 'authorized' ? 1 : 0, LoyaltyCard::count());
        if ($b->status === 'rejected') {
            self::assertNotNull($b->confirmation_failed_at);
            $this->denied(fn () => $this->bindings->redeem($this->portal->code, $this->secret));
        }
        $this->noCredit();
    }

    public function test_scheduled_cleanup_works_without_panel_activity_and_is_idempotent(): void
    {
        $pending = $this->requestBinding();
        $rejected = $this->requestBinding(null, bin2hex(random_bytes(32)));
        $this->resolve($rejected, null, 'rejected');
        $this->org->update(['is_active' => false]);
        Carbon::setTestNow(now()->addDay()->addMinute());
        self::assertSame(0, Artisan::call('loyalty:purge-bindings'));
        self::assertSame('expired', $pending->fresh()->status);
        foreach ([$pending, $rejected] as $b) {
            $b->refresh();
            self::assertNull($b->proposed_name);
            self::assertNull($b->proposed_phone);
            self::assertNull($b->ip_hash);
            self::assertNotNull($b->purged_at);
            self::assertNotNull($b->privacy_evidence);
        }
        $before = $rejected->fresh()->getAttributes();
        self::assertSame(0, Artisan::call('loyalty:purge-bindings'));
        self::assertSame($before, $rejected->fresh()->getAttributes());
        $this->noCredit();
    }

    public function test_recovery_and_wrong_selection_preserve_existing_visits_and_rewards(): void
    {
        $operations = app(\App\Services\LoyaltyOperations::class);
        $first = $operations->visit($this->org->id, $this->customer->id, $this->admin->id, (string) Str::uuid());
        $operations->visit($this->org->id, $this->customer->id, $this->admin->id, (string) Str::uuid(), $first->id);
        self::assertSame(2, LoyaltyVisit::count());
        self::assertSame(1, LoyaltyReward::count());
        $before = [];
        foreach (['loyalty_customers', 'loyalty_cards', 'loyalty_visits', 'loyalty_rewards'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $b = $this->requestBinding($this->customer->phone_normalized);
        $wrong = array_values(array_diff($b->confirmation_options, [$b->confirmation_number]))[0];
        self::assertSame('rejected', $this->bindings->resolve($this->org->id, $b->id, $this->admin, 'authorized', $wrong, true)->status);
        $next = $this->requestBinding($this->customer->phone_normalized);
        $this->resolve($next);
        $this->bindings->redeem($this->portal->code, $this->secret);
        foreach ($before as $table => $rows) {
            self::assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson());
        }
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

    public function test_consumer_binding_poll_is_scoped_read_only_and_preserves_secure_redemption(): void
    {
        app('url')->forceRootUrl('http://localhost');
        $binding = $this->requestBinding();
        $poll = fn () => $this->http('GET', 'estado', $this->secret, ['_poll' => 1]);
        self::assertSame(['id' => $binding->id, 'status' => 'pending'], json_decode($poll()->getContent(), true));
        self::assertSame(404, $this->http('GET', 'estado', bin2hex(random_bytes(32)), ['_poll' => 1])->getStatusCode());
        $before = $binding->fresh()->getAttributes();
        Carbon::setTestNow($binding->expires_at);
        self::assertSame('expired', json_decode($poll()->getContent(), true)['status']);
        self::assertSame($before, $binding->fresh()->getAttributes());
        Carbon::setTestNow();
        $this->resolve($binding);
        self::assertSame('authorized', json_decode($poll()->getContent(), true)['status']);
        self::assertSame('authorized', $binding->fresh()->status);
        $page = $this->http('GET', 'estado', $this->secret);
        self::assertStringContainsString('Completar acceso', $page->getContent());
        self::assertSame(302, $this->http('POST', 'completar', $this->secret, ['_token' => session()->token()])->getStatusCode());
        self::assertSame('consumed', $binding->fresh()->status);
        $this->noCredit();
    }

    public function test_consumer_binding_poll_reports_rejection_without_personal_data(): void
    {
        $binding = $this->requestBinding();
        $this->bindings->resolve($this->org->id, $binding->id, $this->admin, 'rejected', '');
        $response = $this->http('GET', 'estado', $this->secret, ['_poll' => 1]);
        self::assertSame(['id' => $binding->id, 'status' => 'rejected'], json_decode($response->getContent(), true));
        $this->noCredit();
    }
}
