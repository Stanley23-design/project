<?php

use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\GiroHoldPayment;
use App\Models\JenisPembayaran;
use App\Models\Outlet;
use App\Models\Pelunasan;
use App\Models\PembelianBarang;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\StatusOutlet;
use App\Models\TblBarangkeluar;
use App\Models\TblBelibarang;
use App\Models\TblPenjualankantor;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function partialInvoiceBalance(User $user, string $accountType, string $sourceType, int $sourceId, string $code): FinancialBalance
{
    $balance = FinancialBalance::create([
        'account_type' => $accountType,
        'source_type' => $sourceType,
        'source_id' => $sourceId,
        'source_code' => $code,
        'transaction_date' => '2026-12-24 13:21:00',
        'payment_type' => 'Kredit',
        'original_amount' => 706000,
        'paid_amount' => 200000,
        'deduction_amount' => 0,
        'remaining_amount' => 506000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);

    Pelunasan::create([
        'kode_pelunasan' => 'PLN-DETAIL-0001',
        'financial_balance_id' => $balance->id,
        'account_type' => $accountType,
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'tanggal_pelunasan' => '2026-12-25 09:30:00',
        'metode' => Pelunasan::METHOD_PAYMENT,
        'metode_pembayaran' => 'transfer',
        'total_bayar' => 200000,
        'saldo_sebelum' => 706000,
        'saldo_sesudah' => 506000,
        'pelunasan_penuh' => false,
        'status' => Pelunasan::STATUS_POSTED,
    ]);

    return $balance;
}

function assertPartialPaymentDetail($response, string $remainingLabel = 'Sisa Nilai Tagihan'): void
{
    $response->assertOk()
        ->assertSee('Sebagian')
        ->assertSee('Riwayat Pembayaran')
        ->assertSee('25/12/2026 09:30')
        ->assertSee('Rp 200.000,-')
        ->assertSee('Rp 706.000,-')
        ->assertSee($remainingLabel)
        ->assertSee('Rp 506.000,-');
}

it('shows partial sales payments and the remaining invoice amount on the sales detail', function () {
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar Detail']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Grosir Detail']);
    $outlet = Outlet::create(['nama_outlet' => 'Outlet Detail', 'id_status_outlet' => $status->id, 'id_wilayah' => $wilayah->id]);
    $route = TblBarangkeluar::create([
        'NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-DETAIL-0001', 'ID_ADMIN' => $user->id,
        'TGL_TRANSAKSI' => '2026-12-24', 'WKT_TRANSAKSI' => '08:00:00',
        'CLOSING' => TblBarangkeluar::STATUS_SUDAH_CLOSING,
    ]);
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    $sale = PenjualanSales::create([
        'kd_nota_p' => 'PS-DETAIL-0001', 'barang_keluar_id' => $route->id,
        'kd_nota_k' => $route->KD_NOTA_K, 'outlet_id' => $outlet->id,
        'nama_user' => $user->name, 'jenis_pembayaran_id' => $credit->id,
        'tanggal_penjualan' => '2026-12-24 13:21:00',
        'subtotal' => 706000, 'total_bayar' => 706000,
    ]);
    $balance = partialInvoiceBalance($user, FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::SOURCE_ROUTE_SALE, $sale->id, $sale->kd_nota_p);
    Pelunasan::where('financial_balance_id', $balance->id)->update([
        'metode' => 'pembayaran', 'metode_pembayaran' => null,
        'keterangan' => 'Catatan pembayaran impor',
    ]);

    $response = $this->actingAs($user)->get(route('penjualan_sales.show', $sale));
    $response->assertOk()->assertSee('Riwayat Pembayaran')->assertSee('25/12/2026 09:30')->assertSee('Rp 200.000,-');
});

it('shows partial office payments and the remaining invoice amount on the office detail', function () {
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar Detail']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Grosir Detail']);
    $outlet = Outlet::create(['nama_outlet' => 'Outlet Detail', 'id_status_outlet' => $status->id, 'id_wilayah' => $wilayah->id]);
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    $sale = PenjualanKantor::create([
        'kd_nota_beli' => 'PK-DETAIL-0001', 'tanggal_penjualan' => '2026-12-24 13:21:00',
        'outlet_id' => $outlet->id, 'items' => [], 'grand_total' => 706000,
    ]);
    TblPenjualankantor::create([
        'kd_nota_beli' => $sale->kd_nota_beli, 'nama_user' => $user->name,
        'jenis_pembayaran_id' => $credit->id, 'total_bayar' => 706000,
    ]);
    partialInvoiceBalance($user, FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::SOURCE_OFFICE_SALE, $sale->id, $sale->kd_nota_beli);

    assertPartialPaymentDetail($this->actingAs($user)->get(route('penjualan_kantor.show', $sale)));
});

it('shows partial purchase payments and the remaining invoice amount on the purchase detail', function () {
    $user = User::factory()->create();
    $distributor = Distributor::create(['nama_distributor' => 'Supplier Detail', 'no_telp' => '08123456789']);
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    $purchase = PembelianBarang::create([
        'kd_nota_p' => 'PB-DETAIL-0001', 'distributor_id' => $distributor->id,
        'items' => [], 'grand_total' => 706000,
    ]);
    $ledger = TblBelibarang::create([
        'kd_nota_p' => $purchase->kd_nota_p, 'nama_user' => $user->name,
        'distributor_id' => $distributor->id, 'jenis_pembayaran_id' => $credit->id,
        'total_bayar' => 706000,
    ]);
    partialInvoiceBalance($user, FinancialBalance::TYPE_PAYABLE, FinancialBalance::SOURCE_PURCHASE, $ledger->id, $purchase->kd_nota_p);

    assertPartialPaymentDetail($this->actingAs($user)->get(route('pembelian_barang.show', $purchase)), 'Sisa Tagihan');
});

it('shows original Giro clearings without treating settlement clearings as another invoice payment', function () {
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar Giro Detail']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Grosir Giro Detail']);
    $outlet = Outlet::create(['nama_outlet' => 'Outlet Giro Detail', 'id_status_outlet' => $status->id, 'id_wilayah' => $wilayah->id]);
    $route = TblBarangkeluar::create([
        'NO_NOTA_K' => 2, 'KD_NOTA_K' => 'BK-GIRO-DETAIL-0001', 'ID_ADMIN' => $user->id,
        'TGL_TRANSAKSI' => '2026-12-24', 'WKT_TRANSAKSI' => '08:00:00',
        'CLOSING' => TblBarangkeluar::STATUS_SUDAH_CLOSING,
    ]);
    $giro = JenisPembayaran::where('nama_jenis', 'Giro')->firstOrFail();
    $sale = PenjualanSales::create([
        'kd_nota_p' => 'PS-GIRO-DETAIL-0001', 'barang_keluar_id' => $route->id,
        'kd_nota_k' => $route->KD_NOTA_K, 'outlet_id' => $outlet->id,
        'nama_user' => $user->name, 'jenis_pembayaran_id' => $giro->id,
        'tanggal_penjualan' => '2026-12-24 13:21:00',
        'subtotal' => 706000, 'total_bayar' => 706000,
    ]);
    $balance = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_ROUTE_SALE,
        'source_id' => $sale->id, 'source_code' => $sale->kd_nota_p,
        'transaction_date' => '2026-12-24 13:21:00', 'payment_type' => 'Giro',
        'original_amount' => 706000, 'paid_amount' => 250000,
        'deduction_amount' => 0, 'remaining_amount' => 456000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);
    $original = GiroHold::create([
        'financial_balance_id' => $balance->id, 'origin_type' => 'original',
        'origin_id' => $balance->id, 'account_type' => $balance->account_type,
        'amount' => 706000, 'issued_at' => '2026-12-24 13:21:00',
    ]);
    GiroHoldPayment::create([
        'giro_hold_id' => $original->id, 'submission_token' => 'DETAIL-GIRO-ORIGINAL',
        'nama_user' => $user->name, 'tanggal_pelunasan' => '2026-12-26 10:15:00',
        'amount' => 250000,
    ]);
    $settlement = GiroHold::create([
        'financial_balance_id' => $balance->id, 'origin_type' => 'pelunasan',
        'origin_id' => 999, 'account_type' => $balance->account_type,
        'amount' => 100000, 'issued_at' => '2026-12-24 13:21:00',
    ]);
    GiroHoldPayment::create([
        'giro_hold_id' => $settlement->id, 'submission_token' => 'DETAIL-GIRO-SETTLEMENT',
        'nama_user' => $user->name, 'tanggal_pelunasan' => '2026-12-27 11:00:00',
        'amount' => 100000,
    ]);

    $this->actingAs($user)->get(route('penjualan_sales.show', $sale))
        ->assertOk()
        ->assertSee('Sebagian')
        ->assertSee('26/12/2026 10:15')
        ->assertSee('Rp 250.000,-')
        ->assertSee('Rp 456.000,-')
        ->assertDontSee('27/12/2026 11:00');
});
