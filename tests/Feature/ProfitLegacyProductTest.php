<?php

use App\Models\Barang;
use App\Models\Satuan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function legacyProfitFixture(): array
{
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $product = Barang::create(['nama_barang' => 'Legacy product', 'id_satuan' => $unit->id, 'qtystok' => 7, 'stok_sub' => 3, 'stok_super_sub' => 0, 'harga_modal' => 100000, 'harga_jual_dus' => 130000, 'harga_jual_pack' => 20000, 'harga_jual_pcs' => 2000, 'grand_total' => 700000]);
    $region = \App\Models\Wilayah::create(['nama_wilayah' => 'Legacy profit region']);
    $status = \App\Models\StatusOutlet::create(['nama_status_outlet' => 'Legacy profit status']);
    $outlet = \App\Models\Outlet::create(['nama_outlet' => 'Legacy profit outlet', 'id_wilayah' => $region->id, 'id_status_outlet' => $status->id]);
    return compact('unit', 'product', 'outlet');
}

function createLegacyProfitSale(array $f, array $items, string $code): void
{
    DB::table('penjualan_kantors')->insert(['kd_nota_beli' => $code, 'outlet_id' => $f['outlet']->id, 'tanggal_penjualan' => '2026-11-01 10:00:00', 'grand_total' => 280000, 'items' => json_encode($items)]);
    DB::table('tbl_penjualankantor')->insert(['kd_nota_beli' => $code, 'nama_user' => 'Test', 'diskon_potongan' => 0, 'bonus' => '[]']);
}

it('uses a matching legacy product id and name for both invoice detail and filtered totals without changing data', function () {
    $f = legacyProfitFixture();
    $items = [['legacy_barang_id' => $f['product']->id, 'nama_barang' => 'Legacy product', 'jenis' => 'dus', 'qty' => 2, 'harga_jual' => 130000, 'total_harga' => 260000],
        ['legacy_barang_id' => $f['product']->id, 'nama_barang' => 'Legacy product', 'jenis' => 'pack', 'qty' => 1, 'harga_jual' => 20000, 'total_harga' => 20000]];
    createLegacyProfitSale($f, $items, 'PK-LEGACY-MATCH');
    $before = DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-LEGACY-MATCH')->first();
    $stock = $f['product']->fresh()->only(['qtystok', 'stok_sub', 'stok_super_sub', 'harga_modal', 'harga_jual_dus', 'harga_jual_pack']);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    $row = $response->viewData('reports')->getCollection()->first();
    expect($row['modal_barang'])->toBe(210000)->and($row['profit'])->toBe(70000)->and($row['is_incomplete'])->toBeFalse()
        ->and($response->viewData('totalModal'))->toBe(210000)->and($response->viewData('totalProfit'))->toBe(70000)
        ->and(DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-LEGACY-MATCH')->first())->toEqual($before)
        ->and($f['product']->fresh()->only(array_keys($stock)))->toBe($stock);
});

it('does not use an incorrect or missing legacy product id and warns that filtered totals are incomplete', function (string $kind) {
    $f = legacyProfitFixture();
    $items = [['legacy_barang_id' => $kind === 'missing' ? $f['product']->id + 5000 : $f['product']->id,
        'nama_barang' => $kind === 'case' ? 'legacy product' : ($kind === 'different' ? 'Different product' : 'Legacy product'),
        'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 130000, 'total_harga' => 130000]];
    createLegacyProfitSale($f, $items, 'PK-LEGACY-BAD');
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    $row = $response->viewData('reports')->getCollection()->first();
    expect($row['modal_barang'])->toBe(0)->and($row['is_incomplete'])->toBeTrue()->and($response->viewData('legacyItemsIncomplete'))->toBeTrue();
    $response->assertDontSee('Data modal belum lengkap')
        ->assertDontSee('Modal atau konversi satuan historis')
        ->assertDontSee('Nota Oktober–Desember 2026');
})->with(['case', 'different', 'missing']);

it('does not change normal barang_id resolution when a legacy name differs', function () {
    $f = legacyProfitFixture();
    createLegacyProfitSale($f, [['barang_id' => $f['product']->id, 'legacy_barang_id' => $f['product']->id + 5000, 'nama_barang' => 'Old label', 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 130000, 'total_harga' => 130000]], 'PK-REGULAR');
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('reports')->getCollection()->first()['modal_barang'])->toBe(100000)->and($response->viewData('totalModal'))->toBe(100000);
});

it('excludes missing cost lines and allocates the invoice discount to the remaining lines', function () {
    $f = legacyProfitFixture();
    createLegacyProfitSale($f, [
        ['barang_id' => $f['product']->id, 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 100000, 'total_harga' => 100000, 'harga_modal_snapshot' => 20000],
        ['legacy_barang_id' => $f['product']->id + 5000, 'nama_barang' => 'Missing product', 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 100000, 'total_harga' => 100000],
    ], 'PK-PARTIAL-COST');
    DB::table('tbl_penjualankantor')->where('kd_nota_beli', 'PK-PARTIAL-COST')->update(['diskon_potongan' => 20000]);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    $row = $response->viewData('reports')->getCollection()->first();
    expect($row['harga_jual'])->toBe(100000)->and($row['modal_barang'])->toBe(20000)->and($row['bonus_disc'])->toBe(10000)->and($row['profit'])->toBe(70000)
        ->and($response->viewData('totalHargaJual'))->toBe(100000)->and($response->viewData('totalProfit'))->toBe(70000);
    $response->assertSee('Rp 70.000');
});

it('skips bonuses belonging to excluded items and apportions invoice bonuses', function () {
    $f = legacyProfitFixture();
    $bonus = fn ($modal) => ['barang_id' => $f['product']->id, 'jenis' => 'dus', 'qty' => 1, 'harga_modal_snapshot' => $modal, 'total_nilai' => $modal];
    createLegacyProfitSale($f, [
        ['barang_id' => $f['product']->id, 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 100000, 'total_harga' => 100000, 'harga_modal_snapshot' => 20000, 'bonus' => [$bonus(4000)]],
        ['legacy_barang_id' => $f['product']->id + 5000, 'nama_barang' => 'Missing product', 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 100000, 'total_harga' => 100000, 'bonus' => [$bonus(8000)]],
    ], 'PK-PARTIAL-BONUS');
    DB::table('tbl_penjualankantor')->where('kd_nota_beli', 'PK-PARTIAL-BONUS')->update(['diskon_potongan' => 20000, 'bonus' => json_encode([$bonus(10000)])]);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    $row = $response->viewData('reports')->getCollection()->first();
    expect($row['bonus'])->toBe(9000)->and($row['profit'])->toBe(61000)->and($response->viewData('totalBonus'))->toBe(9000)->and($response->viewData('totalProfit'))->toBe(61000);
    $response->assertSee('Rp 61.000');
});

it('does not present a complete zero profit when every item has an unavailable cost', function () {
    $f = legacyProfitFixture();
    createLegacyProfitSale($f, [['legacy_barang_id' => 99999, 'nama_barang' => 'Missing product', 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 100000]], 'PK-NO-COST');
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('hasCalculableItems'))->toBeFalse();
    $response->assertSee('Perlu diperiksa');
});

it('rounds a proportionate invoice discount without changing saved invoices or stock', function () {
    $f = legacyProfitFixture();
    createLegacyProfitSale($f, [
        ['barang_id' => $f['product']->id, 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 100001, 'total_harga' => 100001, 'harga_modal_snapshot' => 20000],
        ['legacy_barang_id' => 99999, 'nama_barang' => 'Missing product', 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 200001, 'total_harga' => 200001],
    ], 'PK-PARTIAL-ROUND');
    DB::table('tbl_penjualankantor')->where('kd_nota_beli', 'PK-PARTIAL-ROUND')->update(['diskon_potongan' => 10000]);
    $before = DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-PARTIAL-ROUND')->first();
    $stock = $f['product']->fresh()->only(['qtystok', 'stok_sub', 'stok_super_sub', 'harga_modal']);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('totalBonusDisc'))->toBe(3333)->and($response->viewData('totalProfit'))->toBe(76668)
        ->and(DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-PARTIAL-ROUND')->first())->toEqual($before)
        ->and($f['product']->fresh()->only(array_keys($stock)))->toBe($stock);
});

it('freezes an estimate for a past sale without changing its invoice or using it outside its date range', function () {
    if (!\Illuminate\Support\Facades\Schema::hasTable('profit_cost_estimates')) {
        \Illuminate\Support\Facades\Schema::create('profit_cost_estimates', function ($table) {
            $table->id(); $table->unsignedBigInteger('barang_id')->unique(); $table->bigInteger('harga_modal');
            $table->integer('pack_factor'); $table->integer('pcs_factor'); $table->date('period_start'); $table->date('period_end'); $table->timestamp('captured_at');
        });
    }
    $f = legacyProfitFixture();
    createLegacyProfitSale($f, [['barang_id' => $f['product']->id, 'nama_barang' => 'Legacy product', 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 300000, 'total_harga' => 300000]], 'PK-FROZEN-ESTIMATE');
    $before = DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-FROZEN-ESTIMATE')->first();
    DB::table('profit_cost_estimates')->insert(['barang_id' => $f['product']->id, 'harga_modal' => 100000, 'pack_factor' => 10, 'pcs_factor' => 100, 'period_start' => '2026-10-01', 'period_end' => '2026-12-31', 'captured_at' => now()]);
    $f['product']->update(['harga_modal' => 200000]);
    $user = User::factory()->create(['is_admin' => true]);
    $response = $this->actingAs($user)->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    $row = $response->viewData('reports')->getCollection()->first();
    expect($response->viewData('totalModal'))->toBe(100000)->and($response->viewData('totalProfit'))->toBe(200000)->and($row['modal_barang'])->toBe(100000)->and($row['profit'])->toBe(200000)
        ->and(DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-FROZEN-ESTIMATE')->first())->toEqual($before);
    expect($response->viewData('hasHistoricalEstimates'))->toBeTrue();
    DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-FROZEN-ESTIMATE')->update(['tanggal_penjualan' => '2026-09-30 12:00:00']);
    $response = $this->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('totalModal'))->toBe(200000);
});

it('freezes the estimated historical conversion for a recorded bonus cost', function () {
    $f = legacyProfitFixture();
    createLegacyProfitSale($f, [['barang_id' => $f['product']->id, 'nama_barang' => 'Legacy product', 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 300000, 'total_harga' => 300000]], 'PK-ESTIMATED-BONUS-FACTOR');
    DB::table('tbl_penjualankantor')->where('kd_nota_beli', 'PK-ESTIMATED-BONUS-FACTOR')->update(['bonus' => json_encode([['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack', 'harga_modal_snapshot' => 50000, 'total_nilai' => 50000]])]);
    DB::table('profit_cost_estimates')->insert(['barang_id' => $f['product']->id, 'harga_modal' => 100000, 'pack_factor' => 10, 'pcs_factor' => 100, 'period_start' => '2026-10-01', 'period_end' => '2026-12-31', 'captured_at' => now()]);
    $f['unit']->update(['pack' => 5]);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('totalBonus'))->toBe(5000)->and($response->viewData('reports')->getCollection()->first()['bonus'])->toBe(5000);
});

it('creates frozen estimates from existing master data without rewriting sales or stock', function () {
    if (DB::getDriverName() !== 'sqlite') test()->markTestSkipped('Schema reset runs only against isolated SQLite.');
    $f = legacyProfitFixture();
    createLegacyProfitSale($f, [['barang_id' => $f['product']->id, 'nama_barang' => 'Legacy product', 'jenis' => 'dus', 'qty' => 1, 'harga_jual' => 130000]], 'PK-BEFORE-ESTIMATE-MIGRATION');
    $before = DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-BEFORE-ESTIMATE-MIGRATION')->first();
    $stock = $f['product']->fresh()->only(['qtystok', 'stok_sub', 'stok_super_sub', 'harga_modal']);
    \Illuminate\Support\Facades\Schema::dropIfExists('profit_cost_estimates');
    $migration = require database_path('migrations/2026_12_30_000001_create_profit_cost_estimates_table.php');
    $migration->up();
    $estimate = DB::table('profit_cost_estimates')->where('barang_id', $f['product']->id)->first();
    expect((int) $estimate->harga_modal)->toBe(100000)->and((int) $estimate->pack_factor)->toBe(10)->and((int) $estimate->pcs_factor)->toBe(100)
        ->and($estimate->period_start)->toBe('2026-10-01')->and($estimate->period_end)->toBe('2026-12-31')
        ->and(DB::table('penjualan_kantors')->where('kd_nota_beli', 'PK-BEFORE-ESTIMATE-MIGRATION')->first())->toEqual($before)
        ->and($f['product']->fresh()->only(array_keys($stock)))->toBe($stock);
});
