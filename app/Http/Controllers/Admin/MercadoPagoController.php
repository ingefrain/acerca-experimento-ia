<?php

namespace App\Http\Controllers\Admin;

use App\Billing\BillingEventInbox;
use App\Billing\BillingFailure;
use App\Billing\BillingOperations;
use App\Billing\ProviderScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\StartMercadoPagoRequest;
use App\Models\BillingOperation;
use App\Models\BillingPlanVersion;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MercadoPagoController extends Controller
{
    public function show(Organization $organization, ProviderScope $scope)
    {
        try {
            $scope->organization($organization->id);
        } catch (BillingFailure) {
            abort(403, 'Organización no autorizada para Mercado Pago sandbox.');
        }
        $publicKey = config('mercadopago.public_key');
        abort_unless(is_string($publicKey) && preg_match('/\ATEST-\S+\z/', $publicKey), 503, 'Falta configurar la Public Key de prueba de Mercado Pago.');
        $versions = $scope->query(BillingPlanVersion::with('plan'))->where('is_active', true)->get();
        abort_if($versions->isEmpty(), 409, 'No hay una versión de plan sandbox activa para esta cuenta.');

        return response()->view('admin.saas.mercadopago', [
            'organization' => $organization,
            'versions' => $versions,
            'operations' => $scope->query(BillingOperation::where('organization_id', $organization->id))->latest()->limit(20)->get(),
            'idempotencyKey' => (string) Str::uuid(),
            'publicKey' => $publicKey,
            // Identification documents do not apply to subscriptions in Mexico (MLM).
            'requiresIdentification' => config('mercadopago.site_id') !== 'MLM',
        ])->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }

    public function syncPlan(Request $request, Plan $plan, BillingOperations $operations)
    {
        $request->validate(['trial' => ['nullable', 'boolean']]);

        return $this->run(fn () => $operations->syncPlan($plan, $request->boolean('trial')));
    }

    public function start(StartMercadoPagoRequest $request, Organization $organization, BillingOperations $operations)
    {
        $data = $request->validated();
        $version = BillingPlanVersion::findOrFail($data['billing_plan_version_id']);

        return $this->run(fn () => $operations->start($organization, $version, $data['payer_email'], $data['card_token_id'], $data['idempotency_key']));
    }

    public function cancel(Subscription $subscription, BillingOperations $operations)
    {
        return $this->run(fn () => $operations->cancel($subscription));
    }

    public function sync(BillingOperation $operation, ProviderScope $scope, BillingEventInbox $inbox)
    {
        return $this->run(function () use ($operation, $scope, $inbox) {
            $scope->assertModel($operation);
            $scope->organization($operation->organization_id);
            if ($operation->kind !== 'create_subscription' || ! $operation->provider_resource_id) {
                throw new BillingFailure('remote_subscription_required');
            }
            [$sync, $event] = DB::transaction(function () use ($operation, $scope, $inbox) {
                $id = (string) Str::uuid();
                $sync = BillingOperation::create($scope->attributes() + ['id' => $id, 'organization_id' => $operation->organization_id,
                    'subscription_id' => $operation->subscription_id, 'kind' => 'sync_subscription', 'idempotency_key' => $id,
                    'provider_resource_id' => $operation->provider_resource_id, 'request_data' => []]);
                $event = $inbox->receive('subscription_preapproval', $operation->provider_resource_id, 'sync:'.$id, action: 'local.sync');
                $event->update(['payload' => $event->payload + ['operation_id' => $id]]);

                return [$sync, $event];
            });
            $inbox->dispatch($event);

            return $sync;
        });
    }

    private function run(callable $callback)
    {
        try {
            $operation = $callback();

            return back()->with('status', 'Operación Mercado Pago: '.$operation->status.' · '.$operation->id);
        } catch (BillingFailure $error) {
            // ValidationException honors the global dontFlash list for transient card tokens.
            throw ValidationException::withMessages(['mercadopago' => 'Mercado Pago: '.$error->getMessage().'. Revisa la configuración o la operación antes de reintentar.']);
        }
    }
}
