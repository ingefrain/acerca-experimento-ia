<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeAccessGrant extends Model
{
    public const LABELS = [
        'pending_acceptance' => 'Pendiente de aceptación',
        'active' => 'Activo',
        'historical' => 'Histórico',
        'withdrawn' => 'Retirado',
        'security_revoked' => 'Revocado por seguridad',
    ];

    // Domain service owns mutations. Never mass assign an HTTP payload.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'accepted_revision' => 'integer',
            'accepted_at' => 'immutable_datetime', 'state_changed_at' => 'immutable_datetime'];
    }

    public function organization(): BelongsTo
    {
        // This domain has its own explicit tenant authorization, including for dual-role users.
        return $this->belongsTo(Organization::class)->withoutGlobalScope('tenant');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
