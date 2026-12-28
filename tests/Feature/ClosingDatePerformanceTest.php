<?php

use App\DailyClosingCalculator;
use App\Models\DailyClosing;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('reads overlapping closing sources once instead of loading each invoice twice', function () {
    $cash = \App\Models\JenisPembayaran::firstOrCreate(['nama_jenis' => 'Cash']);
    $credit = \App\Models\JenisPembayaran::firstOrCreate(['nama_jenis' => 'Kredit']);
    DB::table('tbl_belibarang')->insert([
        ['kd_nota_p' => 'PB-PAST-CASH', 'nama_user' => 'Tester', 'jenis_pembayaran_id' => $cash->id,
            'created_at' => '2026-10-01 04:00:00', 'tgl_lunas' => '2026-10-09 04:00:00',
            'sts_lunas' => true, 'total_bayar' => 100],
        ['kd_nota_p' => 'PB-NEW-CREDIT', 'nama_user' => 'Tester', 'jenis_pembayaran_id' => $credit->id,
            'created_at' => '2026-10-09 04:00:00', 'tgl_lunas' => null,
            'sts_lunas' => false, 'total_bayar' => 200],
    ]);
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
    $summary = app(DailyClosingCalculator::class)->calculate('2026-10-09');
    expect($summary['purchases_cash_transfer'])->toBe(100)->and($summary['purchases_credit_giro'])->toBe(200);
    foreach (['tbl_belibarang', 'penjualan_kantors', 'penjualan_sales'] as $table) {
        expect(collect($queries)->filter(fn ($sql) => preg_match('/^select .*? from ["`]'.$table.'["`]/i', $sql)))
            ->toHaveCount(1);
    }
});

it('does not auto clear legacy or ledger Giro by scheduled date', function () {
    foreach (['2026-10-08', '2026-10-09', '2026-10-10', null] as $i => $date) {
        $balance = FinancialBalance::create(['account_type' => 'piutang', 'source_type' => 'penjualan_kantor',
            'source_id' => $i + 1, 'source_code' => 'BOUNDARY-'.$i, 'party_name' => 'Boundary',
            'transaction_date' => '2026-10-01', 'payment_type' => 'Giro',
            'due_date' => $date, 'original_amount' => 100, 'remaining_amount' => 100]);
        if ($i === 1) {
            GiroHold::create(['financial_balance_id' => $balance->id, 'origin_type' => 'original',
                'origin_id' => $balance->id, 'account_type' => 'piutang', 'amount' => 100,
                'issued_at' => '2026-10-01', 'clearing_date' => $date]);
        }
    }
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
    $summary = app(DailyClosingCalculator::class)->calculate('2026-10-09');
    expect($summary['fresh_money_bank'])->toBe(0)
        ->and($summary['giro_receivable_cair'])->toBe(0);
    $dayBefore = app(DailyClosingCalculator::class)->calculate('2026-10-08');
    expect($dayBefore['giro_receivable_cair'])->toBe(0)
        ->and($dayBefore['fresh_money'])->toBe(0);
    expect(collect($queries)->filter(fn ($sql) => str_contains($sql, 'financial_balances') || str_contains($sql, 'giro_holds'))
        ->filter(fn ($sql) => str_contains(strtolower($sql), 'date(')))->toBeEmpty();
});

it('includes prior saved closings but excludes the next day from cumulative fresh money', function () {
    $user = User::factory()->create(['is_admin' => true]);
    foreach (['2026-10-08' => 100, '2026-10-09' => 200, '2026-10-10' => 900] as $date => $amount) {
        DailyClosing::create(['closing_date' => $date, 'period_start' => $date.' 00:00:00',
            'period_end' => $date.' 23:59:59', 'fresh_money' => $amount,
            'closed_by' => $user->id, 'closed_by_name' => $user->name, 'closed_at' => $date.' 23:59:59']);
    }
    $this->actingAs($user)->get(route('daily_closing.index', ['date' => '2026-10-09']))
        ->assertOk()->assertViewHas('grandFreshMoney', 300);
});

it('includes saved bank and cash fresh money through the selected date', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $closings = [];
    foreach ([['2026-10-08', 100, 50], ['2026-10-09', 200, -30], ['2026-10-10', 900, 1000]] as [$date, $cash, $bank]) {
        $closings[] = DailyClosing::create([
            'closing_date' => $date, 'period_start' => $date.' 00:00:00',
            'period_end' => $date.' 23:59:59', 'fresh_money' => $cash, 'fresh_money_bank' => $bank,
            'closed_by' => $user->id, 'closed_by_name' => $user->name, 'closed_at' => $date.' 23:59:59',
        ]);
    }
    $this->actingAs($user)->get(route('daily_closing.index', ['date' => '2026-10-09']))
        ->assertOk()->assertViewHas('grandFreshMoney', 320);
    $this->get(route('daily_closing.show', $closings[1]))
        ->assertOk()->assertViewHas('grandFreshMoney', 320);
    $this->get(route('daily_closing.index', ['date' => '2026-10-07']))
        ->assertOk()->assertViewHas('grandFreshMoney', 0);
});
