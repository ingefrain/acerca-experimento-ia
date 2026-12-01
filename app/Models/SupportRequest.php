<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SupportRequest extends Model
{
    use BelongsToTenant;

    public const TYPES = ['question' => 'Duda', 'problem' => 'Reportar problema', 'suggestion' => 'Sugerencia', 'complaint' => 'Queja'];

    public const AREAS = ['system' => 'Operación del sistema', 'appointments' => 'Agenda', 'loyalty' => 'Fidelización', 'microsites' => 'Micrositios y enlaces', 'products' => 'Menús y productos', 'billing' => 'Facturación y pagos', 'account' => 'Mi cuenta y acceso', 'other' => 'Otro'];

    public const STATUSES = ['open' => 'Abierta', 'in_progress' => 'En atención', 'resolved' => 'Resuelta'];

    protected $guarded = ['id'];

    protected $hidden = ['submission_key'];

    protected function casts(): array
    {
        return ['commercial_context' => 'array', 'status_changed_at' => 'immutable_datetime'];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
