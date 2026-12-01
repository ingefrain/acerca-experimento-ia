<?php

namespace App\Services;

use App\Models\SmartLink;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Logo\Logo;
use Endroid\QrCode\Writer\PngWriter;

class SmartLinkQrService
{
    public function url(SmartLink $link): string
    {
        return url('/t/'.$link->code).'?s=qr';
    }

    public function png(SmartLink|string $link, ?string $logoPath = null, bool $highCorrection = false, bool $forPrint = false): string
    {
        $logo = null;
        if ($logoPath) {
            [$width, $height] = getimagesize($logoPath);
            $scale = min(48 / $width, 48 / $height);
            $logo = new Logo($logoPath, resizeToWidth: max(1, (int) round($width * $scale)), resizeToHeight: max(1, (int) round($height * $scale)), punchoutBackground: true);
        }
        return (new PngWriter)->write(new QrCode(
            data: is_string($link) ? $link : $this->url($link),
            errorCorrectionLevel: $highCorrection || $logoPath ? ErrorCorrectionLevel::High : ErrorCorrectionLevel::Low,
            size: $forPrint ? 1200 : 360,
            margin: $forPrint ? 160 : ($highCorrection || $logoPath ? 32 : 12),
        ), $logo, options: $forPrint ? [PngWriter::WRITER_OPTION_NUMBER_OF_COLORS => null] : [])->getString();
    }
}
