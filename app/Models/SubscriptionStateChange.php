<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LogicException;

class SubscriptionStateChange extends Model
{
    use Concerns\BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function hasCompleteEvidence(): bool
    {
        $metadata = $this->metadata ?? [];

        return ($metadata['version'] ?? null) === 1 && filled($metadata['operation_type'] ?? null)
         && filled($metadata['reason'] ?? null) && is_array($metadata['source'] ?? null)
         && is_array($metadata['before'] ?? null) && is_array($metadata['after'] ?? null)
         && array_key_exists('coverage_start_utc', $metadata) && array_key_exists('coverage_end_utc', $metadata);
    }

    public function evidenceStatus(): string
    {
        return $this->hasCompleteEvidence() ? 'structured' : 'legacy_incomplete';
    }

    protected static function booted(): void
    {
        static::creating(function (self $row) {
            if (! Subscription::whereKey($row->subscription_id)->where('organization_id', $row->organization_id)->exists()) {
                throw ValidationException::withMessages(['subscription_id' => 'El historial debe pertenecer a la organización del contrato.']);
            }
        });
        static::updating(fn () => throw new LogicException('subscription_history_immutable'));
        static::deleting(fn () => throw new LogicException('subscription_history_immutable'));
    }

    public static function snapshot(Subscription $subscription): array
    {
        $values = $subscription->only(['status', 'is_current', 'plan_id', 'billing_mode', 'billing_interval', 'amount', 'currency', 'starts_at', 'paid_through', 'renews_at', 'grace_ends_at', 'trial_ends_at', 'ends_at', 'cancel_at_period_end']);
        foreach ($values as &$value) {
            if ($value instanceof CarbonInterface) {
                $value = $value->copy()->utc()->toISOString();
            }
        }

        return $values;
    }

    public static function evidence(string $operation, ?string $reason, array $source, array $before, array $after, ?CarbonInterface $start = null, ?CarbonInterface $end = null): array
    {
        return ['version' => 1, 'operation_type' => $operation, 'reason' => $reason, 'source' => $source, 'coverage_start_utc' => $start?->copy()->utc()->toISOString(), 'coverage_end_utc' => $end?->copy()->utc()->toISOString(), 'before' => $before, 'after' => $after];
    }
}
