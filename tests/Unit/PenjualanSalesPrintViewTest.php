<?php

use Tests\TestCase;

uses(TestCase::class);

it('wires the selected sales print endpoint and report columns', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/PenjualanSalesController.php'));
    $view = file_exists(base_path('resources/views/penjualan-sales/cetak-rekap.blade.php'))
        ? file_get_contents(base_path('resources/views/penjualan-sales/cetak-rekap.blade.php'))
        : '';

    expect($routes)
        ->toContain("PenjualanSalesController::class, 'printSelected'")
        ->and($controller)
        ->toContain('public function printSelected(Request $request)')
        ->and($view)
        ->toContain('Rekap Penjualan Sales')
        ->toContain('No Faktur')
        ->toContain('Outlet / Wilayah')
        ->toContain('Jenis Bayar')
        ->toContain('Total Bayar');
});

it('adds selected-print controls to the sales recap', function () {
    $source = file_get_contents(base_path('resources/views/penjualan-sales/rekap.blade.php'));

    expect($source)
        ->toContain("route('penjualan_sales.print')")
        ->toContain('name="ids[]"')
        ->toContain('id="select-all"')
        ->toContain('id="print-selected"');
});

it('wires a single sales invoice print view', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/PenjualanSalesController.php'));
    $view = file_exists(base_path('resources/views/penjualan-sales/cetak.blade.php'))
        ? file_get_contents(base_path('resources/views/penjualan-sales/cetak.blade.php'))
        : '';

    expect($routes)
        ->toContain("PenjualanSalesController::class, 'printSingle'")
        ->and($controller)
        ->toContain('public function printSingle(PenjualanSales $penjualanSales)')
        ->and($view)
        ->toContain('Nota Penjualan Sales')
        ->toContain('Detail Barang')
        ->toContain('Informasi Transaksi')
        ->toContain('Metode:')
        ->toContain('Status:')
        ->toContain('Grand Total')
        ->toContain('window.print()');
});
