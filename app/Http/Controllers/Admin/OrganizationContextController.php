<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\InviteCommercialExecutiveRequest;
use App\Models\Organization;
use App\Models\Plan;
use App\Services\AccountActivationService;
use App\Services\ClientBillingPortal;
use App\Services\FreeTrial;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class OrganizationContextController extends Controller
{
    public function inviteExecutive(InviteCommercialExecutiveRequest $request, AccountActivationService $activation)
    {
        [, $link] = $activation->inviteExecutive($request->validated(), $request->user()->id);

        return back()->with('status', 'Invitación de Ejecutivo comercial creada.')
            ->with('activation_link', Crypt::encryptString($link));
    }

    public function switch(Request $request)
    {
        $data = $request->validate(['organization_id' => ['required', 'integer']]);
        abort_if($request->user()->is_super_admin, 403);
        // This one query lists only the caller's active memberships, across contexts.
        $organization = $request->user()->organizations()->withoutGlobalScope('tenant')->wherePivot('is_active', true)->findOrFail($data['organization_id']);
        $request->session()->put('organization_id', $organization->id);

        return redirect()->route('admin.dashboard');
    }

    public function account(Request $request)
    {
        return view('admin.saas.account', ['memberships' => $request->user()->organizations()->withoutGlobalScope('tenant')->wherePivot('is_active', true)->get()]);
    }

    public function selectTrialPlan(Request $request, FreeTrial $trial)
    {
        $context = app(OrganizationContext::class);
        abort_unless($context->organization && $context->role === 'organization_admin', 403);
        $data = $request->validate(['plan_id' => 'required|integer', 'organization_id' => 'prohibited',
            'starts_at' => 'prohibited', 'renews_at' => 'prohibited', 'trial_ends_at' => 'prohibited', 'amount' => 'prohibited',
            'previous_selection_id' => 'nullable|integer', 'change_reason' => 'required_with:previous_selection_id|string|max:500',
            'confirm_replacement' => 'exclude_without:previous_selection_id|required|accepted']);
        $trial->select($context->organization, $data['plan_id'], $data['previous_selection_id'] ?? null, $data['change_reason'] ?? null);

        return back()->with('status', 'Preferencia guardada sin cargos ni checkout. Tu prueba conserva sus fechas y cobertura.');
    }

    private function trialOrganization(): Organization
    {
        $context = app(OrganizationContext::class);
        abort_unless($context->organization && $context->role === 'organization_admin', 403);
        return $context->organization;
    }

    public function reviewTrialOrder()
    {
        $organization = $this->trialOrganization();
        $trial = $organization->subscriptions()->where('is_free_trial', true)->firstOrFail();
        abort_if($trial->trial_ends_at->isFuture(), 422, 'Tu prueba todavía está vigente.');
        $selection = $organization->subscriptions()->with('solutions.commercialSolution')
            ->where('trial_subscription_id', $trial->id)->where('status', '!=', 'cancelled')->firstOrFail();
        abort_if($selection->paid_through, 422, 'La contratación ya está pagada.');
        if (! app(FreeTrial::class)->replaceable($selection)) {
            return redirect()->route('admin.subscription')->with('status', 'Revisa la orden o la operación existente en Cargos antes de generar otra.');
        }
        try {
            $review = app(\App\Services\TrialFirstOrder::class)->quote($selection);
        } catch (\Illuminate\Validation\ValidationException $error) {
            return redirect()->route('admin.subscription')->withErrors($error->errors());
        }
        return view('admin.saas.trial-order', compact('selection', 'review'));
    }

    public function prepareTrialOrder(Request $request, FreeTrial $trial)
    {
        $organization = $this->trialOrganization();
        $data = $request->validate(['selection_id' => 'required|integer', 'quote' => 'required|string|max:30000',
            'confirm_conditions' => 'required|accepted', 'organization_id' => 'prohibited', 'amount' => 'prohibited']);
        $charge = $trial->prepareFirstCharge($organization, (int) $data['selection_id'], $data['quote']);
        return redirect()->route('admin.subscription')->with('status', $charge->status === 'cancelled'
            ? 'Esta orden fue cancelada. Revisa las condiciones antes de solicitar otra.'
            : 'Orden disponible en Cargos. El servicio sólo se activa con un pago confirmado.');
    }

    public function changeTrialOffer(Request $request, FreeTrial $trial)
    {
        $context = app(OrganizationContext::class);
        abort_unless($context->organization && $context->role === 'organization_admin', 403);
        $data = $request->validate(['trial_offer_plan_id' => 'required|integer', 'revision' => 'required|integer|min:1',
            'reason' => 'required|string|max:500', 'confirm' => 'required|accepted', 'organization_id' => 'prohibited',
            'trial_ends_at' => 'prohibited', 'starts_at' => 'prohibited']);
        $trial->changeOffer($context->organization, $data['trial_offer_plan_id'], $data['revision'], $data['reason']);
        return back()->with('status', 'Oferta en evaluación cambiada. El vencimiento y el plan futuro no cambian.');
    }

    public function subscription(ClientBillingPortal $billing)
    {
        $organization = app(OrganizationContext::class)->organization;
        abort_unless($organization, 404);

        return view('admin.saas.subscription', $billing->for($organization) + $this->trialPresentation($organization));
    }

    private function trialPresentation(Organization $organization): array
    {
        $trial = $organization->subscriptions()->where('is_free_trial', true)->first();
        $selected = $trial ? $organization->subscriptions()->with(['plan', 'solutions.commercialSolution'])
            ->where('trial_subscription_id', $trial->id)->where('status', '!=', 'cancelled')->first() : null;
        if ($trial && ! $trial->is_current && ! $selected?->is_current) {
            return ['freeTrial' => null];
        }
        $start = $trial ? ($trial->trial_ends_at->isFuture() ? $trial->trial_ends_at : now()->toImmutable()) : null;
        $replaceable = $trial && $trial->is_current && $selected && app(FreeTrial::class)->replaceable($selected);
        $choices = $trial && (! $selected || $replaceable) ? Plan::with('solutions.commercialSolution')
            ->where('is_active', true)->where('price', '>', 0)->where('currency', 'MXN')
            ->where('billing_interval', 'monthly')->where('slug', '!=', FreeTrial::PLAN)
            ->whereHas('solutions')->commercialOrder()->get() : collect();

        return ['freeTrial' => $trial, 'trialSelection' => $selected, 'trialChoices' => $choices,
            'evaluationChoices' => $trial?->trial_offer_plan_id && $trial->trial_ends_at->isFuture()
                ? Plan::with('solutions.commercialSolution')->where('is_active', true)->where('price', '>', 0)->where('currency', 'MXN')->where('billing_interval', 'monthly')->whereHas('solutions')->commercialOrder()->get() : collect(),
            'trialPaidStart' => $selected?->paid_through ? $selected->starts_at : $start,
            'trialPaidRenewal' => $selected?->paid_through ?? $start?->addMonthNoOverflow(),
            'trialReplaceable' => $replaceable, 'trialCanSelect' => app(OrganizationContext::class)->role === 'organization_admin'];
    }
}
