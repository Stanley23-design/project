<?php

use App\Models\TblBarangkeluar;
use App\Models\User;

it('shows the cancel button only before barang keluar is closed', function (int $status, bool $visible) {
    $user = User::factory()->create(['is_admin' => true]);
    $record = TblBarangkeluar::create([
        'NO_NOTA_K' => 111, 'KD_NOTA_K' => 'BK-CANCEL-TEST', 'CLOSING' => $status,
        'TGL_TRANSAKSI' => '2026-12-01', 'WKT_TRANSAKSI' => '08:00:00',
    ]);
    $response = $this->actingAs($user)->get(route('tbl_barangkeluar.detail', $record))->assertOk();
    if ($visible) {
        $response->assertSee('Batalkan Transaksi');
    } else {
        $response->assertDontSee('Batalkan Transaksi');
    }
})->with([
    'open' => [TblBarangkeluar::STATUS_BELUM_CLOSING, true],
    'closed' => [TblBarangkeluar::STATUS_SUDAH_CLOSING, false],
    'cancelled' => [TblBarangkeluar::STATUS_DIBATALKAN, false],
]);
