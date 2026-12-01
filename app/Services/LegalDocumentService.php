<?php

namespace App\Services;

use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LegalDocumentService
{
    public function productPrivacyNotice(Organization $organization): ?LegalDocument
    {
        $document = $this->current('privacy_notice', $organization);

        // The global fallback is not the receiving business's privacy notice.
        return $document && $document->organization_id === $organization->id
            && ($document->isExternal() ? \App\Support\PublicHttpsUrl::valid($document->external_url) : trim($document->content) !== '') && trim($document->responsible_name ?? '') !== ''
            && filter_var($document->privacy_email, FILTER_VALIDATE_EMAIL)
            ? $document : null;
    }

    public function current(string $type, ?Organization $organization = null): ?LegalDocument
    {
        $query = LegalDocument::where('type', $type)->where('status', 'published')
            ->where('effective_at', '<=', now())->orderByDesc('effective_at')->orderByDesc('version');

        return ($organization ? (clone $query)->where('organization_id', $organization->id)->first() : null)
            ?? $query->whereNull('organization_id')->first();
    }

    public function documents(?Organization $organization = null): array
    {
        return collect(array_keys(LegalDocument::TYPES))->mapWithKeys(fn ($type) => [$type => $this->current($type, $organization)])->all();
    }

    public function create(array $data, User $author, ?Organization $organization = null): LegalDocument
    {
        return DB::transaction(function () use ($data, $author, $organization) {
            if ($organization && ($data['type'] ?? null) === 'privacy_notice') {
                Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
                $data['version'] = (LegalDocument::where('organization_id', $organization->id)->where('type', 'privacy_notice')->max('version') ?? 0) + 1;
                $data['content'] = ($data['delivery_mode'] ?? 'internal') === 'external' ? '' : $data['content'];
            }
            return LegalDocument::create(collect($data)->only(['type', 'title', 'version', 'content', 'effective_at', 'external_url', 'responsible_name', 'privacy_email', 'delivery_mode'])->all() + [
                'organization_id' => $organization?->id, 'scope_key' => $organization ? 'organization:'.$organization->id : 'global',
                'created_by' => $author->id, 'status' => 'draft',
            ]);
        });
    }

    public function updateDraft(LegalDocument $document, array $data): void
    {
        DB::transaction(function () use ($document, $data) {
            $document = LegalDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($document->status !== 'draft') {
                throw ValidationException::withMessages(['document' => 'Sólo puedes editar borradores. Crea una nueva versión del documento publicado.']);
            }
            if ($document->organization_id && $document->type === 'privacy_notice') {
                unset($data['version']);
                $data['content'] = ($data['delivery_mode'] ?? 'internal') === 'external' ? '' : $data['content'];
            }
            $document->update(collect($data)->only(['type', 'title', 'version', 'content', 'effective_at', 'external_url', 'responsible_name', 'privacy_email', 'delivery_mode'])->all());
        });
    }

    public function publish(LegalDocument $document): void
    {
        DB::transaction(function () use ($document) {
            $document = LegalDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($document->status === 'published') {
                return;
            }
            if ($document->status !== 'draft') {
                throw ValidationException::withMessages(['document' => 'Sólo se puede publicar un borrador.']);
            }
            $document->update(['status' => 'published', 'published_at' => now()]);
        });
    }

    public function record(LegalDocument $document, User $user, ?Organization $organization, string $kind, string $source, ?string $purpose = null): LegalAcceptance
    {
        if (! $user->is_active || ($organization && ! $user->is_super_admin && ! $user->organizations()->whereKey($organization->id)->wherePivot('is_active', true)->exists())
            || ! in_array($kind, LegalAcceptance::KINDS, true) || ! in_array($source, ['privacy_center', 'activation', 'booking', 'contact', 'checkout'], true)
            || ($document->organization_id && $document->organization_id !== $organization?->id)
            || $this->current($document->type, $organization)?->id !== $document->id
            || ($kind === 'contractual_acceptance' && $document->type !== 'terms')
            || ($kind === 'specific_consent' && ! in_array($purpose, ['optional_contact'], true))) {
            throw ValidationException::withMessages(['document' => 'Documento o finalidad no disponible para este registro.']);
        }

        return DB::transaction(function () use ($document, $user, $organization, $kind, $source, $purpose) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            return LegalAcceptance::firstOrCreate(['user_id' => $user->id, 'organization_id' => $organization?->id,
                'document_id' => $document->id, 'kind' => $kind, 'source' => $source], [
                    'occurred_at' => now(), 'accepted_at' => $kind === 'shown' ? null : now(),
                    'metadata' => $kind === 'specific_consent' ? ['purpose' => $purpose] : null,
                ]);
        });
    }
}
