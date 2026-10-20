<?php

use App\FinancialBalanceService;
use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\PembelianBarang;
use App\Models\TblBelibarang;
use App\Models\User;
use App\Services\FinancialBalanceReconciler;
use Illuminate\Support\Facades\DB;

function performancePurchase(): array
{
    $supplier = Distributor::create(['nama_distributor' => 'Performance supplier', 'no_telp' => '08001']);
    $purchase = PembelianBarang::create([
        'kd_nota_p' => 'PB-PERFORMANCE', 'distributor_id' => $supplier->id,
        'items' => [], 'grand_total' => 1000,
    ]);
    // Header and payment IDs deliberately differ: the payment record owns source_id.
    $ledger = new TblBelibarang([
        'kd_nota_p' => $purchase->kd_nota_p, 'nama_user' => 'Test',
        'distributor_id' => $supplier->id,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id,
        'total_bayar' => 1000, 'tgl_cairkredit' => '2026-11-09',
    ]);
    $ledger->id = 20;
    $ledger->save();

    return [$purchase, $ledger];
}

it('renders financial pages without repairing or scanning source history', function (string $routeName) {
    [$purchase] = performancePurchase();
    $user = User::factory()->create(['is_admin' => true]);
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = strtolower($event->sql); });

    $this->actingAs($user)->get(route($routeName))->assertOk();

    expect(FinancialBalance::count())->toBe(0);
    foreach ($queries as $sql) {
        expect($sql)->not->toMatch('/^\s*(insert|update|delete)\b/');
        expect($sql)->not->toMatch('/\bfrom\s+["`]?((penjualan_sales)|(penjualan_kantors)|(tbl_belibarang))["`]?\b/');
    }
})->with([
    'pelunasan.index', 'pelunasan.piutang', 'pelunasan.utang',
    'pelunasan.status_hold_piutang', 'pelunasan.status_hold_utang',
    'potong_nota.kantor', 'potong_nota.barang_keluar', 'potong_nota.distributor',
]);

it('resolves a purchase balance through the payment ID for lazy and eager loading', function () {
    [$purchase, $ledger] = performancePurchase();
    $balance = app(FinancialBalanceService::class)->syncPurchase($ledger);

    expect($purchase->fresh()->financialBalance?->id)->toBe($balance->id);
    expect(PembelianBarang::with('financialBalance')->find($purchase->id)->financialBalance?->id)->toBe($balance->id);
});

it('reports missing balances without modifying any financial data', function () {
    performancePurchase();
    $queries = [];
    DB::listen(function ($event) use (&$queries) { $queries[] = strtolower($event->sql); });

    $report = app(FinancialBalanceReconciler::class)->inspect();

    expect($report['missing'])->toBe(1)->and(FinancialBalance::count())->toBe(0);
    expect(collect($queries)->filter(fn ($sql) => preg_match('/^\s*(insert|update|delete)\b/', $sql)))->toBeEmpty();
});

it('does not reset an applied balance during reconciliation', function () {
    [, $ledger] = performancePurchase();
    $balance = app(FinancialBalanceService::class)->syncPurchase($ledger);
    $balance->update(['paid_amount' => 300, 'remaining_amount' => 700, 'status' => 'sebagian']);
    $ledger->update(['total_bayar' => 2000]);

    $report = app(FinancialBalanceReconciler::class)->repair();

    expect($report['protected'])->toBe(1);
    expect($balance->fresh()->original_amount)->toBe(1000)
        ->and($balance->fresh()->paid_amount)->toBe(300)
        ->and($balance->fresh()->remaining_amount)->toBe(700);
});

it('inspects source dates party metadata and balance arithmetic without repairing history', function () {
    [, $ledger] = performancePurchase();
    $balance = app(FinancialBalanceService::class)->syncPurchase($ledger);
    expect(app(FinancialBalanceReconciler::class)->inspect()['inconsistent'])->toBe(0);
    $balance->update(['party_name' => 'Stale name', 'transaction_date' => '2020-01-01',
        'due_date' => '2020-02-01', 'remaining_amount' => 999]);
    $audit = new \Tests\Support\QueryAudit();
    $report = app(FinancialBalanceReconciler::class)->inspect();
    $audit->stop();
    expect($report['inconsistent'])->toBe(1)->and($audit->writes())->toBeEmpty()
        ->and($balance->fresh()->remaining_amount)->toBe(999);
    $report = app(FinancialBalanceReconciler::class)->repair();
    expect($report['after']['inconsistent'])->toBe(0)->and($balance->fresh()->remaining_amount)->toBe(1000);
});
