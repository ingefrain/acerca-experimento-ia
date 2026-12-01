<?php

namespace Tests\Feature;

use App\Attendance\EmployeeAccess;
use App\Models\EmployeeAccessGrant;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesEmployeeAccess;
use Tests\TestCase;

class EmployeeAccessTest extends TestCase
{
    use CreatesEmployeeAccess, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->employeeFixtures();
    }

    public function test_employee_login_lands_in_personal_area_without_admin_membership_or_welcome(): void
    {
        $this->accessGrant($this->employee, $this->employerA);
        $this->withSession(['url.intended' => route('admin.dashboard')])->post('/login', [
            'email' => 'ANA@EXAMPLE.TEST', 'password' => 'password', 'remember' => '1',
        ])->assertRedirect(route('employee.home'));
        $response = $this->get('/mi-espacio')->assertOk()->assertSee('Ana Torres')->assertSee($this->employerA->name)
            ->assertDontSee('Panel de gestión')->assertDontSee('data-presence')->assertSee('El registro de asistencia no está habilitado para esta organización.');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/login')->assertRedirect(route('employee.home'));
        foreach (['/admin/', '/admin/account', '/admin/clients', '/admin/employee-access', '/admin/smart-links'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertDatabaseMissing('organization_user', ['user_id' => $this->employee->id]);
    }

    public function test_dual_role_keeps_legacy_landing_and_explicit_switch(): void
    {
        $this->accessGrant($this->dual, $this->employerA);
        $this->post('/login', ['email' => $this->dual->email, 'password' => 'password'])->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/account')->assertOk()->assertSee('Mi espacio laboral');
        $this->get('/mi-espacio')->assertOk()->assertSee('Panel de gestión');
        $this->assertDatabaseHas('organization_user', ['user_id' => $this->dual->id, 'role' => 'organization_admin', 'is_active' => true]);
    }

    public function test_two_organizations_require_explicit_personal_context_separate_from_admin(): void
    {
        $this->accessGrant($this->dual, $this->employerA);
        $this->accessGrant($this->dual, $this->employerB, 'historical');
        $this->actingAs($this->dual)->withSession(['organization_id' => $this->employerA->id]);
        $this->get('/mi-espacio')->assertRedirect(route('employee.organizations'));
        $this->get('/mi-espacio/organizaciones')->assertOk()->assertSee($this->employerA->name)->assertSee($this->employerB->name);
        $this->post('/mi-espacio/contexto', ['organization_id' => $this->employerB->id])->assertRedirect(route('employee.home'));
        $this->get('/mi-espacio')->assertOk()->assertSee($this->employerB->name)->assertSee('Histórico')->assertDontSee($this->employerA->name);
        $this->assertSame($this->employerA->id, session('organization_id'));
        $this->get('/admin/account')->assertOk()->assertSee('Mi espacio laboral');
    }

    public function test_absent_foreign_and_forged_contexts_fail_closed(): void
    {
        $this->actingAs($this->employee)->get('/mi-espacio')->assertForbidden();
        $this->accessGrant($this->employee, $this->employerA);
        $this->post('/mi-espacio/contexto', ['organization_id' => $this->employerB->id])->assertNotFound();
        $this->withSession(['employee_organization_id' => $this->employerB->id])->get('/mi-espacio')->assertForbidden();
        $this->assertNull(session('employee_organization_id'));
        $this->withSession(['employee_organization_id' => $this->employerA->id])->get('/mi-espacio')->assertOk();
    }

    public function test_pending_holder_must_accept_with_own_password_and_cannot_edit_security_yet(): void
    {
        $grant = $this->accessGrant($this->employee, $this->employerA, 'pending_acceptance');
        $this->personal($this->employee, $this->employerA)->get('/mi-espacio')->assertOk()->assertSee('Revisa tu acceso');
        $this->get('/mi-espacio/cuenta/seguridad')->assertForbidden();
        $payload = ['organization_id' => $this->employerA->id, 'revision' => 1, 'confirm' => '1', 'current_password' => 'wrong'];
        $url = route('employee.access.accept', $grant->id);
        $this->post($url, $payload)->assertSessionHasErrors('current_password');
        $this->assertSame('pending_acceptance', $grant->fresh()->status);
        $this->post($url, array_replace($payload, ['current_password' => 'password']))->assertRedirect(route('employee.home'));
        $this->assertSame('active', $grant->fresh()->status);
        $this->assertDatabaseHas('employee_access_events', ['grant_id' => $grant->id, 'revision' => 2,
            'actor_user_id' => $this->employee->id, 'reason_code' => 'holder_accepted']);
        $this->post($url, array_replace($payload, ['current_password' => 'password']))->assertStatus(409);
        $this->assertDatabaseCount('employee_access_events', 2);
        $this->get('/mi-espacio')->assertOk()->assertSee('Datos de mi cuenta');
    }

    public function test_acceptance_rejects_another_person_even_in_same_tenant_and_cross_tenant_ids(): void
    {
        $mine = $this->accessGrant($this->employee, $this->employerA, 'pending_acceptance');
        $other = $this->accessGrant($this->dual, $this->employerA, 'pending_acceptance');
        $foreign = $this->accessGrant($this->employee, $this->employerB, 'pending_acceptance');
        $payload = ['organization_id' => $this->employerA->id, 'revision' => 1, 'confirm' => '1', 'current_password' => 'password'];
        $this->personal($this->employee, $this->employerA);
        foreach ([$other, $foreign] as $grant) $this->post(route('employee.access.accept', $grant->id), $payload)->assertNotFound();
        $this->post(route('employee.access.accept', $mine->id), $payload + ['user_id' => $this->dual->id])->assertSessionHasErrors('user_id');
        $this->assertDatabaseCount('employee_access_events', 3);
    }

    public function test_only_explicit_responsible_can_manage_and_no_internal_role_bypass(): void
    {
        $this->actingAs($this->dual)->get('/admin/employee-access')->assertForbidden();
        foreach ([User::factory()->superAdmin()->create(), User::factory()->create(['internal_role' => 'commercial_executive'])] as $internal) {
            $this->actingAs($internal)->get('/admin/employee-access')->assertForbidden();
            $this->get('/mi-espacio')->assertForbidden();
        }
        $this->actingAs($this->responsible)->withSession(['organization_id' => $this->employerA->id])
            ->get('/admin/employee-access')->assertOk()->assertSee($this->dual->name)->assertDontSee($this->employee->email);
        DB::table('employee_access_managers')->update(['revoked_at' => now()]);
        $this->get('/admin/employee-access')->assertForbidden();
    }

    public function test_responsible_proposes_only_scoped_candidates_and_never_assigns_account_credentials(): void
    {
        $hash = $this->dual->password;
        $this->actingAs($this->responsible)->withSession(['organization_id' => $this->employerA->id]);
        $payload = ['organization_id' => $this->employerA->id, 'user_id' => $this->dual->id, 'confirm' => '1'];
        $this->post('/admin/employee-access', $payload + ['password' => 'Seized123'])->assertSessionHasErrors('password');
        $this->post('/admin/employee-access', array_replace($payload, ['user_id' => $this->employee->id]))->assertNotFound();
        $this->post('/admin/employee-access', array_replace($payload, ['organization_id' => $this->employerB->id]))->assertForbidden();
        $this->post('/admin/employee-access', $payload)->assertRedirect();
        $this->assertDatabaseHas('employee_access_grants', ['user_id' => $this->dual->id, 'status' => 'pending_acceptance']);
        $this->assertSame($hash, $this->dual->fresh()->password);
        $this->post('/admin/employee-access', $payload)->assertSessionHasErrors('user_id');
        $this->assertDatabaseCount('employee_access_grants', 1);
        $this->assertDatabaseCount('employee_access_events', 1);
    }

    public function test_revocation_affects_only_one_grant_and_not_other_organizations_or_admin_rights(): void
    {
        $a = $this->accessGrant($this->dual, $this->employerA);
        $b = $this->accessGrant($this->dual, $this->employerB);
        $token = $this->dual->remember_token;
        $this->actingAs($this->responsible)->withSession(['organization_id' => $this->employerA->id]);
        $this->patch(route('admin.employee-access.update', $a->id), ['organization_id' => $this->employerA->id,
            'revision' => 1, 'status' => 'security_revoked', 'confirm' => '1'])->assertRedirect();
        $this->personal($this->dual, $this->employerA)->get('/mi-espacio')->assertForbidden();
        $this->assertAuthenticatedAs($this->dual);
        $this->post('/mi-espacio/contexto', ['organization_id' => $this->employerB->id])->assertRedirect();
        $this->get('/mi-espacio')->assertOk()->assertSee($this->employerB->name);
        $this->get('/admin/account')->assertOk();
        $this->assertSame('active', $b->fresh()->status);
        $this->assertTrue($this->dual->fresh()->is_active);
        $this->assertSame($token, $this->dual->fresh()->remember_token);
    }

    public function test_history_withdrawal_and_regrant_require_fresh_acceptance_and_keep_audit(): void
    {
        $grant = $this->accessGrant($this->employee, $this->employerA);
        $service = app(EmployeeAccess::class);
        $service->change($this->responsible, $this->employerA->id, $grant->id, 1, 'historical');
        $this->personal($this->employee, $this->employerA)->get('/mi-espacio')->assertOk()->assertSee('Tu acceso es histórico');
        $service->change($this->responsible, $this->employerA->id, $grant->id, 2, 'withdrawn');
        $this->get('/mi-espacio')->assertForbidden();
        $service->change($this->responsible, $this->employerA->id, $grant->id, 3, 'pending_acceptance');
        $this->assertNull($grant->fresh()->accepted_at);
        $this->personal($this->employee, $this->employerA)->get('/mi-espacio')->assertOk()->assertSee('Revisa tu acceso');
        $service->accept($this->employee, $this->employerA->id, $grant->id, 4, 'password');
        $this->assertDatabaseCount('employee_access_events', 5);
        $this->assertSame(5, $grant->fresh()->accepted_revision);
        $this->assertSame('active', $grant->fresh()->status);
    }

    public function test_stale_updates_cross_tenant_grants_and_illegal_activation_are_rejected(): void
    {
        $own = $this->accessGrant($this->employee, $this->employerA);
        $foreign = $this->accessGrant($this->employee, $this->employerB);
        $this->actingAs($this->responsible)->withSession(['organization_id' => $this->employerA->id]);
        $data = ['organization_id' => $this->employerA->id, 'revision' => 1, 'status' => 'withdrawn', 'confirm' => '1'];
        $this->patch(route('admin.employee-access.update', $foreign->id), $data)->assertNotFound();
        $this->patch(route('admin.employee-access.update', $own->id), array_replace($data, ['revision' => 99]))->assertStatus(409);
        $this->patch(route('admin.employee-access.update', $own->id), array_replace($data, ['status' => 'active']))->assertSessionHasErrors('status');
        $this->assertSame('active', $own->fresh()->status);
    }

    public function test_removed_membership_disables_management_even_with_a_manager_record(): void
    {
        $this->employerA->users()->detach($this->responsible);
        $this->actingAs($this->responsible)->get('/admin/employee-access')->assertForbidden();
        try {
            app(EmployeeAccess::class)->propose($this->responsible, $this->employerA->id, $this->dual->id);
            $this->fail('Service must reauthorize independently of middleware.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('employee_access_grants', 0);
    }

    public function test_disabled_feature_and_non_allowlisted_organizations_expose_no_access(): void
    {
        $this->accessGrant($this->employee, $this->employerA);
        config(['attendance.organization_ids' => [$this->employerB->id]]);
        $this->personal($this->employee, $this->employerA)->get('/mi-espacio')->assertForbidden();
        config(['attendance.enabled' => false]);
        $this->get('/mi-espacio')->assertNotFound();
        $this->actingAs($this->responsible)->get('/admin/employee-access')->assertNotFound();
        $queries = [];
        DB::listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
        $this->get('/admin/account')->assertOk()->assertDontSee('Mi espacio laboral');
        $this->assertFalse((bool) preg_grep('/employee_access_/', $queries));
        config(['attendance.enabled' => true]);
        $this->app->instance('env', 'production');
        $this->assertFalse(\App\Attendance\EmployeeAccessFeature::enabled());
        $this->assertFalse(app(EmployeeAccess::class)->hasAccess($this->employee));
        $this->app->instance('env', 'testing');
    }

    public function test_account_and_organization_deactivation_are_revalidated(): void
    {
        $this->accessGrant($this->employee, $this->employerA);
        $this->personal($this->employee, $this->employerA);
        $this->employerA->update(['is_active' => false]);
        $this->get('/mi-espacio')->assertForbidden();
        $this->employerA->update(['is_active' => true]);
        $this->employee->forceFill(['is_active' => false])->save();
        $this->get('/mi-espacio')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_changes_only_self_and_keeps_current_session(): void
    {
        $this->accessGrant($this->employee, $this->employerA);
        $this->post('/login', ['email' => $this->employee->email, 'password' => 'password'])->assertRedirect(route('employee.home'));
        $this->get('/mi-espacio')->assertOk();
        $other = $this->dual->password;
        $oldToken = $this->employee->remember_token;
        \Illuminate\Support\Facades\Password::createToken($this->employee);
        \Illuminate\Support\Facades\Password::createToken($this->dual);
        $data = ['organization_id' => $this->employerA->id, 'current_password' => 'password',
            'password' => 'NewPassword2026', 'password_confirmation' => 'NewPassword2026'];
        $this->put('/mi-espacio/cuenta/password', $data + ['user_id' => $this->dual->id])->assertSessionHasErrors('user_id');
        $this->put('/mi-espacio/cuenta/password', array_replace($data, ['current_password' => 'wrong']))->assertSessionHasErrors('current_password');
        $this->put('/mi-espacio/cuenta/password', array_replace($data, ['organization_id' => $this->employerB->id]))->assertForbidden();
        $this->put('/mi-espacio/cuenta/password', $data)->assertRedirect(route('employee.security'));
        $this->assertTrue(Hash::check('NewPassword2026', $this->employee->fresh()->password));
        $this->assertSame($other, $this->dual->fresh()->password);
        $this->assertNotSame($oldToken, $this->employee->fresh()->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $this->employee->email]);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $this->dual->email]);
        Auth::forgetGuards();
        $this->get('/mi-espacio/cuenta/seguridad')->assertOk();
        $this->assertDatabaseCount('employee_access_events', 1); // Password is account security, not an access-state event.
    }

    public function test_new_password_invalidates_previous_session_hash_and_remember_cookie(): void
    {
        $this->accessGrant($this->dual, $this->employerA);
        $response = $this->post('/login', ['email' => $this->dual->email, 'password' => 'password', 'remember' => '1']);
        $cookie = $response->getCookie(Auth::guard()->getRecallerName(), false);
        $oldHash = session('password_hash_web');
        $this->withSession(['employee_organization_id' => $this->employerA->id]);
        $this->put('/mi-espacio/cuenta/password', ['organization_id' => $this->employerA->id, 'current_password' => 'password',
            'password' => 'ChangedPassword2026', 'password_confirmation' => 'ChangedPassword2026'])->assertRedirect();
        Auth::forgetGuards();
        $this->withSession(['password_hash_web' => $oldHash])->get('/admin/account')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->app['session']->flush();
        Auth::forgetGuards();
        Cookie::unqueue($cookie->getName());
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get('/mi-espacio')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_csrf_is_enforced_on_personal_and_management_mutations(): void
    {
        $grant = $this->accessGrant($this->employee, $this->employerA, 'pending_acceptance');
        $middleware = new class($this->app, $this->app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {
            protected function runningUnitTests() { return false; }
        };
        $this->app->instance(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $middleware);
        $this->personal($this->employee, $this->employerA);
        $this->post('/mi-espacio/contexto', ['organization_id' => $this->employerA->id])->assertStatus(419);
        $payload = ['organization_id' => $this->employerA->id, 'revision' => 1, 'confirm' => '1', 'current_password' => 'password'];
        $this->post(route('employee.access.accept', $grant->id), $payload)->assertStatus(419);
        $this->put('/mi-espacio/cuenta/password', [])->assertStatus(419);
        $this->actingAs($this->responsible)->post('/admin/employee-access', [])->assertStatus(419);
        $this->patch(route('admin.employee-access.update', $grant->id), [])->assertStatus(419);
        $this->personal($this->employee, $this->employerA)->withSession(['_token' => 'csrf-test-token'])
            ->post(route('employee.access.accept', $grant->id), $payload + ['_token' => 'csrf-test-token'])->assertRedirect();
        $this->assertSame('active', $grant->fresh()->status);
    }

    public function test_database_rejects_duplicate_grants_cross_tenant_events_and_invalid_acceptance(): void
    {
        $grant = $this->accessGrant($this->employee, $this->employerA);
        $row = DB::table('employee_access_grants')->where('id', $grant->id)->first();
        $duplicate = (array) $row;
        unset($duplicate['id']);
        $operations = [
            fn () => DB::table('employee_access_grants')->insert($duplicate),
            fn () => DB::table('employee_access_grants')->where('id', $grant->id)->update(['revision' => 0]),
            fn () => DB::table('employee_access_grants')->where('id', $grant->id)->update(['accepted_revision' => null]),
            fn () => DB::table('employee_access_grants')->where('id', $grant->id)->update(['status' => 'unknown']),
            fn () => DB::table('employee_access_events')->insert(['organization_id' => $this->employerB->id, 'grant_id' => $grant->id,
                'actor_user_id' => $this->employee->id, 'revision' => 2, 'from_status' => 'active', 'to_status' => 'withdrawn', 'reason_code' => 'forged', 'created_at' => now()]),
            fn () => DB::table('employee_access_grants')->where('id', $grant->id)->delete(),
        ];
        foreach ($operations as $operation) {
            // PostgreSQL needs a savepoint after each expected constraint failure.
            try { DB::transaction($operation); $this->fail('Database invariant was not enforced.'); }
            catch (QueryException) { $this->addToAssertionCount(1); }
        }
        $this->assertSame('active', $grant->fresh()->status);
    }

    public function test_event_failure_rolls_back_the_grant_transition(): void
    {
        $grant = $this->accessGrant($this->employee, $this->employerA);
        $postgres = DB::connection()->getDriverName() === 'pgsql';
        if ($postgres) {
            DB::unprepared("CREATE FUNCTION reject_access_event() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'test audit unavailable'; END \$\$");
            DB::statement('CREATE TRIGGER reject_access_event BEFORE INSERT ON employee_access_events FOR EACH ROW EXECUTE FUNCTION reject_access_event()');
        } else {
            DB::statement("CREATE TEMP TRIGGER reject_access_event BEFORE INSERT ON employee_access_events BEGIN SELECT RAISE(ABORT, 'test audit unavailable'); END");
        }
        try {
            app(EmployeeAccess::class)->change($this->responsible, $this->employerA->id, $grant->id, 1, 'withdrawn');
            $this->fail('Audit failure must abort the operation.');
        } catch (QueryException) {
            $this->assertSame('active', $grant->fresh()->status);
            $this->assertSame(1, $grant->fresh()->revision);
            $this->assertDatabaseCount('employee_access_events', 1);
        } finally {
            DB::statement('DROP TRIGGER reject_access_event'.($postgres ? ' ON employee_access_events' : ''));
            if ($postgres) DB::statement('DROP FUNCTION reject_access_event()');
        }
    }

    public function test_employee_remember_cookie_restores_session_but_cannot_restore_a_revoked_grant(): void
    {
        $grant = $this->accessGrant($this->employee, $this->employerA);
        $response = $this->post('/login', ['email' => $this->employee->email, 'password' => 'password', 'remember' => '1']);
        $cookie = $response->getCookie(Auth::guard()->getRecallerName(), false);
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(90 * 86400, $cookie->getExpiresTime() - time(), 5);
        $this->app['session']->flush();
        Auth::forgetGuards();
        Cookie::unqueue($cookie->getName());
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get('/mi-espacio')->assertOk();
        $this->assertAuthenticatedAs($this->employee);
        app(EmployeeAccess::class)->change($this->responsible, $this->employerA->id, $grant->id, 1, 'security_revoked');
        Auth::forgetGuards();
        $this->get('/mi-espacio')->assertForbidden();
        $this->assertAuthenticatedAs($this->employee);
        $names = array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies());
        $this->assertSame([], array_values(array_filter($names, fn ($name) => str_contains($name, 'employee') || str_contains($name, 'attendance') || str_contains($name, 'labor'))));
    }

    public function test_password_validation_and_sensitive_values_are_not_flashed(): void
    {
        $this->accessGrant($this->employee, $this->employerA);
        $this->personal($this->employee, $this->employerA);
        $base = ['organization_id' => $this->employerA->id, 'current_password' => 'password'];
        foreach (['short', 'alllowercase123', 'ALLUPPERCASE123', str_repeat('a', 73).'A1'] as $password) {
            $this->put('/mi-espacio/cuenta/password', $base + ['password' => $password, 'password_confirmation' => $password])
                ->assertSessionHasErrors('password');
            $this->assertArrayNotHasKey('current_password', session()->getOldInput());
            $this->assertArrayNotHasKey('password', session()->getOldInput());
            $this->assertArrayNotHasKey('password_confirmation', session()->getOldInput());
        }
        $this->put('/mi-espacio/cuenta/password', $base + ['password' => 'NewPassword123', 'password_confirmation' => 'DifferentPassword123'])
            ->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $this->employee->fresh()->password));
    }

    public function test_acceptance_password_attempts_are_rate_limited_without_mutating_access(): void
    {
        $grant = $this->accessGrant($this->employee, $this->employerA, 'pending_acceptance');
        $this->personal($this->employee, $this->employerA);
        $payload = ['organization_id' => $this->employerA->id, 'revision' => 1, 'confirm' => '1', 'current_password' => 'wrong'];
        for ($i = 0; $i < 5; $i++) $this->post(route('employee.access.accept', $grant->id), $payload)->assertSessionHasErrors('current_password');
        $this->post(route('employee.access.accept', $grant->id), array_replace($payload, ['current_password' => 'password']))->assertStatus(429);
        $this->assertSame('pending_acceptance', $grant->fresh()->status);
        $this->assertDatabaseCount('employee_access_events', 1);
    }
}
