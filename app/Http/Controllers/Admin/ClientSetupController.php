<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalPrivacyActionRequest;
use App\Models\Organization;
use App\Services\AgendaTransaction;
use App\Services\OnboardingProgressService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClientSetupController extends Controller
{
    public function verify(LegalPrivacyActionRequest $request, Organization $organization, OnboardingProgressService $progress, AgendaTransaction $transaction)
    {
        $data = $request->validate(['checks' => ['nullable', 'array'], 'checks.*' => ['string', 'distinct', Rule::in(array_keys($progress->verificationLabels($organization)))]]);
        $transaction->run($organization->id, function () use ($request, $organization, $data, $progress) {
            $organization->refresh()->unsetRelation('currentSubscription');
            $allowed = array_keys($progress->verificationLabels($organization));
            $previous = $progress->verifications($organization);
            $subscriptionId = $organization->currentSubscription()->value('id');
            $checks = [];
            foreach (array_intersect($data['checks'] ?? [], $allowed) as $check) {
                $checks[$check] = $previous[$check] ?? ['verified_at' => now()->toIso8601String(), 'verified_by' => $request->user()->id, 'subscription_id' => $subscriptionId];
            }
            $organization->forceFill(['setup_verifications' => $checks, 'setup_completed_at' => null])->save();
        });

        return back()->with('success', 'Verificaciones manuales guardadas.');
    }

    public function complete(Organization $organization, OnboardingProgressService $progress, AgendaTransaction $transaction)
    {
        $transaction->run($organization->id, function () use ($organization, $progress) {
            $organization->refresh()->unsetRelation('currentSubscription');
            if (! $progress->forOrganization($organization)['ready']) {
                throw ValidationException::withMessages(['setup' => 'Completa todos los pasos y verificaciones de las soluciones seleccionadas.']);
            }
            if (! $organization->setup_completed_at) {
                $organization->forceFill(['setup_completed_at' => now()])->save();
            }
        });

        return back()->with('success', 'Configuración finalizada. El cliente está listo para operar.');
    }
}
