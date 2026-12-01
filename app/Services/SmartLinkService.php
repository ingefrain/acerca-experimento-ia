<?php

namespace App\Services;

use App\Models\SmartLink;
use Illuminate\Http\Request;

class SmartLinkService
{
    public function resolve(string $code, Request $request): SmartLinkResolution
    {
        $smartLink = SmartLink::with('organization.currentSubscription')->where('code', $code)->firstOrFail();

        if (! $smartLink->is_active) {
            return SmartLinkResolution::inactive();
        }

        $source = $request->query('s');
        $available = app(SubscriptionStatusService::class)->canResolveSmartLinks($smartLink->organization);

        $smartLink->analyticsEvents()->create([
            'organization_id' => $smartLink->organization_id,
            'event_type' => 'visit',
            'source' => in_array($source, ['nfc', 'qr'], true) ? $source : null,
            'user_agent' => $request->userAgent(),
            'referrer' => $request->headers->get('referer'),
            'metadata' => $available ? null : ['resolution' => 'temporarily_unavailable'],
        ]);

        return $available ? SmartLinkResolution::available($smartLink->destination_url) : SmartLinkResolution::temporarilyUnavailable();
    }
}
