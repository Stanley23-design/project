<?php

use App\Models\Barang;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\Karyawan;
use App\Models\Outlet;
use App\Models\Pelunasan;
use App\Models\PenjualanSales;
use App\Models\ReturBarang;
use App\Models\ReturBarangProcess;
use App\Models\ReturStock;
use App\Models\SalesIncentiveEarning;
use App\Models\SalesIncentiveSetting;
use App\Models\Satuan;
use App\Models\StatusKaryawan;
use App\Models\StatusOutlet;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('prints compact sales invoice columns and effective percentage discounts', function () {
    $context = penjualanSalesContext();
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), validPenjualanSalesPayload($context))->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    $this->get(route('penjualan_sales.print_single', $sale))->assertOk()
        ->assertSee('Diskon Rp')->assertSee('Diskon %')->assertSee('14.5%')
        ->assertDontSee('Informasi Pembayaran')->assertSee('Sales / Admin')
        ->assertSee('alt="Logo PMD"', false)->assertSee('PUTRA MANDIRI');
});

function penjualanSalesContext(int $routeQuantity = 10): array
{
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar']);
    $driverStatus = StatusKaryawan::create(['nama_status_karyawan' => 'driver']);
    $salesStatus = StatusKaryawan::create(['nama_status_karyawan' => 'sales']);
    $helperStatus = StatusKaryawan::create(['nama_status_karyawan' => 'helper']);

    $driver = Karyawan::create(['nama_karyawan' => 'Driver Sales Test', 'id_status_karyawan' => $driverStatus->id, 'no_telp' => '08111']);
    $sales = Karyawan::create(['nama_karyawan' => 'Sales Route Test', 'id_status_karyawan' => $salesStatus->id, 'no_telp' => '08222']);
    $helper = Karyawan::create(['nama_karyawan' => 'Helper Sales Test', 'id_status_karyawan' => $helperStatus->id, 'no_telp' => '08333']);
    $outletStatus = StatusOutlet::create(['nama_status_outlet' => 'Grosir']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Sales Test',
        'id_status_outlet' => $outletStatus->id,
        'id_wilayah' => $wilayah->id,
        'no_telp' => '0812345678',
    ]);
    $satuan = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $barang = Barang::create([
        'nama_barang' => 'Barang Penjualan Sales',
        'id_satuan' => $satuan->id,
        'qtystok' => 20,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 600,
        'harga_jual_dus' => 1000,
        'harga_jual_pack' => 250,
        'harga_jual_pcs' => 100,
        'grand_total' => 12000,
    ]);
    $route = TblBarangkeluar::create([
        'NO_NOTA_K' => 1,
        'KD_NOTA_K' => 'BK-PMD/0726-9001',
        'ID_WILAYAH' => $wilayah->id,
        'ID_ADMIN' => $user->id,
        'ID_SUPIR' => $driver->id,
        'ID_SALES' => $sales->id,
        'ID_HELPER' => $helper->id,
        'TGL_TRANSAKSI' => '2026-07-19',
        'WKT_TRANSAKSI' => '08:00:00',
        'NO_PLAT' => 'DD 1000 XX',
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'INFO_BARANGKELUAR' => [],
        'BIAYA_OPERASIONAL' => [],
        'SISA_STOK' => [],
    ]);
    $line = TblBarangkeluarItem::create([
        'BARANG_KELUAR_ID' => $route->id,
        'KD_NOTA_K' => $route->KD_NOTA_K,
        'ID_BARANG' => $barang->id,
        'QTY' => $routeQuantity,
        'SISA_QTY' => $routeQuantity,
        'JENIS' => 'dus',
        'NAMA_SATUAN' => 'DUS',
        'INFO_BARANG' => ['nama_barang' => $barang->nama_barang],
    ]);

    return compact('user', 'wilayah', 'driver', 'sales', 'helper', 'outlet', 'barang', 'route', 'line');
}

function validPenjualanSalesPayload(array $context): array
{
    return [
        'kd_nota_p' => 'PJS-PMD/0726-0001',
        'barang_keluar_id' => $context['route']->id,
        'tanggal_penjualan' => '2026-07-19 09:30:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail()->id,
        'items' => [[
            'barang_keluar_item_id' => $context['line']->id,
            'qty' => 3,
            'harga_jual' => 1000,
            'disc_rp' => 100,
            'disc_1' => 10,
            'disc_2' => 5,
        ]],
        'diskon_potongan' => 65,
        'ppn' => 10,
        'bonus' => [[
            'barang_keluar_item_id' => $context['line']->id,
            'qty' => 1,
        ]],
    ];
}

it('keeps route sale input edit recap and profit times consistent in Makassar', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-02 00:10:00', 'Asia/Makassar'));
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $payload = validPenjualanSalesPayload($context);
    $payload['tanggal_penjualan'] = '2027-01-02 00:10:00';
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id;
    $payload['hari_cair_kredit'] = 7;
    $this->actingAs($context['user'])->get(route('penjualan_sales.create'))->assertOk()->assertSee('2027-01-02T00:10');
    $this->post(route('penjualan_sales.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    expect($sale->getRawOriginal('tanggal_penjualan'))->toBe('2027-01-01 16:10:00')
        ->and($sale->tgl_cairkredit->toDateString())->toBe('2027-01-09');
    $this->get(route('penjualan_sales.edit', $sale))->assertOk()->assertSee('2027-01-02T00:10');
    $this->get(route('penjualan_sales.show', $sale))->assertOk()->assertSee('02/01/2027 00:10');
    $this->get(route('penjualan_sales.print_single', $sale))->assertOk()->assertSee('02/01/2027 00:10');
    $this->get(route('penjualan_sales.rekap', ['from_date' => '2027-01-02', 'to_date' => '2027-01-02']))->assertOk()->assertSee('02/01/2027 00:10');
    $this->get(route('laporan_profit.index', ['source' => 'sales', 'from_date' => '2027-01-02', 'to_date' => '2027-01-02']))->assertOk()->assertSee('02/01/2027 00:10');
    $this->put(route('penjualan_sales.update', $sale), $payload)->assertSessionHasNoErrors();
    expect($sale->fresh()->getRawOriginal('tanggal_penjualan'))->toBe('2027-01-01 16:10:00')
        ->and($sale->fresh()->tgl_cairkredit->toDateString())->toBe('2027-01-09');
});

it('blocks a unit change while the item has active route stock', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $new = Satuan::create(['dus' => 1, 'pack' => 4, 'pcs' => 40]);
    $barang = $context['barang'];
    $this->actingAs($context['user'])->from('/barang')->put('/barang/'.$barang->id, [
        'id_satuan' => $new->id, 'nama_barang' => $barang->nama_barang, 'qtystok' => 20,
        'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 600, 'harga_jual_dus' => 1000,
    ])->assertSessionHasErrors('id_satuan');
    expect($barang->fresh()->id_satuan)->not->toBe($new->id);
});

it('uses the changed conversion for a later route sale and its profit', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $context['route']->update(['CLOSING' => TblBarangkeluar::STATUS_SUDAH_CLOSING]);
    $barang = $context['barang'];
    $old = $barang->id_satuan;
    $new = Satuan::create(['dus' => 1, 'pack' => 4, 'pcs' => 40]);
    $this->actingAs($context['user'])->put('/barang/'.$barang->id, [
        'id_satuan' => $new->id, 'nama_barang' => $barang->nama_barang, 'qtystok' => 20,
        'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 600, 'harga_jual_dus' => 1000,
    ])->assertSessionHasNoErrors();
    $route = $context['route']->replicate();
    $route->KD_NOTA_K = 'BK-PMD/0726-9002';
    $route->CLOSING = TblBarangkeluar::STATUS_BELUM_CLOSING;
    $route->save();
    $line = TblBarangkeluarItem::create([
        'BARANG_KELUAR_ID' => $route->id, 'KD_NOTA_K' => $route->KD_NOTA_K,
        'ID_BARANG' => $barang->id, 'QTY' => 2, 'SISA_QTY' => 2,
        'JENIS' => 'pack', 'NAMA_SATUAN' => 'PACK', 'INFO_BARANG' => ['nama_barang' => $barang->nama_barang],
    ]);
    $context['route'] = $route;
    $context['line'] = $line;
    $payload = validPenjualanSalesPayload($context);
    $payload['items'] = [['barang_keluar_item_id' => $line->id, 'qty' => 1, 'harga_jual' => 200]];
    $payload['bonus'] = [];
    $payload['diskon_potongan'] = 0;
    $payload['ppn'] = 0;
    $this->post(route('penjualan_sales.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    expect($sale->items()->firstOrFail()->info_barang['modal_unit_factor_snapshot'])->toBe(4);
    $response = $this->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    expect($response->viewData('totalProfit'))->toBe(50);
    $barang->update(['id_satuan' => $old, 'harga_modal' => 1200]);
    $response = $this->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    expect($response->viewData('totalProfit'))->toBe(50);
});

it('requires both Giro number and clearing date when saving a route sale', function (string $action, string $missing) {
    $context = penjualanSalesContext();
    $payload = validPenjualanSalesPayload($context);
    $this->actingAs($context['user']);
    if ($action === 'update') {
        $this->post(route('penjualan_sales.store'), $payload)->assertSessionHasNoErrors();
        $sale = PenjualanSales::firstOrFail();
        $payload['kd_nota_p'] = $sale->kd_nota_p;
    }
    $stockBefore = $context['line']->fresh()->SISA_QTY;
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Giro')->firstOrFail()->id;
    $payload['no_giro'] = 'TEST-GIRO-2';
    $payload['hari_cair_giro'] = '2026-08-15';
    unset($payload[$missing]);
    $response = $action === 'update'
        ? $this->put(route('penjualan_sales.update', $sale), $payload)
        : $this->post(route('penjualan_sales.store'), $payload);
    $response->assertSessionHasErrors($missing);
    expect($context['line']->fresh()->SISA_QTY)->toBe($stockBefore)
        ->and(PenjualanSales::count())->toBe($action === 'update' ? 1 : 0);
})->with([['store', 'no_giro'], ['store', 'hari_cair_giro'], ['update', 'no_giro'], ['update', 'hari_cair_giro']]);

it('requires a Kredit period and stores a due date for zero-day route credit', function (string $action, string $case) {
    $context = penjualanSalesContext();
    $payload = validPenjualanSalesPayload($context);
    $this->actingAs($context['user']);
    if ($action === 'update') {
        $this->post(route('penjualan_sales.store'), $payload)->assertSessionHasNoErrors();
        $sale = PenjualanSales::firstOrFail();
        $payload['kd_nota_p'] = $sale->kd_nota_p;
    }
    $stockBefore = $context['line']->fresh()->SISA_QTY;
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id;
    if ($case === 'zero') $payload['hari_cair_kredit'] = 0;
    $response = $action === 'update' ? $this->put(route('penjualan_sales.update', $sale), $payload) : $this->post(route('penjualan_sales.store'), $payload);
    if ($case === 'missing') {
        $response->assertSessionHasErrors('hari_cair_kredit');
        expect($context['line']->fresh()->SISA_QTY)->toBe($stockBefore);
    } else {
        $response->assertSessionHasNoErrors();
        expect(PenjualanSales::firstOrFail()->tgl_cairkredit)->not->toBeNull();
    }
})->with([['store', 'missing'], ['update', 'missing'], ['store', 'zero'], ['update', 'zero']]);

it('saves a complete route Giro with its number and date', function (string $action) {
    $context = penjualanSalesContext();
    $payload = validPenjualanSalesPayload($context);
    $this->actingAs($context['user']);
    if ($action === 'update') {
        $this->post(route('penjualan_sales.store'), $payload)->assertSessionHasNoErrors();
        $sale = PenjualanSales::firstOrFail();
        $payload['kd_nota_p'] = $sale->kd_nota_p;
    }
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Giro')->firstOrFail()->id;
    $payload['no_giro'] = 'VALID-GIRO-SALES';
    $payload['hari_cair_giro'] = '2026-08-15';
    $response = $action === 'update' ? $this->put(route('penjualan_sales.update', $sale), $payload) : $this->post(route('penjualan_sales.store'), $payload);
    $response->assertSessionHasNoErrors();
    $hold = \App\Models\GiroHold::firstOrFail();
    expect($hold->no_giro)->toBe('VALID-GIRO-SALES')->and($hold->clearing_date->toDateString())->toBe('2026-08-15');
})->with(['store', 'update']);

it('freezes the modal on a new sales nota when the master cost later changes', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), validPenjualanSalesPayload($context))->assertSessionHasNoErrors();
    $sale = PenjualanSales::with(['items.barang.satuan', 'items.itemBonuses.barang.satuan', 'bonuses.barang.satuan', 'returItems.barang.satuan', 'outlet'])->firstOrFail();
    expect(data_get($sale->items->first()->info_barang, 'harga_modal_snapshot'))->toBe(600);
    $context['barang']->update(['harga_modal' => 900]);
    $sale->refresh()->load(['items.barang.satuan', 'items.itemBonuses.barang.satuan', 'bonuses.barang.satuan', 'returItems.barang.satuan', 'outlet']);
    expect(app(\App\ProfitReportService::class)->partialSales($sale)['modal_barang'])->toBe(1800);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    expect($response->viewData('totalModal'))->toBe(1800);
});

it('preserves the original item modal when a sales nota is edited after a master cost change', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $payload = validPenjualanSalesPayload($context);
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    $context['barang']->update(['harga_modal' => 900]);
    $this->put(route('penjualan_sales.update', $sale), $payload)->assertSessionHasNoErrors();
    expect(data_get($sale->fresh()->items->first()->info_barang, 'harga_modal_snapshot'))->toBe(600);
});

it('does not invent an original snapshot when editing an old sales item with no item metadata', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $payload = validPenjualanSalesPayload($context);
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanSales::with('items')->firstOrFail();
    \Illuminate\Support\Facades\DB::table('penjualan_sales_items')->where('id', $sale->items->first()->id)->update(['info_barang' => null]);
    $context['barang']->update(['harga_modal' => 900]);
    $this->put(route('penjualan_sales.update', $sale), $payload)->assertSessionHasNoErrors();
    expect(data_get($sale->fresh()->items->first()->info_barang, 'harga_modal_snapshot'))->toBeNull();
});

it('uses the original pack conversion for a sales nota after the master conversion changes', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $context['line']->update(['JENIS' => 'pack', 'NAMA_SATUAN' => 'PACK']);
    $payload = validPenjualanSalesPayload($context);
    $payload['bonus'] = [];
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), $payload)->assertRedirect(route('penjualan_sales.create'))->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    $context['barang']->update(['harga_modal' => 900]);
    $context['barang']->satuan->update(['pack' => 5]);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    expect($response->viewData('totalModal'))->toBe(180)
        ->and($response->viewData('reports')->getCollection()->first()['modal_barang'])->toBe(180)
        ->and($response->viewData('reports')->getCollection()->first()['is_estimated'])->toBeFalse()
        ->and(data_get($sale->items->first()->info_barang, 'modal_unit_factor_snapshot'))->toBe(10);
});

it('freezes the cost and conversion of a pack bonus on new and edited sales', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $context['line']->update(['JENIS' => 'pack', 'NAMA_SATUAN' => 'PACK']);
    $payload = validPenjualanSalesPayload($context);
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), $payload)->assertRedirect(route('penjualan_sales.create'))->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    $context['barang']->update(['harga_modal' => 900]);
    $context['barang']->satuan->update(['pack' => 5]);
    $this->actingAs($context['user'])->put(route('penjualan_sales.update', $sale), $payload)->assertSessionHasNoErrors();
    $bonus = $sale->fresh()->bonuses->first();
    expect($bonus->harga_snapshot)->toBe(900)->and($bonus->total_nilai)->toBe(900)
        ->and(data_get($bonus->info_barang, 'profit_modal_snapshot'))->toBe(600);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    expect($response->viewData('totalBonus'))->toBe(60)->and($response->viewData('reports')->getCollection()->first()['bonus'])->toBe(60);
});

it('freezes the modal of a resale item through a later nota edit', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $return = returnStockForSalesRoute($context, 3);
    $this->actingAs($context['user'])->post(route('retur_barang.processes.store', $return['retur']), ['process_type' => ReturBarangProcess::TYPE_RESALE, 'tanggal_proses' => '2026-07-19 10:30:00', 'items' => [['retur_stock_id' => $return['stock']->id, 'qty' => 3]]])->assertSessionHasNoErrors();
    $processItem = ReturBarangProcess::with('items')->firstOrFail()->items->first();
    $payload = validPenjualanSalesPayload($context);
    unset($payload['items'], $payload['bonus']);
    $payload['retur_items'] = [['retur_barang_process_item_id' => $processItem->id, 'qty' => 1, 'harga_jual' => 1000]];
    $this->post(route('penjualan_sales.store'), $payload)->assertRedirect(route('penjualan_sales.create'))->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    expect(data_get($sale->returItems->first()->info_barang, 'harga_modal_snapshot'))->toBe(600);
    $context['barang']->update(['harga_modal' => 900]);
    $payload['retur_items'][0]['qty'] = 2;
    $this->put(route('penjualan_sales.update', $sale), $payload)->assertSessionHasNoErrors();
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'sales']))->assertOk();
    expect($response->viewData('totalModal'))->toBe(1200)->and($response->viewData('reports')->getCollection()->first()['modal_barang'])->toBe(1200);
});

it('updates outlet status and wilayah when the searchable outlet changes', function () {
    $context = penjualanSalesContext();

    $this->actingAs($context['user'])
        ->withSession(['_old_input' => ['outlet_id' => $context['outlet']->id]])
        ->get(route('penjualan_sales.create'))
        ->assertOk()
        ->assertSee('data-status="Grosir"', false)
        ->assertSee('data-wilayah="Makassar"', false)
        ->assertSee("jQuery(outletSelect).on('change', updateOutletInfo)", false);
});

it('opens sales in return-only mode for a selected resale process', function () {
    $context = penjualanSalesContext();
    $return = returnStockForSalesRoute($context, 3);

    $this->actingAs($context['user'])->post(route('retur_barang.processes.store', $return['retur']), [
        'process_type' => ReturBarangProcess::TYPE_RESALE,
        'tanggal_proses' => '2026-07-19 11:00:00',
        'items' => [['retur_stock_id' => $return['stock']->id, 'qty' => 3]],
    ])->assertSessionHasNoErrors();
    $process = ReturBarangProcess::where('retur_barang_id', $return['retur']->id)->firstOrFail();
    $processItem = $process->items()->firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('penjualan_sales.create', [
            'barang_keluar_id' => $context['route']->id,
            'retur_barang_process_id' => $process->id,
        ]))
        ->assertOk()
        ->assertSee('Penjualan Barang Retur')
        ->assertSee('name="retur_barang_process_id" value="'.$process->id.'"', false)
        ->assertSee($context['outlet']->nama_outlet);

    $this->actingAs($context['user'])
        ->get(route('penjualan_sales.route_details', [
            'barangKeluar' => $context['route']->id,
            'retur_barang_process_id' => $process->id,
        ]))
        ->assertOk()
        ->assertJsonCount(0, 'items')
        ->assertJsonCount(1, 'retur_items')
        ->assertJsonPath('retur_items.0.id', $processItem->id)
        ->assertJsonPath('return_only', true);

    $payload = [
        'kd_nota_p' => 'PJS-PMD/0726-9911',
        'barang_keluar_id' => $context['route']->id,
        'retur_barang_process_id' => $process->id,
        'tanggal_penjualan' => '2026-07-19 12:00:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail()->id,
        'items' => [['barang_keluar_item_id' => $context['line']->id, 'qty' => 1]],
        'retur_items' => [['retur_barang_process_item_id' => $processItem->id, 'qty' => 1, 'harga_jual' => 1000]],
    ];

    $this->actingAs($context['user'])
        ->from(route('penjualan_sales.create'))
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasErrors('items');
    expect(PenjualanSales::count())->toBe(0)
        ->and($processItem->fresh()->qty_terjual)->toBe(0);

    $payload['items'] = [[
        'qty' => 0,
        'bonus' => [['barang_keluar_item_id' => $context['line']->id, 'qty' => 1]],
    ]];
    $this->actingAs($context['user'])
        ->from(route('penjualan_sales.create'))
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasErrors('items');
    expect(PenjualanSales::count())->toBe(0)
        ->and($processItem->fresh()->qty_terjual)->toBe(0);

    $sameRegionId = $context['wilayah']->id;
    $otherRegion = Wilayah::create(['nama_wilayah' => 'Parepare Resale']);
    $crossRegionOutlet = Outlet::create([
        'nama_outlet' => 'Outlet Resale Wilayah Berbeda',
        'id_status_outlet' => $context['outlet']->id_status_outlet,
        'id_wilayah' => $otherRegion->id,
        'no_telp' => '08123450888',
    ]);
    unset($payload['items']);
    $payload['outlet_id'] = $crossRegionOutlet->id;
    $this->actingAs($context['user'])
        ->from(route('penjualan_sales.create'))
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasErrors('outlet_id');
    expect(PenjualanSales::count())->toBe(0);

    $wrongRoute = $context['route']->replicate();
    $wrongRoute->KD_NOTA_K = 'BK-PMD/0726-9912';
    $wrongRoute->NO_NOTA_K = 99012;
    $wrongRoute->save();
    $payload['barang_keluar_id'] = $wrongRoute->id;
    $payload['outlet_id'] = $context['outlet']->id;
    $this->actingAs($context['user'])
        ->from(route('penjualan_sales.create'))
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasErrors('retur_barang_process_id');
    expect(PenjualanSales::count())->toBe(0)
        ->and($processItem->fresh()->qty_terjual)->toBe(0);

    $otherOutlet = Outlet::create([
        'nama_outlet' => 'Outlet Resale Wilayah Sama',
        'id_status_outlet' => $context['outlet']->id_status_outlet,
        'id_wilayah' => $context['wilayah']->id,
        'no_telp' => '08123450999',
    ]);
    $payload['barang_keluar_id'] = $context['route']->id;
    $payload['outlet_id'] = $otherOutlet->id;
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('penjualan_sales.create', [
            'barang_keluar_id' => $context['route']->id, 'retur_barang_process_id' => $process->id,
        ]));
    $this->get(route('penjualan_sales.create', [
        'barang_keluar_id' => $context['route']->id, 'retur_barang_process_id' => $process->id,
    ]))->assertOk()->assertSee('Penjualan Barang Retur');

    expect(PenjualanSales::count())->toBe(1)
        ->and($processItem->fresh()->qty_terjual)->toBe(1)
        ->and(PenjualanSales::firstOrFail()->outlet_id)->toBe($otherOutlet->id)
        ->and($context['wilayah']->id)->toBe($sameRegionId);
});

function returnStockForSalesRoute(array $context, int $qty = 3, string $unit = 'dus'): array
{
    $unit = strtolower($unit);
    $price = $context['barang']->sellingPriceForUnit($unit);
    $retur = ReturBarang::create([
        'kode_retur' => 'RT-PMD/0726-9901',
        'source_type' => ReturBarang::SOURCE_SALES,
        'barang_keluar_id' => $context['route']->id,
        'outlet_id' => $context['outlet']->id,
        'user_id' => $context['user']->id,
        'nama_user' => $context['user']->name,
        'tanggal_retur' => '2026-07-19 10:00:00',
        'metode_finansial' => 'potong_nota',
        'status_finansial' => 'diproses',
        'nilai_potong_nota' => 0,
        'status' => ReturBarang::STATUS_RECEIVED,
        'info_source' => ['kode' => $context['route']->KD_NOTA_K],
    ]);
    $returItem = $retur->items()->create([
        'barang_id' => $context['barang']->id,
        'nama_barang' => $context['barang']->nama_barang,
        'qty_dijual' => $qty,
        'qty_retur' => $qty,
        'qty_sisa' => $qty,
        'jenis' => $unit,
        'nama_satuan' => strtoupper($unit),
        'harga_satuan' => $price,
        'nilai_retur' => $price * $qty,
        'kondisi' => 'baik',
        'alasan' => 'Retur untuk dijual kembali',
        'info_barang' => ['nama_barang' => $context['barang']->nama_barang],
    ]);
    $stock = $returItem->stock()->create([
        'barang_id' => $context['barang']->id,
        'kode_retur' => $retur->kode_retur,
        'nama_barang' => $context['barang']->nama_barang,
        'jenis' => $unit,
        'nama_satuan' => strtoupper($unit),
        'qty_diterima' => $qty,
        'qty_sisa' => $qty,
    ]);

    return compact('retur', 'returItem', 'stock');
}

it('stores a route sale, calculates the invoice, and consumes sale plus bonus stock', function () {
    $context = penjualanSalesContext();

    $response = $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), validPenjualanSalesPayload($context));

    $sale = PenjualanSales::with(['items', 'bonuses'])->firstOrFail();
    $response->assertRedirect(route('penjualan_sales.create'))
        ->assertSessionHas('continue_sales_route_id', $context['route']->id);

    expect($sale->subtotal)->toBe(2308)
        ->and($sale->nilai_ppn)->toBe(224)
        ->and($sale->total_bayar)->toBe(2467)
        ->and($sale->sts_lunas)->toBeTrue()
        ->and($sale->items)->toHaveCount(1)
        ->and($sale->bonuses)->toHaveCount(1)
        ->and($sale->bonuses->first()->harga_snapshot)->toBe(600)
        ->and($sale->bonuses->first()->total_nilai)->toBe(600)
        ->and($context['line']->fresh()->SISA_QTY)->toBe(6)
        ->and($context['barang']->fresh()->qtystok)->toBe(20)
        ->and($sale->insentif_enabled)->toBeFalse()
        ->and(SalesIncentiveEarning::count())->toBe(0);

    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_ROUTE_SALE)->firstOrFail();
    $this->actingAs($context['user'])
        ->get(route('pelunasan.show', $balance))
        ->assertOk()
        ->assertSee('Nota Penjualan Sales')
        ->assertSee($sale->kd_nota_p)
        ->assertSee('Barang Penjualan Sales')
        ->assertSee('Cetak Nota');

    $this->actingAs($context['user'])
        ->get(route('penjualan_sales.rekap'))
        ->assertOk()
        ->assertSee('sales-recap-table', false)
        ->assertSee('nota-info-button', false)
        ->assertSee('Barang Penjualan Sales: 3', false)
        ->assertDontSee('<th>Status</th>', false);
});

it('returns to a fresh sales form with the previous open route selected after saving', function () {
    $context = penjualanSalesContext();
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), validPenjualanSalesPayload($context))
        ->assertRedirect(route('penjualan_sales.create'));
    $response = $this->get(route('penjualan_sales.create'))->assertOk()
        ->assertViewHas('routes', fn ($routes) => $routes->contains('id', $context['route']->id))
        ->assertViewHas('outlets', fn ($outlets) => $outlets->isEmpty())
        ->assertSee($context['route']->KD_NOTA_K)
        ->assertSee('Penjualan sales berhasil disimpan');
    expect($response->getContent())->toMatch('/<option\s+value="'.preg_quote((string) $context['route']->id, '/').'"[^>]*\bselected\b/s');
    expect($context['line']->fresh()->SISA_QTY)->toBe(6);
});

it('returns to the form safely when the saved sale exhausts route stock', function () {
    $context = penjualanSalesContext(4);
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), validPenjualanSalesPayload($context))
        ->assertRedirect(route('penjualan_sales.create'))->assertSessionHasNoErrors();
    $this->get(route('penjualan_sales.create'))->assertOk()
        ->assertSee('Barang Keluar sebelumnya tidak lagi tersedia')
        ->assertViewHas('routes', fn ($routes) => $routes->isEmpty());
    expect($context['line']->fresh()->SISA_QTY)->toBe(0);
});

it('ignores empty default bonus rows on a route sale', function () {
    $context = penjualanSalesContext();
    $payload = validPenjualanSalesPayload($context);
    $payload['bonus'] = [['barang_keluar_item_id' => '', 'qty' => 0]];
    $payload['items'][0]['bonus'] = [['barang_keluar_item_id' => '', 'qty' => 0]];

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasNoErrors();

    $sale = PenjualanSales::with(['bonuses', 'items.itemBonuses'])->firstOrFail();
    expect($sale->bonuses)->toBeEmpty()
        ->and($sale->items->first()->itemBonuses)->toBeEmpty()
        ->and($context['line']->fresh()->SISA_QTY)->toBe(7);
});

it('uses the pack or pcs unit selected on the barang keluar note', function (string $unit) {
    $context = penjualanSalesContext();
    $context['line']->update([
        'JENIS' => $unit,
        'NAMA_SATUAN' => strtoupper($unit),
    ]);

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), validPenjualanSalesPayload($context))
        ->assertSessionHasNoErrors();

    $sale = PenjualanSales::with('items')->firstOrFail();
    expect($sale->items->first()->jenis)->toBe($unit)
        ->and($sale->items->first()->nama_satuan)->toBe(strtoupper($unit))
        ->and($context['line']->fresh()->SISA_QTY)->toBe(6)
        ->and($context['barang']->fresh()->qtystok)->toBe(20);
})->with(['pack', 'pcs']);

it('stores an item-level sales bonus tied to the selected barang keluar item', function () {
    $context = penjualanSalesContext();
    $payload = validPenjualanSalesPayload($context);
    $payload['bonus'] = [];
    $payload['items'][0]['bonus'] = [[
        'barang_keluar_item_id' => $context['line']->id,
        'qty' => 2,
    ]];

    $this->actingAs($context['user'])
        ->get(route('penjualan_sales.create'))
        ->assertOk()
        ->assertSee('item-bonus-toggle', false);

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasNoErrors();

    $sale = PenjualanSales::with(['items', 'itemBonuses'])->firstOrFail();
    expect($sale->itemBonuses)->toHaveCount(1)
        ->and($sale->itemBonuses->first()->barang_keluar_item_id)->toBe($context['line']->id)
        ->and($sale->itemBonuses->first()->qty)->toBe(2)
        ->and($sale->itemBonuses->first()->total_nilai)->toBe(1200)
        ->and($context['line']->fresh()->SISA_QTY)->toBe(5);

    $this->actingAs($context['user'])
        ->get(route('penjualan_sales.show', $sale))
        ->assertOk()
        ->assertSee('Bonus Item');
});

it('preserves a custom dispatch unit on sales items and both bonus types', function () {
    $context = penjualanSalesContext();
    $context['line']->update(['NAMA_SATUAN' => 'Karung Test', 'INFO_BARANG' => ['nama_barang' => $context['barang']->nama_barang, 'custom_unit_snapshot' => 'custom-v1']]);
    $payload = validPenjualanSalesPayload($context);
    $payload['items'][0]['bonus'] = [['barang_keluar_item_id' => $context['line']->id, 'qty' => 1]];
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanSales::with(['items', 'itemBonuses', 'bonuses'])->firstOrFail();
    expect($sale->items->first()->nama_satuan)->toBe('Karung Test')
        ->and($sale->itemBonuses->first()->nama_satuan)->toBe('Karung Test')
        ->and($sale->bonuses->first()->nama_satuan)->toBe('Karung Test')
        ->and($context['line']->fresh()->SISA_QTY)->toBe(5)
        ->and($context['barang']->fresh()->qtystok)->toBe(20);
    $this->get(route('penjualan_sales.show', $sale))->assertOk()->assertSee('Karung Test');
});

it('returns the matching unit selling price for sales auto fill', function (string $unit, int $price) {
    $context = penjualanSalesContext();
    $context['line']->update([
        'JENIS' => $unit,
        'NAMA_SATUAN' => strtoupper($unit),
    ]);

    $this->actingAs($context['user'])
        ->getJson(route('penjualan_sales.route_details', $context['route']))
        ->assertOk()
        ->assertJsonPath('items.0.jenis', $unit)
        ->assertJsonPath('items.0.harga_jual', $price);
})->with([
    ['dus', 1000],
    ['pack', 250],
    ['pcs', 100],
]);

it('records a full cash incentive only when the nota chooses yes', function () {
    $context = penjualanSalesContext();

    $this->actingAs($context['user'])
        ->get(route('sales_incentive.settings'))
        ->assertOk()
        ->assertSee('Insentif Cash / Transfer (%)')
        ->assertSee('Insentif Kredit / Giro (%)');
    $this->actingAs($context['user'])
        ->put(route('sales_incentive.settings.update'), [
            'cash_transfer_percent' => 0.75,
            'credit_giro_percent' => 0.5,
            'office_cash_transfer_percent' => 0,
            'office_credit_giro_percent' => 0,
        ])
        ->assertRedirect(route('sales_incentive.settings'));

    $this->actingAs($context['user'])
        ->get(route('penjualan_sales.create'))
        ->assertOk()
        ->assertSee('name="insentif_enabled"', false)
        ->assertSee('Gunakan Insentif');

    $payload = validPenjualanSalesPayload($context);
    $payload['insentif_enabled'] = 1;
    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasNoErrors();

    $sale = PenjualanSales::firstOrFail();
    $earning = SalesIncentiveEarning::firstOrFail();
    expect($sale->insentif_enabled)->toBeTrue()
        ->and((float) $sale->insentif_rate)->toBe(0.75)
        ->and((float) $sale->intensif)->toBe(18.5)
        ->and($earning->earning_type)->toBe(SalesIncentiveEarning::TYPE_IMMEDIATE)
        ->and($earning->base_amount)->toBe(2467)
        ->and((float) $earning->rate_percent)->toBe(0.75)
        ->and($earning->incentive_amount)->toBe(19)
        ->and($earning->sales_name)->toBe('Sales Route Test');

    $this->actingAs($context['user'])
        ->get(route('sales_incentive.recap', [
            'from_date' => '2026-07-19',
            'to_date' => '2026-07-19',
        ]))
        ->assertOk()
        ->assertSee('Rekap Insentif Sales')
        ->assertSee('Sales Route Test')
        ->assertSee($sale->kd_nota_p)
        ->assertSee('Nota Cash/Transfer')
        ->assertSee('Rp 2.467,-')
        ->assertSee('Rp 19,-');
});

it('records credit incentive proportionally for every actual pelunasan date', function () {
    $context = penjualanSalesContext();
    SalesIncentiveSetting::current()->update([
        'cash_transfer_percent' => 0.75,
        'credit_giro_percent' => 0.5,
    ]);
    $payload = validPenjualanSalesPayload($context);
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id;
    $payload['hari_cair_kredit'] = 30;
    $payload['insentif_enabled'] = 1;

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_ROUTE_SALE)
        ->where('source_id', $sale->id)
        ->firstOrFail();
    expect((float) $sale->insentif_rate)->toBe(0.5)
        ->and($sale->sts_lunas)->toBeFalse()
        ->and(SalesIncentiveEarning::count())->toBe(0);

    $this->actingAs($context['user'])
        ->get(route('pelunasan.index', [
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'financial_balance_id' => $balance->id,
        ]))
        ->assertOk()
        ->assertDontSee('Metode Pelunasan')
        ->assertDontSee('name="metode"', false);

    $this->actingAs($context['user'])->post(route('pelunasan.store'), [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE,
        'financial_balance_id' => $balance->id,
        'tanggal_pelunasan' => '2026-07-20 09:00:00',
        'metode_pembayaran' => 'transfer',
        'total_bayar' => 1210,
    ])->assertSessionHasNoErrors();
    $this->get(route('penjualan_sales.print_single', $sale))->assertOk()
        ->assertSee('Sebagian')->assertSee('Riwayat Pembayaran')->assertSee('20/07/2026 09:00')
        ->assertSee('Rp 1.210,-')->assertSee('Rp 1.257,-');
    $this->actingAs($context['user'])->post(route('pelunasan.store'), [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE,
        'financial_balance_id' => $balance->id,
        'tanggal_pelunasan' => '2026-07-21 10:00:00',
        'metode_pembayaran' => 'transfer',
        'pelunasan_penuh' => 1,
    ])->assertSessionHasNoErrors();

    $earnings = SalesIncentiveEarning::orderBy('earned_at')->get();
    expect($earnings)->toHaveCount(2)
        ->and(Pelunasan::where('metode', Pelunasan::METHOD_PAYMENT)->count())->toBe(2)
        ->and($earnings[0]->earning_type)->toBe(SalesIncentiveEarning::TYPE_INSTALLMENT)
        ->and($earnings[0]->base_amount)->toBe(1210)
        ->and($earnings[0]->incentive_amount)->toBe(6)
        ->and($earnings[0]->earned_at->toDateString())->toBe('2026-07-20')
        ->and($earnings[1]->base_amount)->toBe(1257)
        ->and($earnings[1]->incentive_amount)->toBe(6)
        ->and($earnings[1]->earned_at->toDateString())->toBe('2026-07-21')
        ->and($earnings->sum('incentive_amount'))->toBe(12);

    $this->actingAs($context['user'])
        ->get(route('sales_incentive.recap', [
            'from_date' => '2026-07-20',
            'to_date' => '2026-07-21',
            'earning_type' => SalesIncentiveEarning::TYPE_INSTALLMENT,
        ]))
        ->assertOk()
        ->assertSee('Bayar Pelunasan')
        ->assertSee('Sales Route Test')
        ->assertSee('Rp 2.467,-')
        ->assertSee('Rp 12,-');
});

it('recalculates the route incentive when the latest settlement is corrected', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-02 10:00:00', 'Asia/Makassar'));
    $context = penjualanSalesContext();
    SalesIncentiveSetting::current()->update(['credit_giro_percent' => 1]);
    $payload = validPenjualanSalesPayload($context);
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id;
    $payload['hari_cair_kredit'] = 30;
    $payload['insentif_enabled'] = 1;
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_ROUTE_SALE)->where('source_id', $sale->id)->firstOrFail();
    $this->post(route('pelunasan.store'), ['jenis' => 'piutang', 'financial_balance_id' => $balance->id,
        'tanggal_pelunasan' => '2027-01-02 02:00:00', 'metode_pembayaran' => 'transfer', 'total_bayar' => 1000])->assertSessionHasNoErrors();
    $payment = Pelunasan::where('financial_balance_id', $balance->id)->firstOrFail();
    expect(SalesIncentiveEarning::where('pelunasan_id', $payment->id)->firstOrFail()->incentive_amount)->toBe(10);
    app(\App\Services\PaymentCorrectionService::class)->correctSettlement($payment->id,
        ['tanggal_pelunasan' => '2027-01-02 10:00:00', 'total_bayar' => 1500, 'metode_pembayaran' => 'transfer'], $context['user']);
    expect(SalesIncentiveEarning::where('pelunasan_id', $payment->id)->firstOrFail()->incentive_amount)->toBe(15)
        ->and($balance->fresh()->paid_amount)->toBe(1500);
});

it('rejects combined sale and bonus quantity above remaining route stock', function () {
    $context = penjualanSalesContext(3);
    $payload = validPenjualanSalesPayload($context);

    $response = $this->actingAs($context['user'])
        ->from(route('penjualan_sales.create'))
        ->post(route('penjualan_sales.store'), $payload);

    $response->assertRedirect(route('penjualan_sales.create'))->assertSessionHasErrors('items');
    expect(PenjualanSales::count())->toBe(0)
        ->and($context['line']->fresh()->SISA_QTY)->toBe(3);
});

it('edits a route sale and reconciles sale plus bonus route stock', function () {
    $context = penjualanSalesContext();
    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), validPenjualanSalesPayload($context))
        ->assertSessionHasNoErrors();
    $sale = PenjualanSales::with(['items', 'bonuses'])->firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('penjualan_sales.show', $sale))
        ->assertOk()
        ->assertSee(route('penjualan_sales.edit', $sale), false);
    $this->actingAs($context['user'])
        ->get(route('penjualan_sales.edit', $sale))
        ->assertOk()
        ->assertSee('Edit Penjualan Sales')
        ->assertSee(route('penjualan_sales.update', $sale), false)
        ->assertSee('edit_sale_id='.$sale->id, false);
    $this->actingAs($context['user'])
        ->getJson(route('penjualan_sales.route_details', [
            'barangKeluar' => $context['route'],
            'edit_sale_id' => $sale->id,
        ]))
        ->assertOk()
        ->assertJsonPath('items.0.stok', 10);

    $payload = validPenjualanSalesPayload($context);
    $payload['kd_nota_p'] = $sale->kd_nota_p;
    $payload['tanggal_penjualan'] = '2026-07-20 12:00:00';
    $payload['items'][0] = [
        'barang_keluar_item_id' => $context['line']->id,
        'qty' => 5,
        'harga_jual' => 1100,
        'disc_rp' => 0,
        'disc_1' => 0,
        'disc_2' => 0,
    ];
    $payload['bonus'][0]['qty'] = 2;
    $payload['diskon_potongan'] = 100;
    $payload['ppn'] = 0;
    $payload['insentif_enabled'] = 0;
    $payload['keterangan'] = 'Hasil edit sales';

    $this->actingAs($context['user'])
        ->put(route('penjualan_sales.update', $sale), $payload)
        ->assertRedirect(route('penjualan_sales.show', $sale))
        ->assertSessionHasNoErrors();

    $sale->refresh()->load(['items', 'bonuses']);
    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_ROUTE_SALE)
        ->where('source_id', $sale->id)
        ->firstOrFail();
    expect($sale->items)->toHaveCount(1)
        ->and($sale->items->first()->qty)->toBe(5)
        ->and($sale->items->first()->harga_jual)->toBe(1100)
        ->and($sale->bonuses->first()->qty)->toBe(2)
        ->and($sale->subtotal)->toBe(5500)
        ->and($sale->total_bayar)->toBe(5400)
        ->and((float) $sale->intensif)->toBe(0.0)
        ->and($sale->keterangan)->toBe('Hasil edit sales')
        ->and($context['line']->fresh()->SISA_QTY)->toBe(3)
        ->and($balance->original_amount)->toBe(5400)
        ->and($balance->paid_amount)->toBe(5400)
        ->and($balance->remaining_amount)->toBe(0);
});

it('keeps the Sales credit due date when only the description is edited', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $payload = validPenjualanSalesPayload($context);
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id;
    $payload['hari_cair_kredit'] = 7;

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    expect($sale->tgl_cairkredit->toDateString())->toBe('2026-07-26');
    $stockBeforeEdit = $context['line']->fresh()->SISA_QTY;
    $totalBeforeEdit = $sale->total_bayar;

    $editPage = $this->actingAs($context['user'])
        ->get(route('penjualan_sales.edit', $sale))
        ->assertOk();
    preg_match('/name="hari_cair_kredit"[^>]*value="(\d+)"/', $editPage->getContent(), $creditDayMatch);
    $shownCreditDays = (int) ($creditDayMatch[1] ?? -1);

    $editPayload = $payload;
    $editPayload['hari_cair_kredit'] = $shownCreditDays;
    $editPayload['keterangan'] = 'Hanya keterangan diubah';
    $this->actingAs($context['user'])
        ->put(route('penjualan_sales.update', $sale), $editPayload)
        ->assertRedirect(route('penjualan_sales.show', $sale))
        ->assertSessionHasNoErrors();

    $sale->refresh();
    expect($sale->tgl_cairkredit->toDateString())->toBe('2026-07-26')
        ->and($shownCreditDays)->toBe(7)
        ->and($sale->keterangan)->toBe('Hanya keterangan diubah')
        ->and($sale->total_bayar)->toBe($totalBeforeEdit)
        ->and($context['line']->fresh()->SISA_QTY)->toBe($stockBeforeEdit);
});

it('recalculates the Sales due date when credit days are intentionally changed', function () {
    $context = penjualanSalesContext();
    $context['user']->update(['is_admin' => true]);
    $payload = validPenjualanSalesPayload($context);
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id;
    $payload['hari_cair_kredit'] = 7;

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $sale = PenjualanSales::firstOrFail();
    expect($sale->tgl_cairkredit->toDateString())->toBe('2026-07-26');

    $payload['hari_cair_kredit'] = 10;
    $this->actingAs($context['user'])
        ->put(route('penjualan_sales.update', $sale), $payload)
        ->assertRedirect(route('penjualan_sales.show', $sale))
        ->assertSessionHasNoErrors();

    expect($sale->fresh()->tgl_cairkredit->toDateString())->toBe('2026-07-29');
});

it('restores route stock once when an open-route sale is cancelled', function () {
    $context = penjualanSalesContext();
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), validPenjualanSalesPayload($context));
    $sale = PenjualanSales::firstOrFail();

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.cancel', $sale))
        ->assertRedirect(route('penjualan_sales.show', $sale));

    expect($sale->fresh()->sts_batal)->toBeTrue()
        ->and($context['line']->fresh()->SISA_QTY)->toBe(10);

    expect(FinancialBalance::where('source_type', FinancialBalance::SOURCE_ROUTE_SALE)
        ->where('source_id', $sale->id)->exists())->toBeFalse();

    $this->actingAs($context['user'])->post(route('penjualan_sales.cancel', $sale));
    expect($context['line']->fresh()->SISA_QTY)->toBe(10);
});

it('prevents cancelling barang keluar while it has an active sale', function () {
    $context = penjualanSalesContext();
    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), validPenjualanSalesPayload($context));

    $response = $this->actingAs($context['user'])
        ->from(route('tbl_barangkeluar.detail', $context['route']))
        ->post(route('tbl_barangkeluar.batalkan', $context['route']));

    $response->assertRedirect(route('tbl_barangkeluar.detail', $context['route']))
        ->assertSessionHasErrors('barang_keluar');
    expect($context['route']->fresh()->CLOSING)->toBe(TblBarangkeluar::STATUS_BELUM_CLOSING);
});

it('queues jual barang retur only for its original route and sells it optionally', function () {
    $context = penjualanSalesContext();
    $return = returnStockForSalesRoute($context, 3);

    $this->actingAs($context['user'])
        ->post(route('retur_barang.processes.store', $return['retur']), [
            'process_type' => ReturBarangProcess::TYPE_RESALE,
            'tanggal_proses' => '2026-07-19 10:30:00',
            'items' => [[
                'retur_stock_id' => $return['stock']->id,
                'qty' => 3,
            ]],
        ])
        ->assertRedirect(route('retur_barang.show', $return['retur']))
        ->assertSessionHasNoErrors();

    $process = ReturBarangProcess::with('items')->firstOrFail();
    $processItem = $process->items->first();
    expect($process->metode_finansial)->toBe('menunggu_penjualan_sales')
        ->and($process->nilai_transaksi)->toBe(0)
        ->and($return['stock']->fresh()->qty_sisa)->toBe(0)
        ->and($processItem->qty_terjual)->toBe(0);

    $otherRoute = $context['route']->replicate();
    $otherRoute->KD_NOTA_K = 'BK-PMD/0726-9002';
    $otherRoute->save();

    $this->actingAs($context['user'])
        ->getJson(route('penjualan_sales.route_details', $context['route']))
        ->assertOk()
        ->assertJsonPath('retur_items.0.retur_barang_process_item_id', $processItem->id)
        ->assertJsonPath('retur_items.0.stok', 3)
        ->assertJsonPath('retur_items.0.harga_jual', 1000);
    $this->actingAs($context['user'])
        ->getJson(route('penjualan_sales.route_details', $otherRoute))
        ->assertOk()
        ->assertJsonCount(0, 'retur_items');

    $payload = validPenjualanSalesPayload($context);
    $payload['kd_nota_p'] = 'PJS-PMD/0726-0002';
    unset($payload['items'], $payload['bonus']);
    $payload['diskon_potongan'] = 0;
    $payload['ppn'] = 0;
    $payload['retur_items'] = [[
        'retur_barang_process_item_id' => $processItem->id,
        'qty' => 1,
        'harga_jual' => 1000,
        'disc_rp' => 0,
        'disc_1' => 0,
        'disc_2' => 0,
    ]];

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasNoErrors();

    $sale = PenjualanSales::with(['items', 'returItems'])->firstOrFail();
    expect($sale->items)->toHaveCount(0)
        ->and($sale->returItems)->toHaveCount(1)
        ->and($sale->subtotal)->toBe(1000)
        ->and($processItem->fresh()->qty_terjual)->toBe(1)
        ->and($context['line']->fresh()->SISA_QTY)->toBe(10)
        ->and($context['barang']->fresh()->qtystok)->toBe(20);

    $editPayload = $payload;
    $editPayload['kd_nota_p'] = $sale->kd_nota_p;
    $editPayload['retur_items'][0]['qty'] = 2;
    $this->actingAs($context['user'])
        ->put(route('penjualan_sales.update', $sale), $editPayload)
        ->assertRedirect(route('penjualan_sales.show', $sale))
        ->assertSessionHasNoErrors();
    expect($sale->fresh()->subtotal)->toBe(2000)
        ->and($sale->returItems()->firstOrFail()->qty)->toBe(2)
        ->and($processItem->fresh()->qty_terjual)->toBe(2)
        ->and($context['line']->fresh()->SISA_QTY)->toBe(10);

    $this->actingAs($context['user'])
        ->get(route('penjualan_sales.show', $sale))
        ->assertOk()
        ->assertSee('RETUR')
        ->assertSee($return['retur']->kode_retur);

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.cancel', $sale))
        ->assertSessionHasNoErrors();

    expect($processItem->fresh()->qty_terjual)->toBe(0)
        ->and($context['line']->fresh()->SISA_QTY)->toBe(10);
});

it('returns unsold queued return stock to the matching master unit when route closes', function (
    string $unit,
    string $stockColumn,
    int $initialStock
) {
    $context = penjualanSalesContext();
    $context['line']->update([
        'QTY' => 0,
        'SISA_QTY' => 0,
        'JENIS' => $unit,
        'NAMA_SATUAN' => strtoupper($unit),
    ]);
    $return = returnStockForSalesRoute($context, 3, $unit);

    $this->actingAs($context['user'])->post(
        route('retur_barang.processes.store', $return['retur']),
        [
            'process_type' => ReturBarangProcess::TYPE_RESALE,
            'tanggal_proses' => '2026-07-19 10:30:00',
            'items' => [['retur_stock_id' => $return['stock']->id, 'qty' => 3]],
        ]
    )->assertSessionHasNoErrors();

    $processItem = ReturBarangProcess::firstOrFail()->items()->firstOrFail();
    $payload = validPenjualanSalesPayload($context);
    $payload['kd_nota_p'] = 'PJS-PMD/0726-0003';
    unset($payload['items'], $payload['bonus']);
    $payload['diskon_potongan'] = 0;
    $payload['ppn'] = 0;
    $payload['retur_items'] = [[
        'retur_barang_process_item_id' => $processItem->id,
        'qty' => 1,
        'harga_jual' => $context['barang']->sellingPriceForUnit($unit),
    ]];
    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.store'), $payload)
        ->assertSessionHasNoErrors();

    $this->actingAs($context['user'])
        ->post(route('tbl_barangkeluar.closing', $context['route']), [
            'sisa_stok' => [['item_id' => $context['line']->id, 'qty' => 0]],
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', fn ($message) => str_contains(
            $message,
            '2 barang retur yang tidak terjual'
        ));

    expect($context['route']->fresh()->CLOSING)->toBe(TblBarangkeluar::STATUS_SUDAH_CLOSING)
        ->and((int) $context['barang']->fresh()->{$stockColumn})->toBe($initialStock + 2)
        ->and($processItem->fresh()->qty_terjual)->toBe(1)
        ->and($processItem->fresh()->qty_dikembalikan)->toBe(2);
})->with([
    ['dus', 'qtystok', 20],
    ['pack', 'stok_sub', 0],
    ['pcs', 'stok_super_sub', 0],
]);
it('uses an optional manual nota code for sales and falls back to the generated code when blank', function () {
    $context = penjualanSalesContext();
    $payload = validPenjualanSalesPayload($context);
    $payload['kd_nota_p'] = 'PJS-PMD/1026-9001';

    $createResponse = $this->actingAs($context['user'])
        ->get(route('penjualan_sales.create'))
        ->assertOk()
        ->assertSee('name="kode_nota_manual"', false);
    preg_match('/name="kd_nota_p"[^>]*value="([^"]+)"/', $createResponse->getContent(), $generatedCodeMatch);
    $generatedCode = html_entity_decode($generatedCodeMatch[1] ?? '', ENT_QUOTES);
    expect($generatedCode)->not->toBe('');
    $payload['kd_nota_p'] = $generatedCode;

    $this->actingAs($context['user'])
        ->from(route('penjualan_sales.create'))
        ->post(route('penjualan_sales.store'), $payload + [
            'kode_nota_manual' => str_repeat('X', 26),
        ])
        ->assertSessionHasErrors('kode_nota_manual');
    expect(PenjualanSales::count())->toBe(0);

    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), $payload + [
        'kode_nota_manual' => '  CUSTOMER-INV-2024-9  ',
    ])->assertSessionHasNoErrors();

    expect(PenjualanSales::firstOrFail()->kd_nota_p)->toBe('CUSTOMER-INV-2024-9');
    $stockAfterFirstSale = $context['line']->fresh()->SISA_QTY;

    $this->actingAs($context['user'])
        ->from(route('penjualan_sales.create'))
        ->post(route('penjualan_sales.store'), array_replace($payload, [
            'kode_nota_manual' => ' CUSTOMER-INV-2024-9 ',
        ]))
        ->assertSessionHasErrors('kode_nota_manual');

    expect(PenjualanSales::count())->toBe(1)
        ->and($context['line']->fresh()->SISA_QTY)->toBe($stockAfterFirstSale);

    $this->actingAs($context['user'])->post(route('penjualan_sales.store'), array_replace($payload, [
        'kode_nota_manual' => '',
    ]))->assertSessionHasNoErrors();

    expect(PenjualanSales::orderBy('id')->get()->last()->kd_nota_p)->toBe($generatedCode);
});
