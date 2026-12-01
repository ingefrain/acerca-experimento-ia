<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyVisitRequest extends Model
{
    use BelongsToTenant;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const EXPIRED = 'expired';

    // State changes belong to LoyaltyVisitRequests, never request mass assignment.
    protected $guarded = ['*'];

    protected $hidden = ['visit_key'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCustomer::class, 'loyalty_customer_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(LoyaltyVisit::class, 'loyalty_visit_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
