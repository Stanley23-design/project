<?php

use App\Models\Barang;
use App\Models\Satuan;
use Illuminate\Validation\ValidationException;

uses(Tests\TestCase::class);

it('keeps all legacy unit keys even when conversion quantities are empty', function () {
    $unit = new Satuan(['dus' => 1, 'pack' => 10, 'pcs' => null]);
    expect(array_keys($unit->unitOptions()))->toBe(['dus', 'pack', 'pcs']);
});

it('shows only named custom unit levels and rejects unavailable levels', function () {
    $unit = new Satuan(['custom_units' => true, 'dus' => 1, 'pack' => 10, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat']);
    $product = new Barang();
    $product->setRelation('satuan', $unit);
    expect(array_keys($product->unitOptions()))->toBe(['dus', 'pack'])
        ->and($product->unitLabelForTransaction('pack'))->toBe('Ikat');
    expect(fn () => $product->requireSelectableUnit('pcs', 'jenis'))->toThrow(ValidationException::class);
});

it('rejects a missing locked configuration instead of falling back to legacy units', function () {
    $product = new Barang(['id_satuan' => 123]);
    expect(fn () => $product->setLockedUnitConfiguration(collect(), 'jenis'))->toThrow(ValidationException::class);
});

it('rolls complete middle units into the largest custom unit when the smallest is unused', function () {
    $unit = new Satuan(['custom_units' => true, 'dus' => 1, 'pack' => 10, 'pcs' => null, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat']);
    $product = new Barang(['qtystok' => 1, 'stok_sub' => 25, 'stok_super_sub' => 0]);
    $product->setRelation('satuan', $unit);
    $product->normalizeStockToDus();
    expect($product->qtystok)->toBe(3)->and($product->stok_sub)->toBe(5)->and($product->stok_super_sub)->toBe(0);
});

it('rolls complete smallest units into the largest custom unit when the middle is unused', function () {
    $unit = new Satuan(['custom_units' => true, 'dus' => 1, 'pack' => null, 'pcs' => 100, 'nama_dus' => 'Karung', 'nama_pcs' => 'Biji']);
    $product = new Barang(['qtystok' => 1, 'stok_sub' => 0, 'stok_super_sub' => 205]);
    $product->setRelation('satuan', $unit);
    $product->normalizeStockToDus();
    expect($product->qtystok)->toBe(3)->and($product->stok_sub)->toBe(0)->and($product->stok_super_sub)->toBe(5);
});

it('does not change the existing normalization behavior for legacy units with an empty conversion', function () {
    $unit = new Satuan(['dus' => 1, 'pack' => 10, 'pcs' => null]);
    $product = new Barang(['qtystok' => 1, 'stok_sub' => 25, 'stok_super_sub' => 0]);
    $product->setRelation('satuan', $unit);
    $product->normalizeStockToDus();
    expect($product->qtystok)->toBe(1)->and($product->stok_sub)->toBe(25);
});
