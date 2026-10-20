<?php

use App\Models\Barang;
use App\Models\Satuan;
use Tests\TestCase;

uses(TestCase::class);

it('converts complete pack and pcs quantities into dus while keeping the remainder', function () {
    $barang = new Barang([
        'qtystok' => 0,
        'stok_sub' => 0,
        'stok_super_sub' => 144,
    ]);
    $barang->setRelation('satuan', new Satuan([
        'dus' => 1,
        'pack' => 12,
        'pcs' => 144,
    ]));

    expect(method_exists($barang, 'normalizeStockToDus'))->toBeTrue();

    $barang->normalizeStockToDus();

    expect($barang->qtystok)->toBe(1)
        ->and($barang->stok_sub)->toBe(0)
        ->and($barang->stok_super_sub)->toBe(0);
});

it('does not change stock when pack and pcs are below one dus', function () {
    $barang = new Barang([
        'qtystok' => 2,
        'stok_sub' => 5,
        'stok_super_sub' => 11,
    ]);
    $barang->setRelation('satuan', new Satuan([
        'dus' => 1,
        'pack' => 12,
        'pcs' => 144,
    ]));

    expect(method_exists($barang, 'normalizeStockToDus'))->toBeTrue();

    $barang->normalizeStockToDus();

    expect($barang->qtystok)->toBe(2)
        ->and($barang->stok_sub)->toBe(5)
        ->and($barang->stok_super_sub)->toBe(11);
});
