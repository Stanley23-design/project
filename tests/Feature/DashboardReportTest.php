<?php

use App\Models\DailyClosing;
use App\Models\Outlet;
use App\Models\PenjualanKantor;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Support\Facades\DB;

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
