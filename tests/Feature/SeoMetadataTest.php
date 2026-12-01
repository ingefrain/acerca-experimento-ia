<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Microsite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoMetadataTest extends TestCase
{
    use RefreshDatabase;

    private function organization(): Organization
    {
        return Organization::create(['name' => 'Café Acerca', 'slug' => 'cafe-acerca']);
    }

    public function test_landing_has_brand_title_social_image_favicon_and_one_canonical_without_query(): void
    {
        $response = $this->get('/?s=qr')->assertOk();
        $html = $response->getContent();

        $response->assertSee('<title>ACERCA | NFC y QR para conectar tu negocio con tus clientes</title>', false)
            ->assertSee('Conecta tu negocio con tus clientes mediante NFC y QR: menús digitales, micrositios, agenda, reseñas y fidelización en una sola plataforma.')
            ->assertSee('<link rel="canonical" href="'.rtrim(url('/'), '/').'/'.'">', false)
            ->assertSee('<meta property="og:image" content="'.asset('assets/brand/logo-acerca-opengraph.jpg').'">', false)
            ->assertSee('<link rel="icon" href="'.asset('assets/brand/favicon.ico').'" type="image/x-icon">', false)
            ->assertSee('<img src="'.asset('assets/brand/logo-acerca.png').'" alt="ACERCA">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
        $this->assertSame(1, substr_count($html, 'rel="canonical"'));
        $this->assertStringNotContainsString('href="'.rtrim(url('/'), '/').'/'.'?s=qr"', $html);
    }

    public function test_microsite_uses_dynamic_title_description_and_client_logo(): void
    {
        $microsite = Microsite::create([
            'organization_id' => $this->organization()->id,
            'slug' => 'cafe-acerca', 'title' => 'Café Acerca',
            'description' => 'Café, conversación y buenos momentos',
            'logo_path' => 'microsites/1/logo/logo.png',
        ]);

        $this->get(route('microsites.public', $microsite->slug))->assertOk()
            ->assertSee('<title>Café Acerca | Café Acerca</title>', false)
            ->assertSee('<meta property="og:description" content="Café, conversación y buenos momentos">', false)
            ->assertSee('<meta property="og:image" content="'.asset('storage/'.$microsite->logo_path).'">', false)
            ->assertSee('<meta itemprop="thumbnailUrl" content="'.asset('storage/'.$microsite->logo_path).'">', false);
    }

    public function test_microsite_without_logo_uses_acerca_social_fallback(): void
    {
        $microsite = Microsite::create([
            'organization_id' => $this->organization()->id,
            'slug' => 'cafe-acerca', 'title' => 'Café Acerca',
        ]);

        $this->get(route('microsites.public', $microsite->slug))->assertOk()
            ->assertSee('<meta property="og:description" content="Conoce Café Acerca y sus enlaces de contacto.">', false)
            ->assertSee('<meta property="og:image" content="'.asset('assets/brand/logo-acerca-opengraph.jpg').'">', false);
    }

    public function test_menu_uses_dynamic_title_and_acerca_social_fallback(): void
    {
        $menu = Menu::create([
            'organization_id' => $this->organization()->id,
            'slug' => 'cafe-acerca-menu', 'name' => 'Menú Café Acerca',
        ]);
        $category = $menu->categories()->create(['name' => 'Cafés', 'is_active' => true]);
        $category->items()->create(['name' => 'Café americano', 'price' => '35.00', 'is_active' => true]);

        $this->get(route('menus.public', $menu->slug))->assertOk()
            ->assertSee('<title>Menú Café Acerca | Café Acerca</title>', false)
            ->assertSee('<meta property="og:description" content="Consulta el menú digital de Café Acerca.">', false)
            ->assertSee('<meta property="og:image" content="'.asset('assets/brand/logo-acerca-opengraph.jpg').'">', false)
            ->assertSee('<meta name="twitter:image" content="'.asset('assets/brand/logo-acerca-opengraph.jpg').'">', false);
    }

    public function test_dynamic_meta_values_are_escaped(): void
    {
        $microsite = Microsite::create([
            'organization_id' => $this->organization()->id,
            'slug' => 'seguro', 'title' => 'Café <script>alert(1)</script>',
            'description' => 'Uno "dos" <b>tres</b>',
        ]);

        $response = $this->get(route('microsites.public', $microsite->slug))->assertOk();
        $response->assertDontSee('<title>Café <script>', false)
            ->assertSee('Café &lt;script&gt;alert(1)&lt;/script&gt; | Café Acerca', false)
            ->assertSee('Uno &quot;dos&quot; &lt;b&gt;tres&lt;/b&gt;', false);
    }

    public function test_admin_remains_protected_and_uses_brand_logo(): void
    {
        $this->get('/admin/menus')->assertRedirect('/login');
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get('/admin/menus')->assertOk()
            ->assertSee('<img src="'.asset('assets/brand/logo-acerca.png').'" alt="ACERCA">', false);
    }
}
