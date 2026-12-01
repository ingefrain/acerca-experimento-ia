<?php

namespace App\Http\Requests;

use App\Services\MenuUploadLimits;

class UploadMenuPdfRequest extends FoundationRequest
{
    public function rules(): array
    {
        $maxKb = max(1, (int) floor(app(MenuUploadLimits::class)->pdfBytes() / 1024));

        return [
            'pdf' => ['required', 'file', 'max:'.$maxKb],
            'upload_token' => ['required', 'uuid'],
        ];
    }
}
