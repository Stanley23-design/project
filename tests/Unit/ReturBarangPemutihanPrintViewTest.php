<?php

use Tests\TestCase;

uses(TestCase::class);

it('wires selected printing for the Retur Barang Pemutihan recap', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/ReturBarangController.php'));
    $list = file_get_contents(base_path('resources/views/retur-barang/pemutihan.blade.php'));
    $print = file_exists(base_path('resources/views/retur-barang/cetak-pemutihan.blade.php'))
        ? file_get_contents(base_path('resources/views/retur-barang/cetak-pemutihan.blade.php'))
        : '';

    expect($routes)
        ->toContain("ReturBarangController::class, 'printSelectedPemutihan'")
        ->and($controller)
        ->toContain('public function printSelectedPemutihan(Request $request)')
        ->and($list)
        ->toContain('name="ids[]"')
        ->toContain('id="pemutihan-select-all"')
        ->toContain('id="pemutihan-print-selected"')
        ->and($print)
        ->toContain('Rekap Pemutihan')
        ->toContain('Kode Proses')
        ->toContain('Kode Retur')
        ->toContain('Money Loss')
        ->not->toContain('<th>Pihak</th>')
        ->not->toContain('Alasan / Catatan')
        ->not->toContain('<th>Admin</th>')
        ->toContain('max-width: 1100px')
        ->toContain('max-width: none')
        ->toContain('window.print()');
});

it('uses compact recap columns and opens an overall pemutihan detail view', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/ReturBarangController.php'));
    $list = file_get_contents(base_path('resources/views/retur-barang/pemutihan.blade.php'));
    $detailPath = base_path('resources/views/retur-barang/pemutihan-detail.blade.php');
    $detail = file_exists($detailPath) ? file_get_contents($detailPath) : '';

    expect($routes)
        ->toContain("ReturBarangController::class, 'pemutihanDetail'")
        ->and($controller)
        ->toContain('public function pemutihanDetail(ReturBarangProcess $process)')
        ->and($list)
        ->toContain('<th>Aksi</th>')
        ->toContain("route('retur_barang.pemutihan.detail', \$process)")
        ->not->toContain('<th class="text-start">Nama Barang</th>')
        ->not->toContain('<th>Satuan</th>')
        ->not->toContain('<th>Qty</th>')
        ->not->toContain('Nilai / Unit')
        ->not->toContain('Alasan / Catatan')
        ->and($detail)
        ->toContain('Detail Pemutihan')
        ->toContain('Nama Barang')
        ->toContain('Nilai / Unit')
        ->toContain('Alasan / Catatan')
        ->toContain('Money Loss');
});
