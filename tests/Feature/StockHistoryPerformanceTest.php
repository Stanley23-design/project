<?php

use App\Models\Barang;
use App\Models\Distributor;
use App\Models\PembelianBarang;
use App\Models\Satuan;
use App\Models\User;
use App\Queries\StockMovementQuery;
use Illuminate\Support\Facades\DB;

function stockPerformanceContext(): array
{
    $user = User::factory()->create(['is_admin' => true]);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $product = Barang::create(['nama_barang' => 'Stock product', 'id_satuan' => $unit->id,
        'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 1000,
        'harga_jual_dus' => 1200, 'harga_jual_pack' => 120, 'harga_jual_pcs' => 12, 'grand_total' => 10000]);
    $supplier = Distributor::create(['nama_distributor' => 'Stock supplier', 'no_telp' => '08002']);

    return compact('user', 'product', 'supplier');
}

it('uses marked custom unit snapshots while preserving the unit display of legacy movements', function () {
    $context = stockPerformanceContext();
    foreach ([['PB-CUSTOM', 'Ikat', true], ['PB-LEGACY', 'Old legacy label', false]] as [$code, $label, $custom]) {
        $item = ['barang_id' => $context['product']->id, 'nama_barang' => 'Stock product', 'qty' => 1, 'jenis' => 'pack', 'nama_satuan' => $label, 'harga_beli' => 100];
        if ($custom) $item['custom_unit_snapshot'] = 'custom-v1';
        DB::table('pembelian_barangs')->insert(['kd_nota_p' => $code, 'distributor_id' => $context['supplier']->id, 'created_at' => '2026-10-09 12:00:00', 'items' => json_encode([$item]), 'bonus' => '[]']);
    }
    $rows = app(StockMovementQuery::class)->query($context['product']->id, null, null)->get()->keyBy('kode_nota');
    expect($rows['PB-CUSTOM']->jenis_satuan)->toBe('IKAT')->and($rows['PB-LEGACY']->jenis_satuan)->toBe('PACK');
});

it('shows marked custom dispatch unit names but keeps legacy dispatch unit displays', function () {
    $context = stockPerformanceContext();
    foreach ([['BK-CUSTOM', 'Ikat', true], ['BK-LEGACY', 'Old legacy label', false]] as $index => [$code, $label, $custom]) {
        $id = DB::table('tbl_barangkeluar')->insertGetId(['NO_NOTA_K' => $index + 1, 'KD_NOTA_K' => $code, 'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '09:00:00']);
        $info = ['nama_barang' => 'Stock product'];
        if ($custom) $info['custom_unit_snapshot'] = 'custom-v1';
        DB::table('tbl_keranjangbarangkeluar')->insert(['BARANG_KELUAR_ID' => $id, 'KD_NOTA_K' => $code, 'ID_BARANG' => $context['product']->id, 'QTY' => 1, 'SISA_QTY' => 1, 'JENIS' => 'pack', 'NAMA_SATUAN' => $label, 'INFO_BARANG' => json_encode($info)]);
    }
    $rows = app(StockMovementQuery::class)->query($context['product']->id, null, null)->get()->keyBy('kode_nota');
    expect($rows['BK-CUSTOM']->jenis_satuan)->toBe('IKAT')->and($rows['BK-LEGACY']->jenis_satuan)->toBe('PACK');
});

it('paginates movements without hydrating all purchase headers', function () {
    $context = stockPerformanceContext();
    for ($i = 1; $i <= 30; $i++) {
        DB::table('pembelian_barangs')->insert(['kd_nota_p' => 'PB-STOCK-'.$i,
            'distributor_id' => $context['supplier']->id, 'created_at' => '2026-10-09 12:00:00',
            'items' => json_encode([['barang_id' => $context['product']->id, 'nama_barang' => 'Stock product',
                'qty' => 2, 'jenis' => 'dus', 'harga_beli' => 100, 'bonus' => [[
                    'barang_id' => $context['product']->id, 'nama_barang' => 'Bonus', 'qty' => 1,
                    'jenis' => 'pack', 'total_nilai' => 0]]]]),
            'bonus' => json_encode([['barang_id' => $context['product']->id, 'nama_barang' => 'Nota bonus',
                'qty' => 1, 'jenis' => 'pcs', 'total_nilai' => 0]])]);
    }
    $retrieved = 0;
    PembelianBarang::retrieved(function () use (&$retrieved) { $retrieved++; });
    $first = $this->actingAs($context['user'])->get(route('barang.stock_history', ['per_page' => 10]));
    $first->assertOk();
    $rows = $first->viewData('rows');
    expect($rows->total())->toBe(90)->and($rows->count())->toBe(10)->and($retrieved)->toBe(0);
    $second = $this->get(route('barang.stock_history', ['page' => 2]))->assertOk()->viewData('rows');
    $key = fn ($row) => $row['kode_nota'].'|'.$row['nama_barang'];
    expect($rows->getCollection()->map($key)->intersect($second->getCollection()->map($key)))->toBeEmpty();
});

it('uses the same single office ledger as the source relation without duplicating nota bonuses', function () {
    $context = stockPerformanceContext();
    $region = \App\Models\Wilayah::create(['nama_wilayah' => 'Stock region']);
    $status = \App\Models\StatusOutlet::create(['nama_status_outlet' => 'Stock status']);
    $outlet = \App\Models\Outlet::create(['nama_outlet' => 'Stock office', 'id_wilayah' => $region->id,
        'id_status_outlet' => $status->id, 'no_telp' => '08001']);
    DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'PK-STOCK-DUP', 'outlet_id' => $outlet->id,
        'tanggal_penjualan' => '2026-10-09 12:00:00', 'items' => '[]', 'grand_total' => 0]);
    foreach ([1, 9] as $qty) {
        DB::table('tbl_penjualankantor')->insert(['kd_nota_beli' => 'PK-STOCK-DUP', 'nama_user' => 'Tester',
            'bonus' => json_encode([['barang_id' => $context['product']->id, 'nama_barang' => 'First ledger bonus', 'qty' => $qty,
                'jenis' => 'dus', 'total_nilai' => 0]])]);
    }
    $rows = app(StockMovementQuery::class)->query($context['product']->id, null, null)->get();
    expect($rows)->toHaveCount(1)->and((int) $rows->first()->qty)->toBe(1);
});

it('reads uppercase route snapshots with bounded queries and leaves stock unchanged', function () {
    $context = stockPerformanceContext();
    for ($i = 1; $i <= 30; $i++) {
        $id = DB::table('tbl_barangkeluar')->insertGetId(['NO_NOTA_K' => $i, 'KD_NOTA_K' => 'BK-STOCK-'.$i,
            'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '09:00:00']);
        DB::table('tbl_keranjangbarangkeluar')->insert(['BARANG_KELUAR_ID' => $id, 'KD_NOTA_K' => 'BK-STOCK-'.$i,
            'ID_BARANG' => $context['product']->id, 'QTY' => 2, 'SISA_QTY' => 2, 'JENIS' => 'dus',
            'NAMA_SATUAN' => 'DUS', 'INFO_BARANG' => json_encode(['NAMA_BARANG' => 'Historical name', 'TOTAL_HARGA' => 0])]);
    }
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
    $rows = $this->actingAs($context['user'])->get(route('barang.stock_history', [
        'barang_id' => $context['product']->id, 'from' => '2026-10-09', 'to' => '2026-10-09',
    ]))->assertOk()->viewData('rows');
    expect($rows->total())->toBe(30)->and($rows->items()[0]['nama_barang'])->toBe('Historical name')
        ->and($rows->items()[0]['total_harga'])->toBe(0)->and(count($queries))->toBeLessThan(10);
    expect($context['product']->fresh()->qtystok)->toBe(10);
    expect(collect($queries)->filter(fn ($sql) => preg_match('/^\s*(insert|update|delete)\b/i', $sql)))->toBeEmpty();
    expect($this->get(route('barang.stock_history', ['from' => '2026-10-10']))->assertOk()->viewData('rows')->total())->toBe(0);
});

it('includes surplus stock returns but not surplus outlet sale instruments', function () {
    $context = stockPerformanceContext();
    $header = DB::table('tbl_kelebihanbarang')->insertGetId(['KD_NOTA_KB' => 'LB-STOCK']);
    foreach (['return_stock', 'outlet_sale'] as $type) {
        $process = DB::table('tbl_proseskelebihanbarang')->insertGetId(['KELEBIHAN_BARANG_ID' => $header,
            'KD_NOTA_KB' => 'LB-STOCK', 'TIPE_PROSES' => $type, 'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '11:00:00']);
        DB::table('tbl_keranjangproseskelebihan')->insert(['PROSES_KELEBIHAN_ID' => $process,
            'KD_NOTA_KB' => 'LB-STOCK', 'ID_BARANG' => $context['product']->id,
            'NAMA_BARANG' => 'Returned stock', 'NAMA_SATUAN' => 'DUS', 'QTY' => 3, 'JENIS' => 'dus']);
    }
    $rows = $this->actingAs($context['user'])->get(route('barang.stock_history'))->assertOk()->viewData('rows');
    expect($rows->total())->toBe(1)->and($rows->items()[0]['qty'])->toBe(3)
        ->and($rows->items()[0]['status'])->toBe('Masuk');
});

it('shows custom snapshots for shortage and surplus stock returns without rewriting legacy labels', function () {
    $context = stockPerformanceContext();
    $route = DB::table('tbl_barangkeluar')->insertGetId(['NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-MARKED', 'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '09:00:00']);
    $line = DB::table('tbl_keranjangbarangkeluar')->insertGetId(['BARANG_KELUAR_ID' => $route, 'KD_NOTA_K' => 'BK-MARKED', 'ID_BARANG' => $context['product']->id, 'QTY' => 2, 'SISA_QTY' => 2, 'JENIS' => 'pack', 'NAMA_SATUAN' => 'Ikat', 'INFO_BARANG' => json_encode(['custom_unit_snapshot' => 'custom-v1'])]);
    $short = DB::table('kekurangan_barangs')->insertGetId(['kode_kekurangan' => 'KB-MARKED', 'barang_keluar_id' => $route, 'kd_nota_k' => 'BK-MARKED', 'tanggal_rekonsiliasi' => '2026-10-09 10:00:00']);
    $shortItem = DB::table('kekurangan_barang_items')->insertGetId(['kekurangan_barang_id' => $short, 'barang_keluar_item_id' => $line, 'barang_id' => $context['product']->id, 'expected_qty' => 2, 'physical_qty' => 1, 'shortage_qty' => 1, 'jenis' => 'pack', 'nama_satuan' => 'Ikat', 'info_barang' => json_encode(['nama_barang' => 'Stock product', 'custom_unit_snapshot' => 'custom-v1'])]);
    $shortProcess = DB::table('kekurangan_barang_processes')->insertGetId(['kekurangan_barang_id' => $short, 'reference_code' => 'KS-MARKED', 'resolution_type' => 'return_stock', 'transaction_at' => '2026-10-09 11:00:00']);
    DB::table('kekurangan_barang_resolutions')->insert(['item_id' => $shortItem, 'process_id' => $shortProcess, 'reference_code' => 'KS-MARKED', 'resolution_type' => 'return_stock', 'qty' => 1]);
    $extra = DB::table('tbl_kelebihanbarang')->insertGetId(['KD_NOTA_KB' => 'LB-MARKED']);
    $extraItem = DB::table('tbl_keranjang_kelebihanbarang')->insertGetId(['KELEBIHAN_BARANG_ID' => $extra, 'BARANG_KELUAR_ITEM_ID' => $line, 'KD_NOTA_KB' => 'LB-MARKED', 'ID_BARANG' => $context['product']->id, 'QTY' => 1, 'JENIS' => 'pack', 'NAMA_SATUAN' => 'Ikat', 'INFO_BARANG' => json_encode(['custom_unit_snapshot' => 'custom-v1'])]);
    $extraProcess = DB::table('tbl_proseskelebihanbarang')->insertGetId(['KELEBIHAN_BARANG_ID' => $extra, 'KD_NOTA_KB' => 'LB-MARKED', 'TIPE_PROSES' => 'return_stock', 'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '11:00:00']);
    DB::table('tbl_keranjangproseskelebihan')->insert(['PROSES_KELEBIHAN_ID' => $extraProcess, 'KELEBIHAN_BARANG_ITEM_ID' => $extraItem, 'KD_NOTA_KB' => 'LB-MARKED', 'ID_BARANG' => $context['product']->id, 'NAMA_BARANG' => 'Stock product', 'NAMA_SATUAN' => 'Ikat', 'QTY' => 1, 'JENIS' => 'pack']);
    $rows = app(StockMovementQuery::class)->query($context['product']->id, null, null)->get()->keyBy('kode_nota');
    expect($rows['KS-MARKED']->jenis_satuan)->toBe('IKAT')->and($rows['LB-MARKED']->jenis_satuan)->toBe('IKAT');
});

it('selects page identities without computing monetary snapshot payloads', function () {
    $context = stockPerformanceContext();
    DB::table('pembelian_barangs')->insert(['kd_nota_p' => 'PB-KEYS',
        'distributor_id' => $context['supplier']->id, 'created_at' => '2026-10-09 12:00:00',
        'items' => json_encode([['barang_id' => $context['product']->id, 'nama_barang' => 'Unneeded payload',
            'qty' => 2, 'jenis' => 'dus', 'harga_beli' => 100], [
                'barang_id' => $context['product']->id, 'nama_barang' => 'Second payload',
                'qty' => 3, 'jenis' => 'pack', 'harga_beli' => 200]])]);

    $identity = app(StockMovementQuery::class)->query(null, null, null, 'keys')->first();
    expect(array_keys((array) $identity))->toBe(['occurred_at', 'source_key', 'parent_id', 'line_id', 'nested_id']);
    expect(app(StockMovementQuery::class)->query(null, null, null, 'rows', [$identity])->get())->toHaveCount(1);
});

it('retains the selected product name fallback for nameless historical snapshots but preserves empty names', function () {
    $context = stockPerformanceContext();
    foreach ([['barang_id' => $context['product']->id, 'qty' => 1, 'jenis' => 'dus'],
        ['barang_id' => $context['product']->id, 'qty' => 1, 'jenis' => 'dus', 'nama_barang' => null],
        ['barang_id' => $context['product']->id, 'qty' => 1, 'jenis' => 'dus', 'nama_barang' => '']] as $i => $snapshot) {
        DB::table('pembelian_barangs')->insert(['kd_nota_p' => 'PB-NAME-'.$i, 'distributor_id' => $context['supplier']->id,
            'created_at' => '2026-10-09 12:00:00', 'items' => json_encode([$snapshot])]);
    }
    $page = $this->actingAs($context['user'])->get(route('barang.stock_history', ['barang_id' => $context['product']->id]))->assertOk();
    $rows = $page->viewData('rows')->getCollection()->keyBy('kode_nota');
    expect($rows['PB-NAME-0']['nama_barang'])->toBe('Stock product')
        ->and($rows['PB-NAME-1']['nama_barang'])->toBe('Stock product')
        ->and($rows['PB-NAME-2']['nama_barang'])->toBe('');
    $all = $this->get(route('barang.stock_history'))->assertOk()->viewData('rows')->getCollection()->keyBy('kode_nota');
    expect($all['PB-NAME-0']['nama_barang'])->toBe('-');
});
