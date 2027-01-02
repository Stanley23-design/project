<?php

use App\Models\Barang;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\Outlet;
use App\Models\Pelunasan;
use App\Models\PenjualanKantor;
use App\Models\SalesIncentiveEarning;
use App\Models\SalesIncentiveSetting;
use App\Models\Satuan;
use App\Models\StatusOutlet;
use App\Models\TblPenjualankantor;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('freezes the modal and unit conversion on a new office nota when master data later changes', function () {
    $context = officeUnitStockContext();
    $context['user']->update(['is_admin' => true]);
    $payload = ['kd_nota_beli' => 'PKN-FROZEN-COST', 'tanggal_penjualan' => '2026-12-30 10:00:00', 'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang, 'qty' => 2, 'jenis' => 'pack', 'harga_jual' => 150]]];
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload)->assertRedirect(route('penjualan_kantor.create'))->assertSessionHasNoErrors();
    $sale = PenjualanKantor::with(['outlet', 'tblPenjualankantor'])->firstOrFail();
    expect($sale->items[0]['harga_modal_snapshot'] ?? null)->toBe(100);
    $context['mainProduct']->update(['harga_modal' => 300]);
    $context['mainProduct']->satuan->update(['pack' => 3]);
    $products = Barang::with('satuan')->where('id', $context['mainProduct']->id)->get()->keyBy('id');
    expect(app(\App\ProfitReportService::class)->partialOffice($sale, $products)['modal_barang'])->toBe(33);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('totalModal'))->toBe(33);
});

it('captures the original pack conversion when custom units are disabled', function () {
    config(['features.custom_units' => false]);
    $context = officeUnitStockContext();
    $context['user']->update(['is_admin' => true]);
    $payload = ['kd_nota_beli' => 'PKN-LEGACY-UNIT-COST', 'tanggal_penjualan' => '2026-12-30 10:00:00', 'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang, 'qty' => 2, 'jenis' => 'pack', 'harga_jual' => 150]]];
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload)->assertRedirect(route('penjualan_kantor.create'))->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    expect($sale->items[0]['modal_unit_factor_snapshot'] ?? null)->toBe(6);
});

it('preserves the original item modal when an office nota is edited after a master cost change', function () {
    $context = officeUnitStockContext();
    $context['user']->update(['is_admin' => true]);
    $payload = ['kd_nota_beli' => 'PKN-EDIT-FROZEN', 'tanggal_penjualan' => '2026-12-30 10:00:00', 'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang, 'qty' => 2, 'jenis' => 'pack', 'harga_jual' => 150]]];
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    $context['mainProduct']->update(['harga_modal' => 300]);
    $context['mainProduct']->satuan->update(['pack' => 3]);
    $this->put(route('penjualan_kantor.update', $sale), $payload)->assertSessionHasNoErrors();
    expect($sale->fresh()->items[0]['harga_modal_snapshot'] ?? null)->toBe(100)->and($sale->fresh()->items[0]['modal_unit_factor_snapshot'] ?? null)->toBe(6);
});

it('captures the new product modal when an office sale item is replaced', function () {
    $context = officeUnitStockContext();
    $context['user']->update(['is_admin' => true]);
    $payload = ['kd_nota_beli' => 'PKN-REPLACE-COST', 'tanggal_penjualan' => '2026-12-30 10:00:00', 'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang, 'qty' => 1, 'jenis' => 'pack', 'harga_jual' => 150]]];
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    $payload['items'][0]['barang_id'] = $context['bonusProduct']->id;
    $payload['items'][0]['nama_barang'] = $context['bonusProduct']->nama_barang;
    $this->put(route('penjualan_kantor.update', $sale), $payload)->assertSessionHasNoErrors();
    expect($sale->fresh()->items[0]['harga_modal_snapshot'] ?? null)->toBe(50)
        ->and($context['mainProduct']->fresh()->stok_sub)->toBe(5)->and($context['bonusProduct']->fresh()->stok_sub)->toBe(2);
});

it('freezes item and nota bonus modal and conversions through office nota edits', function () {
    $context = officeUnitStockContext();
    $context['user']->update(['is_admin' => true]);
    $bonus = ['barang_id' => $context['bonusProduct']->id, 'nama_barang' => $context['bonusProduct']->nama_barang, 'qty' => 1, 'jenis' => 'pack'];
    $payload = ['kd_nota_beli' => 'PKN-BONUS-FROZEN', 'tanggal_penjualan' => '2026-12-30 10:00:00', 'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang, 'qty' => 1, 'jenis' => 'pack', 'harga_jual' => 150, 'bonus' => [$bonus]]], 'bonus' => [$bonus]];
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload)->assertRedirect(route('penjualan_kantor.create'))->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    $context['bonusProduct']->update(['harga_modal' => 100]);
    $context['bonusProduct']->satuan->update(['pack' => 3]);
    $this->put(route('penjualan_kantor.update', $sale), $payload)->assertSessionHasNoErrors();
    $ledgerBonus = $sale->fresh()->tblPenjualankantor->bonus[0];
    expect($ledgerBonus['harga_modal_snapshot'])->toBe(100)->and($ledgerBonus['total_nilai'])->toBe(100)->and($ledgerBonus['profit_modal_snapshot'])->toBe(50);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('totalBonus'))->toBe(16)->and($response->viewData('reports')->getCollection()->first()['bonus'])->toBe(16);
});

it('keeps bonus snapshots attached to the correct office item when another item adds the same bonus later', function () {
    $context = officeUnitStockContext();
    $context['user']->update(['is_admin' => true]);
    $bonus = ['barang_id' => $context['bonusProduct']->id, 'nama_barang' => $context['bonusProduct']->nama_barang, 'qty' => 1, 'jenis' => 'pack'];
    $payload = ['kd_nota_beli' => 'PKN-MULTI-BONUS-COST', 'tanggal_penjualan' => '2026-12-30 10:00:00', 'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [
            ['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang, 'qty' => 1, 'jenis' => 'pack', 'harga_jual' => 150, 'bonus' => [$bonus]],
            ['barang_id' => $context['bonusProduct']->id, 'nama_barang' => $context['bonusProduct']->nama_barang, 'qty' => 1, 'jenis' => 'pack', 'harga_jual' => 100],
        ]];
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload)->assertRedirect(route('penjualan_kantor.create'))->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    $context['bonusProduct']->update(['harga_modal' => 100]);
    $payload['items'][1]['bonus'] = [$bonus];
    $this->put(route('penjualan_kantor.update', $sale), $payload)->assertSessionHasNoErrors();
    $context['bonusProduct']->update(['harga_modal' => 150]);
    $this->put(route('penjualan_kantor.update', $sale), $payload)->assertSessionHasNoErrors();
    $items = $sale->fresh()->items;
    expect($items[0]['bonus'][0]['profit_modal_snapshot'])->toBe(50)
        ->and($items[1]['bonus'][0]['profit_modal_snapshot'])->toBe(100);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('totalBonus'))->toBe(25);
});

it('loads and safely saves an imported office sale with a legacy product id', function () {
    $context = officeUnitStockContext();
    $item = [
        'barang_id' => $context['mainProduct']->id,
        'nama_barang' => $context['mainProduct']->nama_barang,
        'qty' => 2, 'jenis' => 'pack', 'harga_jual' => 150,
    ];
    $payload = [
        'kd_nota_beli' => 'PKN-LEGACY-EDIT', 'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [$item],
    ];
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    $legacyItem = $sale->items[0];
    $legacyItem['legacy_barang_id'] = $legacyItem['barang_id'];
    unset($legacyItem['barang_id']);
    $sale->update(['items' => [$legacyItem]]);

    $this->get(route('penjualan_kantor.edit', $sale))->assertOk()
        ->assertSee('<option value="'.$context['mainProduct']->id.'" selected>Barang Kantor Pack</option>', false);
    $this->put(route('penjualan_kantor.update', $sale), $payload)->assertSessionHasNoErrors();
    expect($context['mainProduct']->fresh()->stok_sub)->toBe(3);
    $payload['items'][0]['qty'] = 3;
    $this->put(route('penjualan_kantor.update', $sale), $payload)->assertSessionHasNoErrors();
    expect($context['mainProduct']->fresh()->stok_sub)->toBe(2);
});

it('rejects editing an imported office sale when the legacy product id does not match its name', function () {
    $context = officeUnitStockContext();
    $payload = [
        'kd_nota_beli' => 'PKN-LEGACY-MISMATCH', 'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [[
            'barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 2, 'jenis' => 'pack', 'harga_jual' => 150,
        ]],
    ];
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    $legacyItem = $sale->items[0];
    $legacyItem['legacy_barang_id'] = $context['bonusProduct']->id;
    unset($legacyItem['barang_id']);
    $sale->update(['items' => [$legacyItem]]);

    $this->put(route('penjualan_kantor.update', $sale), $payload)->assertSessionHasErrors('items');
    expect($context['mainProduct']->fresh()->stok_sub)->toBe(3)
        ->and($context['bonusProduct']->fresh()->stok_sub)->toBe(3)
        ->and($sale->fresh()->items[0])->not->toHaveKey('barang_id');
});

function officeUnitStockContext(): array
{
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Grosir']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Kantor Unit',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $wilayah->id,
        'no_telp' => '08123456789',
    ]);
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $mainProduct = Barang::create([
        'nama_barang' => 'Barang Kantor Pack',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 5,
        'stok_super_sub' => 8,
        'harga_modal' => 100,
        'harga_jual_dus' => 180,
        'harga_jual_pack' => 150,
        'harga_jual_pcs' => 30,
        'grand_total' => 1000,
    ]);
    $bonusProduct = Barang::create([
        'nama_barang' => 'Bonus Kantor Pcs',
        'id_satuan' => $satuan->id,
        'qtystok' => 4,
        'stok_sub' => 3,
        'stok_super_sub' => 6,
        'harga_modal' => 50,
        'harga_jual_dus' => 90,
        'harga_jual_pack' => 20,
        'harga_jual_pcs' => 10,
        'grand_total' => 200,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    return compact('user', 'outlet', 'mainProduct', 'bonusProduct', 'cash');
}

it('keeps office sale input edit recap and profit times consistent in Makassar', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-02 00:10:00', 'Asia/Makassar'));
    $context = officeUnitStockContext();
    $context['user']->update(['is_admin' => true]);
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    $payload = ['kd_nota_beli' => 'PKN-TIMEZONE-01', 'tanggal_penjualan' => '2027-01-02 00:10:00',
        'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $credit->id, 'hari_cair_kredit' => 7,
        'items' => [['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 1, 'jenis' => 'pack', 'harga_jual' => 150]]];
    $this->actingAs($context['user'])->get(route('penjualan_kantor.create'))->assertOk()->assertSee('2027-01-02T00:10');
    $this->post(route('penjualan_kantor.store'), $payload)->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    expect($sale->getRawOriginal('tanggal_penjualan'))->toBe('2027-01-01 16:10:00')
        ->and($sale->tblPenjualankantor->tgl_cairkredit->toDateString())->toBe('2027-01-09');
    $this->get(route('penjualan_kantor.edit', $sale))->assertOk()->assertSee('2027-01-02T00:10');
    $this->get(route('penjualan_kantor.show', $sale))->assertOk()->assertSee('02/01/2027 00:10');
    $this->get(route('penjualan_kantor.print_single', $sale))->assertOk()->assertSee('02/01/2027 00:10');
    $this->get(route('penjualan_kantor.rekap', ['from_date' => '2027-01-02', 'to_date' => '2027-01-02']))->assertOk()->assertSee('02/01/2027 00:10');
    $this->get(route('laporan_profit.index', ['source' => 'kantor', 'from_date' => '2027-01-02', 'to_date' => '2027-01-02']))->assertOk()->assertSee('02/01/2027 00:10');
    $this->put(route('penjualan_kantor.update', $sale), $payload)->assertSessionHasNoErrors();
    expect($sale->fresh()->getRawOriginal('tanggal_penjualan'))->toBe('2027-01-01 16:10:00')
        ->and($sale->fresh()->tblPenjualankantor->tgl_cairkredit->toDateString())->toBe('2027-01-09');
});

it('requires both Giro number and clearing date when saving an office sale', function (string $action, string $missing) {
    $context = officeUnitStockContext();
    $payload = ['kd_nota_beli' => 'PKN-GIRO-REQUIRED', 'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 1, 'jenis' => 'dus', 'harga_jual' => 180]]];
    $this->actingAs($context['user']);
    if ($action === 'update') {
        $this->post(route('penjualan_kantor.store'), $payload)->assertSessionHasNoErrors();
        $sale = PenjualanKantor::firstOrFail();
        $payload['kd_nota_beli'] = $sale->kd_nota_beli;
    }
    $stockBefore = $context['mainProduct']->fresh()->qtystok;
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Giro')->firstOrFail()->id;
    $payload['no_giro'] = 'TEST-GIRO-1';
    $payload['hari_cair_giro'] = '2026-08-15';
    unset($payload[$missing]);
    $response = $action === 'update'
        ? $this->put(route('penjualan_kantor.update', $sale), $payload)
        : $this->post(route('penjualan_kantor.store'), $payload);
    $response->assertSessionHasErrors($missing);
    expect($context['mainProduct']->fresh()->qtystok)->toBe($stockBefore)
        ->and(PenjualanKantor::count())->toBe($action === 'update' ? 1 : 0);
})->with([['store', 'no_giro'], ['store', 'hari_cair_giro'], ['update', 'no_giro'], ['update', 'hari_cair_giro']]);

it('requires a Kredit period and stores a due date for zero-day office credit', function (string $action, string $case) {
    $context = officeUnitStockContext();
    $payload = ['kd_nota_beli' => 'PKN-CREDIT-REQUIRED', 'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 1, 'jenis' => 'dus', 'harga_jual' => 180]]];
    $this->actingAs($context['user']);
    if ($action === 'update') {
        $this->post(route('penjualan_kantor.store'), $payload)->assertSessionHasNoErrors();
        $sale = PenjualanKantor::firstOrFail();
        $payload['kd_nota_beli'] = $sale->kd_nota_beli;
    }
    $stockBefore = $context['mainProduct']->fresh()->qtystok;
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id;
    if ($case === 'zero') $payload['hari_cair_kredit'] = 0;
    $response = $action === 'update' ? $this->put(route('penjualan_kantor.update', $sale), $payload) : $this->post(route('penjualan_kantor.store'), $payload);
    if ($case === 'missing') {
        $response->assertSessionHasErrors('hari_cair_kredit');
        expect($context['mainProduct']->fresh()->qtystok)->toBe($stockBefore);
    } else {
        $response->assertSessionHasNoErrors();
        expect(TblPenjualankantor::firstOrFail()->tgl_cairkredit)->not->toBeNull();
    }
})->with([['store', 'missing'], ['update', 'missing'], ['store', 'zero'], ['update', 'zero']]);

it('saves a complete office Giro with its number and date', function (string $action) {
    $context = officeUnitStockContext();
    $payload = ['kd_nota_beli' => 'PKN-GIRO-VALID', 'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [['barang_id' => $context['mainProduct']->id, 'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 1, 'jenis' => 'dus', 'harga_jual' => 180]]];
    $this->actingAs($context['user']);
    if ($action === 'update') {
        $this->post(route('penjualan_kantor.store'), $payload)->assertSessionHasNoErrors();
        $sale = PenjualanKantor::firstOrFail();
        $payload['kd_nota_beli'] = $sale->kd_nota_beli;
    }
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Giro')->firstOrFail()->id;
    $payload['no_giro'] = 'VALID-GIRO-KANTOR';
    $payload['hari_cair_giro'] = '2026-08-15';
    $response = $action === 'update' ? $this->put(route('penjualan_kantor.update', $sale), $payload) : $this->post(route('penjualan_kantor.store'), $payload);
    $response->assertSessionHasNoErrors();
    $hold = \App\Models\GiroHold::firstOrFail();
    expect($hold->no_giro)->toBe('VALID-GIRO-KANTOR')->and($hold->clearing_date->toDateString())->toBe('2026-08-15');
})->with(['store', 'update']);

it('renders unit selling prices for office-sale auto fill', function () {
    $context = officeUnitStockContext();

    $this->actingAs($context['user'])
        ->withSession(['_old_input' => ['outlet_id' => $context['outlet']->id]])
        ->get(route('penjualan_kantor.create'))
        ->assertOk()
        ->assertSee('name="items[0][barang_id]"', false)
        ->assertSee('Bonus Barang')
        ->assertSee('id="btnAddBonus"', false)
        ->assertSee('id="bonusBody"', false)
        ->assertSee('bonus-barang-select', false)
        ->assertSee('item-barang-select', false)
        ->assertSee('data-status="Grosir"', false)
        ->assertSee('data-wilayah="Makassar"', false)
        ->assertSee("jQuery(outletSelect).on('change', updateOutletInfo)", false)
        ->assertSee(route('tbl_barangkeluar.searchBarang'), false)
        ->assertSee('"harga_jual_dus":180', false)
        ->assertSee('"harga_jual_pack":150', false)
        ->assertSee('"harga_jual_pcs":30', false);
});

it('deducts selected pack and pcs stock for an office sale and its bonus', function () {
    $context = officeUnitStockContext();

    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), [
        'kd_nota_beli' => 'PKN-PMD/0726-001',
        'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [[
            'barang_id' => $context['mainProduct']->id,
            'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 2,
            'jenis' => 'pack',
            'harga_jual' => 150,
        ]],
        'bonus' => [[
            'barang_id' => $context['bonusProduct']->id,
            'nama_barang' => $context['bonusProduct']->nama_barang,
            'qty' => 3,
            'jenis' => 'pcs',
        ], [
            'barang_id' => $context['bonusProduct']->id,
            'nama_barang' => $context['bonusProduct']->nama_barang,
            'qty' => 1,
            'jenis' => 'dus',
        ]],
    ])->assertRedirect(route('penjualan_kantor.create'));

    $sale = PenjualanKantor::firstOrFail();
    $ledger = TblPenjualankantor::firstOrFail();
    expect($context['mainProduct']->fresh()->qtystok)->toBe(10)
        ->and($context['mainProduct']->fresh()->stok_sub)->toBe(3)
        ->and($context['mainProduct']->fresh()->stok_super_sub)->toBe(8)
        ->and($context['bonusProduct']->fresh()->qtystok)->toBe(3)
        ->and($context['bonusProduct']->fresh()->stok_super_sub)->toBe(3)
        ->and($sale->items[0]['jenis'])->toBe('pack')
        ->and($ledger->bonus)->toHaveCount(2)
        ->and($ledger->bonus[0]['jenis'])->toBe('pcs')
        ->and($ledger->bonus[0])->not->toHaveKey('parent_item_index')
        ->and($ledger->bonus[0])->not->toHaveKey('parent_barang_id')
        ->and($ledger->bonus[0]['harga_modal_snapshot'])->toBe(50)
        ->and($ledger->bonus[0]['total_nilai'])->toBe(150)
        ->and($ledger->bonus[1]['jenis'])->toBe('dus')
        ->and($ledger->bonus[1]['total_nilai'])->toBe(50);

    $this->actingAs($context['user'])
        ->get(route('penjualan_kantor.show', $sale))
        ->assertOk()
        ->assertSee('Detail Penjualan Kantor')
        ->assertSee('Barang Kantor Pack')
        ->assertSee('Bonus Kantor Pcs')
        ->assertSee('Informasi Pembayaran')
        ->assertSee('Sisa Nilai Tagihan')
        ->assertSee('Cetak');

    $this->actingAs($context['user'])
        ->get(route('penjualan_kantor.rekap'))
        ->assertOk()
        ->assertSee(route('penjualan_kantor.show', $sale), false)
        ->assertSee('office-sales-table', false)
        ->assertSee('nota-info-button', false)
        ->assertSee('Barang Kantor Pack: 2', false)
        ->assertDontSee('detailModal', false);
});

it('ignores empty default bonus rows on an office sale', function () {
    $context = officeUnitStockContext();
    $emptyBonus = ['barang_id' => '', 'nama_barang' => '', 'qty' => 0, 'jenis' => ''];

    $this->actingAs($context['user'])
        ->post(route('penjualan_kantor.store'), [
            'kd_nota_beli' => 'PKN-PMD/0726-002',
            'tanggal_penjualan' => '2026-07-28 10:00:00',
            'outlet_id' => $context['outlet']->id,
            'jenis_pembayaran_id' => $context['cash']->id,
            'items' => [[
                'barang_id' => $context['mainProduct']->id,
                'nama_barang' => $context['mainProduct']->nama_barang,
                'qty' => 2,
                'jenis' => 'pack',
                'harga_jual' => 150,
                'bonus' => [$emptyBonus],
            ]],
            'bonus' => [$emptyBonus],
        ])
        ->assertSessionHasNoErrors();

    $sale = PenjualanKantor::firstOrFail();
    $ledger = TblPenjualankantor::firstOrFail();
    expect($sale->items[0]['bonus'])->toBeEmpty()
        ->and($ledger->bonus)->toBeEmpty()
        ->and($context['mainProduct']->fresh()->stok_sub)->toBe(3)
        ->and($context['bonusProduct']->fresh()->qtystok)->toBe(4)
        ->and($context['bonusProduct']->fresh()->stok_sub)->toBe(3)
        ->and($context['bonusProduct']->fresh()->stok_super_sub)->toBe(6);
});

it('edits a credit office sale with empty default bonus rows without changing stock or balance', function () {
    $context = officeUnitStockContext();
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    $item = [
        'barang_id' => $context['mainProduct']->id,
        'nama_barang' => $context['mainProduct']->nama_barang,
        'qty' => 2,
        'jenis' => 'pack',
        'harga_jual' => 150,
    ];

    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), [
        'kd_nota_beli' => 'PKN-EMPTY-BONUS-EDIT',
        'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => $credit->id,
        'hari_cair_kredit' => 7,
        'items' => [$item],
    ])->assertSessionHasNoErrors();

    $sale = PenjualanKantor::firstOrFail();
    $emptyBonus = ['barang_id' => null, 'nama_barang' => null, 'qty' => 0, 'jenis' => null];

    $this->actingAs($context['user'])->put(route('penjualan_kantor.update', $sale), [
        'kd_nota_beli' => $sale->kd_nota_beli,
        'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => $credit->id,
        'hari_cair_kredit' => 7,
        'keterangan' => 'Edited without bonus',
        'items' => [$item + ['bonus' => [$emptyBonus]]],
        'bonus' => [$emptyBonus],
    ])->assertRedirect(route('penjualan_kantor.show', $sale))->assertSessionHasNoErrors();

    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_OFFICE_SALE)
        ->where('source_id', $sale->id)->firstOrFail();
    expect($sale->fresh()->items[0]['bonus'])->toBeEmpty()
        ->and(TblPenjualankantor::firstOrFail()->bonus)->toBeEmpty()
        ->and(TblPenjualankantor::firstOrFail()->keterangan)->toBe('Edited without bonus')
        ->and($context['mainProduct']->fresh()->stok_sub)->toBe(3)
        ->and($context['bonusProduct']->fresh()->stok_super_sub)->toBe(6)
        ->and($balance->original_amount)->toBe(300)
        ->and($balance->remaining_amount)->toBe(300);
});

it('stores an item-level office-sale bonus separately from whole-note bonuses', function () {
    $context = officeUnitStockContext();

    $this->actingAs($context['user'])
        ->get(route('penjualan_kantor.create'))
        ->assertOk()
        ->assertSee('item-bonus-toggle', false);

    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), [
        'kd_nota_beli' => 'PKN-PMD/0726-0101',
        'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [[
            'barang_id' => $context['mainProduct']->id,
            'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 2,
            'jenis' => 'pack',
            'harga_jual' => 150,
            'bonus' => [[
                'barang_id' => $context['bonusProduct']->id,
                'nama_barang' => $context['bonusProduct']->nama_barang,
                'qty' => 2,
                'jenis' => 'pcs',
            ]],
        ]],
    ])->assertRedirect(route('penjualan_kantor.create'));

    $sale = PenjualanKantor::firstOrFail();
    expect($sale->items[0]['bonus'][0]['nama_barang'])->toBe($context['bonusProduct']->nama_barang)
        ->and($sale->items[0]['bonus'][0]['qty'])->toBe(2)
        ->and($sale->items[0]['bonus'][0]['jenis'])->toBe('pcs')
        ->and($context['bonusProduct']->fresh()->stok_super_sub)->toBe(4);

    $this->actingAs($context['user'])
        ->get(route('penjualan_kantor.show', $sale))
        ->assertOk()
        ->assertSee('Bonus Kantor Pcs');
});

it('rolls back an office sale when the selected unit stock is insufficient', function () {
    $context = officeUnitStockContext();

    $this->actingAs($context['user'])
        ->from(route('penjualan_kantor.create'))
        ->post(route('penjualan_kantor.store'), [
            'kd_nota_beli' => 'PKN-PMD/0726-002',
            'tanggal_penjualan' => '2026-07-28 10:00:00',
            'outlet_id' => $context['outlet']->id,
            'jenis_pembayaran_id' => $context['cash']->id,
            'items' => [[
                'barang_id' => $context['mainProduct']->id,
                'nama_barang' => $context['mainProduct']->nama_barang,
                'qty' => 6,
                'jenis' => 'pack',
                'harga_jual' => 150,
            ]],
        ])
        ->assertRedirect(route('penjualan_kantor.create'))
        ->assertSessionHasErrors('items.0.qty');

    expect($context['mainProduct']->fresh()->stok_sub)->toBe(5)
        ->and(PenjualanKantor::count())->toBe(0)
        ->and(TblPenjualankantor::count())->toBe(0);
});

it('edits an office sale and reconciles regular and bonus master stock', function () {
    $context = officeUnitStockContext();
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), [
        'kd_nota_beli' => 'PKN-PMD/0726-003',
        'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [[
            'barang_id' => $context['mainProduct']->id,
            'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 2,
            'jenis' => 'pack',
            'harga_jual' => 150,
        ]],
        'bonus' => [[
            'barang_id' => $context['bonusProduct']->id,
            'nama_barang' => $context['bonusProduct']->nama_barang,
            'qty' => 1,
            'jenis' => 'pcs',
        ]],
    ])->assertSessionHasNoErrors();

    $sale = PenjualanKantor::firstOrFail();
    $this->actingAs($context['user'])
        ->get(route('penjualan_kantor.show', $sale))
        ->assertOk()
        ->assertSee('Edit')
        ->assertSee(route('penjualan_kantor.edit', $sale), false);
    $this->actingAs($context['user'])
        ->get(route('penjualan_kantor.edit', $sale))
        ->assertOk()
        ->assertSee('Edit Penjualan Kantor')
        ->assertSee(route('penjualan_kantor.update', $sale), false)
        ->assertSee('Barang Kantor Pack');

    $this->actingAs($context['user'])->put(route('penjualan_kantor.update', $sale), [
        'kd_nota_beli' => $sale->kd_nota_beli,
        'tanggal_penjualan' => '2026-07-29 11:30:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => $context['cash']->id,
        'diskon_potongan' => 20,
        'keterangan' => 'Hasil edit kantor',
        'items' => [[
            'barang_id' => $context['mainProduct']->id,
            'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 4,
            'jenis' => 'pack',
            'harga_jual' => 150,
            'disc_rp' => 5,
            'disc_1' => 10,
            'disc_2' => 0,
        ], [
            'barang_id' => $context['bonusProduct']->id,
            'nama_barang' => $context['bonusProduct']->nama_barang,
            'qty' => 1,
            'jenis' => 'pcs',
            'harga_jual' => 10,
            'disc_rp' => 0,
            'disc_1' => 0,
            'disc_2' => 0,
        ]],
        'bonus' => [[
            'barang_id' => $context['bonusProduct']->id,
            'nama_barang' => $context['bonusProduct']->nama_barang,
            'qty' => 2,
            'jenis' => 'pcs',
        ], [
            'barang_id' => $context['bonusProduct']->id,
            'nama_barang' => $context['bonusProduct']->nama_barang,
            'qty' => 1,
            'jenis' => 'dus',
        ]],
    ])->assertRedirect(route('penjualan_kantor.show', $sale))->assertSessionHasNoErrors();

    $sale->refresh();
    $ledger = TblPenjualankantor::firstOrFail();
    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_OFFICE_SALE)
        ->where('source_id', $sale->id)
        ->firstOrFail();
    expect($sale->items)->toHaveCount(2)
        ->and($sale->items[0]['qty'])->toBe(4)
        ->and($sale->grand_total)->toBe(512)
        ->and($context['mainProduct']->fresh()->stok_sub)->toBe(1)
        ->and($context['bonusProduct']->fresh()->stok_super_sub)->toBe(3)
        ->and($context['bonusProduct']->fresh()->qtystok)->toBe(3)
        ->and($ledger->bonus)->toHaveCount(2)
        ->and($ledger->keterangan)->toBe('Hasil edit kantor')
        ->and($balance->original_amount)->toBe(512)
        ->and($balance->paid_amount)->toBe(512)
        ->and($balance->remaining_amount)->toBe(0);
});

it('records an immediate office incentive only when the nota selects yes', function () {
    $context = officeUnitStockContext();
    SalesIncentiveSetting::current()->update([
        'office_cash_transfer_percent' => 1.25,
        'office_credit_giro_percent' => 2,
    ]);

    $this->actingAs($context['user'])
        ->get(route('penjualan_kantor.create'))
        ->assertOk()
        ->assertSee('Gunakan Insentif')
        ->assertSee('name="insentif_enabled"', false);

    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), [
        'kd_nota_beli' => 'PKN-PMD/0726-011',
        'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => $context['cash']->id,
        'insentif_enabled' => 1,
        'items' => [[
            'barang_id' => $context['mainProduct']->id,
            'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 2,
            'jenis' => 'pack',
            'harga_jual' => 150,
        ]],
    ])->assertSessionHasNoErrors();

    $sale = PenjualanKantor::firstOrFail();
    $earning = SalesIncentiveEarning::firstOrFail();
    expect($sale->insentif_enabled)->toBeTrue()
        ->and((float) $sale->insentif_rate)->toBe(1.25)
        ->and($earning->sale_channel)->toBe(SalesIncentiveEarning::CHANNEL_OFFICE)
        ->and($earning->penjualan_kantor_id)->toBe($sale->id)
        ->and($earning->penjualan_sales_id)->toBeNull()
        ->and($earning->earning_type)->toBe(SalesIncentiveEarning::TYPE_IMMEDIATE)
        ->and($earning->sales_name)->toBe($context['user']->name)
        ->and($earning->base_amount)->toBe(300)
        ->and($earning->incentive_amount)->toBe(4);

    $this->actingAs($context['user'])
        ->get(route('penjualan_kantor.show', $sale))
        ->assertOk()
        ->assertSee('Insentif Kantor')
        ->assertSee('Ya (1.25%)');

    $this->actingAs($context['user'])
        ->get(route('sales_incentive.recap', [
            'from_date' => '2026-07-28',
            'to_date' => '2026-07-28',
            'sale_channel' => SalesIncentiveEarning::CHANNEL_OFFICE,
        ]))
        ->assertOk()
        ->assertSee('Rekap Insentif Sales & Kantor', false)
        ->assertSee($sale->kd_nota_beli)
        ->assertSee($context['user']->name)
        ->assertSee('Rp 300,-')
        ->assertSee('Rp 4,-');
});

it('records office credit incentive proportionally on every pelunasan date', function () {
    $context = officeUnitStockContext();
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    SalesIncentiveSetting::current()->update([
        'office_cash_transfer_percent' => 1.25,
        'office_credit_giro_percent' => 2,
    ]);

    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), [
        'kd_nota_beli' => 'PKN-PMD/0726-012',
        'tanggal_penjualan' => '2026-07-28 10:00:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => $credit->id,
        'hari_cair_kredit' => 30,
        'insentif_enabled' => 1,
        'items' => [[
            'barang_id' => $context['mainProduct']->id,
            'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 2,
            'jenis' => 'pack',
            'harga_jual' => 150,
        ]],
    ])->assertSessionHasNoErrors();

    $sale = PenjualanKantor::firstOrFail();
    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_OFFICE_SALE)
        ->where('source_id', $sale->id)
        ->firstOrFail();
    expect($sale->insentif_enabled)->toBeTrue()
        ->and((float) $sale->insentif_rate)->toBe(2.0)
        ->and(SalesIncentiveEarning::count())->toBe(0);

    $this->actingAs($context['user'])->post(route('pelunasan.store'), [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE,
        'financial_balance_id' => $balance->id,
        'tanggal_pelunasan' => '2026-07-30 09:00:00',
        'metode_pembayaran' => 'transfer',
        'total_bayar' => 100,
    ])->assertSessionHasNoErrors();
    $this->get(route('penjualan_kantor.print_single', $sale))->assertOk()
        ->assertSee('Sebagian')->assertSee('Riwayat Pembayaran')->assertSee('30/07/2026 09:00')
        ->assertSee('Rp 100,-')->assertSee('Rp 200,-')
        ->assertSee('Diskon Rp')->assertSee('Diskon %')->assertDontSee('Informasi Pembayaran')
        ->assertSee('alt="Logo PMD"', false)->assertSee('PUTRA MANDIRI');
    $this->actingAs($context['user'])->post(route('pelunasan.store'), [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE,
        'financial_balance_id' => $balance->id,
        'tanggal_pelunasan' => '2026-07-31 10:00:00',
        'metode_pembayaran' => 'transfer',
        'pelunasan_penuh' => 1,
    ])->assertSessionHasNoErrors();

    $earnings = SalesIncentiveEarning::orderBy('earned_at')->get();
    expect($earnings)->toHaveCount(2)
        ->and($earnings[0]->sale_channel)->toBe(SalesIncentiveEarning::CHANNEL_OFFICE)
        ->and($earnings[0]->base_amount)->toBe(100)
        ->and($earnings[0]->incentive_amount)->toBe(2)
        ->and($earnings[0]->earned_at->toDateString())->toBe('2026-07-30')
        ->and($earnings[1]->base_amount)->toBe(200)
        ->and($earnings[1]->incentive_amount)->toBe(4)
        ->and($earnings[1]->earned_at->toDateString())->toBe('2026-07-31')
        ->and($earnings->sum('incentive_amount'))->toBe(6)
        ->and(Pelunasan::where('metode', Pelunasan::METHOD_PAYMENT)->count())->toBe(2);
});
it('recalculates the office incentive when the latest settlement is corrected', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-02 10:00:00', 'Asia/Makassar'));
    $context = officeUnitStockContext();
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    SalesIncentiveSetting::current()->update(['office_credit_giro_percent' => 2]);
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), [
        'kd_nota_beli' => 'PKN-PMD/0127-0912', 'tanggal_penjualan' => '2027-01-02 02:00:00',
        'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $credit->id, 'hari_cair_kredit' => 30,
        'insentif_enabled' => 1, 'items' => [['barang_id' => $context['mainProduct']->id,
            'nama_barang' => $context['mainProduct']->nama_barang, 'qty' => 2, 'jenis' => 'pack', 'harga_jual' => 150]],
    ])->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_OFFICE_SALE)->where('source_id', $sale->id)->firstOrFail();
    $this->post(route('pelunasan.store'), ['jenis' => 'piutang', 'financial_balance_id' => $balance->id,
        'tanggal_pelunasan' => '2027-01-02 02:00:00', 'metode_pembayaran' => 'transfer', 'total_bayar' => 100])->assertSessionHasNoErrors();
    $payment = Pelunasan::where('financial_balance_id', $balance->id)->firstOrFail();
    expect(SalesIncentiveEarning::where('pelunasan_id', $payment->id)->firstOrFail()->incentive_amount)->toBe(2);
    app(\App\Services\PaymentCorrectionService::class)->correctSettlement($payment->id,
        ['tanggal_pelunasan' => '2027-01-02 10:00:00', 'total_bayar' => 150, 'metode_pembayaran' => 'transfer'], $context['user']);
    expect(SalesIncentiveEarning::where('pelunasan_id', $payment->id)->firstOrFail()->incentive_amount)->toBe(3)
        ->and($balance->fresh()->remaining_amount)->toBe(150);
});

it('reopens a fully paid office invoice and removes its incentive value when payment is corrected to zero', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-02 10:00:00', 'Asia/Makassar'));
    $context = officeUnitStockContext();
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    SalesIncentiveSetting::current()->update(['office_credit_giro_percent' => 2]);
    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), [
        'kd_nota_beli' => 'PKN-PMD/0127-0913', 'tanggal_penjualan' => '2027-01-02 02:00:00',
        'outlet_id' => $context['outlet']->id, 'jenis_pembayaran_id' => $credit->id, 'hari_cair_kredit' => 30,
        'insentif_enabled' => 1, 'items' => [['barang_id' => $context['mainProduct']->id,
            'nama_barang' => $context['mainProduct']->nama_barang, 'qty' => 2, 'jenis' => 'pack', 'harga_jual' => 150]],
    ])->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_OFFICE_SALE)->where('source_id', $sale->id)->firstOrFail();
    $this->post(route('pelunasan.store'), ['jenis' => 'piutang', 'financial_balance_id' => $balance->id,
        'tanggal_pelunasan' => '2027-01-02 02:00:00', 'metode_pembayaran' => 'transfer', 'total_bayar' => 300])->assertSessionHasNoErrors();
    $payment = Pelunasan::where('financial_balance_id', $balance->id)->firstOrFail();
    expect($sale->tblPenjualankantor->fresh()->sts_lunas)->toBeTruthy();
    app(\App\Services\PaymentCorrectionService::class)->correctSettlement($payment->id,
        ['tanggal_pelunasan' => '2027-01-02 10:00:00', 'total_bayar' => 0, 'metode_pembayaran' => 'transfer'], $context['user']);
    expect($balance->fresh()->remaining_amount)->toBe(300)
        ->and($sale->tblPenjualankantor->fresh()->sts_lunas)->toBeFalsy()
        ->and(SalesIncentiveEarning::where('pelunasan_id', $payment->id)->sum('incentive_amount'))->toEqual(0);
});

it('uses an optional manual nota code for office sales and falls back to the generated code when blank', function () {
    $context = officeUnitStockContext();
    $payload = [
        'kd_nota_beli' => 'PKN-PMD/1026-901',
        'tanggal_penjualan' => '2026-10-24 10:00:00',
        'outlet_id' => $context['outlet']->id,
        'jenis_pembayaran_id' => $context['cash']->id,
        'items' => [[
            'barang_id' => $context['mainProduct']->id,
            'nama_barang' => $context['mainProduct']->nama_barang,
            'qty' => 1,
            'jenis' => 'pack',
            'harga_jual' => 150,
        ]],
    ];

    $createResponse = $this->actingAs($context['user'])
        ->get(route('penjualan_kantor.create'))
        ->assertOk()
        ->assertSee('name="kode_nota_manual"', false);
    preg_match('/name="kd_nota_beli"[^>]*value="([^"]+)"/', $createResponse->getContent(), $generatedCodeMatch);
    $generatedCode = html_entity_decode($generatedCodeMatch[1] ?? '', ENT_QUOTES);
    expect($generatedCode)->not->toBe('');
    $payload['kd_nota_beli'] = $generatedCode;

    $this->actingAs($context['user'])
        ->from(route('penjualan_kantor.create'))
        ->post(route('penjualan_kantor.store'), $payload + [
            'kode_nota_manual' => str_repeat('X', 256),
        ])
        ->assertSessionHasErrors('kode_nota_manual');
    expect(PenjualanKantor::count())->toBe(0);

    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload + [
        'kode_nota_manual' => '  OUTLET-INV-77  ',
    ])->assertSessionHasNoErrors();

    expect(PenjualanKantor::firstOrFail()->kd_nota_beli)->toBe('OUTLET-INV-77')
        ->and(TblPenjualankantor::firstOrFail()->kd_nota_beli)->toBe('OUTLET-INV-77');
    $stockAfterFirstSale = $context['mainProduct']->fresh()->stok_sub;

    $this->actingAs($context['user'])
        ->from(route('penjualan_kantor.create'))
        ->post(route('penjualan_kantor.store'), array_replace($payload, [
            'kode_nota_manual' => ' OUTLET-INV-77 ',
        ]))
        ->assertSessionHasErrors('kode_nota_manual');

    expect(PenjualanKantor::count())->toBe(1)
        ->and($context['mainProduct']->fresh()->stok_sub)->toBe($stockAfterFirstSale);

    $this->actingAs($context['user'])->post(route('penjualan_kantor.store'), array_replace($payload, [
        'kode_nota_manual' => '',
    ]))->assertSessionHasNoErrors();

    expect(PenjualanKantor::orderBy('id')->get()->last()->kd_nota_beli)->toBe($generatedCode);
});
