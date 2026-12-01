<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalPrivacyActionRequest;
use App\Models\Subscription;
use App\Services\PrivacyAccess;
use App\Services\SubscriptionCancellationService;

class SubscriptionCancellationController extends Controller
{
    public function __invoke(LegalPrivacyActionRequest $request, Subscription $subscription, PrivacyAccess $access, SubscriptionCancellationService $service)
    {
        $access->authorize($subscription->organization);
        $request->validate(['confirm' => ['accepted'], 'paid_through' => ['prohibited'], 'status' => ['prohibited'],
            'ends_at' => ['prohibited'], 'organization_id' => ['prohibited']]);
        $service->cancel($subscription);

        return back()->with('success', 'Cancelación programada. Tu suscripción seguirá activa hasta el final del periodo ya pagado. Después no se renovará.');
    }
}
