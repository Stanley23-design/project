<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses text search filters for the recap pages', function () {
    $salesView = file_get_contents(base_path('resources/views/penjualan-sales/rekap.blade.php'));
    $officeView = file_get_contents(base_path('resources/views/penjualan-kantor/rekap.blade.php'));
    $purchaseView = file_get_contents(base_path('resources/views/pembelian-barang/rekap.blade.php'));

    expect($salesView)
        ->toContain('name="barang_keluar"')
        ->toContain('name="outlet"')
        ->not->toContain('Potong Nota Retur')
        ->not->toContain('total_retur')
        ->toContain('sales-recap-money')
        ->toContain('name="barang_keluar_id"')
        ->toContain('name="outlet_id"');

    expect($officeView)
        ->toContain('name="outlet"')
        ->not->toContain('Potong Nota Retur')
        ->not->toContain('total_retur')
        ->toContain('name="outlet_id"');

    expect($purchaseView)
        ->toContain('name="distributor"')
        ->toContain('name="distributor_id"');
});

it('uses case-insensitive text matching for recap filters', function () {
    $salesController = file_get_contents(base_path('app/Http/Controllers/PenjualanSalesController.php'));
    $officeController = file_get_contents(base_path('app/Http/Controllers/PenjualanKantorController.php'));
    $purchaseController = file_get_contents(base_path('app/Http/Controllers/PembelianBarangController.php'));

    expect($salesController)
        ->toContain("'barang_keluar' => 'nullable|string|max:100'")
        ->toContain("'outlet' => 'nullable|string|max:100'")
        ->toContain('LOWER(kd_nota_k) like ?')
        ->toContain('LOWER(nama_outlet) like ?');

    expect($officeController)
        ->toContain("'outlet' => 'nullable|string|max:100'")
        ->toContain('LOWER(nama_outlet) like ?');

    expect($purchaseController)
        ->toContain("'distributor' => 'nullable|string|max:100'")
        ->toContain('LOWER(nama_distributor) like ?');
});
