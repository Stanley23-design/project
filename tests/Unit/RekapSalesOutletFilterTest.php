<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses master outlets in a searchable penjualan sales rekap filter', function () {
    $controller = file_get_contents(base_path('app/Http/Controllers/PenjualanSalesController.php'));
    $view = file_get_contents(base_path('resources/views/penjualan-sales/rekap.blade.php'));

    expect($controller)->toContain('public function recapOptions(')
        ->and($controller)->toContain("'outlets',")
        ->and($view)->toContain('id="outletFilter"')
        ->and($view)->toContain("jQuery('#outletFilter').select2")
        ->and($view)->toContain('height: calc(1.5em + .75rem + 2px)')
        ->and($view)->toContain("asset('vendor/jquery/jquery-3.7.1.min.js')");
});
