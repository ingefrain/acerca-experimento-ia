<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountPasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_does_not_disclose_accounts_and_repeated_requests_do_not_send_again(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $response = $this->post('/forgot-password', ['email' => strtoupper($user->email)]);
        $response->assertRedirect()->assertSessionHas('status');
        $status = session('status');
        Notification::assertSentTo($user, AccountPasswordReset::class);
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status', $status);
        Notification::assertSentToTimes($user, AccountPasswordReset::class, 1);
        $this->post('/forgot-password', ['email' => 'unknown@example.test'])->assertSessionHas('status', $status);
        $this->assertSame(1, DB::table('password_reset_tokens')->count());
    }

    public function test_recovery_rotates_remember_token_changes_password_and_cannot_be_reused(): void
    {
        $user = User::factory()->create();
        $oldRemember = $user->remember_token;
        $token = Password::createToken($user);
        $payload = ['email' => $user->email, 'token' => $token, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'];
        $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('data-password-toggle', false);
        $this->post('/reset-password', $payload)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->assertNotSame($oldRemember, $user->fresh()->remember_token);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertGuest();
        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
    }

    public function test_expired_and_invalid_tokens_cannot_change_password(): void
    {
        $user = User::factory()->create();
        $password = $user->password;
        $token = Password::createToken($user);
        DB::table('password_reset_tokens')->update(['created_at' => now()->subMinutes(61)]);
        foreach ([$token, 'invalid'] as $value) {
            $this->post('/reset-password', ['email' => $user->email, 'token' => $value, 'password' => 'New-password!123', 'password_confirmation' => 'New-password!123'])->assertSessionHasErrors('email');
        }
        $this->assertSame($password, $user->fresh()->password);
    }

    public function test_inactive_and_pending_accounts_receive_no_mail_and_cannot_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = Password::createToken($user);
        foreach ([['is_active' => false], ['is_active' => true, 'activation_pending' => true]] as $state) {
            $user->forceFill($state)->save();
            $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
            $this->post('/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'New-password!123', 'password_confirmation' => 'New-password!123'])->assertSessionHasErrors('email');
        }
        Notification::assertNothingSent();
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_recovery_urls_use_the_configured_environment_and_notification_is_encrypted(): void
    {
        $user = User::factory()->create();
        foreach (['http://localhost/acerca/site/public', 'https://efra.biz', 'https://acerca.mx'] as $url) {
            config(['app.url' => $url]);
            $notification = new AccountPasswordReset('test-token');
            $message = $notification->toMail($user);
            $this->assertSame($url.'/reset-password/test-token?'.http_build_query(['email' => $user->email]), $message->actionUrl);
            $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldBeEncrypted::class, $notification);
        }
    }

    public function test_email_request_rate_limit_is_applied_without_account_enumeration(): void
    {
        Notification::fake();
        for ($i = 0; $i < 3; $i++) {
            $this->post('/forgot-password', ['email' => 'unknown@example.test'])->assertRedirect();
        }
        $this->post('/forgot-password', ['email' => 'unknown@example.test'])->assertStatus(429);
    }

    public function test_recovery_cannot_change_another_users_password(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->post('/reset-password', ['email' => $b->email, 'token' => Password::createToken($a), 'password' => 'New-password!123', 'password_confirmation' => 'New-password!123'])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $a->fresh()->password));
        $this->assertTrue(Hash::check('password', $b->fresh()->password));
    }
}
