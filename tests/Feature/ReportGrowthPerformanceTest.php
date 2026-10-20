<?php

use App\Models\Distributor;
use App\Models\Outlet;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Support\Facades\DB;
use Tests\Support\QueryAudit;

it('keeps request queries and hydrated detail pages bounded at twenty thousand notes', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $supplier = Distributor::create(['nama_distributor' => 'Growth supplier', 'no_telp' => '08001']);
    $region = Wilayah::create(['nama_wilayah' => 'Growth region']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Growth status']);
    $outlet = Outlet::create(['nama_outlet' => 'Growth outlet', 'id_wilayah' => $region->id,
        'id_status_outlet' => $status->id, 'no_telp' => '08001']);
    $smallBudgets = [];
    $hydrated = 0;
    \App\Models\PenjualanKantor::retrieved(function () use (&$hydrated) { $hydrated++; });
    foreach ([30, 20000] as $size) {
        $start = $size === 30 ? 1 : 31;
        foreach (array_chunk(range($start, $size), 200) as $batch) {
            $purchase = $office = $ledger = $balances = [];
            foreach ($batch as $i) {
                $items = json_encode([['nama_barang' => 'Growth item', 'qty' => 1, 'jenis' => 'dus',
                    'harga_jual' => 100, 'harga_beli' => 100, 'harga_modal_snapshot' => 40]]);
                $purchase[] = ['kd_nota_p' => 'PB-GROW-'.$i, 'distributor_id' => $supplier->id,
                    'created_at' => '2026-10-09 12:00:00', 'items' => $items];
                $office[] = ['kd_nota_beli' => 'PK-GROW-'.$i, 'outlet_id' => $outlet->id,
                    'tanggal_penjualan' => '2026-10-09 12:00:00', 'items' => $items, 'grand_total' => 100];
                $ledger[] = ['kd_nota_beli' => 'PK-GROW-'.$i, 'nama_user' => 'Tester'];
                $balances[] = ['account_type' => 'piutang', 'source_type' => 'penjualan_kantor', 'source_id' => $i,
                    'source_code' => 'PK-GROW-'.$i, 'party_name' => 'Growth outlet', 'payment_type' => 'Kredit',
                    'transaction_date' => '2026-10-09 12:00:00', 'original_amount' => 100, 'remaining_amount' => 100];
            }
            DB::table('pembelian_barangs')->insert($purchase);
            DB::table('penjualan_kantors')->insert($office);
            DB::table('tbl_penjualankantor')->insert($ledger);
            DB::table('financial_balances')->insert($balances);
        }
        foreach (['stock' => 'barang.stock_history', 'profit' => 'laporan_profit.index', 'status' => 'pelunasan.piutang'] as $key => $route) {
            $hydrated = 0;
            $audit = new QueryAudit();
            $response = $this->actingAs($user)->get(route($route))->assertOk();
            $audit->stop();
            expect($audit->writes())->toBeEmpty();
            if ($size === 30) { $smallBudgets[$key] = $audit->selects(); }
            else { expect($audit->selects())->toBeLessThanOrEqual($smallBudgets[$key]); }
            if ($key === 'stock') {
                expect($response->viewData('rows')->total())->toBe($size * 2)
                    ->and($response->viewData('rows')->count())->toBe(10)->and($hydrated)->toBe(0);
            } elseif ($key === 'profit') {
                expect($response->viewData('totalProfit'))->toBe($size * 60)
                    ->and($response->viewData('reports')->count())->toBe(10)->and($hydrated)->toBe(10);
            } else {
                expect($response->viewData('totalRemaining'))->toBe($size * 100)
                    ->and($response->viewData('records')->count())->toBe(10);
            }
        }
    }
});
