<?php

namespace App\Services;

use App\Models\LoyaltyProgram;
use App\Models\LoyaltySelfServicePortal;

class LoyaltySelfServiceAccess
{
    private const PRIVACY_NOTICE_REQUIREMENT = 'Crear y publicar el aviso de privacidad vigente del negocio';

    public function available(string $code): ?LoyaltySelfServicePortal
    {
        if (! preg_match('/\A[0-9a-f]{48}\z/', $code)) {
            return null;
        }
        $portal = LoyaltySelfServicePortal::where('code', $code)->where('is_enabled', true)->first();
        if (! $portal || collect($this->requirements($portal->organization))->contains('done', false)) {
            return null;
        }

        return $portal;
    }

    public function requirements(\App\Models\Organization $organization): array
    {
        return [
            ['label' => 'Organización activa', 'done' => (bool) $organization->is_active],
            ['label' => 'Contrato vigente con Fidelización y capacidad definida', 'done' => app(SubscriptionStatusService::class)->canWrite($organization)
                && array_key_exists('loyalty', app(OnboardingProgressService::class)->contractedSolutions($organization))
                && (bool) app(LoyaltyCommercial::class)->profile($organization)['tier']],
            ['label' => 'Guardar el programa de Fidelización', 'done' => LoyaltyProgram::where('organization_id', $organization->id)->exists()],
            ['label' => self::PRIVACY_NOTICE_REQUIREMENT, 'done' => (bool) app(LegalDocumentService::class)->productPrivacyNotice($organization)],
        ];
    }

    public function unavailability(\App\Models\Organization $organization, ?LoyaltySelfServicePortal $portal): array
    {
        $pending = collect($this->requirements($organization))->firstWhere('done', false);
        if ($pending) {
            if ($pending['label'] === self::PRIVACY_NOTICE_REQUIREMENT) {
                return ['key' => 'privacy_notice', 'message' => 'El portal no está disponible porque el aviso de privacidad todavía no ha sido publicado.'];
            }

            if ($pending['label'] === 'Guardar el programa de Fidelización') {
                return ['key' => 'program', 'message' => 'El portal no está disponible porque falta guardar el programa de Fidelización.'];
            }

            return ['key' => 'requirement', 'message' => 'El portal no está disponible porque falta completar este requisito: '.$pending['label'].'.'];
        }

        if (! $portal) {
            return ['key' => 'portal_setup', 'message' => 'El portal todavía no se ha configurado.'];
        }

        if (! $portal->is_enabled) {
            return ['key' => 'portal_disabled', 'message' => 'El portal está deshabilitado.'];
        }

        return ['key' => 'unknown', 'message' => 'El portal no está disponible en este momento.'];
    }

    public function enable(\App\Models\Organization $organization): ?LoyaltySelfServicePortal
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($organization) {
            $organization = \App\Models\Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $pending = collect($this->requirements($organization))->take(2)->where('done', false);
            if ($pending->isNotEmpty()) {
                return null;
            }
            $portal = LoyaltySelfServicePortal::firstOrCreate(['organization_id' => $organization->id]);
            if (! $portal->is_enabled) $portal->update(['is_enabled' => true]);
            return $portal;
        }, 3);
    }

    public function welcome(string $code): ?array
    {
        $portal = $this->available($code);
        if (! $portal) {
            return null;
        }
        $organization = $portal->organization;
        $program = $organization->loyaltyProgram;
        $notice = app(LegalDocumentService::class)->productPrivacyNotice($organization);

        // Presentation only: no consumer, contract, token or administrative identifiers.
        return ['business' => $organization->name, 'program' => $program->name,
            'privacy_url' => $notice->publicUrl()];
    }
}
