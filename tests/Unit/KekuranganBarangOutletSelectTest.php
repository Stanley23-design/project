<?php

use Tests\TestCase;

uses(TestCase::class);

it('makes the Kekurangan Barang outlet selector searchable without changing its selected-outlet details', function () {
    $view = file_get_contents(base_path('resources/views/kekurangan-barang/process.blade.php'));

    expect($view)
        ->toContain('id="outletSelect"')
        ->toContain('vendor/select2/css/select2.min.css')
        ->toContain('vendor/select2/js/select2.min.js')
        ->toContain("jQuery('#outletSelect').select2")
        ->toContain("placeholder: '-- Pilih Outlet --'")
        ->toContain('#outletSelect + .select2-container .select2-selection--single')
        ->toContain('border: 2px solid #6c757d')
        ->toContain("document.getElementById('outletStatus')")
        ->toContain("document.getElementById('outletWilayah')")
        ->toContain("outletSelect.addEventListener('change', updateOutletInfo)");
});
