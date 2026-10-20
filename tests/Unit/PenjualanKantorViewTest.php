<?php

use App\Models\Barang;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

uses(TestCase::class);

it('renders unit-specific master stock beside each office-sale product', function () {
    config(['view.compiled' => sys_get_temp_dir()]);

    Auth::setUser(new User([
        'name' => 'Office Sales Admin',
        'is_admin' => true,
    ]));

    $product = new Barang([
        'id' => 42,
        'nama_barang' => 'Jaipong Kacang Polong',
        'harga_jual_dus' => 87500,
        'harga_jual_pack' => 15000,
        'harga_jual_pcs' => 2500,
        'qtystok' => 10,
        'stok_sub' => 6,
        'stok_super_sub' => 24,
    ]);
    $product->id = 42;

    $html = view('penjualan-kantor.create', [
        'kd_nota_beli' => 'PKN-PMD/0926-001',
        'outlets' => new Collection(),
        'barangs' => new Collection([$product]),
        'jenisPembayarans' => new Collection(),
        'stockAdjustments' => [],
        'errors' => new ViewErrorBag(),
        'incentiveSetting' => (object) [
            'office_cash_transfer_percent' => 0,
            'office_credit_giro_percent' => 0,
        ],
    ])->render();

    expect($html)
        ->toContain('<th style="width:8%">Stok</th>')
        ->toContain('item-stock')
        ->toContain('"stok_dus":10')
        ->toContain('"stok_pack":6')
        ->toContain('"stok_pcs":24')
        ->toContain('function stockForUnit(product, unit)')
        ->toContain("row.querySelector('.item-stock').value = stockForUnit(product, unit);")
        ->toContain("row.querySelector('.item-jenis').addEventListener('change'");
});
