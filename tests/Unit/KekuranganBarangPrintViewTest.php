<?php

use Tests\TestCase;

uses(TestCase::class);

it('wires selected process print routes for all shortage resolution lists', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/KekuranganBarangController.php'));
    $listView = file_get_contents(base_path('resources/views/kekurangan-barang/process-index.blade.php'));
    $printView = file_exists(base_path('resources/views/kekurangan-barang/cetak-proses.blade.php'))
        ? file_get_contents(base_path('resources/views/kekurangan-barang/cetak-proses.blade.php'))
        : '';

    expect($routes)
        ->toContain("KekuranganBarangController::class, 'printStockReturnsSelected'")
        ->toContain("KekuranganBarangController::class, 'printSalesPenaltiesSelected'")
        ->toContain("KekuranganBarangController::class, 'printOutletSalesSelected'")
        ->and($controller)
        ->toContain('public function printStockReturnsSelected(Request $request)')
        ->toContain('public function printSalesPenaltiesSelected(Request $request)')
        ->toContain('public function printOutletSalesSelected(Request $request)')
        ->and($listView)
        ->toContain('name="ids[]"')
        ->toContain('id="select-all"')
        ->toContain('id="print-selected"')
        ->and($printView)
        ->toContain('Kode Proses')
        ->toContain('Tanggal')
        ->toContain('Total Item')
        ->toContain('Total Harga')
        ->toContain('Nama Sales');
});

it('removes the single-record print button from shortage details', function () {
    $view = file_get_contents(base_path('resources/views/kekurangan-barang/show.blade.php'));

    expect($view)
        ->not->toContain('onclick="window.print()"')
        ->not->toContain('>Cetak<');
});

it('provides an invoice-style print view for a sales penalty detail', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/KekuranganBarangController.php'));
    $detailView = file_get_contents(base_path('resources/views/kekurangan-barang/process-show.blade.php'));
    $printPath = base_path('resources/views/kekurangan-barang/cetak-proses-detail.blade.php');
    $printView = file_exists($printPath) ? file_get_contents($printPath) : '';

    expect($routes)
        ->toContain("KekuranganBarangController::class, 'processPrint'")
        ->and($controller)
        ->toContain('public function processPrint(KekuranganBarangProcess $process)')
        ->and($detailView)
        ->toContain("route('kekurangan_barang.processes.print', \$process)")
        ->and($printView)
        ->toContain('PMD — Penalti Sales')
        ->toContain('Kode Proses')
        ->toContain('Nama Barang')
        ->toContain('Grand Total');
});

it('hides the print button for a barang kembali detail', function () {
    $detailView = file_get_contents(base_path('resources/views/kekurangan-barang/process-show.blade.php'));

    expect($detailView)
        ->toContain('TYPE_RETURN_STOCK')
        ->toContain("\$process->resolution_type !== \\App\\Models\\KekuranganBarangResolution::TYPE_RETURN_STOCK");
});
