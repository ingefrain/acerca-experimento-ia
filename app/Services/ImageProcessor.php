<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ImageProcessor
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_PIXELS = 16000000;

    public const MAX_DIMENSION = 8000;

    public function store(UploadedFile $file, string $directory, string $field): array
    {
        $menuPage = (bool) preg_match('~\Amenu-pages/[1-9][0-9]*/[1-9][0-9]*\z~', $directory);
        if (! $menuPage && ! preg_match('~\A(?:microsites/[1-9][0-9]*/(?:logo|cover|photos)|menu-items/[1-9][0-9]*|loyalty/[1-9][0-9]*/logo)\z~', $directory)) {
            throw new RuntimeException('Directorio de imágenes no administrado.');
        }
        $reject = fn (string $message) => throw ValidationException::withMessages([$field => $message]);
        if (! $file->isValid() || $file->getSize() > self::MAX_BYTES) {
            $reject('La imagen no debe superar 10 MB.');
        }
        $info = @getimagesize($file->getPathname());
        $types = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
        if (! $info || ! isset($types[$info[2]]) || $file->getMimeType() !== $types[$info[2]]) {
            $reject('Selecciona una imagen JPEG, PNG o WebP válida.');
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || max($width, $height) > self::MAX_DIMENSION || $width * $height > self::MAX_PIXELS) {
            $reject('La imagen excede 8000 px por lado o 16 millones de píxeles.');
        }
        // Budget for decoding, EXIF rotation, destination and encoding before allocating pixels.
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        $exif = $info[2] === IMAGETYPE_JPEG ? @exif_read_data($file->getPathname()) : [];
        $orientation = (int) ($exif['Orientation'] ?? 1);
        $required = max($width * $height * ($orientation > 2 ? 8 : 4), $width * $height * 4 + min($width * $height, 4000000) * 4) + self::MAX_BYTES + 16 * 1024 * 1024;
        if ($limit > 0 && memory_get_usage(true) + $required > $limit) {
            $reject('La imagen requiere demasiada memoria. Reduce sus dimensiones e inténtalo de nuevo.');
        }
        $source = @imagecreatefromstring(file_get_contents($file->getPathname()));
        if (! $source) {
            $reject('No se pudo decodificar la imagen.');
        }
        $target = null;
        try {
            imagepalettetotruecolor($source);
            imagealphablending($source, false);
            imagesavealpha($source, true);
            if ($info[2] === IMAGETYPE_JPEG) {
                if (in_array($orientation, [2, 4, 5, 7], true)) {
                    imageflip($source, IMG_FLIP_HORIZONTAL);
                }
                $angle = match ($orientation) {
                    3, 4 => 180,
                    6, 7 => -90,
                    5, 8 => 90,
                    default => 0,
                };
                if ($angle !== 0) {
                    $rotated = imagerotate($source, $angle, 0);
                    if (! $rotated) {
                        throw new RuntimeException('No se pudo orientar la imagen.');
                    }
                    imagedestroy($source);
                    $source = $rotated;
                }
            }
            $width = imagesx($source);
            $height = imagesy($source);
            $productPhoto = str_ends_with($directory, '/photos');
            foreach ($menuPage ? [max($width, $height)] : ($productPhoto ? [1000, 800] : [2000]) as $maximum) {
                if ($target) imagedestroy($target);
                $scale = min(1, $maximum / max($width, $height));
                $outputWidth = max(1, (int) round($width * $scale));
                $outputHeight = max(1, (int) round($height * $scale));
                $target = imagecreatetruecolor($outputWidth, $outputHeight);
                imagealphablending($target, false);
                imagesavealpha($target, true);
                imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
                imagecopyresampled($target, $source, 0, 0, 0, 0, $outputWidth, $outputHeight, $width, $height);
                ob_start();
                try {
                    $encoded = imagewebp($target, null, $menuPage ? 92 : ($productPhoto && $maximum === 800 ? 82 : 85));
                    $bytes = ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                if (! $encoded || ! $bytes || @getimagesizefromstring($bytes) === false) {
                    throw new RuntimeException('No se pudo codificar la imagen WebP.');
                }
                if (! $productPhoto || strlen($bytes) <= 150 * 1024) break;
            }
            $path = $directory.'/'.Str::uuid().'.webp';
            try {
                if (! Storage::disk($menuPage ? 'local' : 'public')->put($path, $bytes)) {
                    throw new RuntimeException('No se pudo guardar la imagen optimizada.');
                }
            } catch (\Throwable $exception) {
                try {
                    if (! Storage::disk($menuPage ? 'local' : 'public')->delete($path)) {
                        Log::warning('No se pudo eliminar un WebP incompleto.', ['path' => $path]);
                    }
                } catch (\Throwable $cleanupException) {
                    Log::warning('No se pudo eliminar un WebP incompleto.', ['path' => $path]);
                }
                throw $exception;
            }

            return ['path' => $path, 'width' => $outputWidth, 'height' => $outputHeight, 'bytes' => strlen($bytes), 'mime' => 'image/webp'];
        } finally {
            imagedestroy($source);
            if ($target) {
                imagedestroy($target);
            }
        }
    }

    public function isManaged(?string $path, string $directory): bool
    {
        return $path !== null && (bool) preg_match('~\A'.preg_quote($directory, '~').'/[a-zA-Z0-9_-]+\.(?:jpe?g|png|webp)\z~i', $path);
    }
}
