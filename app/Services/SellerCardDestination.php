<?php

namespace App\Services;

use App\Models\LoyaltySelfServicePortal;
use App\Models\Menu;
use App\Models\Microsite;
use App\Models\Organization;
use App\Models\SellerCard;
use App\Models\SmartLink;
use Illuminate\Validation\ValidationException;

class SellerCardDestination
{
    public function parse(string $url): array
    {
        $url = trim($url);
        $parts = parse_url($url);
        $baseHost = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));
        if (is_array($parts) && strtolower($parts['host'] ?? '') !== $baseHost) {
            return $this->external($url);
        }
        $base = parse_url(rtrim(config('app.url'), '/'));
        $parts = parse_url(trim($url));
        if (! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https']) || strtolower($parts['host'] ?? '') !== strtolower($base['host']) || ($parts['port'] ?? null) !== ($base['port'] ?? null) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            $this->fail();
        }
        parse_str($parts['query'] ?? '', $query);
        if (array_diff(array_keys($query), ['s']) || (isset($query['s']) && ! in_array($query['s'], ['nfc', 'qr'], true))) {
            $this->fail();
        }
        $path = $parts['path'] ?? '';
        if ($this->isPublicSiteHome($parts, $base)) {
            return $this->external($url);
        }
        $prefix = rtrim($base['path'] ?? '', '/');
        if (! str_starts_with($path, $prefix.'/')) {
            $this->fail();
        }$path = substr($path, strlen($prefix));
        foreach (['microsite' => '/c/', 'menu' => '/m/', 'agenda' => '/book/', 'loyalty' => '/fidelizacion/negocio/', 'smartlink' => '/t/'] as $type => $route) {
            if (str_starts_with($path, $route)) {
                $key = rawurldecode(substr($path, strlen($route)));
                if ($key === '' || str_contains($key, '/')) {
                    $this->fail();
                }
                $model = match ($type) {
                    'microsite' => Microsite::where('slug', $key)->first(),'menu' => Menu::where('slug', $key)->first(),'agenda' => Organization::where('slug', $key)->first(),'loyalty' => LoyaltySelfServicePortal::where('code', $key)->first(),'smartlink' => SmartLink::where('code', $key)->first()
                };
                if (! $model) {
                    $this->fail();
                }

                return $this->resolve($type, $model->id);
            }
        }$this->fail();
    }

    public function resolve(string $type, int $id): array
    {
        $model = match ($type) {
            'microsite' => Microsite::find($id),'menu' => Menu::find($id),'agenda' => Organization::find($id),'loyalty' => LoyaltySelfServicePortal::find($id),'smartlink' => SmartLink::find($id),default => null
        };
        if (! $model) {
            $this->fail();
        }$org = $type === 'agenda' ? $model : Organization::find($model->organization_id);
        if (! $org) {
            $this->fail();
        }
        $module = match ($type) {
            'microsite' => $model->kind === 'product' ? 'product-sheets' : 'microsite','menu' => 'menu','agenda' => 'appointments','loyalty' => 'loyalty','smartlink' => 'smart-links'
        };
        $allowed = $type === 'smartlink' ? app(SubscriptionStatusService::class)->canResolveSmartLinks($org) : app(SubscriptionStatusService::class)->canUseSolution($org, $module);
        if (! $allowed || ($type === 'loyalty' ? ! $model->is_enabled : ! $model->is_active)) {
            $this->fail();
        }
        if ($type === 'smartlink') {
            $next = parse_url($model->destination_url);
            $base = parse_url(config('app.url'));
            if (! in_array($next['scheme'] ?? '', ['http', 'https']) || isset($next['user']) || isset($next['pass'])) {
                $this->fail();
            }
            if (strtolower($next['host'] ?? '') === strtolower($base['host'])) {
                $path = substr($next['path'] ?? '', strlen(rtrim($base['path'] ?? '', '/')));
                if (str_starts_with($path, '/t/') || str_starts_with($path, '/n/')) {
                    $this->fail();
                } $this->parse($model->destination_url);
            }
        }
        $url = match ($type) {
            'microsite' => route('microsites.public', $model->slug),'menu' => route('menus.public', $model->slug),'agenda' => route('booking.show', $org->slug),'loyalty' => route('loyalty.portal', $model->code),'smartlink' => url('/t/'.$model->code)
        };

        return ['type' => $type, 'id' => $id, 'organization_id' => $org->id, 'client' => $org->name, 'service' => CommercialCapabilities::CATALOG[$module]['name'], 'url' => $url];
    }

    public function external(string $url): array
    {
        $p = parse_url($url);
        $host = strtolower(rtrim($p['host'] ?? '', '.'));
        $ip = trim($host, '[]');
        $base = parse_url(rtrim((string) config('app.url'), '/'));
        $isPublicSiteHome = is_array($p) && is_array($base) && $this->isPublicSiteHome($p, $base);
        if (! filter_var($url, FILTER_VALIDATE_URL) || strlen($url) > 2048
            || preg_match('/[\\\\\x00-\x20\x7f]/', $url)
            || preg_match('/%0[ad]/i', $url)
            || ! in_array($p['scheme'] ?? '', ['http', 'https'], true)
            || isset($p['user']) || isset($p['pass'])
            || (isset($p['port']) && ! in_array($p['port'], [80, 443], true))
            || ! str_contains($host, '.') || preg_match('/(?:^|\.)(localhost|local|internal|test|invalid)$/i', $host)
            || (filter_var($ip, FILTER_VALIDATE_IP) && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
            || preg_match('/^(?:[0-9.]+|0x[0-9a-f]+)$/i', $host)
            || preg_match('~^/n(?:/|$)~', rawurldecode($p['path'] ?? ''))
            || ($host === strtolower(rtrim((string) parse_url(config('app.url'), PHP_URL_HOST), '.')) && ! $isPublicSiteHome)) {
            throw ValidationException::withMessages(['destination' => 'Introduce una URL pública http o https, sin credenciales ni enlaces a otras tarjetas.']);
        }

        return ['type' => 'external', 'id' => null, 'organization_id' => null,
            'client' => 'Sin cliente asociado', 'service' => $isPublicSiteHome ? 'Página principal de ACERCA' : 'Enlace externo', 'url' => $url];
    }

    private function isPublicSiteHome(array $parts, array $base): bool
    {
        $query = [];
        parse_str($parts['query'] ?? '', $query);
        $basePath = rtrim($base['path'] ?? '', '/');
        $path = $parts['path'] ?? '';

        return strtolower($parts['host'] ?? '') === strtolower($base['host'] ?? '')
            && ($parts['scheme'] ?? '') === ($base['scheme'] ?? '')
            && ($parts['port'] ?? null) === ($base['port'] ?? null)
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['fragment'])
            && in_array($path, [$basePath, $basePath.'/'], true)
            && ! array_diff(array_keys($query), ['s'])
            && (! isset($query['s']) || in_array($query['s'], ['nfc', 'qr'], true));
    }

    public function forCard(SellerCard $card): array
    {
        if ($card->target_type === 'external') {
            $target = $this->external($card->destination_url ?? '');
            $target['organization_id'] = $card->organization_id;
            $target['client'] = $card->organization?->name ?? 'Sin cliente asociado';

            return $target;
        }

        return $this->resolve($card->target_type, $card->target_id);
    }

    private function fail(): never
    {
        throw ValidationException::withMessages(['destination' => 'Introduce el enlace público de un servicio disponible de este sitio. No se admiten enlaces privados, de consumidores ni de otras tarjetas.']);
    }
}
