<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class MenuPdfConverter
{
    public function validateUpload(UploadedFile $file): void
    {
        $size = (int) $file->getSize();
        $reject = fn () => throw ValidationException::withMessages(['pdf'=>'El archivo no es un PDF válido o supera el límite permitido.']);
        if (! $file->isValid() || $size < 8 || $size > app(MenuUploadLimits::class)->pdfBytes()) $reject();
        $handle = fopen($file->getPathname(), 'rb');
        try {
            $header = fread($handle, 1024);
            fseek($handle, -min($size, 4096), SEEK_END);
            $tail = fread($handle, min($size, 4096));
        } finally { fclose($handle); }
        if (! preg_match('/\A%PDF-[12]\.\d/', $header) || ! str_contains($tail, '%%EOF')
            || ! in_array((new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname()), ['application/pdf','application/x-pdf'], true)) $reject();
    }

    // Used by isolated converter tests. HTTP uploads only enqueue work.
    public function convert(UploadedFile $file, string $directory): array
    {
        $this->validateUpload($file);
        $path = $file->storeAs($directory, 'original.pdf', 'local');
        return $this->convertStored($directory, hash_file('sha256', $file->getPathname()), fn ($event) => null);
    }

    public function convertStored(string $directory, string $hash, callable $progress): array
    {
        $disk = Storage::disk('local');
        $path = $directory.'/original.pdf';
        if (! $disk->exists($path) || ! hash_equals($hash, hash_file('sha256', $disk->path($path)))) throw new \RuntimeException('source_integrity');
        $config = config('menu_pdf');
        $process = new Process([
            $config['python'], base_path('scripts/menu-pdf-convert.py'), $disk->path($path), $disk->path($directory),
            $config['pdfinfo'], $config['pdftoppm'], $config['php'], (string)$config['dpi'], (string)$config['quality'],
            (string)$config['thumbnail_width'], (string)$config['memory_mb'], (string)$config['cpu_seconds'],
            (string)$config['max_pixels'], (string)$config['max_output_bytes'],
        ], base_path(), ['PYTHONDONTWRITEBYTECODE'=>'1', 'MENU_PDF_HOST_LOCK'=>$config['host_lock']]);
        $process->setTimeout($config['timeout']);
        $buffer = '';
        $acceptProgress = true;
        try {
        $process->run(function ($type, $data) use (&$buffer, &$acceptProgress, $progress, $directory) {
            if (! $acceptProgress) return;
            if ($type !== Process::OUT) return; // Never log document/tool diagnostics.
            $buffer .= $data;
            if (strlen($buffer) > 65536) throw new \RuntimeException('invalid_progress');
            while (($end = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $end); $buffer = substr($buffer, $end+1);
                $event = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
                if (isset($event['page'])) $this->verifyPage($directory, $event['page'], (int)$event['completed']);
                $progress($event);
            }
        });
        } catch (\Throwable $exception) {
            $acceptProgress = false;
            throw $exception;
        } finally {
            // A progress callback/DB failure must not leave the child tree holding the host slot.
            if ($process->isRunning()) $process->stop(1);
        }
        if ($process->getExitCode() === 75) throw new \RuntimeException('host_busy');
        if (! $process->isSuccessful()) throw new \RuntimeException('conversion_failed');
        $manifest = json_decode($disk->get($directory.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        if ($manifest['pdf_sha256'] !== $hash || count($manifest['pages']) < 1 || count($manifest['pages']) > 20) throw new \RuntimeException('manifest_invalid');
        foreach ($manifest['pages'] as $index=>$page) $this->verifyPage($directory, $page, $index+1);
        $thumb = $disk->path($directory.'/thumbnail.webp');
        $info = @getimagesize($thumb);
        if (! $info || $info[2] !== IMAGETYPE_WEBP || $info[0] < 1 || $info[0] > $config['thumbnail_width'] || ! hash_equals($manifest['thumbnail_sha256'], hash_file('sha256', $thumb))) throw new \RuntimeException('thumbnail_invalid');
        $manifest['thumbnail_width'] = $info[0]; $manifest['thumbnail_height'] = $info[1];
        return ['path'=>$path, 'size'=>$disk->size($path), 'sha256'=>$hash, 'pages'=>count($manifest['pages']),
            'thumbnail'=>$directory.'/thumbnail.webp', 'manifest'=>$manifest];
    }

    public function verifyPage(string $directory, array $page, int $number): void
    {
        $name = sprintf('page-%02d.webp', $number);
        $full = Storage::disk('local')->path($directory.'/'.$name);
        $image = @getimagesize($full);
        if ($number < 1 || $number > 20 || $page['file'] !== $name || ! $image || $image[2] !== IMAGETYPE_WEBP
            || $image[0] !== $page['width'] || $image[1] !== $page['height'] || $image[0]*$image[1] > config('menu_pdf.max_pixels')
            || filesize($full) !== $page['bytes'] || ! hash_equals($page['sha256'], hash_file('sha256', $full))) throw new \RuntimeException('page_invalid');
    }
}
