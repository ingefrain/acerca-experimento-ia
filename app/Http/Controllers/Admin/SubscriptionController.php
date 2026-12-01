<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSubscriptionRequest;
use App\Http\Requests\UpdateSubscriptionRequest;
use App\Http\Requests\ReactivateManualSubscriptionRequest;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\BillingService;
use App\Services\ManualSubscriptionReactivationService;

class SubscriptionController extends Controller
{
    public function permanentDemo(\Illuminate\Http\Request $request, Organization $organization, \App\Services\PermanentDemo $demo)
    {
        abort_unless($demo->available() && $request->user()->is_super_admin
            && $request->getHost() === strtolower((string) parse_url(config('app.url'), PHP_URL_HOST)), 403);
        $demo->convert($organization, $request->user());
        return back()->with('status', 'Cuenta convertida a demo permanente sin cargos. Datos e historial conservados.');
    }

    public function changeTrialOffer(\Illuminate\Http\Request $request, Organization $organization, \App\Services\FreeTrial $trial)
    {
        abort_unless($request->user()->can('commercial-action', 'admin.subscriptions.trial-offer'), 403);
        $data = $request->validate(['trial_offer_plan_id' => 'required|integer', 'revision' => 'required|integer|min:1',
            'reason' => 'required|string|max:500', 'confirm' => 'required|accepted']);
        $trial->changeOffer($organization, $data['trial_offer_plan_id'], $data['revision'], $data['reason']);
        return back()->with('status', 'Oferta de prueba cambiada; fechas y contratación futura conservadas.');
    }

    public function store(StoreSubscriptionRequest $request, Organization $organization, BillingService $billing)
    {
        $data = $request->validated();
        $subscription = $billing->subscribe($organization, $data);

        return back()->with('status', $subscription->trial_subscription_id
            ? 'Plan futuro seleccionado. La prueba conserva sus fechas y capacidades; sólo se guarda la preferencia, sin cargos ni checkout.'
            : 'Suscripción vigente asignada. Se conserva el historial.');
    }

    public function update(UpdateSubscriptionRequest $request, Subscription $subscription, BillingService $billing)
    {
        $data = $request->validated();
        $billing->updateSubscription($subscription, $data);

        return back()->with('status', 'Estado comercial actualizado.');
    }

    public function reactivate(
        ReactivateManualSubscriptionRequest $request,
        Organization $organization,
        ManualSubscriptionReactivationService $reactivation,
    )
    {
        abort_unless($request->user()->is_super_admin, 403);
        $result = $reactivation->reactivate($organization, $request->user()->id, $request->validated('reason'));

        return back()->with('status', 'Suscripción reactivada hasta '.$result['paid_through']->setTimezone(config('acerca.timezone'))->format('d/m/Y').'. No se generó ningún cargo.');
    }
}
