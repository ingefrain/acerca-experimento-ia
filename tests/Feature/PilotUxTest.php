<?php

namespace Tests\Feature;

use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class PilotUxTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private const SPECIFIC = 'Configura tu aviso de privacidad para comenzar a recibir solicitudes de información desde tus fichas de producto.';
    private const GENERAL = 'Configura tu aviso de privacidad para habilitar los formularios de solicitud de información de tu negocio.';

    public function test_slug_suggestion_is_only_present_on_creation_and_existing_public_links_survive_title_edit(): void
    {
        $this->contractSolutions(['microsite']);
        $this->actingAs($this->client);
        $create = $this->get(route('admin.microsites.create'))->assertOk()->assertSee('data-suggest-slug', false);
        $microsite = $this->ra['microsites'];
        $edit = $this->get(route('admin.microsites.edit', $microsite))->assertOk()->assertDontSee('data-suggest-slug', false);
        $this->put(route('admin.microsites.update', $microsite), ['organization_id'=>$this->a->id,
            'slug'=>$microsite->slug, 'title'=>'Nuevo título', 'kind'=>'standard', 'is_active'=>1])->assertSessionHasNoErrors();
        $this->assertSame('aaa', $microsite->fresh()->slug);
        $this->get(route('microsites.public', 'aaa'))->assertOk()->assertSee('Nuevo título');
        $this->export('create', $create->getContent());
        $this->export('edit', $edit->getContent());
    }

    public function test_agenda_suggestion_uses_own_route_only_with_effective_coverage_and_operating_permission(): void
    {
        $this->contractSolutions(['microsite', 'appointments']);
        $this->actingAs($this->client);
        $url = route('booking.show', ['organizationSlug'=>$this->a->slug]);
        $response = $this->get(route('admin.microsites.show', $this->ra['microsites']))->assertOk()
            ->assertViewHas('agendaUrl', $url)->assertSee('data-agenda-url="'.$url.'"', false)
            ->assertSee('value="appointment"', false)->assertSee('microsite-detail-actions', false)->assertDontSee('Reservas');
        $this->export('detail', $response->getContent());
        $this->get(route('admin.microsites.show', $this->rb['microsites']))->assertNotFound();
        $this->role('viewer');
        $this->get(route('admin.microsites.show', $this->ra['microsites']))->assertOk()->assertViewHas('agendaUrl', null)
            ->assertDontSee('data-new-link', false);
        $this->role('organization_admin');
        $this->contractSolutions(['microsite']);
        $this->get(route('admin.microsites.show', $this->ra['microsites']))->assertOk()->assertViewHas('agendaUrl', null)
            ->assertDontSee('value="appointment"', false);
        $link = $this->ra['microsites']->links()->create(['type'=>'appointment','label'=>'Destino anterior',
            'url'=>'https://example.test/reservas-originales', 'sort_order'=>0]);
        $this->get(route('admin.microsites.show', $this->ra['microsites']))->assertOk()
            ->assertSee('Agenda · enlace existente')->assertSee($link->url);
        $this->assertSame($link->url, $link->fresh()->url);
        $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.microsites.show', $this->ra['microsites']))
            ->assertOk()->assertViewHas('agendaUrl', null);
    }

    public function test_privacy_messages_are_contextual_and_only_for_covered_capture(): void
    {
        $this->actingAs($this->client);
        $this->contractSolutions(['leads', 'microsite']);
        $this->get(route('admin.leads.index'))->assertOk()->assertDontSee(self::GENERAL)->assertDontSee(self::SPECIFIC);
        $this->get(route('admin.microsites.index'))->assertOk()->assertDontSee(self::SPECIFIC);
        $this->contractSolutions(['leads', 'product-sheets']);
        $this->ra['microsites']->update(['kind'=>'product']);
        $response = $this->get(route('admin.microsites.index'))->assertOk()->assertSee(self::SPECIFIC);
        $this->assertSame(1, substr_count($response->getContent(), self::SPECIFIC));
        $this->export('product-privacy', $response->getContent());
        $leads = $this->get(route('admin.leads.index'))->assertOk()->assertSee(self::GENERAL)->assertDontSee(self::SPECIFIC);
        $this->export('leads-privacy', $leads->getContent());
        $this->get(route('admin.microsites.show', $this->ra['microsites']))->assertOk()->assertSee(self::SPECIFIC);
        $this->role('viewer');
        $this->get(route('admin.microsites.index'))->assertOk()->assertSee(self::SPECIFIC)
            ->assertDontSee(route('admin.organization-privacy.index', $this->a), false);
        $this->get(route('admin.microsites.show', $this->ra['microsites']))->assertOk()->assertSee(self::SPECIFIC)
            ->assertDontSee(route('admin.organization-privacy.index', $this->a), false);
        $notice = LegalDocument::create(['organization_id'=>$this->a->id,'scope_key'=>'organization:'.$this->a->id,
            'type'=>'privacy_notice','version'=>1,'title'=>'Aviso ficticio','content'=>'Atender consultas.',
            'responsible_name'=>'Responsable ficticio','privacy_email'=>'privacy@example.test','status'=>'draft','effective_at'=>now()->subDay()]);
        app(\App\Services\LegalDocumentService::class)->publish($notice);
        $this->get(route('admin.microsites.index'))->assertDontSee(self::SPECIFIC);
        $this->get(route('admin.leads.index'))->assertDontSee(self::GENERAL);
    }

    private function export(string $name, string $html): void
    {
        if (! $directory = getenv('PILOT_UX_PREVIEW')) return;
        // Only isolated, fictional rendered pages. Disable all writes and outbound navigation.
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        foreach (iterator_to_array($xpath->query('//input[@type="hidden"]')) as $input) $input->parentNode->removeChild($input);
        foreach ($xpath->query('//form') as $form) $form->setAttribute('action', '/disabled-write');
        foreach ($xpath->query('//button[@type="submit"]|//button[not(@type)]') as $button) $button->setAttribute('disabled', 'disabled');
        foreach ($xpath->query('//a[not(@data-public-qr-open)]') as $link) $link->removeAttribute('href');
        if ($name === 'detail') {
            file_put_contents($directory.'/qr.png', app(\App\Services\SmartLinkQrService::class)->png(route('microsites.public', 'aaa')));
            foreach ($xpath->query('//*[@data-public-qr]') as $image) $image->setAttribute('data-src', '/qr.png');
            foreach ($xpath->query('//*[@data-public-qr-open]') as $link) $link->setAttribute('href', '/qr.png');
        }
        file_put_contents($directory.'/'.$name.'.html', str_replace('http://localhost/assets/', 'http://localhost/acerca/site/public/assets/', $dom->saveHTML()));
    }
}
