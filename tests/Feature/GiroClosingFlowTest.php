<?php

use App\DailyClosingCalculator;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\Pelunasan;
use App\Models\User;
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

function giroClosingPayment(FinancialBalance $balance, int $amount, string $code, ?string $channel, string $paidAt = '2026-10-05 10:00:00'): Pelunasan
{
    return Pelunasan::create([
        'kode_pelunasan' => $code,
        'financial_balance_id' => $balance->id,
        'account_type' => $balance->account_type,
        'nama_user' => 'Test User',
        'tanggal_pelunasan' => $paidAt,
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

    expect($summary['receivable_payments'])->toBe(35000)
        ->and($summary['payable_payments'])->toBe(10000)
        ->and($summary['sales_cash_transfer'])->toBe(0)
        ->and($summary['giro_receivable_cair'])->toBe(0)
        ->and($summary['giro_payable_cair'])->toBe(0)
        ->and($summary['fresh_money'])->toBe(5000)
        ->and($summary['fresh_money_bank'])->toBe(20000)
        ->and($summary['calculation_details']['detail_rows']['bank_settlements'])->toHaveCount(2)
        ->and($summary['calculation_details']['detail_rows']['bank_giro_cair'])->toBeEmpty();
});

it('shows incoming credit payments under receivables without adding transfers to cash or duplicating bank receipts', function () {
    $receivable = giroClosingBalance(FinancialBalance::TYPE_RECEIVABLE, 'Kredit', 'KREDIT-TRANSFER-90000', 90000);
    $payable = giroClosingBalance(FinancialBalance::TYPE_PAYABLE, 'Kredit', 'UTANG-TRANSFER-20000', 20000);
    $legacyCash = giroClosingBalance(FinancialBalance::TYPE_RECEIVABLE, 'Kredit', 'CASH-PIUTANG-5000', 5000);
    $giroBalance = giroClosingBalance(FinancialBalance::TYPE_RECEIVABLE, 'Kredit', 'GIRO-PIUTANG-10000', 10000);
    $explicitCash = giroClosingBalance(FinancialBalance::TYPE_RECEIVABLE, 'Kredit', 'CASH-PIUTANG-3000', 3000);

    giroClosingPayment($receivable, 90000, 'PLN-TRANSFER-90000', 'transfer', '2026-10-05 15:30:00');
    giroClosingPayment($payable, 20000, 'PLN-TRANSFER-UTANG-20000', 'transfer');
    giroClosingPayment($giroBalance, 10000, 'PLN-GIRO-IGNORED', 'giro');
    giroClosingPayment($legacyCash, 5000, 'PLN-CASH-5000', null);
    giroClosingPayment($explicitCash, 3000, 'PLN-CASH-3000', 'cash');

    $closing = app(DailyClosingCalculator::class)->calculate('2026-10-05');
    $nextDay = app(DailyClosingCalculator::class)->calculate('2026-10-06');
    $salesRows = $closing['calculation_details']['detail_rows']['sales_cash_transfer'];
    $receivableRows = collect($closing['calculation_details']['detail_rows']['receivable_payments'])->keyBy('code');

    expect($closing['sales_cash_transfer'])->toBe(0)
        ->and($salesRows)->toBeEmpty()
        ->and($receivableRows)->toHaveCount(3)
        ->and($receivableRows['KREDIT-TRANSFER-90000']['date'])->toBe('05/10/2026 23:30')
        ->and($receivableRows['KREDIT-TRANSFER-90000']['type'])->toContain('Pelunasan Transfer')
        ->and($receivableRows['KREDIT-TRANSFER-90000']['amount'])->toBe(90000)
        ->and($closing['receivable_payments'])->toBe(98000)
        ->and($closing['total_inflow'])->toBe(8000)
        ->and($closing['fresh_money'])->toBe(8000)
        ->and($closing['fresh_money_bank'])->toBe(70000)
        ->and($nextDay['sales_cash_transfer'])->toBe(0)
        ->and($nextDay['fresh_money_bank'])->toBe(0);

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('daily_closing.index', ['date' => '2026-10-05']))
        ->assertOk()
        ->assertSee('KREDIT-TRANSFER-90000')
        ->assertDontSee('Kredit → Transfer Rp 90.000,-')
        ->assertSee('Transfer net Rp 70.000,-')
        ->assertDontSee('Pelunasan Transfer net');
});
