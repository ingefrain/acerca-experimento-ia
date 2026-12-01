<?php

namespace Tests\Feature;

use App\Models\{LegalDocument, Lead, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class OrganizationPrivacyUxTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function fields(int $version=1): array
    {
        return ['type'=>'privacy_notice','title'=>'Aviso ficticio','content'=>'Responder consultas y gestionar citas.',
            'version'=>$version,'effective_at'=>'2026-10-05','responsible_name'=>'Negocio ficticio','privacy_email'=>'privacy@example.test'];
    }

    public function test_business_has_only_privacy_and_preserves_published_versions_and_lead_evidence(): void
    {
        $this->contractSolutions(['leads','microsite','product-sheets']);
        $this->actingAs($this->client);
        $url=route('admin.organization-privacy.index',$this->a);
        $this->get($url)->assertOk()->assertSee('Sin configurar')->assertSee('Crear aviso')
            ->assertDontSee('Términos y condiciones')->assertDontSee('Pagos y renovaciones')->assertDontSee('Cookies')
            ->assertDontSee('name="type" required',false);
        $this->post(route('admin.organization-privacy.store',$this->a),$this->fields())->assertSessionHasNoErrors();
        $first=LegalDocument::where('organization_id',$this->a->id)->sole();
        $response=$this->get($url)->assertSee('Borrador')->assertSee('Ver borrador guardado')->assertSee('Publicar aviso');
        if($directory=getenv('PRIVACY_UX_PREVIEW'))file_put_contents($directory.'/business-draft.html',\Tests\Fixtures\VisualPageExporter::render($response->getContent(),[]));
        $this->assertNull(app(\App\Services\LegalDocumentService::class)->productPrivacyNotice($this->a));
        $this->get(route('admin.leads.index'))->assertSee('Configura tu aviso de privacidad');
        $this->post(route('admin.organization-privacy.publish',[$this->a,$first]))->assertSessionHasErrors('reviewed');
        $this->post(route('admin.organization-privacy.publish',[$this->a,$first]),['reviewed'=>1])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Publicado')->assertSee('Versión vigente: 1')->assertSee('Ver aviso público')->assertSee('Crear borrador de nueva versión');
        $this->get(route('admin.leads.index'))->assertDontSee('Configura tu aviso de privacidad');
        $lead=$this->ra['leads'];$lead->update(['metadata'=>['privacy_notice'=>['document_id'=>$first->id,'version'=>1]]]);$evidence=$lead->fresh()->metadata;
        $this->post(route('admin.organization-privacy.store',$this->a),$this->fields(2)+[])->assertSessionHasNoErrors();
        $second=LegalDocument::where('organization_id',$this->a->id)->where('version',2)->sole();
        $this->put(route('admin.organization-privacy.update',[$this->a,$second]),array_replace($this->fields(2),['content'=>'Aviso revisado nuevo.']))->assertSessionHasNoErrors();
        $this->get(route('legal.organization',[$this->a->slug,'privacy']))->assertSee($first->content)->assertDontSee('Aviso revisado nuevo.');
        $this->assertSame($first->id,app(\App\Services\LegalDocumentService::class)->productPrivacyNotice($this->a)->id);
        $this->post(route('admin.organization-privacy.publish',[$this->a,$second]),['reviewed'=>1])->assertSessionHasNoErrors();
        $this->get(route('legal.organization',[$this->a->slug,'privacy']))->assertSee('Aviso revisado nuevo.');
        $this->assertSame($first->content,$first->fresh()->content);
        $this->assertSame($evidence,$lead->fresh()->metadata);
        $this->get($url)->assertSee('Versiones conservadas')->assertSee('Versión vigente: 2');
    }

    public function test_external_notice_requires_publication_and_keeps_local_configuration_evidence(): void
    {
        $this->contractSolutions(['leads','microsite','product-sheets']);
        $product=$this->ra['microsites'];$product->update(['kind'=>'product']);
        $this->actingAs($this->client);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $fields=array_replace($this->fields(999),['delivery_mode'=>'external','content'=>null,'external_url'=>'https://example.com/privacy']);
        $this->post(route('admin.organization-privacy.store',$this->a),$fields)->assertSessionHasNoErrors();
        $document=LegalDocument::where('organization_id',$this->a->id)->sole();
        $this->assertSame(1,$document->version);
        $this->assertSame('', $document->content);
        $this->assertNull(app(\App\Services\LegalDocumentService::class)->productPrivacyNotice($this->a));
        $this->get(route('microsites.public',$product->slug))->assertDontSee('Enviar solicitud');
        $this->post(route('admin.organization-privacy.publish',[$this->a,$document]),['reviewed'=>1])->assertSessionHasNoErrors();
        $response=$this->get(route('microsites.public',$product->slug))->assertSee('href="https://example.com/privacy"',false);
        $this->post(route('microsites.contact',$product->slug),['name'=>'Consulta ficticia','email'=>'test@example.test','submission_token'=>$response->viewData('submissionToken')])->assertRedirect();
        $lead=Lead::where('microsite_id',$product->id)->sole();$evidence=$lead->metadata;
        $notice=$evidence['privacy_notice'];
        $this->assertSame($document->id,$notice['document_id']);
        $this->assertSame('https://example.com/privacy',$notice['url']);
        $this->assertSame('external',$notice['delivery_mode']);
        $this->assertArrayNotHasKey('content_sha256',$notice);
        $this->assertArrayNotHasKey('consented_at',$notice);
        $this->post(route('admin.organization-privacy.store',$this->a),array_replace($fields,['external_url'=>'https://example.com/privacy-v2']))->assertSessionHasNoErrors();
        $second=LegalDocument::where('organization_id',$this->a->id)->where('version',2)->sole();
        $this->put(route('admin.organization-privacy.update',[$this->a,$second]),array_replace($fields,['version'=>100,'external_url'=>'https://example.com/privacy-v2']))->assertSessionHasNoErrors();
        $this->assertSame(2,$second->fresh()->version);
        $stale=$this->get(route('microsites.public',$product->slug))->viewData('submissionToken');
        $this->post(route('admin.organization-privacy.publish',[$this->a,$second]),['reviewed'=>1])->assertSessionHasNoErrors();
        $this->post(route('microsites.contact',$product->slug),['name'=>'Consulta nueva','email'=>'test@example.test','submission_token'=>$stale])->assertStatus(419);
        $this->assertSame($evidence,$lead->fresh()->metadata);
        $this->assertSame('https://example.com/privacy',$document->fresh()->external_url);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->get(route('legal.organization',[$this->a->slug,'privacy']))->assertSee('https://example.com/privacy-v2');
        $this->put(route('admin.organization-privacy.update',[$this->b,$second]),$fields)->assertNotFound();
    }

    public function test_external_configuration_rejects_unsafe_urls_and_global_external_modes(): void
    {
        $this->actingAs($this->client);
        foreach(['http://example.com/privacy','https://localhost/privacy','https://127.0.0.1','https://192.168.1.1','https://[::1]','https://user:password@example.com','https://business.local/privacy','https://127.1/privacy','https://[::ffff:127.0.0.1]/privacy'] as $url) {
            $this->post(route('admin.organization-privacy.store',$this->a),array_replace($this->fields(),['delivery_mode'=>'external','external_url'=>$url]))->assertSessionHasErrors('external_url');
        }
        $this->assertDatabaseCount('legal_documents',0);
        $this->actingAs(User::factory()->superAdmin()->create())->post(route('admin.legal.store'),$this->fields()+['delivery_mode'=>'external','external_url'=>'https://example.com'])->assertSessionHasErrors('delivery_mode');
    }

    public function test_direct_requests_cannot_create_or_manage_other_document_types(): void
    {
        $this->actingAs($this->client);
        foreach(['terms','payment_policy','cancellation_policy','cookie_policy'] as $type)
            $this->post(route('admin.organization-privacy.store',$this->a),array_replace($this->fields(),['type'=>$type]))->assertSessionHasErrors('type');
        $legacy=LegalDocument::create($this->fields()+['organization_id'=>$this->a->id,'scope_key'=>'organization:'.$this->a->id,'status'=>'draft']);
        $legacy->update(['type'=>'terms']);
        $this->put(route('admin.organization-privacy.update',[$this->a,$legacy]),$this->fields())->assertForbidden();
        $this->post(route('admin.organization-privacy.publish',[$this->a,$legacy]),['reviewed'=>1])->assertForbidden();
        $this->post(route('admin.organization-privacy.archive',[$this->a,$legacy]))->assertForbidden();
        $this->assertSame('draft',$legacy->fresh()->status);
        $this->get(route('admin.organization-privacy.index',$this->b))->assertNotFound();
        $this->post(route('admin.legal.store'),$this->fields())->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.legal.index'))->assertOk()->assertSee('Términos y condiciones')->assertSee('Cookies');
    }
}
