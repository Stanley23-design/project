<?php

use App\Models\Barang;
use App\Models\Satuan;
use App\Models\User;
use App\Models\Wilayah;
use App\Models\Karyawan;
use App\Models\StatusKaryawan;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Models\Distributor;
use App\Models\Outlet;
use App\Models\StatusOutlet;
use App\Models\JenisPembayaran;
use App\Models\PembelianBarang;
use App\Models\PenjualanKantor;
use App\Models\TblBelibarang;
use App\Models\TblPenjualankantor;

beforeEach(function () {
    config()->set('features.custom_units', true);
});

it('returns only the selected product custom unit labels in the product search', function () {
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => null, 'custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat']);
    $product = Barang::create(['nama_barang' => 'Custom Unit Search', 'id_satuan' => $unit->id, 'qtystok' => 5, 'stok_sub' => 2, 'stok_super_sub' => 0, 'harga_modal' => 100, 'harga_jual_dus' => 200, 'grand_total' => 500]);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->getJson('/barang-keluar/search-barang?term=Custom%20Unit%20Search')
        ->assertOk()->assertJsonPath('0.id', $product->id)
        ->assertJsonPath('0.unit_options.dus.label', 'Karung')
        ->assertJsonPath('0.unit_options.pack.label', 'Ikat')
        ->assertJsonMissingPath('0.unit_options.pcs')
        ->assertJsonPath('0.stocks.dus', 5)->assertJsonPath('0.stocks.pack', 2);
});

function customDispatchFixture(): array
{
    $user = User::factory()->create(['is_admin' => true]);
    $region = Wilayah::create(['nama_wilayah' => 'Custom unit region']);
    $status = StatusKaryawan::create(['nama_status_karyawan' => 'Custom unit employee']);
    $employee = Karyawan::create(['nama_karyawan' => 'Custom employee', 'id_status_karyawan' => $status->id, 'no_telp' => '0800']);
    $unit = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => null, 'custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat']);
    $product = Barang::create(['nama_barang' => 'Custom dispatch item', 'id_satuan' => $unit->id, 'qtystok' => 5, 'stok_sub' => 2, 'stok_super_sub' => 4, 'harga_modal' => 100, 'harga_jual_dus' => 200, 'harga_jual_pack' => 20, 'harga_jual_pcs' => 2, 'grand_total' => 500]);
    return compact('user', 'region', 'employee', 'unit', 'product');
}

it('rejects a disabled unit sent directly to Barang Keluar without changing stock', function () {
    $f = customDispatchFixture();
    $this->actingAs($f['user'])->from('/barang-keluar/create')->post('/barang-keluar/store', [
        'KD_NOTA_K' => 'BK-PMD/1226-9001', 'ID_WILAYAH' => $f['region']->id,
        'ID_SUPIR' => $f['employee']->id, 'ID_SALES' => $f['employee']->id, 'NO_PLAT' => 'TEST',
        'items' => [['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pcs']],
    ])->assertSessionHasErrors('items.0.jenis');
    expect($f['product']->fresh()->stok_super_sub)->toBe(4)->and(TblBarangkeluar::count())->toBe(0);
});

it('snapshots the chosen custom label on a new Barang Keluar line', function () {
    $f = customDispatchFixture();
    $this->actingAs($f['user'])->post('/barang-keluar/store', [
        'KD_NOTA_K' => 'BK-PMD/1226-9002', 'ID_WILAYAH' => $f['region']->id,
        'ID_SUPIR' => $f['employee']->id, 'ID_SALES' => $f['employee']->id, 'NO_PLAT' => 'TEST',
        'items' => [['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack']],
    ])->assertSessionHasNoErrors();
    $line = TblBarangkeluarItem::firstOrFail();
    expect($line->JENIS)->toBe('pack')->and($line->NAMA_SATUAN)->toBe('Ikat')->and($f['product']->fresh()->stok_sub)->toBe(1);
    $f['unit']->update(['nama_pack' => 'Bundel']);
    expect($line->fresh()->NAMA_SATUAN)->toBe('Ikat');
    $record = TblBarangkeluar::firstOrFail();
    $this->get('/barang-keluar/'.$record->id.'/edit')->assertOk()->assertSee('Ikat');
    $this->put('/barang-keluar/'.$record->id, ['items' => [[
        'line_id' => $line->id, 'barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack',
    ]]])->assertSessionHasNoErrors();
    expect($line->fresh()->NAMA_SATUAN)->toBe('Ikat')->and($line->fresh()->INFO_BARANG['satuan'])->toBe('Ikat');
});

it('requires loose custom stock when increasing an existing Barang Keluar line', function () {
    $f = customDispatchFixture();
    $f['product']->update(['qtystok' => 1, 'stok_sub' => 1, 'stok_super_sub' => 0]);
    $this->actingAs($f['user'])->post('/barang-keluar/store', [
        'KD_NOTA_K' => 'BK-PMD/1226-9010', 'ID_WILAYAH' => $f['region']->id,
        'ID_SUPIR' => $f['employee']->id, 'ID_SALES' => $f['employee']->id, 'NO_PLAT' => 'TEST',
        'items' => [['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack']],
    ])->assertSessionHasNoErrors();
    $line = TblBarangkeluarItem::firstOrFail();
    $record = TblBarangkeluar::firstOrFail();
    $this->from('/barang-keluar/'.$record->id.'/edit')->put('/barang-keluar/'.$record->id, ['items' => [[
        'line_id' => $line->id, 'barang_id' => $f['product']->id, 'qty' => 2, 'jenis' => 'pack',
    ]]])->assertSessionHasErrors('items');
    expect($f['product']->fresh()->qtystok)->toBe(1)->and($f['product']->fresh()->stok_sub)->toBe(0)
        ->and($line->fresh()->QTY)->toBe(1);
});

it('rejects adding a disabled unit during Barang Keluar edit without changing stock', function () {
    $f = customDispatchFixture();
    $this->actingAs($f['user'])->post('/barang-keluar/store', [
        'KD_NOTA_K' => 'BK-PMD/1226-9003', 'ID_WILAYAH' => $f['region']->id,
        'ID_SUPIR' => $f['employee']->id, 'ID_SALES' => $f['employee']->id, 'NO_PLAT' => 'TEST',
        'items' => [['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack']],
    ])->assertSessionHasNoErrors();
    $record = TblBarangkeluar::firstOrFail();
    $line = TblBarangkeluarItem::firstOrFail();
    $this->from('/barang-keluar/'.$record->id.'/edit')->put('/barang-keluar/'.$record->id, ['items' => [
        ['line_id' => $line->id, 'barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack'],
        ['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pcs'],
    ]])->assertSessionHasErrors('items.1.jenis');
    expect($f['product']->fresh()->stok_super_sub)->toBe(4)->and($record->items()->count())->toBe(1);
});

it('restores only the selected product units after a Barang Keluar form validation error', function () {
    $f = customDispatchFixture();
    $response = $this->actingAs($f['user'])->withSession(['_old_input' => [
        'items' => [['barang_id' => $f['product']->id, 'qty' => 1, 'jenis' => 'pack']],
    ]])->get('/barang-keluar/create')->assertOk();
    $document = new DOMDocument();
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $options = $xpath->query('//tbody[@id="itemsBody"]//select[contains(@class,"item-jenis")]/option');
    $values = [];
    foreach ($options as $option) { $values[$option->getAttribute('value')] = trim($option->textContent); }
    expect($values)->toBe(['dus' => 'Karung', 'pack' => 'Ikat']);
});

it('restores product-specific units on a purchase or office sales form', function (string $url) {
    $f = customDispatchFixture();
    $response = $this->actingAs($f['user'])->withSession(['_old_input' => [
        'items' => [['barang_id' => $f['product']->id, 'nama_barang' => $f['product']->nama_barang, 'qty' => 1, 'jenis' => 'pack']],
    ]])->get($url)->assertOk();
    $document = new DOMDocument();
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $options = $xpath->query('//tbody[@id="itemsBody"]//select[contains(@class,"item-jenis")]/option');
    $values = [];
    foreach ($options as $option) { $values[$option->getAttribute('value')] = trim($option->textContent); }
    expect($values)->toBe(['dus' => 'Karung', 'pack' => 'Ikat']);
})->with(['/pembelian-barang', '/penjualan-kantor/create']);

function customPurchaseOfficePayload(array $f, string $kind): array
{
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();
    $item = ['barang_id' => $f['product']->id, 'nama_barang' => $f['product']->nama_barang, 'qty' => 1, 'jenis' => 'pack'];
    if ($kind === 'purchase') {
        $supplier = Distributor::create(['nama_distributor' => 'Custom supplier', 'no_telp' => '0800']);
        return ['kd_nota_p' => 'PB-PMD/1226-9001', 'distributor_id' => $supplier->id, 'jenis_pembayaran_id' => $cash->id,
            'items' => [$item + ['harga_beli' => 20]]];
    }
    $status = StatusOutlet::create(['nama_status_outlet' => 'Custom outlet status']);
    $outlet = Outlet::create(['nama_outlet' => 'Custom outlet', 'id_status_outlet' => $status->id, 'id_wilayah' => $f['region']->id]);
    return ['kd_nota_beli' => 'PKN-PMD/1226-9001', 'outlet_id' => $outlet->id, 'jenis_pembayaran_id' => $cash->id,
        'tanggal_penjualan' => '2026-12-01 10:00:00', 'items' => [$item + ['harga_jual' => 20]]];
}

it('rejects unavailable units in a transaction and its bonuses without changing stock', function (string $kind, string $location) {
    $f = customDispatchFixture();
    $f['product']->update(['stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, $kind);
    $bad = ['barang_id' => $f['product']->id, 'nama_barang' => $f['product']->nama_barang, 'qty' => 1, 'jenis' => 'pcs'];
    if ($location === 'item') { $payload['items'][0]['jenis'] = 'pcs'; }
    if ($location === 'item bonus') { $payload['items'][0]['bonus'] = [$bad]; }
    if ($location === 'nota bonus') { $payload['bonus'] = [$bad]; }
    $unitField = match ($location) {
        'item' => 'items.0.jenis',
        'item bonus' => 'items.0.bonus.0.jenis',
        'nota bonus' => 'bonus.0.jenis',
    };
    $this->actingAs($f['user'])->from('/')->post($kind === 'purchase' ? '/pembelian-barang/store' : '/penjualan-kantor/store', $payload)
        ->assertSessionHasErrors($unitField);
    expect($f['product']->fresh()->qtystok)->toBe(5)->and($f['product']->fresh()->stok_sub)->toBe(2)
        ->and($f['product']->fresh()->stok_super_sub)->toBe(0)->and(PembelianBarang::count())->toBe(0)->and(PenjualanKantor::count())->toBe(0);
})->with([
    ['purchase', 'item'], ['purchase', 'item bonus'], ['purchase', 'nota bonus'],
    ['office', 'item'], ['office', 'item bonus'], ['office', 'nota bonus'],
]);

it('saves custom unit names as independent item and bonus snapshots', function (string $kind) {
    $f = customDispatchFixture();
    $f['product']->update(['stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, $kind);
    $bonus = ['barang_id' => $f['product']->id, 'nama_barang' => $f['product']->nama_barang, 'qty' => 1, 'jenis' => 'dus'];
    $payload['items'][0]['bonus'] = [$bonus];
    $payload['bonus'] = [$bonus];
    $this->actingAs($f['user'])->post($kind === 'purchase' ? '/pembelian-barang/store' : '/penjualan-kantor/store', $payload)->assertSessionHasNoErrors();
    $record = $kind === 'purchase' ? PembelianBarang::firstOrFail() : PenjualanKantor::firstOrFail();
    $ledger = $kind === 'purchase' ? TblBelibarang::firstOrFail() : TblPenjualankantor::firstOrFail();
    expect($record->items[0]['nama_satuan'])->toBe('Ikat')
        ->and($record->items[0]['bonus'][0]['nama_satuan'])->toBe('Karung')
        ->and($ledger->bonus[0]['nama_satuan'])->toBe('Karung');
})->with(['purchase', 'office']);

it('uses a step-created unit in purchases, sales and saved modal snapshots', function () {
    $f = customDispatchFixture();
    $this->actingAs($f['user'])->post('/satuan/store', ['custom_units' => 1, 'conversion_mode' => 'step',
        'dus' => 1, 'nama_dus' => 'Dus', 'pack' => 2, 'nama_pack' => 'Renceng', 'pcs' => 10, 'nama_pcs' => 'Pcs'])->assertSessionHasNoErrors();
    $unit = Satuan::where('nama_pack', 'Renceng')->firstOrFail();
    $f['product']->update(['id_satuan' => $unit->id, 'qtystok' => 1, 'stok_sub' => 0, 'stok_super_sub' => 4,
        'harga_modal' => 10000, 'harga_jual_dus' => 14000, 'harga_jual_pcs' => 700]);
    $purchase = customPurchaseOfficePayload($f, 'purchase');
    $purchase['items'][0]['jenis'] = 'pcs';
    $purchase['items'][0]['harga_beli'] = 500;
    $this->post('/pembelian-barang/store', $purchase)->assertSessionHasNoErrors();
    expect($f['product']->fresh()->stok_super_sub)->toBe(5)->and($f['product']->fresh()->harga_modal)->toBe(10000);
    $office = customPurchaseOfficePayload($f, 'office');
    $office['items'][0]['jenis'] = 'pcs';
    $office['items'][0]['harga_jual'] = 700;
    $this->post('/penjualan-kantor/store', $office)->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    expect($f['product']->fresh()->stok_super_sub)->toBe(4)
        ->and($sale->items[0]['harga_modal_snapshot'])->toBe(10000)
        ->and($sale->items[0]['modal_unit_factor_snapshot'])->toBe(20);
    $f['product']->update(['harga_modal' => 20000]);
    $products = Barang::with('satuan')->whereKey($f['product']->id)->get()->keyBy('id');
    expect(app(\App\ProfitReportService::class)->partialOffice($sale->fresh(), $products)['modal_barang'])->toBe(500);
});

it('uses the changed unit for a new purchase and office sale and preserves its profit snapshot', function () {
    $f = customDispatchFixture();
    $f['product']->update(['stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 10000, 'harga_jual_dus' => 20000]);
    $new = Satuan::create(['dus' => 1, 'pack' => 4, 'pcs' => 40]);
    $this->actingAs($f['user'])->put('/barang/'.$f['product']->id, [
        'id_satuan' => $new->id, 'nama_barang' => $f['product']->nama_barang, 'qtystok' => 5,
        'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 10000, 'harga_jual_dus' => 20000,
    ])->assertSessionHasNoErrors();
    $purchase = customPurchaseOfficePayload($f, 'purchase');
    $purchase['items'][0]['harga_beli'] = 2500;
    $this->post('/pembelian-barang/store', $purchase)->assertSessionHasNoErrors();
    $office = customPurchaseOfficePayload($f, 'office');
    $office['items'][0]['harga_jual'] = 5000;
    $this->post('/penjualan-kantor/store', $office)->assertSessionHasNoErrors();
    $sale = PenjualanKantor::firstOrFail();
    expect($sale->items[0]['modal_unit_factor_snapshot'])->toBe(4)
        ->and($sale->items[0]['harga_modal_snapshot'])->toBe(10000);
    $response = $this->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('totalProfit'))->toBe(2500);
    $f['product']->update(['harga_modal' => 20000]);
    $response = $this->get(route('laporan_profit.index', ['source' => 'kantor']))->assertOk();
    expect($response->viewData('totalProfit'))->toBe(2500);
});

it('converts a complete custom two-unit purchase without changing selling prices', function () {
    $f = customDispatchFixture();
    $f['product']->update(['stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, 'purchase');
    $payload['items'][0]['qty'] = 8;
    $payload['items'][0]['harga_beli'] = 200;
    $this->actingAs($f['user'])->post('/pembelian-barang/store', $payload)->assertSessionHasNoErrors();
    $product = $f['product']->fresh();
    expect($product->qtystok)->toBe(6)->and($product->stok_sub)->toBe(0)->and($product->stok_super_sub)->toBe(0)
        ->and($product->harga_modal)->toBe(400)->and($product->harga_jual_dus)->toBe(200)->and($product->harga_jual_pack)->toBe(20);
});

it('can reverse part of a custom-unit purchase after its stock was converted', function () {
    $f = customDispatchFixture();
    $f['product']->update(['stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, 'purchase');
    $payload['items'][0]['qty'] = 8;
    $this->actingAs($f['user'])->post('/pembelian-barang/store', $payload)->assertSessionHasNoErrors();
    $record = PembelianBarang::firstOrFail();
    $payload['items'][0]['qty'] = 7;
    $this->from('/pembelian-barang/detail/'.$record->id.'/edit')->put('/pembelian-barang/detail/'.$record->id, $payload)->assertSessionHasNoErrors();
    $product = $f['product']->fresh();
    expect($product->qtystok)->toBe(5)->and($product->stok_sub)->toBe(9)->and($product->stok_super_sub)->toBe(0)
        ->and($product->harga_jual_dus)->toBe(200)->and($product->harga_jual_pack)->toBe(20);
});

it('preserves manually opened loose stock when a purchase is edited without a quantity change', function () {
    $f = customDispatchFixture();
    $f['product']->update(['qtystok' => 1, 'stok_sub' => 2, 'stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, 'purchase');
    $this->actingAs($f['user'])->post('/pembelian-barang/store', $payload)->assertSessionHasNoErrors();
    $record = PembelianBarang::firstOrFail();
    $f['product']->update(['qtystok' => 0, 'stok_sub' => 13]);
    $this->put('/pembelian-barang/detail/'.$record->id, $payload)->assertSessionHasNoErrors();
    expect($f['product']->fresh()->qtystok)->toBe(0)->and($f['product']->fresh()->stok_sub)->toBe(13);
});

it('converts returned custom units but does not open a larger unit for a later office-sale increase', function () {
    $f = customDispatchFixture();
    $f['product']->update(['qtystok' => 1, 'stok_sub' => 11, 'stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, 'office');
    $payload['items'][0]['qty'] = 3;
    $this->actingAs($f['user'])->post('/penjualan-kantor/store', $payload)->assertSessionHasNoErrors();
    $record = PenjualanKantor::firstOrFail();
    $payload['items'][0]['qty'] = 1;
    $this->put('/penjualan-kantor/detail/'.$record->id, $payload)->assertSessionHasNoErrors();
    expect($f['product']->fresh()->qtystok)->toBe(2)->and($f['product']->fresh()->stok_sub)->toBe(0);
    $payload['items'][0]['qty'] = 2;
    $this->from('/penjualan-kantor/detail/'.$record->id.'/edit')->put('/penjualan-kantor/detail/'.$record->id, $payload)->assertSessionHasErrors('items');
    expect($f['product']->fresh()->qtystok)->toBe(2)->and($f['product']->fresh()->stok_sub)->toBe(0)
        ->and($f['product']->fresh()->harga_jual_dus)->toBe(200)->and($f['product']->fresh()->harga_jual_pack)->toBe(20);
    expect($record->fresh()->items[0]['qty'])->toBe(1);
});

it('keeps saved item and bonus unit labels when master names change and an invoice is edited', function (string $kind) {
    $f = customDispatchFixture();
    $f['product']->update(['stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, $kind);
    $bonus = ['barang_id' => $f['product']->id, 'nama_barang' => $f['product']->nama_barang, 'qty' => 1, 'jenis' => 'dus'];
    $payload['items'][0]['bonus'] = [$bonus];
    $payload['bonus'] = [$bonus];
    $this->actingAs($f['user'])->post($kind === 'purchase' ? '/pembelian-barang/store' : '/penjualan-kantor/store', $payload)->assertSessionHasNoErrors();
    $record = $kind === 'purchase' ? PembelianBarang::firstOrFail() : PenjualanKantor::firstOrFail();
    $f['unit']->update(['nama_dus' => 'Box', 'nama_pack' => 'Bundel']);
    $base = $kind === 'purchase' ? '/pembelian-barang/detail/' : '/penjualan-kantor/detail/';
    $this->get($base.$record->id)->assertOk()->assertSee('Ikat')->assertSee('Karung');
    $this->get($base.$record->id.'/cetak')->assertOk()->assertSee('Ikat')->assertSee('Karung');
    $this->put($base.$record->id, $payload)->assertSessionHasNoErrors();
    $record->refresh();
    $ledger = $kind === 'purchase' ? TblBelibarang::firstOrFail() : TblPenjualankantor::firstOrFail();
    expect($record->items[0]['nama_satuan'])->toBe('Ikat')
        ->and($record->items[0]['bonus'][0]['nama_satuan'])->toBe('Karung')
        ->and($ledger->bonus[0]['nama_satuan'])->toBe('Karung');
})->with(['purchase', 'office']);

it('retains a historical unit on edit even when imported master data no longer offers it', function (string $kind) {
    $f = customDispatchFixture();
    $f['product']->update(['stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, $kind);
    $this->actingAs($f['user'])->post($kind === 'purchase' ? '/pembelian-barang/store' : '/penjualan-kantor/store', $payload)->assertSessionHasNoErrors();
    $record = $kind === 'purchase' ? PembelianBarang::firstOrFail() : PenjualanKantor::firstOrFail();
    $f['unit']->update(['nama_pack' => null]);
    $base = $kind === 'purchase' ? '/pembelian-barang/detail/' : '/penjualan-kantor/detail/';
    $response = $this->get($base.$record->id.'/edit')->assertOk();
    $document = new DOMDocument();
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $selected = $xpath->query('//tbody[@id="itemsBody"]//select[contains(@class,"item-jenis")]/option[@selected]');
    expect($selected->length)->toBe(1)->and($selected->item(0)->getAttribute('value'))->toBe('pack')
        ->and(trim($selected->item(0)->textContent))->toBe('Ikat');
})->with(['purchase', 'office']);

it('keeps the old invoice unit display when an unmarked legacy label differs', function (string $kind) {
    $f = customDispatchFixture();
    $f['product']->update(['stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, $kind);
    $this->actingAs($f['user'])->post($kind === 'purchase' ? '/pembelian-barang/store' : '/penjualan-kantor/store', $payload)->assertSessionHasNoErrors();
    $record = $kind === 'purchase' ? PembelianBarang::firstOrFail() : PenjualanKantor::firstOrFail();
    $items = $record->items;
    unset($items[0]['custom_unit_snapshot']);
    $items[0]['nama_satuan'] = 'OLD-LEGACY-LABEL';
    $record->update(['items' => $items]);
    $base = $kind === 'purchase' ? '/pembelian-barang/detail/' : '/penjualan-kantor/detail/';
    $this->get($base.$record->id)->assertOk()->assertDontSee('OLD-LEGACY-LABEL')->assertSee('PACK');
    $this->get($base.$record->id.'/cetak')->assertOk()->assertDontSee('OLD-LEGACY-LABEL')->assertSee('PACK');
    $this->put($base.$record->id, $payload)->assertSessionHasNoErrors();
    $this->get($base.$record->id)->assertOk()->assertDontSee('OLD-LEGACY-LABEL')->assertSee('PACK');
})->with(['purchase', 'office']);

it('rejects an ambiguous duplicate-unit edit without changing stock or history', function (string $kind) {
    $f = customDispatchFixture();
    $f['product']->update(['stok_super_sub' => 0]);
    $payload = customPurchaseOfficePayload($f, $kind);
    $payload['items'][] = $payload['items'][0];
    $this->actingAs($f['user'])->post($kind === 'purchase' ? '/pembelian-barang/store' : '/penjualan-kantor/store', $payload)->assertSessionHasNoErrors();
    $record = $kind === 'purchase' ? PembelianBarang::firstOrFail() : PenjualanKantor::firstOrFail();
    $items = $record->items;
    $items[1]['nama_satuan'] = 'Different historical label';
    $record->update(['items' => $items]);
    $beforeProduct = $f['product']->fresh()->only(['qtystok', 'stok_sub', 'stok_super_sub', 'harga_modal', 'harga_jual_dus', 'harga_jual_pack']);
    $base = $kind === 'purchase' ? '/pembelian-barang/detail/' : '/penjualan-kantor/detail/';
    $this->from($base.$record->id.'/edit')->put($base.$record->id, $payload)->assertSessionHasErrors();
    expect($record->fresh()->items)->toBe($items)->and($f['product']->fresh()->only(array_keys($beforeProduct)))->toBe($beforeProduct);
})->with(['purchase', 'office']);
