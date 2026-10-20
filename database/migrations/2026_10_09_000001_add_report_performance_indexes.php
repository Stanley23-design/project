<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Live EXPLAIN: date sorts filesort; office-ledger code lookup scans its whole table.
        $indexes = [
            ['penjualan_sales', ['tanggal_penjualan', 'id'], 'perf_20261009_sales_date_id'],
            ['pelunasans', ['tanggal_pelunasan', 'id'], 'perf_20261009_pelunasan_date_id'],
            ['penjualan_kantors', ['kd_nota_beli'], 'perf_20261009_office_header_code'],
            ['tbl_penjualankantor', ['kd_nota_beli'], 'perf_20261009_office_ledger_code'],
        ];
        foreach ($indexes as [$table, $columns, $name]) {
            if (!Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $schema) => $schema->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        // Deliberately non-destructive: a pre-existing same-named index may have been
        // skipped by up(). Removing it on rollback would incorrectly claim ownership.
        // Optional index removal requires a separately reviewed deployment record.
    }
};
