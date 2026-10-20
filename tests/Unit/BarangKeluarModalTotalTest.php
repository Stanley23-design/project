<?php

use App\Models\Barang;
use App\Models\Satuan;
use Tests\TestCase;

uses(TestCase::class);

it('calculates outgoing line totals from modal cost for the selected unit', function () {
    $barang = (new Barang())->forceFill(['harga_modal' => 1000]);
    $satuan = (new Satuan())->forceFill(['pack' => 2, 'pcs' => 4]);
    $barang->setRelation('satuan', $satuan);

    expect($barang->modalTotalForUnit('dus', 2))->toBe(2000)
        ->and($barang->modalTotalForUnit('pack', 3))->toBe(1500)
        ->and($barang->modalTotalForUnit('pcs', 4))->toBe(1000);
});
