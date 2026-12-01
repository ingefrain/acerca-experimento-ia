<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuMediaVersion;
use App\Models\Organization;
use App\Models\User;
use App\Http\Middleware\SetOrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class MenuMediaTest extends TestCase
{
    use RefreshDatabase;

    private Menu $menu;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $organization = Organization::create(['name' => 'Café Luna', 'slug' => 'cafe-luna']);
        $this->menu = Menu::create(['organization_id' => $organization->id, 'slug' => 'cafe-luna-menu', 'name' => 'Café Luna']);
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    public function test_image_pages_upload_individually_are_idempotent_ordered_and_published_atomically(): void
    {
        $category = $this->menu->categories()->create(['name' => 'Bebidas']);
        $category->items()->create(['name' => 'Café americano', 'price' => 45]);
        $version = $this->startDraft('images');
        $one = UploadedFile::fake()->image('vertical.jpg', 420, 900);
        $two = UploadedFile::fake()->image('horizontal.png', 900, 420);
        $firstToken = (string) \Illuminate\Support\Str::uuid();
        $secondToken = (string) \Illuminate\Support\Str::uuid();

        $firstResponse = $this->post(route('admin.menus.media.pages.store', [$this->menu, $version]), ['image' => $one, 'upload_token' => $firstToken])
            ->assertCreated()->assertJsonPath('version_id', $version->id);
        $firstId = $firstResponse->json('id');
        $this->post(route('admin.menus.media.pages.store', [$this->menu, $version]), ['image' => $one, 'upload_token' => $firstToken])->assertOk()->assertJsonPath('id', $firstId);
        $secondResponse = $this->post(route('admin.menus.media.pages.store', [$this->menu, $version]), ['image' => $two, 'upload_token' => $secondToken])->assertCreated();

        $first = $version->pages()->findOrFail($firstId);
        $second = $version->pages()->findOrFail($secondResponse->json('id'));
        Storage::disk('local')->assertExists($first->image_path);
        Storage::disk('public')->assertMissing($first->image_path);
        $this->assertSame(420, $first->width);
        $this->assertSame(900, $first->height);
        $this->assertSame(2, $version->pages()->count());
        $thumbnailResponse = $this->get(route('admin.menus.media.preview-image', [$this->menu, $version, $first]));
        $thumbnailResponse->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'no-store, private');
        $thumbnailBytes = file_get_contents($thumbnailResponse->baseResponse->getFile()->getPathname());
        $this->assertStringStartsWith('RIFF', $thumbnailBytes);
        $this->assertSame('WEBP', substr($thumbnailBytes, 8, 4));

        $this->putJson(route('admin.menus.media.pages.order', [$this->menu, $version]), ['ids' => [$second->id, $first->id]])->assertOk();
        $this->assertSame([$second->id, $first->id], $version->pages()->pluck('id')->all());
        $this->get(route('menus.public', $this->menu->slug))->assertOk()->assertSee('Café americano')->assertDontSee('menu-media-pages');

        $this->post(route('admin.menus.media.publish', [$this->menu, $version]))->assertOk();
        $this->assertSame('images', $this->menu->fresh()->display_mode);
        $this->get(route('menus.public', $this->menu->slug))->assertOk()->assertSee(route('menus.media.image', [$this->menu->slug, $second->id]));
        $this->get(route('menus.media.image', [$this->menu->slug, $first->id]))->assertOk()->assertHeader('Content-Type', 'image/webp');
        auth()->logout();
        $this->get(route('menus.media.image', [$this->menu->slug, $second->id]))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(route('admin.menus.media.preview-image', [$this->menu, $version, $first]))->assertRedirect();
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->assertDatabaseHas('menu_items', ['name' => 'Café americano']);
        $this->post(route('admin.menus.media.products.publish', $this->menu))->assertOk();
        $this->get(route('menus.public', $this->menu->slug))->assertOk()->assertSee('Café americano');
    }

    public function test_organization_context_sets_cache_policy_on_html_json_binary_partial_error_and_redirect_responses(): void
    {
        Storage::disk('local')->put('middleware-probe.bin', 'a real binary payload');
        $binaryPath = Storage::disk('local')->path('middleware-probe.bin');
        $user = auth()->user();
        $middleware = app(SetOrganizationContext::class);

        $responses = [
            'html' => response('<main>ok</main>', 200, ['Content-Type' => 'text/html']),
            'json' => response()->json(['ok' => true]),
            'binary' => new BinaryFileResponse($binaryPath, 200, ['Content-Type' => 'image/webp']),
            'partial' => new BinaryFileResponse($binaryPath, 206, ['Content-Type' => 'application/pdf', 'Content-Range' => 'bytes 0-3/21']),
            'error' => response('error', 422),
            'redirect' => redirect('/login'),
        ];

        foreach ($responses as $kind => $expectedResponse) {
            $request = Request::create('/middleware-probe');
            $request->setUserResolver(fn () => $user);
            $actual = $middleware->handle($request, fn () => $expectedResponse);

            $this->assertSame($expectedResponse, $actual, $kind);
            $this->assertSame('no-store, private', $actual->headers->get('Cache-Control'), $kind);
            if ($kind === 'partial') $this->assertSame(206, $actual->getStatusCode());
        }
    }

    public function test_draft_replacement_and_removal_keep_published_pages_until_a_new_publish(): void
    {
        $version = $this->startDraft('images');
        $upload = UploadedFile::fake()->image('menu.png', 600, 1000);
        $id = $this->post(route('admin.menus.media.pages.store', [$this->menu, $version]), ['image' => $upload, 'upload_token' => (string) \Illuminate\Support\Str::uuid()])->assertCreated()->json('id');
        $this->post(route('admin.menus.media.publish', [$this->menu, $version]))->assertOk();
        $publishedPage = $this->menu->fresh()->publishedMediaVersion->pages()->findOrFail($id);
        $publishedPath = $publishedPage->image_path;

        $draft = $this->startDraft('images');
        $draftPage = $draft->pages()->firstOrFail();
        $replacement = UploadedFile::fake()->image('replacement.jpg', 700, 1200);
        $replaceToken = (string) \Illuminate\Support\Str::uuid();
        $replaceRoute = route('admin.menus.media.pages.replace', [$this->menu, $draft, $draftPage]);
        $this->post($replaceRoute, ['_method' => 'PUT', 'image' => $replacement, 'upload_token' => $replaceToken])->assertOk();
        $newPath = $draftPage->fresh()->image_path;
        $this->post($replaceRoute, ['_method' => 'PUT', 'image' => $replacement, 'upload_token' => $replaceToken])->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame($newPath, $draftPage->fresh()->image_path);
        $this->assertSame($publishedPath, $this->menu->fresh()->publishedMediaVersion->pages()->first()->image_path);
        Storage::disk('local')->assertExists($publishedPath);
        $this->get(route('admin.menus.show', $this->menu))->assertOk()
            ->assertSee('Borrador sin publicar.')
            ->assertSee('data-pending-changes="1"', false)
            ->assertSee('data-pdf-launch-enabled="0"', false)
            ->assertSee('data-pdf-launch-url-template="'.route('admin.menus.media.pdf.launch', [$this->menu, 'JOB']).'"', false);

        $this->deleteJson(route('admin.menus.media.pages.destroy', [$this->menu, $draft, $draftPage]))->assertOk();
        $this->assertSame(1, $this->menu->fresh()->publishedMediaVersion->pages()->count());
        Storage::disk('local')->assertExists($publishedPath);
        $this->post(route('admin.menus.media.publish', [$this->menu, $draft]))->assertUnprocessable();
        $this->assertSame($publishedPath, $this->menu->fresh()->publishedMediaVersion->pages()->first()->image_path);
    }

    public function test_immediate_image_upload_replacement_reorder_and_delete_update_the_public_menu(): void
    {
        $version = $this->startDraft('images');
        $first = $this->post(route('admin.menus.media.pages.store', [$this->menu, $version]), [
            'image' => UploadedFile::fake()->image('first.jpg', 420, 900),
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'policy' => 'immediate',
        ])->assertCreated()->assertJsonPath('published', true)->json('id');
        $version->refresh();
        $this->assertSame($version->id, $this->menu->fresh()->published_media_version_id);
        $this->assertSame('images', $this->menu->fresh()->display_mode);

        $second = $this->post(route('admin.menus.media.pages.store', [$this->menu, $version]), [
            'image' => UploadedFile::fake()->image('second.png', 900, 420),
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'policy' => 'immediate',
        ])->assertCreated()->assertJsonPath('published', true)->json('id');
        $this->get(route('menus.public', $this->menu->slug))->assertOk()
            ->assertSee(route('menus.media.image', [$this->menu->slug, $first]))
            ->assertSee(route('menus.media.image', [$this->menu->slug, $second]));

        $page = $version->pages()->findOrFail($first);
        $oldPath = $page->image_path;
        $this->post(route('admin.menus.media.pages.replace', [$this->menu, $version, $page]), [
            '_method' => 'PUT', 'image' => UploadedFile::fake()->image('replacement.jpg', 700, 1200),
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'policy' => 'immediate',
        ])->assertOk()->assertJsonPath('published', true);
        $this->assertNotSame($oldPath, $page->fresh()->image_path);

        $this->putJson(route('admin.menus.media.pages.order', [$this->menu, $version]), ['ids' => [$second, $first], 'policy' => 'immediate'])
            ->assertOk()->assertJsonPath('published', true);
        $this->assertSame([$second, $first], $version->pages()->orderBy('sort_order')->pluck('id')->all());

        $this->deleteJson(route('admin.menus.media.pages.destroy', [$this->menu, $version, $second]), ['policy' => 'immediate'])
            ->assertOk()->assertJsonPath('published', true);
        $remaining = $version->pages()->firstOrFail();
        $this->get(route('menus.public', $this->menu->slug))->assertOk()->assertSee(route('menus.media.image', [$this->menu->slug, $remaining->id]));
        $this->deleteJson(route('admin.menus.media.pages.destroy', [$this->menu, $version, $remaining]), ['policy' => 'immediate'])
            ->assertOk()->assertJsonPath('published', true)->assertJsonPath('pending_changes', false);
        $this->assertSame(0, $version->pages()->count());
        $publicUrl = route('menus.public', $this->menu->slug);
        $this->get($publicUrl)->assertOk()->assertSee('<h1>Menú sin contenido</h1>', false)
            ->assertSee('Este menú aún no tiene contenido disponible');
        $this->get(route('admin.menus.show', $this->menu))->assertOk()->assertSee('0 páginas')->assertSee('Aún no hay páginas de imagen.');

        $newPage = $this->post(route('admin.menus.media.pages.store', [$this->menu, $version]), [
            'image' => UploadedFile::fake()->image('replacement-after-empty.jpg', 700, 1200),
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'policy' => 'immediate',
        ])->assertCreated()->assertJsonPath('published', true);
        $this->assertSame($version->id, $this->menu->fresh()->published_media_version_id);
        $this->assertSame(1, $version->fresh()->pages()->count());
        $this->get($publicUrl)->assertOk()->assertSee(route('menus.media.image', [$this->menu->slug, $newPage->json('id')]))->assertDontSee('Este menú no tiene contenido disponible');
    }

    public function test_pending_draft_survives_editor_reload_and_publishes_only_after_manual_publish(): void
    {
        $version = $this->startDraft('images');
        $this->post(route('admin.menus.media.pages.store', [$this->menu, $version]), [
            'image' => UploadedFile::fake()->image('draft.jpg', 600, 1000),
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'policy' => 'draft',
        ])->assertCreated()->assertJsonPath('published', false)->assertJsonPath('pending_changes', true);

        $this->assertSame('products', $this->menu->fresh()->display_mode);
        $this->assertNull($this->menu->fresh()->published_media_version_id);
        $this->get(route('admin.menus.show', $this->menu))->assertOk()
            ->assertSee('Borrador sin publicar.')
            ->assertSee('data-pending-changes="1"', false)
            ->assertSee('Publicar menú');

        $this->post(route('admin.menus.media.publish', [$this->menu, $version]))
            ->assertOk()->assertJsonPath('published', true)->assertJsonPath('mode', 'images');
        $this->assertSame($version->id, $this->menu->fresh()->published_media_version_id);
        $this->get(route('menus.public', $this->menu->slug))->assertOk()
            ->assertSee(route('menus.media.image', [$this->menu->slug, $version->pages()->firstOrFail()->id]));
    }

    public function test_immediate_pdf_publishes_only_after_validation_and_failed_upload_preserves_existing_publication(): void
    {
        $images = $this->startDraft('images');
        $this->post(route('admin.menus.media.pages.store', [$this->menu, $images]), [
            'image' => UploadedFile::fake()->image('menu.jpg', 600, 1000),
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'policy' => 'immediate',
        ])->assertCreated();
        $publishedId = $this->menu->fresh()->published_media_version_id;

        $pdf = $this->startDraft('pdf');
        $invalid = UploadedFile::fake()->createWithContent('bad.pdf', 'not really a PDF');
        $this->post(route('admin.menus.media.pdf.store', [$this->menu, $pdf]), [
            'pdf' => $invalid, 'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'policy' => 'immediate',
        ])->assertSessionHasErrors('pdf');
        $this->assertSame($publishedId, $this->menu->fresh()->published_media_version_id);
        $this->assertSame('images', $this->menu->fresh()->display_mode);
        $this->assertNull($pdf->fresh()->pdf_path);

        $this->post(route('admin.menus.media.pdf.store', [$this->menu, $pdf]), [
            'pdf' => UploadedFile::fake()->createWithContent('menu.pdf', $this->makePdf(2)),
            'upload_token' => (string) \Illuminate\Support\Str::uuid(), 'policy' => 'immediate',
        ])->assertStatus(202)->assertJsonPath('job.state', 'queued');
        app(\App\Services\MenuPdfJobs::class)->runOne();
        $pdf = \App\Models\MenuMediaVersion::findOrFail(\App\Models\MenuPdfJob::latest('created_at')->firstOrFail()->version_id);
        $this->assertSame('pdf', $this->menu->fresh()->display_mode);
        $this->assertSame($pdf->id, $this->menu->fresh()->published_media_version_id);
        auth()->logout();
        $this->get(route('menus.media.pdf', $this->menu->slug))->assertNotFound();
        $this->get(route('menus.public', $this->menu->slug))->assertOk()->assertSee('menu-media-pages');
    }

    public function test_pdf_upload_is_validated_private_and_served_inline_with_range_requests(): void
    {
        // Legacy published PDFs retain their inline/range behavior; new uploads become WebP.
        $version=$this->startDraft('pdf');$path='menu-pdfs/legacy-test.pdf';
        Storage::disk('local')->put($path,$this->makePdf(2));
        $version->update(['pdf_path'=>$path,'pdf_pages'=>2,'conversion_state'=>null]);
        Storage::disk('public')->assertMissing($path);
        $this->get(route('menus.media.pdf',$this->menu->slug))->assertNotFound();
        $this->post(route('admin.menus.media.publish',[$this->menu,$version]))->assertOk();
        auth()->logout();
        $this->get(route('menus.media.pdf',$this->menu->slug))->assertOk()->assertHeader('Content-Type','application/pdf')->assertHeader('Content-Disposition','inline; filename="menu.pdf"');
        $this->call('GET',route('menus.media.pdf',$this->menu->slug),[],[],[],['HTTP_RANGE'=>'bytes=0-7'])->assertStatus(206)->assertHeader('Content-Range');
    }

    public function test_invalid_encrypted_and_excessive_pdf_documents_are_rejected(): void
    {
        $version = $this->startDraft('pdf');
        $invalid = UploadedFile::fake()->createWithContent('bad.pdf', 'Not a PDF');
        $this->post(route('admin.menus.media.pdf.store', [$this->menu, $version]), ['pdf' => $invalid, 'upload_token' => (string) \Illuminate\Support\Str::uuid()])->assertSessionHasErrors('pdf');

        foreach ([$this->makePdf(1,true),$this->makePdf(21)] as $content) {
            $response=$this->postJson(route('admin.menus.media.pdf.store',[$this->menu,$version]),[
                'pdf'=>UploadedFile::fake()->createWithContent('invalid.pdf',$content),'upload_token'=>(string)\Illuminate\Support\Str::uuid()])->assertStatus(202);
            app(\App\Services\MenuPdfJobs::class)->runOne();
            $job=\App\Models\MenuPdfJob::findOrFail($response->json('job.id'));
            $this->assertSame('failed',$job->state);
            $job->update(['expires_at'=>now()->subSecond()]);app(\App\Services\MenuPdfJobs::class)->maintain();
        }
        $this->assertNull($version->fresh()->pdf_path);
    }

    public function test_new_menus_start_with_immediate_image_mode_and_products_remain_available(): void
    {
        $this->get(route('admin.menus.create'))->assertOk()
            ->assertSee('Menú visual', false)->assertSee('data-initial-dropzone', false)
            ->assertSee('application/pdf', false)->assertDontSee('data-initial-mode', false);
        $this->post(route('admin.menus.store'), [
            'organization_id' => $this->menu->organization_id, 'slug' => 'nuevo-menu', 'name' => 'Nuevo', 'currency' => 'MXN', 'is_active' => '1',
        ])->assertRedirect();
        $newMenu = Menu::where('slug', 'nuevo-menu')->firstOrFail();
        $this->assertSame(1, $newMenu->mediaVersions()->count());
        $this->assertSame('images', $newMenu->fresh()->display_mode);
        $this->assertSame('draft', $newMenu->mediaVersions()->firstOrFail()->status);
        $this->get(route('admin.menus.show', $newMenu))->assertOk()
            ->assertSee('data-menu-media-editor', false)->assertSee('Arrastra imágenes o un PDF')
            ->assertDontSee('data-media-mode-select', false)->assertDontSee('data-policy-option', false)
            ->assertDontSee('data-products-workspace', false)->assertSee('JPG, PNG, WebP y PDF')
            ->assertDontSee('data-initial-mode', false);
        $this->get(route('admin.menus.edit', $newMenu))->assertOk()
            ->assertSee('name="display_mode"', false)->assertSee('Aplicar inmediatamente')
            ->assertDontSee('data-menu-media-editor', false)->assertDontSee('Arrastra imágenes aquí');
        $this->post(route('admin.menus.media.products.publish', $newMenu))->assertOk();
        $this->assertSame('products', $newMenu->fresh()->display_mode);

        $this->post(route('admin.menus.store'), [
            'organization_id' => $this->menu->organization_id, 'slug' => 'nuevo-menu-pdf', 'name' => 'Nuevo PDF', 'display_mode' => 'pdf',
        ])->assertRedirect();
        $pdfMenu = Menu::where('slug', 'nuevo-menu-pdf')->firstOrFail();
        $this->assertSame('pdf', $pdfMenu->display_mode);
        $this->assertSame('pdf', $pdfMenu->mediaVersions()->firstOrFail()->mode);
        $this->assertSame('draft', $pdfMenu->mediaVersions()->firstOrFail()->status);

        $this->postJson(route('admin.menus.store'), [
            'organization_id' => $this->menu->organization_id, 'slug' => 'nuevo-menu-productos-invalido', 'name' => 'Nuevo Productos', 'display_mode' => 'products',
        ])->assertUnprocessable()->assertJsonValidationErrors('display_mode');
        $this->assertDatabaseMissing('menus', ['slug' => 'nuevo-menu-productos-invalido']);
    }

    private function startDraft(string $mode): MenuMediaVersion
    {
        $id = (int) $this->post(route('admin.menus.media.drafts.store', $this->menu), ['mode' => $mode])->assertOk()->json('id');

        return MenuMediaVersion::findOrFail($id);
    }

    private function makePdf(int $pages, bool $encrypted = false): string
    {
        $objects = [];
        $kids = [];
        for ($page = 0; $page < $pages; $page++) {
            $pageObject = 3 + $page * 2;
            $contentObject = $pageObject + 1;
            $kids[] = $pageObject.' 0 R';
            $objects[$pageObject] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << >> /Contents {$contentObject} 0 R >>";
            $objects[$contentObject] = "<< /Length 4 >>\nstream\nq Q\nendstream";
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pages.' >>';
        ksort($objects);
        $out = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($out);
            $out .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $size = max(array_keys($objects)) + 1;
        $xref = strlen($out);
        $out .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($id = 1; $id < $size; $id++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }
        $trailer = "<< /Size {$size} /Root 1 0 R".($encrypted ? ' /Encrypt 99 0 R' : '')." >>";
        $out .= "trailer\n{$trailer}\nstartxref\n{$xref}\n%%EOF\n";

        return $out;
    }
}
