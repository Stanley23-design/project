<?php

use Tests\TestCase;

uses(TestCase::class);

it('tracks transfer sales separately as bank fresh money', function () {
    $calculator = file_get_contents(base_path('app/DailyClosingCalculator.php'));
    $view = file_get_contents(base_path('resources/views/daily-closing.blade.php'));

    expect($calculator)
        ->toContain("'fresh_money_bank' => \$bankFreshMoney")
        ->toContain('isTransfer(')
        ->and($view)
        ->toContain('Fresh Money Bank')
        ->toContain("\$summary['fresh_money_bank']");
});

it('excludes transfer sales from the original fresh money total', function () {
    $calculator = file_get_contents(base_path('app/DailyClosingCalculator.php'));

    expect($calculator)
        ->toContain('$freshMoneySalesAmount = $salesCashAmount - $bankSalesAmount')
        ->toContain('$bankFreshMoney = $bankSalesAmount + $bankSettlementTransferAmount + $bankClearedGiroAmount')
        ->toContain('$totalInflow = $freshMoneySalesAmount');
});
