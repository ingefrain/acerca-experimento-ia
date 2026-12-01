<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Str;

class OrganizationSlugService
{
    public function generate(string $name): string
    {
        $base = Str::slug($name) ?: 'negocio';
        $base = Str::limit($base, 255, '');
        $slug = $base;
        $suffix = 2;

        while (Organization::withoutGlobalScopes()->where('slug', $slug)->exists()) {
            $ending = '-'.$suffix++;
            $slug = Str::limit($base, 255 - strlen($ending), '').$ending;
        }

        return $slug;
    }
}
