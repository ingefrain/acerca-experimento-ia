<?php
namespace App\Http\Middleware;

use App\Services\SitePolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SiteIdentity
{
    public function handle(Request $request, Closure $next): Response
    {
        $policy = app(SitePolicy::class);
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if (!$policy->valid() || ($policy->demo() && $request->getHost() !== $host)
            || (!$policy->demo() && in_array($request->getHost(), SitePolicy::DEMO_HOSTS, true))) {
            return response('Sitio temporalmente no disponible.', 503)->header('X-Robots-Tag', 'noindex, nofollow');
        }
        return $this->decorate($next($request));
    }

    public function decorate(Response $response): Response
    {
        if (app(\App\Services\PublicSeo::class)->noindex(request()) || $response->getStatusCode() >= 400) {
            $existing = array_filter(array_map('trim', explode(',', (string) $response->headers->get('X-Robots-Tag'))), fn ($rule) => $rule !== '' && !in_array(strtolower($rule), ['index', 'follow'], true));
            $response->headers->set('X-Robots-Tag', implode(', ', array_unique(array_merge(['noindex', 'nofollow'], $existing))));
        }
        if (!app(SitePolicy::class)->demo()) return $response;
        // Keep stronger existing privacy directives, including noarchive.
        $rules = array_filter(array_map('trim', explode(',', (string) $response->headers->get('X-Robots-Tag'))), fn ($rule) => $rule !== '' && !in_array(strtolower($rule), ['index', 'follow'], true));
        $response->headers->set('X-Robots-Tag', implode(', ', array_unique(array_merge(['noindex', 'nofollow'], $rules))));
        if (!str_contains((string) $response->headers->get('Content-Type'), 'text/html')) return $response;
        $html = $response->getContent();
        if (!$html || !str_contains(strtolower($html), '</head>') || str_contains($html, 'id="acerca-demo-banner"')) return $response;
        $assets = '<meta name="robots" content="noindex, nofollow"><link rel="stylesheet" href="'.e(asset('assets/demo/site.css')).'?v='.filemtime(public_path('assets/demo/site.css')).'">';
        $html = preg_replace('/<\/head>/i', $assets.'</head>', $html, 1);
        $html = preg_replace('/(<body\b[^>]*>)/i', '$1'.view('components.demo-notice')->render(), $html, 1);
        $original = $response instanceof \Illuminate\Http\Response ? $response->original : null;
        $response->setContent($html);
        if ($response instanceof \Illuminate\Http\Response) $response->original = $original;
        $response->headers->remove('Content-Length');
        $response->headers->remove('ETag');
        return $response;
    }
}
