<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;

class ContactController extends Controller
{
    public function __invoke(StoreLeadRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['consent', 'company_website']);

        Lead::create([
            ...$data,
            'source' => 'website',
            'status' => 'new',
            'metadata' => array_filter([
                'consented_at' => now()->toIso8601String(),
                'referrer' => $request->headers->get('referer') ? mb_substr($request->headers->get('referer'), 0, 2048) : null,
                'user_agent' => $request->userAgent() ? mb_substr($request->userAgent(), 0, 1000) : null,
                'landing_url' => route('landing'),
            ]),
        ]);

        return redirect()->to(route('landing').'#contacto')
            ->with('contact_success', 'Gracias. Recibimos tu información y pronto nos pondremos en contacto contigo.');
    }
}
