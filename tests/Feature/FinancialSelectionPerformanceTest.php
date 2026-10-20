<?php

use App\Models\FinancialBalance;
use App\Models\Outlet;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;

it('keeps credit selectors bounded and opens bayar on a note beyond page one', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $wilayah = Wilayah::create(['nama_wilayah' => 'Selection region']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Selection status']);
    $outlet = Outlet::create(['nama_outlet' => 'Selection outlet', 'id_wilayah' => $wilayah->id,
        'id_status_outlet' => $status->id, 'no_telp' => '08001']);
    foreach (range(1, 30) as $id) {
        $balance = FinancialBalance::create(['account_type' => 'piutang', 'source_type' => 'penjualan_kantor',
            'source_id' => $id, 'source_code' => 'SELECT-'.$id, 'party_name' => $outlet->nama_outlet,
            'outlet_id' => $outlet->id, 'transaction_date' => '2026-10-09 09:00:00', 'payment_type' => 'Kredit',
            'original_amount' => 1000, 'remaining_amount' => 1000, 'status' => 'belum_lunas']);
    }
    $params = ['jenis' => 'piutang', 'party_id' => $outlet->id];
    $first = $this->actingAs($user)->get(route('pelunasan.index', $params))->assertOk();
    expect($first->viewData('balances')->count())->toBeLessThanOrEqual(20);
    $selected = $this->get(route('pelunasan.index', $params + ['financial_balance_id' => $balance->id]))->assertOk();
    expect($selected->viewData('selectedBalance')->id)->toBe($balance->id)
        ->and($selected->viewData('balances')->getCollection()->pluck('id')->contains($balance->id))->toBeTrue();
    expect($this->get(route('pelunasan.index', $params + ['nota_search' => 'SELECT-30']))->assertOk()
        ->viewData('balances')->count())->toBe(1);
});

it('bounds distributor return selection and excludes already allocated claims from lookups', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $supplier = \App\Models\Distributor::create(['nama_distributor' => 'Bounded supplier', 'no_telp' => '08001']);
    $return = \App\Models\ReturBarang::create(['kode_retur' => 'SUP-RETURN', 'source_type' => 'distributor',
        'nama_user' => 'Tester', 'tanggal_retur' => '2026-10-09']);
    $returnLine = $return->items()->create(['nama_barang' => 'Claim', 'qty_dijual' => 30, 'qty_sisa' => 30, 'qty_retur' => 30,
        'jenis' => 'dus', 'nama_satuan' => 'DUS', 'alasan' => 'Test']);
    $stock = $returnLine->stock()->create(['nama_barang' => 'Claim', 'kode_retur' => 'SUP-RETURN',
        'jenis' => 'dus', 'nama_satuan' => 'DUS', 'qty_diterima' => 30, 'qty_sisa' => 0]);
    foreach (range(1, 30) as $i) {
        $process = $return->processes()->create(['kode_proses' => sprintf('SUP-PROCESS-%03d', $i),
            'process_type' => 'distributor', 'distributor_id' => $supplier->id, 'nama_user' => 'Tester',
            'tanggal_proses' => '2026-10-09', 'status' => 'active']);
        $item = $process->items()->create(['retur_stock_id' => $stock->id, 'nama_barang' => 'Claim', 'qty' => 1, 'jenis' => 'dus',
            'nama_satuan' => 'DUS', 'harga_satuan' => 100, 'total_nilai' => 100]);
        $balance = FinancialBalance::create(['account_type' => 'utang', 'source_type' => 'barang_masuk', 'source_id' => $i,
            'source_code' => sprintf('SUP-NOTE-%03d', $i), 'distributor_id' => $supplier->id, 'party_name' => 'Bounded supplier',
            'payment_type' => 'Kredit', 'transaction_date' => '2026-10-09', 'original_amount' => 100, 'remaining_amount' => 100]);
    }
    $retrieved = 0;
    \App\Models\ReturBarangProcess::retrieved(function () use (&$retrieved) { $retrieved++; });
    $page = $this->actingAs($admin)->get(route('potong_nota.distributor', ['retur_barang_process_id' => $process->id]))->assertOk();
    expect($retrieved)->toBe(1)->and($page->viewData('balances'))->toHaveCount(20);
    $this->getJson('/potong-nota/options/distributor/returns?q=030')->assertOk()->assertJsonPath('results.0.id', (string) $process->id);
    $this->getJson('/potong-nota/options/distributor/balances?retur_id='.$process->id.'&q=030')->assertOk()
        ->assertJsonPath('results.0.id', (string) $balance->id);
    $potong = \App\Models\PotongNota::create(['kode_potong_nota' => 'SUP-ALLOCATED', 'account_type' => 'utang',
        'financial_balance_id' => $balance->id, 'retur_barang_process_id' => $process->id,
        'nama_user' => 'Tester', 'tanggal_potong_nota' => '2026-10-09', 'total_amount' => 100]);
    $potong->items()->create(['retur_barang_process_item_id' => $item->id, 'nama_barang' => 'Claim',
        'qty' => 1, 'jenis' => 'dus', 'nama_satuan' => 'DUS', 'unit_amount' => 100, 'total_amount' => 100]);
    $this->getJson('/potong-nota/options/distributor/returns?q=030')->assertOk()->assertJsonCount(0, 'results');
    $this->getJson('/potong-nota/options/distributor/balances?retur_id='.$process->id)->assertOk()->assertJsonCount(0, 'results');
});

it('loads only the selected customer return and discovers older returns and notes through bounded lookups', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $region = Wilayah::create(['nama_wilayah' => 'Return selection']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Return selection']);
    $outlet = Outlet::create(['nama_outlet' => 'Return selection', 'id_wilayah' => $region->id,
        'id_status_outlet' => $status->id, 'no_telp' => '08001']);
    foreach (range(1, 30) as $i) {
        $retur = \App\Models\ReturBarang::create(['kode_retur' => sprintf('RET-SELECT-%03d', $i), 'source_type' => 'kantor',
            'outlet_id' => $outlet->id, 'nama_user' => 'Tester', 'tanggal_retur' => '2026-10-09 09:00:00']);
        $retur->items()->create(['nama_barang' => 'Return item', 'qty_dijual' => 1, 'qty_retur' => 1, 'qty_sisa' => 1,
            'jenis' => 'dus', 'nama_satuan' => 'DUS', 'harga_satuan' => 100, 'nilai_retur' => 100, 'alasan' => 'Test']);
        FinancialBalance::create(['account_type' => 'piutang', 'source_type' => 'penjualan_kantor', 'source_id' => $i,
            'source_code' => sprintf('NOTE-SELECT-%03d', $i), 'party_name' => $outlet->nama_outlet, 'outlet_id' => $outlet->id,
            'transaction_date' => '2026-10-09 09:00:00', 'payment_type' => 'Kredit', 'original_amount' => 100, 'remaining_amount' => 100]);
    }
    $retrieved = 0;
    \App\Models\ReturBarang::retrieved(function () use (&$retrieved) { $retrieved++; });
    $response = $this->actingAs($user)->get(route('potong_nota.kantor', ['retur_barang_id' => $retur->id]))->assertOk();
    expect($retrieved)->toBeLessThanOrEqual(1)->and($response->viewData('balances')->count())->toBeLessThanOrEqual(20);
    $url = '/potong-nota/options/kantor/returns';
    $this->getJson($url.'?q=030')->assertOk()->assertJsonPath('results.0.id', (string) $retur->id);
    $this->getJson('/potong-nota/options/kantor/balances?retur_id='.$retur->id.'&q=030')->assertOk()
        ->assertJsonPath('results.0.text', 'NOTE-SELECT-030 | Sisa Rp 100')->assertJsonPath('results.0.remaining', 100);
});
