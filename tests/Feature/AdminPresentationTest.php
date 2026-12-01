<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SmartLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_is_protected_and_displays_existing_counts(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect('/login');
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = Organization::create(['name' => 'Café Acerca', 'slug' => 'cafe-acerca']);
        SmartLink::create([
            'organization_id' => $organization->id, 'code' => 'A0001',
            'name' => 'Reseñas', 'destination_url' => 'https://example.com/',
        ]);

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Dashboard')->assertSee('Organizaciones')
            ->assertSee('Smart Links')->assertSee('Visitas registradas');
    }

    public function test_smart_links_keep_actions_in_desktop_and_mobile_markup(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $organization = Organization::create(['name' => 'Café Acerca', 'slug' => 'cafe-acerca']);
        SmartLink::create([
            'organization_id' => $organization->id, 'code' => 'A0001',
            'name' => 'Reseñas', 'destination_url' => 'https://example.com/',
        ]);

        $this->get(route('admin.smart-links.index'))->assertOk()
            ->assertSee('desktop-table')->assertSee('mobile-cards')
            ->assertSee('Copiar NFC')->assertSee('Copiar QR')
            ->assertSee('Duplicar')->assertSee('Desactivar');
    }
}
