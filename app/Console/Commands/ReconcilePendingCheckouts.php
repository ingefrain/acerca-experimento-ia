<?php

namespace App\Console\Commands;

use App\Billing\PendingCheckoutReconciliation;
use Illuminate\Console\Command;

class ReconcilePendingCheckouts extends Command
{
    protected $signature = 'billing:reconcile-pending-checkouts';

    protected $description = 'Reconcilia en lote Checkout Orders completadas que aún tienen saldo pendiente.';

    public function handle(PendingCheckoutReconciliation $reconciliation): int
    {
        $summary = $reconciliation->run();

        foreach (['candidates', 'reconciled', 'already_reconciled', 'pending', 'ignored', 'failed', 'duration_ms'] as $field) {
            $this->line($field.'='.$summary[$field]);
        }

        return self::SUCCESS;
    }
}
