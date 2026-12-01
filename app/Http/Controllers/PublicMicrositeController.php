<?php

namespace App\Http\Controllers;

use App\Models\Microsite;
use App\Services\PublicServiceUnavailable;
use App\Services\SubscriptionStatusService;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicMicrositeController extends Controller
{
    public function __invoke(string $slug, SubscriptionStatusService $access, PublicServiceUnavailable $unavailable): View|Response
    {
        $microsite = Microsite::with('organization.currentSubscription')->where('slug', $slug)->where('is_active', true)->firstOrFail();
        if (! $access->canUseSolution($microsite->organization, $microsite->kind === 'product' ? 'product-sheets' : 'microsite')) {
            return $unavailable->response();
        }
        $microsite->load(['links' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')]);

        if ($microsite->kind === 'product') {
            $privacyNotice = app(\App\Services\LegalDocumentService::class)->productPrivacyNotice($microsite->organization);
            $canContact = $microsite->organization->is_active && $access->canAcceptLeads($microsite->organization) && $privacyNotice;
            $submissionToken = null;
            if ($canContact) {
                $session = request()->session();
                $submissionToken = $session->get('product_lead.'.$microsite->id) ?? \Illuminate\Support\Str::random(64);
                $session->put('product_lead.'.$microsite->id, $submissionToken);
                $session->put('product_lead_notice.'.$microsite->id, $privacyNotice->noticeEvidence() + ['shown_at' => now()->toIso8601String()]);
            } else {
                request()->session()->forget(['product_lead.'.$microsite->id, 'product_lead_notice.'.$microsite->id]);
            }
            return response()->view('microsites.product', compact('microsite', 'canContact', 'submissionToken', 'privacyNotice'))->header('Cache-Control', 'private, no-store');
        }
        return response()->view('microsites.show', compact('microsite'))->header('Cache-Control', 'private, no-store');
    }
}
