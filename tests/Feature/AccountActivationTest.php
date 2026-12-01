<?php

namespace Tests\Feature;

use App\Models\AccountActivation;
use App\Models\User;
use App\Services\AccountActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class AccountActivationTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function invitation(string $role = 'organization_editor'): array
    {
        $issuer = User::factory()->superAdmin()->create();
        [$user,$url] = app(AccountActivationService::class)->createMember($this->a, ['name' => 'Invitado', 'email' => 'invitado@example.test'], $role, $issuer->id);

        return [$user, basename($url), $issuer];
    }

    private function password(User $user, array $overrides = []): array
    {
        return $overrides + ['email' => $user->email, 'password' => 'Nueva!ClaveSegura2026', 'password_confirmation' => 'Nueva!ClaveSegura2026'];
    }

    public function test_activation_sets_native_hash_once_then_login_opens_welcome(): void
    {
        [$user,$token] = $this->invitation();
        $old = $user->password;
        $this->get(route('activation.show', $token))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('<link rel="canonical"', false);
        $this->post('/login', ['email' => $user->email, 'password' => 'Nueva!ClaveSegura2026'])->assertSessionHasErrors('email');
        $activationResponse = $this->post(route('activation.store', $token), $this->password($user))->assertRedirect(route('admin.welcome.show'));
        $this->assertAuthenticatedAs($user);
        $activationResponse->assertCookie(auth()->guard()->getRecallerName());
        $this->assertSame(90 * 24 * 60, (new \ReflectionProperty(auth()->guard(), 'rememberDuration'))->getValue(auth()->guard()));
        $this->assertFalse($user->fresh()->activation_pending);
        $this->assertNotSame($old, $user->fresh()->password);
        $this->assertTrue(Hash::check('Nueva!ClaveSegura2026', $user->fresh()->password));
        $this->assertNotNull(AccountActivation::firstOrFail()->used_at);
        $this->post('/logout');
        $this->post(route('activation.store', $token), $this->password($user))->assertStatus(410);
        $this->get(route('activation.show', $token))->assertStatus(410);
        $this->post('/login', ['email' => $user->email, 'password' => 'Nueva!ClaveSegura2026'])->assertRedirect(route('admin.welcome.show'));
        $this->get(route('admin.welcome.show'))->assertOk()->assertSee('Bienvenido a ACERCA');
        $this->post(route('admin.welcome.complete'))->assertRedirect(route('admin.dashboard'));
        $this->assertNotNull($user->fresh()->welcome_seen_at);
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'Nueva!ClaveSegura2026'])->assertRedirect(route('admin.dashboard'));
    }

    public function test_expired_random_and_revoked_tokens_fail_without_changing_password(): void
    {
        [$user,$token] = $this->invitation();
        $hash = $user->password;
        $this->travel(48)->hours();
        $this->get(route('activation.show', $token))->assertStatus(410);
        $this->post(route('activation.store', $token), $this->password($user))->assertStatus(410);
        $this->get(route('activation.show', str_repeat('a', 64)))->assertStatus(410);
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertNull(AccountActivation::firstOrFail()->used_at);
    }

    public function test_regeneration_invalidates_old_token_and_does_not_change_password(): void
    {
        [$user,$token,$issuer] = $this->invitation();
        $hash = $user->password;
        $this->actingAs($issuer);
        $this->post(route('admin.members.activation', [$this->a, $user->id]))->assertSessionHasNoErrors();
        $new = basename(Crypt::decryptString(session('activation_link')));
        $this->assertNotSame($token, $new);
        $this->assertSame($hash, $user->fresh()->password);
        Auth::logout();
        $this->get(route('activation.show', $token))->assertStatus(410);
        $this->post(route('activation.store', $new), $this->password($user))->assertRedirect(route('admin.welcome.show'));
        $this->assertDatabaseCount('account_activations', 2);
    }

    public function test_activation_cannot_target_another_account_or_change_privileged_fields(): void
    {
        [$user,$token] = $this->invitation();
        foreach (['user_id' => $this->client->id, 'organization_id' => $this->b->id, 'role' => 'super_admin', 'is_super_admin' => 1, 'is_active' => 1] as $key => $value) {
            $this->post(route('activation.store', $token), $this->password($user, [$key => $value]))->assertSessionHasErrors($key);
        }
        $this->post(route('activation.store', $token), $this->password($user, ['email' => $this->client->email]))->assertSessionHasErrors('email');
        $this->assertTrue($user->fresh()->activation_pending);
        $this->assertFalse($user->fresh()->is_super_admin);
        $this->assertNull(AccountActivation::firstOrFail()->used_at);
    }

    public function test_strong_password_rules_are_enforced_at_activation(): void
    {
        [$user,$token] = $this->invitation();
        $this->post(route('activation.store', $token), $this->password($user, ['password' => 'weak', 'password_confirmation' => 'weak']))->assertSessionHasErrors('password');
        $this->post(route('activation.store', $token), $this->password($user, ['password_confirmation' => 'Different!Password123']))->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->activation_pending);
    }

    public function test_activation_form_explains_every_server_password_rule_before_submission(): void
    {
        [, $token] = $this->invitation();
        $this->get(route('activation.show', $token))->assertOk()
            ->assertSee('data-account-activation', false)
            ->assertSee('data-activation-submit', false)
            ->assertSee('Mínimo 8 caracteres.')
            ->assertSee('data-password-limit', false)
            ->assertSee('Al menos una letra mayúscula.')
            ->assertSee('Al menos una letra minúscula.')
            ->assertSee('Al menos un número.')
            ->assertDontSee('Al menos un símbolo, signo de puntuación o espacio.')
            ->assertSee('data-password-match', false);
    }

    public function test_each_activation_password_requirement_is_enforced_and_errors_are_spanish(): void
    {
        [$user, $token] = $this->invitation();
        $invalidPasswords = [
            ['lowercase1!', 'La contraseña debe incluir al menos una letra mayúscula y una minúscula.'],
            ['UPPERCASE1!', 'La contraseña debe incluir al menos una letra mayúscula y una minúscula.'],
            ['NoNumber!', 'La contraseña debe incluir al menos un número.'],
            [str_repeat('a', 70).'A1!', 'La contraseña admite hasta 72 caracteres.'],
        ];

        foreach ($invalidPasswords as [$password, $message]) {
            $this->from(route('activation.show', $token))
                ->post(route('activation.store', $token), $this->password($user, ['password' => $password, 'password_confirmation' => $password]))
                ->assertRedirect(route('activation.show', $token))
                ->assertSessionHasErrors('password');
            $this->get(route('activation.show', $token))->assertSee($message);
        }

        $this->assertTrue($user->fresh()->activation_pending);
        $this->assertNull(AccountActivation::firstOrFail()->used_at);

        $this->post(route('activation.store', $token), $this->password($user, [
            'password' => 'NuevaClave2026', 'password_confirmation' => 'NuevaClave2026',
        ]))->assertRedirect(route('admin.welcome.show'));
        $this->assertFalse($user->fresh()->activation_pending);
    }

    public function test_disabled_user_membership_business_or_detached_membership_cannot_activate(): void
    {
        [$user,$token] = $this->invitation();
        $user->forceFill(['is_active' => false])->save();
        $this->get(route('activation.show', $token))->assertStatus(410);
        $user->forceFill(['is_active' => true])->save();
        $this->a->users()->updateExistingPivot($user->id, ['is_active' => false]);
        $this->post(route('activation.store', $token), $this->password($user))->assertStatus(410);
        $this->a->users()->updateExistingPivot($user->id, ['is_active' => true]);
        $this->a->update(['is_active' => false]);
        $this->get(route('activation.show', $token))->assertStatus(410);
        $this->a->update(['is_active' => true]);
        $this->a->users()->detach($user);
        $this->get(route('activation.show', $token))->assertStatus(410);
        $this->assertTrue($user->fresh()->activation_pending);
    }

    public function test_organization_admin_may_invite_editor_viewer_but_not_admin_or_other_tenant(): void
    {
        [$user,$token] = $this->invitation();
        $this->actingAs($this->client);
        $this->post(route('admin.members.activation', [$this->b, $user->id]))->assertNotFound();
        $this->post(route('admin.members.activation', [$this->a, $this->rb['staff']->id + 10000]))->assertNotFound();
        $this->post(route('admin.members.activation', [$this->a, $user->id]))->assertSessionHasNoErrors();
        $data = ['name' => 'Lector', 'email' => 'lectura@example.test', 'role' => 'organization_viewer'];
        $this->post(route('admin.members.store', $this->a), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.members.store', $this->a), array_merge($data, ['email' => 'adminnuevo@example.test', 'role' => 'organization_admin']))->assertSessionHasErrors('role');
        $this->a->users()->updateExistingPivot($user->id, ['role' => 'organization_admin']);
        $this->post(route('admin.members.activation', [$this->a, $user->id]))->assertForbidden();
        $this->patch(route('admin.members.update', [$this->a, $user->id]), ['role' => 'organization_viewer', 'is_active' => 1])->assertForbidden();
        $this->delete(route('admin.members.destroy', [$this->a, $user->id]))->assertForbidden();
    }

    public function test_revoking_or_changing_pending_membership_invalidates_invitation(): void
    {
        [$user,$token] = $this->invitation();
        $this->actingAs($this->client);
        $this->patch(route('admin.members.update', [$this->a, $user->id]), ['role' => 'organization_viewer', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull(AccountActivation::where('token_hash', hash('sha256', $token))->firstOrFail()->revoked_at);
        Auth::logout();
        $this->get(route('activation.show', $token))->assertStatus(410);
    }

    public function test_activation_is_not_password_recovery_for_existing_accounts(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $before = $this->client->password;
        $this->post(route('admin.members.activation', [$this->a, $this->client->id]))->assertSessionHasErrors('activation');
        $this->assertSame($before, $this->client->fresh()->password);
        $this->assertDatabaseCount('account_activations', 0);
    }

    public function test_expired_client_can_activate_and_log_in_but_cannot_operate_or_book(): void
    {
        [$user,$token] = $this->invitation('organization_admin');
        $this->a->currentSubscription->update(['status' => 'expired']);
        $this->post(route('activation.store', $token), $this->password($user))->assertRedirect(route('admin.welcome.show'));
        $this->assertAuthenticatedAs($user);
        $this->get('/admin/dashboard')->assertOk()->assertSee('Tus datos siguen seguros')->assertSee('Contacto y soporte')->assertSee(route('admin.support.index', ['origin' => 'dashboard']))->assertDontSee('+ Crear Smart Link');
        $this->get('/admin/my-subscription')->assertOk()->assertSee('Tu cuenta y tu información permanecen disponibles hasta que se registre un nuevo periodo pagado.');
        $this->post('/admin/smart-links', [])->assertForbidden();
        $this->get('/book/'.$this->a->slug)->assertStatus(503)->assertSee('Temporalmente no disponible');
        $this->assertDatabaseHas('smart_links', ['id' => $this->ra['smart-links']->id]);
    }
}
