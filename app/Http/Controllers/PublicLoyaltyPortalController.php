<?php

namespace App\Http\Controllers;

use App\Models\LoyaltySelfServicePortal;
use App\Services\LoyaltyConsumerDevices;
use App\Services\LoyaltyDeviceCookies;
use App\Services\LoyaltySelfServiceAccess;
use Illuminate\Http\Request;

class PublicLoyaltyPortalController extends Controller
{
    public function __invoke(Request $request, string $codigo, LoyaltySelfServiceAccess $access)
    {
        app(LoyaltyDeviceCookies::class)->transport($request);
        $page = $access->welcome($codigo);
        $portal = LoyaltySelfServicePortal::where('code', $codigo)->first();
        if ($page && $portal && app(LoyaltyConsumerDevices::class)->recognize($codigo, app(LoyaltyDeviceCookies::class)->token($request, $portal))) {
            return redirect()->route('loyalty.binding.card', $codigo)->header('Cache-Control', 'private, no-store');
        }

        if ($page) {
            return app(PublicLoyaltyBindingController::class)->register($request, $codigo, app(\App\Services\LoyaltyBindings::class));
        }

        return response()->view('loyalty.welcome', compact('page'), $page ? 200 : 404)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'self'; style-src 'self'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
        ]);
    }
}
