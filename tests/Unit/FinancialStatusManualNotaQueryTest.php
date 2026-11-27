<?php

use App\Models\FinancialBalance;
use App\Queries\FinancialStatusQuery;

uses(Tests\TestCase::class);

it('combines the selected wilayah with multiple exact manually added notes', function () {
    $query = app(FinancialStatusQuery::class)->normal(FinancialBalance::TYPE_RECEIVABLE, [
        'wilayah_ids' => [17],
        'manual_nota' => ['PKN-MANUAL-001', 'PKN-MANUAL-002'],
        'search' => 'PKN-MANUAL-001',
        'from_date' => '2026-08-01',
        'to_date' => '2026-08-31',
        'status' => [FinancialBalance::STATUS_UNPAID],
    ]);

    $sql = strtolower($query->toSql());
    expect($sql)->toContain('source_code')
        ->and($sql)->toContain('or "source_code" in (?, ?)')
        ->and($query->getBindings())->toContain('PKN-MANUAL-001')
        ->and($query->getBindings())->toContain('PKN-MANUAL-002')
        ->and($query->getBindings())->toContain('%PKN-MANUAL-001%')
        ->and($sql)->toContain('"status" in (?)')
        ->and($sql)->toContain('transaction_date');
});
