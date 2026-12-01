<?php

namespace App\Http\Controllers;

use App\Models\LoyaltySelfServicePortal;
use App\Services\LoyaltyDeviceCookies;
use App\Services\LoyaltyPublicVisitRequests;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicLoyaltyVisitRequestController extends Controller
{
    public function show(Request $request, string $codigo, ?int $solicitud = null)
    {
        $cookies = app(LoyaltyDeviceCookies::class);
        $cookies->transport($request);
        $portal = LoyaltySelfServicePortal::where('code', $codigo)->firstOrFail();
        $service = app(LoyaltyPublicVisitRequests::class);
        $device = $service->identity($codigo, $cookies->token($request, $portal));
        $current = $service->current($device, $solicitud); // Scope any explicit request ID before rendering.
        if ($request->boolean('_poll')) {
            abort_unless($current, 404);
            return response()->json(['id' => $current['id'], 'status' => $current['status']])->withHeaders(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
        }

        return app(PublicLoyaltyDeviceController::class)->screen($request, $codigo, 'card', $solicitud);
    }

    public function store(Request $request, string $codigo, LoyaltyDeviceCookies $cookies, LoyaltyPublicVisitRequests $service)
    {
        $cookies->transport($request);
        $portal = LoyaltySelfServicePortal::where('code', $codigo)->firstOrFail();
        try {
            $data = $request->validate(['key' => ['required', 'uuid']]);
            $visit = $service->create($codigo, $cookies->token($request, $portal), $data['key']);
        } catch (ValidationException $error) {
            // Business details and submitted identifiers never enter the public message.
            return redirect()->route('loyalty.visits.show', $codigo)->withErrors(['visit' => 'No se pudo crear otra solicitud. Comprueba el estado actual; si no hay una pendiente, espera unos minutos.'])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('loyalty.visits.show', ['codigo' => $codigo, 'solicitud' => $visit->id])->header('Cache-Control', 'private, no-store');
    }
}
