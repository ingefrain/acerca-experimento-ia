<?php
namespace App\Http\Middleware;

use App\Services\SitePresence;
use Closure;
use Illuminate\Http\Request;

final class ObserveSitePresence
{
    public static function excluded(Request $request): bool
    {
        return !$request->userAgent() || preg_match('/bot|crawler|spider|curl|wget|headless|health|monitor/i', $request->userAgent()) === 1;
    }

    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs('logout', 'login.store', 'activation.store') && $request->hasSession()) {
            try { app(SitePresence::class)->forget($request); } catch (\Throwable) { /* Logout must always work. */ }
        }
        $response = $next($request);
        if (!$request->hasSession() || !in_array($request->method(), ['GET', 'POST'], true) || $request->ajax() || $request->expectsJson() || self::excluded($request)
            || $request->routeIs('presence.*', 'admin.activity.*', 'employee.*', 'admin.employee-access.*', 'identity.*') || $response->getStatusCode() !== 200
            || !str_contains((string) $response->headers->get('Content-Type'), 'text/html')) return $response;
        $html = $response->getContent();
        if (!is_string($html) || !str_contains(strtolower($html), '</body>')) return $response;
        $route = (string) $request->route()?->getName();
        if ($route === '') return $response;
        $section = match (true) {
            str_starts_with($route, 'loyalty.'), str_starts_with($route, 'admin.loyalty.') => 'Fidelización',
            str_starts_with($route, 'booking.'), str_starts_with($route, 'admin.appointments.') => 'Agenda',
            str_starts_with($route, 'microsites.'), str_starts_with($route, 'admin.microsites.') => 'Micrositios',
            str_starts_with($route, 'menus.'), str_starts_with($route, 'admin.menus.') => 'Menús',
            str_starts_with($route, 'legal.') => 'Legal',
            str_starts_with($route, 'admin.clients.'), str_starts_with($route, 'admin.organizations.') => 'Clientes',
            str_starts_with($route, 'admin.plans.') => 'Planes',
            str_starts_with($route, 'admin.billing.') => 'Cobranza',
            str_starts_with($route, 'admin.') => 'Administración',
            $route === 'landing', str_starts_with($route, 'demo.') => 'Inicio',
            default => 'Acceso',
        };
        try {
            $tag = '<script defer src="'.e(asset('assets/presence/heartbeat.js')).'?v='.filemtime(public_path('assets/presence/heartbeat.js')).'" data-presence data-endpoint="'.e(route('presence.heartbeat', [], false)).'" data-ticket="'.e(app(SitePresence::class)->ticket($request, $section)).'" data-csrf="'.e(csrf_token()).'"></script>';
            $original = $response instanceof \Illuminate\Http\Response ? $response->original : null;
            $response->setContent(preg_replace('/<\/body>/i', $tag.'</body>', $html, 1));
            if ($response instanceof \Illuminate\Http\Response) $response->original = $original;
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->remove('ETag'); $response->headers->remove('Content-Length');
        } catch (\Throwable) { /* Do not interrupt normal navigation. */ }
        return $response;
    }
}
