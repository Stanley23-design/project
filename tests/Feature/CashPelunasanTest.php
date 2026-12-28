<?php

use App\DailyClosingCalculator;
use App\Models\FinancialBalance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('records cash receivable and payable payments in cash closing without changing bank totals', function () {
    $receivable = FinancialBalance::create([
        'account_type' => 'piutang', 'source_type' => FinancialBalance::SOURCE_OFFICE_SALE, 'source_id' => 900001,
        'source_code' => 'TEST-CASH-RECEIVABLE', 'party_name' => 'Cash Customer', 'transaction_date' => '2026-10-01 10:00:00',
        'payment_type' => 'Kredit', 'original_amount' => 100000, 'paid_amount' => 0, 'deduction_amount' => 0,
        'remaining_amount' => 100000, 'status' => FinancialBalance::STATUS_UNPAID,
    ]);
    $payable = FinancialBalance::create([
        'account_type' => 'utang', 'source_type' => FinancialBalance::SOURCE_PURCHASE, 'source_id' => 900002,
        'source_code' => 'TEST-CASH-PAYABLE', 'party_name' => 'Cash Supplier', 'transaction_date' => '2026-10-01 10:00:00',
        'payment_type' => 'Kredit', 'original_amount' => 60000, 'paid_amount' => 0, 'deduction_amount' => 0,
        'remaining_amount' => 60000, 'status' => FinancialBalance::STATUS_UNPAID,
    ]);
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    foreach ([[$receivable, 'piutang', 40000], [$payable, 'utang', 15000]] as [$balance, $type, $amount]) {
        $this->post(route('pelunasan.store'), [
            'jenis' => $type, 'financial_balance_id' => $balance->id, 'tanggal_pelunasan' => '2026-10-05 10:00:00',
            'total_bayar' => $amount, 'metode_pembayaran' => 'cash',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pelunasans', ['financial_balance_id' => $balance->id, 'metode_pembayaran' => 'cash', 'total_bayar' => $amount]);
    }
    expect($receivable->fresh()->remaining_amount)->toBe(60000)->and($payable->fresh()->remaining_amount)->toBe(45000);
    $closing = app(DailyClosingCalculator::class)->calculate('2026-10-05');
    expect($closing['receivable_payments'])->toBe(40000)->and($closing['payable_payments'])->toBe(15000)
        ->and($closing['fresh_money'])->toBe(25000)->and($closing['fresh_money_bank'])->toBe(0);
    $this->get(route('pelunasan.histori', ['metode' => 'cash']))->assertOk()
        ->assertSee('TEST-CASH-RECEIVABLE')->assertSee('TEST-CASH-PAYABLE');
});

it('shows cash and transfer payable payments together without deducting bank transfers from cash', function () {
    $payable = FinancialBalance::create([
        'account_type' => 'utang', 'source_type' => FinancialBalance::SOURCE_PURCHASE, 'source_id' => 900003,
        'source_code' => 'TEST-MIXED-PAYABLE', 'party_name' => 'Mixed Supplier', 'transaction_date' => '2026-10-01 10:00:00',
        'payment_type' => 'Kredit', 'original_amount' => 100000, 'paid_amount' => 0, 'deduction_amount' => 0,
        'remaining_amount' => 100000, 'status' => FinancialBalance::STATUS_UNPAID,
    ]);
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    foreach ([['cash', 15000], ['transfer', 25000]] as [$method, $amount]) {
        $this->post(route('pelunasan.store'), [
            'jenis' => 'utang', 'financial_balance_id' => $payable->id, 'tanggal_pelunasan' => '2026-10-05 10:00:00',
            'total_bayar' => $amount, 'metode_pembayaran' => $method,
        ])->assertSessionHasNoErrors();
    }
    $closing = app(DailyClosingCalculator::class)->calculate('2026-10-05');
    expect($closing['payable_payments'])->toBe(40000)
        ->and($closing['transaction_counts']['payable_payments'])->toBe(2)
        ->and($closing['calculation_details']['detail_rows']['payable_payments'])->toHaveCount(2)
        ->and($closing['calculation_details']['payable_cash_for_fresh_money'])->toBe(15000)
        ->and($closing['total_outflow'])->toBe(15000)
        ->and($closing['fresh_money'])->toBe(-15000)
        ->and($closing['fresh_money_bank'])->toBe(-25000)
        ->and($closing['calculation_details']['bank']['pelunasan_transfer_utang'])->toBe(25000);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-05 12:00:00'));
    $this->get(route('daily_closing.index', ['date' => '2026-10-05']))->assertOk()
        ->assertSee('Pembayaran Utang (Cash)')
        ->assertSee('Rp 40.000,-')
        ->assertSee('Rp 15.000,-')
        ->assertSee('TEST-MIXED-PAYABLE');
});
