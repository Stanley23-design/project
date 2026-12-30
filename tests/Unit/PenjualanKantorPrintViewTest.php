<?php

use Tests\TestCase;

uses(TestCase::class);

it('wires the selected office-sale print endpoint and report columns', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/PenjualanKantorController.php'));
    $view = file_exists(base_path('resources/views/penjualan-kantor/cetak-rekap.blade.php'))
        ? file_get_contents(base_path('resources/views/penjualan-kantor/cetak-rekap.blade.php'))
        : '';

    expect($routes)
        ->toContain("PenjualanKantorController::class, 'printSelected'")
        ->and($controller)
        ->toContain('public function printSelected(Request $request)')
        ->and($view)
        ->toContain('Rekap Penjualan Kantor')
        ->toContain('No Faktur')
        ->toContain('Outlet / Wilayah')
        ->toContain('Jenis Pembayaran')
        ->toContain('Total Penjualan Cash/Lunas')
        ->toContain('Total Penjualan Belum Lunas')
        ->toContain('Total Penjualan Dibatalkan')
        ->not->toContain('Total Penjualan Giro');
});

it('adds selected-print controls to the office-sale recap', function () {
    $source = file_get_contents(base_path('resources/views/penjualan-kantor/rekap.blade.php'));

    expect($source)
        ->toContain("route('penjualan_kantor.print')")
        ->toContain('name="ids[]"')
        ->toContain('id="select-all"')
        ->toContain('id="print-selected"');
});

it('wires a single office-sale invoice print view', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/PenjualanKantorController.php'));
    $view = file_exists(base_path('resources/views/penjualan-kantor/cetak.blade.php'))
        ? file_get_contents(base_path('resources/views/penjualan-kantor/cetak.blade.php'))
        : '';

    expect($routes)
        ->toContain("PenjualanKantorController::class, 'printSingle'")
        ->and($controller)
        ->toContain('public function printSingle(PenjualanKantor $penjualanKantor)')
        ->and($view)
        ->toContain('Nota Penjualan Kantor')
        ->toContain('Detail Barang')
        ->toContain('Informasi Transaksi')
        ->toContain('Metode:')
        ->toContain('Status:')
        ->toContain('Grand Total')
        ->toContain('window.print()');
});
