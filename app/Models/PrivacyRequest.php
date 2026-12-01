<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrivacyRequest extends Model
{
    public const TYPES = ['access' => 'Acceso', 'rectification' => 'Rectificación', 'cancellation' => 'Cancelación de datos personales', 'opposition' => 'Oposición'];

    public const STATUSES = ['received' => 'Recibida', 'identity_verification' => 'Verificación de identidad', 'in_review' => 'En revisión', 'approved' => 'Aprobada', 'partially_approved' => 'Parcialmente aprobada', 'rejected' => 'Rechazada', 'completed' => 'Completada'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requested_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }
}
