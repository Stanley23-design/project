<?php

use Tests\TestCase;

uses(TestCase::class);

it('keeps the Barang Keluar page title but omits its descriptive subtitle', function () {
    $view = file_get_contents(resource_path('views/tbl-barangkeluar/create.blade.php'));

    expect($view)
        ->toContain('<h2 class="fw-bold text-primary mb-0">Input Barang Keluar</h2>')
        ->not->toContain('Stok yang disimpan akan dipindahkan dari gudang ke transaksi barang keluar.');
});
