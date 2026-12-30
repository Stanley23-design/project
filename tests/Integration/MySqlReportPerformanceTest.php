<?php

// Explicitly opt-in CLI integration check. No tests or DDL target the configured live DB.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Queries\StockMovementQuery;
use App\Queries\ProfitReportQuery;
use App\Models\PenjualanKantor;
use App\ProfitReportService;

if (!in_array('--disposable', $argv, true) || DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('Run explicitly with --disposable and configured MySQL.');
}
$liveName = DB::connection()->getDatabaseName();
if (!preg_match('/^[A-Za-z0-9_]+$/D', $liveName)) {
    throw new RuntimeException('Unsupported source schema identifier.');
}
$name = 'codex_perf_test_'.bin2hex(random_bytes(8));
$admin = DB::connection();
$created = false;
$failure = null;
$results = [];
$check = function (bool $condition, string $label) use (&$results): void {
    if (!$condition) { throw new RuntimeException('FAILED: '.$label); }
    $results[] = $label;
};
try {
    $admin->statement("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $tables = $admin->select('SELECT TABLE_NAME AS name FROM information_schema.tables WHERE table_schema = ? AND table_type = ?', [$liveName, 'BASE TABLE']);
    foreach ($tables as $table) {
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $table->name)) { throw new RuntimeException('Unsupported table identifier.'); }
        // LIKE copies schema/indexes only, never source data or foreign key constraints.
        $admin->statement("CREATE TABLE `{$name}`.`{$table->name}` LIKE `{$liveName}`.`{$table->name}`");
    }
    config(['database.connections.perf_mysql' => array_merge(config('database.connections.mysql'), ['database' => $name, 'url' => null]), 'database.default' => 'perf_mysql']);
    DB::purge('perf_mysql');
    $check(DB::connection()->getDatabaseName() === $name, 'isolated test connection');
    if (in_array('--self-test-failure', $argv, true)) { $check(false, 'intentional harness failure'); }
    DB::table('pembelian_barangs')->insert(['kd_nota_p' => 'PB-MYSQL', 'distributor_id' => 1,
        'created_at' => '2026-10-09 12:00:00', 'items' => json_encode([['barang_id' => 1, 'nama_barang' => 'MySQL item',
            'qty' => 2, 'jenis' => 'dus', 'harga_beli' => 100, 'bonus' => [['barang_id' => 1, 'nama_barang' => 'Bonus',
                'qty' => 1, 'jenis' => 'pack', 'total_nilai' => 0]]]]),
        'bonus' => json_encode([['barang_id' => 1, 'nama_barang' => 'Nota bonus', 'qty' => 1, 'jenis' => 'pcs', 'total_nilai' => 0]])]);
    $stock = app(StockMovementQuery::class);
    $rows = $stock->query(1, null, null)->get();
    $check($rows->count() === 3 && (int) $rows->sum('qty') === 4 && (int) $rows->sum('total_harga') === 200, 'MySQL purchase/nested/nota bonus JSON rows');
    $keys = $stock->query(1, null, null, 'keys')->limit(1)->get()->all();
    $check($stock->query(1, null, null, 'rows', $keys)->count() === 1, 'MySQL selected movement identity');
    $check($stock->query(1, \Carbon\Carbon::parse('2026-10-10'), null)->count() === 0, 'MySQL movement date range');

    $items = [['barang_id' => 1, 'qty' => 3, 'harga_jual' => 101, 'disc_rp' => 2, 'disc_1' => 12.5, 'disc_2' => 7.5,
        'harga_modal_snapshot' => 0, 'bonus' => [['qty' => 2, 'total_nilai' => 0, 'harga_snapshot' => 99], ['qty' => 2, 'harga_modal_snapshot' => 3]]],
        ['barang_id' => 1, 'qty' => 2, 'harga_jual' => 400, 'harga_modal_snapshot' => null, 'harga_modal' => 40],
        ['qty' => 1, 'harga_jual' => 100, 'harga_modal_snapshot' => 20]];
    DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'PK-MYSQL', 'outlet_id' => 1,
        'tanggal_penjualan' => '2026-10-09 12:00:00', 'items' => json_encode($items), 'grand_total' => 0]);
    DB::table('tbl_penjualankantor')->insert(['kd_nota_beli' => 'PK-MYSQL', 'nama_user' => 'Test',
        'diskon_potongan' => 24, 'bonus' => json_encode([['qty' => 2, 'harga_snapshot' => 7]])]);
    $expected = ['harga_jual' => 1203, 'modal_barang' => 100, 'bonus' => 20, 'bonus_disc' => 87, 'profit' => 996];
    $actual = app(ProfitReportQuery::class)->totals(['source' => 'kantor']);
    $check($actual === $expected, 'MySQL office discount/cost/zero/null formula parity');
    $reference = app(ProfitReportService::class)->calculateOffice(PenjualanKantor::with('tblPenjualankantor')->first(), collect());
    foreach ($expected as $key => $amount) { $check($reference[$key] === $amount, 'PHP reference '.$key); }

    DB::table('barangs')->insert(['id' => 1, 'nama_barang' => 'Master cost', 'id_satuan' => 1,
        'qtystok' => 10, 'harga_modal' => 60, 'grand_total' => 600]);
    DB::table('tbl_barangkeluar')->insert(['id' => 1, 'NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-MYSQL',
        'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '09:00:00']);
    DB::table('penjualan_sales')->insert(['id' => 1, 'kd_nota_p' => 'PJS-MYSQL', 'kd_nota_k' => 'BK-MYSQL',
        'barang_keluar_id' => 1, 'outlet_id' => 1, 'nama_user' => 'Tester', 'tanggal_penjualan' => '2026-10-09 12:00:00',
        'nilai_ppn' => 50, 'diskon_potongan' => 40]);
    foreach ([[1, 2, 300, 60, 600], [null, 1, 100, 5, 25]] as $i => [$productId, $qty, $price, $discount, $snapshot]) {
        DB::table('penjualan_sales_items')->insert(['id' => $i + 1, 'penjualan_sales_id' => 1,
            'barang_keluar_item_id' => $i + 1, 'barang_id' => $productId, 'qty' => $qty, 'jenis' => 'dus', 'nama_satuan' => 'DUS',
            'harga_jual' => $price, 'nilai_disc_rp' => $discount, 'total_harga' => 0,
            'info_barang' => json_encode(['harga_modal_snapshot' => $snapshot])]);
        DB::table('penjualan_sales_item_bonuses')->insert(['penjualan_sales_item_id' => $i + 1,
            'barang_keluar_item_id' => $i + 1, 'barang_id' => 1, 'qty' => 1, 'jenis' => 'dus', 'nama_satuan' => 'DUS', 'total_nilai' => 10]);
    }
    DB::table('penjualan_sales_retur_items')->insert(['penjualan_sales_id' => 1, 'retur_barang_process_item_id' => 1,
        'barang_id' => 1, 'qty' => 2, 'jenis' => 'dus', 'nama_satuan' => 'DUS', 'harga_jual' => 80,
        'nilai_disc_rp' => 5, 'nilai_disc_1' => 2, 'nilai_disc_2' => 1, 'total_harga' => 152,
        'info_barang' => json_encode(['harga_modal_snapshot' => 500])]);
    DB::table('penjualan_sales_bonuses')->insert(['penjualan_sales_id' => 1, 'barang_keluar_item_id' => 1,
        'barang_id' => 1, 'qty' => 1, 'jenis' => 'dus', 'nama_satuan' => 'DUS', 'total_nilai' => 20]);
    $salesExpected = ['harga_jual' => 910, 'modal_barang' => 2225, 'bonus' => 40, 'bonus_disc' => 113, 'profit' => -1468];
    $check(app(ProfitReportQuery::class)->totals(['source' => 'sales']) === $salesExpected, 'MySQL sales regular/return/master/orphan/PPN/bonuses parity');
    $salesReference = app(ProfitReportService::class)->calculateSales(\App\Models\PenjualanSales::with([
        'items.barang', 'items.itemBonuses', 'returItems.barang', 'bonuses'])->first());
    foreach ($salesExpected as $key => $amount) { $check($salesReference[$key] === $amount, 'MySQL sales PHP reference '.$key); }
    DB::table('financial_balances')->insert(['id' => 1, 'account_type' => 'piutang', 'source_type' => 'penjualan_sales',
        'source_id' => 1, 'source_code' => 'PJS-MYSQL', 'party_name' => 'Giro test', 'payment_type' => ' Giro ',
        'transaction_date' => '2026-10-09 12:00:00', 'original_amount' => 1000, 'remaining_amount' => 700]);
    DB::table('giro_holds')->insert(['financial_balance_id' => 1, 'origin_type' => 'original', 'origin_id' => 1,
        'account_type' => 'piutang', 'amount' => 500, 'no_giro' => 'MY%_GIRO', 'issued_at' => '2026-10-09 12:00:00',
        'clearing_date' => '2026-10-10']);
    $giro = app(\App\Queries\GiroStatusQuery::class)->query('piutang', ['search' => '%_'],
        \Carbon\CarbonImmutable::parse('2026-10-09 16:01:00', 'UTC'))->get();
    $check($giro->count() === 1 && $giro->first()->giro_status === 'cair' && (int) $giro->first()->original_amount === 500,
        'MySQL Giro legacy exclusion/literal search/local clearing/instrument amount');

    DB::table('tbl_keranjangbarangkeluar')->insert(['id' => 1, 'BARANG_KELUAR_ID' => 1, 'KD_NOTA_K' => 'BK-MYSQL',
        'ID_BARANG' => 1, 'QTY' => 2, 'SISA_QTY' => 2, 'JENIS' => 'dus', 'NAMA_SATUAN' => 'DUS',
        'INFO_BARANG' => json_encode(['NAMA_BARANG' => 'Historic dispatch', 'TOTAL_HARGA' => 0])]);
    DB::table('retur_barangs')->insert(['id' => 1, 'kode_retur' => 'RET-MYSQL', 'source_type' => 'main_stock',
        'nama_user' => 'Tester', 'tanggal_retur' => '2026-10-09 13:00:00']);
    DB::table('retur_barang_items')->insert(['id' => 1, 'retur_barang_id' => 1, 'barang_id' => 1,
        'nama_barang' => 'Main stock return dispatch', 'qty_dijual' => 3, 'qty_retur' => 3, 'qty_sisa' => 3,
        'jenis' => 'dus', 'nama_satuan' => 'DUS', 'nilai_retur' => 300, 'alasan' => 'Test']);
    foreach (['active', 'cancelled'] as $i => $status) {
        DB::table('retur_barang_processes')->insert(['id' => $i + 1, 'retur_barang_id' => 1,
            'kode_proses' => 'RTP-MYSQL-'.$i, 'process_type' => 'main_stock', 'nama_user' => 'Tester',
            'tanggal_proses' => '2026-10-09 14:00:00', 'status' => $status]);
        DB::table('retur_barang_process_items')->insert(['retur_barang_process_id' => $i + 1, 'retur_stock_id' => 1,
            'barang_id' => 1, 'nama_barang' => 'Returned to main stock', 'qty' => 1, 'jenis' => 'dus',
            'nama_satuan' => 'DUS', 'total_nilai' => 100]);
    }
    DB::table('kekurangan_barangs')->insert(['id' => 1, 'kode_kekurangan' => 'KB-MYSQL',
        'barang_keluar_id' => 1, 'kd_nota_k' => 'BK-MYSQL', 'tanggal_rekonsiliasi' => '2026-10-09 15:00:00']);
    DB::table('kekurangan_barang_items')->insert(['id' => 1, 'kekurangan_barang_id' => 1, 'barang_keluar_item_id' => 1,
        'barang_id' => 1, 'expected_qty' => 2, 'physical_qty' => 1, 'shortage_qty' => 1, 'jenis' => 'dus',
        'nama_satuan' => 'DUS', 'info_barang' => json_encode(['NAMA_BARANG' => 'Shortage returned'])]);
    DB::table('kekurangan_barang_processes')->insert(['id' => 1, 'kekurangan_barang_id' => 1,
        'reference_code' => 'KB-RETURN', 'resolution_type' => 'return_stock', 'status' => 'active',
        'transaction_at' => '2026-10-09 15:00:00']);
    DB::table('kekurangan_barang_resolutions')->insert(['item_id' => 1, 'process_id' => 1,
        'reference_code' => 'KB-RETURN', 'resolution_type' => 'return_stock', 'qty' => 1, 'total_harga' => 50]);
    $movements = $stock->query(1, null, null)->get();
    $dispatch = $movements->firstWhere('source_key', 6);
    $check($dispatch->nama_barang === 'Historic dispatch' && (int) $dispatch->total_harga === 0,
        'MySQL uppercase historic dispatch preserves explicit zero');
    $check($movements->where('source_key', 7)->count() === 1 && (int) $movements->firstWhere('source_key', 7)->qty === 3,
        'MySQL main-stock return outgoing branch');
    $check($movements->where('source_key', 8)->count() === 1 && (int) $movements->firstWhere('source_key', 8)->total_harga === 100,
        'MySQL return-to-master active-only branch');
    $check($movements->where('source_key', 9)->count() === 1 && $movements->firstWhere('source_key', 9)->nama_barang === 'Shortage returned',
        'MySQL active shortage stock-return branch');

    // Growth fixtures are exclusively in the disposable schema; never copy business rows.
    for ($start = 1; $start <= 20000; $start += 200) {
        $batch = [];
        foreach (range($start, $start + 199) as $id) {
            $batch[] = ['kd_nota_p' => 'PB-GROW-'.$id, 'distributor_id' => 1,
                'created_at' => '2026-10-09 12:00:00', 'items' => json_encode([['barang_id' => 1,
                    'nama_barang' => 'Growth', 'qty' => 1, 'jenis' => 'dus', 'harga_beli' => 100]])];
        }
        DB::table('pembelian_barangs')->insert($batch);
    }
    // Three purchase + two office + dispatch + return outgoing + return incoming + shortage = nine.
    $check($stock->query(1, null, null, 'count')->count() === 20009, 'MySQL 20k movement count');
    $page = $stock->query(1, null, null, 'keys')->orderByDesc('occurred_at')->orderBy('source_key')->orderByDesc('parent_id')
        ->orderBy('line_id')->orderBy('nested_id')->limit(10)->get()->all();
    $check(count($page) === 10 && $stock->query(1, null, null, 'rows', $page)->count() === 10,
        'MySQL 20k bounded movement identity/detail page');
    $migration = require __DIR__.'/../../database/migrations/2026_10_09_000001_add_report_performance_indexes.php';
    $migration->up();
    $migration->up();
    $check(\Illuminate\Support\Facades\Schema::hasIndex('tbl_penjualankantor', 'perf_20261009_office_ledger_code'), 'MySQL additive migration idempotency');
    echo json_encode(['passed' => $results, 'database' => $name], JSON_PRETTY_PRINT).PHP_EOL;
} catch (\Throwable $exception) {
    // Laravel's CLI exception renderer can otherwise return zero for a standalone script.
    $failure = $exception;
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
} finally {
    DB::disconnect('perf_mysql');
    if ($created) {
        if (!preg_match('/^codex_perf_test_[a-f0-9]{16}$/D', $name) || $name === $liveName) {
            throw new RuntimeException('Refusing unsafe cleanup target.');
        }
        $admin->statement("DROP DATABASE `{$name}`");
        echo 'Removed only disposable test database '.$name.PHP_EOL;
    }
}
if ($failure !== null) { exit(1); }
