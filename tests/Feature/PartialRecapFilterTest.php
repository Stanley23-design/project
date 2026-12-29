<?php

use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\Outlet;
use App\Models\PembelianBarang;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\StatusOutlet;
use App\Models\TblBarangkeluar;
use App\Models\TblBelibarang;
use App\Models\TblPenjualankantor;
use App\Models\User;
use App\Models\Wilayah;

it('filters a recap to non-cancelled partly paid invoices', function (string $kind, string $routeName) {
    $user = User::factory()->create(['is_admin' => true]);
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    $supplier = Distributor::create(['nama_distributor' => 'Supplier filter', 'no_telp' => '123']);
    $region = Wilayah::create(['nama_wilayah' => 'Wilayah filter']);
    $outletStatus = StatusOutlet::create(['nama_status_outlet' => 'Status filter']);
    $outlet = Outlet::create(['nama_outlet' => 'Outlet filter', 'id_status_outlet' => $outletStatus->id, 'id_wilayah' => $region->id]);
    $dispatch = TblBarangkeluar::create(['NO_NOTA_K' => 991, 'KD_NOTA_K' => 'BK-FILTER-991', 'TGL_TRANSAKSI' => '2026-12-01', 'WKT_TRANSAKSI' => '08:00:00']);

    foreach (['PARTIAL' => 'sebagian', 'UNPAID' => 'belum_lunas', 'PAID' => 'lunas', 'CANCELLED' => 'sebagian'] as $suffix => $status) {
        $code = 'FILTER-'.$suffix;
        $cancelled = $suffix === 'CANCELLED';
        if ($kind === 'purchase') {
            PembelianBarang::create(['kd_nota_p' => $code, 'distributor_id' => $supplier->id, 'items' => [], 'grand_total' => 1000]);
            $ledger = TblBelibarang::create(['kd_nota_p' => $code, 'nama_user' => $user->name, 'distributor_id' => $supplier->id, 'jenis_pembayaran_id' => $credit->id, 'total_bayar' => 1000, 'sts_batal' => $cancelled, 'sts_lunas' => $status === 'lunas']);
            $sourceId = $ledger->id;
            $sourceType = FinancialBalance::SOURCE_PURCHASE;
            $accountType = FinancialBalance::TYPE_PAYABLE;
        } elseif ($kind === 'office') {
            $sale = PenjualanKantor::create(['kd_nota_beli' => $code, 'tanggal_penjualan' => '2026-12-01 10:00:00', 'outlet_id' => $outlet->id, 'items' => [], 'grand_total' => 1000]);
            TblPenjualankantor::create(['kd_nota_beli' => $code, 'nama_user' => $user->name, 'jenis_pembayaran_id' => $credit->id, 'total_bayar' => 1000, 'sts_batal' => $cancelled, 'sts_lunas' => $status === 'lunas']);
            $sourceId = $sale->id;
            $sourceType = FinancialBalance::SOURCE_OFFICE_SALE;
            $accountType = FinancialBalance::TYPE_RECEIVABLE;
        } else {
            $sale = PenjualanSales::create(['kd_nota_p' => $code, 'barang_keluar_id' => $dispatch->id, 'kd_nota_k' => $dispatch->KD_NOTA_K, 'outlet_id' => $outlet->id, 'nama_user' => $user->name, 'jenis_pembayaran_id' => $credit->id, 'tanggal_penjualan' => '2026-12-01 10:00:00', 'subtotal' => 1000, 'total_bayar' => 1000, 'sts_batal' => $cancelled, 'sts_lunas' => $status === 'lunas']);
            $sourceId = $sale->id;
            $sourceType = FinancialBalance::SOURCE_ROUTE_SALE;
            $accountType = FinancialBalance::TYPE_RECEIVABLE;
        }
        FinancialBalance::create(['account_type' => $accountType, 'source_type' => $sourceType, 'source_id' => $sourceId, 'source_code' => $code, 'transaction_date' => '2026-12-01 10:00:00', 'payment_type' => 'Kredit', 'original_amount' => 1000, 'paid_amount' => $status === 'sebagian' ? 300 : ($status === 'lunas' ? 1000 : 0), 'remaining_amount' => $status === 'sebagian' ? 700 : ($status === 'lunas' ? 0 : 1000), 'status' => $status]);
    }

    $response = $this->actingAs($user)->get(route($routeName, ['status' => 'sebagian']));
    expect($response->getStatusCode())->toBe(200);
    $response->assertSee('FILTER-PARTIAL')->assertDontSee('FILTER-UNPAID')
        ->assertDontSee('FILTER-PAID')->assertDontSee('FILTER-CANCELLED')
        ->assertSee('Sebagian');
})->with([
    ['purchase', 'pembelian_barang.rekap'],
    ['office', 'penjualan_kantor.rekap'],
    ['sales', 'penjualan_sales.rekap'],
]);
