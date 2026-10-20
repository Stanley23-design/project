<?php

use App\Queries\ReportDateRange;
use Illuminate\Support\Facades\DB;

it('uses index friendly inclusive calendar filters including single bounds', function () {
    foreach (['2024-02-28 23:59:59', '2024-02-29 00:00:00', '2024-02-29 23:59:59', '2024-03-01 00:00:00'] as $index => $date) {
        DB::table('financial_balances')->insert(['account_type' => 'piutang', 'source_type' => 'penjualan_kantor',
            'source_id' => $index + 1, 'source_code' => 'DATE-'.$index, 'party_name' => 'Date test',
            'transaction_date' => $date, 'payment_type' => 'Kredit', 'original_amount' => 1, 'remaining_amount' => 1]);
    }
    $query = DB::table('financial_balances');
    ReportDateRange::apply($query, 'transaction_date', '2024-02-29', '2024-02-29');
    expect($query->count())->toBe(2)->and(strtolower($query->toSql()))->not->toContain('date(');
    $from = DB::table('financial_balances');
    ReportDateRange::apply($from, 'transaction_date', '2024-02-29', null);
    expect($from->count())->toBe(3);
    $to = DB::table('financial_balances');
    ReportDateRange::apply($to, 'transaction_date', null, '2024-02-29');
    expect($to->count())->toBe(3);
    $dates = DB::table('financial_balances');
    ReportDateRange::apply($dates, 'due_date', '2024-02-29', '2024-02-29', true);
    expect($dates->getBindings())->toBe(['2024-02-29', '2024-03-01']);
});

it('accepts a to-only calendar filter on the sales recap', function () {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    $this->actingAs($user)->get(route('penjualan_sales.rekap', ['to_date' => '2026-10-09']))
        ->assertOk()->assertSessionHasNoErrors();
});

it('does not wrap remaining recap date columns in SQL functions', function (string $route) {
    $user = \App\Models\User::factory()->create(['is_admin' => true]);
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
    $this->actingAs($user)->get(route($route, ['from_date' => '2024-02-29', 'to_date' => '2024-02-29']))->assertOk();
    expect(collect($queries)->filter(fn ($sql) => preg_match('/\b(date|strftime)\s*\(/i', $sql)))->toBeEmpty();
})->with(['pembelian_barang.rekap', 'tbl_barangkeluar.index', 'tbl_kelebihanbarang.index', 'biaya_pengeluaran.index']);
