<?php

use App\Models\Distributor;
use App\Models\PembelianBarang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the purchase transaction date and time in the recap table', function () {
    $distributor = Distributor::create(['nama_distributor' => 'Distributor Tanggal Uji', 'no_telp' => '08000']);
    $purchase = PembelianBarang::create(['kd_nota_p' => 'PB-DATE-TEST', 'distributor_id' => $distributor->id, 'items' => [], 'grand_total' => 0]);
    $purchase->created_at = '2026-12-24 13:21:00';
    $purchase->save();

    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/pembelian-barang/rekap')
        ->assertOk()->assertSee('PB-DATE-TEST')->assertSee('24/12/2026 13:21');
});
