<?php

use Tests\TestCase;

uses(TestCase::class);

it('makes the penjualan kantor outlet selector searchable with a bold matching border', function () {
    $view = file_get_contents(base_path('resources/views/penjualan-kantor/create.blade.php'));

    expect($view)
        ->toContain('id="outletSelect"')
        ->toContain("jQuery('#outletSelect').select2")
        ->toContain('placeholder: \'-- Pilih Outlet --\'')
        ->toContain('#outletSelect + .select2-container .select2-selection--single')
        ->toContain('border: 2px solid #6c757d')
        ->toContain('height: calc(1.5em + .75rem + 2px)');
});
