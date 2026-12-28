<?php

use App\Models\Barang;
use App\Models\Satuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('finds an active product beyond the current master table page with its available stock', function () {
    $unit = Satuan::create(['dus' => 1, 'pack' => 2, 'pcs' => 6]);
    $target = Barang::create(['nama_barang' => 'Retur Unik Lama', 'id_satuan' => $unit->id, 'qtystok' => 7, 'stok_sub' => 2, 'stok_super_sub' => 3, 'harga_modal' => 100, 'harga_jual_dus' => 200, 'grand_total' => 700]);
    for ($i = 0; $i < 11; $i++) {
        Barang::create(['nama_barang' => 'Barang Halaman '.$i, 'id_satuan' => $unit->id, 'qtystok' => 0, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'harga_jual_dus' => 200, 'grand_total' => 0]);
    }
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->get('/barang')->assertOk()->assertDontSee('Retur Unik Lama');
    $this->getJson('/barang/retur-stock-options?q=Retur+Unik')
        ->assertOk()->assertJsonPath('results.0.id', (string) $target->id)
        ->assertJsonPath('results.0.stock_dus', 7)->assertJsonPath('results.0.stock_pack', 2)->assertJsonPath('results.0.stock_pcs', 3);
    $this->post('/barang/send-to-retur-stock', [
        'barang_id' => $target->id, 'qty' => 2, 'jenis' => 'dus', 'tanggal_retur' => '2026-12-28 10:00:00',
    ])->assertSessionHasNoErrors();
    expect($target->fresh()->qtystok)->toBe(5);
    $this->assertDatabaseHas('retur_stocks', ['barang_id' => $target->id, 'qty_diterima' => 2]);
    $target->is_active = false;
    $target->save();
    $this->getJson('/barang/retur-stock-options?q=Retur+Unik')->assertOk()->assertJsonCount(0, 'results');
});
