<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses master outlets in a searchable penjualan kantor rekap filter', function () {
    $controller = file_get_contents(base_path('app/Http/Controllers/PenjualanKantorController.php'));
    $view = file_get_contents(base_path('resources/views/penjualan-kantor/rekap.blade.php'));

    expect($controller)->toContain("Outlet::whereKey(")
        ->and($controller)->toContain('function outletOptions')
        ->and($controller)->toContain("compact('penjualan', 'outlets')")
        ->and($view)->toContain('id="outletFilter"')
        ->and($view)->toContain("jQuery('#outletFilter').select2")
        ->and($view)->toContain('height: calc(1.5em + .75rem + 2px)')
        ->and($view)->toContain("asset('vendor/jquery/jquery-3.7.1.min.js')");
});
