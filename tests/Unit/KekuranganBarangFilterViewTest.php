<?php

use Tests\TestCase;

uses(TestCase::class);

it('keeps the page-size label on one line in the shortage filter', function () {
    $view = file_get_contents(resource_path('views/kekurangan-barang/index.blade.php'));

    expect($view)
        ->toContain('<label class="form-label text-nowrap">Per Halaman</label>');
});
