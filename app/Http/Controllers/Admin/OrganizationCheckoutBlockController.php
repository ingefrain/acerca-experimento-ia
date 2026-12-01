<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOrganizationCheckoutBlockRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class OrganizationCheckoutBlockController extends Controller
{
    public function __invoke(UpdateOrganizationCheckoutBlockRequest $request, Organization $organization): RedirectResponse
    {
        $blocked = $request->boolean('mercadopago_checkout_blocked');

        DB::transaction(function () use ($organization, $blocked, $request): void {
            $organization = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();

            if ($organization->mercadopago_checkout_blocked !== $blocked) {
                $organization->forceFill([
                    'mercadopago_checkout_blocked' => $blocked,
                    'mercadopago_checkout_blocked_at' => $blocked ? now() : null,
                    'mercadopago_checkout_blocked_by' => $blocked ? $request->user()->id : null,
                ])->save();
            }
        });

        return redirect()
            ->route('admin.organizations.show', [$organization, 'section' => 'billing'])
            ->with('status', $blocked
                ? 'Los nuevos pagos con Mercado Pago quedaron bloqueados para esta empresa.'
                : 'Los nuevos pagos con Mercado Pago quedaron habilitados para esta empresa.');
    }
}
