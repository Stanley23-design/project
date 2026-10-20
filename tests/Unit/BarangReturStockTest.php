<?php

use Tests\TestCase;

uses(TestCase::class);

it('exposes a master stock to return stock action with unit and quantity inputs', function () {
    $view = file_get_contents(base_path('resources/views/barang/index.blade.php'));
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/BarangController.php'));

    expect($view)
        ->toContain('Kirim ke Retur Stok')
        ->toContain('id="openReturStockModal"')
        ->not->toContain('data-retur-stock-barang-id')
        ->toContain('returStockModal')
        ->toContain('name="barang_id"')
        ->toContain('asset(\'vendor/select2/css/select2.min.css\')')
        ->toContain('asset(\'vendor/select2/js/select2.min.js\')')
        ->toContain("jQuery('#returStockBarang').select2(")
        ->toContain('dropdownParent: jQuery(modal)')
        ->toContain('name="qty"')
        ->toContain('name="jenis"')
        ->toContain('name="tanggal_retur"');

    expect($routes)->toContain("->name('send_to_retur_stock')");

    expect($controller)
        ->toContain('ReturBarang::SOURCE_MAIN_STOCK')
        ->toContain('ReturStock')
        ->toContain('qty_sisa')
        ->toContain('lockForUpdate');
});

it('labels master stock returns in the return recap and detail views', function () {
    $model = file_get_contents(base_path('app/Models/ReturBarang.php'));
    $indexView = file_get_contents(base_path('resources/views/retur-barang/index.blade.php'));
    $showView = file_get_contents(base_path('resources/views/retur-barang/show.blade.php'));

    expect($model)->toContain("SOURCE_MAIN_STOCK = 'main_stock'");
    expect($indexView)->toContain('Stok Utama');
    expect($showView)->toContain('Stok Utama');
});
