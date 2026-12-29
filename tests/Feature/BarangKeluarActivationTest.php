<?php

use App\Models\TblBarangkeluar;
use App\Models\User;

it('deactivates only closed barang keluar while preserving history and allowing reactivation', function () {
    $closed = TblBarangkeluar::create(['NO_NOTA_K' => 9001, 'KD_NOTA_K' => 'BK-ACTIVATION-9001', 'CLOSING' => 1, 'TGL_TRANSAKSI' => '2026-12-01', 'WKT_TRANSAKSI' => '08:00:00']);
    $open = TblBarangkeluar::create(['NO_NOTA_K' => 9002, 'KD_NOTA_K' => 'BK-ACTIVATION-9002', 'CLOSING' => 0, 'TGL_TRANSAKSI' => '2026-12-01', 'WKT_TRANSAKSI' => '08:00:00']);
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->patch('/barang-keluar/'.$closed->id.'/aktivasi', ['is_active' => '0'])->assertRedirect('/barang-keluar');
    $this->assertDatabaseHas('tbl_barangkeluar', ['id' => $closed->id, 'is_active' => 0]);
    $this->get('/barang-keluar')->assertOk()->assertDontSee('BK-ACTIVATION-9001')->assertSee('BK-ACTIVATION-9002');
    $this->get('/barang-keluar/nonaktif')->assertOk()->assertSee('BK-ACTIVATION-9001');
    $this->getJson('/barang-keluar/nonaktif?format=options&q=9001')->assertOk()->assertJsonPath('results.0.text', 'BK-ACTIVATION-9001');
    $this->getJson('/barang-keluar/nonaktif?format=options&q=9002')->assertOk()->assertJsonCount(0, 'results');
    $this->get('/barang-keluar/'.$closed->id)->assertOk()->assertSee('BK-ACTIVATION-9001');
    $this->from('/barang-keluar')->patch('/barang-keluar/'.$open->id.'/aktivasi', ['is_active' => '0'])->assertSessionHasErrors('is_active');
    $this->assertDatabaseHas('tbl_barangkeluar', ['id' => $open->id, 'is_active' => 1]);
    $this->patch('/barang-keluar/'.$closed->id.'/aktivasi', ['is_active' => '1'])->assertRedirect('/barang-keluar');
    $this->assertDatabaseHas('tbl_barangkeluar', ['id' => $closed->id, 'is_active' => 1]);
});

it('forbids non-admin activation and prevents deactivating a cancelled dispatch', function () {
    $cancelled = TblBarangkeluar::create(['NO_NOTA_K' => 9003, 'KD_NOTA_K' => 'BK-ACTIVATION-9003', 'CLOSING' => 2, 'TGL_TRANSAKSI' => '2026-12-01', 'WKT_TRANSAKSI' => '08:00:00']);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->from('/barang-keluar')->patch('/barang-keluar/'.$cancelled->id.'/aktivasi', ['is_active' => '0'])->assertSessionHasErrors('is_active');
    $this->actingAs(User::factory()->create(['is_admin' => false, 'page_access' => ['barang_keluar_rekap']]))
        ->patch('/barang-keluar/'.$cancelled->id.'/aktivasi', ['is_active' => '0'])->assertForbidden();
    $this->assertDatabaseHas('tbl_barangkeluar', ['id' => $cancelled->id, 'is_active' => 1]);
});
