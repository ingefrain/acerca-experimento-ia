<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Services\LoyaltyCardPresentation;
use App\Services\OnboardingProgressService;
use App\Services\SubscriptionStatusService;

class PublicLoyaltyController extends Controller
{
    public function __invoke(string $token, SubscriptionStatusService $access, OnboardingProgressService $contracts)
    {
        // The bearer token, never a request organization/customer ID, selects the public resource.
        $customer = preg_match('/\A[0-9a-f]{64}\z/', $token)
            ? LoyaltyCustomer::where('public_token', $token)->where('is_active', true)->first() : null;
        $organization = $customer?->organization;
        $available = $organization && $access->canUsePublicServices($organization)
            && array_key_exists('loyalty', $contracts->contractedSolutions($organization));
        $program = $available ? LoyaltyProgram::where('organization_id', $organization->id)->with('milestones')->first() : null;
        $page = null;
        if ($program) {
            $page = app(LoyaltyCardPresentation::class)->page($customer, $program);
        }

        return response()->view('loyalty.public', compact('page'), $page ? 200 : 404)->withHeaders([
            'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "frame-ancestors 'none'",
        ]);
    }
}
