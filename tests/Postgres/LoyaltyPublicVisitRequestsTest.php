<?php

namespace Tests\Postgres;

use App\Models\CommercialSolution;
use App\Models\LoyaltyVisitRequest;
use App\Services\LoyaltyPublicVisitRequests;
use App\Services\LoyaltyVisitRequests;
use App\Exceptions\RecentLoyaltyVisit;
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

class LoyaltyPublicVisitRequestsTest extends TestCase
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
                $worker = new Process([PHP_BINARY, base_path('tests/Support/loyalty-public-visit-worker.php')], base_path());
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

    private array $jar = [];

    private function web(string $method, string $suffix, array $data = [], bool $drop = false)
    {
        app('auth')->forgetGuards();
        app(OrganizationContext::class)->clear();
        $r = Request::create('http://localhost/fidelizacion/negocio/'.$this->portal->code.'/'.$suffix, $method, $data, $drop ? [] : $this->jar, [], ['HTTP_ACCEPT' => isset($data['_poll']) ? 'application/json' : 'text/html']);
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


    private function loginDevice(): array
    {
        [$d, $c] = $this->issued();
        $name = 'acerca_loyalty_device_'.$this->portal->id;
        $this->jar[$name] = app('encrypter')->encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$c['token'], false);
        return [$d, $c];
    }

    public function test_public_http_create_replay_and_approval_refresh_existing_card(): void
    {
        [$d, $c] = $this->loginDevice();
        self::assertStringContainsString('Solicitar visita', $this->web('GET', 'tarjeta')->getContent());
        $key = (string) Str::uuid();
        $data = ['key' => $key, 'organization_id' => 999, 'customer_id' => 999];
        self::assertSame(302, $this->web('POST', 'visitas', $data)->getStatusCode());
        $r = LoyaltyVisitRequest::firstOrFail();
        self::assertSame($this->org->id, $r->organization_id);
        self::assertSame($this->customer->id, $r->loyalty_customer_id);
        self::assertEquals($r->created_at->addMinutes(10), $r->expires_at);
        $this->noCredit();
        // Lost POST response: the same key returns the same request; a fresh GET recovers it.
        self::assertSame(302, $this->web('POST', 'visitas', $data)->getStatusCode());
        self::assertSame(302, $this->web('POST', 'visitas', ['key' => (string) Str::uuid()])->getStatusCode());
        self::assertSame(1, LoyaltyVisitRequest::count());
        self::assertStringContainsString('Pendiente de aprobación', $this->web('GET', 'visitas')->getContent());
        $this->noCredit();
        $ops = app(LoyaltyVisitRequests::class);
        $ops->approve($this->org->id, $r->id, $this->admin);
        $ops->approve($this->org->id, $r->id, $this->admin);
        for ($i=0; $i<2; $i++) {
            $response = $this->web('GET', 'visitas/'.$r->id);
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('¡Visita registrada!', $response->getContent());
            self::assertStringContainsString('1 de 2 visitas', $response->getContent());
        }
        self::assertSame(1, LoyaltyVisit::count());
        self::assertSame(0, LoyaltyReward::count());
    }

    public function test_invalid_credentials_cannot_create_or_read(): void
    {
        [$d, $c] = $this->loginDevice();
        $valid = $this->jar;
        foreach (['absent', 'expired', 'revoked'] as $case) {
            DB::beginTransaction();
            $this->jar = $case === 'absent' ? [] : $valid;
            if ($case === 'expired') Carbon::setTestNow($d->expires_at);
            if ($case === 'revoked') $d->forceFill(['revoked_at' => now()])->save();
            self::assertSame(403, $this->web('POST', 'visitas', ['key' => (string) Str::uuid()])->getStatusCode());
            self::assertSame(403, $this->web('GET', 'visitas')->getStatusCode());
            DB::rollBack(); Carbon::setTestNow();
        }
        self::assertSame(0, LoyaltyVisitRequest::count()); $this->noCredit();
    }

    public function test_commercial_customer_portal_and_privacy_are_rechecked(): void
    {
        [$d, $c] = $this->loginDevice();
        foreach (['contract', 'module', 'customer', 'portal', 'privacy'] as $case) {
            DB::beginTransaction();
            if ($case === 'contract') $this->org->currentSubscription()->firstOrFail()->update(['status' => 'suspended']);
            if ($case === 'module') DB::table('subscription_solutions')->delete();
            if ($case === 'customer') $this->customer->update(['is_active' => false]);
            if ($case === 'portal') $this->portal->update(['is_enabled' => false]);
            if ($case === 'privacy') $d->binding->forceFill(['privacy_evidence' => []])->save();
            self::assertSame(403, $this->web('POST', 'visitas', ['key' => (string) Str::uuid()])->getStatusCode(), $case);
            DB::rollBack(); Carbon::setTestNow();
        }
        self::assertSame(0, LoyaltyVisitRequest::count()); $this->noCredit();
    }

    public function test_request_ownership_and_portal_scope(): void
    {
        [$d, $c] = $this->loginDevice();
        $other = LoyaltyCustomer::create(['organization_id'=>$this->org->id,'name'=>'Otro','phone_normalized'=>'0000000009']);
        $foreign = app(LoyaltyVisitRequests::class)->createForVerifiedCustomer($this->org->id,$other,(string) Str::uuid());
        self::assertSame(404,$this->web('GET','visitas/'.$foreign->id)->getStatusCode());
        self::assertStringNotContainsString('Pendiente de aprobación',$this->web('GET','visitas')->getContent());
        $org = Organization::create(['name'=>'Otro negocio','slug'=>'otro']);
        $portal = LoyaltySelfServicePortal::create(['organization_id'=>$org->id]);
        $this->denied(fn()=>app(LoyaltyPublicVisitRequests::class)->create($portal->code,$c['token'],(string) Str::uuid()), HttpException::class);
        $this->noCredit();
    }

    public function test_rejection_expiration_and_get_never_credit(): void
    {
        [$d,$c]=$this->loginDevice();
        $s=app(LoyaltyPublicVisitRequests::class); $ops=app(LoyaltyVisitRequests::class);
        $r=$s->create($this->portal->code,$c['token'],(string) Str::uuid());
        $ops->reject($this->org->id,$r->id,$this->admin);
        self::assertStringContainsString('Tu visita no fue autorizada',$this->web('GET','visitas/'.$r->id)->getContent());
        $r=$s->create($this->portal->code,$c['token'],(string) Str::uuid());
        Carbon::setTestNow($r->expires_at);
        self::assertStringContainsString('Solicitud vencida',$this->web('GET','visitas/'.$r->id)->getContent());
        self::assertSame('pending',$r->fresh()->status); // GET is only a projection.
        self::assertSame('expired',$ops->approve($this->org->id,$r->id,$this->admin)->status);
        $this->noCredit();
    }

    public function test_recent_manual_visit_confirmation_and_rewards_are_preserved(): void
    {
        [$d,$c]=$this->loginDevice();
        $manual=app(LoyaltyOperations::class)->visit($this->org->id,$this->customer->id,$this->admin->id,(string) Str::uuid());
        $r=app(LoyaltyPublicVisitRequests::class)->create($this->portal->code,$c['token'],(string) Str::uuid());
        $s=app(LoyaltyVisitRequests::class);
        $this->denied(fn()=>$s->approve($this->org->id,$r->id,$this->admin),RecentLoyaltyVisit::class);
        self::assertSame('pending',$r->fresh()->status);
        $s->approve($this->org->id,$r->id,$this->admin,$manual->id);
        $s->approve($this->org->id,$r->id,$this->admin,$manual->id);
        foreach([1,2] as $i){
            $html=$this->web('GET','visitas')->getContent();
            self::assertStringContainsString('2 de 2 visitas',$html);
            self::assertStringContainsString('data-loyalty-celebration',$html);
            self::assertStringContainsString('Premio original',$html);
        }
        self::assertSame(2,LoyaltyVisit::count());self::assertSame(1,LoyaltyReward::count());
        self::assertNull($manual->fresh()->voided_at);
    }

    public function test_public_post_requires_csrf(): void
    {
        $this->loginDevice();app()->instance('env','local');
        $this->web('GET','tarjeta');
        self::assertSame(419,$this->web('POST','visitas',['key'=>(string) Str::uuid()])->getStatusCode());
        self::assertSame(0,LoyaltyVisitRequest::count());
        self::assertSame(302,$this->web('POST','visitas',['key'=>(string) Str::uuid(),'_token'=>session()->token()])->getStatusCode());
        self::assertSame(1,LoyaltyVisitRequest::count());$this->noCredit();
    }

    public function test_two_public_requests_and_lost_response_replays_are_serialized(): void
    {
        [$d,$c]=$this->loginDevice();$key=(string) Str::uuid();
        $job=['action'=>'create','token'=>$c['token'],'key'=>$key];
        $results=$this->concurrent([$job,$job]);
        self::assertSame(['ok','ok'],array_column($results,'result'));
        self::assertSame(1,LoyaltyVisitRequest::count());$this->noCredit();
    }

    public function test_two_distinct_public_requests_cannot_create_two_pending(): void
    {
        [$d,$c]=$this->loginDevice();
        $results=$this->concurrent([['action'=>'create','token'=>$c['token'],'key'=>(string) Str::uuid()],['action'=>'create','token'=>$c['token'],'key'=>(string) Str::uuid()]]);
        self::assertCount(1,array_filter($results,fn($r)=>$r['result']==='ok'));
        self::assertSame(1,LoyaltyVisitRequest::count());$this->noCredit();
    }

    public function test_public_request_approve_versus_reject_is_terminal(): void
    {
        [$d,$c]=$this->loginDevice();
        $r=app(LoyaltyPublicVisitRequests::class)->create($this->portal->code,$c['token'],(string) Str::uuid());
        $this->concurrent([['action'=>'approve','request'=>$r->id],['action'=>'reject','request'=>$r->id]]);
        $r->refresh();self::assertContains($r->status,['approved','rejected']);
        self::assertSame($r->status==='approved'?1:0,LoyaltyVisit::count());
        self::assertSame(0,LoyaltyReward::count());
    }

    public function test_frequency_limit_and_public_card_token_are_not_bypassed(): void
    {
        [$d,$c]=$this->loginDevice();
        $s=app(LoyaltyPublicVisitRequests::class);
        $this->customer->forceFill(['public_token' => bin2hex(random_bytes(32))])->save();
        $this->denied(fn()=>$s->create($this->portal->code,$this->customer->public_token,(string) Str::uuid()),HttpException::class);
        for($i=0;$i<3;$i++) {
            $r=$s->create($this->portal->code,$c['token'],(string) Str::uuid());
            app(LoyaltyVisitRequests::class)->reject($this->org->id,$r->id,$this->admin);
        }
        $this->denied(fn()=>$s->create($this->portal->code,$c['token'],(string) Str::uuid()));
        self::assertSame(3,LoyaltyVisitRequest::count());$this->noCredit();
    }
    private function httpAdmin(User $user, string $method, string $path, array $data = [], array $files = [])
    {
        app(OrganizationContext::class)->clear();
        app('auth')->forgetGuards();
        app('auth')->guard()->setUser($user->fresh());
        $session = app('session')->driver();
        $session->start();
        $session->put('password_hash_web', $user->getAuthPassword());
        $session->save();
        $name = config('session.cookie');
        $encrypted = app('encrypter')->encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$session->getId(), false);
        $request = Request::create('http://127.0.0.1:8011'.$path, $method, $data, [$name => $encrypted], $files, ['HTTP_ACCEPT' => isset($data['_poll']) ? 'application/json' : 'text/html']);
        $request->setLaravelSession(app('session')->driver());

        return app(Kernel::class)->handle($request);
    }


    public function test_qr_uses_only_stable_portal_url_without_smart_links_or_credit(): void
    {
        $before=[LoyaltyCustomer::count(),LoyaltyCard::count(),LoyaltyVisitRequest::count(),LoyaltyVisit::count(),LoyaltyReward::count(),LoyaltySelfServicePortal::count()];
        $url=route('loyalty.portal',$this->portal->code);
        for($i=0;$i<2;$i++){
            $response=$this->httpAdmin($this->user,'GET','/admin/loyalty/qr',['organization_id'=>$this->org->id]);
            self::assertSame(200,$response->getStatusCode());
            self::assertStringContainsString($url,$response->getContent());
            self::assertStringNotContainsString($this->customer->phone_normalized,$response->getContent());
            self::assertStringNotContainsString($this->secret,$response->getContent());
            self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        }
        $png=(new \App\Services\SmartLinkQrService)->png($url);
        $generator=$this->createMock(\App\Services\SmartLinkQrService::class);
        $generator->expects(self::once())->method('png')->with($url)->willReturn($png);
        app()->instance(\App\Services\SmartLinkQrService::class,$generator);
        $image=$this->httpAdmin($this->user,'GET','/admin/loyalty/qr.png',['organization_id'=>$this->org->id]);
        self::assertSame(200,$image->getStatusCode());
        self::assertSame('image/png',$image->headers->get('Content-Type'));
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n",$image->getContent());
        self::assertSame($before,[LoyaltyCustomer::count(),LoyaltyCard::count(),LoyaltyVisitRequest::count(),LoyaltyVisit::count(),LoyaltyReward::count(),LoyaltySelfServicePortal::count()]);
        self::assertSame(0,\App\Models\SmartLink::count());
    }

    public function test_qr_rejects_other_organizations_viewers_and_commercial_roles(): void
    {
        $org=Organization::create(['name'=>'Otro','slug'=>'otro']);
        $portal=LoyaltySelfServicePortal::create(['organization_id'=>$org->id]);
        foreach(['/admin/loyalty/qr','/admin/loyalty/qr.png'] as $path){
            $response=$this->httpAdmin($this->user,'GET',$path,['organization_id'=>$org->id]);
            self::assertSame(403,$response->getStatusCode());
            self::assertStringNotContainsString($portal->code,$response->getContent());
        }
        $this->org->users()->updateExistingPivot($this->user->id,['role'=>'organization_viewer']);
        self::assertSame(403,$this->httpAdmin($this->user,'GET','/admin/loyalty/qr',['organization_id'=>$this->org->id])->getStatusCode());
        $this->user->forceFill(['internal_role'=>'commercial_executive'])->save();
        self::assertSame(403,$this->httpAdmin($this->user,'GET','/admin/loyalty/qr.png',['organization_id'=>$this->org->id])->getStatusCode());
        $this->noCredit();
    }

    public function test_disabled_portal_has_no_qr_and_get_does_not_create_one(): void
    {
        $this->portal->update(['is_enabled'=>false]);
        foreach(['/admin/loyalty/qr','/admin/loyalty/qr.png'] as $path){
            $response=$this->httpAdmin($this->admin,'GET',$path,['organization_id'=>$this->org->id]);
            self::assertSame(404,$response->getStatusCode());
            self::assertStringNotContainsString($this->portal->code,$response->getContent());
        }
        self::assertFalse($this->portal->fresh()->is_enabled);
        self::assertSame(1,LoyaltySelfServicePortal::count());$this->noCredit();
    }

    public function test_qr_destination_recognizes_device_and_keeps_existing_enrollment_entry(): void
    {
        [$d,$c]=$this->loginDevice();
        app('auth')->forgetGuards();app(OrganizationContext::class)->clear();
        $url=route('loyalty.portal',$this->portal->code);
        $request=Request::create($url,'GET',[], $this->jar);
        $response=app(Kernel::class)->handle($request);
        self::assertSame(302,$response->getStatusCode());
        self::assertSame(route('loyalty.binding.card',$this->portal->code),$response->headers->get('Location'));
        $request=Request::create($url,'GET');
        $response=app(Kernel::class)->handle($request);
        self::assertSame(200,$response->getStatusCode());
        self::assertStringContainsString(route('loyalty.binding.register',$this->portal->code),$response->getContent());
        self::assertStringNotContainsString($this->customer->name,$response->getContent());
        self::assertSame(0,LoyaltyVisitRequest::count());$this->noCredit();
    }

    public function test_print_download_is_safe_high_resolution_and_same_public_qr(): void
    {
        $this->org->update(['name' => "Barbería / ../ Norte\r\n\";evil=1"]);
        $before=[LoyaltyCustomer::count(),LoyaltyCard::count(),LoyaltyVisitRequest::count(),LoyaltyVisit::count(),LoyaltyReward::count(),LoyaltySelfServicePortal::count()];
        $url=route('loyalty.portal',$this->portal->code);
        $page=$this->httpAdmin($this->user,'GET','/admin/loyalty/qr',['organization_id'=>$this->org->id]);
        self::assertStringContainsString('id="loyalty-public-url"',$page->getContent());
        self::assertStringContainsString('Copiar enlace',$page->getContent());
        self::assertStringContainsString('Descargar QR',$page->getContent());
        self::assertStringContainsString('href="'.$url.'"',$page->getContent());
        $response=$this->httpAdmin($this->user,'GET','/admin/loyalty/qr.png',['organization_id'=>$this->org->id,'download'=>1]);
        self::assertSame(200,$response->getStatusCode());
        self::assertSame('image/png',$response->headers->get('Content-Type'));
        self::assertMatchesRegularExpression('/\Aattachment; filename="fidelizacion-[a-z0-9-]{1,80}\.png"\z/',$response->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $png=$response->getContent();$dimensions=getimagesizefromstring($png);
        self::assertSame([1520,1520],array_slice($dimensions,0,2));
        // Verify the actual downloaded raster against the encoder matrix for ONLY the public URL.
        $matrix=\BaconQrCode\Encoder\Encoder::encode($url,\BaconQrCode\Common\ErrorCorrectionLevel::L(),'UTF-8')->getMatrix();
        $n=$matrix->getWidth();$module=intdiv(1200,$n);$margin=intdiv(1520-$module*$n,2);
        self::assertGreaterThanOrEqual(4*$module,$margin);
        $image=imagecreatefromstring($png);imagepalettetotruecolor($image);$expected='';$actual='';
        for($y=0;$y<$n;$y++)for($x=0;$x<$n;$x++){
            $expected.=$matrix->get($x,$y) ? '1' : '0';
            $color=imagecolorat($image,$margin+$x*$module+intdiv($module,2),$margin+$y*$module+intdiv($module,2))&0xFFFFFF;
            $actual.=$color===0 ? '1' : ($color===0xFFFFFF ? '0' : '?');
        }
        self::assertSame($expected,$actual,'Downloaded modules must encode the same public URL without overlays.');
        $white=true;
        for($edge=0;$edge<1520;$edge++)foreach([[0,$edge],[1519,$edge],[$edge,0],[$edge,1519]] as [$x,$y])$white=$white&&((imagecolorat($image,$x,$y)&0xFFFFFF)===0xFFFFFF);
        self::assertTrue($white);
        imagedestroy($image);
        $screen=$this->httpAdmin($this->user,'GET','/admin/loyalty/qr.png',['organization_id'=>$this->org->id]);
        self::assertSame([384,384],array_slice(getimagesizefromstring($screen->getContent()),0,2));
        self::assertNull($screen->headers->get('Content-Disposition'));
        self::assertSame($before,[LoyaltyCustomer::count(),LoyaltyCard::count(),LoyaltyVisitRequest::count(),LoyaltyVisit::count(),LoyaltyReward::count(),LoyaltySelfServicePortal::count()]);
    }

    public function test_download_keeps_tenant_permission_and_disabled_portal_checks(): void
    {
        $other=Organization::create(['name'=>'Otro','slug'=>'qr-other']);
        self::assertSame(403,$this->httpAdmin($this->user,'GET','/admin/loyalty/qr.png',['organization_id'=>$other->id,'download'=>1])->getStatusCode());
        $this->org->users()->updateExistingPivot($this->user->id,['role'=>'organization_viewer']);
        self::assertSame(403,$this->httpAdmin($this->user,'GET','/admin/loyalty/qr.png',['organization_id'=>$this->org->id,'download'=>1])->getStatusCode());
        $this->portal->update(['is_enabled'=>false]);
        self::assertSame(404,$this->httpAdmin($this->admin,'GET','/admin/loyalty/qr.png',['organization_id'=>$this->org->id,'download'=>1])->getStatusCode());
        self::assertSame(0,LoyaltyVisitRequest::count());$this->noCredit();
    }

    public function test_inbox_poll_detects_visits_and_resolutions_without_writes(): void
    {
        $path = '/admin/loyalty/requests';
        $data = ['organization_id'=>$this->org->id,'_poll'=>1,'pending_page'=>1,'history_page'=>2];
        $poll = fn() => $this->httpAdmin($this->user,'GET',$path,$data);
        self::assertSame(0,json_decode($poll()->getContent(),true)['count']);
        $request = app(LoyaltyVisitRequests::class)->createForVerifiedCustomer($this->org->id,$this->customer,(string) Str::uuid());
        $response = $poll();
        self::assertSame(200,$response->getStatusCode());
        self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $payload = json_decode($response->getContent(),true);
        self::assertSame(1,$payload['count']);
        self::assertStringContainsString('Ana',$payload['html']);
        self::assertStringContainsString('history_page=2',$payload['html']);
        self::assertStringNotContainsString('_poll',$payload['html']);
        $before = $request->fresh()->getAttributes();
        Carbon::setTestNow($request->expires_at);
        self::assertSame(0,json_decode($poll()->getContent(),true)['count']);
        self::assertSame($before,$request->fresh()->getAttributes());
        $this->noCredit();
        Carbon::setTestNow();
        app(LoyaltyVisitRequests::class)->reject($this->org->id,$request->id,$this->user);
        $response = $this->httpAdmin($this->user,'GET',$path,['organization_id'=>$this->org->id,'_poll'=>1]);
        self::assertStringContainsString('Rechazada',json_decode($response->getContent(),true)['html']);
        $next = app(LoyaltyVisitRequests::class)->createForVerifiedCustomer($this->org->id,$this->customer,(string) Str::uuid());
        app(LoyaltyVisitRequests::class)->approve($this->org->id,$next->id,$this->user);
        $before = LoyaltyVisit::count();
        $response = $this->httpAdmin($this->user,'GET',$path,['organization_id'=>$this->org->id,'_poll'=>1]);
        self::assertStringContainsString('Aprobada',json_decode($response->getContent(),true)['html']);
        self::assertSame($before,LoyaltyVisit::count());
    }

    public function test_binding_poll_projects_expiry_and_preserves_confirmation_markup(): void
    {
        $b = $this->requestBinding();
        $path='/admin/loyalty/bindings';
        $data=['organization_id'=>$this->org->id,'_poll'=>1,'page'=>1];
        $response=$this->httpAdmin($this->admin,'GET',$path,$data);
        self::assertSame(200,$response->getStatusCode());
        $payload=json_decode($response->getContent(),true);
        self::assertSame(1,$payload['count']);
        self::assertStringContainsString('Nombre propuesto',$payload['html']);
        self::assertStringContainsString('data-binding-confirm',$payload['html']);
        self::assertStringNotContainsString('_poll',$payload['html']);
        self::assertStringNotContainsString($b->confirmation_number.'" type="hidden"',$payload['html']);
        $before=$b->fresh()->getAttributes();
        Carbon::setTestNow($b->expires_at);
        $payload=json_decode($this->httpAdmin($this->admin,'GET',$path,$data)->getContent(),true);
        self::assertSame(0,$payload['count']);
        self::assertStringContainsString('Vencida',$payload['html']);
        self::assertSame($before,$b->fresh()->getAttributes());
        $this->noCredit();
    }

    public function test_poll_rechecks_tenant_permissions_and_session(): void
    {
        $other=Organization::create(['name'=>'Other','slug'=>'other-poll']);
        $viewer=User::factory()->create();
        $this->org->users()->attach($viewer,['role'=>'organization_viewer','is_active'=>true]);
        foreach (['requests','bindings'] as $screen) {
            $path='/admin/loyalty/'.$screen;
            self::assertSame(403,$this->httpAdmin($this->user,'GET',$path,['organization_id'=>$other->id,'_poll'=>1])->getStatusCode());
        }
        self::assertSame(403,$this->httpAdmin($viewer,'GET','/admin/loyalty/bindings',['organization_id'=>$this->org->id,'_poll'=>1])->getStatusCode());
        app('auth')->forgetGuards();
        session()->flush();
        $r=Request::create('/admin/loyalty/requests?organization_id='.$this->org->id.'&_poll=1','GET',[],[],[],['HTTP_ACCEPT'=>'application/json']);
        self::assertSame(401,app(Kernel::class)->handle($r)->getStatusCode());
        $this->noCredit();
    }

    public function test_poll_keeps_real_pagination_and_binding_resolution(): void
    {
        for ($i=0; $i<11; $i++) {
            $customer=LoyaltyCustomer::create(['organization_id'=>$this->org->id,'name'=>'Page fixture '.$i,'phone_normalized'=>str_pad((string)$i,10,'0',STR_PAD_LEFT)]);
            app(LoyaltyVisitRequests::class)->createForVerifiedCustomer($this->org->id,$customer,(string) Str::uuid());
        }
        $response=$this->httpAdmin($this->user,'GET','/admin/loyalty/requests',['organization_id'=>$this->org->id,'_poll'=>1,'pending_page'=>2,'history_page'=>3]);
        self::assertSame(200,$response->getStatusCode());
        $data=json_decode($response->getContent(),true);
        self::assertSame(11,$data['count']);
        self::assertStringContainsString('Page fixture 10',$data['html']);
        self::assertStringNotContainsString('Page fixture 9',$data['html']);
        self::assertStringContainsString('pending_page=2',$data['html']);
        self::assertStringContainsString('history_page=3',$data['html']);
        self::assertStringNotContainsString('_poll',$data['html']);
        $b=$this->requestBinding();
        $this->resolve($b,$this->admin,'rejected');
        $response=$this->httpAdmin($this->admin,'GET','/admin/loyalty/bindings',['organization_id'=>$this->org->id,'_poll'=>1]);
        $data=json_decode($response->getContent(),true);
        self::assertSame(0,$data['count']);
        self::assertStringContainsString('Rechazada',$data['html']);
        $next=$this->requestBinding();
        $this->resolve($next,$this->admin);
        $response=$this->httpAdmin($this->admin,'GET','/admin/loyalty/bindings',['organization_id'=>$this->org->id,'_poll'=>1]);
        $data=json_decode($response->getContent(),true);
        self::assertSame(1,$data['count']);
        self::assertStringContainsString('pendiente de canje',$data['html']);
        $this->noCredit();
    }

    public function test_clients_portal_modal_and_counts_keep_tenant_and_read_only_scope(): void
    {
        $request=app(LoyaltyVisitRequests::class)->createForVerifiedCustomer($this->org->id,$this->customer,(string) Str::uuid());
        $binding=$this->requestBinding();
        $before=[$request->fresh()->getAttributes(),$binding->fresh()->getAttributes(),LoyaltyCustomer::count(),LoyaltyCard::count()];
        $page=$this->httpAdmin($this->admin,'GET','/admin/loyalty',['organization_id'=>$this->org->id,'q'=>'Ana','page'=>1]);
        self::assertSame(200,$page->getStatusCode());
        foreach (['data-portal-qr-open','name="q"','value="Ana"','loyalty-portal-qr','data-inbox-mode="counts"',route('loyalty.portal',$this->portal->code),'Descargar QR','Copiar enlace'] as $text) self::assertStringContainsString($text,$page->getContent());
        self::assertStringContainsString('id="loyalty-public-url" class="portal-qr-url" hidden',$page->getContent());
        self::assertStringContainsString('data-qr-manual hidden',$page->getContent());
        self::assertStringContainsString('no-store',$page->headers->get('Cache-Control'));
        $response=$this->httpAdmin($this->admin,'GET','/admin/loyalty/qr/pending',['organization_id'=>$this->org->id,'_poll'=>1]);
        self::assertSame(200,$response->getStatusCode());
        self::assertSame(['visits'=>1,'bindings'=>1,'count'=>2,'pending_ids'=>['visits'=>[$request->id],'bindings'=>[$binding->id]]],json_decode($response->getContent(),true));
        self::assertStringNotContainsString('Ana',$response->getContent());
        self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        Carbon::setTestNow($request->expires_at->max($binding->expires_at));
        $response=$this->httpAdmin($this->admin,'GET','/admin/loyalty/qr/pending',['organization_id'=>$this->org->id,'_poll'=>1]);
        self::assertSame(['visits'=>0,'bindings'=>0,'count'=>0,'pending_ids'=>['visits'=>[],'bindings'=>[]]],json_decode($response->getContent(),true));
        self::assertSame($before,[$request->fresh()->getAttributes(),$binding->fresh()->getAttributes(),LoyaltyCustomer::count(),LoyaltyCard::count()]);
        $this->noCredit();
    }

    public function test_pending_counts_reject_other_tenants_and_non_operational_roles(): void
    {
        $other=Organization::create(['name'=>'Other','slug'=>'counts-other']);
        $path='/admin/loyalty/qr/pending';
        self::assertSame(403,$this->httpAdmin($this->user,'GET',$path,['organization_id'=>$other->id,'_poll'=>1])->getStatusCode());
        $viewer=User::factory()->create();
        $this->org->users()->attach($viewer,['role'=>'organization_viewer','is_active'=>true]);
        self::assertSame(403,$this->httpAdmin($viewer,'GET',$path,['organization_id'=>$this->org->id,'_poll'=>1])->getStatusCode());
        $page=$this->httpAdmin($viewer,'GET','/admin/loyalty',['organization_id'=>$this->org->id]);
        self::assertStringNotContainsString('data-portal-qr-open',$page->getContent());
        $this->noCredit();
    }

    public function test_consumer_poll_returns_only_scoped_state_and_never_credits_on_get(): void
    {
        [$device, $candidate] = $this->loginDevice();
        $service = app(LoyaltyPublicVisitRequests::class);
        $visit = $service->create($this->portal->code, $candidate['token'], (string) Str::uuid());
        $poll = fn () => $this->web('GET', 'visitas/'.$visit->id, ['_poll' => 1]);
        self::assertSame(['id' => $visit->id, 'status' => 'pending'], json_decode($poll()->getContent(), true));
        $before = $visit->fresh()->getAttributes();
        Carbon::setTestNow($visit->expires_at);
        self::assertSame('expired', json_decode($poll()->getContent(), true)['status']);
        self::assertSame($before, $visit->fresh()->getAttributes());
        Carbon::setTestNow();
        app(LoyaltyVisitRequests::class)->approve($this->org->id, $visit->id, $this->user);
        for ($i = 0; $i < 3; $i++) {
            self::assertSame(['id' => $visit->id, 'status' => 'approved'], json_decode($poll()->getContent(), true));
        }
        self::assertSame(1, LoyaltyVisit::count());
        self::assertSame(0, LoyaltyReward::count());
        self::assertSame(404, $this->web('GET', 'visitas/999999', ['_poll' => 1])->getStatusCode());
        $this->jar = [];
        self::assertNotSame(200, $poll()->getStatusCode());
    }

    public function test_consumer_poll_reports_rejection_without_credit(): void
    {
        [$device, $candidate] = $this->loginDevice();
        $visit = app(LoyaltyPublicVisitRequests::class)->create($this->portal->code, $candidate['token'], (string) Str::uuid());
        app(LoyaltyVisitRequests::class)->reject($this->org->id, $visit->id, $this->user);
        self::assertSame(['id' => $visit->id, 'status' => 'rejected'], json_decode($this->web('GET', 'visitas/'.$visit->id, ['_poll' => 1])->getContent(), true));
        $this->noCredit();
    }
    public function test_card_branding_upload_is_scoped_and_does_not_change_visits_or_scheme(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $program = LoyaltyProgram::where('organization_id', $this->org->id)->firstOrFail();
        $before = [LoyaltyCard::count(), LoyaltyVisit::count(), LoyaltyReward::count(), $program->scheme_version];
        $url = '/admin/loyalty/configuration/logo';
        $response = $this->httpAdmin($this->admin, 'PUT', $url, ['organization_id'=>$this->org->id],
            ['logo'=>\Illuminate\Http\UploadedFile::fake()->image('brand.png', 300, 200)]);
        self::assertSame(302, $response->getStatusCode());
        $path = $program->refresh()->logo_path;
        self::assertStringStartsWith('loyalty/'.$this->org->id.'/logo/', $path);
        self::assertStringEndsWith('.webp', $path);
        self::assertSame('image/webp', getimagesizefromstring(\Illuminate\Support\Facades\Storage::disk('public')->get($path))['mime']);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($path);
        $page = app(\App\Services\LoyaltyCardPresentation::class)->page($this->customer, $program);
        self::assertSame($program->logoUrl(), $page['logo_url']);
        self::assertStringContainsString('class="loyalty-program-logo"', view('loyalty.public', compact('page'))->render());
        self::assertSame($before, [LoyaltyCard::count(), LoyaltyVisit::count(), LoyaltyReward::count(), $program->scheme_version]);
        $other = Organization::create(['name'=>'Other', 'slug'=>'other-logo']);
        self::assertSame(403, $this->httpAdmin($this->admin,'PUT',$url,['organization_id'=>$other->id,'remove_logo'=>1])->getStatusCode());
        self::assertSame(403, $this->httpAdmin($this->user,'PUT',$url,['organization_id'=>$this->org->id,'remove_logo'=>1])->getStatusCode());
        self::assertSame($path, $program->refresh()->logo_path);
        self::assertSame(302, $this->httpAdmin($this->admin,'PUT',$url,['organization_id'=>$this->org->id,'remove_logo'=>1])->getStatusCode());
        self::assertNull($program->refresh()->logo_path);
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing($path);
    }

    public function test_logo_rejects_active_content_and_foreign_paths(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $response = $this->httpAdmin($this->admin,'PUT','/admin/loyalty/configuration/logo',['organization_id'=>$this->org->id],
            ['logo'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('unsafe.svg','<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')]);
        self::assertSame(302,$response->getStatusCode());
        self::assertTrue(app('session')->get('errors')->has('logo'));
        $program = LoyaltyProgram::where('organization_id',$this->org->id)->firstOrFail();
        self::assertNull($program->logo_path);
        self::assertSame([],\Illuminate\Support\Facades\Storage::disk('public')->allFiles());
        foreach (['https://example.test/remote.png','loyalty/999/logo/foreign.webp','../secret.png'] as $path) {
            $program->logo_path=$path;
            self::assertNull($program->logoUrl());
        }
    }

    public function test_color_selector_is_available_and_preserves_existing_card_snapshot(): void
    {
        $this->loginDevice();
        $card = LoyaltyCard::firstOrFail();
        $snapshot = $card->scheme_snapshot;
        $response = $this->httpAdmin($this->admin,'GET','/admin/loyalty/configuration',['organization_id'=>$this->org->id]);
        self::assertSame(200,$response->getStatusCode());
        self::assertSame(5,substr_count($response->getContent(),'type="radio" name="color_preset"'));
        self::assertStringContainsString('Guardar logo',$response->getContent());
        $response = $this->httpAdmin($this->admin,'PUT','/admin/loyalty/configuration',['organization_id'=>$this->org->id,
            'name'=>'Clientes frecuentes','primary_color'=>'#0284C7','visits_required'=>2,'milestones'=>[['position'=>2,'description'=>'Premio original']]]);
        self::assertSame(302,$response->getStatusCode());
        self::assertSame('#0284C7',LoyaltyProgram::firstOrFail()->primary_color);
        $page = app(\App\Services\LoyaltyCardPresentation::class)->page($this->customer, LoyaltyProgram::firstOrFail());
        self::assertSame('#0284C7', $page['color']);
        self::assertSame($snapshot['milestones'], $card->refresh()->scheme_snapshot['milestones']);
        self::assertStringContainsString('--loyalty-color: #0284C7', view('loyalty.public', compact('page'))->render());
        self::assertSame($snapshot,$card->refresh()->scheme_snapshot);
        self::assertSame(0,LoyaltyVisit::count());
        self::assertSame(0,LoyaltyReward::count());
    }

    public function test_dialog_details_are_authorized_scoped_read_only_and_use_existing_forms(): void
    {
        $visit = app(LoyaltyVisitRequests::class)->createForVerifiedCustomer($this->org->id,$this->customer,(string) Str::uuid());
        $binding = $this->requestBinding();
        $other = Organization::create(['name'=>'Other modal', 'slug'=>'other-modal']);
        $viewer = User::factory()->create();
        $this->org->users()->attach($viewer,['role'=>'organization_viewer','is_active'=>true]);
        $before = [LoyaltyVisit::count(),LoyaltyReward::count(),LoyaltyCustomer::count(),LoyaltyCard::count()];
        foreach ([['requests',$visit,'Aprobar'],['bindings',$binding,'Seleccionarlo autoriza la solicitud']] as [$kind,$item,$label]) {
            $data=['organization_id'=>$this->org->id,'_detail'=>$item->id];
            $response=$this->httpAdmin($this->admin,'GET','/admin/loyalty/'.$kind,$data);
            self::assertSame(200,$response->getStatusCode());
            self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
            $html=json_decode($response->getContent(),true)['html'];
            self::assertStringContainsString($label,$html);
            self::assertStringContainsString('name="_token"',$html);
            self::assertStringNotContainsString('Historial',$html);
            self::assertSame(403,$this->httpAdmin($viewer,'GET','/admin/loyalty/'.$kind,$data)->getStatusCode());
            $data['organization_id']=$other->id;
            self::assertSame(403,$this->httpAdmin($this->admin,'GET','/admin/loyalty/'.$kind,$data)->getStatusCode());
            $data['organization_id']=$this->org->id;
            $data['_detail']=999999;
            self::assertSame(404,$this->httpAdmin($this->admin,'GET','/admin/loyalty/'.$kind,$data)->getStatusCode());
            Carbon::setTestNow($item->expires_at);
            $data['_detail']=$item->id;
            self::assertSame(404,$this->httpAdmin($this->admin,'GET','/admin/loyalty/'.$kind,$data)->getStatusCode());
            Carbon::setTestNow();
        }
        self::assertSame($before,[LoyaltyVisit::count(),LoyaltyReward::count(),LoyaltyCustomer::count(),LoyaltyCard::count()]);
        $html=$this->httpAdmin($this->admin,'GET','/admin/loyalty',['organization_id'=>$this->org->id])->getContent();
        self::assertStringContainsString('data-loyalty-badge="visits"',$html);
        self::assertStringContainsString('data-loyalty-badge="bindings"',$html);
        self::assertStringContainsString('aria-label="1 pendientes"',$html);
    }

    public function test_custom_hex_color_is_validated_and_light_colors_keep_readable_text(): void
    {
        $data=['organization_id'=>$this->org->id,'name'=>'Programa','primary_color'=>'#f0eaf7','visits_required'=>2,'milestones'=>[]];
        self::assertSame(302,$this->httpAdmin($this->admin,'PUT','/admin/loyalty/configuration',$data)->getStatusCode());
        $program=LoyaltyProgram::where('organization_id',$this->org->id)->firstOrFail();
        self::assertSame('#f0eaf7',$program->primary_color);
        $page=app(\App\Services\LoyaltyCardPresentation::class)->page($this->customer,$program);
        self::assertSame('#172033',$page['ink']);
        self::assertSame('#172033',$page['readable_color']);
        $data['primary_color']='red; background:url(https://example.test)';
        self::assertSame(302,$this->httpAdmin($this->admin,'PUT','/admin/loyalty/configuration',$data)->getStatusCode());
        self::assertTrue(app('session')->get('errors')->has('primary_color'));
        self::assertSame('#f0eaf7',$program->refresh()->primary_color);
    }

    public function test_binding_button_authorizes_without_checkbox_and_empty_color_uses_acerca(): void
    {
        $binding=$this->requestBinding();
        $response=$this->httpAdmin($this->admin,'POST','/admin/loyalty/bindings/'.$binding->id.'/resolve',[
            'organization_id'=>$this->org->id,'decision'=>'authorized','confirmed'=>1]);
        self::assertSame(302,$response->getStatusCode());
        self::assertSame('authorized',$binding->refresh()->status);
        $this->noCredit();
        $response=$this->httpAdmin($this->admin,'PUT','/admin/loyalty/configuration',[
            'organization_id'=>$this->org->id,'name'=>'ACERCA','visits_required'=>2,'milestones'=>[],'primary_color'=>'']);
        self::assertSame(302,$response->getStatusCode());
        $program=LoyaltyProgram::where('organization_id',$this->org->id)->firstOrFail();
        self::assertSame('#7A3CFF',$program->primary_color);
        $page=app(\App\Services\LoyaltyCardPresentation::class)->page($this->customer,$program);
        self::assertSame('#faf9fd',$page['surface']);
        $html=$this->httpAdmin($this->admin,'GET','/admin/loyalty/configuration',['organization_id'=>$this->org->id])->getContent();
        self::assertGreaterThan(strpos($html,'Guardar logo'),strpos($html,'data-color-settings'));
        self::assertMatchesRegularExpression('/<input[^>]*form="loyalty-program-form"[^>]*name="primary_color"/',$html);
    }

    public function test_client_dashboard_has_scoped_loyalty_pending_shortcut(): void
    {
        app(LoyaltyVisitRequests::class)->createForVerifiedCustomer($this->org->id,$this->customer,(string) Str::uuid());
        $this->requestBinding();
        $response=$this->httpAdmin($this->admin,'GET','/admin/dashboard',['organization_id'=>$this->org->id]);
        self::assertSame(200,$response->getStatusCode());
        self::assertStringContainsString('Fidelización: 2 solicitudes pendientes',$response->getContent());
        self::assertStringContainsString('client-loyalty-shortcut',$response->getContent());
        $configuration=$this->httpAdmin($this->admin,'GET','/admin/loyalty/configuration',['organization_id'=>$this->org->id])->getContent();
        self::assertStringNotContainsString('role="switch"',$configuration);
        self::assertStringContainsString('data-sound-preview',$configuration);
        $this->noCredit();
    }

}
