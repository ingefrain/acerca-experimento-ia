<?php

namespace App\Http\Controllers;

use App\Services\PublicServiceUnavailable;
use App\Services\SmartLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SmartLinkController extends Controller
{
    public function __invoke(Request $request, string $code, SmartLinkService $smartLinks, PublicServiceUnavailable $unavailable): RedirectResponse|Response
    {
        $resolution = $smartLinks->resolve($code, $request);

        if ($resolution->status === 'inactive') {
            return response('Este enlace no está disponible actualmente.', 410);
        }
        if ($resolution->status === 'temporarily_unavailable') {
            return $unavailable->response('Este enlace no está disponible temporalmente.');
        }

        return redirect()->away($resolution->destination, 302)->header('Cache-Control', 'private, no-store');
    }
}
