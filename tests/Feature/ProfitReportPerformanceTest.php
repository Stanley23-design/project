<?php

use App\Models\Barang;
use App\Models\PenjualanKantor;
use App\Models\Satuan;
use App\Models\User;
use App\ProfitReportService;
use App\Queries\ProfitReportQuery;
use Illuminate\Support\Facades\DB;

function profitPerformanceOffice(int $count = 1): Barang
{
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $product = Barang::create(['nama_barang' => 'Profit product', 'id_satuan' => $unit->id,
        'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 60,
        'harga_jual_dus' => 100, 'harga_jual_pack' => 10, 'harga_jual_pcs' => 1, 'grand_total' => 600]);
    $wilayah = \App\Models\Wilayah::create(['nama_wilayah' => 'Profit region']);
    $status = \App\Models\StatusOutlet::create(['nama_status_outlet' => 'Profit status']);
    $outlet = \App\Models\Outlet::create(['nama_outlet' => 'Profit outlet',
        'id_wilayah' => $wilayah->id, 'id_status_outlet' => $status->id, 'no_telp' => '08001']);
    for ($i = 1; $i <= $count; $i++) {
        DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'PK-PROFIT-'.$i,
            'outlet_id' => $outlet->id,
            'tanggal_penjualan' => '2026-10-09 12:00:00', 'grand_total' => 0,
            'items' => json_encode([['barang_id' => $product->id, 'qty' => 2, 'harga_jual' => 400,
                'disc_rp' => 5, 'disc_1' => 10, 'disc_2' => 5,
                'bonus' => [['qty' => 1, 'total_nilai' => 15]]]])]);
        DB::table('tbl_penjualankantor')->insert(['kd_nota_beli' => 'PK-PROFIT-'.$i,
            'nama_user' => 'Tester', 'diskon_potongan' => 24,
            'bonus' => json_encode([['qty' => 1, 'total_nilai' => 25]])]);
    }
    return $product;
}

it('hydrates only the selected profit page while keeping full filtered totals', function () {
    profitPerformanceOffice(30);
    $user = User::factory()->create(['is_admin' => true]);
    $hydrated = 0;
    PenjualanKantor::retrieved(function () use (&$hydrated) { $hydrated++; });
    $response = $this->actingAs($user)->get(route('laporan_profit.index'))->assertOk();
    expect($hydrated)->toBe(10)->and($response->viewData('reports')->total())->toBe(30)
        ->and($response->viewData('totalHargaJual'))->toBe(24000)
        ->and($response->viewData('totalModal'))->toBe(3600)
        ->and($response->viewData('totalBonus'))->toBe(1200)
        ->and($response->viewData('totalBonusDisc'))->toBe(4470)
        ->and($response->viewData('totalProfit'))->toBe(14730);
    $second = $this->get(route('laporan_profit.index', ['page' => 2]))->assertOk();
    expect($response->viewData('reports')->getCollection()->pluck('nota')
        ->intersect($second->viewData('reports')->getCollection()->pluck('nota')))->toBeEmpty();
    expect($this->get(route('laporan_profit.index', ['search' => 'PK-PROFIT-30']))
        ->assertOk()->viewData('totalProfit'))->toBe(491);
    expect($this->get(route('laporan_profit.index', ['from_date' => '2026-10-10']))
        ->assertOk()->viewData('reports')->total())->toBe(0);
});

it('displays Makassar time and filters both sales sources at local day boundaries', function () {
    profitPerformanceOffice(4);
    $times = ['2027-01-01 15:59:59', '2027-01-01 16:00:00', '2027-01-02 15:59:59', '2027-01-02 16:00:00'];
    foreach ($times as $index => $time) {
        DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-PROFIT-'.($index + 1))->update(['tanggal_penjualan' => $time]);
    }
    $route = DB::table('tbl_barangkeluar')->insertGetId(['NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-TZ',
        'TGL_TRANSAKSI' => '2027-01-01', 'WKT_TRANSAKSI' => '16:00:00']);
    $outlet = \App\Models\Outlet::firstOrFail();
    foreach ($times as $index => $time) {
        DB::table('penjualan_sales')->insert(['kd_nota_p' => 'PJS-TZ-'.($index + 1), 'kd_nota_k' => 'BK-TZ',
            'barang_keluar_id' => $route, 'outlet_id' => $outlet->id, 'nama_user' => 'Tester', 'tanggal_penjualan' => $time]);
    }
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('laporan_profit.index', ['from_date' => '2027-01-02', 'to_date' => '2027-01-02']))->assertOk();
    expect($response->viewData('reports')->total())->toBe(4)
        ->and($response->viewData('totalProfit'))->toBe(982);
    $response->assertSee('PK-PROFIT-2')->assertSee('PK-PROFIT-3')->assertDontSee('PK-PROFIT-1')->assertDontSee('PK-PROFIT-4')
        ->assertSee('PJS-TZ-2')->assertSee('PJS-TZ-3')->assertDontSee('PJS-TZ-1')->assertDontSee('PJS-TZ-4')
        ->assertSee('02/01/2027 00:00')->assertSee('02/01/2027 23:59');
    expect(DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-PROFIT-2')->value('tanggal_penjualan'))->toBe('2027-01-01 16:00:00');
});

it('aggregates office costs discounts and bonus null versus zero exactly like the reference', function () {
    $product = profitPerformanceOffice();
    $items = [
        ['barang_id' => $product->id, 'qty' => 3, 'harga_jual' => 101, 'disc_rp' => 2,
            'disc_1' => 12.5, 'disc_2' => 7.5, 'harga_modal_snapshot' => 0,
            'bonus' => [['qty' => 2, 'total_nilai' => 0, 'harga_snapshot' => 99],
                ['qty' => 2, 'harga_modal_snapshot' => 3]]],
        ['barang_id' => $product->id, 'qty' => 2, 'harga_jual' => 400,
            'harga_modal_snapshot' => null, 'harga_modal' => 40],
        ['barang_id' => $product->id, 'qty' => 1, 'harga_jual' => 100],
        ['qty' => 1, 'harga_jual' => 100, 'harga_modal_snapshot' => 20],
    ];
    DB::table('penjualan_kantors')->update(['items' => json_encode($items)]);
    DB::table('tbl_penjualankantor')->update(['bonus' => json_encode([
        ['qty' => 2, 'harga_snapshot' => 7], ['qty' => 1, 'total_nilai' => 0, 'harga_snapshot' => 99]])]);
    $sale = PenjualanKantor::with(['outlet', 'tblPenjualankantor'])->first();
    $reference = app(ProfitReportService::class)->calculateOffice($sale, collect([$product->id => $product]));
    // 303+800+100+100 gross; 63+24 discount; 0+80+60+20 cost; 6+14 bonus.
    $expected = ['harga_jual' => 1303, 'modal_barang' => 160, 'bonus' => 20, 'bonus_disc' => 87, 'profit' => 1036];
    foreach ($expected as $key => $value) {
        expect($reference[$key])->toBe($value);
    }
    expect(app(ProfitReportQuery::class)->totals(['source' => 'kantor']))->toBe($expected);
});

it('keeps sales cost precedence ppn discounts and independent bonus totals without fan out', function () {
    $product = profitPerformanceOffice();
    $outlet = \App\Models\Outlet::first();
    $route = DB::table('tbl_barangkeluar')->insertGetId(['NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-PROFIT',
        'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '09:00:00']);
    $sale = DB::table('penjualan_sales')->insertGetId(['kd_nota_p' => 'PJS-PROFIT', 'kd_nota_k' => 'BK-PROFIT',
        'barang_keluar_id' => $route, 'outlet_id' => $outlet->id, 'nama_user' => 'Tester',
        'tanggal_penjualan' => '2026-10-09 12:00:00', 'nilai_ppn' => 50, 'diskon_potongan' => 40]);
    foreach ([[$product->id, 2, 300, 60, 600], [null, 1, 100, 5, 25]] as $index => [$id, $qty, $price, $disc, $snapshot]) {
        $line = DB::table('tbl_keranjangbarangkeluar')->insertGetId(['BARANG_KELUAR_ID' => $route,
            'KD_NOTA_K' => 'BK-PROFIT', 'ID_BARANG' => $product->id, 'QTY' => 10, 'SISA_QTY' => 10,
            'JENIS' => $index === 0 ? 'dus' : 'pack', 'NAMA_SATUAN' => 'DUS']);
        $item = DB::table('penjualan_sales_items')->insertGetId(['penjualan_sales_id' => $sale,
            'barang_keluar_item_id' => $line, 'barang_id' => $id, 'qty' => $qty, 'jenis' => 'dus',
            'nama_satuan' => 'DUS', 'harga_jual' => $price, 'nilai_disc_rp' => $disc, 'total_harga' => 0,
            'info_barang' => json_encode(['harga_modal_snapshot' => $snapshot])]);
        DB::table('penjualan_sales_item_bonuses')->insert(['penjualan_sales_item_id' => $item,
            'barang_keluar_item_id' => $line, 'barang_id' => $product->id, 'qty' => 1, 'jenis' => 'dus',
            'nama_satuan' => 'DUS', 'total_nilai' => 10]);
    }
    DB::table('penjualan_sales_bonuses')->insert(['penjualan_sales_id' => $sale,
        'barang_keluar_item_id' => $line, 'barang_id' => $product->id, 'qty' => 1, 'jenis' => 'dus',
        'nama_satuan' => 'DUS', 'total_nilai' => 20]);
    // Return resale is a sale line too; the transaction snapshot takes precedence over current master cost.
    $return = \App\Models\ReturBarang::create(['kode_retur' => 'RET-PROFIT', 'source_type' => 'sales',
        'outlet_id' => $outlet->id, 'nama_user' => 'Tester', 'tanggal_retur' => '2026-10-09']);
    $process = $return->processes()->create(['kode_proses' => 'RTP-PROFIT', 'process_type' => 'resale',
        'nama_user' => 'Tester', 'tanggal_proses' => '2026-10-09', 'status' => 'active']);
    $returnLine = $return->items()->create(['nama_barang' => 'Returned item', 'qty_dijual' => 2, 'qty_sisa' => 2, 'qty_retur' => 2,
        'jenis' => 'dus', 'nama_satuan' => 'DUS', 'alasan' => 'Test']);
    $returnStock = $returnLine->stock()->create(['nama_barang' => 'Returned item', 'kode_retur' => 'RET-PROFIT',
        'jenis' => 'dus', 'nama_satuan' => 'DUS', 'qty_diterima' => 2, 'qty_sisa' => 0]);
    $returned = $process->items()->create(['retur_stock_id' => $returnStock->id, 'nama_barang' => 'Returned item', 'qty' => 1,
        'jenis' => 'dus', 'nama_satuan' => 'DUS', 'harga_satuan' => 80, 'total_nilai' => 80]);
    DB::table('penjualan_sales_retur_items')->insert(['penjualan_sales_id' => $sale,
        'retur_barang_process_item_id' => $returned->id, 'barang_id' => $product->id,
        'qty' => 2, 'jenis' => 'dus', 'nama_satuan' => 'DUS', 'harga_jual' => 80,
        'nilai_disc_rp' => 5, 'nilai_disc_1' => 2, 'nilai_disc_2' => 1, 'total_harga' => 152,
        'info_barang' => json_encode(['harga_modal_snapshot' => 500])]);
    $reference = app(ProfitReportService::class)->calculateSales(\App\Models\PenjualanSales::with([
        'outlet', 'items.barang', 'items.itemBonuses', 'bonuses', 'returItems.barang'])->find($sale));
    $expected = ['harga_jual' => 910, 'modal_barang' => 2225, 'bonus' => 40, 'bonus_disc' => 113, 'profit' => -1468];
    foreach ($expected as $key => $value) {
        expect($reference[$key])->toBe($value);
    }
    expect(app(ProfitReportQuery::class)->totals(['source' => 'sales']))->toBe($expected);
    $headers = app(ProfitReportQuery::class)->headers([])->orderByDesc('occurred_at')->orderBy('source')->orderByDesc('id')->get();
    expect($headers->pluck('source')->all())->toBe(['kantor', 'sales']);
    DB::table('penjualan_sales')->where('id', $sale)->update(['sts_batal' => true]);
    expect(app(ProfitReportQuery::class)->totals(['source' => 'sales'])['profit'])->toBe(0);
});
