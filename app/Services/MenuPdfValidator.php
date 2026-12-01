<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

class MenuPdfValidator
{
    public function __construct(private MenuUploadLimits $limits) {}

    public function inspect(UploadedFile $file): array
    {
        $reject = fn (string $message) => throw ValidationException::withMessages(['pdf' => $message]);
        $size = (int) $file->getSize();
        if (! $file->isValid() || $size < 8 || $size > $this->limits->pdfBytes()) {
            $reject('El PDF excede el límite efectivo de carga o está incompleto.');
        }

        $handle = fopen($file->getPathname(), 'rb');
        $header = $handle ? fread($handle, 1024) : false;
        if (is_resource($handle)) {
            fclose($handle);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        if (! is_string($header) || ! preg_match('/\A.{0,1024}%PDF-[12]\.\d/s', $header) || ! in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
            $reject('El archivo no contiene un PDF válido.');
        }
        $handle = fopen($file->getPathname(), 'rb');
        if (! is_resource($handle) || fseek($handle, -min($size, 4096), SEEK_END) !== 0) {
            if (is_resource($handle)) fclose($handle);
            $reject('El archivo PDF está incompleto.');
        }
        $tail = fread($handle, min($size, 4096));
        fclose($handle);
        if (! is_string($tail) || ! str_contains($tail, '%%EOF')) {
            $reject('El archivo PDF está incompleto o dañado.');
        }

        $config = new Config();
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(24 * 1024 * 1024);

        try {
            $document = (new Parser([], $config))->parseFile($file->getPathname());
            $pages = $document->getPages();
            $count = count($pages);
            if ($count < 1 || $count > MenuUploadLimits::MAX_PDF_PAGES) {
                $reject('El PDF debe contener entre 1 y '.MenuUploadLimits::MAX_PDF_PAGES.' páginas.');
            }
            foreach ($pages as $page) {
                $mediaBox = $page->getHeader()->get('MediaBox');
                $box = $mediaBox instanceof \Smalot\PdfParser\Element\ElementArray ? $mediaBox->getDetails() : null;
                if (is_array($box) && count($box) >= 4) {
                    $width = abs((float) $box[2] - (float) $box[0]);
                    $height = abs((float) $box[3] - (float) $box[1]);
                    if ($width <= 0 || $height <= 0 || $width > 3000 || $height > 3000 || $width * $height > 4_000_000) {
                        $reject('El PDF contiene una página con dimensiones excesivas.');
                    }
                }
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $reject('No se pudo leer el PDF. Puede estar dañado, cifrado o contener estructuras no admitidas.');
        }

        return [
            'pages' => $count,
            'size' => $size,
            'sha256' => hash_file('sha256', $file->getPathname()),
        ];
    }
}
