<?php

use Tests\TestCase;

uses(TestCase::class);

it('wires multiple expense printing and the requested report columns', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/BiayaPengeluaranController.php'));
    $list = file_get_contents(base_path('resources/views/biaya-pengeluaran/index.blade.php'));
    $print = file_get_contents(base_path('resources/views/biaya-pengeluaran/cetak-terpilih.blade.php'));
    $duplicateRecapView = base_path('resources/views/biaya-pengeluaran/rekap.blade.php');

    expect($routes)
        ->toContain("BiayaPengeluaranController::class, 'printSelected'")
        ->and($controller)
        ->toContain('public function printSelected(Request $request)')
        ->toContain("'from_date' => \$validated['from_date'] ?? null")
        ->toContain("'to_date' => \$validated['to_date'] ?? null")
        ->and($list)
        ->toContain('name="ids[]"')
        ->toContain('id="expense-list-select-all"')
        ->toContain('id="expense-list-print-selected"')
        ->and($print)
        ->toContain('Biaya Pengeluaran')
        ->toContain('Kode Biaya Pengeluaran')
        ->toContain('Total Biaya')
        ->toContain('Grand Total')
        ->toContain('Semua tanggal')
        ->and(file_exists($duplicateRecapView))->toBeFalse();
});

it('removes the duplicate expense recap page', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/BiayaPengeluaranController.php'));
    $list = file_get_contents(base_path('resources/views/biaya-pengeluaran/index.blade.php'));

    expect($routes)
        ->not->toContain("BiayaPengeluaranController::class, 'rekap'")
        ->not->toContain("BiayaPengeluaranController::class, 'cetakRekap'")
        ->and($controller)
        ->not->toContain('public function rekap(Request $request)')
        ->not->toContain('public function cetakRekap(Request $request)')
        ->not->toContain('private function recapData(Request $request)')
        ->and($list)
        ->not->toContain("route('biaya_pengeluaran.rekap')");
});
