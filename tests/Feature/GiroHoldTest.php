<?php

use App\GiroHoldService;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\Pelunasan;
use Carbon\Carbon;

function makeGiroTestBalance(array $overrides = []): FinancialBalance
{
    return FinancialBalance::create(array_merge([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => 987654,
        'source_code' => 'PKN-TEST-0001',
        'party_name' => 'Outlet Giro Test',
        'transaction_date' => '2026-10-01 09:00:00',
        'due_date' => '2026-10-20',
        'payment_type' => 'Giro',
        'original_amount' => 100000,
        'paid_amount' => 25000,
        'deduction_amount' => 0,
        'remaining_amount' => 75000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ], $overrides));
}

it('records one original giro hold for the remaining balance and is idempotent', function () {
    $balance = makeGiroTestBalance();
    $service = app(GiroHoldService::class);

    $first = $service->recordOriginal($balance, 'GIRO-ORIGINAL-01');
    $second = $service->recordOriginal($balance, 'GIRO-ORIGINAL-01');

    expect($first->id)->toBe($second->id)
        ->and(GiroHold::count())->toBe(1)
        ->and($first->financial_balance_id)->toBe($balance->id)
        ->and($first->pelunasan_id)->toBeNull()
        ->and($first->account_type)->toBe(FinancialBalance::TYPE_RECEIVABLE)
        ->and($first->no_giro)->toBe('GIRO-ORIGINAL-01')
        ->and($first->amount)->toBe(75000)
        ->and($first->issued_at->toDateString())->toBe('2026-10-01')
        ->and($first->clearing_date->toDateString())->toBe('2026-10-20');
});

it('records a converted credit settlement as a giro hold for only the settled amount and selected date', function () {
    $balance = makeGiroTestBalance([
        'payment_type' => 'Kredit',
        'remaining_amount' => 75000,
    ]);
    $pelunasan = Pelunasan::create([
        'kode_pelunasan' => 'PLN-TEST-0001',
        'financial_balance_id' => $balance->id,
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'nama_user' => 'Tester',
        'tanggal_pelunasan' => '2026-10-05 10:30:00',
        'metode' => Pelunasan::METHOD_PAYMENT,
        'metode_pembayaran' => 'giro',
        'total_bayar' => 25000,
        'saldo_sebelum' => 75000,
        'saldo_sesudah' => 50000,
        'pelunasan_penuh' => false,
        'status' => Pelunasan::STATUS_POSTED,
    ]);

    $hold = app(GiroHoldService::class)->recordSettlement($pelunasan, 'GIRO-SETTLEMENT-01', '2026-10-15');

    expect($hold->financial_balance_id)->toBe($balance->id)
        ->and($hold->pelunasan_id)->toBe($pelunasan->id)
        ->and($hold->account_type)->toBe(FinancialBalance::TYPE_RECEIVABLE)
        ->and($hold->no_giro)->toBe('GIRO-SETTLEMENT-01')
        ->and($hold->amount)->toBe(25000)
        ->and($hold->issued_at->toDateString())->toBe('2026-10-05')
        ->and($hold->clearing_date->toDateString())->toBe('2026-10-15')
        ->and(GiroHold::count())->toBe(1);
});

it('supports historical original giro holds without an available giro number', function () {
    $balance = makeGiroTestBalance();

    $hold = app(GiroHoldService::class)->recordOriginal($balance, null);

    expect($hold->no_giro)->toBeNull()
        ->and($hold->amount)->toBe(75000);
});

it('keeps a giro on hold after its scheduled date until the held amount is manually recorded', function () {
    $balance = makeGiroTestBalance();
    $hold = app(GiroHoldService::class)->recordOriginal($balance, 'GIRO-BOUNDARY');

    expect($hold->statusAt(Carbon::parse('2026-10-19')))->toBe(GiroHold::STATUS_HOLD)
        ->and($hold->statusAt(Carbon::parse('2026-10-20')))->toBe(GiroHold::STATUS_HOLD);

    app(\App\GiroHoldClearingService::class)->recordPayment(
        $hold,
        Carbon::parse('2026-10-24 10:00:00'),
        75000,
        'giro-boundary-manual-clear',
        null
    );

    expect($hold->fresh()->statusAt(Carbon::parse('2026-10-19')))->toBe(GiroHold::STATUS_CAIR);
});

it('does not reclassify original giro balances created before this feature', function () {
    $balance = makeGiroTestBalance([
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_id' => 987655,
        'source_code' => 'PB-TEST-0001',
        'transaction_date' => '2026-09-25 08:00:00',
        'due_date' => '2026-10-25',
        'payment_type' => ' GIRO ',
        'remaining_amount' => 60000,
    ]);

    $migration = require database_path('migrations/2026_10_05_000001_create_giro_holds_table.php');
    $migration->down();
    $migration->up();

    expect(GiroHold::where('financial_balance_id', $balance->id)->count())->toBe(0)
        ->and($balance->fresh()->remaining_amount)->toBe(60000);
});
