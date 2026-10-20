<?php

use App\Models\Outlet;
use App\Models\StatusOutlet;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Support\Facades\DB;

function reportDropdownOutlets(): array
{
    $region = Wilayah::create(['nama_wilayah' => 'Dropdown region']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Grosir']);
    $ids = [];
    for ($i = 1; $i <= 65; $i++) {
        $ids[] = Outlet::create(['nama_outlet' => sprintf('Dropdown %03d', $i),
            'id_wilayah' => $region->id, 'id_status_outlet' => $status->id, 'no_telp' => '08001'])->id;
    }
    return $ids;
}

it('serves bounded searchable recap options including a selected outlet beyond the first page', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $ids = reportDropdownOutlets();
    $url = '/penjualan-sales/rekap-options/outlets';
    $first = $this->actingAs($user)->getJson($url)->assertOk();
    expect($first->json('results'))->toHaveCount(20)->and($first->json('pagination.more'))->toBeTrue();
    $second = $this->getJson($url.'?page=2')->assertOk();
    expect(array_intersect(array_column($first->json('results'), 'id'), array_column($second->json('results'), 'id')))->toBeEmpty();
    $this->getJson($url.'?q=065')->assertOk()->assertJsonPath('results.0.id', (string) $ids[64]);
    $this->getJson($url.'?selected_id='.$ids[64])->assertOk()->assertJsonPath('results.0.text', 'Dropdown 065');
    expect($this->getJson($url.'?limit=50')->assertOk()->json('results'))->toHaveCount(50);
    $this->getJson($url.'?limit=51')->assertUnprocessable();
});

it('protects recap option lookups with the existing page permission', function () {
    User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create(['is_admin' => false, 'page_access' => ['dashboard']]);
    $this->actingAs($user)->getJson('/penjualan-sales/rekap-options/outlets')->assertForbidden();
});

it('bounds pelunasan party loading while retaining selected names and access checks', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $ids = reportDropdownOutlets();
    $page = $this->actingAs($admin)->get(route('pelunasan.index', ['jenis' => 'piutang', 'party_id' => $ids[64]]))->assertOk();
    expect($page->viewData('parties'))->toHaveCount(1);
    $this->getJson('/pelunasan/party-options?jenis=piutang&q=065')->assertOk()->assertJsonPath('results.0.id', (string) $ids[64]);
    expect($this->getJson('/pelunasan/party-options?jenis=piutang')->assertOk()->json('results'))->toHaveCount(20);
    $user = User::factory()->create(['is_admin' => false, 'page_access' => ['dashboard']]);
    $this->actingAs($user)->getJson('/pelunasan/party-options?jenis=piutang')->assertForbidden();
});

it('loads office outlets on demand with complete status and wilayah metadata', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $ids = reportDropdownOutlets();
    expect($this->actingAs($admin)->get(route('penjualan_kantor.create'))->assertOk()->viewData('outlets'))->toBeEmpty();
    $this->getJson('/penjualan-kantor/outlet-options?selected_id='.$ids[64])->assertOk()
        ->assertJsonPath('results.0.text', 'Dropdown 065')
        ->assertJsonPath('results.0.status', 'Grosir')
        ->assertJsonPath('results.0.wilayah', 'Dropdown region');
    $this->withSession(['_old_input' => ['outlet_id' => $ids[64]]])->get(route('penjualan_kantor.create'))
        ->assertOk()->assertSee('Dropdown 065');
    $restricted = User::factory()->create(['is_admin' => false, 'page_access' => ['dashboard']]);
    $this->actingAs($restricted)->getJson('/penjualan-kantor/outlet-options')->assertForbidden();
});

it('bounds purchase and return party controls while preserving old selected values', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    reportDropdownOutlets();
    foreach (range(1, 60) as $i) {
        $supplier = \App\Models\Distributor::create(['nama_distributor' => sprintf('Supplier %03d', $i), 'no_telp' => '08002']);
    }
    $purchase = $this->actingAs($admin)->get(route('pembelian_barang.index'))->assertOk();
    expect($purchase->viewData('distributors'))->toBeEmpty();
    $this->getJson('/pembelian-barang/distributor-options?q=060')->assertOk()->assertJsonPath('results.0.id', (string) $supplier->id);
    foreach (['retur_barang.kantor.create', 'retur_barang.barang_keluar.create'] as $route) {
        expect($this->get(route($route))->assertOk()->viewData('outlets'))->toBeEmpty();
    }
    expect($this->get(route('retur_barang.distributor.create'))->assertOk()->viewData('distributors'))->toBeEmpty();
    expect($this->getJson('/retur-barang/party-options?source=kantor')->assertOk()->json('results'))->toHaveCount(20);
    $this->getJson('/retur-barang/party-options?source=distributor&q=060')->assertOk()->assertJsonPath('results.0.id', (string) $supplier->id);
    $restricted = User::factory()->create(['is_admin' => false, 'page_access' => ['retur_kantor']]);
    $this->actingAs($restricted)->getJson('/retur-barang/party-options?source=distributor')->assertForbidden();
    $this->getJson('/pembelian-barang/distributor-options')->assertForbidden();
});

it('pages available sales routes and restricts outlet metadata to the selected route wilayah', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $ids = reportDropdownOutlets();
    $region = Outlet::findOrFail($ids[0])->id_wilayah;
    foreach ([0, 0, 1] as $i => $closing) {
        $route = \App\Models\TblBarangkeluar::create(['NO_NOTA_K' => $i + 1, 'KD_NOTA_K' => 'BK-AVAILABLE-'.$i,
            'ID_WILAYAH' => $region, 'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '12:00:00', 'CLOSING' => $closing]);
        if ($i !== 1) {
            $route->items()->create(['KD_NOTA_K' => $route->KD_NOTA_K, 'QTY' => 2, 'SISA_QTY' => 2,
                'JENIS' => 'dus', 'NAMA_SATUAN' => 'DUS']);
        }
        if ($i === 0) { $available = $route; }
    }
    $page = $this->actingAs($admin)->get(route('penjualan_sales.create'))->assertOk();
    expect($page->viewData('routes'))->toBeEmpty()->and($page->viewData('outlets'))->toBeEmpty();
    $this->getJson('/penjualan-sales/input-options/routes')->assertOk()->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.id', (string) $available->id);
    $otherRegion = Wilayah::create(['nama_wilayah' => 'Other region']);
    Outlet::whereKey($ids[64])->update(['id_wilayah' => $otherRegion->id]);
    $url = '/penjualan-sales/input-options/outlets?route_id='.$available->id;
    $this->getJson($url.'&selected_id='.$ids[0])->assertOk()->assertJsonPath('results.0.status', 'Grosir')
        ->assertJsonPath('results.0.wilayah', 'Dropdown region');
    $this->getJson($url.'&selected_id='.$ids[64])->assertOk()->assertJsonCount(0, 'results');
    $this->getJson('/penjualan-sales/input-options/outlets')->assertOk()->assertJsonCount(0, 'results');
});

it('loads only selected filter options and distinguishes same-name outlets by exact id', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $ids = reportDropdownOutlets();
    Outlet::whereKey($ids[0])->update(['nama_outlet' => 'Duplicate']);
    Outlet::whereKey($ids[1])->update(['nama_outlet' => 'Duplicate']);
    $route = \App\Models\TblBarangkeluar::create(['NO_NOTA_K' => 1, 'KD_NOTA_K' => 'BK-DROPDOWN',
        'TGL_TRANSAKSI' => '2026-10-09', 'WKT_TRANSAKSI' => '12:00:00']);
    foreach ([0, 1] as $i) {
        DB::table('penjualan_sales')->insert(['kd_nota_p' => 'DUP-'.$i, 'outlet_id' => $ids[$i],
            'barang_keluar_id' => $route->id, 'kd_nota_k' => $route->KD_NOTA_K,
            'nama_user' => 'Test', 'tanggal_penjualan' => '2026-10-09 12:00:00']);
    }
    $response = $this->actingAs($user)->get(route('penjualan_sales.rekap', ['outlet_id' => $ids[0]]))->assertOk();
    expect($response->viewData('outlets'))->toHaveCount(1)
        ->and($response->viewData('penjualan')->total())->toBe(1);
    $legacy = $this->get(route('penjualan_sales.rekap', ['outlet' => 'Duplicate']))->assertOk();
    expect($legacy->viewData('penjualan')->total())->toBe(2);
    expect($this->get(route('penjualan_sales.rekap'))->assertOk()->viewData('outlets'))->toBeEmpty();
});

it('bounds office and purchase recap options with exact ids while retaining legacy search urls', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $ids = reportDropdownOutlets();
    foreach ([0, 1] as $i) {
        Outlet::whereKey($ids[$i])->update(['nama_outlet' => 'Same outlet']);
        DB::table('penjualan_kantors')->insert(['kd_nota_beli' => 'PK-EXACT-'.$i, 'outlet_id' => $ids[$i],
            'tanggal_penjualan' => $i === 0 ? '2026-10-08 12:00:00' : '2026-10-10 12:00:00', 'items' => '[]', 'grand_total' => 100]);
        $supplier = \App\Models\Distributor::create(['nama_distributor' => 'Same supplier', 'no_telp' => '08002']);
        $supplierIds[] = $supplier->id;
        DB::table('pembelian_barangs')->insert(['kd_nota_p' => 'PB-EXACT-'.$i, 'distributor_id' => $supplier->id, 'items' => '[]']);
    }
    $office = $this->actingAs($admin)->get(route('penjualan_kantor.rekap', ['outlet_id' => $ids[0]]))->assertOk();
    expect($office->viewData('outlets'))->toHaveCount(1)->and($office->viewData('penjualan')->total())->toBe(1);
    expect($this->get(route('penjualan_kantor.rekap', ['outlet' => 'Same outlet']))->assertOk()->viewData('penjualan')->total())->toBe(2);
    expect($this->get(route('penjualan_kantor.rekap', ['to_date' => '2026-10-09']))->assertOk()->viewData('penjualan')->total())->toBe(1);
    $purchase = $this->get(route('pembelian_barang.rekap', ['distributor_id' => $supplierIds[0]]))->assertOk();
    expect($purchase->viewData('distributors'))->toHaveCount(1)->and($purchase->viewData('pembelian')->total())->toBe(1);
    expect($this->get(route('pembelian_barang.rekap', ['distributor' => 'Same supplier']))->assertOk()->viewData('pembelian')->total())->toBe(2);
});
