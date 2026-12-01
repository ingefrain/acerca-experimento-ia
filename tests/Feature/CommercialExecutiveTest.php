<?php

namespace Tests\Feature;

use App\Models\{AccountActivation, Charge, Organization, Plan, User};
use App\Services\{AccountActivationService, BillingService, CommercialCatalogInitializer};
use Illuminate\Support\Facades\{DB, Gate, Hash, Notification, Password};
use Tests\TestCase;

class CommercialExecutiveTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;
    private User $super;
    private User $executive;
    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Support\TestDatabaseSafety::assertConnection(DB::connection()->getConfig());
        Notification::fake();
        $this->super = User::factory()->superAdmin()->create();
        $this->executive = User::factory()->create();
        $this->executive->forceFill(['internal_role' => 'commercial_executive'])->save();
        $this->organization = Organization::create(['name' => 'Empresa ficticia', 'slug' => 'commercial-test', 'is_active' => true]);
        app(CommercialCatalogInitializer::class)->initialize();
        app(CommercialCatalogInitializer::class)->initializeOffers(false, true);
    }

    public function test_admin_entry_and_login_from_another_device_use_commercial_landing(): void
    {
        $this->actingAs($this->executive)->get('/admin')->assertRedirect(route('admin.clients.index'));
        $this->get(route('admin.clients.index'))->assertOk();
        $this->post('/logout');
        $this->executive->forceFill(['password' => 'Testing!SafePassword2026'])->save();
        foreach (['/admin', '/admin/plans'] as $intended) {
            $this->withSession(['url.intended' => url($intended)])->post('/login', [
                'email' => $this->executive->email, 'password' => 'Testing!SafePassword2026', 'remember' => 1,
            ])->assertRedirect(route('admin.clients.index'))->assertSessionMissing('url.intended')
                ->assertCookie(auth()->guard()->getRecallerName());
            $this->get('/admin')->assertRedirect(route('admin.clients.index'));
            $this->get('/admin/plans')->assertForbidden();
            $this->assertFalse(Gate::allows('internal'));
            $this->post('/logout');
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_used_and_expired_executive_invitations_explain_login_without_changing_credentials(): void
    {
        [$user, $url] = app(AccountActivationService::class)->inviteExecutive([
            'name' => 'Invitado ficticio', 'email' => 'invited@example.test',
        ], $this->super->id);
        $token = basename($url);
        $fields = ['email' => $user->email, 'password' => 'Testing!SafePassword2026', 'password_confirmation' => 'Testing!SafePassword2026'];
        $this->get($url)->assertOk();
        $this->post(route('activation.store', $token), $fields)->assertRedirect(route('admin.clients.index'));
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $hash = $user->fresh()->password;
        $this->get($url)->assertStatus(410)->assertSee('Esta invitación ya fue utilizada. Puedes iniciar sesión con tu cuenta')->assertSee('Iniciar sesión')->assertDontSee($user->email);
        $this->post(route('activation.store', $token), $fields)->assertStatus(410);
        $this->assertSame($hash, $user->fresh()->password);
        $this->post('/login', ['email' => $user->email, 'password' => $fields['password']])->assertRedirect(route('admin.clients.index'));
        $this->get('/admin')->assertRedirect(route('admin.clients.index'));
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        [$pending, $expiredUrl] = app(AccountActivationService::class)->inviteExecutive([
            'name' => 'Pendiente ficticio', 'email' => 'expired@example.test',
        ], $this->super->id);
        AccountActivation::where('user_id', $pending->id)->update(['expires_at' => now()->subMinute()]);
        $this->get($expiredUrl)->assertStatus(410)->assertSee('Este enlace de invitación ha caducado')->assertSee('Solicita una nueva invitación')->assertSee('Iniciar sesión');
        $this->assertTrue($pending->fresh()->activation_pending);
    }

    public function test_missing_csrf_causes_419_independently_of_invitation_state(): void
    {
        $middleware = new class($this->app, $this->app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {
            protected function runningUnitTests() { return false; }
        };
        $this->app->instance(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $middleware);
        [$user, $url] = app(AccountActivationService::class)->inviteExecutive([
            'name' => 'Sesión ficticia', 'email' => 'csrf@example.test',
        ], $this->super->id);
        $hash = $user->password;
        $fields = ['email' => $user->email, 'password' => 'Testing!SafePassword2026', 'password_confirmation' => 'Testing!SafePassword2026'];
        $this->get($url)->assertOk();
        $this->post($url, $fields)->assertStatus(419)->assertSee('Tu sesión ha expirado')->assertSee('Iniciar sesión');
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertNull(AccountActivation::where('user_id', $user->id)->value('used_at'));
        $this->withSession(['_token' => 'safe-session-token'])->post($url, $fields + ['_token' => 'safe-session-token'])->assertRedirect(route('admin.clients.index'));
        $this->post($url, $fields)->assertStatus(419);
        $this->withSession(['_token' => 'safe-session-token'])->post('/logout', ['_token' => 'safe-session-token']);
        $this->get($url)->assertStatus(410)->assertSee('Esta invitación ya fue utilizada');
    }

    public function test_superadmin_invites_secure_internal_account_and_activation_is_single_use(): void
    {
        $this->actingAs($this->super)->get(route('admin.account'))->assertOk()->assertSee('Invitar Ejecutivo comercial');
        $this->post(route('admin.account.commercial-invitations'), ['name' => 'Ejecutivo ficticio', 'email' => 'executive@example.test'])->assertRedirect()->assertSessionHas('activation_link');
        $user = User::where('email', 'executive@example.test')->firstOrFail();
        $activation = AccountActivation::where('user_id', $user->id)->firstOrFail();
        $this->assertFalse($user->is_super_admin);
        $this->assertTrue($user->isCommercialExecutive());
        $this->assertNull($activation->organization_id);
        $this->assertSame($this->super->id, $activation->created_by);
        $url = \Illuminate\Support\Facades\Crypt::decryptString(session('activation_link'));
        $token = basename($url);
        $this->assertSame(hash('sha256', $token), $activation->token_hash);
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertOk()->assertSee('ACERCA');
        $fields = ['email' => $user->email, 'password' => 'Testing!SafePassword2026', 'password_confirmation' => 'Testing!SafePassword2026'];
        $activationResponse = $this->post(route('activation.store', $token), $fields)->assertRedirect(route('admin.clients.index'));
        $this->assertAuthenticatedAs($user);
        $activationResponse->assertCookie(auth()->guard()->getRecallerName());
        $this->assertSame(30 * 24 * 60, (new \ReflectionProperty(auth()->guard(), 'rememberDuration'))->getValue(auth()->guard()));
        $this->assertTrue(Hash::check($fields['password'], $user->fresh()->password));
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->post(route('activation.store', $token), $fields)->assertStatus(410);
        $this->post('/login', ['email' => $user->email, 'password' => $fields['password'], 'remember' => 1])->assertRedirect(route('admin.clients.index'));
        $this->assertSame(30 * 24 * 60, (new \ReflectionProperty(auth()->guard(), 'rememberDuration'))->getValue(auth()->guard()));
    }

    public function test_commercial_pages_render_without_forbidden_actions_and_search_only_returns_organizations(): void
    {
        $this->actingAs($this->executive);
        $this->assertFalse(Gate::allows('internal'));
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.clients.index'));
        foreach (['admin.clients.index', 'admin.clients.create', 'admin.billing.index', 'admin.operations.followups', 'admin.account', 'admin.privacy.show'] as $route) {
            $this->get(route($route))->assertOk();
        }
        foreach (['summary','access','subscription','billing','followup','history'] as $section) {
            $this->get(route('admin.organizations.show', [$this->organization, 'section' => $section]))->assertOk()
                ->assertDontSee('Registrar pago')->assertDontSee('Guardar estado comercial')->assertDontSee('Guardar nota interna')->assertDontSee('Programar seguimiento')
                ->assertDontSee('Mercado Pago · Pruebas')->assertDontSee('Editar cargo')->assertDontSee('Crear usuario interno');
        }
        $this->get(route('admin.members.index', $this->organization))->assertOk()->assertSee('Crear usuario');
        $this->get(route('admin.operations.search', ['q' => 'Empresa']))->assertOk()->assertSee('Empresa ficticia');
        $this->get(route('admin.clients.index'))->assertDontSee(route('admin.plans.index'), false)->assertDontSee(route('admin.smart-links.index'), false);
        $this->get(route('admin.privacy.show'))->assertDontSee(route('admin.privacy.store'), false)->assertDontSee(route('admin.subscription'), false)->assertDontSee(route('admin.privacy.close'), false);
    }

    public function test_unlisted_admin_routes_do_not_expose_protected_resources(): void
    {
        $this->actingAs($this->executive);
        $tested = 0;
        foreach (app('router')->getRoutes() as $route) {
            $name = $route->getName();
            if (! $name || ! str_starts_with($name, 'admin.') || ($name === 'admin.home' || in_array($name, \App\Services\CommercialAccess::ACTIONS, true))) continue;
            $parameters = array_fill_keys($route->parameterNames(), 999999);
            if (array_key_exists('folio', $parameters)) $parameters['folio'] = (string) \Illuminate\Support\Str::ulid();
            $method = array_values(array_diff($route->methods(), ['HEAD']))[0];
            $response = $this->json($method, route($name, $parameters), []);
            $this->assertContains($response->getStatusCode(), [403, 404, 429], 'Unexpected access result for '.$name);
            $tested++;
        }
        $this->assertGreaterThan(70, $tested);
        $this->get(route('admin.organizations.show', [$this->organization, 'section'=>'privacy']))->assertForbidden();
    }

    public function test_organization_and_manual_charge_keep_real_actor_and_reject_spoofing(): void
    {
        $this->actingAs($this->executive);
        $this->postJson(route('admin.organizations.store'), ['name'=>'Nuevo ficticio','slug'=>'new-commercial','is_active'=>true])->assertRedirect();
        $this->assertSame($this->executive->id, Organization::where('slug','new-commercial')->value('created_by'));
        $fields=['kind'=>'manual','amount'=>'199.00','due_date'=>now()->toDateString(),'concept'=>'Tarjeta NFC ficticia','currency'=>'MXN'];
        $this->postJson(route('admin.charges.store',$this->organization),$fields)->assertRedirect();
        $charge=Charge::firstOrFail();
        $this->assertSame($this->executive->id,$charge->created_by);
        $this->assertSame('pending',$charge->status);
        $this->assertSame('MXN',$charge->currency);
        foreach ([['kind'=>'subscription'],['currency'=>'USD'],['status'=>'paid'],['created_by'=>$this->super->id],['subscription_id'=>5],['amount'=>0],['concept'=>''],['internal_role'=>'commercial_executive'],['is_super_admin'=>true]] as $bad) {
            $this->postJson(route('admin.charges.store',$this->organization),array_replace($fields,$bad))->assertUnprocessable();
        }
        $this->assertSame(1,Charge::count());
        $this->assertNull(app(\App\Tenancy\OrganizationContext::class)->user);
    }

    public function test_assignments_preserve_prices_reject_inactive_plans_and_attribute_conditions(): void
    {
        $this->actingAs($this->executive);
        $plan=Plan::where('is_active',true)->firstOrFail();
        $fields=['plan_id'=>$plan->id,'status'=>'active','starts_at'=>now()->toDateString()];
        $this->postJson(route('admin.subscriptions.store',$this->organization),$fields)->assertRedirect();
        $sub=$this->organization->currentSubscription()->firstOrFail();
        $this->assertSame($plan->price,$sub->amount);
        $this->assertSame($this->executive->id,$sub->commercial_terms_confirmed_by);
        $this->postJson(route('admin.subscriptions.store',$this->organization),$fields+['amount'=>1])->assertUnprocessable();
        $this->postJson(route('admin.subscriptions.store',$this->organization),array_replace($fields,['status'=>'suspended']))->assertUnprocessable();
        $plan->update(['is_active'=>false]);
        $this->postJson(route('admin.subscriptions.store',$this->organization),$fields)->assertUnprocessable();
        $this->assertSame(1,$this->organization->subscriptions()->count());
    }

    public function test_guided_client_creation_starts_trial_without_charge_and_keeps_actors(): void
    {
        $this->actingAs($this->executive);
        $fields = [
            'trial_offer_plan_id' => Plan::where('slug', 'agenda')->value('id'),
            'organization' => ['name'=>'Alta comercial ficticia','is_active'=>true],
            'branch' => ['enabled'=>false],
            'user' => ['name'=>'Cliente nuevo','email'=>'guided-commercial@example.test','is_active'=>true],
            'subscription' => ['plan_id'=>Plan::where('is_active',true)->value('id'),'status'=>'active','starts_at'=>now()->toDateString()],
            'charge' => ['enabled'=>1,'amount'=>'199.00','due_date'=>now()->toDateString(),'concept'=>'Producto adicional ficticio'],
        ];
        $this->postJson(route('admin.clients.store'), $fields)->assertRedirect()->assertSessionHasNoErrors();
        $organization = Organization::where('name', $fields['organization']['name'])->firstOrFail();
        $this->assertSame(0, $organization->charges()->count());
        $this->assertTrue($organization->currentSubscription->is_free_trial);
        $this->assertSame($this->executive->id, $organization->created_by);
        $this->assertSame($this->executive->id, $organization->currentSubscription->commercial_terms_confirmed_by);
        $this->assertSame($this->executive->id, $organization->users()->firstOrFail()->latestActivation->created_by);
    }

    public function test_internal_invitation_expires_is_revocable_and_rejects_sensitive_fields(): void
    {
        $this->actingAs($this->super);
        $fields = ['name'=>'Invitado','email'=>'pending-executive@example.test'];
        $this->postJson(route('admin.account.commercial-invitations'), $fields+['is_super_admin'=>true])->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['email'=>$fields['email']]);
        [$user,$url] = app(AccountActivationService::class)->inviteExecutive($fields, $this->super->id);
        $service = app(AccountActivationService::class);
        $this->assertTrue($user->activation_pending);
        $this->actingAs($user)->get(route('admin.clients.index'))->assertRedirect(route('login'));
        $new = $service->issueExecutive($user, $this->super->id);
        $this->assertNull($service->inspect(basename($url)));
        $this->assertNotNull($service->inspect(basename($new)));
        $this->travel(49)->hours();
        $this->assertNull($service->inspect(basename($new)));
    }

    public function test_organizational_invitations_cannot_create_or_attach_internal_users(): void
    {
        $this->actingAs($this->executive);
        $fields=['name'=>'Cliente ficticio','email'=>'client-commercial@example.test','role'=>'organization_admin'];
        foreach ([['internal_role'=>'commercial_executive'],['is_super_admin'=>true],['role'=>'commercial_executive']] as $bad) {
            $this->postJson(route('admin.members.store',$this->organization),array_replace($fields,$bad))->assertUnprocessable();
        }
        $this->postJson(route('admin.members.store',$this->organization),$fields)->assertRedirect();
        $user=User::where('email',$fields['email'])->firstOrFail();
        $this->assertNull($user->internal_role);
        $this->assertSame($this->executive->id,AccountActivation::where('user_id',$user->id)->value('created_by'));
        $this->postJson(route('admin.members.store',$this->organization),['user_id'=>$this->executive->id,'role'=>'organization_admin'])->assertUnprocessable();
        $this->postJson(route('admin.members.activation',[$this->organization,$user->id]))->assertRedirect();
    }

    public function test_organization_users_have_no_new_privileges_and_superadmin_still_has_access(): void
    {
        $user=User::factory()->create();$this->organization->users()->attach($user,['role'=>'organization_admin','is_active'=>true]);
        app(BillingService::class)->subscribe($this->organization,['plan_id'=>Plan::where('is_active',true)->value('id'),'status'=>'active','starts_at'=>now(config('acerca.timezone'))->toDateString()]);
        $this->actingAs($user)->get(route('admin.clients.index'))->assertForbidden();
        $this->post(route('admin.account.commercial-invitations'),['name'=>'X','email'=>'x@example.test'])->assertForbidden();
        $this->get(route('admin.members.index',$this->organization))->assertOk();
        $this->actingAs($this->super)->get(route('admin.plans.index'))->assertOk();
        $this->get(route('admin.commercial-solutions.index'))->assertOk();
        $this->assertTrue(Gate::allows('internal'));
    }

    public function test_pending_disabled_and_revoked_internal_accounts_cannot_access_and_recovery_works(): void
    {
        [$user,$url]=app(AccountActivationService::class)->inviteExecutive(['name'=>'Otro','email'=>'other-executive@example.test'],$this->super->id);
        $token=basename($url);$user->forceFill(['is_active'=>false])->save();
        $this->assertNull(app(AccountActivationService::class)->inspect($token));
        $this->actingAs($user)->get(route('admin.clients.index'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs($this->executive)->post('/logout')->assertRedirect();$this->assertGuest();
        $token=Password::createToken($this->executive);
        $this->post(route('password.update'),['token'=>$token,'email'=>$this->executive->email,'password'=>'Renewed!Password2026','password_confirmation'=>'Renewed!Password2026'])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('Renewed!Password2026',$this->executive->fresh()->password));
        $this->executive->forceFill(['internal_role'=>null])->save();
        $this->actingAs($this->executive)->get(route('admin.clients.index'))->assertForbidden();
    }
}
