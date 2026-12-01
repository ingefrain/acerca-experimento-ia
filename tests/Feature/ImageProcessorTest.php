<?php

namespace Tests\Feature;

use App\Models\Microsite;
use App\Models\Organization;
use App\Services\ImageProcessor;
use App\Services\MicrositeImageService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImageProcessorTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $format, int $width = 80, int $height = 40, int $orientation = 1): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 0, 0, (int) ($width / 2) - 1, (int) ($height / 2) - 1, imagecolorallocate($image, 255, 0, 0));
        ob_start();
        match ($format) {
            'jpg' => imagejpeg($image, null, 95),
            'png' => imagepng($image),
            'webp' => imagewebp($image, null, 95),
        };
        $bytes = ob_get_clean();
        imagedestroy($image);
        if ($format === 'jpg' && $orientation !== 1) {
            $exif = "Exif\0\0II".pack('vVv', 42, 8, 1).pack('vvVvvV', 0x112, 3, 1, $orientation, 0, 0);
            $bytes = substr($bytes, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($bytes, 2);
        }

        return UploadedFile::fake()->createWithContent('synthetic.'.$format, $bytes);
    }

    public function test_product_photo_resolution_orientation_and_high_detail_fallback(): void
    {
        Storage::fake('public');
        $processor=app(ImageProcessor::class);
        $small=$processor->store($this->fixture('jpg',2000,1200,6),'microsites/1/photos','photos.0');
        $this->assertSame([600,1000],[$small['width'],$small['height']]);
        $image=imagecreatetruecolor(1100,1100); mt_srand(17);
        for($y=0;$y<1100;$y++)for($x=0;$x<1100;$x++)imagesetpixel($image,$x,$y,mt_rand(0,0xffffff));
        ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
        $detail=$processor->store(UploadedFile::fake()->createWithContent('detail.png',$bytes),'microsites/1/photos','photos.0');
        $this->assertSame([800,800],[$detail['width'],$detail['height']]);
        $this->assertSame(IMAGETYPE_WEBP,getimagesize(Storage::disk('public')->path($detail['path']))[2]);
        $this->assertCount(2,Storage::disk('public')->allFiles());
        fwrite(STDOUT,"\nPhoto samples: ".json_encode([$small,$detail])."\n");
    }

    public static function formats(): array
    {
        return [['jpg'], ['png'], ['webp']];
    }

    #[DataProvider('formats')]
    public function test_formats_are_decoded_and_saved_only_as_webp_without_upscaling(string $format): void
    {
        Storage::fake('public');
        $result = app(ImageProcessor::class)->store($this->fixture($format), 'microsites/1/logo', 'logo');
        $this->assertMatchesRegularExpression('~^microsites/1/logo/[0-9a-f-]+\.webp$~', $result['path']);
        $info = getimagesize(Storage::disk('public')->path($result['path']));
        $this->assertSame([80, 40, IMAGETYPE_WEBP], array_slice($info, 0, 3));
        $this->assertCount(1, Storage::disk('public')->allFiles());
        $this->assertSame('image/webp', $result['mime']);
    }

    #[DataProvider('formats')]
    public function test_large_images_keep_aspect_ratio(string $format): void
    {
        Storage::fake('public');
        $result = app(ImageProcessor::class)->store($this->fixture($format, 4000, 3000), 'microsites/1/cover', 'cover');
        $this->assertSame(2000, $result['width']);
        $this->assertSame(1500, $result['height']);
    }

    public static function orientations(): array
    {
        // Position of the original red top-left quadrant after each EXIF transform.
        return [[2, 80, 40, 60, 10], [3, 80, 40, 60, 30], [4, 80, 40, 20, 30],
            [5, 40, 80, 10, 20], [6, 40, 80, 30, 20], [7, 40, 80, 30, 60], [8, 40, 80, 10, 60]];
    }

    #[DataProvider('orientations')]
    public function test_exif_orientation(int $orientation, int $width, int $height, int $x, int $y): void
    {
        Storage::fake('public');
        $result = app(ImageProcessor::class)->store($this->fixture('jpg', 80, 40, $orientation), 'menu-items/1', 'image');
        $this->assertSame([$width, $height], [$result['width'], $result['height']]);
        $output = imagecreatefromwebp(Storage::disk('public')->path($result['path']));
        $pixel = imagecolorsforindex($output, imagecolorat($output, $x, $y));
        imagedestroy($output);
        $this->assertGreaterThan(200, $pixel['red']);
        $this->assertLessThan(30, $pixel['green']);
    }

    public function test_transparency_survives_conversion(): void
    {
        Storage::fake('public');
        $result = app(ImageProcessor::class)->store($this->fixture('png'), 'microsites/1/logo', 'logo');
        $output = imagecreatefromwebp(Storage::disk('public')->path($result['path']));
        $this->assertSame(127, imagecolorsforindex($output, imagecolorat($output, 70, 30))['alpha']);
        imagedestroy($output);
    }

    public static function invalidInputs(): array
    {
        return [['fake'], ['bytes'], ['dimension'], ['pixels'], ['corrupt']];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_inputs_leave_no_files(string $kind): void
    {
        Storage::fake('public');
        $base = $this->fixture('png');
        $file = match ($kind) {
            'fake' => UploadedFile::fake()->create('fake.jpg', 1, 'image/jpeg'),
            'bytes' => $this->fixture('png')->size(10241),
            'dimension' => $this->fixture('png', 8001, 1),
            'pixels' => $this->fixture('png', 4100, 4000),
            'corrupt' => UploadedFile::fake()->createWithContent('broken.png', substr(file_get_contents($base->getPathname()), 0, 40)),
        };
        try {
            app(ImageProcessor::class)->store($file, 'microsites/1/logo', 'logo');
            $this->fail('Expected validation failure');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('logo', $exception->errors());
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_database_failure_compensates_new_files_and_preserves_old_asset(): void
    {
        Storage::fake('public');
        $organization = Organization::create(['name' => 'Synthetic', 'slug' => 'synthetic']);
        $microsite = Microsite::create(['organization_id' => $organization->id, 'title' => 'Synthetic', 'slug' => 'synthetic']);
        $old = "microsites/{$microsite->id}/logo/original.png";
        Storage::disk('public')->put($old, 'old');
        $microsite->update(['logo_path' => $old]);
        Event::listen('eloquent.updating: '.Microsite::class, fn () => throw new \RuntimeException('Simulated DB failure'));
        try {
            app(MicrositeImageService::class)->update($microsite, [], new Request([], [], [], [], ['logo' => $this->fixture('png')]));
            $this->fail('Expected save failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated DB failure', $exception->getMessage());
        } finally {
            Event::forget('eloquent.updating: '.Microsite::class);
        }
        $this->assertSame($old, $microsite->fresh()->logo_path);
        $this->assertSame([$old], Storage::disk('public')->allFiles());
    }

    public function test_managed_path_checks_reject_other_owners_and_traversal(): void
    {
        $processor = app(ImageProcessor::class);
        foreach (['microsites/2/logo/old.png', 'microsites/1/logo/../cover/old.png', 'microsites/1/logo/nested/old.png', '/tmp/old.png'] as $path) {
            $this->assertFalse($processor->isManaged($path, 'microsites/1/logo'));
        }
        $this->assertTrue($processor->isManaged('microsites/1/logo/old.png', 'microsites/1/logo'));
    }

    public function test_second_upload_failure_rolls_back_both_paths_and_cleans_first_upload(): void
    {
        Storage::fake('public');
        $organization = Organization::create(['name' => 'Synthetic', 'slug' => 'synthetic']);
        $microsite = Microsite::create(['organization_id' => $organization->id, 'title' => 'Synthetic', 'slug' => 'synthetic']);
        $old = "microsites/{$microsite->id}/logo/original.png";
        Storage::disk('public')->put($old, 'old');
        $microsite->update(['logo_path' => $old]);
        try {
            app(MicrositeImageService::class)->update($microsite, [], new Request([], [], [], [], [
                'logo' => $this->fixture('png'), 'cover' => UploadedFile::fake()->create('false.jpg', 1, 'image/jpeg'),
            ]));
            $this->fail('Expected invalid cover');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cover', $exception->errors());
        }
        $this->assertSame($old, $microsite->fresh()->logo_path);
        $this->assertNull($microsite->fresh()->cover_path);
        $this->assertSame([$old], Storage::disk('public')->allFiles());
    }

    public function test_storage_failure_cleans_partial_output(): void
    {
        $disk = \Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturn(false);
        $disk->shouldReceive('delete')->once()->with(\Mockery::pattern('~^microsites/1/logo/[a-f0-9-]+\.webp$~'))->andReturn(true);
        Storage::shouldReceive('disk')->with('public')->andReturn($disk);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No se pudo guardar la imagen optimizada.');
        app(ImageProcessor::class)->store($this->fixture('png'), 'microsites/1/logo', 'logo');
    }

    public function test_extension_is_not_trusted_over_real_content(): void
    {
        Storage::fake('public');
        $png = $this->fixture('png');
        $file = new UploadedFile($png->getPathname(), 'misleading.jpg', 'image/jpeg', null, true);
        $result = app(ImageProcessor::class)->store($file, 'menu-items/1', 'image');
        $this->assertSame('image/webp', getimagesize(Storage::disk('public')->path($result['path']))['mime']);
    }
}
