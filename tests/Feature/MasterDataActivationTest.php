<?php

use App\Models\Barang;
use App\Models\Distributor;
use App\Models\JenisPembayaran;
use App\Models\Outlet;
use App\Models\PembelianBarang;
use App\Models\PenjualanKantor;
use App\Models\Satuan;
use App\Models\StatusOutlet;
use App\Models\TblBarangkeluar;
use App\Models\TblKelebihanbarang;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Support\Facades\DB;

function activationOutlet(string $name = 'Outlet Arsip Uji'): Outlet
{
    return Outlet::create([
        'nama_outlet' => $name, 'no_telp' => '0000000',
        'id_status_outlet' => StatusOutlet::create(['nama_status_outlet' => 'Status Uji Arsip'])->id,
        'id_wilayah' => Wilayah::create(['nama_wilayah' => 'Wilayah Uji Arsip'])->id,
    ]);
}

function activationBarang(int $stock = 0): Barang
{
    return Barang::create([
        'nama_barang' => 'Barang Arsip Uji', 'id_satuan' => Satuan::create(['dus' => 1, 'pack' => 2, 'pcs' => 6])->id,
        'qtystok' => $stock, 'stok_sub' => 0, 'stok_super_sub' => 0,
        'harga_modal' => 100, 'harga_jual_dus' => 200, 'grand_total' => $stock * 100,
    ]);
}

it('moves a historical outlet in and out of the inactive list without removing its sales history', function () {
    $outlet = activationOutlet();
    PenjualanKantor::create([
        'kd_nota_beli' => 'OLD-NOTA-OUTLET-123', 'outlet_id' => $outlet->id,
        'tanggal_penjualan' => '2026-11-23 10:00:00', 'grand_total' => 1000, 'items' => [],
    ]);
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->patch("/outlet/{$outlet->id}/aktivasi", ['is_active' => '0'])->assertRedirect('/outlet');
    $this->get('/outlet?search=Wilayah+Uji+Arsip')->assertOk()->assertDontSee($outlet->nama_outlet);
    $this->get('/outlet/nonaktif')->assertOk()->assertSee($outlet->nama_outlet)->assertSee('Aktifkan Kembali');
    $this->get('/penjualan-kantor/rekap?outlet_id='.$outlet->id)->assertOk()->assertSee('OLD-NOTA-OUTLET-123')->assertSee($outlet->nama_outlet);
    $this->getJson('/penjualan-kantor/outlet-options?selected_id='.$outlet->id)->assertOk()->assertJsonCount(0, 'results');
    $this->getJson('/penjualan-kantor/outlet-options?context=rekap&selected_id='.$outlet->id)->assertOk()->assertJsonCount(1, 'results');
    $this->patch("/outlet/{$outlet->id}/aktivasi", ['is_active' => '1', 'from_inactive' => '1'])
        ->assertRedirect('/outlet?show_nonaktif=1');
    $this->get('/outlet')->assertOk()->assertSee($outlet->nama_outlet)->assertSee('Nonaktifkan')->assertSee('Outlet Nonaktif');
    expect($outlet->fresh()->is_active)->toBeTrue();
});

it('hides inactive outlets from payment input search while preserving access to their receivables', function () {
    $active = activationOutlet('Outlet Aktif Pelunasan');
    $inactive = $active->replicate()->forceFill(['nama_outlet' => 'Outlet Nonaktif Pelunasan', 'is_active' => false]);
    $inactive->save();
    $balance = \App\Models\FinancialBalance::create([
        'account_type' => 'piutang', 'source_type' => 'test', 'source_id' => 123,
        'source_code' => 'NOTA-OUTLET-NONAKTIF', 'outlet_id' => $inactive->id, 'party_name' => $inactive->nama_outlet,
        'transaction_date' => '2027-01-02 10:00:00', 'payment_type' => 'Kredit', 'original_amount' => 100000,
        'paid_amount' => 0, 'deduction_amount' => 0, 'remaining_amount' => 100000, 'status' => 'unpaid',
    ]);
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->getJson(route('pelunasan.party_options', ['jenis' => 'piutang', 'q' => 'Outlet Aktif Pelunasan']))
        ->assertOk()->assertJsonPath('results.0.id', (string) $active->id)
        ->assertJsonPath('results.0.text', 'Outlet Aktif Pelunasan (Wilayah Uji Arsip)');
    $this->getJson(route('pelunasan.party_options', ['jenis' => 'piutang', 'selected_id' => $active->id]))
        ->assertOk()->assertJsonPath('results.0.text', 'Outlet Aktif Pelunasan (Wilayah Uji Arsip)');
    $this->getJson(route('pelunasan.party_options', ['jenis' => 'piutang', 'q' => 'Outlet Nonaktif Pelunasan']))
        ->assertOk()->assertJsonCount(0, 'results');
    $this->getJson(route('pelunasan.status_party_options', ['jenis' => 'piutang', 'q' => 'Outlet Nonaktif Pelunasan']))
        ->assertOk()->assertJsonPath('results.0.id', (string) $inactive->id);
    $this->get(route('pelunasan.index', ['jenis' => 'piutang', 'party_id' => $inactive->id, 'financial_balance_id' => $balance->id]))
        ->assertOk()->assertSee('Outlet Nonaktif Pelunasan (Wilayah Uji Arsip)')->assertSee('NOTA-OUTLET-NONAKTIF');
    $distributor = Distributor::create(['nama_distributor' => 'Distributor Pelunasan Uji', 'no_telp' => '0000000']);
    $this->getJson(route('pelunasan.party_options', ['jenis' => 'utang', 'selected_id' => $distributor->id]))
        ->assertOk()->assertJsonPath('results.0.text', 'Distributor Pelunasan Uji');
});

it('moves a zero-stock product out of new lookups while keeping it selectable in Kartu Stok', function () {
    $barang = activationBarang();
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])->assertRedirect('/barang');
    $this->get('/barang')->assertOk()->assertDontSee($barang->nama_barang)->assertSee('Barang Nonaktif');
    $this->get('/barang/nonaktif')->assertOk()->assertSee($barang->nama_barang)->assertSee('Aktifkan Kembali');
    $this->get('/barang/kartu-stok?barang_id='.$barang->id)->assertOk()->assertSee($barang->nama_barang);
    $this->get('/pembelian-barang')->assertOk()->assertDontSee($barang->nama_barang);
    $this->get('/penjualan-kantor/create')->assertOk()->assertDontSee($barang->nama_barang);
    $this->get('/barang-keluar/create')->assertOk()->assertDontSee($barang->nama_barang);
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '1'])->assertRedirect('/barang');
    $this->get('/barang')->assertOk()->assertSee($barang->nama_barang);
});

it('blocks product deactivation while stock remains', function () {
    $barang = activationBarang(1);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->from('/barang')
        ->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])
        ->assertRedirect('/barang')->assertSessionHasErrors('is_active');
    expect($barang->fresh()->is_active)->toBeTrue();
});

it('rejects a stale purchase input after the product was deactivated', function () {
    $barang = activationBarang();
    $distributor = Distributor::create(['nama_distributor' => 'Distributor Uji Arsip', 'no_telp' => '0000000']);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])->assertRedirect('/barang');
    $this->from('/pembelian-barang')->post('/pembelian-barang/store', [
        'kd_nota_p' => 'PB-PMD/1126-9001', 'distributor_id' => $distributor->id, 'jenis_pembayaran_id' => $cash->id,
        'items' => [['barang_id' => $barang->id, 'nama_barang' => $barang->nama_barang, 'qty' => 1, 'jenis' => 'dus', 'harga_beli' => 100]],
    ])->assertSessionHasErrors('is_active');
    expect($barang->fresh()->qtystok)->toBe(0);
    $this->assertDatabaseMissing('pembelian_barangs', ['kd_nota_p' => 'PB-PMD/1126-9001']);
});

it('keeps inactive lookups lazy and caps their response to ten names', function () {
    $first = activationOutlet('Last name on inactive page two');
    for ($i = 0; $i < 10; $i++) {
        $first->replicate()->forceFill(['nama_outlet' => 'Inactive fixture '.$i])->save();
    }
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    DB::table('outlets')->update(['is_active' => false]);
    DB::enableQueryLog();
    $this->get('/outlet')->assertOk()->assertDontSee($first->nama_outlet);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(collect($queries)->filter(fn ($query) => in_array(false, $query['bindings'], true))->all())->toBe([]);
    $this->get('/outlet/nonaktif')->assertOk()->assertDontSee($first->nama_outlet);
    $this->get('/outlet/nonaktif?page=2')->assertOk()->assertSee($first->nama_outlet);
});

it('forbids changing master activation without admin permission', function () {
    User::factory()->create(['is_admin' => true]);
    $outlet = activationOutlet();
    $barang = activationBarang();
    $this->actingAs(User::factory()->create(['is_admin' => false, 'page_access' => ['barang', 'outlet']]));
    $this->patch("/outlet/{$outlet->id}/aktivasi", ['is_active' => '0'])->assertForbidden();
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])->assertForbidden();
});

it('rejects a stale master edit that would put stock into a hidden product', function () {
    $barang = activationBarang();
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])->assertRedirect('/barang');
    $this->from('/barang')->put("/barang/{$barang->id}", [
        'nama_barang' => $barang->nama_barang, 'id_satuan' => $barang->id_satuan,
        'qtystok' => 1, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'harga_jual_dus' => 200,
    ])->assertSessionHasErrors('is_active');
    expect($barang->fresh()->qtystok)->toBe(0);
});

it('keeps a used product and its JSON purchase history when hard deletion is requested', function () {
    $barang = activationBarang();
    $distributor = Distributor::create(['nama_distributor' => 'Distributor Histori Uji Arsip', 'no_telp' => '0000000']);
    $purchase = PembelianBarang::create([
        'kd_nota_p' => 'PB-HISTORIAL-123', 'distributor_id' => $distributor->id, 'grand_total' => 100,
        'items' => [['barang_id' => $barang->id, 'nama_barang' => $barang->nama_barang, 'qty' => 1, 'jenis' => 'dus', 'harga_beli' => 100]],
    ]);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->from('/barang')->delete("/barang/{$barang->id}")->assertSessionHasErrors('barang');
    $this->assertDatabaseHas('barangs', ['id' => $barang->id]);
    expect($purchase->fresh()->items[0]['barang_id'])->toBe($barang->id);
});

it('omits an inactive product from the legacy purchase lookup by name', function () {
    $barang = activationBarang();
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])->assertRedirect('/barang');
    $this->getJson('/pembelian-barang/barang/'.rawurlencode($barang->nama_barang))->assertNotFound();
});

it('reads remaining legacy dispatch stock by line without deleting its historical reference', function () {
    $barang = activationBarang();
    $dispatch = TblBarangkeluar::create([
        'NO_NOTA_K' => 100, 'KD_NOTA_K' => 'BK-LEGACY-AR-100',
        'TGL_TRANSAKSI' => '2026-11-23', 'WKT_TRANSAKSI' => '10:00:00',
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'INFO_BARANGKELUAR' => [['barang_id' => (string) $barang->id, 'qty' => 2, 'jenis' => 'dus']],
    ]);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->from('/barang');
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])->assertSessionHasErrors('is_active');
    $dispatch->update(['SISA_STOK' => [['qty' => 0]]]);
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])->assertSessionHasNoErrors();
    expect($barang->fresh()->is_active)->toBeFalse();
    $this->from('/barang')->delete("/barang/{$barang->id}")->assertSessionHasErrors('barang');
    $this->assertDatabaseHas('barangs', ['id' => $barang->id]);
});

it('keeps products active when separately recorded excess stock remains unprocessed', function () {
    $barang = activationBarang();
    $header = TblKelebihanbarang::create(['KD_NOTA_KB' => 'KB-PENDING-AR-100', 'STS_BATAL' => false]);
    $header->items()->create([
        'KD_NOTA_KB' => $header->KD_NOTA_KB, 'ID_BARANG' => $barang->id, 'QTY' => 1,
        'JENIS' => 'dus', 'NAMA_SATUAN' => 'DUS',
    ]);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->from('/barang');
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])->assertSessionHasErrors('is_active');
    expect($barang->fresh()->is_active)->toBeTrue();
    $header->update(['STS_BATAL' => true]);
    $this->patch("/barang/{$barang->id}/aktivasi", ['is_active' => '0'])->assertSessionHasNoErrors();
    expect($barang->fresh()->is_active)->toBeFalse();
});
