<?php

use Tests\TestCase;

uses(TestCase::class);

it('counts Giro clearing only from manually recorded payments on the selected date', function () {
    $source = file_get_contents(base_path('app/DailyClosingCalculator.php'));

    expect($source)
        ->toContain("GiroHoldPayment::with('giroHold.financialBalance')")
        ->toContain("whereBetween('tanggal_pelunasan', [\$periodStart, \$periodEnd])")
        ->not->toContain('clearedGiroBalances(')
        ->not->toContain('clearedGiroHolds(')
        ->not->toContain("where('clearing_date'")
        ->not->toContain("where('due_date'");
});
