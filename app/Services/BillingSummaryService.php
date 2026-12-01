<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Organization;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BillingSummaryService
{
    public function metrics(): array
    {
        $start = CarbonImmutable::now(config('acerca.timezone'))->startOfMonth();
        $today = now(config('acerca.timezone'))->toDateString();
        $payments = Payment::where('paid_at', '>=', $start->subMonth()->utc())->where('paid_at', '<', $start->addMonth()->utc())
            ->selectRaw('COALESCE(SUM(CASE WHEN paid_at >= ? THEN amount ELSE 0 END), 0) AS income,
                COALESCE(SUM(CASE WHEN paid_at < ? THEN amount ELSE 0 END), 0) AS previous_income,
                COUNT(CASE WHEN paid_at >= ? THEN 1 END) AS payments', [$start->utc(), $start->utc(), $start->utc()])->first();
        $charges = DB::query()->fromSub(app(ChargeSummaryQuery::class)->query(), 'balances')
            ->selectRaw('COALESCE(SUM(balance_amount), 0) AS balance,
                COALESCE(SUM(CASE WHEN due_date < ? THEN balance_amount ELSE 0 END), 0) AS overdue,
                COUNT(CASE WHEN balance_amount > 0 THEN 1 END) AS pending_count,
                COUNT(CASE WHEN balance_amount > 0 AND due_date < ? THEN 1 END) AS overdue_count,
                COUNT(CASE WHEN balance_amount > 0 AND due_date BETWEEN ? AND ? THEN 1 END) AS upcoming',
                [$today, $today, $today, now(config('acerca.timezone'))->addDays(7)->toDateString()])->first();
        $issued = Charge::where('created_at', '>=', $start->utc())->where('created_at', '<', $start->addMonth()->utc())->where('status', '!=', 'cancelled')->sum('amount');

        return [
            'active_clients' => Organization::where('is_active', true)->count(),
            'renewals' => app(ClientOperationsQuery::class)->due(app(ClientOperationsQuery::class)->commercial(), 7)->count(),
            'income' => $this->cents($payments->income), 'previous_income' => $this->cents($payments->previous_income),
            'issued' => $this->cents($issued), 'payments' => (int) $payments->payments,
            'balance' => $this->cents($charges->balance), 'overdue' => $this->cents($charges->overdue),
            'pending_count' => (int) $charges->pending_count, 'overdue_count' => (int) $charges->overdue_count,
            'upcoming' => (int) $charges->upcoming,
        ];
    }

    private function cents($amount): int
    {
        // PostgreSQL SUM uses decimals. Normalize SQLite's numeric representation to two decimals.
        return Money::cents(number_format((float) $amount, 2, '.', ''));
    }
}
