<?php

use Tests\TestCase;

uses(TestCase::class);

it('does not include bonus values in Fresh Money inflow or outflow', function () {
    $calculator = file_get_contents(base_path('app/DailyClosingCalculator.php'));
    $view = file_get_contents(base_path('resources/views/daily-closing.blade.php'));

    expect($calculator)
        ->not->toContain('            + $purchaseBonusAmount')
        ->not->toContain('            + $salesBonusAmount')
        ->toContain("'purchase_bonus_value',")
        ->toContain("'sales_bonus_value',");

    expect($view)
        ->toContain('Bonus Barang Masuk (Informasi)')
        ->toContain('Bonus Penjualan Kantor / Sales (Informasi)')
        ->toContain('tidak masuk Fresh Money');
});

it('keeps damaged-return losses informational and outside Fresh Money outflow', function () {
    $calculator = file_get_contents(base_path('app/DailyClosingCalculator.php'));
    $view = file_get_contents(base_path('resources/views/daily-closing.blade.php'));
    $recap = file_get_contents(base_path('resources/views/daily-closing-rekap.blade.php'));

    expect($calculator)
        ->not->toContain('            + $returDamageLossAmount')
        ->toContain("'affects_fresh_money' => false")
        ->toContain("'information_only' => [\n                        'purchases_credit_giro',\n                        'sales_credit_giro',\n                        'retur_damage_loss',");

    expect($view)
        ->toContain('Pemutihan / Barang Rusak (Informasi)')
        ->toContain('tidak memengaruhi Fresh Money')
        ->toContain('Pemutihan / Barang Rusak (Informasi saja)')
        ->not->toContain('<div class="closing-calc-row text-danger"><span>Pemutihan / Barang Rusak</span>');

    expect($recap)
        ->toContain('Pemutihan (Informasi)')
        ->toContain('$returDamageLoss = (int) ($record->retur_damage_loss ?? 0);')
        ->not->toContain('+ $returDamageLoss;');
});
