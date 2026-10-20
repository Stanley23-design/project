<?php

namespace App\Console\Commands;

use App\Services\FinancialBalanceReconciler;
use Illuminate\Console\Command;

class ReconcileFinancialBalancesCommand extends Command
{
    protected $signature = 'financial-balances:reconcile {--repair : Explicitly repair unprotected discrepancies after backup}';

    protected $description = 'Inspect financial balance coverage without changing data; repair only when explicitly requested';

    public function handle(FinancialBalanceReconciler $reconciler): int
    {
        $report = $this->option('repair') ? $reconciler->repair() : $reconciler->inspect();
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $remaining = $report['after'] ?? $report;

        return $remaining['missing'] + $remaining['inconsistent'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
