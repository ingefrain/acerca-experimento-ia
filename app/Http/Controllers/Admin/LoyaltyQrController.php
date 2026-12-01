<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoyaltySelfServicePortal;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Services\LoyaltySelfServiceAccess;
use App\Services\SmartLinkQrService;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LoyaltyQrController extends Controller
{
    private function context(Request $request): array
    {
        Gate::authorize('create', LoyaltyVisit::class);
        $data = $request->validate(['organization_id' => ['nullable', 'integer', 'min:1']]);
        $organization = app(OrganizationContext::class)->organization;
        if ($request->user()->is_super_admin) {
            $organization = isset($data['organization_id']) ? Organization::findOrFail($data['organization_id']) : null;
        } else {
            abort_unless($organization && (!isset($data['organization_id']) || (int) $data['organization_id'] === $organization->id), 403);
        }
        abort_unless($organization, 404);
        $candidate = LoyaltySelfServicePortal::where('organization_id', $organization->id)->first();
        $access = app(LoyaltySelfServiceAccess::class);
        $available = $candidate && $access->available($candidate->code);
        $portalIssue = $available ? null : $access->unavailability($organization, $candidate);
        $canManagePrivacy = app(\App\Services\PrivacyAccess::class)->canManage($organization);

        return [$organization, $available ? $candidate : null, $portalIssue, $canManagePrivacy];
    }

    private function headers(): array
    {
        return ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'self'; style-src 'self'; img-src 'self'; base-uri 'none'; frame-ancestors 'none'"];
    }

    public function show(Request $request)
    {
        [$organization, $portal, $portalIssue, $canManagePrivacy] = $this->context($request);
        $url = $portal ? route('loyalty.portal', $portal->code) : null;
        $localOnly = $url && in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1', '[::1]'], true);

        return response()->view('admin.loyalty.qr', compact('organization', 'portal', 'portalIssue', 'canManagePrivacy', 'url', 'localOnly'), $portal ? 200 : 404)->withHeaders($this->headers());
    }

    public function pending(Request $request)
    {
        [$organization] = $this->context($request);
        $now = now();
        $visits = \App\Models\LoyaltyVisitRequest::where('organization_id', $organization->id)
            ->where('status', 'pending')->where('expires_at', '>', $now)->count();
        $bindings = Gate::allows('create', \App\Models\LoyaltyCustomer::class)
            ? \App\Models\LoyaltyBinding::where('organization_id', $organization->id)
                ->where('status', 'pending')->where('expires_at', '>', $now)->count() : 0;

        return response()->json(['visits' => $visits, 'bindings' => $bindings, 'count' => $visits + $bindings, 'pending_ids' => app(\App\Services\LoyaltyPendingRequests::class)->ids($organization->id)])->withHeaders($this->headers());
    }

    public function image(Request $request, SmartLinkQrService $qr)
    {
        [$organization, $portal] = $this->context($request);
        abort_unless($portal, 404);

        $data = $request->validate(['download' => ['nullable', 'boolean']]);
        $url = route('loyalty.portal', $portal->code);
        $download = (bool) ($data['download'] ?? false);
        $png = $download ? $qr->png($url, forPrint: true) : $qr->png($url);
        $headers = ['Content-Type' => 'image/png'] + $this->headers();
        if ($download) {
            $slug = substr(\Illuminate\Support\Str::slug($organization->name), 0, 80) ?: 'negocio';
            $headers['Content-Disposition'] = 'attachment; filename="fidelizacion-'.$slug.'.png"';
        }

        return response($png, 200, $headers);
    }
}
