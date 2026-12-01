<?php
namespace Tests\Feature;

use App\Models\{Menu, MenuMediaVersion, MenuPdfJob, Organization, User};
use App\Services\{MenuPdfConverter, MenuPdfJobs};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MenuPdfConversionTest extends TestCase
{
    use RefreshDatabase;
    private Menu $menu;
    private ?MenuPdfJob $job = null;
    protected function setUp(): void
    {
        parent::setUp(); Storage::fake('local');
        $org=Organization::create(['name'=>'PDF conversion','slug'=>'pdf-conversion']);
        $this->menu=Menu::create(['organization_id'=>$org->id,'slug'=>'pdf-conversion','name'=>'PDF conversion']);
        $this->actingAs(User::factory()->superAdmin()->create());
    }
    private function draft(): MenuMediaVersion
    {
        return $this->menu->mediaVersions()->create(['mode'=>'pdf','status'=>'draft']);
    }
    private function upload(MenuMediaVersion &$version, ?string $token=null, int $pages=2, bool $run=true, ?UploadedFile $file=null)
    {
        $response=$this->postJson(route('admin.menus.media.pdf.store',[$this->menu,$version]),[
            'pdf'=>$file ?: UploadedFile::fake()->createWithContent('Carta ágil.pdf',$this->makePdf($pages)),
            'upload_token'=>$token ?: (string)Str::uuid(),'policy'=>'immediate']);
        if ($response->status()===202) {
            $this->job=MenuPdfJob::findOrFail($response->json('job.id'));
            if ($run && $this->job->state !== 'completed') app(MenuPdfJobs::class)->runOne();
            if ($run) $this->assertSame('completed',$this->job->fresh()->state);
            $version=MenuMediaVersion::findOrFail($this->job->version_id);
        }
        return $response;
    }
    public function test_converted_pdf_publishes_complete_images_and_thumbnail_without_pdf_viewer(): void
    {
        $v=$this->draft();$this->upload($v)->assertStatus(202);
        $this->assertTrue($v->hasPdfDerivatives());$this->assertSame([1,2],$v->pages->pluck('sort_order')->all());
        $this->assertSame('Carta ágil.pdf',$v->pdf_name);$this->assertNull($v->pdf_path);
        $this->get(route('menus.public',$this->menu->slug))->assertOk()->assertSee('menu-media-pages')->assertDontSee('data-menu-pdf')->assertSee('loading="lazy"',false);
        foreach($v->pages as $page) $this->get(route('menus.media.image',[$this->menu->slug,$page]))->assertOk()->assertHeader('Content-Type','image/webp');
        $this->get(route('admin.menus.media.thumbnail',[$this->menu,$v]))->assertOk();
        $this->get(route('admin.menus.index'))->assertOk()->assertSee(route('admin.menus.media.preview-image',[$this->menu,$v,$v->pages->first()]));
        $this->get(route('admin.menus.show',$this->menu))->assertOk()
            ->assertSee('Último PDF convertido: Carta ágil.pdf · 2 páginas incorporadas')
            ->assertDontSee('Páginas listas')
            ->assertDontSee('data-pdf-thumbnail', false);
        $this->assertFalse(collect(Storage::disk('local')->allFiles())->contains(fn($f)=>str_ends_with($f,'.png')||str_ends_with($f,'.pdf')));
    }
    public function test_replacement_creates_new_version_and_old_request_retry_does_not_convert_again(): void
    {
        $v=$this->draft();$this->upload($v)->assertStatus(202);$old=$v;$paths=$old->pages->pluck('image_path')->all();
        $token=(string)Str::uuid();$this->upload($v,$token,3)->assertStatus(202);
        $this->assertNotSame($old->id,$v->id);$this->assertSame('archived',$old->fresh()->status);
        foreach($paths as $path) Storage::disk('local')->assertExists($path);
        $files=Storage::disk('local')->allFiles();$retry=$old;
        $this->upload($retry,$token,3)->assertStatus(202);
        $this->assertSame($v->id,$retry->id);$this->assertSame($files,Storage::disk('local')->allFiles());
        $this->get(route('menus.media.image',[$this->menu->slug,$old->pages->first()]))->assertNotFound();
    }
    public function test_failure_after_derivative_creation_keeps_previous_publication_and_cleans_only_attempt(): void
    {
        $v=$this->draft();$this->upload($v);$old=$v;$paths=$old->pages->pluck('image_path')->all();
        $this->app->instance(MenuPdfConverter::class,new class extends MenuPdfConverter {
            public function convertStored(string $directory,string $hash,callable $progress): array {
                Storage::disk('local')->put($directory.'/partial.webp','partial');throw new \RuntimeException('simulated');
            }
        });
        $this->upload($v,null,2,false)->assertStatus(202);app(MenuPdfJobs::class)->runOne();
        $this->assertSame('failed',$this->job->fresh()->state);$this->assertSame($old->id,$this->menu->fresh()->published_media_version_id);
        Storage::disk('local')->assertExists($this->job->directory.'/original.pdf');
        $this->job->update(['expires_at'=>now()->subSecond()]);app(MenuPdfJobs::class)->maintain();
        Storage::disk('local')->assertMissing($this->job->directory.'/partial.webp');
        foreach($paths as $path) Storage::disk('local')->assertExists($path);
    }
    public function test_busy_conversion_and_host_slot_fail_closed(): void
    {
        $v=$this->draft();$this->upload($v,null,1,false);
        $this->postJson(route('admin.menus.media.pdf.store',[$this->menu,$v]),[
            'pdf'=>UploadedFile::fake()->createWithContent('other.pdf',$this->makePdf(1)),'upload_token'=>(string)Str::uuid()])->assertConflict();
        config(['menu_pdf.host_lock'=>'/unavailable/no-parent/slot']);app(MenuPdfJobs::class)->runOne();
        $this->assertSame('failed',$this->job->fresh()->state);$this->assertNull($this->menu->fresh()->published_media_version_id);
    }
    public function test_draft_pages_and_thumbnail_cannot_be_read_through_another_menu(): void
    {
        $v=$this->draft();$this->upload($v);$other=Menu::create(['organization_id'=>$this->menu->organization_id,'name'=>'Other','slug'=>'other']);
        $this->get(route('admin.menus.media.thumbnail',[$other,$v]))->assertNotFound();
        $this->get(route('admin.menus.media.preview-image',[$other,$v,$v->pages->first()]))->assertNotFound();
        $this->get(route('menus.media.image',[$other->slug,$v->pages->first()]))->assertNotFound();
        $this->get(route('menus.media.pdf',$other->slug))->assertNotFound();
    }
    public function test_incomplete_derivatives_cannot_publish_and_legacy_pdf_keeps_fallback(): void
    {
        $v=$this->draft();$v->update(['pdf_path'=>'legacy.pdf','pdf_pages'=>2,'conversion_state'=>'ready','pdf_thumbnail_path'=>'thumb.webp']);
        $this->postJson(route('admin.menus.media.publish',[$this->menu,$v]))->assertUnprocessable();
        $v->update(['conversion_state'=>null]);$this->postJson(route('admin.menus.media.publish',[$this->menu,$v]))->assertOk();
        $this->get(route('menus.public',$this->menu->slug))->assertOk()->assertSee('data-menu-pdf');
    }
    public function test_expired_attempt_recovers_only_its_unreferenced_directory(): void
    {
        $v=$this->draft();$this->upload($v,null,1,false);$job=$this->job;
        Storage::disk('local')->put('menu-pdfs/keep.pdf','previous');
        $job->update(['state'=>'failed','expires_at'=>now()->subSecond()]);app(MenuPdfJobs::class)->maintain();
        $this->assertSame('expired',$job->fresh()->state);Storage::disk('local')->assertMissing($job->directory.'/original.pdf');
        Storage::disk('local')->assertExists('menu-pdfs/keep.pdf');
    }
    public function test_missing_persisted_page_prevents_manual_publication(): void
    {
        $v=$this->draft();$this->upload($v);
        $id=$this->postJson(route('admin.menus.media.drafts.store',$this->menu),['mode'=>'pdf'])->assertOk()->json('id');
        $draft=MenuMediaVersion::findOrFail($id);Storage::disk('local')->delete($draft->pages->first()->image_path);
        $this->postJson(route('admin.menus.media.publish',[$this->menu,$draft]))->assertUnprocessable();
        $this->assertSame($v->id,$this->menu->fresh()->published_media_version_id);
    }
    public function test_other_organization_user_cannot_upload_or_read_thumbnail(): void
    {
        $v=$this->draft();$this->upload($v);
        $org=Organization::create(['name'=>'Other','slug'=>'other']);$user=User::factory()->create();$user->organizations()->attach($org,['role'=>'owner','is_active'=>true]);
        $this->actingAs($user)->withSession(['organization_id'=>$org->id]);
        $this->get(route('admin.menus.media.thumbnail',[$this->menu,$v]))->assertNotFound();
        $this->getJson(route('admin.menus.media.pdf.job',$this->menu))->assertNotFound();$this->upload($v)->assertNotFound();
    }
    public function test_converter_timeout_keeps_publication_and_removes_operation_files(): void
    {
        $v=$this->draft();$this->upload($v);$old=$v->id;
        $this->upload($v,null,2,false);config(['menu_pdf.timeout'=>0.01]);app(MenuPdfJobs::class)->runOne();
        $this->assertSame('failed',$this->job->fresh()->state);$this->assertSame($old,$this->menu->fresh()->published_media_version_id);
        $this->job->update(['expires_at'=>now()->subSecond()]);app(MenuPdfJobs::class)->maintain();
        Storage::disk('local')->assertMissing($this->job->directory.'/original.pdf');
    }
    public function test_delete_pdf_draft_keeps_shared_published_images_and_thumbnail(): void
    {
        $v=$this->draft();$this->upload($v);
        $id=$this->postJson(route('admin.menus.media.drafts.store',$this->menu),['mode'=>'pdf'])->assertOk()->json('id');
        $this->deleteJson(route('admin.menus.media.pdf.destroy',[$this->menu,$id]),['policy'=>'draft'])->assertOk();
        Storage::disk('local')->assertExists($v->pdf_thumbnail_path);foreach($v->pages as $page)Storage::disk('local')->assertExists($page->image_path);
        $this->get(route('menus.public',$this->menu->slug))->assertOk()->assertSee('menu-media-pages');
    }
    public function test_landscape_pdf_keeps_proportions_without_portrait_crop(): void
    {
        $v=$this->draft();$this->upload($v,null,1,true,UploadedFile::fake()->createWithContent('landscape.pdf',$this->makePdf(1,false,'[0 0 792 612]')));
        $page=$v->pages->first();$this->assertSame(1650,$page->width);$this->assertSame(1275,$page->height);
    }
    public function test_pdf_author_cropbox_is_respected_and_excessive_geometry_is_rejected(): void
    {
        $v=$this->draft();$this->upload($v,null,1,true,UploadedFile::fake()->createWithContent('crop.pdf',$this->makePdf(1,false,'[0 0 612 792] /CropBox [0 0 300 400]')));
        $this->assertSame(625,$v->pages->first()->width);$this->assertSame(834,$v->pages->first()->height);$old=$v->id;
        $this->upload($v,null,1,false,UploadedFile::fake()->createWithContent('large.pdf',$this->makePdf(1,false,'[0 0 10000 10000]')));
        app(MenuPdfJobs::class)->runOne();$this->assertSame('failed',$this->job->fresh()->state);$this->assertSame($old,$this->menu->fresh()->published_media_version_id);
    }
    public function test_provided_documents_convert_completely_and_export_optional_visual_evidence(): void
    {
        $source=getenv('MENU_PDF_TEST_DOCUMENTS');if(!$source)$this->markTestSkipped('Provide four authorized PDFs.');$results=[];
        foreach(['pdf_0123.pdf'=>1,'pdf_0399.pdf'=>4,'pdf_2030.pdf'=>3,'pdf_3719.pdf'=>20] as $name=>$count){
            $file=$source.DIRECTORY_SEPARATOR.$name;$hash=hash_file('sha256',$file);$v=$this->draft();$start=microtime(true);
            $this->upload($v,null,$count,false,new UploadedFile($file,$name,'application/pdf',null,true))->assertStatus(202);
            $http=microtime(true)-$start;app(MenuPdfJobs::class)->runOne();$v->refresh();
            $this->assertSame('completed',$this->job->fresh()->state);$this->assertSame($hash,hash_file('sha256',$file));
            $this->assertTrue($v->hasPdfDerivatives());$this->assertSame($count,$v->pdf_pages);$this->assertLessThan(5,$http);
            $response=$this->get(route('menus.public',$this->menu->slug))->assertOk()->assertDontSee('data-menu-pdf');
            $result=['document'=>$name,'sha256'=>$hash,'http_seconds'=>$http,'total_seconds'=>microtime(true)-$start,'manifest'=>$v->conversion_manifest];
            if($target=getenv('MENU_PDF_REPORT_DIR')){
                $dir=$target.'/'.pathinfo($name,PATHINFO_FILENAME);if(!is_dir($dir))mkdir($dir,0700,true);
                $html=$response->getContent();foreach($v->pages as $i=>$page){$out=sprintf('page-%02d.webp',$i+1);copy(Storage::disk('local')->path($page->image_path),$dir.'/'.$out);$html=str_replace(route('menus.media.image',[$this->menu->slug,$page]),$out,$html);}
                copy(Storage::disk('local')->path($v->pdf_thumbnail_path),$dir.'/thumbnail.webp');file_put_contents($dir.'/public.html',$html);
            }
            $results[]=$result;
        }
        if($target=getenv('MENU_PDF_REPORT_DIR'))file_put_contents($target.'/four-documents.json',json_encode($results,JSON_PRETTY_PRINT));
    }
    private function makePdf(int $pages, bool $encrypted = false, string $box = '[0 0 612 792]'): string
    {
        $objects = [];
        $kids = [];
        for ($page = 0; $page < $pages; $page++) {
            $pageObject = 3 + $page * 2;
            $contentObject = $pageObject + 1;
            $kids[] = $pageObject.' 0 R';
            $objects[$pageObject] = "<< /Type /Page /Parent 2 0 R /MediaBox {$box} /Resources << >> /Contents {$contentObject} 0 R >>";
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
