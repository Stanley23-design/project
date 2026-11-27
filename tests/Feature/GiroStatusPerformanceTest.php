<?php

use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\User;
use App\Queries\GiroStatusQuery;
use Carbon\CarbonImmutable;

function giroPerformanceBalance(int $id, string $payment = 'Kredit'): FinancialBalance
{
    return FinancialBalance::create(['account_type' => 'piutang', 'source_type' => 'penjualan_kantor',
        'source_id' => $id, 'source_code' => 'PK-GIRO-'.$id, 'party_name' => 'Giro party',
        'transaction_date' => '2026-10-09 09:00:00', 'due_date' => null, 'payment_type' => $payment,
        'original_amount' => 1000, 'paid_amount' => 200, 'deduction_amount' => 100,
        'remaining_amount' => 700, 'status' => 'sebagian']);
}

it('paginates giro instruments without retrieving all holds and keeps full totals', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $balance = giroPerformanceBalance(1);
    for ($i = 1; $i <= 30; $i++) {
        GiroHold::create(['financial_balance_id' => $balance->id, 'origin_type' => 'settlement',
            'origin_id' => $i, 'account_type' => 'piutang', 'no_giro' => 'GIRO-'.$i, 'amount' => 100,
            'issued_at' => '2026-10-09 10:00:00', 'clearing_date' => '2026-10-10']);
    }
    $retrieved = 0;
    GiroHold::retrieved(function () use (&$retrieved) { $retrieved++; });
    $first = $this->actingAs($user)->get(route('pelunasan.status_hold_piutang'))->assertOk();
    expect($retrieved)->toBeLessThanOrEqual(10)->and($first->viewData('records')->total())->toBe(30)
        ->and($first->viewData('records')->count())->toBe(10)
        ->and($first->viewData('totalOriginal'))->toBe(3000)
        ->and($first->viewData('totalRemaining'))->toBe(3000);
    $second = $this->get(route('pelunasan.status_hold_piutang', ['page' => 2]))->assertOk();
    expect($first->viewData('records')->getCollection()->pluck('giro_hold_id')
        ->intersect($second->viewData('records')->getCollection()->pluck('giro_hold_id')))->toBeEmpty();
    expect($this->get(route('pelunasan.status_hold_piutang', ['search' => 'GIRO-30']))
        ->assertOk()->viewData('records')->total())->toBe(1);
});

it('retains region date account and literal search filters on each giro instrument', function () {
    $region = \App\Models\Wilayah::create(['nama_wilayah' => 'Giro filtered']);
    $status = \App\Models\StatusOutlet::create(['nama_status_outlet' => 'Giro filtered']);
    $outlet = \App\Models\Outlet::create(['nama_outlet' => 'Giro filtered', 'id_wilayah' => $region->id,
        'id_status_outlet' => $status->id, 'no_telp' => '08001']);
    $balance = giroPerformanceBalance(1);
    $balance->update(['outlet_id' => $outlet->id]);
    foreach ([['2026-10-08', 'A%_1'], ['2026-10-09', 'Other']] as $i => [$date, $number]) {
        GiroHold::create(['financial_balance_id' => $balance->id, 'origin_type' => 'settlement', 'origin_id' => $i + 1,
            'account_type' => 'piutang', 'no_giro' => $number, 'amount' => 100, 'issued_at' => $date.' 12:00:00',
            'clearing_date' => null]);
    }
    $supplier = giroPerformanceBalance(2, 'Giro');
    $supplier->update(['account_type' => 'utang']);
    $q = app(GiroStatusQuery::class);
    $filters = ['wilayah_ids' => [$region->id], 'from_date' => '2026-10-08', 'to_date' => '2026-10-08', 'status' => ['hold']];
    expect($q->query('piutang', $filters, now())->count())->toBe(1)
        ->and($q->query('piutang', ['search' => '%_'], now())->count())->toBe(1)
        ->and($q->query('piutang', ['wilayah_ids' => [99999]], now())->count())->toBe(0)
        ->and($q->query('utang', [], now())->get()->pluck('balance_id')->all())->toBe([$supplier->id]);
    $admin = User::factory()->create(['is_admin' => true]);
    $rows = $this->actingAs($admin)->get(route('pelunasan.status_hold_piutang'))->assertOk()->viewData('records');
    expect($rows->pluck('id')->unique()->all())->toBe([$balance->id]);
});

it('unions legacy Giro without duplicating ledger origins and keeps scheduled instruments on hold', function () {
    $legacy = giroPerformanceBalance(1, ' Giro ');
    $ledger = giroPerformanceBalance(2, 'Giro');
    GiroHold::create(['financial_balance_id' => $ledger->id, 'origin_type' => 'original',
        'origin_id' => $ledger->id, 'account_type' => 'piutang', 'amount' => 500,
        'issued_at' => '2026-10-09 10:00:00', 'clearing_date' => '2026-10-10']);
    $query = app(GiroStatusQuery::class);
    $rows = $query->query('piutang', [], CarbonImmutable::parse('2026-10-09 16:01:00', 'UTC'))->get()->keyBy('balance_id');
    expect($rows)->toHaveCount(2)->and($rows[$legacy->id]->original_amount)->toBe(700)
        ->and($rows[$legacy->id]->remaining_amount)->toBe(700)
        ->and($rows[$legacy->id]->paid_amount)->toBe(0)
        ->and($rows[$legacy->id]->giro_status)->toBe('hold')
        ->and($rows[$ledger->id]->original_amount)->toBe(500)
        ->and($rows[$ledger->id]->giro_status)->toBe('hold');
    expect($query->query('piutang', ['status' => ['hold']], CarbonImmutable::parse('2026-10-10', 'Asia/Makassar'))->count())->toBe(2);
    expect($query->query('utang', [], now())->count())->toBe(0);
});
