<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Tests\TestCase;

class RememberLoginTest extends TestCase
{
    use RefreshDatabase;

    private function client(): User
    {
        $user = User::factory()->create(['welcome_seen_at' => now()]);
        $organization = Organization::create(['name' => 'Demo', 'slug' => 'remember-demo']);
        $organization->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);

        return $user;
    }

    private function login(User $user, bool $remember = true)
    {
        return $this->post('/login', ['email' => strtoupper($user->email), 'password' => 'password', 'remember' => $remember ? '1' : '0']);
    }

    private function returnWithCookie($cookie): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        Cookie::unqueue($cookie->getName());
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    }

    public function test_client_remember_cookie_lasts_90_days_and_restores_access(): void
    {
        config(['session.secure' => true]);
        $client = $this->client();
        $response = $this->login($client);
        $response->assertRedirect(route('admin.dashboard'));
        $cookie = $response->getCookie(Auth::guard()->getRecallerName(), false);
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(90 * 86400, $cookie->getExpiresTime() - time(), 5);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertStringNotContainsString('password', $cookie->getValue());
        $this->returnWithCookie($cookie);
        $this->get('/admin/')->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($client);
        $this->assertTrue(Auth::viaRemember());
        $this->assertSame(120, config('session.lifetime'));
    }

    public function test_opt_out_and_internal_admin_receives_only_30_days_when_selected(): void
    {
        $response = $this->login($this->client(), false);
        $response->assertCookieMissing(Auth::guard()->getRecallerName());
        Auth::logout();
        Auth::forgetGuards();
        $admin = User::factory()->superAdmin()->create();
        $response = $this->login($admin);
        $response->assertRedirect(route('admin.smart-links.index'));
        $cookie = $response->getCookie(Auth::guard()->getRecallerName(), false);
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(30 * 86400, $cookie->getExpiresTime() - time(), 5);
        $this->returnWithCookie($cookie);
        $this->get('/admin/')->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_logout_revokes_old_cookie(): void
    {
        $client = $this->client();
        $cookie = $this->login($client)->getCookie(Auth::guard()->getRecallerName(), false);
        $oldToken = $client->fresh()->remember_token;
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertNotSame($oldToken, $client->fresh()->remember_token);
        $this->returnWithCookie($cookie);
        $this->get('/admin/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_change_invalidates_remember_cookie(): void
    {
        $client = $this->client();
        $cookie = $this->login($client)->getCookie(Auth::guard()->getRecallerName(), false);
        $client->forceFill(['password' => 'new-password'])->save();
        $this->returnWithCookie($cookie);
        $this->get('/admin/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_change_invalidates_existing_panel_session(): void
    {
        $client = $this->client();
        $this->login($client, false);
        $client->forceFill(['password' => 'new-password'])->save();
        Auth::forgetGuards();
        $this->get('/admin/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivated_user_cannot_return_with_cookie(): void
    {
        $client = $this->client();
        $cookie = $this->login($client)->getCookie(Auth::guard()->getRecallerName(), false);
        $client->forceFill(['is_active' => false])->save();
        $this->returnWithCookie($cookie);
        $this->get('/admin/')->assertRedirect(route('login'));
        $this->assertGuest();

    }

    public function test_promotion_revokes_previous_client_cookie(): void
    {
        $client = $this->client();
        $cookie = $this->login($client)->getCookie(Auth::guard()->getRecallerName(), false);
        $client->forceFill(['is_super_admin' => true])->save();
        $this->returnWithCookie($cookie);
        $this->get('/admin/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_inactive_and_pending_accounts_cannot_login_and_checkbox_is_available(): void
    {
        $this->get('/login')->assertOk()->assertSee('Mantener sesión iniciada en este dispositivo');
        $client = $this->client();
        $client->forceFill(['is_active' => false])->save();
        $this->login($client)->assertSessionHasErrors('email');
        $this->assertGuest();
        $client->forceFill(['is_active' => true, 'activation_pending' => true])->save();
        $this->login($client)->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
