<?php

use Tests\TestCase;

uses(TestCase::class);

it('does not expose a print action in the barang keluar recap table', function () {
    $source = file_get_contents(base_path('resources/views/tbl-barangkeluar/rekap.blade.php'));

    expect($source)
        ->not->toContain("['id' => \$record->id, 'print' => 1]")
        ->not->toContain('>Cetak</a>');
});
