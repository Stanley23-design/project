<?php

use Tests\TestCase;

uses(TestCase::class);

it('wires the selected purchase print endpoint and report columns', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/PembelianBarangController.php'));
    $view = file_exists(base_path('resources/views/pembelian-barang/cetak-rekap.blade.php'))
        ? file_get_contents(base_path('resources/views/pembelian-barang/cetak-rekap.blade.php'))
        : '';

    expect($routes)
        ->toContain("PembelianBarangController::class, 'printSelected'")
        ->and($controller)
        ->toContain('public function printSelected(Request $request)')
        ->and($view)
        ->toContain('Rekap Barang Masuk')
        ->toContain('Kode Pembelian')
        ->toContain('Nama Distributor')
        ->toContain('Total Pembelian')
        ->toContain('Status Pembelian')
        ->toContain('Total Pembelian Cash/Lunas')
        ->toContain('Total Pembelian Belum Lunas')
        ->toContain('Total Pembelian Dibatalkan');
});

it('wires a single purchase invoice print view', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/PembelianBarangController.php'));
    $view = file_exists(base_path('resources/views/pembelian-barang/cetak.blade.php'))
        ? file_get_contents(base_path('resources/views/pembelian-barang/cetak.blade.php'))
        : '';

    expect($routes)
        ->toContain("PembelianBarangController::class, 'printSingle'")
        ->and($controller)
        ->toContain('public function printSingle(PembelianBarang $pembelianBarang)')
        ->and($view)
        ->toContain('Nota Barang Masuk')
        ->toContain('Informasi Distributor')
        ->toContain('Grand Total')
        ->toContain('window.print()');
});

it('adds selected-print controls to the purchase recap', function () {
    $source = file_get_contents(base_path('resources/views/pembelian-barang/rekap.blade.php'));

    expect($source)
        ->toContain("route('pembelian_barang.print')")
        ->toContain('name="ids[]"')
        ->toContain('id="select-all"')
        ->toContain('id="print-selected"');
});

it('shows payment settlement status in the purchase recap', function () {
    $source = file_get_contents(base_path('resources/views/pembelian-barang/rekap.blade.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/PembelianBarangController.php'));

    expect($source)
        ->toContain('Status Pelunasan')
        ->toContain('paymentStatus')
        ->and($controller)
        ->toContain("'tblBelibarang.jenisPembayaran'")
        ->toContain("'financialBalance'");
});
