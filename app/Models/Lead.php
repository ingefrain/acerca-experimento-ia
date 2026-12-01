<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    use BelongsToTenant;

    public const SERVICES = [
        'reviews' => 'Reseñas NFC / QR',
        'menu' => 'Menú digital',
        'microsite' => 'Micrositio',
        'appointments' => 'Agenda',
        'website' => 'Página web',
        'whatsapp' => 'WhatsApp',
        'loyalty' => 'Fidelización',
        'products' => 'Fichas de producto',
        'smartlinks' => 'Smartlinks y tarjetas',
        'other' => 'Otro',
    ];

    public const STATUSES = [
        'new' => 'Nuevo',
        'contacted' => 'Contactado',
        'closed' => 'Cerrado',
    ];

    protected $fillable = [
        'organization_id', 'name', 'business_name', 'phone', 'email', 'city', 'interested_service',
        'message', 'source', 'status', 'metadata', 'microsite_id', 'resource_name', 'submission_key',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function microsite() { return $this->belongsTo(Microsite::class); }

    protected static function booted(): void
    {
        static::saving(function (self $lead) {
            if ($lead->microsite_id) {
                abort_unless($lead->organization_id && Microsite::withoutGlobalScope('tenant')
                    ->whereKey($lead->microsite_id)->where('organization_id', $lead->organization_id)->exists(), 422);
            }
        });
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}
