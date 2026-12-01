<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClientRequest;
use App\Models\Plan;
use App\Services\ClientOnboardingService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class ClientOnboardingController extends Controller
{
    public function create()
    {
        return view('admin.onboarding.create', ['trialPeriod' => app(\App\Services\FreeTrial::class)->period(), 'plans' => Plan::where('is_active', true)->whereHas('solutions')->with('solutions.commercialSolution')->commercialOrder()->get(), 'sellers' => app(\App\Services\CommercialAcquisition::class)->sellers()]);
    }

    public function store(StoreClientRequest $request, ClientOnboardingService $onboarding)
    {
        try {
            [$organization, $link] = $onboarding->create($request->validated(), $request->user()->id);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['client' => 'El correo o slug ya fue registrado. Revisa la lista de clientes antes de volver a intentar.']);
        }

        $trial = $organization->currentSubscription;
        $request->session()->forget('client_activation_delivery');
        if ($link) {
            $request->session()->put('client_activation_delivery', [
                'url' => Crypt::encryptString($link), 'actor' => $request->user()->id,
                'organization' => $organization->id, 'until' => now()->addMinutes(10)->timestamp,
            ]);
        }
        $notice = $trial?->is_free_trial
            ? ' Prueba gratuita hasta '.$trial->trial_ends_at->timezone(config('acerca.timezone'))->format('d/m/Y H:i').' ('.config('acerca.timezone').'). La cobertura pagada podrá comenzar entonces, sólo con plan elegido y pago confirmado.'
            : '';
        return redirect()->route('admin.organizations.show', $organization)
            ->with('status', ($trial?->is_free_trial ? 'Cliente registrado. Tiene 30 días de prueba gratuita.' : 'Cliente registrado.').$notice)
            ->with('client_activation_confirmation', $link ? $organization->id : null);
    }

    public function activationDelivery(\Illuminate\Http\Request $request, \App\Models\Organization $organization, \App\Services\AccountActivationService $activations)
    {
        \Illuminate\Support\Facades\Gate::authorize('commercial-action', 'admin.clients.store');
        $delivery = $request->session()->get('client_activation_delivery');
        abort_unless($delivery && $delivery['actor'] === $request->user()->id && $delivery['organization'] === $organization->id, 404);
        $headers = ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'];
        $url = Crypt::decryptString($delivery['url']);
        $token = basename(parse_url($url, PHP_URL_PATH));
        $activation = $activations->inspect($token);
        if (now()->timestamp >= $delivery['until'] || ! $activation) {
            $request->session()->forget('client_activation_delivery');
            $message = $activations->unavailableReason($token) === 'used'
                ? 'El cliente ya activó su cuenta. Puede iniciar sesión.'
                : 'El enlace ya no está disponible. Solicita una nueva invitación desde Usuarios si corresponde.';
            return response()->json(['message' => $message], 410, $headers);
        }
        abort_unless($activation->created_by === $request->user()->id && $activation->organization_id === $delivery['organization'], 404);
        $data = ['remaining' => min($delivery['until'], $activation->expires_at->timestamp) - now()->timestamp];
        if ($request->isMethod('post')) {
            $mode = $request->validate(['mode' => 'required|in:qr,copy'])['mode'];
            $data += $mode === 'copy' ? ['url' => $url] : ['qr' => 'data:image/png;base64,'.base64_encode(app(\App\Services\SmartLinkQrService::class)->png($url, highCorrection: true))];
        }
        return response()->json($data, 200, $headers);
    }
}
