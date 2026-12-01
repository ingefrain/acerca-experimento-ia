<?php
namespace Tests\Feature;
use App\Models\{Lead, Microsite, User};
use App\Notifications\LeadCreatedForBusiness;
use App\Services\{MicrositeImageService, ImageProcessor};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Notification, Storage};
use Illuminate\Notifications\AnonymousNotifiable;
use App\Notifications\Channels\SafeMailChannel;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;
class ProductLeadTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;
    private function product(): Microsite {
        $this->contractSolutions(['microsite', 'leads', 'product-sheets']);
        $this->privacyNotice();
        $product = $this->ra['microsites'];
        $product->update(['kind'=>'product', 'title'=>'Horizontes', 'creator_name'=>'Autor ficticio', 'materials'=>'Óleo', 'dimensions'=>'40 × 60 cm', 'additional_information'=>'Obra de prueba']);
        return $product;
    }
    public function test_replaced_product_photo_is_kept_when_used_as_another_cover(): void {
        Storage::fake('public'); $p = $this->product(); $this->actingAs($this->client);
        $data = ['organization_id'=>$this->a->id,'slug'=>$p->slug,'title'=>$p->title,'kind'=>'product','is_active'=>1];
        $this->put(route('admin.microsites.update',$p),$data+['photos'=>[UploadedFile::fake()->image('old.png')]])->assertSessionHasNoErrors();
        $shared = $p->fresh()->photos[0];
        $this->rb['microsites']->update(['cover_path'=>$shared]);
        $this->put(route('admin.microsites.update',$p),$data+['photos'=>[UploadedFile::fake()->image('new.png')]])->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($shared);
        $this->assertNotSame($shared,$p->fresh()->photos[0]);
    }

    public function test_retention_proposal_is_visible_and_expiration_keeps_photos_and_leads(): void {
        Storage::fake('public'); $p = $this->product(); $this->actingAs($this->client);
        $path = 'microsites/'.$p->id.'/photos/historical.webp';
        Storage::disk('public')->put($path,'historical fixture'); $p->update(['photos'=>[$path]]);
        $lead = $this->ra['leads']; $history = $lead->fresh()->getAttributes();
        $this->get(route('admin.microsites.index'))->assertOk()->assertSee('No hay borrado automático habilitado');
        $this->get(route('admin.subscription'))->assertOk()->assertSee('30 días')->assertSee('90 días');
        $this->a->currentSubscription()->first()->update(['status'=>'expired','ends_at'=>now()->subDays(100)]);
        $this->get(route('microsites.public',$p->slug))->assertStatus(503);
        Storage::disk('public')->assertExists($path);
        $this->assertSame([$path],$p->fresh()->photos);
        $this->assertSame($history,$lead->fresh()->getAttributes());
    }

    private function privacyNotice(): \App\Models\LegalDocument {
        return \App\Models\LegalDocument::firstOrCreate(['scope_key'=>'organization:'.$this->a->id, 'type'=>'privacy_notice', 'version'=>1], [
            'organization_id'=>$this->a->id, 'title'=>'Aviso ficticio de pruebas', 'content'=>'Documento ficticio: responder solicitudes, sin marketing.',
            'responsible_name'=>$this->a->name, 'privacy_email'=>'privacy@example.test', 'status'=>'published', 'effective_at'=>now()->subDay(), 'published_at'=>now(),
        ]);
    }
    private function fields(Microsite $product, array $extra = []): array {
        $token = $this->get(route('microsites.public', $product->slug))->assertOk()->viewData('submissionToken');
        return $extra + ['name'=>'Interesado ficticio', 'email'=>'interesado@example.test', 'message'=>'Solicitar precio', 'submission_token'=>$token];
    }
    public function test_published_product_has_private_origin_form_photos_and_organization_privacy(): void {
        $p=$this->product(); $p->update(['photos'=>['microsites/'.$p->id.'/photos/test.webp']]);
        $r=$this->get(route('microsites.public',$p->slug))->assertOk()->assertSee('Horizontes')->assertSee('Autor ficticio')->assertSee('Óleo')->assertSee('Solicitar información')
            ->assertSee(route('microsites.contact',$p->slug),false)->assertSee(route('legal.organization',[$this->a->slug,'privacy']),false)
            ->assertDontSee('name="organization_id"',false)->assertDontSee('name="microsite_id"',false)->assertDontSee('SECRETO INTERNO');
        if($directory=getenv('PRODUCT_PREVIEW_DIRECTORY')) {
            file_put_contents($directory.'/product.html', \Tests\Fixtures\VisualPageExporter::render($r->getContent(), []));
            $editor=$this->actingAs($this->client)->get(route('admin.microsites.edit',$p))->assertOk();
            file_put_contents($directory.'/product-editor.html', \Tests\Fixtures\VisualPageExporter::render($editor->getContent(), []));
        }
    }
    public function test_phone_or_email_create_correct_organization_and_historical_resource(): void {
        $p=$this->product();
        foreach([['email'=>'solo@example.test'],['email'=>null,'phone'=>'+52 33 1234 5678']] as $contact) {
            $fields=$this->fields($p,$contact);
            $this->post(route('microsites.contact',$p->slug),$fields)->assertRedirect(route('microsites.public',$p->slug).'#consulta');
        }
        $leads=Lead::where('microsite_id',$p->id)->get(); $this->assertCount(2,$leads);
        foreach($leads as $l){$this->assertSame($this->a->id,$l->organization_id);$this->assertSame('Horizontes',$l->resource_name);$this->assertSame('new',$l->status);$this->assertNotEmpty($l->metadata['privacy_notice']['shown_at']);$this->assertArrayNotHasKey('consented_at',$l->metadata);}
        $this->assertNull($leads[0]->phone);$this->assertSame('+523312345678',$leads[1]->phone);
        $p->update(['title'=>'Nuevo título']);$this->assertSame('Horizontes',$leads[0]->fresh()->resource_name);
    }
    public function test_validation_honeypot_and_origin_manipulation_are_rejected(): void {
        $p=$this->product();$fields=$this->fields($p);
        $case = 1;
        foreach([['name'=>''],['phone'=>null,'email'=>null],['email'=>'incorrecto'],['company_website'=>'spam'],['organization_id'=>$this->b->id],['microsite_id'=>$this->rb['microsites']->id],['source'=>'nfc'],['resource_name'=>'Otro']] as $bad) {
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.'.$case++]);
            $this->post(route('microsites.contact',$p->slug),array_replace($fields,$bad))->assertSessionHasErrors();

        }
        $this->assertSame(0,Lead::where('microsite_id',$p->id)->count());
    }
    public function test_double_submit_creates_one_lead_and_one_business_notification(): void {
        $p=$this->product();$this->a->update(['email'=>'galeria@example.test']);config(['notifications.email_enabled'=>true,'mail.default'=>'array']);Notification::fake();
        $fields=$this->fields($p);
        for($i=0;$i<2;$i++)$this->post(route('microsites.contact',$p->slug),$fields)->assertRedirect();
        $this->assertSame(1,Lead::where('microsite_id',$p->id)->count());
        Notification::assertSentOnDemandTimes(LeadCreatedForBusiness::class,1);
        Notification::assertSentOnDemand(LeadCreatedForBusiness::class,function($n,$channels,$recipient){
            $this->assertSame('galeria@example.test',$recipient->routeNotificationFor('mail'));
            $this->assertSame('notifications',$n->queue);$this->assertSame('database',$n->connection);
            $this->assertTrue($n->shouldSend($recipient,SafeMailChannel::class));
            $text=implode(' ',$n->toMail($recipient)->introLines);
            $this->assertStringNotContainsString('interesado@example.test',$text);
            $this->assertStringNotContainsString('Solicitar precio',$text);
            return true;
        });
    }
    public function test_same_person_can_consult_two_products(): void {
        $p=$this->product();$other=Microsite::create(['organization_id'=>$this->a->id,'slug'=>'otra-obra','title'=>'Otra obra','kind'=>'product','is_active'=>true]);
        foreach([$p,$other] as $product)$this->post(route('microsites.contact',$product->slug),$this->fields($product))->assertRedirect();
        $this->assertSame(2,Lead::where('source','product')->count());
    }
    public function test_unpublished_standard_inactive_and_uncontracted_products_cannot_receive_leads(): void {
        $p=$this->product();$fields=$this->fields($p);$p->update(['is_active'=>false]);
        $this->get(route('microsites.public',$p->slug))->assertNotFound();$this->post(route('microsites.contact',$p->slug),$fields)->assertNotFound();
        $p->update(['is_active'=>true,'kind'=>'standard']);$this->post(route('microsites.contact',$p->slug),$fields)->assertNotFound();
        $p->update(['kind'=>'product']);$this->contractSolutions(['microsite']);
        $this->get(route('microsites.public',$p->slug))->assertStatus(503)->assertDontSee('Solicitar información');
        $this->post(route('microsites.contact',$p->slug),$fields)->assertForbidden();
        $this->contractSolutions(['leads']);$this->get(route('microsites.public',$p->slug))->assertStatus(503);
        $this->post(route('microsites.contact',$p->slug),$fields)->assertForbidden();
    }
    public function test_sixth_submission_is_rate_limited_and_forged_token_cannot_create_lead(): void {
        $p=$this->product();$fields=$this->fields($p);
        $this->post(route('microsites.contact',$p->slug),array_replace($fields,['submission_token'=>str_repeat('a',64)]))->assertStatus(419)->assertSee('Iniciar sesión');
        for($i=0;$i<4;$i++)$this->post(route('microsites.contact',$p->slug),$fields)->assertRedirect();
        $this->post(route('microsites.contact',$p->slug),$fields)->assertStatus(429);
        $this->assertSame(1,Lead::where('source','product')->count());
    }
    public function test_organization_lead_visibility_and_roles_are_preserved(): void {
        $p=$this->product();$this->post(route('microsites.contact',$p->slug),$this->fields($p))->assertRedirect();$lead=Lead::where('microsite_id',$p->id)->sole();
        $this->actingAs($this->client)->get(route('admin.leads.index'))->assertOk()->assertSee('Horizontes')->assertDontSee('BBB');
        $this->get(route('admin.leads.show',$this->rb['leads']))->assertNotFound();
        $this->get(route('admin.leads.show',$lead))->assertOk()->assertSee('Horizontes');
        $this->patch(route('admin.leads.status',$lead),['status'=>'contacted'])->assertRedirect();
        $this->role('organization_viewer');$this->patch(route('admin.leads.status',$lead),['status'=>'closed'])->assertForbidden();
        $this->put(route('admin.microsites.update',$p),[])->assertForbidden();
        $exec=User::factory()->create(['internal_role'=>'commercial_executive']);$this->actingAs($exec)->get(route('admin.leads.index'))->assertForbidden();
    }
    public function test_gallery_uses_existing_image_processor_and_can_remove_its_photos(): void {
        Storage::fake('public');$p=$this->product();$this->actingAs($this->client);
        $data=['organization_id'=>$this->a->id,'slug'=>$p->slug,'title'=>$p->title,'kind'=>'product','is_active'=>1,
            'photos'=>[UploadedFile::fake()->image('one.png')]];
        $this->put(route('admin.microsites.update',$p),$data)->assertSessionHasNoErrors();
        $paths=$p->fresh()->photos;$this->assertCount(1,$paths);
        foreach($paths as $path){Storage::disk('public')->assertExists($path);$this->assertSame('image/webp',getimagesize(Storage::disk('public')->path($path))['mime']);}
        unset($data['photos']);$data['remove_photos']=[0];$this->put(route('admin.microsites.update',$p),$data)->assertSessionHasNoErrors();
        $this->assertSame([],$p->fresh()->photos);Storage::disk('public')->assertMissing($paths[0]);
    }
    public function test_replacing_photo_removes_old_file_and_keeps_one(): void {
        Storage::fake('public');$p=$this->product();$this->actingAs($this->client);
        $data=['organization_id'=>$this->a->id,'slug'=>$p->slug,'title'=>$p->title,'kind'=>'product','is_active'=>1];
        $this->put(route('admin.microsites.update',$p),$data+['photos'=>[UploadedFile::fake()->image('one.png')]])->assertSessionHasNoErrors();
        $old=$p->fresh()->photos[0];
        $this->put(route('admin.microsites.update',$p),$data+['photos'=>[UploadedFile::fake()->image('replacement.png')]])->assertSessionHasNoErrors();
        $this->assertCount(1,$p->fresh()->photos);Storage::disk('public')->assertMissing($old);
        $this->assertCount(1,Storage::disk('public')->allFiles());
        $this->get(route('microsites.public',$p->slug))->assertOk()->assertSee('Ampliar fotografía');
    }
    public function test_new_product_can_be_created_with_photographs_and_existing_share_controls(): void {
        Storage::fake('public');$this->product();$this->actingAs($this->client);
        $this->post(route('admin.microsites.store'),['organization_id'=>$this->a->id,'slug'=>'nueva-obra','title'=>'Nueva obra','kind'=>'product','is_active'=>1,
            'creator_name'=>'Fabricante ficticio','photos'=>[UploadedFile::fake()->image('work.png')]])->assertSessionHasNoErrors();
        $p=Microsite::where('slug','nueva-obra')->sole();$this->assertSame('product',$p->kind);$this->assertCount(1,$p->photos);
        Storage::disk('public')->assertExists($p->photos[0]);
        $this->get(route('admin.microsites.show',$p))->assertOk()->assertSee('Copiar enlace')->assertSee(route('microsites.public',$p->slug),false);
        $this->get(route('admin.microsites.share-qr',$p))->assertOk()->assertHeader('Content-Type','image/png');
        $this->actingAs($this->client)->post(route('admin.microsites.store'),['organization_id'=>$this->b->id])->assertForbidden();
    }
    public function test_failed_gallery_upload_rolls_back_text_and_removes_new_files(): void {
        Storage::fake('public');$p=$this->product();$path="microsites/{$p->id}/photos/new.webp";
        Storage::disk('public')->put($path,'fixture');
        $this->mock(ImageProcessor::class,function($mock)use($path){
            $mock->shouldReceive('store')->once()->ordered()->andReturn(['path'=>$path]);

        });
        $this->mock(\App\Services\ImageUploadService::class, fn($mock) => $mock->shouldReceive('update')->once()->andThrow(new \RuntimeException('fixture failure')));
        $request=\Illuminate\Http\Request::create('/','PUT');$request->files->set('photos',[UploadedFile::fake()->image('one.png')]);
        try{app(MicrositeImageService::class)->update($p,['title'=>'No debe guardarse'],$request);$this->fail('Expected upload failure');}
        catch(\RuntimeException $e){$this->assertSame('fixture failure',$e->getMessage());}
        $this->assertSame('Horizontes',$p->fresh()->title);$this->assertEmpty($p->fresh()->photos);Storage::disk('public')->assertMissing($path);
    }
    public function test_gallery_limit_and_image_validation_preserve_existing_photos(): void {
        Storage::fake('public');$p=$this->product();$p->update(['photos'=>['microsites/'.$p->id.'/photos/existing.webp']]);
        $this->actingAs($this->client);
        $data=['organization_id'=>$this->a->id,'slug'=>$p->slug,'title'=>$p->title,'kind'=>'product','is_active'=>1,'photos'=>[UploadedFile::fake()->image('extra.png'),UploadedFile::fake()->image('second.png')]];
        $this->put(route('admin.microsites.update',$p),$data)->assertSessionHasErrors('photos');$this->assertCount(1,$p->fresh()->photos);
        $data['photos']=[UploadedFile::fake()->create('bad.txt',1,'text/plain')];$this->put(route('admin.microsites.update',$p),$data)->assertSessionHasErrors('photos.0');
        $this->assertCount(1,$p->fresh()->photos);
    }
    public function test_database_rejects_cross_organization_resource_and_repeated_submission(): void {
        $p=$this->product();$fields=$this->fields($p);$this->post(route('microsites.contact',$p->slug),$fields)->assertRedirect();
        $row=['organization_id'=>$this->b->id,'microsite_id'=>$p->id,'name'=>'Manipulado','source'=>'product'];
        // Savepoints recover after each deliberate constraint violation on PostgreSQL.
        try {DB::transaction(fn () => DB::table('leads')->insert($row));$this->fail('Cross-organization origin accepted');}catch(\Illuminate\Database\QueryException $e){$this->assertStringStartsWith('23', (string) $e->getCode());}
        try {DB::transaction(fn () => DB::table('leads')->insert(array_replace($row,['organization_id'=>null])));$this->fail('Missing organization accepted');}catch(\Illuminate\Database\QueryException $e){$this->assertStringStartsWith('23', (string) $e->getCode());}
        $lead=Lead::where('microsite_id',$p->id)->sole();
        try{DB::transaction(fn () => DB::table('leads')->insert(['organization_id'=>$this->a->id,'name'=>'Duplicado','submission_key'=>$lead->submission_key]));$this->fail('Duplicate token accepted');}catch(\Illuminate\Database\QueryException $e){$this->assertStringStartsWith('23', (string) $e->getCode());}
    }
    public function test_notification_settings_and_delivery_recipient_are_revalidated(): void {
        $p=$this->product();$this->a->update(['email'=>'galeria@example.test']);Notification::fake();
        $this->post(route('microsites.contact',$p->slug),$this->fields($p))->assertRedirect();Notification::assertNothingSent();
        $lead=Lead::where('microsite_id',$p->id)->sole();$notice=new LeadCreatedForBusiness($lead->id,$this->a->id);
        $recipient=(new AnonymousNotifiable)->route('mail','galeria@example.test');$this->assertTrue($notice->shouldSend($recipient,SafeMailChannel::class));
        $this->a->update(['email'=>'nuevo@example.test']);$this->assertFalse($notice->shouldSend($recipient,SafeMailChannel::class));
        $this->assertFalse((new LeadCreatedForBusiness($lead->id,$this->b->id))->shouldSend($recipient,SafeMailChannel::class));
    }
    public function test_csrf_is_required_on_public_submission(): void {
        $p=$this->product();$fields=$this->fields($p);
        $middleware=new class($this->app,$this->app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {protected function runningUnitTests(){return false;}};
        $this->app->instance(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,$middleware);
        $this->post(route('microsites.contact',$p->slug),$fields)->assertStatus(419);
        $this->assertSame(0,Lead::where('microsite_id',$p->id)->count());
    }
    public function test_missing_notice_keeps_product_public_but_blocks_submission_and_warns_admin(): void {
        $p=$this->product(); $notice=$this->privacyNotice(); $notice->update(['status'=>'archived']);
        $this->get(route('microsites.public',$p->slug))->assertOk()->assertSee('Horizontes')->assertSee('no está disponible temporalmente')->assertDontSee('Enviar solicitud');
        $this->post(route('microsites.contact',$p->slug),['name'=>'Visitante','email'=>'test@example.test','submission_token'=>str_repeat('a',64)])->assertForbidden();
        $this->assertSame(0,Lead::where('microsite_id',$p->id)->count());
        $this->actingAs($this->client)->get(route('admin.microsites.show',$p))->assertOk()->assertSee('Configura tu aviso de privacidad para comenzar a recibir solicitudes de información desde tus fichas de producto.');
    }
    public function test_only_current_accessible_organization_notice_enables_contact(): void {
        $p=$this->product(); $notice=$this->privacyNotice(); $notice->update(['status'=>'archived']);
        foreach ([['organization_id'=>null,'scope_key'=>'global','effective_at'=>now()->subDay(),'content'=>'Global'],
            ['organization_id'=>$this->b->id,'scope_key'=>'organization:'.$this->b->id,'effective_at'=>now()->subDay(),'content'=>'Otro negocio'],
            ['organization_id'=>$this->a->id,'scope_key'=>'organization:'.$this->a->id,'effective_at'=>now()->addDay(),'content'=>'Futuro']] as $i=>$data) {
            \App\Models\LegalDocument::create($data+['type'=>'privacy_notice','version'=>$i+2,'title'=>'Aviso de prueba','status'=>'published','published_at'=>now(),'responsible_name'=>'Prueba','privacy_email'=>'privacy@example.test']);
            $this->get(route('microsites.public',$p->slug))->assertOk()->assertDontSee('Enviar solicitud');
        }
        // Incomplete legacy records must not be treated as an accessible notice.
        \App\Models\LegalDocument::create(['organization_id'=>$this->a->id,'scope_key'=>'organization:'.$this->a->id,'type'=>'privacy_notice','version'=>6,'title'=>'Incompleto','content'=>'','status'=>'published','effective_at'=>now()->subHour(),'published_at'=>now()]);
        $this->get(route('microsites.public',$p->slug))->assertOk()->assertDontSee('Enviar solicitud');
    }
    public function test_notice_evidence_is_server_owned_and_old_consent_is_unchanged(): void {
        $p=$this->product(); $notice=$this->privacyNotice();
        $historical=$this->ra['leads']; $historical->update(['metadata'=>['consented_at'=>'2026-01-01T00:00:00Z']]);
        $old=$historical->fresh()->getAttributes();
        $response=$this->get(route('microsites.public',$p->slug))->assertOk()->assertDontSee('name="consent"',false)->assertSee('Al enviar este formulario')->assertSee(route('legal.organization',[$this->a->slug,'privacy']),false);
        $this->get(route('legal.organization',[$this->a->slug,'privacy']))->assertOk()->assertSee('Aviso ficticio de pruebas');
        $fields=$this->fields($p); $this->post(route('microsites.contact',$p->slug),$fields+['consent'=>1,'privacy_notice'=>['document_id'=>999]])->assertRedirect();
        $metadata=Lead::where('microsite_id',$p->id)->sole()->metadata;
        $this->assertArrayNotHasKey('consented_at',$metadata);
        $this->assertSame($notice->id,$metadata['privacy_notice']['document_id']);
        $this->assertSame(1,$metadata['privacy_notice']['version']);
        $this->assertSame(hash('sha256',$notice->content),$metadata['privacy_notice']['content_sha256']);
        $this->assertSame('notice_with_submission',$metadata['privacy_notice']['method']);
        $this->assertSame('respond_to_inquiry',$metadata['privacy_notice']['purpose']);
        $this->assertSame($old,$historical->fresh()->getAttributes());
    }
    public function test_revoked_or_changed_notice_blocks_old_form_without_creating_lead(): void {
        $p=$this->product(); $fields=$this->fields($p); $notice=$this->privacyNotice(); $notice->update(['status'=>'archived']);
        $this->post(route('microsites.contact',$p->slug),$fields)->assertForbidden();
        \App\Models\LegalDocument::create(['organization_id'=>$this->a->id,'scope_key'=>'organization:'.$this->a->id,'type'=>'privacy_notice','version'=>2,'title'=>'Aviso nuevo','content'=>'Nueva versión ficticia','responsible_name'=>$this->a->name,'privacy_email'=>'privacy@example.test','status'=>'published','effective_at'=>now(),'published_at'=>now()]);
        $this->post(route('microsites.contact',$p->slug),$fields)->assertStatus(419);
        $this->assertSame(0,Lead::where('microsite_id',$p->id)->count());
        $this->post(route('microsites.contact',$p->slug),$this->fields($p))->assertRedirect();
        $this->assertSame(2,Lead::where('microsite_id',$p->id)->sole()->metadata['privacy_notice']['version']);
    }

}
