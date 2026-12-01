<?php
namespace App\Http\Controllers;
use App\Http\Requests\StoreProductLeadRequest;
use App\Models\Lead;
use App\Models\Microsite;
use App\Services\SubscriptionStatusService;
use Illuminate\Support\Facades\DB;

class ProductLeadController extends Controller
{
    public function __invoke(StoreProductLeadRequest $request, string $slug, SubscriptionStatusService $access)
    {
        DB::transaction(function () use ($request, $slug, $access) {
            $microsite = Microsite::with('organization.currentSubscription')->where('slug', $slug)
                ->where('kind', 'product')->where('is_active', true)->lockForUpdate()->firstOrFail();
            abort_unless($microsite->organization->is_active && $access->canUseSolution($microsite->organization, 'product-sheets')
                && $access->canAcceptLeads($microsite->organization), 403);
            $privacyNotice = app(\App\Services\LegalDocumentService::class)->productPrivacyNotice($microsite->organization);
            abort_unless($privacyNotice, 403, 'El formulario no está disponible temporalmente.');
            $data = $request->validated();
            $key = hash('sha256', $data['submission_token']);
            if (Lead::where('organization_id', $microsite->organization_id)->where('submission_key', $key)->exists()) return;
            abort_unless(hash_equals((string) $request->session()->get('product_lead.'.$microsite->id, ''), $data['submission_token']), 419);
            $notice = $request->session()->get('product_lead_notice.'.$microsite->id);
            abort_unless(is_array($notice) && ($notice['document_id'] ?? null) === $privacyNotice->id
                && ($notice['version'] ?? null) === $privacyNotice->version
                && ! array_diff_assoc($privacyNotice->noticeEvidence(), $notice), 419);
            Lead::create(['organization_id' => $microsite->organization_id, 'microsite_id' => $microsite->id,
                'resource_name' => $microsite->title, 'submission_key' => $key, 'source' => 'product', 'status' => 'new',
                'name' => $data['name'], 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null,
                'message' => $data['message'] ?? null, 'metadata' => ['privacy_notice' => $notice + [
                    'method' => 'notice_with_submission', 'purpose' => 'respond_to_inquiry',
                    'submitted_at' => now()->toIso8601String()],
                'landing_url' => route('microsites.public', $microsite->slug)]]);
            $request->session()->forget(['product_lead.'.$microsite->id, 'product_lead_notice.'.$microsite->id]);
        });
        return redirect()->to(route('microsites.public', $slug).'#consulta')->with('lead_success', 'Gracias. El negocio recibió tu solicitud.')
            ->header('Cache-Control', 'private, no-store');
    }
}
