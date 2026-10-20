<?php

// CLI-only measurements: an explicit read-only transaction prevents report writes.
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (\Illuminate\Support\Facades\DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('This check requires the configured MySQL database.');
}
$db = \Illuminate\Support\Facades\DB::connection();
$db->statement('SET TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    $result = ['database' => $db->getDatabaseName(), 'indexes' => []];
    foreach (['penjualan_sales', 'penjualan_kantors', 'tbl_penjualankantor', 'pelunasans', 'financial_balances', 'pembelian_barangs', 'tbl_barangkeluar', 'giro_holds'] as $table) {
        $result['indexes'][$table] = $db->select('SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_list FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? GROUP BY INDEX_NAME', [$table]);
    }
    foreach (['sales_date' => "SELECT id FROM penjualan_sales WHERE tanggal_penjualan >= '2026-09-01 00:00:00' AND tanggal_penjualan < '2026-10-01 00:00:00' ORDER BY tanggal_penjualan DESC, id DESC LIMIT 10",
        'office_ledger' => "SELECT id FROM tbl_penjualankantor WHERE kd_nota_beli = 'PKN-PMD/1026-001'",
        'history_date' => 'SELECT id FROM pelunasans ORDER BY tanggal_pelunasan DESC, id DESC LIMIT 10'] as $key => $sql) {
        $result['explain'][$key] = $db->select('EXPLAIN '.$sql);
    }
    if (in_array('--reports', $argv, true)) {
        foreach (['profit_headers' => fn () => app(\App\Queries\ProfitReportQuery::class)->headers([])->orderByDesc('occurred_at')->orderBy('source')->orderByDesc('id')->paginate(10)->total(),
            'profit_totals' => fn () => app(\App\Queries\ProfitReportQuery::class)->totals([]),
            'normal_status' => fn () => app(\App\Queries\FinancialStatusQuery::class)->normal('piutang', [])->toBase()->selectRaw('SUM(original_amount) original, SUM(remaining_amount) remaining')->first(),
            'giro_status' => fn () => app(\App\Queries\GiroStatusQuery::class)->query('piutang', [], now())->paginate(10)->total()] as $key => $run) {
            $start = microtime(true);
            $result['reports'][$key] = ['result' => $run(), 'ms' => round((microtime(true) - $start) * 1000, 2)];
        }
        $movement = app(\App\Queries\StockMovementQuery::class);
        $identities = [];
        foreach (['stock_count' => fn () => $movement->query(null, null, null, 'count')->count(),
            'stock_page_keys' => function () use ($movement, &$identities) {
                $identities = $movement->query(null, null, null, 'keys')->orderByDesc('occurred_at')->orderBy('source_key')
                    ->orderByDesc('parent_id')->orderBy('line_id')->orderBy('nested_id')->limit(10)->get()->all();
                return count($identities);
            },
            'stock_page_values' => function () use ($movement, &$identities) { return $movement->query(null, null, null, 'rows', $identities)->get()->count(); },
            'sales_recap_page' => fn () => \App\Models\PenjualanSales::with(['outlet:id,nama_outlet', 'jenisPembayaran:id,nama_jenis'])
                ->select(['id', 'kd_nota_p', 'outlet_id', 'jenis_pembayaran_id', 'tanggal_penjualan', 'total_bayar'])
                ->orderByDesc('tanggal_penjualan')->orderByDesc('id')->paginate(10)->total(),
            'history_page' => fn () => \App\Models\Pelunasan::with('balance:id,source_code,party_name')
                ->orderByDesc('tanggal_pelunasan')->orderByDesc('id')->paginate(10)->total(),
            'normal_status_page' => fn () => app(\App\Queries\FinancialStatusQuery::class)->normal('piutang', [])
                ->orderByDesc('transaction_date')->orderByDesc('id')->paginate(10)->total()] as $key => $run) {
            $start = microtime(true);
            $result['reports'][$key] = ['result' => $run(), 'ms' => round((microtime(true) - $start) * 1000, 2)];
        }
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} finally {
    $db->rollBack();
}
