<?php

namespace Tests\Feature;

use App\Services\PublicSeo;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tests\TestCase;

class PublicSeoTest extends TestCase
{
    private function page(string $name, string $url, array $data = [], string $view = 'layouts.public'): \DOMXPath
    {
        $request = Request::create($url);
        $route = (new Route('GET', '/', fn () => null))->name($name);
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);
        $html = view($view, $data)->render();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new \DOMXPath($dom);
    }

    private function uniqueMetadata(\DOMXPath $xpath, int $canonical = 1): void
    {
        foreach (['//head/title', '//head/meta[@name="description"]', '//head/meta[@property="og:title"]', '//head/meta[@property="og:description"]', '//head/meta[@property="og:url"]', '//head/meta[@property="og:image"]', '//head/meta[@property="og:type"]'] as $query) {
            $this->assertSame(1, $xpath->query($query)->length, $query);
        }
        $this->assertSame($canonical, $xpath->query('//head/link[@rel="canonical"]')->length);
        $this->assertSame(0, $xpath->query('//meta[@name="keywords"]')->length);
    }

    public function test_commercial_metadata_is_unique_and_uses_configured_identity(): void
    {
        config(['acerca.site_mode' => 'production', 'app.url' => 'https://www.acerca.mx']);
        $xpath = $this->page('landing', 'https://unexpected.example/?utm_source=test');
        $this->uniqueMetadata($xpath);
        $this->assertSame('https://acerca.mx/', $xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
        $this->assertSame('https://acerca.mx/', $xpath->evaluate('string(//meta[@property="og:url"]/@content)'));
        $this->assertStringContainsString('NFC y QR', $xpath->evaluate('string(//head/title)'));
        $json = json_decode($xpath->evaluate('string(//script[@type="application/ld+json"])'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['Organization', 'WebSite'], array_column($json['@graph'], '@type'));
        $this->assertFileExists(public_path(config('seo.image')));
        $this->assertFileExists(public_path(config('seo.logo')));
    }

    public function test_local_urls_follow_app_url_including_subdirectory(): void
    {
        config(['acerca.site_mode' => 'production', 'app.url' => 'https://local.example/acerca']);
        $xpath = $this->page('menus.public', 'https://untrusted.example/m/cafe?tracking=1', ['seoTitle' => 'Menú | Café Luna', 'seoDescription' => 'Nuestro menú.']);
        $this->uniqueMetadata($xpath);
        $this->assertSame('https://local.example/acerca/m/cafe', $xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
        $this->assertSame('Menú | Café Luna', $xpath->evaluate('string(//head/title)'));
        $this->assertSame(0, $xpath->query('//script[@type="application/ld+json"]')->length);
    }

    public function test_demo_has_no_canonical_or_corporate_schema(): void
    {
        config(['acerca.site_mode' => 'demo', 'app.url' => 'https://efra.biz']);
        $xpath = $this->page('landing', 'https://efra.biz/');
        $this->uniqueMetadata($xpath, 0);
        $this->assertStringContainsString('Demostración', $xpath->evaluate('string(//head/title)'));
        $this->assertSame(0, $xpath->query('//script[@type="application/ld+json"]')->length);
    }

    public function test_robots_and_sitemaps_are_environment_specific(): void
    {
        config(['acerca.site_mode' => 'production', 'app.url' => 'https://acerca.mx']);
        $this->get('https://acerca.mx/robots.txt')->assertOk()->assertSee('Sitemap: https://acerca.mx/sitemap.xml');
        $this->get('https://acerca.mx/sitemap.xml')->assertOk()->assertSee('https://acerca.mx/sitemap-commercial.xml');
        $xml = $this->get('https://acerca.mx/sitemap-commercial.xml')->assertOk()->getContent();
        $doc = new \DOMDocument;
        $this->assertTrue($doc->loadXML($xml));
        $this->assertSame(1, $doc->getElementsByTagName('loc')->length);
        $this->assertSame('https://acerca.mx/', $doc->getElementsByTagName('loc')->item(0)->textContent);
        foreach (['demo' => 'https://efra.biz', 'production' => 'https://local.example'] as $mode => $url) {
            config(['acerca.site_mode' => $mode, 'app.url' => $url]);
            $this->get($url.'/robots.txt')->assertOk()->assertSee($mode === 'demo' ? 'Allow: /' : 'Disallow: /')->assertDontSee('Sitemap:');
            $this->get($url.'/sitemap-commercial.xml')->assertOk()->assertDontSee('<loc>', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_indexing_policy_excludes_private_and_demo_paths(): void
    {
        config(['acerca.site_mode' => 'production', 'app.url' => 'https://acerca.mx']);
        $seo = app(PublicSeo::class);
        foreach (['/admin', '/login', '/demo/cafe', '/fidelizacion/secret', '/book/cafe/confirmation/secret', '/reset-password/secret'] as $path) {
            $this->assertTrue($seo->noindex(Request::create('https://acerca.mx'.$path)), $path);
        }
        foreach (['/', '/m/cafe', '/c/cafe', '/privacy', '/book/cafe'] as $path) {
            $this->assertFalse($seo->noindex(Request::create('https://acerca.mx'.$path)), $path);
        }
    }

    public function test_real_organization_views_keep_their_own_metadata(): void
    {
        config(['acerca.site_mode' => 'production', 'app.url' => 'https://acerca.mx']);
        $organization = new \App\Models\Organization(['name' => 'Café Luna', 'slug' => 'cafe-luna']);
        $microsite = new \App\Models\Microsite(['title' => 'Visítanos', 'slug' => 'luna', 'description' => 'Café recién hecho.', 'logo_path' => 'microsites/luna.png']);
        $microsite->setRelation('organization', $organization)->setRelation('links', collect());
        $menu = new \App\Models\Menu(['name' => 'Bebidas', 'slug' => 'bebidas']);
        $menu->setRelation('organization', $organization)->setRelation('categories', collect());
        foreach ([['microsites.public', '/c/luna', 'microsites.show', ['microsite' => $microsite]], ['menus.public', '/m/bebidas', 'menus.show', ['menu' => $menu]]] as [$route, $path, $view, $data]) {
            $xpath = $this->page($route, 'https://acerca.mx'.$path.'?utm_source=qr', $data, $view);
            $this->uniqueMetadata($xpath);
            $this->assertStringContainsString('Café Luna', $xpath->evaluate('string(//head/title)'));
            $this->assertSame('https://acerca.mx'.$path, $xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
            $this->assertSame(0, $xpath->query('//script[@type="application/ld+json"]')->length);
            $this->assertStringNotContainsString('Conecta tu negocio', $xpath->evaluate('string(//meta[@name="description"]/@content)'));
        }
    }

    public function test_real_landing_response_and_demo_headers(): void
    {
        config(['acerca.site_mode' => 'production', 'app.url' => 'https://acerca.mx']);
        $html = $this->get('https://acerca.mx/?utm_source=qr')->assertOk()->assertHeaderMissing('X-Robots-Tag')->getContent();
        $doc = new \DOMDocument;
        @$doc->loadHTML($html);
        $this->uniqueMetadata(new \DOMXPath($doc));
        $this->get('https://acerca.mx/demo/cafe')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('rel="canonical"', false);
        config(['acerca.site_mode' => 'demo', 'app.url' => 'https://efra.biz']);
        $this->get('https://efra.biz/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('acerca-demo-banner')->assertDontSee('application/ld+json', false);
    }

    public function test_private_booking_metadata_does_not_expose_reference_or_token(): void
    {
        config(['acerca.site_mode' => 'production', 'app.url' => 'https://acerca.mx']);
        $request = Request::create('https://acerca.mx/book/luna/verify/private-reference/private-token');
        $route = (new Route('GET', 'book/{organizationSlug}/verify/{reference}/{token}', fn () => null))->name('booking.verify');
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $seo = app(PublicSeo::class)->metadata($request);
        $this->assertSame('https://acerca.mx/book/luna', $seo['url']);
        $this->assertFalse($seo['canonical']);
        $this->assertTrue(app(PublicSeo::class)->noindex($request));
    }

    public function test_error_and_local_responses_cannot_be_indexed(): void
    {
        config(['acerca.site_mode' => 'production', 'app.url' => 'https://acerca.mx']);
        $this->get('https://acerca.mx/missing-seo-page')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        config(['app.url' => 'https://local.example']);
        $this->get('https://local.example/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->app->instance('env', 'local');
        config(['app.url' => 'https://acerca.mx']);
        $this->assertFalse(app(PublicSeo::class)->production());
    }

    public function test_demo_is_crawlable_but_noindex_and_authentication_remains_required(): void
    {
        config(['acerca.site_mode' => 'demo', 'app.url' => 'https://efra.biz']);
        $this->get('https://efra.biz/robots.txt')->assertOk()->assertSee("User-agent: *\nAllow: /\n", false)->assertDontSee('Disallow:')->assertDontSee('Sitemap:');
        foreach (['/', '/demo/cafe', '/login'] as $path) {
            $this->get('https://efra.biz'.$path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        }
        $this->get('https://efra.biz/admin/dashboard')->assertRedirect('https://efra.biz/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('https://acerca.mx/robots.txt')->assertStatus(503);
        $this->app->instance('env', 'local');
        $this->get('https://efra.biz/robots.txt')->assertOk()->assertSee('Disallow: /');
    }

    public function test_future_commercial_pages_only_need_catalog_configuration(): void
    {
        config(['acerca.site_mode' => 'production', 'app.url' => 'https://acerca.mx']);
        config(['seo.pages.future-example' => ['path' => '/example-commercial', 'title' => 'Ejemplo', 'description' => 'Prueba de configuración.', 'sitemap' => true]]);
        config(['seo.pages.excluded-example' => ['path' => '/excluded-example', 'sitemap' => false]]);
        $xml = $this->get('https://acerca.mx/sitemap-commercial.xml')->assertOk()->getContent();
        $doc = new \DOMDocument;
        $this->assertTrue($doc->loadXML($xml));
        $locations = array_map(fn ($node) => $node->textContent, iterator_to_array($doc->getElementsByTagName('loc')));
        $this->assertSame(['https://acerca.mx/', 'https://acerca.mx/example-commercial'], $locations);
        $xpath = $this->page('future-example', 'https://acerca.mx/example-commercial?tracking=1');
        $this->assertSame('Ejemplo', $xpath->evaluate('string(//head/title)'));
        $this->assertSame('https://acerca.mx/example-commercial', $xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
    }
}
