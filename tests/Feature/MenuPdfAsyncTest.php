<?php
namespace Tests\Feature;

use App\Models\{Menu, MenuPdfJob, MenuMediaVersion, Organization, User};
use App\Services\{MenuPdfJobs, MenuPdfConverter};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class MenuPdfAsyncTest extends TestCase
{
    use RefreshDatabase;
    private Menu $menu;
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $org=Organization::create(['name'=>'Async PDF','slug'=>'async-pdf']);
        $this->menu=Menu::create(['organization_id'=>$org->id,'name'=>'Async','slug'=>'async']);
        $this->actingAs(User::factory()->superAdmin()->create());
    }
    private function enqueue(int $pages=2, string $policy='immediate'): MenuPdfJob
    {
        return $this->enqueueFor($this->menu, $pages, $policy);
    }
    private function enqueueFor(Menu $menu, int $pages=2, string $policy='immediate'): MenuPdfJob
    {
        $version=$menu->mediaVersions()->create(['mode'=>'pdf','status'=>'draft']);
        $response=$this->postJson(route('admin.menus.media.pdf.store',[$menu,$version]),[
            'pdf'=>UploadedFile::fake()->createWithContent('menu.pdf',$this->makePdf($pages)),
            'upload_token'=>(string)Str::uuid(),'policy'=>$policy]);
        $response->assertStatus(202)->assertJsonPath('job.state','queued')->assertJsonPath('job.completed_pages',0);
        return MenuPdfJob::findOrFail($response->json('job.id'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_targeted_worker_processes_only_requested_job(): void
    {
        $first = $this->enqueue(1);
        $first->update(['expires_at'=>now()->subSecond()]);
        $otherOrganization = Organization::create(['name'=>'Other PDF','slug'=>'other-pdf']);
        $otherMenu = Menu::create(['organization_id'=>$otherOrganization->id,'name'=>'Other','slug'=>'other']);
        $second = $this->enqueueFor($otherMenu, 1);

        $this->artisan('menus:process-pdf', ['--job'=>$second->id])->assertSuccessful();

        $this->assertSame('queued', $first->fresh()->state);
        $this->assertSame('completed', $second->fresh()->state);
    }

    public function test_local_launch_route_is_unavailable_outside_local_runtime(): void
    {
        $job = $this->enqueue(1);
        $this->postJson(route('admin.menus.media.pdf.launch', [$this->menu, $job->id]))
            ->assertNotFound();
        $this->assertSame('queued', $job->fresh()->state);
        $this->assertSame(0, $job->fresh()->attempts);
    }

    public function test_local_launch_route_requires_an_authenticated_admin(): void
    {
        $job = $this->enqueue(1);
        auth()->logout();
        $this->postJson(route('admin.menus.media.pdf.launch', [$this->menu, $job->id]))
            ->assertUnauthorized();
        $this->assertSame('queued', $job->fresh()->state);
    }

    public function test_local_launch_guard_rejects_production_demo_remote_hosts_and_other_databases(): void
    {
        $before = config()->all();
        try {
        $worker = app(\App\Services\LocalMenuPdfWorker::class);
        $request = Request::create('http://localhost/admin/menus/7', 'POST');
        $this->assertFalse($worker->isAvailable($request));

        config(['app.env' => 'production']);
        $this->assertFalse($worker->isAvailable($request));
        config(['app.env' => 'local', 'acerca.site_mode' => 'demo']);
        $this->assertFalse($worker->isAvailable($request));
        config(['acerca.site_mode' => 'production', 'database.default' => 'pgsql', 'database.connections.pgsql.database' => 'acerca_other']);
        $this->assertFalse($worker->isAvailable($request));
        config(['database.connections.pgsql.database' => 'acerca_dev']);
        $this->assertFalse($worker->isAvailable(Request::create('https://efra.biz/admin/menus/7', 'POST')));
        } finally { config()->set($before); }
    }

    public function test_pdf_worker_command_rejects_non_uuid_job_identifiers(): void
    {
        $this->artisan('menus:process-pdf', ['--job'=>'not-a-job-id'])->assertExitCode(2);
        $this->assertSame(0, MenuPdfJob::count());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_http_returns_before_conversion_and_background_command_publishes_verified_webp(): void
    {
        $start=microtime(true);$job=$this->enqueue();
        $this->assertLessThan(5,microtime(true)-$start);
        $this->assertNull($this->menu->fresh()->published_media_version_id);
        Storage::disk('local')->assertExists($job->directory.'/original.pdf');
        $this->artisan('menus:process-pdf')->assertSuccessful();
        $job->refresh();$this->assertSame('completed',$job->state);
        $this->assertSame(2,$job->completed_pages);
        $this->assertSame(100,$job->payload()['percent']);
        Storage::disk('local')->assertMissing($job->directory.'/original.pdf');
        $version=MenuMediaVersion::findOrFail($job->version_id);
        $this->assertTrue($version->hasPdfDerivatives());
        $this->assertNull($version->pdf_path);
        $this->get(route('menus.public',$this->menu->slug))->assertOk()->assertSee('menu-media-pages')->assertDontSee('data-menu-pdf');
        $this->get(route('admin.menus.media.pdf.job',$this->menu))->assertOk()->assertJsonPath('job.state','completed');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_visual_version_combines_images_with_pdf_pages_and_keeps_pages_editable(): void
    {
        $source = $this->menu->mediaVersions()->create(['mode' => 'images', 'status' => 'draft']);
        $this->post(route('admin.menus.media.pages.store', [$this->menu, $source]), [
            'image' => UploadedFile::fake()->image('cover.jpg', 420, 900),
            'upload_token' => (string) Str::uuid(),
            'policy' => 'immediate',
        ])->assertCreated();
        $originalPage = $source->pages()->firstOrFail();

        $queued = $this->postJson(route('admin.menus.media.pdf.store', [$this->menu, $source]), [
            'pdf' => UploadedFile::fake()->createWithContent('menu.pdf', $this->makePdf(2)),
            'upload_token' => (string) Str::uuid(),
            'policy' => 'immediate',
        ])->assertStatus(202);
        $job = MenuPdfJob::findOrFail($queued->json('job.id'));
        $this->assertSame(1, MenuMediaVersion::findOrFail($job->version_id)->pages()->count());
        $this->artisan('menus:process-pdf')->assertSuccessful();

        $target = MenuMediaVersion::findOrFail($job->version_id);
        $pages = $target->pages()->orderBy('sort_order')->get();
        $this->assertSame('published', $target->status);
        $this->assertSame(3, $pages->count());
        $this->assertSame($originalPage->image_path, $pages[0]->image_path);
        $this->assertTrue($target->hasPdfDerivatives());

        // Pages from the PDF and manually added images share the normal page APIs.
        $added = $this->post(route('admin.menus.media.pages.store', [$this->menu, $target]), [
            'image' => UploadedFile::fake()->image('extra.png', 900, 420),
            'upload_token' => (string) Str::uuid(),
            'policy' => 'immediate',
        ])->assertCreated()->json('id');
        $ids = $target->pages()->orderByDesc('sort_order')->pluck('id')->all();
        $this->putJson(route('admin.menus.media.pages.order', [$this->menu, $target]), ['ids' => $ids, 'policy' => 'immediate'])->assertOk();
        $this->assertSame($ids, $target->fresh()->pages()->orderBy('sort_order')->pluck('id')->all());

        $pdfPage = $target->fresh()->pages()->where('image_path', 'like', '%/page-01.webp')->firstOrFail();
        $this->post(route('admin.menus.media.pages.replace', [$this->menu, $target, $pdfPage]), [
            '_method' => 'PUT', 'image' => UploadedFile::fake()->image('replacement.webp', 500, 700),
            'upload_token' => (string) Str::uuid(),
            'policy' => 'immediate',
        ])->assertOk()->assertJsonPath('published', true);
        $this->deleteJson(route('admin.menus.media.pages.destroy', [$this->menu, $target, $added]), ['policy' => 'immediate'])->assertOk();
        $this->assertSame(3, $target->fresh()->pages()->count());
        $this->assertTrue($target->fresh()->hasPdfDerivatives());
        $this->get(route('menus.public', $this->menu->slug))->assertOk()->assertSee('menu-media-pages')->assertDontSee('data-menu-pdf');
    }

    public function test_old_queued_job_reports_stalled_consumer_and_logs_once(): void
    {
        $job = $this->enqueue(2);
        $old = now()->subMinutes(3);
        $job->update(['created_at' => $old, 'available_at' => $old]);
        Cache::shouldReceive('add')->once()->withArgs(fn ($key, $value, $expiry) =>
            $key === 'menu-pdf-consumer-stalled:'.$job->id && $value === true
        )->andReturnTrue();
        Log::shouldReceive('warning')->once()->with('Menu PDF job is waiting for a consumer', \Mockery::on(fn ($context) =>
            $context['job_id'] === $job->id && $context['menu_id'] === $this->menu->id && $context['attempts'] === 0
        ));

        $this->getJson(route('admin.menus.media.pdf.job', $this->menu))
            ->assertOk()->assertJsonPath('job.state', 'queued')->assertJsonPath('job.total_pages', 0)
            ->assertJsonPath('job.completed_pages', 0)->assertJsonPath('job.consumer_stalled', true);
    }
    public function test_pending_job_blocks_another_upload_and_mode_change(): void
    {
        $job=$this->enqueue();
        $this->postJson(route('admin.menus.media.pdf.store',[$this->menu,$job->version_id]),[
            'pdf'=>UploadedFile::fake()->createWithContent('menu.pdf',$this->makePdf(1)),
            'upload_token'=>(string)Str::uuid()])->assertConflict();
        $this->postJson(route('admin.menus.media.drafts.store',$this->menu),['mode'=>'images'])->assertConflict();
        $this->postJson(route('admin.menus.media.products.publish',$this->menu))->assertConflict();
    }
    public function test_queue_and_storage_limits_reject_without_leaking_files(): void
    {
        config(['menu_pdf.max_pending'=>0]);
        $version=$this->menu->mediaVersions()->create(['mode'=>'pdf','status'=>'draft']);
        $payload=['pdf'=>UploadedFile::fake()->createWithContent('menu.pdf',$this->makePdf(1)),'upload_token'=>(string)Str::uuid()];
        $this->postJson(route('admin.menus.media.pdf.store',[$this->menu,$version]),$payload)->assertStatus(429);
        config(['menu_pdf.max_pending'=>4,'menu_pdf.temporary_bytes'=>1]);
        $this->postJson(route('admin.menus.media.pdf.store',[$this->menu,$version]),$payload)->assertStatus(429);
        $this->assertSame(0,MenuPdfJob::count());
    }
    public function test_invalid_document_fails_privately_and_retry_is_bounded(): void
    {
        $job=$this->enqueue(21);app(MenuPdfJobs::class)->runOne();
        $this->assertSame('failed',$job->fresh()->state);
        Storage::disk('local')->assertExists($job->directory.'/original.pdf');
        $this->assertNull($this->menu->fresh()->published_media_version_id);
        $this->postJson(route('admin.menus.media.pdf.retry',[$this->menu,$job]))->assertStatus(202);
        $job->refresh()->update(['available_at'=>now()->subSecond(),'attempts'=>2]);
        app(MenuPdfJobs::class)->runOne();
        $this->postJson(route('admin.menus.media.pdf.retry',[$this->menu,$job]))->assertConflict();
    }
    public function test_draft_is_complete_and_publishable_after_temporary_pdf_is_removed(): void
    {
        $job=$this->enqueue(1,'draft');app(MenuPdfJobs::class)->runOne();
        $this->assertSame('completed',$job->fresh()->state);
        $this->assertNull($this->menu->fresh()->published_media_version_id);
        Storage::disk('local')->assertMissing($job->directory.'/original.pdf');
        $this->postJson(route('admin.menus.media.publish',[$this->menu,$job->version_id]))->assertOk();
    }
    public function test_cleanup_expires_only_its_job_and_preserves_historical_pdf(): void
    {
        $job=$this->enqueue();$job->update(['state'=>'failed','expires_at'=>now()->subSecond()]);
        Storage::disk('local')->put('menu-pdfs/historical.pdf','historical');
        app(MenuPdfJobs::class)->maintain();
        Storage::disk('local')->assertMissing($job->directory.'/original.pdf');
        Storage::disk('local')->assertExists('menu-pdfs/historical.pdf');
        $this->assertSame('expired',$job->fresh()->state);
    }
    public function test_job_cannot_publish_over_newer_version(): void
    {
        $job=$this->enqueue(1);$this->menu->mediaVersions()->create(['mode'=>'images','status'=>'draft']);
        app(MenuPdfJobs::class)->runOne();
        $this->assertSame('failed',$job->fresh()->state);
        $this->assertNull($this->menu->fresh()->published_media_version_id);
        $this->assertSame(0,MenuMediaVersion::find($job->version_id)->pages()->count());
    }
    public function test_stale_processing_job_is_recovered_with_backoff(): void
    {
        $job=$this->enqueue(1);$job->update(['state'=>'processing','attempts'=>1,'heartbeat_at'=>now()->subMinutes(10)]);
        app(MenuPdfJobs::class)->maintain();$job->refresh();
        $this->assertSame('retry_wait',$job->state);$this->assertTrue($job->available_at->isFuture());
    }
    public function test_other_menu_cannot_retry_or_discover_job(): void
    {
        $job=$this->enqueue(21);app(MenuPdfJobs::class)->runOne();
        $other=Menu::create(['organization_id'=>$this->menu->organization_id,'name'=>'Other','slug'=>'other']);
        $this->postJson(route('admin.menus.media.pdf.retry',[$other,$job]))->assertNotFound();
        $this->getJson(route('admin.menus.media.pdf.job',$other))->assertOk()->assertJsonPath('job',null);
    }

    public function test_interruption_after_verified_page_resumes_without_rerendering_it(): void
    {
        $job=$this->enqueue(3);
        $this->app->instance(MenuPdfConverter::class,new class extends MenuPdfConverter {
            public function convertStored(string $directory,string $hash,callable $progress): array {
                return parent::convertStored($directory,$hash,function($event) use($progress) {
                    $progress($event);
                    if(($event['completed']??0)===1) throw new \RuntimeException('interruption');
                });
            }
        });
        app(MenuPdfJobs::class)->runOne();$job->refresh();
        $this->assertSame('failed',$job->state);$this->assertSame(1,$job->completed_pages);
        $before=json_decode(Storage::disk('local')->get($job->directory.'/progress.json'),true)['pages'][0];
        $this->app->forgetInstance(MenuPdfConverter::class);
        $this->postJson(route('admin.menus.media.pdf.retry',[$this->menu,$job]))->assertStatus(202);
        $job->refresh()->update(['available_at'=>now()->subSecond()]);
        app(MenuPdfJobs::class)->runOne();
        $this->assertSame('completed',$job->fresh()->state);
        $this->assertSame($before,MenuMediaVersion::find($job->version_id)->conversion_manifest['pages'][0]);
    }

    public function test_failed_publication_rolls_back_all_page_records_and_can_retry(): void
    {
        $job=$this->enqueue(1);
        $this->app->instance(\App\Services\MenuMediaService::class,new class extends \App\Services\MenuMediaService {
            public function publish(Menu $menu,MenuMediaVersion $version,bool $fromConversion=false): void {
                throw new \RuntimeException('publication failed');
            }
        });
        app(MenuPdfJobs::class)->runOne();
        $this->assertSame('failed',$job->fresh()->state);
        $this->assertSame(0,MenuMediaVersion::find($job->version_id)->pages()->count());
        $this->assertNull($this->menu->fresh()->published_media_version_id);
        Storage::disk('local')->assertExists($job->directory.'/original.pdf');
        $this->app->forgetInstance(\App\Services\MenuMediaService::class);
        $this->postJson(route('admin.menus.media.pdf.retry',[$this->menu,$job]))->assertStatus(202);
        $job->refresh()->update(['available_at'=>now()->subSecond()]);app(MenuPdfJobs::class)->runOne();
        $this->assertSame('completed',$job->fresh()->state);
    }

    public function test_organization_quota_is_separate_and_billing_queues_are_untouched(): void
    {
        config(['menu_pdf.max_per_organization'=>1]);$this->enqueue(1);
        $second=Menu::create(['organization_id'=>$this->menu->organization_id,'name'=>'Second','slug'=>'second']);
        $version=$second->mediaVersions()->create(['mode'=>'pdf','status'=>'draft']);
        $this->postJson(route('admin.menus.media.pdf.store',[$second,$version]),[
            'pdf'=>UploadedFile::fake()->createWithContent('menu.pdf',$this->makePdf(1)),
            'upload_token'=>(string)Str::uuid()])->assertStatus(429);
        $other=Organization::create(['name'=>'Other','slug'=>'another']);
        $this->menu=Menu::create(['organization_id'=>$other->id,'name'=>'Other','slug'=>'other-org']);
        $this->enqueue(1);
        $this->assertSame(2,MenuPdfJob::count());
        $this->assertSame(0,\Illuminate\Support\Facades\DB::table('jobs')->count());
    }

    public function test_orphan_cleanup_respects_age_references_and_non_job_directories(): void
    {
        $disk=Storage::disk('local');
        $old='menu-pdf-jobs/'.Str::uuid();$recent='menu-pdf-jobs/'.Str::uuid();$referenced='menu-pdf-jobs/'.Str::uuid();
        foreach([$old,$recent,$referenced,'menu-pdf-jobs/historical'] as $dir)$disk->put($dir.'/thumbnail.webp','test');
        touch($disk->path($old),now()->subDays(2)->timestamp);touch($disk->path($referenced),now()->subDays(2)->timestamp);
        $this->menu->mediaVersions()->create(['mode'=>'pdf','status'=>'archived','pdf_thumbnail_path'=>$referenced.'/thumbnail.webp']);
        app(MenuPdfJobs::class)->maintain();
        $disk->assertMissing($old.'/thumbnail.webp');
        foreach([$recent,$referenced,'menu-pdf-jobs/historical'] as $dir)$disk->assertExists($dir.'/thumbnail.webp');
    }

    public function test_insufficient_disk_and_unconfigured_host_lock_reject_admission(): void
    {
        $version=$this->menu->mediaVersions()->create(['mode'=>'pdf','status'=>'draft']);
        $payload=['pdf'=>UploadedFile::fake()->createWithContent('menu.pdf',$this->makePdf(1)),'upload_token'=>(string)Str::uuid()];
        config(['menu_pdf.minimum_free_bytes'=>PHP_INT_MAX]);
        $this->postJson(route('admin.menus.media.pdf.store',[$this->menu,$version]),$payload)->assertStatus(507);
        config(['menu_pdf.host_lock'=>'']);
        $this->postJson(route('admin.menus.media.pdf.store',[$this->menu,$version]),$payload)->assertStatus(503);
        $this->assertSame(0,MenuPdfJob::count());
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
