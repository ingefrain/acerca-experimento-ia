<?php

namespace Database\Seeders;

use App\Models\Microsite;
use App\Models\Organization;
use Illuminate\Database\Seeder;

class MicrositeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $organization = Organization::firstOrCreate(
            ['slug' => 'cafe-acerca'],
            ['name' => 'Café Acerca', 'is_active' => true],
        );

        $microsite = Microsite::updateOrCreate(
            ['slug' => 'cafe-acerca'],
            [
                'organization_id' => $organization->id,
                'title' => 'Café Acerca',
                'description' => 'Café, conversación y buenos momentos',
                'primary_color' => '#7A3CFF',
                'secondary_color' => '#00B4FF',
                'is_active' => true,
            ],
        );

        foreach ([
            ['menu', 'Ver menú', 'https://example.com/menu-demo'],
            ['whatsapp', 'WhatsApp', 'https://example.com/whatsapp-demo'],
            ['instagram', 'Instagram', 'https://example.com/instagram-demo'],
            ['maps', 'Cómo llegar', 'https://example.com/mapa-demo'],
            ['reviews', 'Déjanos una reseña', 'https://example.com/resenas-demo'],
        ] as $order => [$type, $label, $url]) {
            $microsite->links()->updateOrCreate(
                ['type' => $type],
                ['label' => $label, 'url' => $url, 'sort_order' => $order, 'is_active' => true],
            );
        }
    }
}
