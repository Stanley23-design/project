<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses a clear one-line page-size label on retur filters', function () {
    $indexView = file_get_contents(resource_path('views/retur-barang/index.blade.php'));
    $pemutihanView = file_get_contents(resource_path('views/retur-barang/pemutihan.blade.php'));

    expect($indexView)
        ->toContain('<label class="form-label text-nowrap">Per Halaman</label>');

    expect($pemutihanView)
        ->toContain('<label class="form-label text-nowrap">Per Halaman</label>');
});
