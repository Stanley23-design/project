<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses master distributors in a searchable barang masuk rekap filter', function () {
    $controller = file_get_contents(base_path('app/Http/Controllers/PembelianBarangController.php'));
    $view = file_get_contents(base_path('resources/views/pembelian-barang/rekap.blade.php'));

    expect($controller)->toContain("Distributor::whereKey(")
        ->and($controller)->toContain('function distributorOptions')
        ->and($controller)->toContain("compact('pembelian', 'distributors')")
        ->and($view)->toContain('id="distributorFilter"')
        ->and($view)->toContain("jQuery('#distributorFilter').select2")
        ->and($view)->toContain('select2-selection--single')
        ->and($view)->toContain('height: calc(1.5em + .75rem + 2px)')
        ->and($view)->toContain("asset('vendor/jquery/jquery-3.7.1.min.js')");
});
