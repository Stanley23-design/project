<?php

use App\Models\FinancialBalance;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('derives Hold and Cair for Giro from the clearing date', function () {
    $giro = new FinancialBalance([
        'payment_type' => 'Giro',
        'due_date' => '2026-09-18',
    ]);

    expect($giro->giroStatus(CarbonImmutable::parse('2026-09-17', 'Asia/Makassar')))
        ->toBe(FinancialBalance::GIRO_STATUS_HOLD)
        ->and($giro->giroStatus(CarbonImmutable::parse('2026-09-18', 'Asia/Makassar')))
        ->toBe(FinancialBalance::GIRO_STATUS_CAIR)
        ->and($giro->giroStatus(CarbonImmutable::parse('2026-09-20', 'Asia/Makassar')))
        ->toBe(FinancialBalance::GIRO_STATUS_CAIR);
});

it('does not assign a Giro status to non-Giro balances', function () {
    $credit = new FinancialBalance([
        'payment_type' => 'Kredit',
        'due_date' => '2026-09-18',
    ]);

    expect($credit->giroStatus(CarbonImmutable::parse('2026-09-18', 'Asia/Makassar')))->toBeNull();
});
