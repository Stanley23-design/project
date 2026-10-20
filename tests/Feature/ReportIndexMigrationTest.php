<?php

use Illuminate\Support\Facades\Schema;

it('adds verified nonunique report indexes idempotently and keeps existing indexes on rollback', function () {
    $migration = require database_path('migrations/2026_10_09_000001_add_report_performance_indexes.php');
    $migration->up();
    $migration->up();
    foreach (['penjualan_sales' => 'perf_20261009_sales_date_id', 'pelunasans' => 'perf_20261009_pelunasan_date_id',
        'tbl_penjualankantor' => 'perf_20261009_office_ledger_code', 'penjualan_kantors' => 'perf_20261009_office_header_code'] as $table => $index) {
        expect(Schema::hasIndex($table, $index))->toBeTrue();
    }
    $migration->down();
    expect(Schema::hasIndex('penjualan_sales', 'penjualan_sales_kd_nota_p_unique'))->toBeTrue();
});
