<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses a one-pixel compact table size while preserving nota table typography', function () {
    $source = file_get_contents(base_path('resources/css/app.css'));

    expect($source)
        ->toContain('@media screen')
        ->toContain('.table:not(.nota-table)')
        ->toContain('font-size: calc(1rem - 1px) !important;')
        ->toContain('.nota-table');
});

it('keeps Pelunasan monetary cells on one line', function () {
    $source = file_get_contents(base_path('resources/views/potong-nota/status-keuangan.blade.php'));

    expect($source)
        ->toContain('pelunasan-table')
        ->toContain('pelunasan-amount');
});

it('keeps Penjualan Sales recap amounts on one line', function () {
    $source = file_get_contents(base_path('resources/views/penjualan-sales/rekap.blade.php'));

    expect($source)
        ->toContain('sales-recap-money')
        ->toContain('text-nowrap fw-semibold sales-recap-money');
});
