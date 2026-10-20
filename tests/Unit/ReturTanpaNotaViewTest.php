<?php

use Tests\TestCase;

uses(TestCase::class);

it('removes the old nota-linked return controls from the requested views', function () {
    $barangKeluarDetail = file_get_contents(base_path('resources/views/tbl-barangkeluar/detail.blade.php'));
    $penjualanSalesShow = file_get_contents(base_path('resources/views/penjualan-sales/show.blade.php'));
    $penjualanSalesRecap = file_get_contents(base_path('resources/views/penjualan-sales/rekap.blade.php'));
    $penjualanKantorShow = file_get_contents(base_path('resources/views/penjualan-kantor/show.blade.php'));
    $penjualanKantorRecap = file_get_contents(base_path('resources/views/penjualan-kantor/rekap.blade.php'));

    expect($barangKeluarDetail)
        ->not->toContain('Retur Barang dari Penjualan Sales')
        ->and($penjualanSalesShow)->not->toContain('Terima Retur')
        ->and($penjualanSalesShow)->not->toContain("route('retur_barang.barang_keluar.create')")
        ->and($penjualanSalesRecap)->not->toContain("route('retur_barang.barang_keluar.create')")
        ->and($penjualanKantorShow)->not->toContain('Terima Retur')
        ->and($penjualanKantorShow)->not->toContain("route('retur_barang.kantor.create')")
        ->and($penjualanKantorRecap)->not->toContain("route('retur_barang.kantor.create')");
});
