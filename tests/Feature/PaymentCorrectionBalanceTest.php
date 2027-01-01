<?php

use App\Models\FinancialBalance;
use App\Services\PaymentCorrectionBalance;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

it('calculates a corrected payment without changing the balance record', function () {
    $balance = new FinancialBalance(['original_amount' => 100000, 'paid_amount' => 30000, 'deduction_amount' => 10000, 'remaining_amount' => 60000]);
    $result = app(PaymentCorrectionBalance::class)->calculate($balance, 30000, 50000);
    expect($result)->toBe(['paid_amount' => 50000, 'remaining_amount' => 40000, 'status' => FinancialBalance::STATUS_PARTIAL])
        ->and($balance->paid_amount)->toBe(30000)->and($balance->remaining_amount)->toBe(60000);
});

it('atomically updates a locked financial balance for a corrected payment', function () {
    $balance = FinancialBalance::create(['account_type' => 'piutang', 'source_type' => 'test', 'source_id' => 1,
        'source_code' => 'TEST-CORRECTION', 'party_name' => 'Test', 'transaction_date' => '2027-01-02 01:00:00',
        'payment_type' => 'Kredit', 'original_amount' => 100000, 'paid_amount' => 30000,
        'deduction_amount' => 10000, 'remaining_amount' => 60000, 'status' => FinancialBalance::STATUS_PARTIAL]);
    DB::transaction(fn () => app(\App\FinancialBalanceService::class)->correctPaymentAmount($balance, 30000, 50000));
    expect($balance->fresh()->paid_amount)->toBe(50000)->and($balance->fresh()->remaining_amount)->toBe(40000);
    expect(fn () => DB::transaction(fn () => app(\App\FinancialBalanceService::class)->correctPaymentAmount($balance, 50000, 90001)))
        ->toThrow(ValidationException::class);
    expect($balance->fresh()->paid_amount)->toBe(50000)->and($balance->fresh()->remaining_amount)->toBe(40000);
});

it('detects full settlement and rejects an overpayment or inconsistent balance', function () {
    $balance = new FinancialBalance(['original_amount' => 100000, 'paid_amount' => 30000, 'deduction_amount' => 10000, 'remaining_amount' => 60000]);
    $calculator = app(PaymentCorrectionBalance::class);
    expect($calculator->calculate($balance, 30000, 90000)['status'])->toBe(FinancialBalance::STATUS_PAID);
    expect(fn () => $calculator->calculate($balance, 30000, 90001))->toThrow(ValidationException::class);
    expect(fn () => $calculator->calculate($balance, 30001, 10000))->toThrow(ValidationException::class);
});

it('allows cancellation and a subsequent correction without allowing negative amounts', function () {
    $balance = new FinancialBalance(['original_amount' => 100000, 'paid_amount' => 30000, 'deduction_amount' => 0, 'remaining_amount' => 70000]);
    $calculator = app(PaymentCorrectionBalance::class);
    expect($calculator->calculate($balance, 30000, 0))->toBe(['paid_amount' => 0, 'remaining_amount' => 100000, 'status' => FinancialBalance::STATUS_UNPAID]);
    $balance->paid_amount = 0;
    expect($calculator->calculate($balance, 0, 20000)['remaining_amount'])->toBe(80000);
    expect(fn () => $calculator->calculate($balance, 0, -1))->toThrow(ValidationException::class);
});
