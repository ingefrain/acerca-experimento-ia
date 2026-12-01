<?php
namespace Tests\Postgres;

use App\Models\{Organization, Plan, CommercialSolution, Subscription, BillingOperation};
use App\Services\{FreeTrial, TrialFirstOrder, CommercialCapabilities, ManualPaymentApplicationService};
use Illuminate\Support\Facades\{DB, Artisan};
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use Tests\Support\LoyaltyRequestPostgresEnvironment;
use Symfony\Component\Process\Process;

class TrialIntentionTest extends TestCase
{
    private string $schema;
    private Organization $org;
    private Plan $plan;
    private Subscription $trial;
    protected function setUp(): void
    {
        parent::setUp();
        LoyaltyRequestPostgresEnvironment::boot();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        Carbon::setTestNow('2026-10-26 12:00:00 UTC');
        $this->schema = 'loyalty_requests_test_'.bin2hex(random_bytes(6));
        DB::statement('CREATE SCHEMA "'.$this->schema.'"');
        config(['database.connections.pgsql.search_path' => $this->schema]); DB::purge('pgsql');
        self::assertSame($this->schema, DB::selectOne('select current_schema() as name')->name);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        foreach (CommercialCapabilities::CATALOG as $slug => $fields) CommercialSolution::create(['slug' => $slug] + $fields);
        $this->org = Organization::create(['name' => 'Ficticio', 'slug' => 'ficticio']);
        $this->plan = $this->plan('preferencia');
        $this->trial = app(FreeTrial::class)->start($this->org, $this->plan->id);
    }
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        while(DB::transactionLevel()) DB::rollBack();
        if(isset($this->schema) && preg_match('/\Aloyalty_requests_test_[a-f0-9]{12}\z/', $this->schema)) {
            self::assertSame('acerca_loyalty_dev', DB::selectOne('select current_database() as db')->db);
            DB::statement('DROP SCHEMA "'.$this->schema.'" CASCADE');
        }
        DB::purge('pgsql'); HandleExceptions::flushState($this); parent::tearDown();
    }
    private function plan(string $name): Plan
    {
        $p = Plan::create(['name' => $name, 'slug' => $name, 'price' => 99, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $p->solutions()->create(['commercial_solution_id' => CommercialSolution::where('slug','loyalty')->value('id'), 'limits' => ['active_customers' => 500]]);
        return $p;
    }
    private function select(): Subscription { return app(FreeTrial::class)->select($this->org,$this->plan->id); }
    private function end(): void { Carbon::setTestNow($this->trial->trial_ends_at); }
    private function quote(Subscription $s): string { return app(TrialFirstOrder::class)->quote($s)['token']; }
    private function issue(Subscription $s, ?string $token=null) { return app(FreeTrial::class)->prepareFirstCharge($this->org,$s->id,$token ?? $this->quote($s)); }
    private function rejected(callable $fn): void
    {
        try { $fn(); self::fail('Expected validation rejection'); } catch(ValidationException $e) { self::assertNotEmpty($e->errors()); }
    }
    private function noDebt(): void
    {
        foreach(['charges','payments','billing_operations','loyalty_visits','loyalty_rewards'] as $table) self::assertSame(0,DB::table($table)->count(),$table);
    }
    public function test_start_evaluation_and_intention_are_independent_and_debt_free(): void
    {
        $this->noDebt(); $s=$this->select(); $dates=$this->trial->getAttributes();
        self::assertSame($s->id,$this->select()->id); self::assertFalse($s->is_current);
        $other=$this->plan('otra'); app(FreeTrial::class)->changeOffer($this->org,$other->id,1,'Prueba de cambio');
        self::assertSame($this->plan->id,$s->fresh()->plan_id);
        self::assertEquals($dates['trial_ends_at'],$this->trial->fresh()->getAttributes()['trial_ends_at']);
        $this->noDebt();
    }
    public function test_replacement_without_charge_preserves_snapshot_and_rejects_stale(): void
    {
        $s=$this->select(); $p=$this->plan('otra');
        $new=app(FreeTrial::class)->select($this->org,$p->id,$s->id,'Preferencia diferente');
        self::assertSame('cancelled',$s->fresh()->status);self::assertSame('99.00',$s->fresh()->amount);
        $third=$this->plan('tercera');$this->rejected(fn()=>app(FreeTrial::class)->select($this->org,$third->id,$s->id,'Obsoleta'));
        self::assertSame($new->id,$this->org->subscriptions()->whereNotNull('trial_subscription_id')->where('status','!=','cancelled')->sole()->id);
        $this->noDebt();
    }
    public function test_exact_end_and_repeated_issuance(): void
    {
        $s=$this->select();$token=$this->quote($s);$this->rejected(fn()=>$this->issue($s,$token));
        Carbon::setTestNow($this->trial->trial_ends_at->subSecond());$token=$this->quote($s);$this->rejected(fn()=>$this->issue($s,$token));
        $this->end();$c=$this->issue($s,$token);self::assertSame($c->id,$this->issue($s,$token)->id);
        self::assertSame(1,DB::table('charges')->count());self::assertFalse($c->subscription->is_current);
        self::assertSame(0,DB::table('payments')->count());self::assertSame(0,DB::table('billing_operations')->count());
    }
    public function test_changed_terms_require_new_review_and_preserve_old_snapshot(): void
    {
        $s=$this->select();$this->end();$token=$this->quote($s);
        $this->plan->update(['price'=>149]);$this->plan->solutions()->first()->update(['limits'=>['active_customers'=>1000]]);
        $this->rejected(fn()=>$this->issue($s,$token));self::assertSame(0,DB::table('charges')->count());
        $c=$this->issue($s); self::assertSame('149.00',$c->amount); self::assertSame('99.00',$s->fresh()->amount);
        self::assertSame(500,(array)$s->solutions()->first()->limits === [] ? null : $s->solutions()->first()->limits->active_customers);
    }
    public function test_unavailable_plan_and_expired_or_tampered_quote(): void
    {
        $s=$this->select();$this->end();$t=$this->quote($s); Carbon::setTestNow(now()->addMinutes(21));
        $this->rejected(fn()=>$this->issue($s,$t));$this->rejected(fn()=>$this->issue($s,'tampered'));
        $this->plan->update(['is_active'=>false]);$this->rejected(fn()=>$this->quote($s));$this->noDebt();
    }
    public function test_cancelled_order_remains_unchanged_and_is_recovered_only_after_end(): void
    {
        $s=$this->select();$old=$s->charges()->create(['organization_id'=>$this->org->id,'kind'=>'subscription','amount'=>99,'currency'=>'MXN','due_date'=>now(),'status'=>'cancelled','concept'=>'Orden histórica ficticia']);
        $before=$old->fresh()->getAttributes();$this->rejected(fn()=>$this->issue($s));$this->end();$new=$this->issue($s);
        self::assertNotSame($old->id,$new->id);self::assertSame($before,$old->fresh()->getAttributes());self::assertSame(2,DB::table('charges')->count());
    }
    public function test_provider_uncertainty_blocks_recovery(): void
    {
        $s=$this->select();$c=$s->charges()->create(['organization_id'=>$this->org->id,'kind'=>'subscription','amount'=>99,'currency'=>'MXN','due_date'=>now(),'status'=>'cancelled','concept'=>'Orden histórica ficticia']);
        BillingOperation::create(['id'=>(string)\Illuminate\Support\Str::uuid(),'organization_id'=>$this->org->id,'subscription_id'=>$s->id,'charge_id'=>$c->id,'provider'=>'mercadopago','provider_environment'=>'sandbox','provider_account_id'=>'fixture','kind'=>'create_checkout','status'=>'uncertain','idempotency_key'=>(string)\Illuminate\Support\Str::uuid(),'request_data'=>[]]);
        self::assertFalse(app(FreeTrial::class)->replaceable($s));$this->end();$this->rejected(fn()=>$this->issue($s));self::assertSame(1,DB::table('charges')->count());
    }
    public function test_tenant_isolation_and_inactive_organization(): void
    {
        $s=$this->select();$this->end();$token=$this->quote($s);$other=Organization::create(['name'=>'Otro','slug'=>'otro']);
        $this->rejected(fn()=>app(FreeTrial::class)->prepareFirstCharge($other,$s->id,$token));
        $this->org->update(['is_active'=>false]);$this->rejected(fn()=>$this->issue($s,$token));$this->noDebt();
    }
    public function test_verified_provider_payment_is_idempotent_and_activates_only_once(): void
    {
        $s=$this->select();$this->end();$c=$this->issue($s);
        $payment=['amount'=>$c->amount,'paid_at'=>now()->toIso8601String(),'payment_method'=>'mercadopago','concept'=>'Ficticio',
            'provider'=>'mercadopago','provider_environment'=>'sandbox','provider_account_id'=>'fixture','provider_payment_id'=>'one-verified-payment','provider_status'=>'approved','provider_updated_at'=>now()->toIso8601String()];
        $service=app(ManualPaymentApplicationService::class);
        $service->registerProviderAndApply($c,$payment);$service->registerProviderAndApply($c->fresh(),$payment);
        self::assertSame(1,DB::table('payments')->count());self::assertSame('active',$c->subscription()->first()->status);
        self::assertTrue($c->subscription()->first()->is_current);self::assertSame('paid',$c->fresh()->status);
        $this->rejected(fn()=>$this->issue($c->subscription()->first()));
    }
    public function test_concurrent_first_orders_return_same_charge(): void
    {
        $s=$this->select();$this->end();$token=$this->quote($s);$workers=[];$names=[];
        DB::beginTransaction();Organization::whereKey($this->org->id)->lockForUpdate()->first();
        try {
            foreach([1,2] as $n) {
                $names[]=$name='trial_order_'.$n.'_'.bin2hex(random_bytes(4));
                $p=new Process([PHP_BINARY,base_path('tests/Support/trial-intention-worker.php')],base_path());
                $p->setInput(json_encode(['schema'=>$this->schema,'name'=>$name,'organization'=>$this->org->id,'selection'=>$s->id,'quote'=>$token,'now'=>now()->toIso8601String()]));
                $p->setTimeout(30)->start();$workers[]=$p;
            }
            $waiting=0;$deadline=microtime(true)+15;
            do { DB::select('select pg_stat_clear_snapshot()');$waiting=(int)DB::selectOne("select count(*) as n from pg_stat_activity where application_name in (?,?) and wait_event_type='Lock'",$names)->n; if($waiting<2)usleep(50000); } while($waiting<2 && microtime(true)<$deadline);
            self::assertSame(2,$waiting);DB::commit();
            $ids=[];foreach($workers as $p){$p->wait();self::assertTrue($p->isSuccessful(),$p->getErrorOutput().$p->getOutput());$ids[]=trim($p->getOutput());}
            self::assertSame($ids[0],$ids[1]);self::assertSame(1,DB::table('charges')->count());
        } finally {while(DB::transactionLevel())DB::rollBack();foreach($workers as $p)if($p->isRunning())$p->stop();}
    }

    private function http($user, string $method, string $path, array $data=[])
    {
        app(\App\Tenancy\OrganizationContext::class)->clear();app('auth')->forgetGuards();app('auth')->guard()->setUser($user->fresh());
        $session=app('session')->driver();$session->start();$session->put('password_hash_web',$user->getAuthPassword());$session->save();
        $name=config('session.cookie');$cookie=app('encrypter')->encrypt(\Illuminate\Cookie\CookieValuePrefix::create($name,app('encrypter')->getKey()).$session->getId(),false);
        $req=\Illuminate\Http\Request::create('http://127.0.0.1:8011'.$path,$method,$data,[$name=>$cookie],[],['HTTP_ACCEPT'=>'application/json']);
        $req->setLaravelSession($session);return app(\Illuminate\Contracts\Http\Kernel::class)->handle($req);
    }
    public function test_http_review_is_read_only_confirmation_required_and_permissions_enforced(): void
    {
        $s=$this->select();$this->end();$u=\App\Models\User::factory()->create();
        $this->org->users()->attach($u,['role'=>'organization_admin','is_active'=>true]);
        $page=$this->http($u,'GET','/admin/my-subscription/trial-order');
        self::assertSame(200,$page->getStatusCode(),substr($page->getContent(),0,500));
        self::assertStringContainsString('Condiciones actuales',$page->getContent());$this->noDebt();
        if ($path = getenv('ACERCA_TRIAL_REVIEW_PREVIEW')) {
            file_put_contents($path, \Tests\Fixtures\VisualPageExporter::render($page->getContent(), []));
        }
        $data=['selection_id'=>$s->id,'quote'=>$this->quote($s)];
        self::assertSame(422,$this->http($u,'POST','/admin/my-subscription/trial-order',$data)->getStatusCode());$this->noDebt();
        $this->org->users()->updateExistingPivot($u->id,['role'=>'organization_editor']);
        self::assertSame(403,$this->http($u,'POST','/admin/my-subscription/trial-order',$data+['confirm_conditions'=>1])->getStatusCode());$this->noDebt();
        $this->org->users()->updateExistingPivot($u->id,['role'=>'organization_admin']);
        self::assertSame(302,$this->http($u,'POST','/admin/my-subscription/trial-order',$data+['confirm_conditions'=>1])->getStatusCode());
        self::assertSame(1,DB::table('charges')->count());
    }
    public function test_existing_pending_order_and_paid_history_are_not_rewritten(): void
    {
        $s=$this->select();$old=$s->charges()->create(['organization_id'=>$this->org->id,'kind'=>'subscription','amount'=>99,'currency'=>'MXN','due_date'=>now(),'status'=>'pending','concept'=>'Legacy']);
        $before=$old->fresh()->getAttributes();self::assertFalse(app(FreeTrial::class)->replaceable($s));
        $this->end();self::assertSame($old->id,$this->issue($s)->id);self::assertSame($before,$old->fresh()->getAttributes());
        self::assertSame(1,DB::table('charges')->count());
    }
    public function test_gateway_reconciliation_requires_accreditation_and_deduplicates(): void
    {
        config(['mercadopago.enabled'=>true,'mercadopago.environment'=>'sandbox','mercadopago.credential_type'=>'test','mercadopago.account_id'=>'1001','mercadopago.access_token'=>'TEST-fictitious','mercadopago.sandbox_organization_ids'=>[$this->org->id]]);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $s=$this->select();$this->end();$c=$this->issue($s);$id=(string)\Illuminate\Support\Str::uuid();
        $op=BillingOperation::create(['id'=>$id,'organization_id'=>$this->org->id,'charge_id'=>$c->id,'provider'=>'mercadopago','provider_environment'=>'sandbox','provider_account_id'=>'1001','kind'=>'create_checkout','status'=>'completed','idempotency_key'=>hash('sha256',$id),'provider_resource_id'=>'ORD_FICTITIOUS','completed_at'=>now(),
          'request_data'=>['charge_id'=>$c->id,'organization_id'=>$this->org->id,'amount_cents'=>9900,'currency'=>'MXN','concept'=>$c->concept,'balance_snapshot_cents'=>9900,'external_reference'=>$id,'checkout_attempt'=>1,'provider_result'=>['id'=>'ORD_FICTITIOUS','status'=>'created','checkout_url'=>'https://example.test/checkout']]]);
        $remote=['id'=>'ORD_FICTITIOUS','status'=>'created','external_reference'=>$id,'amount'=>'99.00','currency'=>'MXN','user_id'=>'1001','live_mode'=>false,'transactions'=>['payments'=>[]]];
        $reconcile=app(\App\Billing\CheckoutOrderReconciliationService::class);
        self::assertSame('not_accredited',$reconcile->reconcileRemote($remote,$op)->outcome);self::assertNull($c->subscription->paid_through);
        $remote['status']='processed';$remote['status_detail']='accredited';$remote['transactions']['payments']=[['id'=>'PAY_FIXTURE','status'=>'processed','status_detail'=>'accredited','amount'=>'99.00','paid_amount'=>'99.00','date_approved'=>now()->toIso8601String(),'date_last_updated'=>now()->toIso8601String(),'payment_method'=>['id'=>'visa','type'=>'credit_card','installments'=>1]]];
        self::assertSame('reconciled',$reconcile->reconcileRemote($remote,$op)->outcome);
        self::assertSame('already_reconciled',$reconcile->reconcileRemote($remote,$op)->outcome);self::assertSame(1,DB::table('payments')->count());
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }
    public function test_capacity_change_and_disabled_business_do_not_bypass_contract_rules(): void
    {
        $s=$this->select();$this->org->update(['is_active'=>false]);
        try{$this->select();self::fail('Inactive');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){self::assertSame(422,$e->getStatusCode());}
        $this->noDebt();
    }

    public function test_concurrent_preference_replacements_reject_stale_writer(): void
    {
        $old=$this->select();$plans=[$this->plan('second'),$this->plan('third')];$workers=[];$names=[];
        DB::beginTransaction();Organization::whereKey($this->org->id)->lockForUpdate()->first();
        try {
            foreach($plans as $n=>$plan) {
                $names[]=$name='trial_preference_'.$n.'_'.bin2hex(random_bytes(4));
                $p=new Process([PHP_BINARY,base_path('tests/Support/trial-intention-worker.php')],base_path());
                $p->setInput(json_encode(['schema'=>$this->schema,'name'=>$name,'organization'=>$this->org->id,'selection'=>$old->id,'plan'=>$plan->id,'action'=>'select','now'=>now()->toIso8601String()]));
                $p->setTimeout(30)->start();$workers[]=$p;
            }
            $waiting=0;$deadline=microtime(true)+15;
            do {DB::select('select pg_stat_clear_snapshot()');$waiting=(int)DB::selectOne("select count(*) as n from pg_stat_activity where application_name in (?,?) and wait_event_type='Lock'",$names)->n;if($waiting<2)usleep(50000);} while($waiting<2 && microtime(true)<$deadline);
            self::assertSame(2,$waiting);DB::commit();$results=[];
            foreach($workers as $p){$p->wait();self::assertTrue($p->isSuccessful(),$p->getErrorOutput());$results[]=trim($p->getOutput());}
            sort($results);self::assertContains('rejected',$results);self::assertCount(2,array_unique($results));
            self::assertSame(1,$this->org->subscriptions()->whereNotNull('trial_subscription_id')->where('status','!=','cancelled')->count());$this->noDebt();
        }finally{while(DB::transactionLevel())DB::rollBack();foreach($workers as $p)if($p->isRunning())$p->stop();}
    }
    public function test_commercial_assignment_delegates_to_debt_free_intention(): void
    {
        $before=$this->trial->getAttributes();
        $s=app(\App\Services\BillingService::class)->subscribe($this->org,['plan_id'=>$this->plan->id,'status'=>'active','starts_at'=>'2040-01-01']);
        self::assertFalse($s->is_current);self::assertSame($before,$this->trial->fresh()->getAttributes());$this->noDebt();
        $this->rejected(fn()=>app(\App\Services\BillingService::class)->charge($this->org,['subscription_id'=>$s->id,'kind'=>'subscription','amount'=>99]));$this->noDebt();
    }
    public function test_same_price_different_service_keeps_selected_id_and_snapshot(): void
    {
        $p=$this->plan('fichas');$p->solutions()->delete();$p->solutions()->create(['commercial_solution_id'=>CommercialSolution::where('slug','product-sheets')->value('id'),'limits'=>['active_product_sheets'=>100]]);
        $s=$this->select();self::assertSame($this->plan->id,$s->plan_id);
        self::assertSame('loyalty',$s->solutions()->sole()->commercialSolution->slug);$this->noDebt();
    }

    public function test_no_order_for_superseded_trial_or_inactive_solution(): void
    {
        $s=$this->select();$this->end();$token=$this->quote($s);
        $this->trial->update(['is_current'=>false]);$this->rejected(fn()=>$this->issue($s,$token));
        $this->trial->update(['is_current'=>true]);
        CommercialSolution::where('slug','loyalty')->update(['is_active'=>false]);
        $this->rejected(fn()=>$this->issue($s,$token));$this->noDebt();
    }

    public function test_cancelled_issued_order_cannot_be_replaced_by_stale_review(): void
    {
        $s=$this->select();$this->end();$first=$this->quote($s);$stale=$this->quote($s);
        $charge=$this->issue($s,$first);app(\App\Services\BillingService::class)->cancelCharge($charge);
        self::assertSame('cancelled',$this->issue($s,$first)->status);
        $this->rejected(fn()=>$this->issue($s,$stale));self::assertSame(1,DB::table('charges')->count());
        $next=$this->issue($s);self::assertNotSame($charge->id,$next->id);
        self::assertSame('cancelled',$charge->fresh()->status);self::assertSame($s->id,$next->subscription_id);
    }

    public function test_legacy_pending_order_cannot_start_checkout_during_trial(): void
    {
        $s=$this->select();$c=\Tests\Fixtures\HistoricalTrialChargeFixture::create($s);
        foreach ([fn()=>app(\App\Billing\ClientCheckoutEligibility::class)->ensureTrialHasEnded($c),
            fn()=>app(\App\Billing\BillingOperations::class)->createCheckoutForCharge($c)] as $attempt) {
            try {$attempt();self::fail('Premature checkout');}
            catch (\App\Billing\BillingFailure $e) {self::assertSame('trial_not_ready_for_checkout',$e->getMessage());}
        }
        \Illuminate\Support\Facades\Http::assertNothingSent();self::assertSame(0,DB::table('billing_operations')->count());
        $this->end();app(\App\Billing\ClientCheckoutEligibility::class)->ensureTrialHasEnded($c);
        self::assertSame('pending',$c->fresh()->status);
    }
    public function test_recurring_subscription_cannot_bypass_trial_conversion_or_contact_provider(): void
    {
        $this->select();
        foreach ([false, true] as $expired) {
            if ($expired) $this->end();
            try {
                app(\App\Billing\BillingOperations::class)->start($this->org, new \App\Models\BillingPlanVersion,
                    'fixture@example.test', 'fixture-not-a-token', (string) \Illuminate\Support\Str::uuid());
                self::fail('Recurring conversion must be rejected');
            } catch (\App\Billing\BillingFailure $error) {
                self::assertSame('trial_requires_individual_checkout', $error->getMessage());
            }
            $this->noDebt();
            \Illuminate\Support\Facades\Http::assertNothingSent();
        }
    }

    public function test_waiting_order_respects_preference_change_and_cancellation(): void
    {
        $s=$this->select();$this->end();
        foreach (['preference', 'cancellation'] as $action) {
            $token=$this->quote($s);
            $charge=$action === 'cancellation' ? $this->issue($s,$token) : null;
            DB::beginTransaction();Organization::whereKey($this->org->id)->lockForUpdate()->firstOrFail();
            $name='trial_race_'.bin2hex(random_bytes(4));
            $worker=new Process([PHP_BINARY,base_path('tests/Support/trial-intention-worker.php')],base_path());
            $worker->setInput(json_encode(['schema'=>$this->schema,'name'=>$name,'organization'=>$this->org->id,
                'selection'=>$s->id,'quote'=>$token,'now'=>now()->toIso8601String()]));
            try {
                $worker->setTimeout(30)->start();$waiting=0;$deadline=microtime(true)+15;
                do { DB::select('select pg_stat_clear_snapshot()');
                    $waiting=(int)DB::selectOne("select count(*) as n from pg_stat_activity where application_name=? and wait_event_type='Lock'",[$name])->n;
                    if (!$waiting) usleep(50000);
                } while (!$waiting && microtime(true)<$deadline);
                self::assertSame(1,$waiting);
                if ($action === 'preference') {
                    $s=app(FreeTrial::class)->select($this->org,$this->plan('replacement')->id,$s->id,'Cambio concurrente');
                } else {
                    app(\App\Services\BillingService::class)->cancelCharge($charge);
                }
                DB::commit();$worker->wait();self::assertTrue($worker->isSuccessful(),$worker->getErrorOutput());
                self::assertSame($charge ? (string)$charge->id : 'rejected',trim($worker->getOutput()));
                self::assertSame($charge ? 1 : 0,DB::table('charges')->count());
                if ($charge) self::assertSame('cancelled',$charge->fresh()->status);
            } finally { while(DB::transactionLevel())DB::rollBack();if($worker->isRunning())$worker->stop(); }
        }
    }

    public function test_order_route_rejects_missing_csrf_outside_test_bypass(): void
    {
        $s=$this->select();$this->end();$u=\App\Models\User::factory()->create();
        $this->org->users()->attach($u,['role'=>'organization_admin','is_active'=>true]);
        app()->instance('env','production');
        try {
            $response=$this->http($u,'POST','/admin/my-subscription/trial-order',
                ['selection_id'=>$s->id,'quote'=>$this->quote($s),'confirm_conditions'=>1]);
            self::assertSame(419,$response->getStatusCode());$this->noDebt();
        } finally { app()->instance('env','testing'); }
    }

    public function test_migration_preserves_multiple_null_keys_and_enforces_unique_nonnull_key(): void
    {
        $s=$this->select();$this->end();$charge=$this->issue($s);
        $attributes=$charge->getAttributes();unset($attributes['id']);$attributes['trial_order_key']=null;
        DB::table('charges')->insert($attributes);DB::table('charges')->insert($attributes);
        self::assertSame(2,DB::table('charges')->whereNull('trial_order_key')->count());
        try {
            DB::transaction(fn()=>DB::table('charges')->insert(array_replace($attributes,['trial_order_key'=>$charge->trial_order_key])));
            self::fail('Duplicate key must be rejected');
        } catch (\Illuminate\Database\QueryException $e) { self::assertSame('23505',$e->errorInfo[0]); }
        self::assertSame(3,DB::table('charges')->count());
    }
}
