<?php

namespace App\Services;

use Illuminate\Http\Response;

class PublicServiceUnavailable
{
    public function response(string $message = 'Este contenido no está disponible temporalmente.'): Response
    {
        return response()->view('public-service-unavailable', compact('message'), 503)
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
