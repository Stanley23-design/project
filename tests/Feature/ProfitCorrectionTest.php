<?php

use App\Models\Barang;
use App\Models\Satuan;
use App\Models\User;
use App\Queries\ProfitReportQuery;
use Illuminate\Support\Facades\DB;

function profitCorrectionFixture(): array
{
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $product = Barang::create(['nama_barang' => 'Profit unit test', 'id_satuan' => $unit->id, 'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 200000, 'harga_jual_dus' => 300000, 'harga_jual_pack' => 30000, 'harga_jual_pcs' => 3000, 'grand_total' => 2000000]);
    $region = \App\Models\Wilayah::create(['nama_wilayah' => 'Profit region']);
    $status = \App\Models\StatusOutlet::create(['nama_status_outlet' => 'Profit status']);
    $outlet = \App\Models\Outlet::create(['nama_outlet' => 'Profit outlet', 'id_wilayah' => $region->id, 'id_status_outlet' => $status->id]);
    return compact('unit', 'product', 'outlet');
}

it('uses saved office line totals and converts item and bonus modal per unit', function () {
    $f = profitCorrectionFixture();
    $item = ['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack', 'harga_jual' => 100000, 'disc_rp' => 10000, 'disc_1' => 10, 'disc_2' => 0, 'total_harga' => 81000, 'harga_modal_snapshot' => 100000,
        'bonus' => [['barang_id' => $f['product']->id, 'qty' => 2, 'jenis' => 'pack', 'harga_modal_snapshot' => 100000, 'total_nilai' => 200000]]];
    DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'PK-CORRECT', 'outlet_id' => $f['outlet']->id, 'tanggal_penjualan' => '2026-12-01 10:00:00', 'grand_total' => 81000, 'items' => json_encode([$item])]);
    DB::table('tbl_penjualankantor')->insert(['kd_nota_beli' => 'PK-CORRECT', 'nama_user' => 'Tester', 'diskon_potongan' => 0, 'bonus' => '[]']);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    $row = $response->viewData('reports')->getCollection()->first();
    expect($row['harga_jual'])->toBe(100000)->and($row['bonus_disc'])->toBe(19000)->and($row['modal_barang'])->toBe(10000)->and($row['bonus'])->toBe(20000)->and($row['profit'])->toBe(51000);
    expect($response->viewData('totalProfit'))->toBe(51000);
});

it('uses a sales cost snapshot ahead of the current price and includes recorded ppn', function () {
    $f = profitCorrectionFixture();
    $route = DB::table('tbl_barangkeluar')->insertGetId(['NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-CORRECT', 'TGL_TRANSAKSI' => '2026-12-01', 'WKT_TRANSAKSI' => '10:00:00']);
    $routeItem = DB::table('tbl_keranjangbarangkeluar')->insertGetId(['BARANG_KELUAR_ID' => $route, 'KD_NOTA_K' => 'BK-CORRECT', 'ID_BARANG' => $f['product']->id, 'QTY' => 2, 'SISA_QTY' => 1, 'JENIS' => 'pack', 'NAMA_SATUAN' => 'PACK']);
    $sale = DB::table('penjualan_sales')->insertGetId(['kd_nota_p' => 'PJS-CORRECT', 'kd_nota_k' => 'BK-CORRECT', 'barang_keluar_id' => $route, 'outlet_id' => $f['outlet']->id, 'nama_user' => 'Tester', 'tanggal_penjualan' => '2026-12-01 10:00:00', 'nilai_ppn' => 8100, 'diskon_potongan' => 0]);
    DB::table('penjualan_sales_items')->insert(['penjualan_sales_id' => $sale, 'barang_keluar_item_id' => $routeItem, 'barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack', 'nama_satuan' => 'PACK', 'harga_jual' => 100000, 'nilai_disc_rp' => 10000, 'nilai_disc_1' => 9000, 'nilai_disc_2' => 0, 'total_harga' => 81000, 'info_barang' => json_encode(['harga_modal_snapshot' => 100000])]);
    DB::table('penjualan_sales_bonuses')->insert(['penjualan_sales_id' => $sale, 'barang_keluar_item_id' => $routeItem, 'barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack', 'nama_satuan' => 'PACK', 'harga_snapshot' => 100000, 'total_nilai' => 100000]);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    $row = $response->viewData('reports')->getCollection()->first();
    expect($row['harga_jual'])->toBe(108100)->and($row['bonus_disc'])->toBe(19000)->and($row['modal_barang'])->toBe(10000)->and($row['bonus'])->toBe(10000)->and($row['profit'])->toBe(69100);
    expect($response->viewData('totalProfit'))->toBe(69100);
});

it('marks report estimates when an old sale has no historical cost or unit conversion', function () {
    $f = profitCorrectionFixture();
    DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'PK-ESTIMATE', 'outlet_id' => $f['outlet']->id, 'tanggal_penjualan' => '2026-12-01 10:00:00', 'grand_total' => 10000, 'items' => json_encode([['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack', 'harga_jual' => 10000]])]);
    DB::table('tbl_penjualankantor')->insert(['kd_nota_beli' => 'PK-ESTIMATE', 'nama_user' => 'Tester', 'bonus' => '[]']);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index'))->assertOk();
    expect($response->viewData('reports')->getCollection()->first()['is_estimated'])->toBeTrue();
    $response->assertSee('Total Profit')->assertDontSee('Estimasi');
});

it('warns when the selected unit conversion is unavailable instead of presenting the cost as complete', function () {
    $f = profitCorrectionFixture();
    $f['unit']->update(['pack' => null]);
    DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'PK-INCOMPLETE', 'outlet_id' => $f['outlet']->id, 'tanggal_penjualan' => '2026-12-01 10:00:00', 'grand_total' => 10000, 'items' => json_encode([['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack', 'harga_jual' => 10000, 'harga_modal_snapshot' => 100000]])]);
    DB::table('tbl_penjualankantor')->insert(['kd_nota_beli' => 'PK-INCOMPLETE', 'nama_user' => 'Tester', 'bonus' => '[]']);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index'))->assertOk();
    expect($response->viewData('reports')->getCollection()->first()['is_incomplete'])->toBeTrue();
    $response->assertSee('Perlu diperiksa');
});

it('never counts an office invoice discount larger than the line total', function () {
    $f = profitCorrectionFixture();
    DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'PK-CLAMP', 'outlet_id' => $f['outlet']->id, 'tanggal_penjualan' => '2026-12-01 10:00:00', 'grand_total' => 0, 'items' => json_encode([['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'dus', 'harga_jual' => 10000, 'total_harga' => 10000, 'harga_modal_snapshot' => 0]])]);
    DB::table('tbl_penjualankantor')->insert(['kd_nota_beli' => 'PK-CLAMP', 'nama_user' => 'Tester', 'diskon_potongan' => 50000, 'bonus' => '[]']);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('reports')->getCollection()->first()['profit'])->toBe(0)->and($response->viewData('totalProfit'))->toBe(0);
});

it('never counts a sales invoice discount larger than its line subtotal', function () {
    $f = profitCorrectionFixture();
    $route = DB::table('tbl_barangkeluar')->insertGetId(['NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-CLAMP', 'TGL_TRANSAKSI' => '2026-12-01', 'WKT_TRANSAKSI' => '10:00:00']);
    $line = DB::table('tbl_keranjangbarangkeluar')->insertGetId(['BARANG_KELUAR_ID' => $route, 'KD_NOTA_K' => 'BK-CLAMP', 'ID_BARANG' => $f['product']->id, 'QTY' => 1, 'SISA_QTY' => 0, 'JENIS' => 'dus', 'NAMA_SATUAN' => 'DUS']);
    $sale = DB::table('penjualan_sales')->insertGetId(['kd_nota_p' => 'PJS-CLAMP', 'kd_nota_k' => 'BK-CLAMP', 'barang_keluar_id' => $route, 'outlet_id' => $f['outlet']->id, 'nama_user' => 'Tester', 'tanggal_penjualan' => '2026-12-01 10:00:00', 'subtotal' => 10000, 'diskon_potongan' => 50000, 'nilai_ppn' => 0]);
    DB::table('penjualan_sales_items')->insert(['penjualan_sales_id' => $sale, 'barang_keluar_item_id' => $line, 'barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'dus', 'nama_satuan' => 'DUS', 'harga_jual' => 10000, 'total_harga' => 10000, 'info_barang' => json_encode(['harga_modal_snapshot' => 0])]);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    expect($response->viewData('reports')->getCollection()->first()['profit'])->toBe(0)->and($response->viewData('totalProfit'))->toBe(0);
});

it('keeps half-up unit-cost rounding for an old pack without a saved conversion', function () {
    $f = profitCorrectionFixture();
    $f['unit']->update(['pack' => 2]);
    DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'PK-HALF-ROUND', 'outlet_id' => $f['outlet']->id, 'tanggal_penjualan' => '2025-12-01 10:00:00', 'grand_total' => 10, 'items' => json_encode([['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack', 'harga_jual' => 10, 'harga_modal_snapshot' => 5]])]);
    DB::table('tbl_penjualankantor')->insert(['kd_nota_beli' => 'PK-HALF-ROUND', 'nama_user' => 'Tester', 'bonus' => '[]']);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('totalModal'))->toBe(3)->and($response->viewData('reports')->getCollection()->first()['modal_barang'])->toBe(3);
});

it('uses the frozen estimated modal and conversion for a historic sales item', function () {
    $f = profitCorrectionFixture();
    $route = DB::table('tbl_barangkeluar')->insertGetId(['NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-EST-PACK', 'TGL_TRANSAKSI' => '2026-11-01', 'WKT_TRANSAKSI' => '10:00:00']);
    $line = DB::table('tbl_keranjangbarangkeluar')->insertGetId(['BARANG_KELUAR_ID' => $route, 'KD_NOTA_K' => 'BK-EST-PACK', 'ID_BARANG' => $f['product']->id, 'QTY' => 1, 'SISA_QTY' => 0, 'JENIS' => 'pack', 'NAMA_SATUAN' => 'PACK']);
    $sale = DB::table('penjualan_sales')->insertGetId(['kd_nota_p' => 'PJS-EST-PACK', 'kd_nota_k' => 'BK-EST-PACK', 'barang_keluar_id' => $route, 'outlet_id' => $f['outlet']->id, 'nama_user' => 'Tester', 'tanggal_penjualan' => '2026-11-01 10:00:00']);
    DB::table('penjualan_sales_items')->insert(['penjualan_sales_id' => $sale, 'barang_keluar_item_id' => $line, 'barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack', 'nama_satuan' => 'PACK', 'harga_jual' => 30000, 'total_harga' => 30000, 'info_barang' => '{}']);
    DB::table('profit_cost_estimates')->insert(['barang_id' => $f['product']->id, 'harga_modal' => 200000, 'pack_factor' => 10, 'pcs_factor' => 100, 'period_start' => '2026-10-01', 'period_end' => '2026-12-31', 'captured_at' => now()]);
    $f['product']->update(['harga_modal' => 300000]);
    $f['unit']->update(['pack' => 5]);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    expect($response->viewData('totalModal'))->toBe(20000)->and($response->viewData('reports')->getCollection()->first()['modal_barang'])->toBe(20000);
});

it('allocates sales invoice tax discount and invoice bonus when a unit cost cannot be determined', function () {
    $f = profitCorrectionFixture();
    $f['unit']->update(['pack' => null]);
    $route = DB::table('tbl_barangkeluar')->insertGetId(['NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-PARTIAL', 'TGL_TRANSAKSI' => '2026-12-01', 'WKT_TRANSAKSI' => '10:00:00']);
    $line = DB::table('tbl_keranjangbarangkeluar')->insertGetId(['BARANG_KELUAR_ID' => $route, 'KD_NOTA_K' => 'BK-PARTIAL', 'ID_BARANG' => $f['product']->id, 'QTY' => 2, 'SISA_QTY' => 0, 'JENIS' => 'dus', 'NAMA_SATUAN' => 'DUS']);
    $line2 = DB::table('tbl_keranjangbarangkeluar')->insertGetId(['BARANG_KELUAR_ID' => $route, 'KD_NOTA_K' => 'BK-PARTIAL', 'ID_BARANG' => $f['product']->id, 'QTY' => 1, 'SISA_QTY' => 0, 'JENIS' => 'pack', 'NAMA_SATUAN' => 'PACK']);
    $sale = DB::table('penjualan_sales')->insertGetId(['kd_nota_p' => 'PJS-PARTIAL', 'kd_nota_k' => 'BK-PARTIAL', 'barang_keluar_id' => $route, 'outlet_id' => $f['outlet']->id, 'nama_user' => 'Tester', 'tanggal_penjualan' => '2026-12-01 10:00:00', 'subtotal' => 200000, 'diskon_potongan' => 20000, 'nilai_ppn' => 20000]);
    foreach (['dus', 'pack'] as $unit) {
        DB::table('penjualan_sales_items')->insert(['penjualan_sales_id' => $sale, 'barang_keluar_item_id' => $unit === 'dus' ? $line : $line2, 'barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => $unit, 'nama_satuan' => strtoupper($unit), 'harga_jual' => 100000, 'total_harga' => 100000, 'info_barang' => json_encode(['harga_modal_snapshot' => 20000])]);
    }
    DB::table('penjualan_sales_bonuses')->insert(['penjualan_sales_id' => $sale, 'barang_keluar_item_id' => $line, 'barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'dus', 'nama_satuan' => 'DUS', 'harga_snapshot' => 10000, 'total_nilai' => 10000]);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    $row = $response->viewData('reports')->getCollection()->first();
    expect($row['harga_jual'])->toBe(110000)->and($row['modal_barang'])->toBe(20000)->and($row['bonus_disc'])->toBe(10000)->and($row['bonus'])->toBe(5000)->and($row['profit'])->toBe(75000)
        ->and($response->viewData('totalProfit'))->toBe(75000);
    $response->assertSee('Rp 75.000');
});
