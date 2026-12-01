<?php
namespace Tests\Feature;
use App\Services\SitePolicy;
use App\Billing\{MercadoPagoBillingGateway, BillingFailure};
use Illuminate\Support\Facades\{Route,Http};
use Tests\TestCase;

class SiteIdentityTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;
    protected function setUp(): void {
        parent::setUp();
        config(['acerca.site_mode'=>'demo','app.url'=>'https://efra.biz', 'acerca.demo.allow_payment_tests'=>false, 'acerca.demo.allow_public_registration'=>false]);
        Route::get('/identity-fixture', fn()=>response('<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Prueba</title></head><body><main><h1>Fidelización</h1><form><input name="name" aria-label="Nombre"></form></main></body></html>'));
        Route::get('/identity-private', fn()=>response('<html><head></head><body>Panel</body></html>'))->middleware('auth');
        Route::get('/identity-welcome/{codigo}', fn()=>view('loyalty.welcome', ['page'=>['business'=>'Café de demostración','program'=>'Programa de visitas','privacy_url'=>'https://efra.biz/privacidad']]));
        Route::get('/identity-admin-view', fn()=>view('layouts.admin'))->middleware('web');
        Route::get('/identity-json',fn()=>response()->json(['pending'=>0]));
        Http::preventStrayRequests();
    }
    public function test_demo_html_and_fixed_commercial_link(): void {
        $r=$this->get('https://efra.biz/identity-fixture')->assertOk()->assertHeader('X-Robots-Tag','noindex, nofollow');
        $r->assertSee('Entorno de demostración')->assertSee('https://acerca.mx')->assertSee('name="robots"',false);
        $dir=getenv('SITE_PREVIEW_DIRECTORY');if($dir) {
            file_put_contents($dir.'/demo.html',$this->get('https://efra.biz/identity-welcome/fixture')->assertOk()->getContent());
        }
    }
    public function test_authenticated_panel_has_demo_notice(): void {
        $this->actingAs(\App\Models\User::factory()->make(['id'=>999,'is_super_admin'=>false]));
        $r=$this->get('https://efra.biz/identity-private')->assertOk()->assertSee('Panel')->assertSee('acerca-demo-banner');
        if ($dir=getenv('SITE_PREVIEW_DIRECTORY')) file_put_contents($dir.'/admin-demo.html',$this->get('https://efra.biz/identity-admin-view')->assertOk()->getContent());
    }
    public function test_production_is_unchanged(): void {
        config(['acerca.site_mode'=>'production','app.url'=>'https://acerca.mx']);
        $this->get('https://acerca.mx/identity-fixture')->assertOk()->assertHeaderMissing('X-Robots-Tag')->assertDontSee('acerca-demo-banner')->assertDontSee('name="robots"',false);
        $this->assertTrue(app(SitePolicy::class)->commercialRegistrationAllowed());
    }
    public function test_host_cannot_enable_demo_or_redirect_identity(): void {
        $this->get('https://acerca.mx/identity-fixture')->assertStatus(503);
        $this->get('https://evil.invalid/identity-fixture')->assertStatus(503);
    }
    public function test_each_demo_hostname_requires_its_matching_app_url(): void {
        foreach (SitePolicy::DEMO_HOSTS as $host) {
            config(['acerca.site_mode'=>'demo','app.url'=>'https://'.$host]);
            $this->assertTrue(app(SitePolicy::class)->valid(), $host.' should be a valid configured demo hostname.');
            $this->assertTrue(app(SitePolicy::class)->demo());
            $this->get('https://'.$host.'/identity-fixture')->assertOk()->assertHeader('X-Robots-Tag','noindex, nofollow');
        }

        config(['acerca.site_mode'=>'demo','app.url'=>'https://efra.biz']);
        $this->get('https://acerca.efra.biz/identity-fixture')->assertStatus(503);
        $this->get('https://unauthorized.invalid/identity-fixture')->assertStatus(503);
    }
    public function test_production_rejects_every_demo_hostname(): void {
        config(['acerca.site_mode'=>'production','app.url'=>'https://acerca.mx']);
        $this->get('https://acerca.mx/identity-fixture')->assertOk();
        foreach (SitePolicy::DEMO_HOSTS as $host) {
            $this->get('https://'.$host.'/identity-fixture')->assertStatus(503);
        }
    }
    public function test_wrong_domain_configuration_fails_closed(): void {
        config(['acerca.site_mode'=>'demo','app.url'=>'https://acerca.mx']);
        $this->assertFalse(app(SitePolicy::class)->valid());
        $this->assertFalse(app(SitePolicy::class)->realPaymentsAllowed());
        $this->get('https://acerca.mx/identity-fixture')->assertStatus(503);
        config(['acerca.site_mode'=>'production','app.url'=>'https://efra.biz']);
        $this->assertFalse(app(SitePolicy::class)->valid());
    }
    public function test_unknown_mode_fails_closed(): void {
        config(['acerca.site_mode'=>'demoo']);$this->get('https://efra.biz/identity-fixture')->assertStatus(503);
    }
    public function test_json_polling_is_not_modified(): void {
        $this->get('https://efra.biz/identity-json')->assertOk()->assertExactJson(['pending'=>0])->assertHeader('X-Robots-Tag','noindex, nofollow');
    }
    public function test_errors_and_auth_redirect_are_noindex(): void {
        $this->get('https://efra.biz/not-a-real-route')->assertNotFound()->assertHeader('X-Robots-Tag','noindex, nofollow');
        $this->get('https://efra.biz/identity-private')->assertRedirect()->assertHeader('X-Robots-Tag','noindex, nofollow');
    }
    public function test_policy_blocks_live_mutations_before_http(): void {
        config(['mercadopago.enabled'=>true,'mercadopago.environment'=>'production','mercadopago.credential_type'=>'production','mercadopago.access_token'=>'APP_USR-fixture']);
        try {app(MercadoPagoBillingGateway::class)->createPlan([], 'fixture');$this->fail('Must deny');}catch(BillingFailure $e){$this->assertStringContainsString('site_payment_policy_denied',$e->getMessage());}
        Http::assertNothingSent();$this->assertFalse(app(SitePolicy::class)->commercialRegistrationAllowed());
    }
    public function test_explicit_sandbox_remains_available(): void {
        config(['acerca.demo.allow_payment_tests'=>true]);
        config(['mercadopago.enabled'=>true,'mercadopago.environment'=>'sandbox','mercadopago.credential_type'=>'test','mercadopago.access_token'=>'TEST-fixture']);
        Http::fake(['api.mercadopago.com/*'=>Http::response(['id'=>'test-plan'],200)]);
        $this->assertSame('test-plan',app(MercadoPagoBillingGateway::class)->createPlan([], 'fixture')['id']);Http::assertSentCount(1);
    }
    public function test_demo_rejects_mislabeled_live_credentials(): void {
        config(['acerca.demo.allow_payment_tests'=>true]);
        config(['mercadopago.environment'=>'sandbox','mercadopago.credential_type'=>'test','mercadopago.access_token'=>'APP_USR-fixture']);
        $this->expectException(BillingFailure::class);app(SitePolicy::class)->assertPaymentMutationAllowed();
    }
    public function test_shared_seo_is_demo_labeled_and_production_canonical_is_preserved(): void {
        $html=view('layouts.public')->render();$this->assertStringContainsString('Demostración',$html);$this->assertStringNotContainsString('rel="canonical"',$html);
        config(['acerca.site_mode'=>'production','app.url'=>'https://acerca.mx']);
        $html=view('layouts.public')->render();$this->assertStringContainsString('rel="canonical"',$html);$this->assertStringNotContainsString('Demostración',$html);
        $this->get('https://acerca.mx/robots.txt')->assertOk()->assertDontSee('Disallow: /')->assertSee('Sitemap: https://acerca.mx/sitemap.xml');
    }
    public function test_disabled_payment_tests_block_sandbox_but_preserve_reads(): void {
        config(['mercadopago.enabled'=>true,'mercadopago.environment'=>'sandbox','mercadopago.credential_type'=>'test','mercadopago.access_token'=>'TEST-fixture']);
        Http::fake(['api.mercadopago.com/*'=>Http::response(['id'=>'historical-plan'],200)]);
        try { app(MercadoPagoBillingGateway::class)->createPlan([], 'fixture'); $this->fail('Must deny'); }
        catch (BillingFailure $e) { $this->assertSame('site_payment_policy_denied', $e->getMessage()); }
        Http::assertNothingSent();
        $this->assertSame('historical-plan', app(MercadoPagoBillingGateway::class)->getPlan('historical-plan')['id']);
        Http::assertSentCount(1);
    }
    public function test_commercial_switches_are_independent_and_strict(): void {
        $policy=app(SitePolicy::class);
        $this->assertFalse($policy->commercialRegistrationAllowed());
        config(['acerca.demo.allow_public_registration'=>true]);
        $this->assertTrue($policy->commercialRegistrationAllowed());
        $this->assertFalse($policy->realPaymentsAllowed());
        config(['acerca.demo.allow_public_registration'=>'true']);
        $this->assertFalse($policy->commercialRegistrationAllowed());
        $this->expectException(BillingFailure::class);
        $policy->assertPaymentMutationAllowed();
    }
    public function test_enabled_switch_cannot_allow_production_payments(): void {
        config(['acerca.demo.allow_payment_tests'=>true,'mercadopago.environment'=>'production','mercadopago.credential_type'=>'production','mercadopago.access_token'=>'APP_USR-fixture']);
        $this->expectException(BillingFailure::class);
        app(SitePolicy::class)->assertPaymentMutationAllowed();
    }
    public function test_checkout_service_is_blocked_before_readiness_or_writes(): void {
        $this->expectException(BillingFailure::class);
        $this->expectExceptionMessage('site_payment_policy_denied');
        app(\App\Billing\ProviderScope::class)->checkout();
    }
    public function test_service_mutations_fail_before_provider_calls_or_operation_creation(): void {
        $operations=app(\App\Billing\BillingOperations::class);
        $count=\App\Models\BillingOperation::count();
        foreach ([
            fn()=>$operations->syncPlan(new \App\Models\Plan()),
            fn()=>$operations->start(new \App\Models\Organization(), new \App\Models\BillingPlanVersion(), 'fixture@example.test', 'fixture', 'fixture'),
            fn()=>$operations->cancel(new \App\Models\Subscription()),
        ] as $action) {
            try { $action(); $this->fail('Must deny'); }
            catch (BillingFailure $e) { $this->assertSame('site_payment_policy_denied', $e->getMessage()); }
        }
        Http::assertNothingSent();
        $this->assertSame($count, \App\Models\BillingOperation::count());
    }
}
