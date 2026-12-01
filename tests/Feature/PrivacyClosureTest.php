<?php

namespace Tests\Feature;

use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class PrivacyClosureTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private const ALERT = 'Configura tu aviso de privacidad para habilitar los formularios de solicitud de información de tu negocio.';

    private function notice(int $organizationId): LegalDocument
    {
        return LegalDocument::create(['organization_id'=>$organizationId, 'scope_key'=>'organization:'.$organizationId,
            'type'=>'privacy_notice', 'version'=>1, 'title'=>'Aviso ficticio', 'content'=>'Atender consultas.',
            'responsible_name'=>'Responsable ficticio', 'privacy_email'=>'privacy@example.test',
            'status'=>'draft', 'effective_at'=>now()->subDay()]);
    }

    public function test_leads_alert_disappears_only_for_a_valid_own_published_notice(): void
    {
        $this->contractSolutions(['leads', 'product-sheets']);
        $this->actingAs($this->client);
        $response = $this->get(route('admin.leads.index'))->assertOk()->assertSee(self::ALERT)
            ->assertSee(route('admin.organization-privacy.index', $this->a), false);
        $this->assertSame(1, substr_count($response->getContent(), self::ALERT));
        $other = $this->notice($this->b->id);
        app(\App\Services\LegalDocumentService::class)->publish($other);
        $this->get(route('admin.leads.index'))->assertSee(self::ALERT);
        $own = $this->notice($this->a->id);
        $this->get(route('admin.leads.index'))->assertSee(self::ALERT);
        $this->post(route('admin.organization-privacy.publish', [$this->a,$own]), ['reviewed'=>1])->assertSessionHasNoErrors();
        $this->get(route('admin.leads.index'))->assertDontSee(self::ALERT);
        $own->update(['status'=>'archived']);
        $this->get(route('admin.leads.index'))->assertSee(self::ALERT);
    }

    public function test_readers_get_no_configuration_link_and_internal_list_gets_no_tenant_alert(): void
    {
        $this->contractSolutions(['leads', 'product-sheets']);
        $reader = User::factory()->create();
        $this->a->users()->attach($reader, ['role'=>'viewer','is_active'=>true]);
        $this->actingAs($reader)->get(route('admin.leads.index'))->assertOk()->assertSee(self::ALERT)
            ->assertDontSee(route('admin.organization-privacy.index', $this->a), false);
        $this->get(route('admin.organization-privacy.index', $this->a))->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.leads.index'))->assertOk()->assertDontSee(self::ALERT);
    }

    public function test_public_layout_wraps_short_and_long_documents_without_changing_footer_links(): void
    {
        foreach (['Aviso corto', str_repeat("Texto largo de prueba.\n", 250)] as $content) {
            $document = $this->notice($this->a->id);
            $document->update(['content'=>$content]);
            app(\App\Services\LegalDocumentService::class)->publish($document);
            $response = $this->get(route('legal.organization', [$this->a->slug,'privacy']))->assertOk()
                ->assertSee('class="public-shell"',false)->assertSee('class="public-content"',false)
                ->assertSee('aria-label="Información legal"',false);
            $text = html_entity_decode(strip_tags(preg_replace('/<[^>]+>/', ' ', $response->getContent())), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertStringContainsString(preg_replace('/\s+/u', ' ', trim($content)), preg_replace('/\s+/u', ' ', $text));
            if ($directory=getenv('PRIVACY_CLOSURE_PREVIEW')) {
                file_put_contents($directory.'/'.(strlen($content)<100?'short':'long').'.html', $response->getContent());
            }
            $document->update(['status'=>'archived']);
            // Each iteration represents a new organization, preserving legal versions.
            if (strlen($content)<100) $this->a = \App\Models\Organization::create(['name'=>'Otro ficticio','slug'=>'otro-ficticio']);
        }
    }
}
