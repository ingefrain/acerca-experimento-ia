<?php

namespace Tests\Feature;

use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\PrivacyRequest;
use App\Models\User;
use App\Services\LegalDocumentService;
use Database\Seeders\LegalDocumentDraftSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class LegalPrivacyTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function internal(): User
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);

        return $admin;
    }

    public function test_business_notice_renders_saved_markdown_without_activation(): void
    {
        $this->internal();
        $content = "# Aviso del negocio\n**Responsable**\n- Atender consultas\n<script>alert(1)</script>";
        $document = $this->document($this->a->id, ['content'=>$content]);
        $this->get(route('legal.organization', [$this->a->slug, 'privacy']))->assertOk()
            ->assertSee('<h3>Aviso del negocio</h3>', false)
            ->assertSee('<strong>Responsable</strong>', false)
            ->assertSee('<li>Atender consultas</li>', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->get(route('admin.organization-privacy.index', $this->a))->assertOk()
            ->assertSee('<strong>Responsable</strong>', false)
            ->assertSee('privacy-editor.js?v=', false)->assertDontSee('Activar formato ligero');
        $this->assertSame($content, $document->fresh()->content);
    }

    public function test_archived_documents_have_a_separate_read_only_view(): void
    {
        $this->internal();
        $archived = $this->document(null, ['title'=>'Prueba archivada única', 'status'=>'archived']);
        $this->document(null, ['title'=>'Documento vigente único', 'version'=>2]);
        $this->get('/admin/legal')->assertOk()->assertSee('Ver archivo')
            ->assertDontSee('Prueba archivada única')->assertSee('Documento vigente único');
        $this->get('/admin/legal?archived=1')->assertOk()->assertSee('Prueba archivada única')
            ->assertDontSee('Documento vigente único')->assertDontSee('Publicar versión');
        $this->assertSame('archived', $archived->fresh()->status);
    }

    public function test_archived_document_prefills_a_new_version_without_saving_or_changing_source(): void
    {
        $this->internal();
        $source = $this->document(null, ['title'=>'Documento para reutilizar', 'status'=>'archived', 'content'=>'**Contenido original**']);
        $before = $source->fresh()->getAttributes();
        $count = LegalDocument::count();
        $this->get('/admin/legal?from='.$source->id)->assertOk()
            ->assertSee('Documento para reutilizar')->assertSee('**Contenido original**')
            ->assertSee('value="2"', false);
        $this->assertSame($count, LegalDocument::count());
        $this->assertSame($before, $source->fresh()->getAttributes());
        $foreign = $this->document($this->b->id, ['status'=>'archived']);
        $this->get('/admin/legal?from='.$foreign->id)->assertNotFound();
        $this->get(route('admin.organization-privacy.index', [$this->a, 'from'=>$foreign->id]))->assertNotFound();
    }

    public function test_organization_archive_does_not_include_other_organizations_or_global_documents(): void
    {
        $this->internal();
        $first = $this->a;
        $second = $this->b;
        $this->document($first->id, ['title'=>'Archivo propio', 'status'=>'archived']);
        $this->document($second->id, ['title'=>'Archivo ajeno', 'status'=>'archived']);
        $this->document(null, ['title'=>'Archivo global', 'status'=>'archived']);
        $this->get(route('admin.organization-privacy.index', [$first, 'archived'=>1]))
            ->assertOk()->assertSee('Archivo propio')->assertDontSee('Archivo ajeno')->assertDontSee('Archivo global');
        $this->get(route('admin.organization-privacy.index', $first))->assertOk()->assertDontSee('Archivo propio');
    }

    private function fields(array $overrides = []): array
    {
        return array_replace(['type' => 'privacy_notice', 'title' => 'Aviso de prueba', 'version' => 1,
            'content' => 'Información de prueba <script>alert(1)</script>', 'effective_at' => '2026-10-01',
            'responsible_name' => 'Responsable demo', 'privacy_email' => 'privacy@example.test'], $overrides);
    }

    private function document(?int $organizationId = null, array $overrides = []): LegalDocument
    {
        return LegalDocument::create($this->fields($overrides) + ['organization_id' => $organizationId,
            'scope_key' => $organizationId ? 'organization:'.$organizationId : 'global', 'status' => 'published', 'published_at' => now()]);
    }

    public function test_formatted_notice_keeps_source_and_history(): void
    {
        $this->internal();
        $old = $this->document(null, ['content'=>'**Histórico sin formato**']);
        $source = "# Privacidad\n**Responsable**\n<script>alert(1)</script>";
        $this->post('/admin/legal', $this->fields(['version'=>2, 'content'=>$source]))->assertSessionHasNoErrors();
        $draft = LegalDocument::latest('id')->firstOrFail();
        $this->post(route('admin.legal.publish', $draft))->assertSessionHasNoErrors();
        $this->get('/privacy')->assertOk()->assertSee('<h3>Privacidad</h3>', false)
            ->assertSee('<strong>Responsable</strong>', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->assertSame($source, $draft->fresh()->content);
        $this->assertSame('**Histórico sin formato**', $old->fresh()->content);
    }

    public function test_global_publication_keeps_old_versions_and_escapes_content(): void
    {
        $this->internal();
        $this->post('/admin/legal', $this->fields())->assertSessionHasNoErrors();
        $first = LegalDocument::firstOrFail();
        $this->assertSame('draft', $first->status);
        $this->get('/privacy')->assertNotFound()->assertSee('Documento no disponible');
        $this->post(route('admin.legal.publish', $first))->assertSessionHasNoErrors();
        $this->get('/privacy')->assertOk()->assertSee('Aviso de prueba')->assertDontSee('<script>alert(1)</script>', false);
        $this->post('/admin/legal', $this->fields(['version' => 2, 'title' => 'Aviso nuevo']))->assertSessionHasNoErrors();
        $second = LegalDocument::latest('id')->first();
        $this->post(route('admin.legal.publish', $second))->assertSessionHasNoErrors();
        $this->get('/privacy')->assertOk()->assertSee('Aviso nuevo');
        $this->assertSame($first->content, $first->fresh()->content);
        $this->assertNotNull($first->fresh()->published_at);
        $this->assertDatabaseCount('legal_documents', 2);
        $this->post('/admin/legal', $this->fields())->assertSessionHasErrors('version');
        $this->get('/admin/legal')->assertOk()->assertSee('Historial de versiones')->assertSee('Aviso de prueba');
    }

    public function test_drafts_can_be_edited_but_published_versions_and_foreign_scopes_cannot(): void
    {
        $this->internal();
        $this->post('/admin/legal', $this->fields())->assertSessionHasNoErrors();
        $document = LegalDocument::firstOrFail();
        $this->put(route('admin.legal.update', $document), $this->fields(['title' => 'Revisado']))->assertSessionHasNoErrors();
        $this->assertSame('Revisado', $document->fresh()->title);
        $this->post(route('admin.legal.publish', $document))->assertSessionHasNoErrors();
        $this->put(route('admin.legal.update', $document), $this->fields(['title' => 'Sobrescrito']))->assertSessionHasErrors('document');
        $this->assertSame('Revisado', $document->fresh()->title);
        $this->actingAs($this->client);
        $this->put(route('admin.legal.update', $document), $this->fields())->assertForbidden();
        $this->put(route('admin.organization-privacy.update', [$this->a, $document]), $this->fields())->assertNotFound();
    }

    public function test_published_document_cannot_be_overwritten(): void
    {
        $document = $this->document();
        $this->expectException(ValidationException::class);
        $document->update(['content' => 'Changed']);
    }

    public function test_organization_document_takes_priority_and_archiving_restores_fallback(): void
    {
        $global = $this->document();
        $this->actingAs($this->client);
        $this->post(route('admin.organization-privacy.store', $this->a), $this->fields(['title' => 'Aviso propio']))->assertSessionHasNoErrors();
        $own = LegalDocument::where('organization_id', $this->a->id)->firstOrFail();
        $this->assertSame($this->a->id, $own->organization_id);
        $this->assertSame($this->client->id, $own->created_by);
        $this->post(route('admin.organization-privacy.publish', [$this->a, $own]), ['reviewed'=>1])->assertSessionHasNoErrors();
        $this->get('/legal/negocio-a/privacy')->assertOk()->assertSee('Aviso propio')->assertDontSee('Se muestra el documento global');
        $this->get('/legal/negocio-b/privacy')->assertOk()->assertSee($global->title)->assertSee('Se muestra el documento global');
        $this->post(route('admin.organization-privacy.archive', [$this->a, $own]))->assertSessionHasNoErrors();
        $this->get('/legal/negocio-a/privacy')->assertOk()->assertSee($global->title);
    }

    public function test_future_publication_waits_for_effective_date(): void
    {
        $old = $this->document();
        $new = $this->document(null, ['version' => 2, 'title' => 'Futuro', 'effective_at' => now()->addDay()]);
        $this->assertSame($old->id, app(LegalDocumentService::class)->current('privacy_notice')->id);
        $this->travel(2)->days();
        $this->assertSame($new->id, app(LegalDocumentService::class)->current('privacy_notice')->id);
    }

    public function test_clients_cannot_publish_global_or_foreign_documents_or_spoof_ownership(): void
    {
        $global = $this->document();
        $foreign = $this->document($this->b->id);
        $this->actingAs($this->client);
        $this->get('/admin/legal')->assertForbidden();
        $this->post('/admin/legal', $this->fields())->assertForbidden();
        $this->post(route('admin.legal.publish', $global))->assertForbidden();
        $this->post(route('admin.organization-privacy.publish', [$this->a, $global]))->assertNotFound();
        $this->post(route('admin.organization-privacy.publish', [$this->a, $foreign]))->assertNotFound();
        $this->get(route('admin.organization-privacy.index', $this->b))->assertNotFound();
        $this->post(route('admin.organization-privacy.store', $this->a), $this->fields(['organization_id' => $this->b->id]))->assertSessionHasErrors('organization_id');
        $this->post(route('admin.organization-privacy.store', $this->a), $this->fields(['type' => 'payment_policy']))->assertSessionHasErrors('type');
        foreach (['organization_editor', 'organization_viewer'] as $role) {
            $this->role($role);
            $this->get(route('admin.organization-privacy.index', $this->a))->assertForbidden();
        }
    }

    public function test_terms_acceptance_is_explicit_idempotent_and_bound_to_user_and_version(): void
    {
        $terms = $this->document(null, ['type' => 'terms']);
        $this->actingAs($this->client);
        $this->get('/terms')->assertOk();
        $this->assertDatabaseCount('legal_acceptances', 0);
        $this->post(route('admin.privacy.accept', $terms))->assertSessionHasErrors('confirm');
        $this->post(route('admin.privacy.accept', $terms), ['confirm' => 1])->assertSessionHasNoErrors();
        $this->post(route('admin.privacy.accept', $terms), ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('legal_acceptances', 1);
        $record = LegalAcceptance::firstOrFail();
        $this->assertSame($this->client->id, $record->user_id);
        $this->assertSame($terms->id, $record->document_id);
        $this->assertSame('contractual_acceptance', $record->kind);
        $this->assertNotNull($record->accepted_at);
        $this->assertNull($record->metadata);
        $this->post(route('admin.privacy.accept', $terms), ['confirm' => 1, 'user_id' => 999, 'metadata' => ['ip' => '127.0.0.1']])->assertSessionHasErrors(['user_id', 'metadata']);
        $foreign = $this->document($this->b->id, ['type' => 'terms']);
        $this->post(route('admin.privacy.accept', $foreign), ['confirm' => 1])->assertSessionHasErrors('document');
        $privacy = $this->document();
        $this->post(route('admin.privacy.accept', $privacy), ['confirm' => 1])->assertSessionHasErrors('document');
        $this->assertDatabaseCount('legal_acceptances', 1);
    }

    public function test_shown_and_specific_consent_are_distinct_from_contractual_acceptance(): void
    {
        $document = $this->document();
        $service = app(LegalDocumentService::class);
        $shown = $service->record($document, $this->client, null, 'shown', 'privacy_center');
        $consent = $service->record($document, $this->client, null, 'specific_consent', 'privacy_center', 'optional_contact');
        $this->assertNull($shown->accepted_at);
        $this->assertNotNull($shown->occurred_at);
        $this->assertSame('specific_consent', $consent->kind);
        $this->assertSame(['purpose' => 'optional_contact'], $consent->metadata);
    }

    public function test_privacy_request_uses_current_identity_and_does_not_delete_records(): void
    {
        $this->actingAs($this->client);
        $before = [$this->a->subscriptions()->count(), User::count()];
        $this->post(route('admin.privacy.store'), ['type' => 'cancellation', 'description' => 'Deseo cancelar mis datos.', 'target' => 'organization'])->assertSessionHasNoErrors();
        $request = PrivacyRequest::firstOrFail();
        $this->assertSame($this->client->id, $request->user_id);
        $this->assertSame($this->a->id, $request->organization_id);
        $this->assertSame('received', $request->status);
        $this->assertSame($before, [$this->a->subscriptions()->count(), User::count()]);
        $this->post(route('admin.privacy.store'), ['type' => 'access', 'description' => 'Consulta', 'target' => 'acerca', 'organization_id' => $this->b->id, 'status' => 'approved'])->assertSessionHasErrors(['organization_id', 'status']);
        $this->get(route('admin.privacy.show'))->assertOk()->assertSee('Deseo cancelar mis datos.');
    }

    public function test_privacy_management_is_scoped_and_global_requests_remain_internal(): void
    {
        $own = PrivacyRequest::create(['user_id' => $this->client->id, 'organization_id' => $this->a->id, 'requester_name' => 'Ana', 'requester_email' => 'a@example.test', 'type' => 'access', 'description' => 'Solicitud A', 'requested_at' => now()]);
        $foreign = PrivacyRequest::create(['organization_id' => $this->b->id, 'requester_name' => 'B', 'requester_email' => 'b@example.test', 'type' => 'access', 'description' => 'PRIVADO B', 'requested_at' => now()]);
        $global = PrivacyRequest::create(['requester_name' => 'C', 'requester_email' => 'c@example.test', 'type' => 'access', 'description' => 'PRIVADO GLOBAL', 'requested_at' => now()]);
        $this->actingAs($this->client);
        $this->get(route('admin.organization-privacy.index', $this->a))->assertOk()->assertSee('Solicitud A')->assertDontSee('PRIVADO B')->assertDontSee('PRIVADO GLOBAL');
        $this->get(route('admin.privacy.show'))->assertOk()->assertDontSee('PRIVADO B')->assertDontSee('PRIVADO GLOBAL');
        $this->get('/admin/privacy-requests')->assertForbidden();
        foreach ([$foreign, $global] as $record) {
            $this->patch(route('admin.privacy-management.update', $record), ['status' => 'in_review'])->assertNotFound();
        }
        $this->patch(route('admin.privacy-management.update', $own), ['status' => 'completed'])->assertSessionHasErrors('resolution_notes');
        $this->patch(route('admin.privacy-management.update', $own), ['status' => 'completed', 'resolution_notes' => 'Información entregada por el canal acordado.'])->assertSessionHasNoErrors();
        $this->assertNotNull($own->fresh()->resolved_at);
        $this->role('organization_viewer');
        $this->patch(route('admin.privacy-management.update', $own), ['status' => 'received'])->assertForbidden();
    }

    public function test_privacy_center_remains_available_when_suspended_or_without_membership(): void
    {
        $this->a->currentSubscription->update(['status' => 'suspended']);
        $this->actingAs($this->client)->get(route('admin.privacy.show'))->assertOk();
        $this->client->organizations()->detach();
        $this->get(route('admin.privacy.show'))->assertOk();
        $this->post(route('admin.privacy.store'), ['type' => 'access', 'description' => 'Mis datos', 'target' => 'acerca'])->assertSessionHasNoErrors();
    }

    public function test_account_closure_deactivates_access_without_touching_contracts(): void
    {
        $this->client->update(['password' => 'DevelopmentTestOnly!42']);
        $this->actingAs($this->client);
        $this->post(route('admin.privacy.close'), ['confirm' => 1, 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post(route('admin.privacy.close'), ['confirm' => 1, 'password' => 'DevelopmentTestOnly!42'])->assertRedirect('/login');
        $this->assertFalse($this->client->fresh()->is_active);
        $this->assertSame('active', $this->a->currentSubscription->status);
        $this->assertFalse($this->a->currentSubscription->cancel_at_period_end);
        $this->assertGuest();
        $this->actingAs($this->client)->get('/admin/account/privacy')->assertRedirect('/login');
    }

    public function test_draft_seeder_is_repeatable_and_does_not_publish_or_overwrite(): void
    {
        $this->seed(LegalDocumentDraftSeeder::class);
        $this->assertDatabaseCount('legal_documents', 5);
        $document = LegalDocument::where('type', 'terms')->firstOrFail();
        $document->update(['content' => 'Contenido revisado']);
        app(LegalDocumentService::class)->publish($document);
        $this->seed(LegalDocumentDraftSeeder::class);
        $this->assertDatabaseCount('legal_documents', 5);
        $this->assertSame('Contenido revisado', $document->fresh()->content);
        $this->assertSame(1, LegalDocument::where('status', 'published')->count());
    }

    public function test_public_footers_link_contextual_documents_without_changing_seo(): void
    {
        $this->contractSolutions(['microsite', 'menu']);
        $this->get('/')->assertOk()->assertSee(route('legal.global', 'privacy'), false)->assertSee('rel="canonical"', false);
        $this->get('/c/aaa')->assertOk()->assertSee(route('legal.organization', ['negocio-a', 'privacy']), false);
        $this->get('/m/aaa')->assertOk()->assertSee(route('legal.organization', ['negocio-a', 'terms']), false);
        $this->get('/admin/account/privacy')->assertRedirect('/login');
        $this->get('/admin/legal')->assertRedirect('/login');
    }
    public function test_organization_editor_supports_manual_text_generator_and_reviewed_publication(): void
    {
        $this->actingAs($this->client);
        $r=$this->get(route('admin.organization-privacy.index',$this->a))->assertOk()
            ->assertSee('Generar un borrador provisional')->assertSee('Vista previa del texto')->assertSee('data-privacy-business',false)
            ->assertSee('No se ejecuta HTML')->assertDontSee('contenteditable');
        if($directory=getenv('PRIVACY_EDITOR_PREVIEW')) {
            file_put_contents($directory.'/editor.html', \Tests\Fixtures\VisualPageExporter::render($r->getContent(), []));
        }
        $content='Aviso revisado de prueba. <script>alert("test")</script> Sin marketing.';
        $this->post(route('admin.organization-privacy.store',$this->a),$this->fields(['content'=>$content]))->assertSessionHasNoErrors();
        $draft=LegalDocument::where('organization_id',$this->a->id)->sole();
        $this->assertSame('draft',$draft->status);
        $this->get(route('legal.organization',[$this->a->slug,'privacy']))->assertNotFound();
        $this->put(route('admin.organization-privacy.update',[$this->a,$draft]),$this->fields(['content'=>$content.' Editado.']))->assertSessionHasNoErrors();
        $this->post(route('admin.organization-privacy.publish',[$this->a,$draft]))->assertSessionHasErrors('reviewed');
        $this->assertSame('draft',$draft->fresh()->status);
        $this->post(route('admin.organization-privacy.publish',[$this->a,$draft]),['reviewed'=>1])->assertSessionHasNoErrors();
        $this->get(route('legal.organization',[$this->a->slug,'privacy']))->assertOk()->assertSee('Editado.')
            ->assertSee('&lt;script&gt;',false)->assertDontSee('<script>alert("test")</script>',false);
        $this->assertSame($content.' Editado.',$draft->fresh()->content);
        $this->get(route('admin.organization-privacy.index',$this->a))->assertOk()->assertSee('Publicado');
    }

}
