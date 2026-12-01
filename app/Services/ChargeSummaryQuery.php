<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;

class ChargeSummaryQuery
{
    public function query(): Builder
    {
        $payments = Payment::select('charge_id')->selectRaw('SUM(amount) AS paid_amount, MAX(paid_at) AS last_payment_at')->groupBy('charge_id');
        $adjustments = \App\Models\ChargeAdjustment::select('charge_id')->selectRaw('SUM(amount) AS adjusted_amount')->groupBy('charge_id');

        return Charge::query()->leftJoinSub($payments, 'receipts', 'receipts.charge_id', '=', 'charges.id')
            ->leftJoinSub($adjustments, 'waivers', 'waivers.charge_id', '=', 'charges.id')
            ->select('charges.*', 'receipts.last_payment_at')
            ->selectRaw('COALESCE(receipts.paid_amount, 0) AS paid_amount')
            ->selectRaw('COALESCE(waivers.adjusted_amount, 0) AS adjusted_amount')
            ->selectRaw("CASE WHEN charges.status = 'cancelled' THEN 0 ELSE charges.amount - COALESCE(receipts.paid_amount, 0) - COALESCE(waivers.adjusted_amount, 0) END AS balance_amount");
    }

    public function filter(Builder $query, ?string $status): void
    {
        $today = now(config('acerca.timezone'))->toDateString();
        if ($status === 'cancelled') {
            $query->where('charges.status', 'cancelled');
        } elseif ($status === 'paid') {
            $query->where('charges.status', '!=', 'cancelled')->whereRaw('charges.amount <= COALESCE(receipts.paid_amount, 0) + COALESCE(waivers.adjusted_amount, 0)');
        } elseif (in_array($status, ['pending', 'partial', 'overdue', 'upcoming'], true)) {
            $this->outstanding($query);
            if ($status === 'overdue') {
                $query->where('charges.due_date', '<', $today);
            } elseif ($status === 'upcoming') {
                $query->whereBetween('charges.due_date', [$today, now(config('acerca.timezone'))->addDays(7)->toDateString()]);
            } elseif ($status === 'partial') {
                $query->where('receipts.paid_amount', '>', 0);
            } else {
                $query->where('charges.due_date', '>=', $today)->whereRaw('COALESCE(receipts.paid_amount, 0) + COALESCE(waivers.adjusted_amount, 0) = 0');
            }
        }
    }

    public function outstanding(Builder $query): void
    {
        $query->where('charges.status', '!=', 'cancelled')->whereRaw('charges.amount > COALESCE(receipts.paid_amount, 0) + COALESCE(waivers.adjusted_amount, 0)');
    }
}
