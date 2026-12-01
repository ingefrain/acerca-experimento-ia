<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\LegalDocumentDraftSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function dom(string $html): DOMXPath
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    public function test_internal_navigation_groups_resources_and_moves_search_to_header(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $response = $this->get(route('admin.clients.index'))->assertOk();
        $dom = $this->dom($response->getContent());
        $principal = $dom->query('//aside//section[@aria-label="Principal"]/a');
        $this->assertSame(['Dashboard', 'Clientes', 'Cobranza', 'Planes'], array_map(fn ($link) => trim($link->textContent), iterator_to_array($principal)));
        $this->assertSame(0, $dom->query('//aside//a[@href="'.route('admin.operations.search').'"]')->length);
        $this->assertSame(1, $dom->query('//header//form[@role="search"][@action="'.route('admin.operations.search').'"]')->length);
        $this->assertSame(7, $dom->query('//aside//details[@aria-label="Operación"]//a')->length);
        $this->assertSame(0, $dom->query('//aside//details[@open]')->length);
        $response->assertSee(route('admin.operations.followups'))->assertDontSee(route('admin.operations.activations'));
        $this->get(route('admin.settings'))->assertOk()->assertSee(route('admin.operations.activations'));
        $this->get(route('admin.operations.search', ['q' => 'AAA']))->assertOk()->assertSee('AAA');
    }

    public function test_internal_sidebar_shows_configured_build_marker_only_inside_internal_admin(): void
    {
        $marker = config('acerca.admin_build_marker');
        $this->assertSame((require config_path('acerca.php'))['admin_build_marker'], $marker);
        $this->assertMatchesRegularExpression('/\A#[0-9A-F]{6}\z/', $marker['color']);
        $this->assertIsString($marker['emoji']);
        $this->assertNotSame('', trim($marker['emoji']));
        $this->assertStringNotContainsString('ADMIN_BUILD_MARKER', file_get_contents(base_path('.env.example')));

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('ACERCA · Interno')
            ->assertSee($marker['color'])
            ->assertSee($marker['emoji']);

        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee($marker['color'])->assertDontSee($marker['emoji']);

        $this->actingAs($this->client)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Portal cliente')
            ->assertDontSee($marker['color'])
            ->assertDontSee($marker['emoji']);
    }

    public function test_current_section_opens_its_group_and_marks_the_link(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        foreach (['Operación' => 'admin.smart-links.index', 'Configuración' => 'admin.legal.index'] as $group => $route) {
            $dom = $this->dom($this->get(route($route))->assertOk()->getContent());
            $this->assertSame(1, $dom->query('//aside//details[@aria-label="'.$group.'"][@open]')->length);
            $this->assertSame(1, $dom->query('//aside//a[@href="'.route($route === 'admin.legal.index' ? 'admin.settings' : $route).'"][@aria-current="page"]')->length);
        }
    }

    public function test_company_and_personal_navigation_have_one_context_and_no_duplicate_sidebar_links(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $companyRoutes = [route('admin.settings'), route('admin.legal.index'), route('admin.privacy-management.index'), route('admin.operations.activations'), route('admin.members.index', $this->a), route('admin.organization-privacy.index', $this->a)];
        foreach (array_merge($companyRoutes, [route('admin.commercial-solutions.index'), route('admin.account'), route('admin.privacy.show')]) as $url) {
            $dom = $this->dom($this->get($url)->assertOk()->getContent());
            $links = $dom->query('//aside//details[@aria-label="Configuración"]//a');
            $this->assertSame(['Actividad del sitio', 'Soluciones', 'Empresa', 'Contacto y soporte'], array_map(fn ($link) => trim($link->textContent), iterator_to_array($links)));
            $this->assertSame(route('admin.settings'), $links->item(2)->getAttribute('href'));
            $this->assertSame(1, $dom->query('//aside//a[@href="'.route('admin.account').'"]')->length);
            $this->assertSame(0, $dom->query('//aside//a[@href="'.route('admin.privacy.show').'"]')->length);
            $active = $dom->query('//aside//a[@aria-current="page"]');
            $this->assertSame(1, $active->length);
            $expected = in_array($url, $companyRoutes) ? route('admin.settings') : ($url === route('admin.commercial-solutions.index') ? $url : route('admin.account'));
            $this->assertSame($expected, $active->item(0)->getAttribute('href'));
            $this->assertSame(in_array($url, $companyRoutes) && $url !== route('admin.settings') ? 1 : 0, $dom->query('//nav[@aria-label="Contexto administrativo"]/a[@href="'.route('admin.settings').'"]')->length);
        }
        $response = $this->get(route('admin.settings'))->assertSee('Configuración administrativa')->assertSee('no confirma entrega');
        $dom = $this->dom($response->getContent());
        $this->assertSame(5, $dom->query('//div[@class="company-list"]/section')->length);
        $this->assertSame(5, $dom->query('//nav[@aria-label="Secciones de Empresa"]/a')->length);
        foreach (['admin.account', 'admin.privacy.show', 'admin.commercial-solutions.index'] as $route) {
            $this->assertSame(0, $dom->query('//div[@class="company-hub"]//a[@href="'.route($route).'"]')->length);
        }
        $this->get(route('admin.account'))->assertSee('Privacidad y datos personales')->assertSee(route('admin.privacy.show'));
        $this->get(route('admin.privacy.show'))->assertSee('Volver a Mi cuenta');
    }

    public function test_agenda_has_one_sidebar_entry_and_tabs_keep_organization_and_active_state(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $parameters = ['organization_id' => $this->a->id];
        foreach (['index', 'calendar', 'setup'] as $current) {
            $dom = $this->dom($this->get(route('admin.appointments.'.$current, $parameters))->assertOk()->getContent());
            $this->assertSame('Agenda', trim($dom->query('//header//h1')->item(0)->textContent));
            $this->assertSame(0, $dom->query('//aside//details[@aria-label="Agenda"]')->length);
            $this->assertSame(1, $dom->query('//aside//a[@aria-current="page"]')->length);
            $sidebar = $dom->query('//aside//a[@href="'.route('admin.appointments.index', $parameters).'"][@aria-current="page"]');
            $this->assertSame(1, $sidebar->length);
            $this->assertSame('Agenda', trim($sidebar->item(0)->textContent));
            $this->assertSame(3, $dom->query('//main//nav[@aria-label="Agenda"]/a')->length);
            $this->assertSame(1, $dom->query('//main//nav[@aria-label="Agenda"]/a[@aria-current="page"]')->length);
            foreach (['index', 'calendar', 'setup'] as $target) {
                $href = route('admin.appointments.'.$target, $parameters);
                $this->assertSame(1, $dom->query('//main//nav[@aria-label="Agenda"]/a[@href="'.$href.'"]')->length);
                $this->assertSame($target === $current ? 1 : 0, $dom->query('//main//nav[@aria-label="Agenda"]/a[@href="'.$href.'"][@aria-current="page"]')->length);
                if ($target !== 'index') {
                    $this->assertSame(0, $dom->query('//aside//a[@href="'.$href.'"]')->length);
                }
            }
        }
    }

    public function test_client_roles_only_see_navigation_for_their_own_permissions(): void
    {
        $this->actingAs($this->client);
        foreach (['organization_admin', 'organization_editor', 'organization_viewer'] as $role) {
            $this->role($role);
            $response = $this->get(route('admin.account'))->assertOk();
            $dom = $this->dom($response->getContent());
            foreach (['admin.clients.index', 'admin.billing.index', 'admin.plans.index', 'admin.legal.index', 'admin.privacy-management.index', 'admin.operations.activations'] as $route) {
                $this->assertSame(0, $dom->query('//aside//a[@href="'.route($route).'"]')->length);
            }
            $this->assertSame(0, $dom->query('//header//form[@role="search"]')->length);
            $this->assertSame($role === 'organization_admin' ? 1 : 0, $dom->query('//aside//a[@href="'.route('admin.members.index', $this->a).'"]')->length);
            $this->assertSame($role === 'organization_admin' ? 1 : 0, $dom->query('//aside//a[@href="'.route('admin.organization-privacy.index', $this->a).'"]')->length);
            $response->assertSee(route('admin.privacy.show'))->assertDontSee(route('admin.organization-privacy.index', $this->b));
            $this->get(route('admin.settings'))->assertForbidden();
            $this->get(route('admin.operations.search'))->assertForbidden();
        }
    }

    public function test_suspended_client_keeps_account_and_privacy_without_operational_links(): void
    {
        $this->a->currentSubscription->update(['status' => 'suspended']);
        $this->actingAs($this->client);
        $dom = $this->dom($this->get(route('admin.account'))->assertOk()->getContent());
        $this->assertSame(0, $dom->query('//aside//details[@aria-label="Operación"]')->length);
        $this->assertSame(0, $dom->query('//aside//a[@href="'.route('admin.members.index', $this->a).'"]')->length);
        $this->get(route('admin.privacy.show'))->assertOk();
        $this->get(route('admin.organization-privacy.index', $this->a))->assertOk();
    }

    public function test_settings_is_internal_read_only_and_its_destinations_are_accessible(): void
    {
        $this->get(route('admin.settings'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->superAdmin()->create());
        config(['notifications.email_enabled' => true, 'notifications.telegram.enabled' => false, 'notifications.telegram.bot_token' => 'private-bot-token']);
        $response = $this->get(route('admin.settings'))->assertOk()->assertSee('Habilitado')->assertSee('Deshabilitado')->assertDontSee('private-bot-token');
        $dom = $this->dom($response->getContent());
        $this->assertSame(0, $dom->query('//div[contains(@class,"company-hub")]//form')->length);
        $links = $dom->query('//div[contains(@class,"company-list")]//a');
        $this->assertGreaterThan(0, $links->length);
        foreach (array_unique(array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($links))) as $href) {
            $this->get($href)->assertOk();
        }
    }

    public function test_client_summary_precedes_tabs_and_each_tab_has_one_visible_panel(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->contractSolutions(['reviews']);
        $tabs = ['summary' => 'Resumen', 'access' => 'Acceso', 'subscription' => 'Suscripción', 'billing' => 'Cobranza', 'followup' => 'Seguimiento', 'history' => 'Historial', 'privacy' => 'Privacidad'];
        foreach ($tabs as $section => $label) {
            $response = $this->get(route('admin.organizations.show', [$this->a, 'section' => $section]))->assertOk();
            $response->assertSeeInOrder(['Resumen del cliente', 'Saldo pendiente', 'Siguiente acción recomendada', 'Avance de configuración del cliente', 'Secciones del cliente']);
            $response->assertSee('Plan privado')->assertSee('$0.00')->assertSee('Reseñas NFC');
            $dom = $this->dom($response->getContent());
            $this->assertSame(7, $dom->query('//nav[@aria-label="Secciones del cliente"]/a')->length);
            $this->assertSame(1, $dom->query('//nav[@aria-label="Secciones del cliente"]/a[@aria-current="page"]')->length);
            $this->assertSame(1, $dom->query('//section[@class="client-panel"][not(@hidden)][@aria-label="'.$label.'"]')->length);
        }
        $this->get(route('admin.organizations.show', $this->a))->assertSee('#setup-business')->assertSee('id="setup-business"', false);
    }

    public function test_legal_version_forms_and_actions_are_separate_and_keep_confirmations(): void
    {
        $this->seed(LegalDocumentDraftSeeder::class);
        $this->actingAs(User::factory()->superAdmin()->create());
        $response = $this->get(route('admin.legal.index'))->assertOk();
        $dom = $this->dom($response->getContent());
        $this->assertSame(5, $dom->query('//div[contains(@class,"legal-actions")]')->length);
        $this->assertSame(10, $dom->query('//div[contains(@class,"legal-actions")]/form[@method="POST"][@data-confirm]')->length);
        $this->assertSame(6, $dom->query('//form[@class="legal-edit-form"]')->length);
        $this->assertSame(0, $dom->query('//form//form')->length);
        $this->assertSame(0, $dom->query('//div[contains(@class,"legal-actions")]/ancestor::form')->length);
    }
}
