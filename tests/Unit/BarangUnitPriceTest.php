<?php

use App\Models\Barang;
use App\Models\Satuan;
use Tests\TestCase;

uses(TestCase::class);

it('calculates pack and pcs prices from the dus price using the unit conversion', function () {
    $satuan = new Satuan(['dus' => 1, 'pack' => 2, 'pcs' => 4]);

    expect(Barang::unitSalePricesFromDus(1000, $satuan, 0, 0))
        ->toBe([
            'harga_jual_dus' => 1000,
            'harga_jual_pack' => 500,
            'harga_jual_pcs' => 300,
        ]);
});

it('rounds derived unit prices to the nearest hundred with half-up rounding', function () {
    $satuan = new Satuan(['dus' => 1, 'pack' => 1, 'pcs' => 1]);

    expect(Barang::unitSalePricesFromDus(12550, $satuan, 0, 0)['harga_jual_pack'])->toBe(12600)
        ->and(Barang::unitSalePricesFromDus(12549, $satuan, 0, 0)['harga_jual_pack'])->toBe(12500);
});

it('wires the unit conversion data and auto-fill script into the master barang form', function () {
    $view = file_get_contents(base_path('resources/views/barang/index.blade.php'));

    expect($view)
        ->toContain('data-pack-per-dus')
        ->toContain('data-pcs-per-dus')
        ->toContain('harga_jual_dus')
        ->toContain('Math.floor(derivedPrice / 100 + 0.5) * 100');
});
