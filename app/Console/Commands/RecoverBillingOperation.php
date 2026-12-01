<?php

namespace App\Console\Commands;

use App\Billing\BillingFailure;
use App\Billing\BillingOperations;
use App\Models\BillingOperation;
use Illuminate\Console\Command;

class RecoverBillingOperation extends Command
{
    protected $signature = 'billing:recover-operation {operation} {resource}';

    protected $description = 'Recupera una creación incierta consultando un ID remoto previamente identificado; no repite el POST.';

    public function handle(BillingOperations $operations): int
    {
        $operation = BillingOperation::withoutGlobalScopes()->findOrFail($this->argument('operation'));
        try {
            $operations->recover($operation, $this->argument('resource'));
            $this->info('Referencia verificada y operación recuperada.');

            return self::SUCCESS;
        } catch (BillingFailure $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
