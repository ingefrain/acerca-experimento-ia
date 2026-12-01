<?php

namespace Tests\Feature;

use App\Models\BillingPlanVersion;
use App\Models\User;
use App\Services\AccountActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class FormSubmitCoverageTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function assertSharedHandler(string $html): void
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $scripts = $xpath->query('//script[contains(@src, "/assets/forms/forms.js")]');
        $this->assertCount(1, $scripts);
        parse_str(parse_url($scripts->item(0)->getAttribute('src'), PHP_URL_QUERY) ?? '', $query);
        $this->assertSame((string) filemtime(public_path('assets/forms/forms.js')), $query['v'] ?? null);
        $this->assertTrue($scripts->item(0)->hasAttribute('defer'));
        $this->assertGreaterThan(0, $xpath->query('//form[translate(@method, "post", "POST")="POST"]')->length);
    }

    public function test_activation_renders_the_shared_handler_and_loading_label(): void
    {
        $issuer = User::factory()->superAdmin()->create();
        [, $url] = app(AccountActivationService::class)->createMember($this->a, ['name' => 'Invitado', 'email' => 'submit@example.test'], 'organization_editor', $issuer->id);
        $response = $this->get($url)->assertOk()
            ->assertSee('<button type="submit" data-activation-submit>Activar cuenta</button>', false)
            ->assertDontSee('data-loading-text=', false);

        $this->assertSharedHandler($response->getContent());
    }

    public function test_login_renders_the_shared_handler_and_signing_in_label(): void
    {
        $response = $this->get('/login')->assertOk()
            ->assertSee('<button type="submit">Entrar</button>', false)
            ->assertDontSee('data-loading-text=', false);
        $this->assertSharedHandler($response->getContent());
    }

    public function test_public_contact_form_loads_the_shared_handler(): void
    {
        $this->assertSharedHandler($this->get('/')->assertOk()->getContent());
    }

    public function test_admin_form_pages_load_the_shared_handler_once(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        config(['mercadopago.enabled' => true, 'mercadopago.environment' => 'sandbox', 'mercadopago.account_id' => '1001',
            'mercadopago.access_token' => 'TEST-fake-not-a-credential', 'mercadopago.public_key' => 'TEST-public-key-for-browser',
            'mercadopago.credential_type' => 'test',
            'mercadopago.sandbox_organization_ids' => [$this->a->id]]);
        BillingPlanVersion::create(['plan_id' => $this->plan->id, 'provider' => 'mercadopago', 'provider_environment' => 'sandbox',
            'provider_account_id' => '1001', 'provider_plan_id' => 'plan-form-coverage', 'version' => 1, 'amount' => '100.00',
            'currency' => 'MXN', 'billing_interval' => 'monthly', 'trial_days' => 30, 'is_active' => true]);
        $paths = ['/admin/organizations/create', '/admin/organizations/'.$this->a->id.'/edit',
            '/admin/organizations/'.$this->a->id.'/users', '/admin/plans', '/admin/billing',
            '/admin/legal', '/admin/account/privacy', '/admin/clients/create',
            '/admin/organizations/'.$this->a->id.'?section=summary',
            '/admin/organizations/'.$this->a->id.'?section=subscription',
            '/admin/organizations/'.$this->a->id.'?section=billing',
            '/admin/organizations/'.$this->a->id.'/mercadopago'];
        foreach ($this->ra as $kind => $record) {
            $paths[] = '/admin/'.$kind.'/'.$record->id;
        }
        foreach (['smart-links', 'microsites', 'menus', 'services', 'staff'] as $kind) {
            $paths[] = '/admin/'.$kind.'/create';
            $paths[] = '/admin/'.$kind.'/'.$this->ra[$kind]->id.'/edit';
        }
        foreach ($paths as $path) {
            $response = $this->get($path);
            $this->assertSame(200, $response->status(), $path);
            $this->assertSharedHandler($response->getContent());
        }
    }
}
