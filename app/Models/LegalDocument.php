<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class LegalDocument extends Model
{
    public const TYPES = ['privacy_notice' => 'Aviso de privacidad', 'terms' => 'Términos y condiciones', 'payment_policy' => 'Pagos y renovaciones', 'cancellation_policy' => 'Cancelaciones', 'cookie_policy' => 'Cookies'];

    public const PATHS = ['privacy_notice' => 'privacy', 'terms' => 'terms', 'payment_policy' => 'payments', 'cancellation_policy' => 'cancellations', 'cookie_policy' => 'cookies'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $document) {
            if ($document->getOriginal('published_at') !== null) {
                $changes = array_diff(array_keys($document->getDirty()), ['status', 'updated_at']);
                if ($changes || $document->status !== 'archived') {
                    throw ValidationException::withMessages(['document' => 'Una versión publicada es inmutable. Crea una nueva versión.']);
                }
            }
        });
        static::deleting(fn () => throw ValidationException::withMessages(['document' => 'Conserva el historial legal; archiva el documento.']));
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function isExternal(): bool
    {
        return $this->organization_id && $this->type === 'privacy_notice' && $this->delivery_mode === 'external';
    }

    public function noticeEvidence(): array
    {
        return ['document_id' => $this->id, 'version' => $this->version, 'url' => $this->publicUrl()]
            + ($this->isExternal()
                ? ['delivery_mode' => 'external', 'configuration_sha256' => hash('sha256', $this->external_url)]
                : ['content_sha256' => hash('sha256', $this->content)]);
    }

    public function publicUrl(): string
    {
        if ($this->isExternal()) return $this->external_url;
        return $this->organization_id
            ? route('legal.organization', [$this->organization->slug, self::PATHS[$this->type]])
            : route('legal.global', self::PATHS[$this->type]);
    }
}
