<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SmartLink;
use App\Models\User;
use App\Services\SmartLinkQrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPagesAndQrTest extends TestCase
{
    use RefreshDatabase;

    private function link(): SmartLink
    {
        $organization = Organization::create(['name' => 'Café Acerca', 'slug' => 'cafe-acerca']);

        return SmartLink::create([
            'organization_id' => $organization->id,
            'code' => 'A0001',
            'name' => 'Reseñas',
            'destination_url' => 'https://www.google.com/',
        ]);
    }

    public function test_landing_is_public(): void
    {
        $response = $this->get('/')->assertOk()
            ->assertSee('Una sola tecnología, muchas posibilidades')
            ->assertSee(route('demo.cafe'));
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $this->assertSame('Acerca tu negocio a tus clientes', trim((new \DOMXPath($document))->evaluate('string(//h1)')));
    }

    public function test_cafe_demo_is_public(): void
    {
        $this->get('/demo/cafe')->assertOk()
            ->assertSee('Café Acerca')
            ->assertSee('Café, conversación y buenos momentos')
            ->assertSee('Déjanos una reseña');
    }

    public function test_qr_uses_current_public_url_and_returns_png(): void
    {
        $link = $this->link();
        $expected = url('/t/A0001').'?s=qr';

        $this->assertSame($expected, app(SmartLinkQrService::class)->url($link));
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get(route('admin.smart-links.show', $link))->assertOk()
            ->assertSee($expected)->assertSee('Ver QR')->assertSee('Descargar QR');

        $response = $this->get(route('admin.smart-links.qr', $link));
        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($response->getContent(), 0, 8));

        $this->get(route('admin.smart-links.qr.download', $link))
            ->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'attachment; filename="acerca-link-'.$link->id.'-qr.png"');
    }

    public function test_qr_and_admin_panel_require_authentication(): void
    {
        $link = $this->link();

        $this->get('/admin/smart-links')->assertRedirect('/login');
        $this->get(route('admin.smart-links.qr', $link))->assertRedirect('/login');
        $this->get(route('admin.smart-links.qr.download', $link))->assertRedirect('/login');
    }
}
