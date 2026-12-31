<?php

use App\Models\Barang;
use App\Models\Karyawan;
use App\Models\KelebihanBarangItem;
use App\Models\KelebihanBarangProcess;
use App\Models\KelebihanBarangProcessItem;
use App\Models\Outlet;
use App\Models\PenjualanSales;
use App\Models\Satuan;
use App\Models\StatusOutlet;
use App\Models\StatusKaryawan;
use App\Models\TblBarangkeluar;
use App\Models\TblKelebihanbarang;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Support\Facades\DB;

function kelebihanBarangTestContext(): array
{
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar']);
    $status = StatusKaryawan::create(['nama_status_karyawan' => 'sales']);
    $sales = Karyawan::create([
        'nama_karyawan' => 'Sales Kelebihan',
        'id_status_karyawan' => $status->id,
        'no_telp' => '08123456789',
    ]);
    $satuan = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $barang = Barang::create([
        'nama_barang' => 'Barang Lebih Test',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 20,
        'stok_super_sub' => 30,
        'harga_modal' => 1000,
        'grand_total' => 10000,
    ]);

    $route = TblBarangkeluar::create([
        'NO_NOTA_K' => 1,
        'KD_NOTA_K' => 'BK-PMD/0826-0001',
        'ID_WILAYAH' => $wilayah->id,
        'ID_ADMIN' => $user->id,
        'ID_SALES' => $sales->id,
        'TGL_TRANSAKSI' => now()->toDateString(),
        'WKT_TRANSAKSI' => now()->format('H:i:s'),
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
    ]);
    $line = $route->items()->create([
        'KD_NOTA_K' => $route->KD_NOTA_K,
        'ID_BARANG' => $barang->id,
        'QTY' => 4,
        'SISA_QTY' => 4,
        'JENIS' => 'dus',
        'NAMA_SATUAN' => 'Dus',
        'INFO_BARANG' => ['nama_barang' => $barang->nama_barang],
    ]);
    $barang->update(['qtystok' => 6, 'grand_total' => 6000]);

    return compact('user', 'wilayah', 'sales', 'barang', 'route', 'line');
}


it('records excess first and updates stock exactly once when returned', function () {
    $context = kelebihanBarangTestContext();

    $response = $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'catatan' => 'Selisih saat bongkar mobil',
        'items' => [[
            'item_id' => $context['line']->id,
            'qty' => 2,
        ]],
    ]);

    $header = TblKelebihanbarang::firstOrFail();
    $item = KelebihanBarangItem::firstOrFail();
    $response->assertRedirect(route('tbl_kelebihanbarang.show', $header));

    expect($header->KD_NOTA_KB)->toStartWith('LB-PMD/')
        ->and($header->STS)->toBe(TblKelebihanbarang::STATUS_PENDING)
        ->and($header->BARANG_KELUAR_ID)->toBe($context['route']->id)
        ->and($item->QTY)->toBe(2)
        ->and($context['barang']->fresh()->qtystok)->toBe(6);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.return_stock', $header), [
        'catatan' => 'Diterima gudang',
        'items' => [[
            'item_id' => $item->id,
            'catatan' => 'Barang baik masuk stok',
        ]],
    ])->assertRedirect(route('tbl_kelebihanbarang.show', $header));

    expect($header->fresh()->STS)->toBe(TblKelebihanbarang::STATUS_RETURNED)
        ->and($header->fresh()->TGL_KEMBALI)->not->toBeNull()
        ->and($context['barang']->fresh()->qtystok)->toBe(8)
        ->and(KelebihanBarangProcess::count())->toBe(1)
        ->and(KelebihanBarangProcessItem::firstOrFail()->CATATAN)->toBe('Barang baik masuk stok');

    $this->actingAs($context['user'])
        ->get(route('tbl_kelebihanbarang.show', $header))
        ->assertOk()
        ->assertSee($header->KD_NOTA_KB)
        ->assertSee('Selesai Diproses');
    $this->actingAs($context['user'])
        ->get(route('tbl_kelebihanbarang.print', $header))
        ->assertOk()
        ->assertSee($header->KD_NOTA_KB);

    $this->actingAs($context['user'])
        ->post(route('tbl_kelebihanbarang.return_stock', $header))
        ->assertStatus(302);

    expect($context['barang']->fresh()->qtystok)->toBe(8);

    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.closing', $context['route']), [
        'sisa_stok' => [['item_id' => $context['line']->id, 'qty' => 1]],
    ])->assertRedirect(route('tbl_barangkeluar.detail', $context['route']));

    expect($context['barang']->fresh()->qtystok)->toBe(12);
});

it('cancels pending excess without changing warehouse stock', function () {
    $context = kelebihanBarangTestContext();

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.cancel', $header), [
        'catatan_pembatalan' => 'Salah input',
    ])->assertRedirect(route('tbl_kelebihanbarang.show', $header));

    expect($header->fresh()->STS_BATAL)->toBeTrue()
        ->and($context['barang']->fresh()->qtystok)->toBe(6);
});

it('reverses returned stock when a completed excess transaction is cancelled', function () {
    $context = kelebihanBarangTestContext();

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.return_stock', $header));

    expect($context['barang']->fresh()->qtystok)->toBe(8);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.cancel', $header), [
        'catatan_pembatalan' => 'Dibatalkan setelah pemeriksaan',
    ])->assertRedirect(route('tbl_kelebihanbarang.show', $header));

    expect($context['barang']->fresh()->qtystok)->toBe(6)
        ->and($header->fresh()->STS_BATAL)->toBeTrue()
        ->and(KelebihanBarangProcess::firstOrFail()->STS_BATAL)->toBeTrue()
        ->and(KelebihanBarangProcessItem::firstOrFail()->STS)->toBe(0);
});

it('converts a custom two-unit surplus return and reverses it safely on cancellation', function () {
    config()->set('features.custom_units', true);
    $context = kelebihanBarangTestContext();
    $context['barang']->satuan->update(['custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => null, 'pcs' => null]);
    $context['barang']->update(['qtystok' => 1, 'stok_sub' => 8, 'stok_super_sub' => 0, 'grand_total' => 1000]);
    $context['line']->update(['JENIS' => 'pack', 'NAMA_SATUAN' => 'Ikat']);
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id, 'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ])->assertSessionHasNoErrors();
    $header = TblKelebihanbarang::firstOrFail();
    $this->post(route('tbl_kelebihanbarang.return_stock', $header))->assertSessionHasNoErrors();
    expect($context['barang']->fresh()->qtystok)->toBe(2)->and($context['barang']->fresh()->stok_sub)->toBe(0);
    $this->post(route('tbl_kelebihanbarang.cancel', $header), ['catatan_pembatalan' => 'Test'])->assertSessionHasNoErrors();
    expect($context['barang']->fresh()->qtystok)->toBe(1)->and($context['barang']->fresh()->stok_sub)->toBe(8);
});

it('rejects an excess item that belongs to another barang keluar route', function () {
    $context = kelebihanBarangTestContext();
    $otherRoute = TblBarangkeluar::create([
        'NO_NOTA_K' => 2,
        'KD_NOTA_K' => 'BK-PMD/0826-0002',
        'ID_WILAYAH' => $context['wilayah']->id,
        'ID_ADMIN' => $context['user']->id,
        'TGL_TRANSAKSI' => now()->toDateString(),
        'WKT_TRANSAKSI' => now()->format('H:i:s'),
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
    ]);
    $otherLine = $otherRoute->items()->create([
        'KD_NOTA_K' => $otherRoute->KD_NOTA_K,
        'ID_BARANG' => $context['barang']->id,
        'QTY' => 1,
        'SISA_QTY' => 1,
        'JENIS' => 'dus',
        'NAMA_SATUAN' => 'Dus',
    ]);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $otherLine->id, 'qty' => 1]],
    ])->assertSessionHasErrors('items');

    expect(TblKelebihanbarang::count())->toBe(0)
        ->and($context['barang']->fresh()->qtystok)->toBe(6);
});

it('classifies newly saved legacy-style return processes as stock returns', function () {
    $context = kelebihanBarangTestContext();

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.return_stock', $header), [
        'items' => [['item_id' => $item->id, 'catatan' => 'legacy form payload']],
    ])->assertRedirect(route('tbl_kelebihanbarang.show', $header));

    expect(KelebihanBarangProcess::firstOrFail()->TIPE_PROSES)
        ->toBe(KelebihanBarangProcess::TYPE_RETURN_STOCK);
});

it('persists outlet sale price snapshots and counts only active process quantities as consumed', function () {
    $context = kelebihanBarangTestContext();

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 5]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();
    $status = StatusOutlet::create(['nama_status_outlet' => 'Aktif']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Uji Kelebihan',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $context['wilayah']->id,
        'no_telp' => 812345678,
    ]);

    $saleId = DB::table('tbl_proseskelebihanbarang')->insertGetId([
        'KELEBIHAN_BARANG_ID' => $header->id,
        'KD_NOTA_KB' => $header->KD_NOTA_KB,
        'TIPE_PROSES' => KelebihanBarangProcess::TYPE_OUTLET_SALE,
        'KD_NOTA_PROSES' => 'PJO-KLB-PMD/1026-0001',
        'ID_OUTLET' => $outlet->id,
        'TOTAL_HARGA' => 25000,
        'ID_ADMIN' => $context['user']->id,
        'TGL_TRANSAKSI' => now()->toDateString(),
        'WKT_TRANSAKSI' => now()->format('H:i:s'),
        'STS_BATAL' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('tbl_keranjangproseskelebihan')->insert([
        'PROSES_KELEBIHAN_ID' => $saleId,
        'KELEBIHAN_BARANG_ITEM_ID' => $item->id,
        'KD_NOTA_KB' => $header->KD_NOTA_KB,
        'ID_BARANG' => $context['barang']->id,
        'NAMA_BARANG' => $context['barang']->nama_barang,
        'NAMA_SATUAN' => 'Dus',
        'QTY' => 2,
        'JENIS' => 'dus',
        'STS' => 1,
        'HARGA_JUAL' => 12500,
        'TOTAL_HARGA' => 25000,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $returnId = DB::table('tbl_proseskelebihanbarang')->insertGetId([
        'KELEBIHAN_BARANG_ID' => $header->id,
        'KD_NOTA_KB' => $header->KD_NOTA_KB,
        'TIPE_PROSES' => KelebihanBarangProcess::TYPE_RETURN_STOCK,
        'ID_ADMIN' => $context['user']->id,
        'TGL_TRANSAKSI' => now()->toDateString(),
        'WKT_TRANSAKSI' => now()->format('H:i:s'),
        'STS_BATAL' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('tbl_keranjangproseskelebihan')->insert([
        'PROSES_KELEBIHAN_ID' => $returnId,
        'KELEBIHAN_BARANG_ITEM_ID' => $item->id,
        'KD_NOTA_KB' => $header->KD_NOTA_KB,
        'ID_BARANG' => $context['barang']->id,
        'NAMA_BARANG' => $context['barang']->nama_barang,
        'NAMA_SATUAN' => 'Dus',
        'QTY' => 1,
        'JENIS' => 'dus',
        'STS' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cancelledSaleId = DB::table('tbl_proseskelebihanbarang')->insertGetId([
        'KELEBIHAN_BARANG_ID' => $header->id,
        'KD_NOTA_KB' => $header->KD_NOTA_KB,
        'TIPE_PROSES' => KelebihanBarangProcess::TYPE_OUTLET_SALE,
        'KD_NOTA_PROSES' => 'PJO-KLB-PMD/1026-0002',
        'ID_OUTLET' => $outlet->id,
        'TOTAL_HARGA' => 12500,
        'ID_ADMIN' => $context['user']->id,
        'TGL_TRANSAKSI' => now()->toDateString(),
        'WKT_TRANSAKSI' => now()->format('H:i:s'),
        'STS_BATAL' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('tbl_keranjangproseskelebihan')->insert([
        'PROSES_KELEBIHAN_ID' => $cancelledSaleId,
        'KELEBIHAN_BARANG_ITEM_ID' => $item->id,
        'KD_NOTA_KB' => $header->KD_NOTA_KB,
        'ID_BARANG' => $context['barang']->id,
        'NAMA_BARANG' => $context['barang']->nama_barang,
        'NAMA_SATUAN' => 'Dus',
        'QTY' => 1,
        'JENIS' => 'dus',
        'STS' => 0,
        'HARGA_JUAL' => 12500,
        'TOTAL_HARGA' => 12500,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(KelebihanBarangProcess::findOrFail($saleId)->TOTAL_HARGA)->toBe(25000)
        ->and(KelebihanBarangProcess::findOrFail($saleId)->outlet->nama_outlet)->toBe('Outlet Uji Kelebihan')
        ->and($item->fresh()->remainingQuantity())->toBe(2);
});

it('sells only available excess to an outlet without changing master stock or normal sales', function () {
    $context = kelebihanBarangTestContext();
    $status = StatusOutlet::create(['nama_status_outlet' => 'Aktif']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Penjualan Lebih',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $context['wilayah']->id,
        'no_telp' => 812345678,
    ]);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 5]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();
    $stockBefore = $context['barang']->fresh()->only(['qtystok', 'stok_sub', 'stok_super_sub', 'grand_total']);
    $salesBefore = PenjualanSales::count();

    $this->actingAs($context['user'])->post(
        route('tbl_kelebihanbarang.outlet_sale.store', $header),
        [
            'outlet_id' => $outlet->id,
            'transaction_at' => now()->toDateString(),
            'catatan' => 'Kelebihan dijual ke outlet',
            'items' => [['item_id' => $item->id, 'qty' => 2, 'harga_jual' => 12500]],
        ]
    )->assertRedirect(route('tbl_kelebihanbarang.show', $header));

    $sale = KelebihanBarangProcess::where('TIPE_PROSES', KelebihanBarangProcess::TYPE_OUTLET_SALE)->firstOrFail();

    expect($sale->KD_NOTA_PROSES)->toStartWith('PJO-KLB-PMD/')
        ->and($sale->ID_OUTLET)->toBe($outlet->id)
        ->and($sale->TOTAL_HARGA)->toBe(25000)
        ->and($sale->items()->firstOrFail()->HARGA_JUAL)->toBe(12500)
        ->and($item->fresh()->remainingQuantity())->toBe(3)
        ->and($context['barang']->fresh()->only(['qtystok', 'stok_sub', 'stok_super_sub', 'grand_total']))->toBe($stockBefore)
        ->and(PenjualanSales::count())->toBe($salesBefore);
});

it('carries quantities selected in Proses Stok into outlet sales and prefills the master unit price', function () {
    $context = kelebihanBarangTestContext();
    $context['barang']->update(['harga_jual_dus' => 12500]);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 5]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();

    $selectedItemsUrl = route('tbl_kelebihanbarang.outlet_sale.create', $header)
        .'?'.http_build_query(['items' => [['item_id' => $item->id, 'qty' => 3]]]);

    $this->actingAs($context['user'])
        ->get($selectedItemsUrl)
        ->assertOk()
        ->assertSee('type="hidden" name="items[0][qty]" class="sale-qty" value="3"', false)
        ->assertSee('name="items[0][harga_jual]" class="form-control text-end sale-price" value="12500"', false)
        ->assertDontSee('type="number" name="items[0][qty]"', false);
});

it('shows a searchable outlet selector limited to the barang keluar wilayah', function () {
    $context = kelebihanBarangTestContext();
    $status = StatusOutlet::create(['nama_status_outlet' => 'Aktif']);
    $matchingOutlet = Outlet::create([
        'nama_outlet' => 'Outlet Makassar Terpilih',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $context['wilayah']->id,
        'no_telp' => 812345678,
    ]);
    $otherWilayah = Wilayah::create(['nama_wilayah' => 'Parepare']);
    Outlet::create([
        'nama_outlet' => 'Outlet Parepare Tidak Terpilih',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $otherWilayah->id,
        'no_telp' => 812345679,
    ]);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('tbl_kelebihanbarang.outlet_sale.create', [
            $header,
            'items' => [['item_id' => $item->id, 'qty' => 1]],
        ]))
        ->assertOk()
        ->assertSee('Outlet</label>', false)
        ->assertDontSee('Outlet Pembeli')
        ->assertSee($matchingOutlet->nama_outlet)
        ->assertDontSee('Outlet Parepare Tidak Terpilih')
        ->assertSee("jQuery('#outletSelect').select2(", false)
        ->assertSee("jQuery('#outletSelect').on('change', updateOutletInfo)", false);
});

it('rejects outlet sales to an outlet outside the barang keluar wilayah', function () {
    $context = kelebihanBarangTestContext();
    $status = StatusOutlet::create(['nama_status_outlet' => 'Aktif']);
    $otherWilayah = Wilayah::create(['nama_wilayah' => 'Parepare']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Wilayah Berbeda',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $otherWilayah->id,
        'no_telp' => 812345679,
    ]);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();

    $this->actingAs($context['user'])
        ->post(route('tbl_kelebihanbarang.outlet_sale.store', $header), [
            'outlet_id' => $outlet->id,
            'transaction_at' => now()->toDateString(),
            'items' => [['item_id' => $item->id, 'qty' => 1, 'harga_jual' => 1000]],
        ])
        ->assertSessionHasErrors('outlet_id');

    expect(KelebihanBarangProcess::where('TIPE_PROSES', KelebihanBarangProcess::TYPE_OUTLET_SALE)->count())->toBe(0);
});

it('requires selected Proses Stok quantities before opening the outlet-sale form', function () {
    $context = kelebihanBarangTestContext();
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('tbl_kelebihanbarang.outlet_sale.create', $header))
        ->assertSessionHasErrors('items');
});

it('rejects outlet-sale quantities above the current Proses Stok remainder', function () {
    $context = kelebihanBarangTestContext();
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();
    $selectedItemsUrl = route('tbl_kelebihanbarang.outlet_sale.create', $header)
        .'?'.http_build_query(['items' => [['item_id' => $item->id, 'qty' => 3]]]);

    $this->actingAs($context['user'])
        ->get($selectedItemsUrl)
        ->assertSessionHasErrors('items');
});

it('places the outlet-sale action inside the renamed Proses Stok form', function () {
    $context = kelebihanBarangTestContext();
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();

    $response = $this->actingAs($context['user'])->get(route('tbl_kelebihanbarang.show', $header));
    $response->assertOk()
        ->assertSee('Proses Stok')
        ->assertSee('QTY Proses')
        ->assertSee('items[${selectedCount}][qty]', false)
        ->assertDontSee('Proses Kembali Stok');

    $html = $response->getContent();
    $formStart = strpos($html, 'id="returnStockForm"');
    $formEnd = strpos($html, '</form>', $formStart);
    $outletButton = strpos($html, 'id="outletSaleButton"');

    expect($outletButton)->toBeGreaterThan($formStart)->toBeLessThan($formEnd);
});

it('restores sale availability on cancellation and reverses only active stock-return quantities on parent cancellation', function () {
    $context = kelebihanBarangTestContext();
    $status = StatusOutlet::create(['nama_status_outlet' => 'Aktif']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Batal Lebih',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $context['wilayah']->id,
        'no_telp' => 812345679,
    ]);
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 5]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();
    $salePayload = [
        'outlet_id' => $outlet->id,
        'transaction_at' => now()->toDateString(),
        'items' => [['item_id' => $item->id, 'qty' => 2, 'harga_jual' => 10000]],
    ];
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.outlet_sale.store', $header), $salePayload);
    $sale = KelebihanBarangProcess::where('TIPE_PROSES', KelebihanBarangProcess::TYPE_OUTLET_SALE)->firstOrFail();

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.processes.cancel', $sale))
        ->assertRedirect(route('tbl_kelebihanbarang.show', $header));

    expect($item->fresh()->remainingQuantity())->toBe(5)
        ->and($context['barang']->fresh()->qtystok)->toBe(6);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.outlet_sale.store', $header), $salePayload);
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.return_stock', $header), [
        'items' => [['item_id' => $item->id, 'qty' => 1]],
    ]);

    expect($item->fresh()->remainingQuantity())->toBe(2)
        ->and($context['barang']->fresh()->qtystok)->toBe(7);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.cancel', $header), [
        'catatan_pembatalan' => 'Koreksi transaksi',
    ])->assertRedirect(route('tbl_kelebihanbarang.show', $header));

    expect($context['barang']->fresh()->qtystok)->toBe(6)
        ->and($header->fresh()->STS_BATAL)->toBeTrue()
        ->and(KelebihanBarangProcess::where('KELEBIHAN_BARANG_ID', $header->id)->where('STS_BATAL', false)->count())->toBe(0)
        ->and(KelebihanBarangProcessItem::where('KELEBIHAN_BARANG_ITEM_ID', $item->id)->where('STS', 1)->count())->toBe(0);
});

it('rejects outlet sales from another excess transaction and quantities above the available balance', function () {
    $context = kelebihanBarangTestContext();
    $status = StatusOutlet::create(['nama_status_outlet' => 'Aktif']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Validasi Lebih',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $context['wilayah']->id,
        'no_telp' => 812345680,
    ]);
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 2]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();
    $payload = [
        'outlet_id' => $outlet->id,
        'transaction_at' => now()->toDateString(),
        'items' => [['item_id' => $item->id, 'qty' => 3, 'harga_jual' => 1000]],
    ];

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.outlet_sale.store', $header), $payload)
        ->assertSessionHasErrors('items');

    expect(KelebihanBarangProcess::count())->toBe(0)
        ->and($context['barang']->fresh()->qtystok)->toBe(6);
});

it('lists, details, and prints only Kelebihan outlet-sale processes', function () {
    $context = kelebihanBarangTestContext();
    $status = StatusOutlet::create(['nama_status_outlet' => 'Aktif']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Rekap Lebih',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $context['wilayah']->id,
        'no_telp' => 812345681,
    ]);

    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.store'), [
        'barang_keluar_id' => $context['route']->id,
        'tanggal_transaksi' => now()->toDateString(),
        'items' => [['item_id' => $context['line']->id, 'qty' => 4]],
    ]);
    $header = TblKelebihanbarang::firstOrFail();
    $item = $header->items()->firstOrFail();
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.outlet_sale.store', $header), [
        'outlet_id' => $outlet->id,
        'transaction_at' => now()->toDateString(),
        'items' => [['item_id' => $item->id, 'qty' => 2, 'harga_jual' => 7500]],
    ]);
    $sale = KelebihanBarangProcess::where('TIPE_PROSES', KelebihanBarangProcess::TYPE_OUTLET_SALE)->firstOrFail();
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.outlet_sale.store', $header), [
        'outlet_id' => $outlet->id,
        'transaction_at' => now()->toDateString(),
        'items' => [['item_id' => $item->id, 'qty' => 1, 'harga_jual' => 3000]],
    ]);
    $secondSale = KelebihanBarangProcess::where('TIPE_PROSES', KelebihanBarangProcess::TYPE_OUTLET_SALE)
        ->where('id', '<>', $sale->id)
        ->firstOrFail();
    $this->actingAs($context['user'])->post(route('tbl_kelebihanbarang.return_stock', $header), [
        'items' => [['item_id' => $item->id, 'qty' => 1]],
    ]);
    $stockReturn = KelebihanBarangProcess::where('TIPE_PROSES', KelebihanBarangProcess::TYPE_RETURN_STOCK)->firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('tbl_kelebihanbarang.outlet_sales', [
            'search' => $sale->KD_NOTA_PROSES,
            'from_date' => now()->toDateString(),
            'to_date' => now()->toDateString(),
            'status' => 'active',
            'per_page' => 5,
        ]))
        ->assertOk()
        ->assertSee($sale->KD_NOTA_PROSES)
        ->assertSee($outlet->nama_outlet)
        ->assertDontSee('Kembali Stok');

    $this->actingAs($context['user'])
        ->get(route('tbl_kelebihanbarang.processes.show', $sale))
        ->assertOk()
        ->assertSee('Detail Penjualan Outlet')
        ->assertSee($header->KD_NOTA_KB)
        ->assertSee('Rp 15.000');

    $this->actingAs($context['user'])
        ->get(route('tbl_kelebihanbarang.processes.print', $sale))
        ->assertOk()
        ->assertSee('Nota Penjualan Outlet')
        ->assertSee($sale->KD_NOTA_PROSES)
        ->assertSee('alt="Logo PMD"', false)->assertSee('PUTRA MANDIRI')
        ->assertSee('PJO-KLB-PMD')
        ->assertSee('color: #000');

    $this->actingAs($context['user'])
        ->get(route('tbl_kelebihanbarang.outlet_sales.print', ['ids' => [$sale->id, $secondSale->id]]))
        ->assertOk()
        ->assertSee('Rekap Penjualan Outlet')
        ->assertSee($sale->KD_NOTA_PROSES)
        ->assertSee($secondSale->KD_NOTA_PROSES)
        ->assertSee('Total Item')
        ->assertSee('Rp 18.000,-')
        ->assertDontSee('Informasi Outlet');

    $this->actingAs($context['user'])
        ->get(route('tbl_kelebihanbarang.outlet_sales.print', ['ids' => [$sale->id, $stockReturn->id]]))
        ->assertSessionHasErrors('ids');
});
