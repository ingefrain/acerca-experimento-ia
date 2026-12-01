<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SmartLinkQrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class PublicLinkActionsTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->contractSolutions(['menu', 'microsite', 'smart-links', 'appointments', 'leads']);
        $this->actingAs($this->client);
    }

    public function test_each_service_encodes_only_its_existing_public_url_and_png_can_be_downloaded(): void
    {
        $cases = [
            'menu' => [route('admin.menus.share-qr', $this->ra['menus']), route('menus.public', $this->ra['menus']->slug)],
            'microsite' => [route('admin.microsites.share-qr', $this->ra['microsites']), route('microsites.public', $this->ra['microsites']->slug)],
            'smart-link' => [route('admin.smart-links.share-qr', $this->ra['smart-links']), url('/t/'.$this->ra['smart-links']->code).'?s=qr'],
            'agenda' => [route('admin.appointments.public-qr', ['organization_id' => $this->a->id]), route('booking.show', $this->a->slug)],
        ];
        $this->actingAs(User::factory()->superAdmin()->create());
        $cases['leads'] = [route('admin.leads.public-qr'), route('landing').'#contacto'];
        $manifest = [];
        foreach ($cases as $name => [$endpoint, $url]) {
            foreach ([0, 1] as $logo) {
                $response = $this->get($endpoint.(str_contains($endpoint, '?') ? '&' : '?').'logo='.$logo)->assertOk()->assertHeader('Content-Type', 'image/png');
                $expected = app(SmartLinkQrService::class)->png($url, $logo ? public_path('assets/brand/favicon.png') : null, true);
                $this->assertSame($expected, $response->getContent());
                $this->assertSame("\x89PNG\r\n\x1a\n", substr($response->getContent(), 0, 8));
                if ($directory = getenv('PUBLIC_LINK_PREVIEW_DIRECTORY')) {
                    $file = $name.'-'.($logo ? 'logo' : 'simple').'.png';
                    file_put_contents($directory.'/'.$file, $response->getContent());
                    $manifest[$file] = $url;
                }
            }
            $this->get($endpoint.(str_contains($endpoint, '?') ? '&' : '?').'download=1&logo=1')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="acerca-qr-logo.png"');
        }
        if ($directory = getenv('PUBLIC_LINK_PREVIEW_DIRECTORY')) {
            file_put_contents($directory.'/qr-manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
    }

    public function test_logo_uses_the_resources_business_and_preserves_aspect_ratio(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(120, 60);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 110, 160));
        ob_start(); imagepng($image); $png = ob_get_clean(); imagedestroy($image);
        Storage::disk('public')->put('business-logo.png', $png);
        $microsite = $this->ra['microsites'];
        $microsite->update(['logo_path' => 'business-logo.png']);
        $response = $this->get(route('admin.microsites.share-qr', [$microsite, 'logo' => 1]))->assertOk();
        $this->assertSame(app(SmartLinkQrService::class)->png(route('microsites.public', $microsite->slug), Storage::disk('public')->path('business-logo.png'), true), $response->getContent());
        if ($directory = getenv('PUBLIC_LINK_PREVIEW_DIRECTORY')) {
            file_put_contents($directory.'/business-logo.png', $response->getContent());
            $manifest = is_file($directory.'/qr-manifest.json') ? json_decode(file_get_contents($directory.'/qr-manifest.json'), true) : [];
            $manifest['business-logo.png'] = route('microsites.public', $microsite->slug);
            file_put_contents($directory.'/qr-manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
        $microsite->update(['logo_path' => '../private.png']);
        $this->get(route('admin.microsites.share-qr', [$microsite, 'logo' => 1]))->assertOk();
    }

    public function test_qr_endpoints_preserve_tenant_and_module_authorization(): void
    {
        foreach (['menus', 'microsites', 'smart-links'] as $type) {
            $this->get(route('admin.'.$type.'.share-qr', $this->rb[$type]))->assertNotFound();
        }
        $this->get(route('admin.appointments.public-qr', ['organization_id' => $this->b->id]))->assertForbidden();
        $this->get(route('admin.leads.public-qr'))->assertForbidden();
        $this->contractSolutions([]);
        $this->get(route('admin.menus.share-qr', $this->ra['menus']))->assertForbidden();
        $this->get(route('admin.appointments.public-qr', ['organization_id' => $this->a->id]))->assertForbidden();
    }

    public function test_public_link_actions_render_in_existing_views_without_loyalty_nfc(): void
    {
        foreach (['menus', 'microsites', 'smart-links', 'services', 'staff'] as $type) {
            $response = $this->get('/admin/'.$type.'/'.$this->ra[$type]->id)->assertOk()->assertSee('data-public-link-actions', false)->assertSee('Copiar enlace')->assertSee('QR con logo')->assertSee('Descargar QR PNG');
            if ($directory = getenv('PUBLIC_LINK_PREVIEW_DIRECTORY')) {
                $html = str_replace('http://localhost/assets/', 'http://localhost/acerca/site/public/assets/', $response->getContent());
                file_put_contents($directory.'/'.$type.'.html', $html);
            }
        }
        $this->get('/admin/menus')->assertRedirect(route('admin.menus.show', $this->ra['menus']));
        $this->get(route('admin.menus.show', $this->ra['menus']))->assertOk()
            ->assertSee('Ver QR')->assertSee('Copiar enlace')->assertSee('Compartir')->assertSee('Descargar QR PNG');
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get('/admin/leads')->assertOk()->assertSee(route('landing').'#contacto');
        $this->assertStringNotContainsString('public-link-actions', file_get_contents(resource_path('views/admin/loyalty/customer.blade.php')));
    }

    public function test_qr_requires_login_and_rejects_invalid_variants(): void
    {
        $this->get(route('admin.menus.share-qr', [$this->ra['menus'], 'logo' => 'invalid']))->assertSessionHasErrors('logo');
        auth()->logout();
        $this->get(route('admin.menus.share-qr', $this->ra['menus']))->assertRedirect(route('login'));
    }

    public function test_my_business_exposes_reservation_actions_only_during_effective_coverage(): void
    {
        $response = $this->get('/admin/my-business')->assertOk()->assertSee('Dirección pública de reservas')
            ->assertSee(route('booking.show', $this->a->slug), false)
            ->assertSee('Copiar enlace')->assertSee('Descargar QR PNG');
        if ($directory = getenv('PILOT_PREVIEW_DIRECTORY')) {
            file_put_contents($directory.'/my-business.html', str_replace(
                ['http://localhost/assets/', 'http://localhost/admin/appointments/public-qr'],
                ['/assets/', '/admin/appointments/public-qr'], $response->getContent()));
            file_put_contents($directory.'/agenda.png', app(SmartLinkQrService::class)->png(route('booking.show', $this->a->slug), null, true));
        }
        $this->a->currentSubscription()->first()->update(['status' => 'expired', 'ends_at' => now()->subDay()]);
        $this->get('/admin/my-business')->assertOk()->assertDontSee('Dirección pública de reservas');
        $this->get(route('admin.appointments.public-qr', ['organization_id' => $this->a->id]))->assertForbidden();
    }

    public function test_reservation_url_and_qr_follow_the_current_environment(): void
    {
        $this->get('/admin/my-business')->assertOk();
        $this->actingAs(User::factory()->superAdmin()->create());
        try {
            foreach (['http://localhost/acerca/site/public','https://efra.biz'] as $root) {
                \Illuminate\Support\Facades\URL::forceRootUrl($root);
                \Illuminate\Support\Facades\URL::forceScheme(parse_url($root,PHP_URL_SCHEME));
                $url = $root.'/book/'.$this->a->slug;
                $this->assertSame($url,route('booking.show',$this->a->slug));
                $response = app(\App\Http\Controllers\Admin\PublicLinkQrController::class)->agenda(
                    \Illuminate\Http\Request::create('/admin/appointments/public-qr','GET',['organization_id'=>$this->a->id,'logo'=>0]));
                $this->assertSame(app(SmartLinkQrService::class)->png($url,null,true),$response->getContent());
            }
        } finally {
            \Illuminate\Support\Facades\URL::forceRootUrl(null);
            \Illuminate\Support\Facades\URL::forceScheme(null);
        }
    }
}
