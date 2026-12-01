<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\SmartLink;
use Illuminate\Database\Seeder;

class SmartLinkDemoSeeder extends Seeder
{
    public function run(): void
    {
        $organization = Organization::updateOrCreate(
            ['slug' => 'cafe-acerca'],
            ['name' => 'Café Acerca', 'is_active' => true],
        );

        $branch = Branch::updateOrCreate(
            ['organization_id' => $organization->id, 'slug' => 'centro'],
            ['name' => 'Centro', 'is_active' => true],
        );

        SmartLink::updateOrCreate(
            ['code' => 'A0001'],
            [
                'organization_id' => $organization->id,
                'branch_id' => $branch->id,
                'name' => 'Demo reseñas',
                'destination_type' => 'redirect',
                'destination_url' => 'https://www.google.com/',
                'is_active' => true,
            ],
        );
    }
}
