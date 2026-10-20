<?php

use App\Models\Barang;
use App\Models\Satuan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('loads unit options only once for all barang edit modals', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    foreach (range(1, 10) as $id) {
        Barang::create(['nama_barang' => 'Payload '.$id, 'id_satuan' => $unit->id,
            'qtystok' => 10, 'harga_modal' => 1000, 'harga_jual_dus' => 1200,
            'harga_jual_pack' => 120, 'harga_jual_pcs' => 12, 'grand_total' => 10000]);
    }
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
    $this->actingAs($user)->get(route('barang.index'))->assertOk();
    expect(collect($queries)->filter(fn ($sql) => preg_match('/select \* from ["`]satuans["`]/i', $sql)))->toHaveCount(2);
});

it('keeps sales recap tooltip fields but omits unused route staff and financial snapshots', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $region = \App\Models\Wilayah::create(['nama_wilayah' => 'Payload region']);
    $status = \App\Models\StatusOutlet::create(['nama_status_outlet' => 'Payload status']);
    $outlet = \App\Models\Outlet::create(['nama_outlet' => 'Payload outlet', 'id_wilayah' => $region->id,
        'id_status_outlet' => $status->id, 'no_telp' => '08001']);
    $route = \App\Models\TblBarangkeluar::create(['NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-PAYLOAD',
        'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '12:00:00']);
    $sale = \App\Models\PenjualanSales::create(['kd_nota_p' => 'PJS-PAYLOAD', 'barang_keluar_id' => $route->id,
        'kd_nota_k' => $route->KD_NOTA_K, 'outlet_id' => $outlet->id, 'nama_user' => 'Tester',
        'tanggal_penjualan' => '2026-10-09 12:00:00', 'info_penjualan' => ['large' => str_repeat('x', 10000)]]);
    $routeLine = $route->items()->create(['KD_NOTA_K' => $route->KD_NOTA_K, 'QTY' => 3, 'SISA_QTY' => 0,
        'JENIS' => 'dus', 'NAMA_SATUAN' => 'DUS']);
    $line = $sale->items()->create(['barang_keluar_item_id' => $routeLine->id, 'qty' => 2, 'jenis' => 'dus', 'nama_satuan' => 'DUS', 'harga_jual' => 100, 'total_harga' => 200,
        'info_barang' => ['nama_barang' => 'Historical regular']]);
    $line->itemBonuses()->create(['barang_keluar_item_id' => $routeLine->id, 'qty' => 1, 'jenis' => 'dus', 'nama_satuan' => 'DUS',
        'info_barang' => ['nama_barang' => 'Historical bonus']]);
    $response = $this->actingAs($user)->get(route('penjualan_sales.rekap'))->assertOk()
        ->assertSee('Historical regular: 2')->assertSee('Historical bonus: 1');
    $row = $response->viewData('penjualan')->first();
    expect($row->relationLoaded('barangKeluar'))->toBeFalse()
        ->and(array_key_exists('info_penjualan', $row->getAttributes()))->toBeFalse()
        ->and($row->items->first()->relationLoaded('itemBonuses'))->toBeTrue();
});

it('uses a loaded surplus quantity aggregate without another query', function () {
    $item = (new \App\Models\KelebihanBarangItem())->forceFill(['id' => 999,
        'QTY' => 5, 'active_processed_qty' => 2]);
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
    expect($item->remainingQuantity())->toBe(3)->and($queries)->toBeEmpty();
});

it('aggregates pemutihan totals without hydrating all matching process items', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $retur = DB::table('retur_barangs')->insertGetId(['kode_retur' => 'RT-PAYLOAD',
        'source_type' => 'main_stock', 'nama_user' => 'Tester', 'tanggal_retur' => '2026-10-09 09:00:00']);
    $item = DB::table('retur_barang_items')->insertGetId(['retur_barang_id' => $retur, 'nama_barang' => 'Damage product',
        'qty_dijual' => 100, 'qty_retur' => 100, 'qty_sisa' => 100, 'jenis' => 'dus', 'nama_satuan' => 'DUS',
        'harga_satuan' => 100, 'nilai_retur' => 10000, 'alasan' => 'Test']);
    $stock = DB::table('retur_stocks')->insertGetId(['retur_barang_item_id' => $item, 'kode_retur' => 'RT-PAYLOAD',
        'nama_barang' => 'Damage product', 'jenis' => 'dus', 'nama_satuan' => 'DUS', 'qty_diterima' => 100, 'qty_sisa' => 100]);
    foreach (range(1, 30) as $id) {
        $process = DB::table('retur_barang_processes')->insertGetId(['retur_barang_id' => $retur,
            'kode_proses' => 'DAMAGE-'.$id, 'process_type' => \App\Models\ReturBarangProcess::TYPE_DAMAGED,
            'nama_user' => 'Tester', 'tanggal_proses' => '2026-10-09 10:00:00']);
        DB::table('retur_barang_process_items')->insert(['retur_barang_process_id' => $process,
            'retur_stock_id' => $stock, 'nama_barang' => 'Damage product', 'qty' => 2, 'jenis' => 'dus', 'nama_satuan' => 'DUS',
            'harga_satuan' => 0, 'created_at' => '2026-10-09 10:00:00']);
    }
    $retrieved = 0;
    \App\Models\ReturBarangProcessItem::retrieved(function () use (&$retrieved) { $retrieved++; });
    $response = $this->actingAs($user)->get(route('retur_barang.pemutihan'))->assertOk();
    expect($retrieved)->toBe(10)->and($response->viewData('totalQty'))->toBe(60)
        ->and($response->viewData('totalMoneyLoss'))->toBe(6000);
});
