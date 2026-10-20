<?php

use App\Models\FinancialBalance;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('calculates both filtered status totals in one aggregate query', function () {
    $user = User::factory()->create(['is_admin' => true]);
    foreach (range(1, 30) as $id) {
        FinancialBalance::create(['account_type' => 'piutang', 'source_type' => 'penjualan_kantor',
            'source_id' => $id, 'source_code' => 'STATUS-'.$id, 'party_name' => 'Status party',
            'transaction_date' => '2026-10-09 09:00:00', 'payment_type' => ' Kredit ',
            'original_amount' => 1000, 'paid_amount' => 200, 'deduction_amount' => 100,
            'remaining_amount' => 700, 'status' => 'sebagian']);
    }
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
    $response = $this->actingAs($user)->get(route('pelunasan.piutang'))->assertOk();
    $aggregates = collect($queries)->filter(fn ($sql) => str_contains(strtolower($sql), 'sum(') && str_contains($sql, 'financial_balances'));
    expect($aggregates)->toHaveCount(1)->and($response->viewData('totalOriginal'))->toBe(30000)
        ->and($response->viewData('totalRemaining'))->toBe(21000)
        ->and($response->viewData('records')->count())->toBe(10);
    expect($this->get(route('pelunasan.piutang', ['search' => 'STATUS-30']))->assertOk()->viewData('totalRemaining'))->toBe(700);
});
