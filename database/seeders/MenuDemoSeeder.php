<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\Organization;
use Illuminate\Database\Seeder;

class MenuDemoSeeder extends Seeder
{
    public function run(): void
    {
        $organization = Organization::firstOrCreate(
            ['slug' => 'cafe-acerca'],
            ['name' => 'Café Acerca', 'is_active' => true],
        );

        $menu = Menu::updateOrCreate(
            ['slug' => 'cafe-acerca-menu'],
            [
                'organization_id' => $organization->id,
                'name' => 'Café Acerca',
                'description' => 'Menú de demostración · precios de ejemplo en MXN',
                'currency' => 'MXN',
                'is_active' => true,
            ],
        );

        foreach ([
            ['Cafés', [['Espresso', '45.00'], ['Americano', '50.00'], ['Latte', '65.00']]],
            ['Bebidas frías', [['Cold Brew', '70.00']]],
            ['Alimentos', [['Croissant', '55.00']]],
        ] as $categoryOrder => [$name, $items]) {
            $category = $menu->categories()->updateOrCreate(
                ['name' => $name],
                ['sort_order' => $categoryOrder, 'is_active' => true],
            );

            foreach ($items as $itemOrder => [$itemName, $price]) {
                $category->items()->updateOrCreate(
                    ['name' => $itemName],
                    ['price' => $price, 'sort_order' => $itemOrder, 'is_active' => true],
                );
            }
        }
    }
}
