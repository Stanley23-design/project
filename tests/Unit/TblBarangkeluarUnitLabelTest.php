<?php

use Tests\TestCase;

uses(TestCase::class);

it('does not add the Utama label to Barang Keluar unit choices', function () {
    $createSource = file_get_contents(base_path('resources/views/tbl-barangkeluar/create.blade.php'));
    $editSource = file_get_contents(base_path('resources/views/tbl-barangkeluar/edit.blade.php'));

    expect($createSource)
        ->not->toContain('Dus / Utama')
        ->and($editSource)->not->toContain('Dus / Utama');
});
