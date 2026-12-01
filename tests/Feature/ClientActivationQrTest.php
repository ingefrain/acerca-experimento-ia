<?php

namespace Tests\Feature;

use App\Models\{AccountActivation, Organization, User};
use App\Services\{AccountActivationService, CommercialCatalogInitializer, SmartLinkQrService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Hash};
use Tests\TestCase;

class ClientActivationQrTest extends TestCase
{
    use RefreshDatabase;

    private function createClient(): array
    {
        $this->assertIsolatedDatabase();
        app(CommercialCatalogInitializer::class)->initialize();
        app(CommercialCatalogInitializer::class)->initializeOffers(false, true);
        config(['app.url' => 'https://local.example/base']);
        $sentUrl = null;
        $this->partialMock(\App\Services\NotificationDispatcher::class, function ($mock) use (&$sentUrl) {
            $mock->shouldReceive('activation')->once()->withArgs(function ($email, $url, $business) use (&$sentUrl) {
                $sentUrl = $url;
                return $email === 'qr-activation@example.test' && $business === 'Negocio QR ficticio';
            });
        });
        $actor = User::factory()->create(['internal_role' => 'commercial_executive']);
        $this->actingAs($actor)->post(route('admin.clients.store'), [
            'trial_offer_plan_id' => \App\Models\Plan::where('slug', 'agenda')->value('id'), 'organization' => ['name' => 'Negocio QR ficticio', 'is_active' => true],
            'branch' => ['enabled' => false],
            'user' => ['name' => 'Ana ficticia', 'email' => 'qr-activation@example.test', 'is_active' => true],
        ])->assertSessionHasNoErrors()->assertRedirect()->assertSessionHas('status', fn ($text) => str_contains($text, 'Cliente registrado. Tiene 30 días de prueba gratuita'));
        $url = Crypt::decryptString(session('client_activation_delivery.url'));
        $this->assertSame($sentUrl, $url);
        return [$actor, Organization::where('name', 'Negocio QR ficticio')->sole(), $url];
    }

    public function test_exact_invitation_url_is_delivered_only_in_creator_confirmation_without_html_token(): void
    {
        [$actor, $org, $url] = $this->createClient();
        $token = basename($url);
        $activation = AccountActivation::sole();
        $this->assertSame($actor->id, $activation->created_by);
        $this->assertSame($org->id, $activation->organization_id);
        $this->assertSame(hash('sha256', $token), $activation->token_hash);
        $this->assertStringStartsWith('https://local.example/base/activate-account/', $url);
        $page = $this->get(route('admin.organizations.show', $org))->assertOk()->assertSee('Mostrar QR de activación')->assertDontSee($token);
        $endpoint = route('admin.clients.activation-delivery', $org);
        $this->get($endpoint)->assertOk()->assertJsonMissingPath('url')->assertJsonMissingPath('qr');
        $this->postJson($endpoint, ['mode' => 'copy'])->assertOk()->assertJsonPath('url', $url)->assertHeader('Cache-Control', 'no-store, private');
        $qr = $this->postJson($endpoint, ['mode' => 'qr'])->assertOk()->assertJsonMissingPath('url')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertSame('data:image/png;base64,'.base64_encode(app(SmartLinkQrService::class)->png($url, highCorrection: true)), $qr->json('qr'));
        $this->get(route('admin.organizations.show', $org))->assertOk()->assertDontSee('data-client-activation', false)->assertDontSee($token);
        $this->get(route('admin.clients.index'))->assertOk()->assertDontSee($token)->assertDontSee('data-client-activation', false);
        $this->assertDatabaseCount('account_activations', 1);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('payments', 0);
        if ($directory = getenv('ACTIVATION_QR_PREVIEW')) {
            if (!is_dir($directory)) mkdir($directory, 0777, true);
            $html = str_replace(['https://local.example/base/', $endpoint], ['http://localhost/acerca/site/public/', '/delivery.json'], $page->getContent());
            file_put_contents($directory.'/confirmation.html', $html);
            file_put_contents($directory.'/delivery.json', json_encode($qr->json()));
        }
    }

    public function test_other_executive_organization_user_and_other_session_cannot_retrieve_delivery(): void
    {
        [$actor, $org] = $this->createClient();
        $delivery = session('client_activation_delivery');
        $endpoint = route('admin.clients.activation-delivery', $org);
        $other = Organization::create(['name' => 'Otro negocio ficticio', 'slug' => 'otro-qr-ficticio', 'is_active' => true]);
        $this->postJson(route('admin.clients.activation-delivery', $other), ['mode' => 'qr'])->assertNotFound();
        $this->actingAs(User::factory()->create(['internal_role' => 'commercial_executive']))->postJson($endpoint, ['mode' => 'qr'])->assertNotFound();
        $this->actingAs($org->users()->sole())->postJson($endpoint, ['mode' => 'copy'])->assertUnauthorized();
        $this->actingAs($actor);
        $this->withSession(['client_activation_delivery' => array_replace($delivery, ['organization' => $org->id + 100])])->postJson($endpoint, ['mode' => 'qr'])->assertNotFound();
        $this->withSession(['client_activation_delivery' => null])->getJson($endpoint)->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson($endpoint, ['mode' => 'qr'])->assertForbidden();
    }

    public function test_activation_and_second_use_invalidate_the_confirmation(): void
    {
        [$actor, $org, $url] = $this->createClient();
        $creatorDelivery = session('client_activation_delivery');
        $token = basename($url);
        $user = $org->users()->sole();
        $this->app['auth']->forgetGuards();
        $this->get(route('activation.show', $token))->assertOk();
        $this->post(route('activation.store', $token), ['email' => $user->email, 'password' => 'Ficticia!Clave2026', 'password_confirmation' => 'Ficticia!Clave2026'])->assertRedirect(route('admin.welcome.show'));
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('Ficticia!Clave2026', $user->fresh()->password));
        $this->post('/logout');
        $this->get(route('activation.show', $token))->assertStatus(410)->assertSee('ya fue utilizada');
        // The creator has a separate browser session; the client's logout above
        // correctly invalidates that client's session, not the creator's delivery.
        $this->actingAs($actor)->withSession(['client_activation_delivery' => $creatorDelivery])
            ->postJson(route('admin.clients.activation-delivery', $org), ['mode' => 'qr'])->assertStatus(410)->assertJsonPath('message', 'El cliente ya activó su cuenta. Puede iniciar sesión.')->assertJsonMissingPath('qr');
    }

    public function test_token_expiry_revocation_and_confirmation_timeout_are_enforced_server_side(): void
    {
        [$actor, $org, $url] = $this->createClient();
        $delivery = session('client_activation_delivery');
        $endpoint = route('admin.clients.activation-delivery', $org);
        AccountActivation::sole()->update(['expires_at' => now()->subSecond()]);
        $this->postJson($endpoint, ['mode' => 'qr'])->assertStatus(410)->assertJsonMissingPath('qr');
        AccountActivation::sole()->update(['expires_at' => now()->addHour(), 'revoked_at' => now()]);
        $this->withSession(['client_activation_delivery' => $delivery])->postJson($endpoint, ['mode' => 'qr'])->assertStatus(410);
        AccountActivation::sole()->update(['revoked_at' => null]);
        $this->withSession(['client_activation_delivery' => $delivery]);
        $this->travel(11)->minutes();
        $this->postJson($endpoint, ['mode' => 'copy'])->assertStatus(410)->assertJsonMissingPath('url');
        $this->assertNotNull(app(AccountActivationService::class)->inspect(basename($url)));
    }
}
