<?php

use App\Models\DailyClosing;
use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\Outlet;
use App\Models\PenjualanKantor;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Support\Facades\DB;

it('plots cumulative saved cash and bank balances and carries the balance across days without closing', function () {
    $user = User::factory()->create(['is_admin' => true]);
    foreach ([['2026-09-30', 100000000, 50000000], ['2026-10-03', 200000000, -30000000], ['2026-10-05', -100000000, 40000000]] as [$date, $cash, $bank]) {
        DailyClosing::create(['closing_date' => $date, 'period_start' => $date.' 00:00:00',
            'period_end' => $date.' 23:59:59', 'fresh_money' => $cash, 'fresh_money_bank' => $bank,
            'closed_by_name' => 'Tester', 'closed_at' => $date.' 23:59:59']);
    }
    $response = $this->actingAs($user)->get(route('dashboard', ['date' => '2026-10-09', 'period' => 'month']))->assertOk();
    $points = collect($response->viewData('chartPoints'))->keyBy('date');
    expect($points['2026-10-02']['cumulative'])->toBe(150000000)
        ->and($points['2026-10-03']['cumulative'])->toBe(320000000)
        ->and($points['2026-10-04']['cumulative'])->toBe(320000000)
        ->and($points['2026-10-04']['has_closing'])->toBeFalse()
        ->and($points['2026-10-05']['cumulative'])->toBe(260000000);
    preg_match_all('/<circle\s+[^>]*cy="([^"]+)"[^>]*data-tooltip-total="Rp 320\.000\.000,-"/s', $response->getContent(), $matches);
    expect($matches[1])->toHaveCount(2)->and($matches[1][0])->toBe($matches[1][1]);
    preg_match('/<circle\s+[^>]*cy="([^"]+)"[^>]*data-tooltip-total="Rp 260\.000\.000,-"/s', $response->getContent(), $lowerPoint);
    expect($lowerPoint[1])->not->toBe($matches[1][0]);
    $this->get(route('daily_closing.index', ['date' => '2026-10-03']))
        ->assertOk()->assertViewHas('grandFreshMoney', 320000000);
});

it('summarizes popularity in SQL and loads only chart window closing columns', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $wilayah = Wilayah::create(['nama_wilayah' => 'Dashboard region']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Dashboard status']);
    $outlet = Outlet::create(['nama_outlet' => 'Dashboard outlet', 'id_wilayah' => $wilayah->id,
        'id_status_outlet' => $status->id, 'no_telp' => '08001']);
    foreach (range(1, 30) as $id) {
        DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'DASH-'.$id, 'outlet_id' => $outlet->id,
            'tanggal_penjualan' => '2026-10-09 12:00:00', 'items' => json_encode([
                ['nama_barang' => 'Product 2', 'qty' => 2], ['nama_barang' => 'Product 10', 'qty' => 2],
                ['nama_barang' => 'No quantity', 'qty' => 0]])]);
    }
    DailyClosing::create(['closing_date' => '2026-09-01', 'period_start' => '2026-09-01', 'period_end' => '2026-09-01',
        'fresh_money' => 100, 'closed_by_name' => 'Tester', 'closed_at' => now()]);
    DailyClosing::create(['closing_date' => '2026-10-09', 'period_start' => '2026-10-09', 'period_end' => '2026-10-09',
        'fresh_money' => 20, 'total_inflow' => 30, 'total_outflow' => 10, 'closed_by_name' => 'Tester', 'closed_at' => now()]);
    $retrieved = 0;
    PenjualanKantor::retrieved(function () use (&$retrieved) { $retrieved++; });
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
    $response = $this->actingAs($user)->get(route('dashboard', ['date' => '2026-10-09', 'period' => 'month']))->assertOk();
    expect($retrieved)->toBe(0)->and($response->viewData('previousBalance'))->toBe(100)
        ->and($response->viewData('currentBalance'))->toBe(120);
    $popular = $response->viewData('popularItems');
    expect(array_column($popular, 'name'))->toBe(['Product 2', 'Product 10'])
        ->and(array_column($popular, 'qty'))->toBe([60, 60]);
    expect(collect($queries)->filter(fn ($sql) => preg_match('/select \* from ["`]daily_closings["`]/i', $sql)))->toBeEmpty();
});

it('opens the clicked payable or receivable note from the dashboard in Pelunasan', function (string $accountType) {
    $user = User::factory()->create(['is_admin' => true]);
    if ($accountType === FinancialBalance::TYPE_PAYABLE) {
        $partyId = Distributor::create(['nama_distributor' => 'Dashboard supplier', 'no_telp' => '08001'])->id;
    } else {
        $region = Wilayah::create(['nama_wilayah' => 'Dashboard customer region']);
        $status = StatusOutlet::create(['nama_status_outlet' => 'Dashboard customer status']);
        $partyId = Outlet::create(['nama_outlet' => 'Dashboard customer', 'no_telp' => '08002',
            'id_wilayah' => $region->id, 'id_status_outlet' => $status->id])->id;
    }

    $balance = FinancialBalance::create([
        'account_type' => $accountType,
        'source_type' => $accountType === FinancialBalance::TYPE_PAYABLE
            ? FinancialBalance::SOURCE_PURCHASE
            : FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => 1,
        'source_code' => $accountType === FinancialBalance::TYPE_PAYABLE ? 'PB-DASH-PAY' : 'PK-DASH-REC',
        'party_name' => 'Dashboard party',
        'payment_type' => 'Kredit',
        'transaction_date' => '2026-10-21 09:00:00',
        'due_date' => '2026-10-21',
        'original_amount' => 1000,
        'remaining_amount' => 1000,
        'status' => FinancialBalance::STATUS_UNPAID,
        $accountType === FinancialBalance::TYPE_PAYABLE ? 'distributor_id' : 'outlet_id' => $partyId,
    ]);

    $dashboard = $this->actingAs($user)->get(route('dashboard'))->assertOk();
    $targetUrl = route('pelunasan.index', [
        'jenis' => $accountType,
        'party_id' => $partyId,
        'financial_balance_id' => $balance->id,
    ]);
    $dashboard->assertSee($targetUrl);

    $pelunasan = $this->get($targetUrl)->assertOk();
    expect($pelunasan->viewData('partyId'))->toBe($partyId)
        ->and($pelunasan->viewData('selectedBalance')?->id)->toBe($balance->id)
        ->and($pelunasan->viewData('balances')->contains('id', $balance->id))->toBeTrue();
})->with([
    FinancialBalance::TYPE_PAYABLE,
    FinancialBalance::TYPE_RECEIVABLE,
]);
