<?php

use App\DailyClosingCalculator;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\Pelunasan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function giroClosingBalance(string $account, string $paymentType, string $code, int $amount, ?string $dueDate = null): FinancialBalance
{
    static $sourceId = 990000;

    return FinancialBalance::create([
        'account_type' => $account,
        'source_type' => $account === FinancialBalance::TYPE_PAYABLE
            ? FinancialBalance::SOURCE_PURCHASE
            : FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => ++$sourceId,
        'source_code' => $code,
        'party_name' => 'Party '.$code,
        'transaction_date' => '2026-10-01 09:00:00',
        'due_date' => $dueDate,
        'payment_type' => $paymentType,
        'original_amount' => $amount,
        'paid_amount' => 0,
        'deduction_amount' => 0,
        'remaining_amount' => $amount,
        'status' => FinancialBalance::STATUS_UNPAID,
    ]);
}

function giroClosingPayment(FinancialBalance $balance, int $amount, string $code, ?string $channel): Pelunasan
{
    return Pelunasan::create([
        'kode_pelunasan' => $code,
        'financial_balance_id' => $balance->id,
        'account_type' => $balance->account_type,
        'nama_user' => 'Test User',
        'tanggal_pelunasan' => '2026-10-05 10:00:00',
        'metode' => Pelunasan::METHOD_PAYMENT,
        'metode_pembayaran' => $channel,
        'total_bayar' => $amount,
        'saldo_sebelum' => $amount,
        'saldo_sesudah' => 0,
        'pelunasan_penuh' => true,
        'status' => Pelunasan::STATUS_POSTED,
    ]);
}

it('routes new transfer settlements and cleared giro to bank while preserving legacy cash behavior', function () {
    $creditReceivable = giroClosingBalance(FinancialBalance::TYPE_RECEIVABLE, 'Kredit', 'KREDIT-PIUTANG', 40000);
    $creditPayable = giroClosingBalance(FinancialBalance::TYPE_PAYABLE, 'Kredit', 'KREDIT-UTANG', 30000);
    giroClosingPayment($creditReceivable, 25000, 'PLN-TRANSFER-PIUTANG', 'transfer');
    giroClosingPayment($creditPayable, 5000, 'PLN-TRANSFER-UTANG', 'transfer');
    giroClosingPayment($creditReceivable, 15000, 'PLN-GIRO-PIUTANG', 'giro');

    $legacyReceivable = giroClosingBalance(FinancialBalance::TYPE_RECEIVABLE, 'Kredit', 'LEGACY-PIUTANG', 10000);
    $legacyPayable = giroClosingBalance(FinancialBalance::TYPE_PAYABLE, 'Kredit', 'LEGACY-UTANG', 5000);
    giroClosingPayment($legacyReceivable, 10000, 'PLN-LEGACY-PIUTANG', null);
    giroClosingPayment($legacyPayable, 5000, 'PLN-LEGACY-UTANG', null);

    $originalReceivable = giroClosingBalance(FinancialBalance::TYPE_RECEIVABLE, 'Giro', 'ORIGINAL-GIRO-PIUTANG', 30000, '2026-10-05');
    $originalPayable = giroClosingBalance(FinancialBalance::TYPE_PAYABLE, 'Giro', 'ORIGINAL-GIRO-UTANG', 20000, '2026-10-05');
    giroClosingBalance(FinancialBalance::TYPE_RECEIVABLE, 'Giro', 'LEGACY-ORIGINAL-GIRO', 7000, '2026-10-05');
    $notYetCleared = giroClosingBalance(FinancialBalance::TYPE_RECEIVABLE, 'Giro', 'FUTURE-GIRO', 100000, '2026-10-06');
    GiroHold::create([
        'financial_balance_id' => $originalReceivable->id,
        'origin_type' => 'original',
        'origin_id' => $originalReceivable->id,
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'no_giro' => 'ORI-PIUTANG-01',
        'amount' => 30000,
        'issued_at' => '2026-10-01 09:00:00',
        'clearing_date' => '2026-10-05',
    ]);
    GiroHold::create([
        'financial_balance_id' => $originalPayable->id,
        'origin_type' => 'original',
        'origin_id' => $originalPayable->id,
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'no_giro' => 'ORI-UTANG-01',
        'amount' => 20000,
        'issued_at' => '2026-10-01 09:00:00',
        'clearing_date' => '2026-10-05',
    ]);
    GiroHold::create([
        'financial_balance_id' => $notYetCleared->id,
        'origin_type' => 'original',
        'origin_id' => $notYetCleared->id,
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'no_giro' => 'ORI-FUTURE-01',
        'amount' => 100000,
        'issued_at' => '2026-10-01 09:00:00',
        'clearing_date' => '2026-10-06',
    ]);
    $settlement = Pelunasan::where('kode_pelunasan', 'PLN-GIRO-PIUTANG')->sole();
    GiroHold::create([
        'financial_balance_id' => $creditReceivable->id,
        'pelunasan_id' => $settlement->id,
        'origin_type' => 'pelunasan',
        'origin_id' => $settlement->id,
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'no_giro' => 'SETTLEMENT-01',
        'amount' => 15000,
        'issued_at' => '2026-10-05 10:00:00',
        'clearing_date' => '2026-10-05',
    ]);

    $summary = app(DailyClosingCalculator::class)->calculate('2026-10-05');

    expect($summary['receivable_payments'])->toBe(10000)
        ->and($summary['payable_payments'])->toBe(5000)
        ->and($summary['giro_receivable_cair'])->toBe(7000)
        ->and($summary['giro_payable_cair'])->toBe(0)
        ->and($summary['fresh_money'])->toBe(12000)
        ->and($summary['fresh_money_bank'])->toBe(45000)
        ->and($summary['calculation_details']['detail_rows']['bank_settlements'])->toHaveCount(2)
        ->and($summary['calculation_details']['detail_rows']['bank_giro_cair'])->toHaveCount(3);
});
