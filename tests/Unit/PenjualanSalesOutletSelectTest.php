<?php

use Tests\TestCase;

uses(TestCase::class);

it('makes the penjualan sales outlet selector searchable with matching input styling', function () {
    $view = file_get_contents(base_path('resources/views/penjualan-sales/create.blade.php'));

    expect($view)
        ->toContain('id="outletSelect"')
        ->toContain("jQuery('#outletSelect').select2")
        ->toContain('placeholder: \'-- Pilih Outlet --\'')
        ->toContain('#outletSelect + .select2-container .select2-selection--single')
        ->toContain('border: 2px solid #6c757d')
        ->toContain('height: calc(1.5em + .75rem + 2px)');
});

it('limits penjualan sales outlets to the selected barang keluar wilayah', function () {
    $controller = file_get_contents(base_path('app/Http/Controllers/PenjualanSalesController.php'));
    $view = file_get_contents(base_path('resources/views/penjualan-sales/create.blade.php'));

    expect($controller)
        ->toContain("'wilayah_id' => \$barangKeluar->ID_WILAYAH")
        ->toContain('assertOutletMatchesRoute')
        ->and($view)
        ->toContain('data-wilayah-id=')
        ->toContain('filterOutletsByWilayah')
        ->toContain('data.wilayah_id');
});
