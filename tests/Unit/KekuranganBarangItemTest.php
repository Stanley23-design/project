<?php

use App\Models\Barang;
use App\Models\KekuranganBarangItem;
use Tests\TestCase;

uses(TestCase::class);

it('uses the saved Barang Keluar selling price for each missing-item unit', function (string $unit, int $savedPrice) {
    $item = new KekuranganBarangItem([
        'jenis' => $unit,
        'info_barang' => ['harga_jual' => $savedPrice],
    ]);
    $item->setRelation('barang', new Barang([
        'harga_jual_dus' => 90000,
        'harga_jual_pack' => 9000,
        'harga_jual_pcs' => 900,
    ]));

    expect($item->sellingPriceForCharge())->toBe($savedPrice);
})->with([
    'dus' => ['dus', 90000],
    'pack' => ['pack', 9000],
    'pcs' => ['pcs', 900],
]);

it('falls back to the current master unit price when an old shortage has no saved price', function (string $unit, int $expectedPrice) {
    $item = new KekuranganBarangItem([
        'jenis' => $unit,
        'info_barang' => ['nama_barang' => 'Pop Mie'],
    ]);
    $item->setRelation('barang', new Barang([
        'harga_jual_dus' => 125000,
        'harga_jual_pack' => 12500,
        'harga_jual_pcs' => 1250,
    ]));

    expect($item->sellingPriceForCharge())->toBe($expectedPrice);
})->with([
    'dus' => ['dus', 125000],
    'pack' => ['pack', 12500],
    'pcs' => ['pcs', 1250],
]);
