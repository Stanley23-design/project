<?php

use App\Models\Barang;
use App\Models\Satuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('converts complete lower-unit stock into dus while retaining the remainder', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);

    $this->actingAs($user)->post(route('barang.store'), [
        'nama_barang' => 'Barang Harga Multi Unit',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 20,
        'stok_super_sub' => 30,
        'harga_modal' => 50000,
        'harga_jual_dus' => 65000,
    ])->assertRedirect(route('barang.index'));

    $barang = Barang::where('nama_barang', 'Barang Harga Multi Unit')->firstOrFail();
    expect($barang->qtystok)->toBe(15)
        ->and($barang->stok_sub)->toBe(0)
        ->and($barang->stok_super_sub)->toBe(10)
        ->and($barang->sellingPriceForUnit('dus'))->toBe(65000)
        ->and($barang->sellingPriceForUnit('pack'))->toBe(10800)
        ->and($barang->sellingPriceForUnit('pcs'))->toBe(5400);
});

it('recalculates existing master unit prices from each dus price', function () {
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $barang = Barang::create([
        'nama_barang' => 'Barang Lama',
        'id_satuan' => $satuan->id,
        'qtystok' => 1,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 50000,
        'harga_jual_dus' => 65000,
        'harga_jual_pack' => 12000,
        'harga_jual_pcs' => 6500,
        'grand_total' => 50000,
    ]);

    $this->artisan('barang:recalculate-unit-prices', ['--apply' => true])->assertSuccessful();

    expect($barang->fresh()->harga_jual_dus)->toBe(65000)
        ->and($barang->fresh()->harga_jual_pack)->toBe(10800)
        ->and($barang->fresh()->harga_jual_pcs)->toBe(5400);
});

it('shows derived pack and pcs prices as read-only values in add and edit forms', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    Barang::create([
        'nama_barang' => 'Barang Form',
        'id_satuan' => $satuan->id,
        'qtystok' => 1,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 50000,
        'harga_jual_dus' => 65000,
        'harga_jual_pack' => 10800,
        'harga_jual_pcs' => 5400,
        'grand_total' => 50000,
    ]);

    $response = $this->actingAs($user)->get(route('barang.index'));

    $response->assertOk()
        ->assertSee('Harga Jual Pack')
        ->assertSee('Harga Jual Pcs')
        ->assertDontSee('name="harga_jual_pack"', false)
        ->assertDontSee('name="harga_jual_pcs"', false)
        ->assertSee('data-unit-price-pack-output', false)
        ->assertSee('data-unit-price-pcs-output', false);
});

it('updates a master item when only the dus selling price is submitted', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $barang = Barang::create([
        'nama_barang' => 'Barang Edit',
        'id_satuan' => $satuan->id,
        'qtystok' => 1,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 50000,
        'harga_jual_dus' => 60000,
        'harga_jual_pack' => 10000,
        'harga_jual_pcs' => 5000,
        'grand_total' => 50000,
    ]);

    $this->actingAs($user)->put(route('barang.update', $barang), [
        'nama_barang' => 'Barang Edit',
        'id_satuan' => $satuan->id,
        'qtystok' => 1,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 50000,
        'harga_jual_dus' => 65000,
    ])->assertRedirect(route('barang.index'));

    expect($barang->fresh()->harga_jual_pack)->toBe(10800)
        ->and($barang->fresh()->harga_jual_pcs)->toBe(5400);
});
