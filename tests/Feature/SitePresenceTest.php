<?php
namespace Tests\Feature;
use App\Models\{User,Organization};
use App\Services\SitePresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\{ArraySessionHandler,Store};
use Illuminate\Support\Facades\{Cache,Route};
use Tests\TestCase;

class SitePresenceTest extends TestCase
{
    use RefreshDatabase;
    private string $directory;
    protected function setUp(): void {
        parent::setUp(); config(['app.url'=>'http://localhost','acerca.site_mode'=>'production']);
        $this->directory=sys_get_temp_dir().'/acerca-presence-test-'.bin2hex(random_bytes(8));
        config(['cache.stores.file.path'=>$this->directory,'cache.stores.file.lock_path'=>$this->directory]);Cache::purge('file');
        Route::middleware('web')->get('/presence-fixture',fn()=>response('<!doctype html><html><head></head><body>Fixture</body></html>'))->name('landing.fixture');
    }
    protected function tearDown(): void {
        Cache::purge('file');if(isset($this->directory))(new \Illuminate\Filesystem\Filesystem())->deleteDirectory($this->directory);parent::tearDown();
    }
    public function test_polling_does_not_write_or_refresh_session_but_navigation_does(): void
    {
        $handler = new class(120) extends ArraySessionHandler {
            public int $writes = 0;
            public function write($sessionId, $data): bool {
                $this->writes++;
                return parent::write($sessionId, $data);
            }
        };
        app('session')->extend('presence-test', fn () => $handler);
        config(['session.driver' => 'presence-test']);
        app('session')->forgetDrivers();
        $store = app('session')->driver();
        $store->start();
        $store->save();
        $baseline = $handler->writes;
        $this->withCookie($store->getName(), $store->getId())->withCredentials();
        $response = $this->postJson('/presence/heartbeat', ['ticket' => 'invalid'])->assertForbidden();
        $this->assertSame($baseline, $handler->writes);
        $response->assertCookieMissing($store->getName());
        $u = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($u)->getJson('/admin/activity/status')->assertOk()->assertCookieMissing($store->getName());
        $this->assertSame($baseline, $handler->writes);
        $this->get('/presence-fixture')->assertOk();
        $this->assertGreaterThan($baseline, $handler->writes);
    }

    private function requestFor(?User $user=null,?Organization $org=null,?Store $session=null): Request {
        $session??=new Store('presence-test',new ArraySessionHandler(120));$session->start();if($org)$session->put('organization_id',$org->id);
        $r=Request::create('/presence/heartbeat','POST',[],[],[],['HTTP_USER_AGENT'=>'Mozilla/5.0','REMOTE_ADDR'=>'127.0.0.1']);$r->setLaravelSession($session);$r->setUserResolver(fn()=>$user);return $r;
    }
    private function beat(Request $r): int {
        $p=app(SitePresence::class);$r->replace(['ticket'=>$p->ticket($r,'Fidelización')]);return $p->beat($r,$p->verify($r));
    }
    private function member(): array {
        $o=Organization::create(['name'=>'Negocio ficticio','slug'=>'fixture-'.bin2hex(random_bytes(3))]);$u=User::factory()->create(['name'=>'Personal ficticio']);
        $o->users()->attach($u,['role'=>'organization_admin','is_active'=>true]);return [$u,$o];
    }
    public function test_anonymous_browser_is_unique_and_private(): void {
        $r=$this->requestFor();$this->assertSame(200,$this->beat($r));$this->beat($this->requestFor(session:$r->session()));$p=app(SitePresence::class);
        $this->assertSame(1,$p->snapshot()['anonymous']);$this->assertSame([],$p->snapshot()['users']);$state=serialize(Cache::store('file')->get($p->key()));
        $this->assertStringNotContainsString('127.0.0.1',$state);$this->assertStringNotContainsString($r->session()->getId(),$state);
    }
    public function test_authenticated_user_is_deduplicated_across_sessions(): void {
        [$u,$o]=$this->member();$this->beat($this->requestFor($u,$o));$this->beat($this->requestFor($u,$o));$s=app(SitePresence::class)->snapshot();
        $this->assertSame(1,$s['identified']);$this->assertSame($o->name,$s['users'][0]['organization']);$this->assertSame('Organizacional',$s['users'][0]['type']);$this->assertStringNotContainsString($u->email,json_encode($s));
    }
    public function test_expiration_and_physical_pruning(): void {
        $p=app(SitePresence::class);$this->beat($this->requestFor());$this->travel(91)->seconds();$p->prune();
        $this->assertSame([],Cache::store('file')->get($p->key())['rows']);$this->assertSame(0,$p->snapshot()['total']);$this->assertTrue($p->snapshot()['reliable']);
    }
    public function test_cold_or_lost_cache_is_not_reliable_absence(): void {
        $p=app(SitePresence::class);$this->assertFalse($p->snapshot()['reliable']);$this->travel(100)->seconds();$this->assertFalse($p->snapshot()['reliable']);
        $this->beat($this->requestFor());$this->assertTrue($p->snapshot()['reliable']);Cache::store('file')->forget($p->key());$this->assertFalse($p->snapshot()['reliable']);
    }
    public function test_logout_only_removes_its_browser_session(): void {
        [$u,$o]=$this->member();$a=$this->requestFor($u,$o);$b=$this->requestFor($u,$o);$this->beat($a);$this->beat($b);$p=app(SitePresence::class);
        $p->forget($a);$this->assertSame(1,$p->snapshot()['identified']);$p->forget($b);$this->assertSame(0,$p->snapshot()['identified']);
    }
    public function test_context_switch_rejects_old_ticket(): void {
        [$u,$o]=$this->member();$other=Organization::create(['name'=>'Segundo ficticio','slug'=>'second']);$other->users()->attach($u,['role'=>'organization_admin','is_active'=>true]);
        $r=$this->requestFor($u,$o);$this->beat($r);$r->session()->put('organization_id',$other->id);$p=app(SitePresence::class);
        try{$p->verify($r);$this->fail('Stale context');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->beat($r);$this->assertSame($other->name,$p->snapshot()['users'][0]['organization']);
    }
    public function test_foreign_tenant_and_revoked_membership_are_not_exposed(): void {
        [$u,$o]=$this->member();$foreign=Organization::create(['name'=>'Foreign secret','slug'=>'foreign']);$r=$this->requestFor($u,$foreign);$this->beat($r);$p=app(SitePresence::class);
        $this->assertSame(0,$p->snapshot()['identified']);$r->session()->put('organization_id',$o->id);$this->beat($r);$o->users()->detach($u);$this->assertSame([],$p->snapshot()['users']);
    }
    public function test_ticket_is_bound_to_session_and_tamper_proof(): void {
        $p=app(SitePresence::class);$a=$this->requestFor();$b=$this->requestFor();
        foreach([$p->ticket($a,'Inicio'),'invented'] as $ticket){
            try{$b->replace(['ticket'=>$ticket]);$p->verify($b);$this->fail('Forgery');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        }
    }
    public function test_expired_ticket_is_rejected(): void {
        $r=$this->requestFor();$r->replace(['ticket'=>app(SitePresence::class)->ticket($r,'Inicio')]);$this->travel(121)->minutes();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);app(SitePresence::class)->verify($r);
    }
    public function test_client_supplied_identity_is_rejected(): void {
        $r=$this->requestFor();$r->replace(['ticket'=>app(SitePresence::class)->ticket($r,'Inicio'),'user_id'=>1,'organization_id'=>1]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);app(SitePresence::class)->verify($r);
    }
    public function test_login_invalidates_anonymous_ticket(): void {
        $r=$this->requestFor();$ticket=app(SitePresence::class)->ticket($r,'Inicio');[$u,$o]=$this->member();$r->setUserResolver(fn()=>$u);$r->replace(['ticket'=>$ticket]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);app(SitePresence::class)->verify($r);
    }
    public function test_abuse_limit_marks_monitor_unreliable(): void {
        $r=$this->requestFor();for($i=0;$i<120;$i++)$this->beat($r);$this->assertSame(429,$this->beat($r));$this->assertFalse(app(SitePresence::class)->snapshot()['reliable']);
    }
    public function test_cache_failure_is_unknown_but_navigation_survives(): void {
        Cache::shouldReceive('purge')->andReturnNull();Cache::shouldReceive('store')->andThrow(new \RuntimeException('fixture unavailable'));
        $this->assertFalse(app(SitePresence::class)->snapshot()['reliable']);$this->withHeader('User-Agent','Mozilla/5.0')->get('/presence-fixture')->assertOk();
    }
    public function test_monitor_is_internal_only(): void {
        [$u,$o]=$this->member();$this->actingAs($u)->withSession(['organization_id'=>$o->id]);
        $this->get('/admin/activity')->assertForbidden();$this->getJson('/admin/activity/status')->assertForbidden();
        $u->forceFill(['internal_role'=>'commercial_executive'])->save();$this->getJson('/admin/activity/status')->assertForbidden();
        $u->forceFill(['is_super_admin'=>true])->save();$response=$this->get('/admin/activity')->assertOk()->assertSee('Actividad del sitio')->assertSee('no garantiza')->assertDontSee('data-presence',false);
        if($dir=getenv('PRESENCE_PREVIEW_DIRECTORY'))file_put_contents($dir.'/monitor.html',$response->getContent());
        $this->getJson('/admin/activity/status')->assertOk()->assertHeader('Cache-Control','no-store, private');
        $u->forceFill(['is_active'=>false])->save();$this->get('/admin/activity')->assertRedirect('/login');
    }
    public function test_html_instrumentation_excludes_bots_without_counting_get(): void {
        $this->withHeader('User-Agent','Mozilla/5.0')->get('/presence-fixture')->assertOk()->assertSee('data-presence',false);
        $this->withHeader('User-Agent','Googlebot')->get('/presence-fixture')->assertOk()->assertDontSee('data-presence',false);
        $this->assertSame(0,app(SitePresence::class)->snapshot()['total']);
    }
    public function test_sites_are_isolated(): void {
        $this->beat($this->requestFor());config(['app.url'=>'https://efra.biz']);$this->assertSame(0,app(SitePresence::class)->snapshot()['total']);
    }
    public function test_http_heartbeat_and_actual_csrf(): void {
        $this->withHeader('User-Agent','Mozilla/5.0');$page=$this->get('/presence-fixture')->assertOk();preg_match('/data-ticket="([^"]+)"/',$page->getContent(),$m);
        $this->withCookie(config('session.cookie'), $this->app['session']->getId())->withCredentials();
        $this->postJson('/presence/heartbeat',['ticket'=>html_entity_decode($m[1])])->assertOk();$this->assertSame(1,app(SitePresence::class)->snapshot()['anonymous']);
        $this->app->instance('env','local');$this->postJson('/presence/heartbeat',['ticket'=>html_entity_decode($m[1])])->assertStatus(419);
    }

    public function test_real_login_and_logout_remove_previous_presence(): void {
        [$user,$org]=$this->member();$this->withHeader('User-Agent','Mozilla/5.0');$page=$this->get('/presence-fixture')->assertOk();
        preg_match('/data-ticket="([^"]+)"/',$page->getContent(),$m);$this->withCookie(config('session.cookie'),$this->app['session']->getId())->withCredentials();
        $this->postJson('/presence/heartbeat',['ticket'=>html_entity_decode($m[1])])->assertOk();
        $this->post('/login',['email'=>$user->email,'password'=>'password'])->assertRedirect();
        $this->assertSame(0,app(SitePresence::class)->snapshot()['anonymous']);
        $this->withCookie(config('session.cookie'),$this->app['session']->getId())->withSession(['organization_id'=>$org->id]);
        $page=$this->get('/presence-fixture')->assertOk();preg_match('/data-ticket="([^"]+)"/',$page->getContent(),$m);
        $this->withCookie(config('session.cookie'),$this->app['session']->getId());
        $this->postJson('/presence/heartbeat',['ticket'=>html_entity_decode($m[1])])->assertOk();$this->assertSame(1,app(SitePresence::class)->snapshot()['identified']);
        $this->post('/logout')->assertRedirect('/login');$this->assertSame(0,app(SitePresence::class)->snapshot()['identified']);
    }
    public function test_technical_poll_and_health_checks_do_not_add_human_presence(): void {
        $this->withHeader('User-Agent','Mozilla/5.0')->getJson('/presence-fixture')->assertDontSee('data-presence',false);
        $this->get('/up')->assertOk()->assertDontSee('data-presence',false);$this->assertSame(0,app(SitePresence::class)->snapshot()['total']);
    }
    public function test_cross_site_and_bot_heartbeats_are_rejected(): void {
        $this->withHeaders(['User-Agent'=>'Googlebot'])->postJson('/presence/heartbeat',['ticket'=>'fixture'])->assertForbidden();
        $this->withHeaders(['User-Agent'=>'Mozilla/5.0','Sec-Fetch-Site'=>'cross-site'])->postJson('/presence/heartbeat',['ticket'=>'fixture'])->assertForbidden();
    }
    public function test_capacity_overflow_does_not_evict_existing_presence_or_claim_safety(): void {
        $p=app(SitePresence::class);$this->beat($this->requestFor());$state=Cache::store('file')->get($p->key());
        for($i=0;$i<1000;$i++)$state['rows']['fixture-'.$i]=['user'=>null,'organization'=>null,'section'=>'Inicio','seen'=>now()->timestamp];
        Cache::store('file')->put($p->key(),$state,180);$this->assertSame(503,$this->beat($this->requestFor()));$this->assertFalse($p->snapshot()['reliable']);
    }

    public function test_unavailable_cache_returns_503_from_heartbeat(): void {
        $this->withHeader('User-Agent','Mozilla/5.0');$page=$this->get('/presence-fixture');preg_match('/data-ticket="([^"]+)"/',$page->getContent(),$m);
        $this->withCookie(config('session.cookie'),$this->app['session']->getId())->withCredentials();
        Cache::shouldReceive('purge')->andReturnNull();Cache::shouldReceive('store')->andThrow(new \RuntimeException('fixture'));
        $this->postJson('/presence/heartbeat',['ticket'=>html_entity_decode($m[1])])->assertStatus(503)->assertExactJson(['available'=>false]);
    }
    public function test_concurrent_writers_preserve_all_browser_rows(): void {
        $code='require '.var_export(base_path('tests/Support/test-bootstrap.php'),true).';'
            .'$app=require '.var_export(base_path('bootstrap/app.php'),true).';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();Tests\\Support\\TestDatabaseSafety::install($app);'
            .'config(["app.url"=>"http://localhost","cache.stores.file.path"=>'.var_export($this->directory,true).',"cache.stores.file.lock_path"=>'.var_export($this->directory,true).']);'
            .'Illuminate\\Support\\Facades\\Cache::purge("file");'
            .'$s=new Illuminate\\Session\\Store("fixture",new Illuminate\\Session\\ArraySessionHandler(120));$s->start();'
            .'$r=Illuminate\\Http\\Request::create("/presence/heartbeat","POST",[],[],[],["REMOTE_ADDR"=>"127.0.0.1"]);$r->setLaravelSession($s);$r->setUserResolver(fn()=>null);'
            .'$p=app(App\\Services\\SitePresence::class);$result=$p->beat($r,["organization"=>null,"section"=>"Inicio"]);exit($result===200?0:1);';
        $processes=[];
        for($i=0;$i<4;$i++){$process=new \Symfony\Component\Process\Process([PHP_BINARY,'-r',$code],base_path(),['APP_ENV'=>'testing','ACERCA_BILLING_LAB'=>'0','DB_CONNECTION'=>'sqlite','DB_DATABASE'=>':memory:','DB_URL'=>'','LABOR502_PG_MANIFEST'=>false,'DA01A_PG_MANIFEST'=>false,'DA01B_PG_MANIFEST'=>false,'ACERCA_PG18_LINUX_MANIFEST'=>false]);$process->setTimeout(45);$process->start();$processes[]=$process;}
        try{foreach($processes as $process){$this->assertSame(0,$process->wait(),$process->getErrorOutput());}}
        finally{foreach($processes as $process)if($process->isRunning())$process->stop();}
        $this->assertSame(4,app(SitePresence::class)->snapshot()['anonymous']);
    }
}
