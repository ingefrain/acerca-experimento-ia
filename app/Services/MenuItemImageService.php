<?php

namespace App\Services;

use App\Models\MenuItem;
use Illuminate\Http\Request;

class MenuItemImageService
{
    public function update(MenuItem $item, array $data, Request $request): void
    {
        app(ImageUploadService::class)->update($item, $data, $request, fn () => ['image' => ['image_path', "menu-items/{$item->id}"]]);
    }
}
