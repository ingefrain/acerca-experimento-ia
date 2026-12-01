<?php

namespace App\Services;

use Illuminate\Http\Request;

final class PublicSeo
{
    public function production(): bool
    {
        return app()->environment(['production', 'testing'])
            && app(SitePolicy::class)->valid()
            && !app(SitePolicy::class)->demo()
            && in_array(strtolower((string) parse_url(config('app.url'), PHP_URL_HOST)), ['acerca.mx', 'www.acerca.mx'], true);
    }

    public function baseUrl(): string
    {
        return rtrim($this->production() ? config('seo.production_url') : config('app.url'), '/');
    }

    public function publicDemo(): bool
    {
        return app()->environment(['production', 'testing'])
            && app(SitePolicy::class)->demo()
            && in_array(strtolower((string) parse_url(config('app.url'), PHP_URL_HOST)), ['efra.biz', 'www.efra.biz'], true);
    }

    public function url(string $path): string
    {
        return $this->baseUrl().'/'.ltrim($path, '/');
    }

    public function noindex(Request $request): bool
    {
        return !$this->production() || $request->is(
            'admin', 'admin/*', 'login', 'logout', 'activate-account/*',
            'forgot-password', 'reset-password*', 'demo', 'demo/*',
            'fidelizacion/*', 'n/*', 't/*', 'presence/*', 'up',
            'book/*/confirmation/*', 'book/*/verify/*', 'book/*/slots', 'book/*/review'
        ) || !$request->isMethod('GET') && !$request->isMethod('HEAD');
    }

    public function metadata(Request $request, array $overrides = []): array
    {
        $page = config('seo.pages.'.$request->route()?->getName(), []);
        $title = $page['title'] ?? $overrides['title'] ?? 'ACERCA';
        $description = $page['description'] ?? $overrides['description'] ?? 'Consulta la información de esta página.';
        $url = $this->url($page['path'] ?? $request->getPathInfo());
        // Confirmation and verification URLs contain private references/tokens.
        if ($request->routeIs('booking.*') && $request->route('organizationSlug')) {
            $url = $this->url('/book/'.rawurlencode($request->route('organizationSlug')));
        }
        $image = $overrides['image'] ?? $this->url(config('seo.image'));
        $demo = app(SitePolicy::class)->demo();
        if ($demo) {
            $title = 'Demostración · '.$title;
            $description = 'Entorno de demostración de ACERCA. El servicio comercial está en acerca.mx.';
        }
        $graph = [];
        if (!$demo && ($page['structured_data'] ?? false)) {
            $home = $this->url('/');
            $graph = [
                ['@type' => 'Organization', '@id' => $home.'#organization', 'name' => 'ACERCA', 'url' => $home, 'logo' => $this->url(config('seo.logo'))],
                ['@type' => 'WebSite', '@id' => $home.'#website', 'name' => 'ACERCA', 'url' => $home, 'inLanguage' => 'es-MX', 'publisher' => ['@id' => $home.'#organization']],
            ];
        }

        return compact('title', 'description', 'url', 'image', 'graph') + [
            'canonical' => !$demo && !$request->is('demo/*', 'book/*/confirmation/*', 'book/*/verify/*', 'book/*/review'),
            'type' => $overrides['type'] ?? 'website',
        ];
    }
}
