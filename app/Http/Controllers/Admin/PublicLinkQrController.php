<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\Microsite;
use App\Models\Organization;
use App\Models\SmartLink;
use App\Services\SmartLinkQrService;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class PublicLinkQrController extends Controller
{
    public function menu(Request $request, Menu $menu)
    {
        return $this->image($request, route('menus.public', $menu->slug), $menu->organization);
    }

    public function microsite(Request $request, Microsite $microsite)
    {
        return $this->image($request, route('microsites.public', $microsite->slug), $microsite->organization, $microsite->logo_path);
    }

    public function smartLink(Request $request, SmartLink $smartLink)
    {
        $request->validate(['source' => ['sometimes', 'in:nfc,qr']]);
        $url = $request->input('source') === 'nfc'
            ? url('/t/'.$smartLink->code).'?s=nfc'
            : app(SmartLinkQrService::class)->url($smartLink);
        return $this->image($request, $url, $smartLink->organization);
    }

    public function agenda(Request $request)
    {
        $request->validate(['organization_id' => ['nullable', 'integer', 'min:1']]);
        $organization = Organization::findOrFail($request->input('organization_id', app(OrganizationContext::class)->id()));
        Gate::authorize('view', $organization);
        abort_unless(app(\App\Services\SubscriptionStatusService::class)->canAcceptBookings($organization), 403);

        return $this->image($request, route('booking.show', $organization->slug), $organization);
    }

    public function leads(Request $request)
    {
        // The existing contact form belongs to ACERCA, not an individual lead or tenant.
        Gate::authorize('internal');

        return $this->image($request, route('landing').'#contacto');
    }

    private function image(Request $request, string $url, ?Organization $organization = null, ?string $preferredLogo = null)
    {
        $request->validate(['logo' => ['sometimes', 'boolean'], 'download' => ['sometimes', 'boolean']]);
        $logo = null;
        if ($request->boolean('logo')) {
            $path = $preferredLogo ?: $organization?->microsites()->where('is_active', true)->whereNotNull('logo_path')->orderBy('id')->value('logo_path');
            $root = realpath(Storage::disk('public')->path(''));
            $candidate = is_string($path) && $path !== '' ? realpath(Storage::disk('public')->path($path)) : false;
            if ($root && $candidate && str_starts_with($candidate, $root.DIRECTORY_SEPARATOR) && is_file($candidate) && filesize($candidate) <= 5 * 1024 * 1024) {
                $size = @getimagesize($candidate);
                if ($size && $size[0] <= 4096 && $size[1] <= 4096 && in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
                    $logo = $candidate;
                }
            }
            $logo ??= public_path('assets/brand/favicon.png');
        }
        $headers = ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->boolean('download')) {
            $headers['Content-Disposition'] = 'attachment; filename="acerca-qr'.($logo ? '-logo' : '').'.png"';
        }

        return response(app(SmartLinkQrService::class)->png($url, $logo, true), 200, $headers);
    }
}
