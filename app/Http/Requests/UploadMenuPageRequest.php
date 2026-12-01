<?php

namespace App\Http\Requests;

use App\Services\MenuUploadLimits;

class UploadMenuPageRequest extends FoundationRequest
{
    public function rules(): array
    {
        $maxKb = max(1, (int) floor(app(MenuUploadLimits::class)->imageBytes() / 1024));

        return [
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxKb],
            'upload_token' => ['required', 'uuid'],
        ];
    }
}
