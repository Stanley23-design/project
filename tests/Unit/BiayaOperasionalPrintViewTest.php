<?php

use Tests\TestCase;

uses(TestCase::class);

it('wires selected printing for the Biaya Operasional recap', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/BiayaOperasionalController.php'));
    $list = file_get_contents(base_path('resources/views/biaya-operasional/index.blade.php'));
    $print = file_exists(base_path('resources/views/biaya-operasional/cetak-rekap.blade.php'))
        ? file_get_contents(base_path('resources/views/biaya-operasional/cetak-rekap.blade.php'))
        : '';

    expect($routes)
        ->toContain("BiayaOperasionalController::class, 'printSelected'")
        ->and($controller)
        ->toContain('public function printSelected(Request $request)')
        ->and($list)
        ->toContain('name="ids[]"')
        ->toContain('id="operational-cost-select-all"')
        ->toContain('id="operational-cost-print-selected"')
        ->and($print)
        ->toContain('Rekap Biaya Operasional')
        ->toContain('Kode Barang Keluar')
        ->toContain('Tanggal')
        ->toContain('Wilayah')
        ->toContain('Total Biaya')
        ->toContain('Grand Total')
        ->toContain('window.print()');
});
