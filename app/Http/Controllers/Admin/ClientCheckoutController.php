<?php

namespace App\Http\Controllers\Admin;

use App\Billing\BillingFailure;
use App\Billing\BillingOperations;
use App\Billing\ClientCheckoutEligibility;
use App\Billing\ProviderHttpFailure;
use App\Http\Controllers\Controller;
use App\Models\BillingOperation;
use App\Models\Charge;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ClientCheckoutController extends Controller
{
    public function store(
        Request $request,
        Charge $charge,
        OrganizationContext $context,
        ClientCheckoutEligibility $eligibility,
        BillingOperations $operations,
    ) {
        $organization = $context->organization;
        abort_unless($organization && $context->role === 'organization_admin', 403);
        abort_unless($charge->organization_id === $organization->id, 404);

        try {
            $eligibility->ensure($charge, $organization);
            $returnUrl = $this->returnUrl();
            $result = $operations->createCheckoutForCharge($charge, $returnUrl, $request->user());
        } catch (BillingFailure $error) {
            $code = $error instanceof ProviderHttpFailure ? $error->publicCode() : $error->getMessage();
            $logContext = [
                'charge_id' => $charge->id,
                'organization_id' => $organization->id,
                'result' => $code,
            ];
            $operationId = $charge->billingOperations()
                ->where('kind', BillingOperation::KIND_CREATE_CHECKOUT)
                ->latest('created_at')
                ->value('id');
            if (is_string($operationId)) {
                $logContext['operation_id'] = $operationId;
            }
            if ($error instanceof ProviderHttpFailure) {
                $logContext += $error->logContext();
            }
            Log::warning('billing.client_checkout', $logContext);

            $message = $code === 'organization_checkout_blocked'
                ? 'El pago en línea no está disponible para esta cuenta. Contacta a ACERCA.'
                : ($code === 'trial_not_ready_for_checkout'
                    ? 'La contratación podrá pagarse cuando termine tu prueba gratuita.'
                    : 'No fue posible iniciar el pago con Mercado Pago: '.$code.'.');

            throw ValidationException::withMessages(['checkout' => $message]);
        }

        $request->session()->put('client_checkout_charge_id', $charge->id);
        if (($result['operation']->request_data['return_url'] ?? null) !== $returnUrl) {
            // A reusable historical Order can still point to the former /admin callback.
            $request->session()->put('client_checkout_home_relay', true);
        }

        return redirect()->away($result['checkout_url']);
    }

    public function return(Request $request)
    {
        $chargeId = $request->session()->get('client_checkout_charge_id');
        $charge = is_numeric($chargeId)
            ? Charge::with('payments')->find($chargeId)
            : null;
        $confirmed = $charge && $charge->balanceCents() === 0 && $charge->payments->isNotEmpty();

        return view('admin.saas.billing-return', [
            'confirmed' => $confirmed,
            'charge' => $charge,
        ]);
    }

    private function returnUrl(): string
    {
        $configured = config('mercadopago.back_url');
        if (! is_string($configured) || filter_var($configured, FILTER_VALIDATE_URL) === false
            || parse_url($configured, PHP_URL_SCHEME) !== 'https' || parse_url($configured, PHP_URL_USER) !== null
            || parse_url($configured, PHP_URL_PASS) !== null) {
            throw new BillingFailure('https_back_url_required');
        }
        $port = parse_url($configured, PHP_URL_PORT);

        return parse_url($configured, PHP_URL_SCHEME).'://'.parse_url($configured, PHP_URL_HOST)
            .($port ? ':'.$port : '').route('admin.client-checkout.return', absolute: false);
    }
}
