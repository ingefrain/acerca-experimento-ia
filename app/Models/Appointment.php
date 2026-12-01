<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appointment extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['pending' => 'Pendiente', 'confirmed' => 'Confirmada', 'cancelled' => 'Cancelada', 'completed' => 'Completada', 'no_show' => 'No asistió'];

    public const BLOCKING_STATUSES = ['pending', 'confirmed'];

    // Ephemeral secret, delivered only through the existing encrypted notification queue.
    public ?string $customerConfirmationToken = null;

    protected $hidden = ['confirmation_token_hash'];

    protected $fillable = ['organization_id', 'branch_id', 'service_id', 'staff_member_id', 'customer_name', 'customer_phone', 'customer_email', 'starts_at', 'ends_at', 'duration_minutes', 'status', 'source', 'notes', 'public_reference'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'duration_minutes' => 'integer',
            'requires_customer_confirmation' => 'boolean', 'customer_confirmed_at' => 'immutable_datetime'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
