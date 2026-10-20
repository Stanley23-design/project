<?php

use Tests\TestCase;

uses(TestCase::class);

it('renders payment status columns in both sales recap tables', function () {
    $salesView = file_get_contents(base_path('resources/views/penjualan-sales/rekap.blade.php'));
    $officeView = file_get_contents(base_path('resources/views/penjualan-kantor/rekap.blade.php'));

    expect($salesView)
        ->toContain('<th>Status Pelunasan</th>')
        ->toContain('$record->financialBalance?->status')
        ->and($officeView)
        ->toContain('<th>Status Pelunasan</th>')
        ->toContain('$record->financialBalance?->status');
});

it('eager loads payment balances for both sales recaps', function () {
    $salesController = file_get_contents(base_path('app/Http/Controllers/PenjualanSalesController.php'));
    $officeController = file_get_contents(base_path('app/Http/Controllers/PenjualanKantorController.php'));

    expect($salesController)
        ->toContain("'financialBalance'")
        ->and($officeController)->toContain("'financialBalance'");
});

it('keeps the sales name out of the sales recap table while retaining it in the nota data', function () {
    $salesView = file_get_contents(base_path('resources/views/penjualan-sales/rekap.blade.php'));

    expect($salesView)
        ->not->toContain('<th>Sales</th>')
        ->not->toContain('<td>{{ $record->sales->nama_karyawan ?? \'-\' }}</td>')
        ->toContain('colspan="9"')
        ->toContain('route(\'penjualan_sales.show\', $record)');
});
