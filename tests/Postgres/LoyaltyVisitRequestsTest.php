<?php

namespace Tests\Postgres;

use App\Exceptions\RecentLoyaltyVisit;
use App\Models\CommercialSolution;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyVisit;
use App\Models\LoyaltyVisitRequest;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\CommercialCapabilities;
use App\Services\LoyaltyOperations;
use App\Services\LoyaltyVisitRequests;
use App\Tenancy\OrganizationContext;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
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

class LoyaltyVisitRequestsTest extends TestCase
{
    private string $schema;

    private Organization $org;

    private LoyaltyCustomer $customer;

    private User $user;

    private LoyaltyVisitRequests $service;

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
        $this->service = app(LoyaltyVisitRequests::class);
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

    private function create(?string $key = null): LoyaltyVisitRequest
    {
        return $this->service->createForVerifiedCustomer($this->org->id, $this->customer, $key ?? (string) Str::uuid());
    }

    private function denied(callable $operation, string $class = ValidationException::class): void
    {
        $caught = null;
        try {
            $operation();
        } catch (\Throwable $error) {
            $caught = $error;
        }
        self::assertNotNull($caught, 'Expected rejection: '.$class);
        self::assertInstanceOf($class, $caught);
    }

    public function test_creation_is_pending_has_ten_minutes_and_no_visits_or_rewards(): void
    {
        $key = (string) Str::uuid();
        $request = $this->create($key);
        self::assertSame('pending', $request->status);
        self::assertEquals($request->created_at->copy()->addMinutes(10), $request->expires_at);
        self::assertSame(0, LoyaltyVisit::count());
        self::assertSame(0, LoyaltyReward::count());
        self::assertSame(0, LoyaltyCard::count());
        self::assertSame($request->id, $this->create(strtoupper($key))->id);
        $this->denied(fn () => $this->create());
        self::assertSame(1, LoyaltyVisitRequest::count());
        self::assertArrayNotHasKey('visit_key', $request->toArray());
        self::assertNotSame($key, $request->visit_key);
    }

    public function test_approval_replay_keeps_one_visit_and_original_resolver(): void
    {
        $request = $this->create();
        $approved = $this->service->approve($this->org->id, $request->id, $this->user);
        self::assertSame('approved', $approved->status);
        self::assertSame($this->user->id, $approved->resolved_by);
        self::assertNotNull($approved->resolved_at);
        self::assertSame($this->user->id, $approved->visit->recorded_by);
        self::assertSame($approved->loyalty_visit_id, $this->service->approve($this->org->id, $request->id, $this->user)->loyalty_visit_id);
        self::assertSame(1, LoyaltyVisit::count());
        self::assertSame(1, LoyaltyCard::firstOrFail()->visits_count);
        $this->denied(fn () => $this->service->reject($this->org->id, $request->id, $this->user));
        self::assertSame($request->id, $this->create($request->idempotency_key)->id);
    }

    public function test_rejection_is_terminal_and_creates_no_visit(): void
    {
        $request = $this->create();
        $result = $this->service->reject($this->org->id, $request->id, $this->user);
        self::assertSame('rejected', $result->status);
        self::assertSame($this->user->id, $result->resolved_by);
        self::assertEquals($result->resolved_at, $this->service->reject($this->org->id, $request->id, $this->user)->resolved_at);
        $this->denied(fn () => $this->service->approve($this->org->id, $request->id, $this->user));
        self::assertSame(0, LoyaltyVisit::count());
        self::assertSame(0, LoyaltyReward::count());
    }

    public function test_expiration_boundary_persists_and_does_not_resurrect(): void
    {
        Carbon::setTestNow(now()->startOfSecond());
        $request = $this->create();
        Carbon::setTestNow($request->expires_at);
        $expired = $this->service->approve($this->org->id, $request->id, $this->user);
        self::assertSame('expired', $expired->status);
        self::assertSame('expired', $request->fresh()->status);
        self::assertNull($expired->resolved_by);
        self::assertSame(0, LoyaltyVisit::count());
        self::assertSame('expired', $this->create($request->idempotency_key)->status);
        $new = $this->create();
        self::assertNotSame($request->id, $new->id);
        self::assertSame(2, LoyaltyVisitRequest::count());
        Carbon::setTestNow($new->expires_at->subSecond());
        self::assertSame('approved', $this->service->approve($this->org->id, $new->id, $this->user)->status);
    }

    public function test_expiration_sweep_is_idempotent(): void
    {
        $request = $this->create();
        Carbon::setTestNow($request->expires_at);
        self::assertSame(1, $this->service->expireForOrganization($this->org->id));
        self::assertSame(0, $this->service->expireForOrganization($this->org->id));
        self::assertSame('expired', $request->fresh()->status);
        self::assertSame('expired', $this->service->reject($this->org->id, $request->id, $this->user)->status);
    }

    public function test_frequency_limit_and_key_ownership(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $request = $this->create();
            $this->service->reject($this->org->id, $request->id, $this->user);
        }
        $this->denied(fn () => $this->create());
        self::assertSame($request->id, $this->create($request->idempotency_key)->id);
        $another = LoyaltyCustomer::create(['organization_id' => $this->org->id, 'name' => 'Otra', 'phone_normalized' => '3312345679']);
        $this->denied(fn () => $this->service->createForVerifiedCustomer($this->org->id, $another, $request->idempotency_key));
        $this->denied(fn () => $this->create(str_repeat('a', 64)));
        self::assertSame(3, LoyaltyVisitRequest::count());
    }

    public function test_tenant_isolation_for_creation_resolution_and_database_fk(): void
    {
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $customer = LoyaltyCustomer::create(['organization_id' => $other->id, 'name' => 'Otra', 'phone_normalized' => '3312345678']);
        $this->denied(fn () => $this->service->createForVerifiedCustomer($this->org->id, $customer, (string) Str::uuid()), ModelNotFoundException::class);
        $request = $this->create();
        $this->denied(fn () => $this->service->approve($other->id, $request->id, $this->user), ModelNotFoundException::class);
        $this->denied(fn () => DB::transaction(fn () => DB::table('loyalty_visit_requests')->where('id', $request->id)->update(['loyalty_customer_id' => $customer->id])), QueryException::class);
        self::assertSame('pending', $request->fresh()->status);
    }

    public function test_fresh_permissions_reject_viewer_inactive_nonmember_and_commercial_staff(): void
    {
        $request = $this->create();
        foreach (['viewer', 'inactive_membership', 'nonmember', 'commercial', 'inactive_user', 'activation_pending'] as $case) {
            $user = User::factory()->create();
            if ($case !== 'nonmember') {
                $this->org->users()->attach($user, ['role' => $case === 'viewer' ? 'organization_viewer' : 'organization_admin', 'is_active' => $case !== 'inactive_membership']);
            }
            if ($case === 'commercial') {
                $user->forceFill(['internal_role' => 'commercial_executive'])->save();
            }
            if ($case === 'inactive_user') {
                $user->forceFill(['is_active' => false])->save();
            }
            if ($case === 'activation_pending') {
                $user->forceFill(['activation_pending' => true])->save();
            }
            foreach (['approve', 'reject'] as $action) {
                $this->denied(fn () => $this->service->$action($this->org->id, $request->id, $user), in_array($case, ['viewer', 'inactive_membership', 'nonmember']) ? AuthorizationException::class : HttpException::class);
            }
        }
        $this->org->users()->updateExistingPivot($this->user->id, ['is_active' => false]);
        $this->denied(fn () => $this->service->approve($this->org->id, $request->id, $this->user), AuthorizationException::class);
        self::assertSame(0, LoyaltyVisit::count());
    }

    public function test_contract_module_capacity_and_consumer_are_rechecked(): void
    {
        $request = $this->create();
        $subscription = $this->org->currentSubscription()->firstOrFail();
        $solution = $subscription->solutions()->firstOrFail();
        foreach (['suspended', 'unconfirmed', 'module', 'capacity', 'organization', 'customer'] as $case) {
            DB::beginTransaction();
            try {
                match ($case) {
                    'suspended' => $subscription->update(['status' => 'suspended']),
                    'unconfirmed' => $subscription->forceFill(['commercial_terms_confirmed_at' => null])->save(),
                    'module' => DB::table('subscription_solutions')->where('id', $solution->id)->delete(),
                    'capacity' => $solution->update(['limits' => []]),
                    'organization' => $this->org->update(['is_active' => false]),
                    'customer' => $this->customer->update(['is_active' => false]),
                };
                $validation = in_array($case, ['capacity', 'customer']);
                $class = $validation ? ValidationException::class : (in_array($case, ['suspended', 'organization'])
                    ? AuthorizationException::class : HttpException::class);
                $this->denied(fn () => $this->service->approve($this->org->id, $request->id, $this->user), $class);
                $this->denied(fn () => $this->create(), $validation ? ValidationException::class : HttpException::class);
            } finally {
                DB::rollBack();
                $subscription->refresh();
                $solution->refresh();
                $this->org->refresh();
                $this->customer->refresh();
            }
        }
        self::assertSame(0, LoyaltyVisit::count());
        self::assertSame('pending', $request->fresh()->status);
    }

    public function test_manual_registration_recent_visit_confirmation_rewards_and_replay(): void
    {
        $manualKey = (string) Str::uuid();
        $manual = app(LoyaltyOperations::class)->visit($this->org->id, $this->customer->id, $this->user->id, $manualKey);
        $request = $this->create($manualKey); // Caller keys cannot alias an existing manual visit.
        $this->denied(fn () => $this->service->approve($this->org->id, $request->id, $this->user), RecentLoyaltyVisit::class);
        self::assertSame('pending', $request->fresh()->status);
        self::assertSame(1, LoyaltyVisit::count());
        $approved = $this->service->approve($this->org->id, $request->id, $this->user, $manual->id);
        self::assertSame(2, LoyaltyVisit::count());
        self::assertSame(1, LoyaltyReward::count());
        self::assertSame('Premio original', $approved->visit->reward->description_snapshot);
        $this->service->approve($this->org->id, $request->id, $this->user);
        self::assertSame(1, LoyaltyReward::count());
        $reward = $approved->visit->reward;
        app(LoyaltyOperations::class)->redeem($this->org->id, $this->customer->id, $reward->id, $this->user->id, (string) Str::uuid());
        $this->service->approve($this->org->id, $request->id, $this->user);
        self::assertNotNull($reward->fresh()->redeemed_at);
        self::assertSame(2, LoyaltyVisit::count());
    }

    public function test_parallel_approvals_credit_once(): void
    {
        Carbon::setTestNow(now()->subMinutes(6));
        app(LoyaltyOperations::class)->visit($this->org->id, $this->customer->id, $this->user->id, (string) Str::uuid());
        Carbon::setTestNow();
        $request = $this->create();
        $results = $this->contend(['approve', 'approve'], $request);
        self::assertSame(['ok', 'ok'], array_column($results, 'result'));
        self::assertSame($results[0]['visit'], $results[1]['visit']);
        self::assertSame(2, LoyaltyVisit::count());
        self::assertSame(1, LoyaltyReward::count());
        self::assertSame(2, LoyaltyCard::firstOrFail()->visits_count);
        self::assertSame('approved', $request->fresh()->status);
    }

    public function test_parallel_approval_and_rejection_have_one_winner(): void
    {
        $request = $this->create();
        $results = $this->contend(['approve', 'reject'], $request);
        $statuses = array_column($results, 'result');
        sort($statuses);
        self::assertSame(['ok', 'rejected'], $statuses);
        $request->refresh();
        self::assertContains($request->status, ['approved', 'rejected']);
        self::assertSame($request->status === 'approved' ? 1 : 0, LoyaltyVisit::count());
        self::assertSame(0, LoyaltyReward::count());
    }

    public function test_parallel_creations_enforce_one_pending_and_same_key_replay(): void
    {
        $results = $this->contend(['create', 'create']);
        $statuses = array_column($results, 'result');
        sort($statuses);
        self::assertSame(['ok', 'rejected'], $statuses);
        self::assertSame(1, LoyaltyVisitRequest::count());
        $this->service->reject($this->org->id, LoyaltyVisitRequest::firstOrFail()->id, $this->user);
        $key = (string) Str::uuid();
        $results = $this->contend(['create', 'create'], null, [$key, $key]);
        self::assertSame(['ok', 'ok'], array_column($results, 'result'));
        self::assertSame($results[0]['id'], $results[1]['id']);
        self::assertSame(1, LoyaltyVisitRequest::where('status', 'pending')->count());
        self::assertSame(0, LoyaltyVisit::count());
    }

    public function test_database_rejects_duplicate_pending_and_incomplete_terminal_states(): void
    {
        $request = $this->create();
        $row = $request->getAttributes();
        unset($row['id']);
        $row['idempotency_key'] = (string) Str::uuid();
        $row['visit_key'] = (string) Str::uuid();
        $this->denied(fn () => DB::transaction(fn () => DB::table('loyalty_visit_requests')->insert($row)), QueryException::class);
        foreach ([
            ['status' => 'unknown'],
            ['status' => 'expired', 'resolved_at' => null],
            ['status' => 'rejected', 'resolved_by' => $this->user->id, 'resolved_at' => null],
            ['status' => 'approved', 'resolved_by' => $this->user->id, 'resolved_at' => now()],
        ] as $invalid) {
            $this->denied(fn () => DB::transaction(fn () => DB::table('loyalty_visit_requests')->where('id', $request->id)->update($invalid)), QueryException::class);
        }
        self::assertSame('pending', $request->fresh()->status);
    }

    public function test_existing_consumer_can_request_at_full_capacity(): void
    {
        $rows = [];
        for ($i = 0; $i < 499; $i++) {
            $rows[] = ['organization_id' => $this->org->id, 'name' => 'Fixture '.$i,
                'phone_normalized' => str_pad((string) $i, 10, '0', STR_PAD_LEFT), 'is_active' => true,
                'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('loyalty_customers')->insert($rows);
        self::assertSame(500, LoyaltyCustomer::count());
        $request = $this->create();
        self::assertSame('approved', $this->service->approve($this->org->id, $request->id, $this->user)->status);
    }

    public function test_expiration_is_checked_after_waiting_for_the_organization_lock(): void
    {
        $request = $this->create();
        DB::table('loyalty_visit_requests')->where('id', $request->id)->update([
            'created_at' => now()->startOfSecond()->subMinutes(10)->addSeconds(2),
            'expires_at' => now()->startOfSecond()->addSeconds(2),
        ]);
        $results = $this->contend(['approve', 'reject'], $request, [], true);
        self::assertSame(['expired', 'expired'], array_column($results, 'status'));
        self::assertSame('expired', $request->fresh()->status);
        self::assertSame(0, LoyaltyVisit::count());
    }

    private function httpAs(User $user, string $method, string $path, array $data = [])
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

    public function test_requests_http_forms_history_confirmation_and_idempotency(): void
    {
        $request = $this->create();
        $path = '/admin/loyalty/requests?organization_id='.$this->org->id;
        $response = $this->httpAs($this->user, 'GET', $path);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Ana', $response->getContent());
        self::assertStringContainsString('confirm_reject', $response->getContent());
        $post = '/admin/loyalty/requests/'.$request->id;
        $response = $this->httpAs($this->user, 'POST', $post.'/reject', ['organization_id' => $this->org->id]);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('pending', $request->fresh()->status, 'Missing explicit confirmation must not reject.');
        $response = $this->httpAs($this->user, 'POST', $post.'/approve', ['organization_id' => $this->org->id, 'history_page' => 2]);
        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('history_page=2', $response->headers->get('Location'), json_encode(session('errors')?->all()));
        self::assertSame('approved', $request->fresh()->status);
        $this->httpAs($this->user, 'POST', $post.'/approve', ['organization_id' => $this->org->id]);
        self::assertSame(1, LoyaltyVisit::count());
        $next = $this->create();
        $this->httpAs($this->user, 'POST', '/admin/loyalty/requests/'.$next->id.'/approve', ['organization_id' => $this->org->id]);
        self::assertSame('pending', $next->fresh()->status);
        self::assertNotNull(session('loyalty_request_recent'));
        $visit = LoyaltyVisit::firstOrFail();
        $this->httpAs($this->user, 'POST', '/admin/loyalty/requests/'.$next->id.'/approve', ['organization_id' => $this->org->id, 'confirmed_visit_id' => $visit->id]);
        self::assertSame('pending', $next->fresh()->status);
        $this->httpAs($this->user, 'POST', '/admin/loyalty/requests/'.$next->id.'/approve', ['organization_id' => $this->org->id, 'confirmed_visit_id' => $visit->id, 'confirm_recent' => 1]);
        self::assertSame('approved', $next->fresh()->status);
        self::assertSame(1, LoyaltyReward::count());
        $third = $this->create();
        $this->httpAs($this->user, 'POST', '/admin/loyalty/requests/'.$third->id.'/reject', ['organization_id' => $this->org->id, 'confirm_reject' => 1]);
        self::assertSame('rejected', $third->fresh()->status);
        self::assertSame(2, LoyaltyVisit::count());
        $response = $this->httpAs($this->user, 'GET', $path);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Aprobada', $response->getContent());
        self::assertStringContainsString('Rechazada', $response->getContent());
        self::assertStringContainsString('Ver tarjeta', $response->getContent());
    }

    public function test_requests_http_expiration_and_tenant_permissions(): void
    {
        $request = $this->create();
        Carbon::setTestNow($request->expires_at);
        $path = '/admin/loyalty/requests?organization_id='.$this->org->id;
        self::assertSame(200, $this->httpAs($this->user, 'GET', $path)->getStatusCode());
        self::assertSame('pending', $request->fresh()->status, 'GET must only project expiration.');
        self::assertStringContainsString('Vencida', $this->httpAs($this->user, 'GET', $path)->getContent());
        self::assertSame(0, LoyaltyVisit::count());
        $viewer = User::factory()->create();
        $this->org->users()->attach($viewer, ['role' => 'organization_viewer', 'is_active' => true]);
        $response = $this->httpAs($viewer, 'GET', $path);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(403, $this->httpAs($viewer, 'POST', '/admin/loyalty/requests/'.$request->id.'/approve', ['organization_id' => $this->org->id])->getStatusCode());
        $other = Organization::create(['name' => 'Otra empresa', 'slug' => 'other-http']);
        self::assertSame(403, $this->httpAs($this->user, 'GET', '/admin/loyalty/requests?organization_id='.$other->id)->getStatusCode());
    }

    public function test_demo_http_fails_closed_and_only_accepts_allowlisted_fixtures(): void
    {
        $this->customer->update(['name' => 'Consumidor ficticio 1', 'phone_normalized' => '0000000001']);
        $path = '/admin/loyalty/requests/demo';
        $data = ['organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'idempotency_key' => (string) Str::uuid()];
        config(['loyalty.demo_requests.enabled' => true, 'loyalty.demo_requests.customers' => $this->org->id.':'.$this->customer->id]);
        // Neither testing nor production may use this endpoint.
        foreach (['testing', 'production'] as $environment) {
            app()->instance('env', $environment);
            self::assertSame(404, $this->httpAs($this->user, 'POST', $path, $data)->getStatusCode());
        }
        app()->instance('env', 'local');
        // The HTTP kernel enforces CSRF in local; supply the actual session token.
        $data['_token'] = app('session')->driver()->token();
        config(['loyalty.demo_requests.enabled' => false]);
        self::assertSame(404, $this->httpAs($this->user, 'POST', $path, $data)->getStatusCode());
        config(['loyalty.demo_requests.enabled' => true, 'loyalty.demo_requests.customers' => '']);
        self::assertSame(404, $this->httpAs($this->user, 'POST', $path, $data)->getStatusCode());
        config(['loyalty.demo_requests.customers' => $this->org->id.':'.$this->customer->id]);
        $other = Organization::create(['name' => 'Other selected organization', 'slug' => 'demo-other']);
        $other->users()->attach($this->user, ['role' => 'organization_admin', 'is_active' => true]);
        session()->put('organization_id', $other->id);
        session()->save();
        self::assertSame(404, $this->httpAs($this->user, 'POST', $path, $data)->getStatusCode());
        self::assertSame(0, LoyaltyVisitRequest::count());
        session()->put('organization_id', $this->org->id);
        session()->save();
        $response = $this->httpAs($this->user, 'POST', $path, $data);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame(1, LoyaltyVisitRequest::count());
        self::assertSame(0, LoyaltyVisit::count());
        self::assertSame(302, $this->httpAs($this->user, 'POST', $path, $data)->getStatusCode());
        self::assertSame(1, LoyaltyVisitRequest::count());
        $viewer = User::factory()->create();
        $this->org->users()->attach($viewer, ['role' => 'organization_viewer', 'is_active' => true]);
        self::assertSame(404, $this->httpAs($viewer, 'POST', $path, $data)->getStatusCode());
        $data['customer_id'] = 999999;
        self::assertSame(404, $this->httpAs($this->user, 'POST', $path, $data)->getStatusCode());
        app()->instance('env', 'testing');
    }

    private function contend(array $actions, ?LoyaltyVisitRequest $request = null, array $keys = [], bool $waitForExpiration = false): array
    {
        $workers = [];
        $names = [];
        try {
            DB::beginTransaction();
            Organization::whereKey($this->org->id)->lockForUpdate()->firstOrFail();
            foreach ($actions as $i => $action) {
                $names[] = $name = $this->schema.'_worker_'.$i;
                $worker = new Process([PHP_BINARY, base_path('tests/Support/loyalty-request-worker.php')], base_path());
                $worker->setInput(json_encode(['schema' => $this->schema, 'name' => $name, 'action' => $action,
                    'org' => $this->org->id, 'customer' => $this->customer->id, 'user' => $this->user->id,
                    'request' => $request?->id, 'key' => $keys[$i] ?? (string) Str::uuid()], JSON_THROW_ON_ERROR));
                $worker->setTimeout(40)->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true) + 25;
            $waiting = 0;
            do {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = (int) DB::selectOne("SELECT count(*) AS n FROM pg_stat_activity WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'", $names)->n;
                if ($waiting < 2) {
                    usleep(50000);
                }
            } while ($waiting < 2 && microtime(true) < $deadline);
            self::assertSame(2, $waiting, 'Both independent PostgreSQL sessions must actually wait on locks.');
            if ($waitForExpiration) {
                usleep(2200000);
            }
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                self::assertSame(0, $worker->wait(), $worker->getErrorOutput().' '.$worker->getOutput());
                $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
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
}
