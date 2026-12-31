<?php

use App\Models\Barang;
use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\Karyawan;
use App\Models\Outlet;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\Pelunasan;
use App\Models\PotongNota;
use App\Models\ReturBarang;
use App\Models\ReturBarangProcess;
use App\Models\ReturStock;
use App\Models\Satuan;
use App\Models\StatusOutlet;
use App\Models\StatusKaryawan;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Models\TblBelibarang;
use App\Models\TblPenjualankantor;
use App\Models\User;
use App\Models\Wilayah;

function returBarangOfficeContext(): array
{
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar Retur']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Grosir Retur']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Retur Kantor',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $wilayah->id,
        'no_telp' => '08123450000',
    ]);
    $satuan = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $barang = Barang::create([
        'nama_barang' => 'Barang Retur Kantor',
        'id_satuan' => $satuan->id,
        'qtystok' => 5,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 50000,
        'harga_jual_dus' => 100000,
        'grand_total' => 250000,
    ]);
    $sale = PenjualanKantor::create([
        'kd_nota_beli' => 'PKN-PMD/0726-9001',
        'tanggal_penjualan' => '2026-07-21 09:00:00',
        'outlet_id' => $outlet->id,
        'grand_total' => 200000,
        'items' => [[
            'nama_barang' => $barang->nama_barang,
            'qty' => 2,
            'jenis' => 'dus',
            'harga_jual' => 100000,
            'disc_rp' => 0,
            'disc_1' => 0,
            'disc_2' => 0,
        ]],
    ]);
    TblPenjualankantor::create([
        'kd_nota_beli' => $sale->kd_nota_beli,
        'nama_user' => $user->name,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id,
        'diskon_potongan' => 0,
    ]);

    return compact('user', 'outlet', 'barang', 'sale');
}


function officeReturnPayload(array $context, int $qty = 2): array
{
    return [
        'source_type' => 'kantor',
        'source_id' => $context['sale']->id,
        'outlet_id' => $context['outlet']->id,
        'tanggal_retur' => '2026-07-21 10:00:00',
        'catatan' => 'Retur fisik kantor',
        'items' => [[
            'source_key' => 'kantor:0',
            'barang_id' => $context['barang']->id,
            'qty' => $qty,
            'jenis' => 'dus',
            'harga_satuan' => 100000,
            'kondisi' => 'baik',
            'alasan' => 'Barang tidak sesuai pesanan',
        ]],
    ];
}

it('rejects an unavailable custom return unit without creating return stock', function () {
    config()->set('features.custom_units', true);
    $context = returBarangOfficeContext();
    $context['barang']->satuan->update(['custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => null, 'nama_pcs' => null]);
    $payload = officeReturnPayload($context);
    $payload['items'][0]['jenis'] = 'pack';
    $this->actingAs($context['user'])->post(route('retur_barang.store'), $payload)->assertSessionHasErrors('items.0.jenis');
    expect(ReturBarang::count())->toBe(0)->and(ReturStock::count())->toBe(0);
});

it('stores the custom unit label for a return', function () {
    config()->set('features.custom_units', true);
    $context = returBarangOfficeContext();
    $context['barang']->satuan->update(['custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => null, 'nama_pcs' => null]);
    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context))->assertSessionHasNoErrors();
    $retur = ReturBarang::with('items')->firstOrFail();
    expect($retur->items->first()->nama_satuan)->toBe('Karung');
    $this->get(route('retur_barang.show', $retur))->assertOk()->assertSee('Karung');
    $this->get(route('retur_barang.print_single', $retur))->assertOk()->assertSee('alt="Logo PMD"', false)->assertSee('PUTRA MANDIRI');
    $this->get(route('retur_barang.stock'))->assertOk()->assertSee('Karung');
    $this->get(route('retur_barang.distributor.create'))->assertOk()->assertSee('Karung');
});

it('shows and processes warehouse return stock for each supported unit without changing main stock again', function (string $unit, string $column, bool $custom) {
    $context = returBarangOfficeContext();
    if ($custom) {
        config()->set('features.custom_units', true);
        $context['barang']->satuan->update(['custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => 'Buah']);
    }
    $context['barang']->update(['qtystok' => 5, 'stok_sub' => 5, 'stok_super_sub' => 5]);
    $this->actingAs($context['user'])->post(route('barang.send_to_retur_stock'), [
        'barang_id' => $context['barang']->id, 'qty' => 2, 'jenis' => $unit, 'tanggal_retur' => '2026-07-21 10:00:00',
    ])->assertSessionHasNoErrors();
    $stock = ReturStock::firstOrFail();
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Gudang Test', 'no_telp' => '081234']);
    $this->get(route('retur_barang.distributor.create'))->assertOk()->assertSee($stock->kode_retur);
    $this->post(route('retur_barang.distributor.store'), [
        'distributor_id' => $supplier->id, 'tanggal_proses' => '2026-07-21 12:00:00',
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 1, 'harga_satuan' => 1000]],
    ])->assertSessionHasNoErrors();
    expect($stock->fresh()->qty_sisa)->toBe(1)
        ->and((int) $context['barang']->fresh()->{$column})->toBe(3)
        ->and(ReturBarangProcess::where('process_type', ReturBarangProcess::TYPE_DISTRIBUTOR)->count())->toBe(1);
})->with([
    ['dus', 'qtystok', false], ['pack', 'stok_sub', false], ['pcs', 'stok_super_sub', false],
    ['dus', 'qtystok', true], ['pack', 'stok_sub', true], ['pcs', 'stok_super_sub', true],
]);

it('rejects a distributor quantity exceeding warehouse return stock without consuming it', function () {
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('barang.send_to_retur_stock'), [
        'barang_id' => $context['barang']->id, 'qty' => 1, 'jenis' => 'dus', 'tanggal_retur' => '2026-07-21 10:00:00',
    ])->assertSessionHasNoErrors();
    $stock = ReturStock::firstOrFail();
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Batas Test', 'no_telp' => '081234']);
    $this->post(route('retur_barang.distributor.store'), [
        'distributor_id' => $supplier->id, 'tanggal_proses' => '2026-07-21 12:00:00',
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 2, 'harga_satuan' => 1000]],
    ])->assertSessionHasErrors('items.0.qty');
    expect($stock->fresh()->qty_sisa)->toBe(1)
        ->and((int) $context['barang']->fresh()->qtystok)->toBe(4)
        ->and(ReturBarangProcess::count())->toBe(0);
});

it('finds warehouse distributor returns in the recap and shows each process item and claim link', function () {
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('barang.send_to_retur_stock'), [
        'barang_id' => $context['barang']->id, 'qty' => 2, 'jenis' => 'dus', 'tanggal_retur' => '2026-07-21 10:00:00',
    ])->assertSessionHasNoErrors();
    $retur = ReturBarang::firstOrFail();
    $stock = ReturStock::firstOrFail();
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Klaim Gudang', 'no_telp' => '081234']);
    foreach ([1000, 2000] as $price) {
        $this->post(route('retur_barang.distributor.store'), [
            'distributor_id' => $supplier->id, 'tanggal_proses' => '2026-07-21 12:00:00',
            'items' => [['retur_stock_id' => $stock->id, 'qty' => 1, 'harga_satuan' => $price]],
        ])->assertSessionHasNoErrors();
    }
    $processes = ReturBarangProcess::orderBy('id')->get();
    $this->get(route('retur_barang.index', ['source_type' => 'distributor']))
        ->assertOk()->assertSee($retur->kode_retur);
    $this->get(route('retur_barang.index', ['search' => $processes[0]->kode_proses]))
        ->assertOk()->assertSee($retur->kode_retur);
    $response = $this->get(route('retur_barang.show', $retur))->assertOk()
        ->assertSee('Supplier Klaim Gudang')->assertSee('Barang Retur Kantor')
        ->assertSee('Nilai Klaim Supplier')->assertSee('Menunggu Potong Nota Supplier')
        ->assertSee('Rp 1.000,-')->assertSee('Rp 2.000,-');
    foreach ($processes as $process) {
        $response->assertSee(route('potong_nota.distributor', ['retur_barang_process_id' => $process->id]), false);
    }
    expect($stock->fresh()->qty_sisa)->toBe(0)->and((int) $context['barang']->fresh()->qtystok)->toBe(3);
});

it('applies a warehouse distributor return to the matching supplier payable without changing stock again', function () {
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('barang.send_to_retur_stock'), [
        'barang_id' => $context['barang']->id, 'qty' => 1, 'jenis' => 'dus', 'tanggal_retur' => '2026-07-21 10:00:00',
    ])->assertSessionHasNoErrors();
    $stock = ReturStock::firstOrFail();
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Utang Gudang', 'no_telp' => '081234']);
    $this->post(route('retur_barang.distributor.store'), [
        'distributor_id' => $supplier->id, 'tanggal_proses' => '2026-07-21 12:00:00',
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 1, 'harga_satuan' => 50000]],
    ])->assertSessionHasNoErrors();
    $process = ReturBarangProcess::firstOrFail();
    $purchase = TblBelibarang::create([
        'kd_nota_p' => 'PB-PMD/0726-9902', 'user_id' => $context['user']->id, 'nama_user' => $context['user']->name,
        'distributor_id' => $supplier->id, 'nama_distributor' => $supplier->nama_distributor,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id,
        'total_bayar' => 200000, 'sts_lunas' => false, 'sts_batal' => false,
    ]);
    app(\App\FinancialBalanceService::class)->syncPurchase($purchase);
    $balance = FinancialBalance::where('account_type', FinancialBalance::TYPE_PAYABLE)->firstOrFail();
    $this->get(route('potong_nota.distributor', ['retur_barang_process_id' => $process->id]))
        ->assertOk()->assertSee('PB-PMD/0726-9902')->assertSee($process->kode_proses);
    $this->post(route('potong_nota.distributor.store'), [
        'retur_barang_process_id' => $process->id, 'financial_balance_id' => $balance->id,
        'tanggal_potong_nota' => '2026-07-21 13:00:00',
        'items' => [['retur_barang_process_item_id' => $process->items()->firstOrFail()->id, 'qty' => 1]],
    ])->assertSessionHasNoErrors();
    expect($balance->fresh()->deduction_amount)->toBe(50000)
        ->and($balance->fresh()->remaining_amount)->toBe(150000)
        ->and($process->fresh()->metode_finansial)->toBe('potong_nota_supplier')
        ->and($stock->fresh()->qty_sisa)->toBe(0)
        ->and((int) $context['barang']->fresh()->qtystok)->toBe(4);
});

it('shows and filters customer and distributor potong nota statuses independently in the return recap', function () {
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context))->assertSessionHasNoErrors();
    $retur = ReturBarang::firstOrFail();
    $stock = ReturStock::firstOrFail();
    $supplier = Distributor::create(['nama_distributor' => 'Status Supplier', 'no_telp' => '081234']);
    foreach ([1000, 2000] as $price) {
        $this->post(route('retur_barang.distributor.store'), [
            'distributor_id' => $supplier->id, 'tanggal_proses' => '2026-07-21 12:00:00',
            'items' => [['retur_stock_id' => $stock->id, 'qty' => 1, 'harga_satuan' => $price]],
        ])->assertSessionHasNoErrors();
    }
    $processes = ReturBarangProcess::orderBy('id')->get();
    $processes[0]->update(['metode_finansial' => 'potong_nota_supplier']);
    $this->get(route('retur_barang.index'))->assertOk()->assertSee('Status Potong Nota')
        ->assertSee('Belum')->assertSee('Selesai')
        ->assertSee('<div>Belum</div>', false)->assertSee('<div>Selesai</div>', false)
        ->assertDontSee('<small>Piutang</small>', false)
        ->assertDontSee($processes[0]->kode_proses)->assertDontSee($processes[1]->kode_proses);
    foreach (['belum', 'selesai'] as $status) {
        $this->get(route('retur_barang.index', ['potong_status' => $status]))->assertOk()
            ->assertViewHas('records', fn ($records) => $records->pluck('id')->contains($retur->id));
    }
    $this->get(route('retur_barang.index', ['potong_status' => 'sebagian']))->assertOk()
        ->assertViewHas('records', fn ($records) => !$records->pluck('id')->contains($retur->id));
    $processes[1]->update(['metode_finansial' => 'potong_nota_supplier_sebagian']);
    $this->get(route('retur_barang.index', ['potong_status' => 'sebagian']))->assertOk()->assertSee('Sebagian')
        ->assertViewHas('records', fn ($records) => $records->pluck('id')->contains($retur->id));
});

it('does not guess a financial status for legacy or unprocessed warehouse returns', function () {
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('barang.send_to_retur_stock'), [
        'barang_id' => $context['barang']->id, 'qty' => 1, 'jenis' => 'dus', 'tanggal_retur' => '2026-07-21 10:00:00',
    ])->assertSessionHasNoErrors();
    $retur = ReturBarang::firstOrFail();
    $this->get(route('retur_barang.index'))->assertOk()->assertSee('Tidak berlaku');
    $retur->update(['source_type' => 'penjualan_sales', 'status_finansial' => 'unreviewed']);
    $this->get(route('retur_barang.index'))->assertOk()->assertSee('Perlu diperiksa');
    foreach (['belum', 'sebagian', 'selesai'] as $status) {
        $this->get(route('retur_barang.index', ['potong_status' => $status]))->assertOk()
            ->assertViewHas('records', fn ($records) => !$records->pluck('id')->contains($retur->id));
    }
});

it('rejects unavailable units when transferring warehouse stock to returns', function () {
    config()->set('features.custom_units', true);
    $context = returBarangOfficeContext();
    $context['barang']->satuan->update(['custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => null, 'nama_pcs' => null]);
    $context['barang']->update(['stok_sub' => 5]);
    $this->actingAs($context['user'])->post(route('barang.send_to_retur_stock'), [
        'barang_id' => $context['barang']->id, 'qty' => 1, 'jenis' => 'pack', 'tanggal_retur' => '2026-07-21 10:00:00',
    ])->assertSessionHasErrors('jenis');
    expect($context['barang']->fresh()->stok_sub)->toBe(5)->and(ReturBarang::count())->toBe(0);
});

it('keeps legacy return unit display unchanged even if an old stored label differs', function () {
    config()->set('features.custom_units', false);
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context))->assertSessionHasNoErrors();
    $retur = ReturBarang::with('items.stock')->firstOrFail();
    $item = $retur->items->first();
    $item->update(['nama_satuan' => 'OLD-LEGACY-LABEL']);
    $item->stock->update(['nama_satuan' => 'OLD-LEGACY-LABEL']);
    config()->set('features.custom_units', true);
    $this->get(route('retur_barang.show', $retur))->assertOk()->assertDontSee('OLD-LEGACY-LABEL');
    $this->get(route('retur_barang.stock'))->assertOk()->assertDontSee('OLD-LEGACY-LABEL');
    $this->get(route('retur_barang.distributor.create'))->assertOk()->assertDontSee('OLD-LEGACY-LABEL');
});

it('preserves custom unit snapshots in the stock card when stock goes to return and back', function () {
    config()->set('features.custom_units', true);
    $context = returBarangOfficeContext();
    $context['barang']->satuan->update(['custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => null, 'nama_pcs' => null]);
    $this->actingAs($context['user'])->post(route('barang.send_to_retur_stock'), [
        'barang_id' => $context['barang']->id, 'qty' => 1, 'jenis' => 'dus', 'tanggal_retur' => '2026-07-21 10:00:00',
    ])->assertSessionHasNoErrors();
    $retur = ReturBarang::firstOrFail();
    $stock = ReturStock::firstOrFail();
    $this->post(route('retur_barang.processes.store', $retur), [
        'process_type' => ReturBarangProcess::TYPE_MAIN_STOCK, 'tanggal_proses' => '2026-07-21 11:00:00',
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 1]],
    ])->assertSessionHasNoErrors();
    $rows = app(\App\Queries\StockMovementQuery::class)->query($context['barang']->id, null, null)->get();
    $process = ReturBarangProcess::firstOrFail();
    expect($process->items()->firstOrFail()->info_barang['custom_unit_snapshot'] ?? null)->toBe('custom-v1');
    expect($process->items()->firstOrFail()->nama_satuan)->toBe('Karung');
    $returnRows = $rows->filter(fn ($row) => in_array($row->kode_nota, [$retur->kode_retur, $process->kode_proses], true));
    expect($returnRows)->toHaveCount(2);
    expect($returnRows->firstWhere('kode_nota', $retur->kode_retur)->jenis_satuan)->toBe('KARUNG');
    expect($returnRows->firstWhere('kode_nota', $process->kode_proses)->jenis_satuan)->toBe('KARUNG');
    expect($context['barang']->fresh()->qtystok)->toBe(5);
});

it('shows the saved custom unit on damaged-return detail and print', function () {
    config()->set('features.custom_units', true);
    $context = returBarangOfficeContext();
    $context['barang']->satuan->update(['custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => null, 'nama_pcs' => null]);
    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context))->assertSessionHasNoErrors();
    $retur = ReturBarang::firstOrFail();
    $stock = ReturStock::firstOrFail();
    $this->post(route('retur_barang.processes.store', $retur), [
        'process_type' => ReturBarangProcess::TYPE_DAMAGED, 'tanggal_proses' => '2026-07-21 11:00:00',
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 1]],
    ])->assertSessionHasNoErrors();
    $process = ReturBarangProcess::firstOrFail();
    $this->get(route('retur_barang.pemutihan.detail', $process))->assertOk()->assertSee('Karung');
    $this->get(route('retur_barang.pemutihan.print', ['ids' => [$process->items()->firstOrFail()->id]]))->assertOk()->assertSee('Karung');
});

function returBarangOpenRoute(array $context): TblBarangkeluar
{
    $driverStatus = StatusKaryawan::create(['nama_status_karyawan' => 'Driver Retur']);
    $salesStatus = StatusKaryawan::create(['nama_status_karyawan' => 'Sales Retur']);
    $driver = Karyawan::create(['nama_karyawan' => 'Driver Retur', 'id_status_karyawan' => $driverStatus->id, 'no_telp' => '08120001']);
    $sales = Karyawan::create(['nama_karyawan' => 'Sales Retur', 'id_status_karyawan' => $salesStatus->id, 'no_telp' => '08120002']);

    return TblBarangkeluar::create([
        'NO_NOTA_K' => 99001,
        'KD_NOTA_K' => 'BK-PMD/0726-9901',
        'ID_WILAYAH' => $context['outlet']->id_wilayah,
        'ID_ADMIN' => $context['user']->id,
        'ID_SUPIR' => $driver->id,
        'ID_SALES' => $sales->id,
        'ID_HELPER' => null,
        'TGL_TRANSAKSI' => '2026-07-21',
        'WKT_TRANSAKSI' => '08:00:00',
        'NO_PLAT' => 'DD 9901 XX',
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'INFO_BARANGKELUAR' => [],
        'BIAYA_OPERASIONAL' => [],
        'SISA_STOK' => [],
    ]);
}

it('rejects an empty sales-return price without creating return stock', function () {
    $context = returBarangOfficeContext();
    $route = returBarangOpenRoute($context);
    $payload = [
        'source_type' => ReturBarang::SOURCE_SALES, 'barang_keluar_id' => $route->id,
        'outlet_id' => $context['outlet']->id, 'tanggal_retur' => '2026-07-21 13:00:00',
        'items' => [['barang_id' => $context['barang']->id, 'qty' => 1, 'jenis' => 'dus',
            'harga_satuan' => '', 'kondisi' => 'baik', 'alasan' => 'Retur outlet']],
    ];
    $this->actingAs($context['user'])->from(route('retur_barang.barang_keluar.create'))
        ->post(route('retur_barang.store'), $payload)->assertSessionHasErrors('items.0.harga_satuan');
    expect(ReturBarang::count())->toBe(0)->and(ReturStock::count())->toBe(0);
});

it('rejects an empty office-return price without creating return stock', function () {
    $context = returBarangOfficeContext();
    $payload = officeReturnPayload($context);
    $payload['items'][0]['harga_satuan'] = '';
    $this->actingAs($context['user'])->from(route('retur_barang.kantor.create'))
        ->post(route('retur_barang.store'), $payload)->assertSessionHasErrors('items.0.harga_satuan');
    expect(ReturBarang::count())->toBe(0)->and(ReturStock::count())->toBe(0);
});

it('rejects an empty distributor claim price without consuming return stock', function () {
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context))->assertSessionHasNoErrors();
    $stock = ReturStock::firstOrFail();
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Test Kosong', 'no_telp' => '081234']);
    $this->from(route('retur_barang.distributor.create'))->post(route('retur_barang.distributor.store'), [
        'distributor_id' => $supplier->id, 'tanggal_proses' => '2026-07-21 12:00:00',
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 1, 'harga_satuan' => '']],
    ])->assertSessionHasErrors('items');
    expect($stock->fresh()->qty_sisa)->toBe(2)->and(ReturBarangProcess::count())->toBe(0);
});

it('requires an open barang keluar and a same-wilayah outlet for sales returns', function () {
    $context = returBarangOfficeContext();
    $route = returBarangOpenRoute($context);
    $this->actingAs($context['user'])
        ->get(route('retur_barang.route_options', ['q' => 'BK-PMD/0726-9901']))
        ->assertOk()
        ->assertJsonFragment(['text' => 'BK-PMD/0726-9901 | - | Makassar Retur']);
    $payload = [
        'source_type' => ReturBarang::SOURCE_SALES,
        'barang_keluar_id' => $route->id,
        'outlet_id' => $context['outlet']->id,
        'tanggal_retur' => '2026-07-21 13:00:00',
        'items' => [[
            'barang_id' => $context['barang']->id,
            'qty' => 3,
            'jenis' => 'dus',
            'harga_satuan' => 100000,
            'kondisi' => 'baik',
            'alasan' => 'Retur outlet',
        ]],
    ];

    $this->actingAs($context['user'])
        ->get(route('retur_barang.barang_keluar.create'))
        ->assertOk()
        ->assertSee('id="barangKeluarId"', false);

    $this->actingAs($context['user'])
        ->post(route('retur_barang.store'), $payload)
        ->assertSessionHasNoErrors();

    $retur = ReturBarang::firstOrFail();
    expect($retur->barang_keluar_id)->toBe($route->id)
        ->and($retur->items()->firstOrFail()->barang_id)->toBe($context['barang']->id);

    $otherRegion = Wilayah::create(['nama_wilayah' => 'Parepare Retur']);
    $otherOutlet = Outlet::create([
        'nama_outlet' => 'Outlet Beda Wilayah',
        'id_status_outlet' => $context['outlet']->id_status_outlet,
        'id_wilayah' => $otherRegion->id,
        'no_telp' => '08123459999',
    ]);
    $this->actingAs($context['user'])
        ->get(route('retur_barang.party_options', ['source' => 'sales', 'barang_keluar_id' => $route->id]))
        ->assertOk()
        ->assertJsonFragment(['id' => (string) $context['outlet']->id, 'text' => $context['outlet']->nama_outlet])
        ->assertJsonMissing(['id' => (string) $otherOutlet->id, 'text' => $otherOutlet->nama_outlet]);
    $crossRegionPayload = $payload;
    $crossRegionPayload['outlet_id'] = $otherOutlet->id;
    $this->actingAs($context['user'])
        ->from(route('retur_barang.barang_keluar.create'))
        ->post(route('retur_barang.store'), $crossRegionPayload)
        ->assertSessionHasErrors('outlet_id');

    $route->update(['CLOSING' => TblBarangkeluar::STATUS_SUDAH_CLOSING]);
    $payload['barang_keluar_id'] = $route->id;
    $this->actingAs($context['user'])
        ->from(route('retur_barang.barang_keluar.create'))
        ->post(route('retur_barang.store'), $payload)
        ->assertSessionHasErrors('barang_keluar_id');

    expect(ReturBarang::count())->toBe(1);
});

it('receives an office sale return into return stock and waits for potong nota', function () {
    $context = returBarangOfficeContext();
    app(\App\FinancialBalanceService::class)->syncOfficeSale($context['sale']);

    $response = $this->actingAs($context['user'])
        ->post(route('retur_barang.store'), officeReturnPayload($context));

    $retur = ReturBarang::with(['items.stock'])->firstOrFail();
    $response->assertRedirect(route('retur_barang.show', $retur));

    expect($retur->source_type)->toBe(ReturBarang::SOURCE_KANTOR)
        ->and($retur->penjualan_kantor_id)->toBeNull()
        ->and($retur->nilai_potong_nota)->toBe(0)
        ->and($retur->status_finansial)->toBe('menunggu_potong_nota')
        ->and($retur->items)->toHaveCount(1)
        ->and($retur->items->first()->stock->qty_diterima)->toBe(2)
        ->and($retur->items->first()->stock->qty_sisa)->toBe(2)
        ->and($retur->items->first()->nilai_retur)->toBe(200000)
        ->and($context['barang']->fresh()->qtystok)->toBe(5);

    $this->actingAs($context['user'])
        ->get(route('potong_nota.kantor'))
        ->assertOk()
        ->assertSee('Potong Nota Penjualan Kantor')
        ->assertSee("ajax: ajax('returns')", false);

    $this->actingAs($context['user'])
        ->getJson(route('potong_nota.selection_options', [
            'source' => 'kantor',
            'resource' => 'returns',
            'q' => $retur->kode_retur,
        ]))
        ->assertOk()
        ->assertJsonPath('results.0.id', (string) $retur->id)
        ->assertJsonPath('results.0.text', $retur->kode_retur.' | '.$context['outlet']->nama_outlet);
});

it('applies a customer potong nota to piutang and records it in pelunasan', function () {
    $context = returBarangOfficeContext();
    app(\App\FinancialBalanceService::class)->syncOfficeSale($context['sale']);
    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context));
    $retur = ReturBarang::with('items.stock')->firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('potong_nota.kantor', ['retur_barang_id' => $retur->id]))
        ->assertOk()
        ->assertSee($context['sale']->kd_nota_beli)
        ->assertSee('Nilai Potong (Rp)')
        ->assertDontSee('Qty Potong');

    $balance = FinancialBalance::firstOrFail();
    $item = $retur->items->first();
    $this->actingAs($context['user'])->post(route('potong_nota.customer.store'), [
        'source_type' => ReturBarang::SOURCE_KANTOR,
        'retur_barang_id' => $retur->id,
        'financial_balance_id' => $balance->id,
        'tanggal_potong_nota' => '2026-07-21 11:00:00',
        'items' => [['retur_barang_item_id' => $item->id, 'nilai_potong' => 75000]],
    ])->assertSessionHasNoErrors();

    expect(PotongNota::count())->toBe(1)
        ->and(Pelunasan::where('metode', Pelunasan::METHOD_POTONG_NOTA)->count())->toBe(1)
        ->and($balance->fresh()->deduction_amount)->toBe(75000)
        ->and($balance->fresh()->remaining_amount)->toBe(125000)
        ->and($balance->fresh()->status)->toBe(FinancialBalance::STATUS_PARTIAL)
        ->and($retur->fresh()->nilai_potong_nota)->toBe(75000)
        ->and($retur->fresh()->status_finansial)->toBe('sebagian')
        ->and($item->potongNotaItems()->firstOrFail()->qty)->toBe(0)
        ->and($item->potongNotaItems()->firstOrFail()->unit_amount)->toBe(100000)
        ->and($item->potongNotaItems()->firstOrFail()->total_amount)->toBe(75000)
        ->and($item->stock->fresh()->qty_sisa)->toBe(2);

    $this->actingAs($context['user'])->post(route('pelunasan.store'), [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE,
        'financial_balance_id' => $balance->id,
        'tanggal_pelunasan' => '2026-07-21 12:00:00',
        'metode_pembayaran' => 'transfer',
        'pelunasan_penuh' => 1,
    ])->assertSessionHasNoErrors();

    expect($balance->fresh()->status)->toBe(FinancialBalance::STATUS_PAID)
        ->and($balance->fresh()->remaining_amount)->toBe(0)
        ->and(Pelunasan::count())->toBe(2)
        ->and(Pelunasan::where('metode', Pelunasan::METHOD_PAYMENT)->count())->toBe(1)
        ->and($context['sale']->tblPenjualankantor->fresh()->sts_lunas)->toBeTrue();
});

it('opens separate input pages for kantor barang keluar and distributor', function () {
    $context = returBarangOfficeContext();

    $this->actingAs($context['user'])
        ->get(route('retur_barang.kantor.create', ['source_id' => $context['sale']->id]))
        ->assertOk()
        ->assertSee('Input Retur Penjualan Kantor');

    $this->actingAs($context['user'])
        ->get(route('retur_barang.barang_keluar.create'))
        ->assertOk()
        ->assertSee('Input Retur Barang Keluar');

    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context));
    $retur = ReturBarang::firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('retur_barang.distributor.create', ['retur_barang_id' => $retur->id]))
        ->assertOk()
        ->assertSee('Input Retur Distributor')
        ->assertSee($retur->kode_retur);
});

it('renders searchable outlet and distributor selectors on return input pages', function () {
    $context = returBarangOfficeContext();
    $distributor = Distributor::create(['nama_distributor' => 'Distributor Retur Dropdown', 'no_telp' => '08123450001']);

    $this->actingAs($context['user'])
        ->get(route('retur_barang.kantor.create', ['source_id' => $context['sale']->id]))
        ->assertOk()
        ->assertSee("outletSelect.select2({", false);

    $this->actingAs($context['user'])
        ->get(route('retur_barang.barang_keluar.create'))
        ->assertOk()
        ->assertSee("outletSelect.select2({", false);

    $this->actingAs($context['user'])
        ->withSession(['_old_input' => ['distributor_id' => $distributor->id]])
        ->get(route('retur_barang.distributor.create'))
        ->assertOk()
        ->assertSee($distributor->nama_distributor)
        ->assertSee('vendor/select2/js/select2.min.js')
        ->assertSee("$('#distributorId').select2(", false);
});

it('processes return stock to main stock and then to a distributor', function () {
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context));
    $retur = ReturBarang::firstOrFail();
    $stock = ReturStock::firstOrFail();

    $this->actingAs($context['user'])->post(route('retur_barang.processes.store', $retur), [
        'process_type' => ReturBarangProcess::TYPE_MAIN_STOCK,
        'tanggal_proses' => '2026-07-21 11:00:00',
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 1]],
    ])->assertRedirect(route('retur_barang.show', $retur));

    expect($context['barang']->fresh()->qtystok)->toBe(6)
        ->and($stock->fresh()->qty_sisa)->toBe(1)
        ->and($retur->fresh()->status)->toBe(ReturBarang::STATUS_PARTIAL);

    $distributor = Distributor::create(['nama_distributor' => 'Distributor Retur', 'no_telp' => '08123']);
    $this->actingAs($context['user'])->post(route('retur_barang.distributor.store'), [
        'retur_barang_id' => $retur->id,
        'tanggal_proses' => '2026-07-21 12:00:00',
        'distributor_id' => $distributor->id,
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 1, 'harga_satuan' => 80000]],
    ])->assertRedirect(route('retur_barang.show', $retur));

    $supplierProcess = ReturBarangProcess::where('process_type', ReturBarangProcess::TYPE_DISTRIBUTOR)->firstOrFail();
    expect($stock->fresh()->qty_sisa)->toBe(0)
        ->and($retur->fresh()->status)->toBe(ReturBarang::STATUS_COMPLETED)
        ->and($supplierProcess->distributor_id)->toBe($distributor->id)
        ->and($supplierProcess->metode_finansial)->toBe('menunggu_potong_nota_supplier')
        ->and($supplierProcess->nilai_transaksi)->toBe(80000);

    $this->actingAs($context['user'])
        ->get(route('potong_nota.distributor', ['retur_barang_process_id' => $supplierProcess->id]))
        ->assertOk()
        ->assertSee('Potong Nota Distributor')
        ->assertSee($supplierProcess->kode_proses);
});

it('applies distributor potong nota to an open barang masuk payable', function () {
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context));
    $retur = ReturBarang::firstOrFail();
    $stock = ReturStock::firstOrFail();
    $distributor = Distributor::create(['nama_distributor' => 'Supplier Potong Nota', 'no_telp' => '081234']);

    $this->actingAs($context['user'])->post(route('retur_barang.distributor.store'), [
        'retur_barang_id' => $retur->id,
        'tanggal_proses' => '2026-07-21 12:00:00',
        'distributor_id' => $distributor->id,
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 1, 'harga_satuan' => 80000]],
    ])->assertSessionHasNoErrors();
    $process = ReturBarangProcess::where('process_type', ReturBarangProcess::TYPE_DISTRIBUTOR)->firstOrFail();

    $purchase = TblBelibarang::create([
        'kd_nota_p' => 'PB-PMD/0726-9901',
        'user_id' => $context['user']->id,
        'nama_user' => $context['user']->name,
        'distributor_id' => $distributor->id,
        'nama_distributor' => $distributor->nama_distributor,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id,
        'total_bayar' => 200000,
        'sts_lunas' => false,
        'sts_batal' => false,
    ]);
    app(\App\FinancialBalanceService::class)->syncPurchase($purchase);

    $this->actingAs($context['user'])
        ->get(route('potong_nota.distributor', ['retur_barang_process_id' => $process->id]))
        ->assertOk()
        ->assertSee('PB-PMD/0726-9901');
    $balance = FinancialBalance::where('account_type', FinancialBalance::TYPE_PAYABLE)->firstOrFail();
    $processItem = $process->items()->firstOrFail();

    $this->actingAs($context['user'])->post(route('potong_nota.distributor.store'), [
        'retur_barang_process_id' => $process->id,
        'financial_balance_id' => $balance->id,
        'tanggal_potong_nota' => '2026-07-21 13:00:00',
        'items' => [['retur_barang_process_item_id' => $processItem->id, 'qty' => 1]],
    ])->assertSessionHasNoErrors();

    expect($balance->fresh()->deduction_amount)->toBe(80000)
        ->and($balance->fresh()->remaining_amount)->toBe(120000)
        ->and($process->fresh()->metode_finansial)->toBe('potong_nota_supplier')
        ->and(Pelunasan::where('account_type', FinancialBalance::TYPE_PAYABLE)->where('metode', 'potong_nota')->count())->toBe(1)
        ->and($stock->fresh()->qty_sisa)->toBe(1);
});

it('receives a sales return linked to an active barang keluar route', function () {
    $context = returBarangOfficeContext();
    $route = returBarangOpenRoute($context);
    $form = $this->actingAs($context['user'])
        ->get(route('retur_barang.barang_keluar.create'))
        ->assertOk()
        ->assertSee('Informasi Retur Tanpa Nota')
        ->assertSee('name="outlet_id"', false)
        ->assertSee('name="barang_keluar_id"', false)
        ->assertSee('Terima Retur ke Retur Stok')
        ->assertDontSee('name="source_id"', false);

    $form->assertSee(route('retur_barang.store'), false);

    $this->actingAs($context['user'])
        ->post(route('retur_barang.store'), [
            'source_type' => ReturBarang::SOURCE_SALES,
            'barang_keluar_id' => $route->id,
            'outlet_id' => $context['outlet']->id,
            'tanggal_retur' => '2026-07-21 13:00:00',
            'items' => [[
            'barang_id' => $context['barang']->id,
            'qty' => 3,
            'jenis' => 'dus',
            'harga_satuan' => 100000,
            'kondisi' => 'baik',
            'alasan' => 'Retur outlet',
        ]],
        ])
        ->assertSessionHasNoErrors();

    $retur = ReturBarang::with('items.stock')->firstOrFail();
    expect($retur->source_type)->toBe(ReturBarang::SOURCE_SALES)
        ->and($retur->outlet_id)->toBe($context['outlet']->id)
        ->and($retur->penjualan_sales_id)->toBeNull()
        ->and($retur->barang_keluar_id)->toBe($route->id)
        ->and($retur->items)->toHaveCount(1)
        ->and($retur->items->first()->stock->qty_diterima)->toBe(3)
        ->and($retur->items->first()->stock->qty_sisa)->toBe(3)
        ->and($retur->status)->toBe(ReturBarang::STATUS_RECEIVED)
        ->and($context['barang']->fresh()->qtystok)->toBe(5);
});

it('rejects tukar barang as a return stock process', function () {
    $context = returBarangOfficeContext();
    $this->actingAs($context['user'])->post(route('retur_barang.store'), officeReturnPayload($context));
    $retur = ReturBarang::firstOrFail();
    $stock = ReturStock::firstOrFail();

    $this->actingAs($context['user'])
        ->from(route('retur_barang.show', $retur))
        ->post(route('retur_barang.processes.store', $retur), [
            'process_type' => 'tukar_barang',
            'tanggal_proses' => '2026-07-21 14:00:00',
            'items' => [['retur_stock_id' => $stock->id, 'qty' => 1]],
        ])
        ->assertRedirect(route('retur_barang.show', $retur))
        ->assertSessionHasErrors('process_type');

    expect($stock->fresh()->qty_sisa)->toBe(2)
        ->and(ReturBarangProcess::count())->toBe(0);
});

it('provides a process-specific sales handoff for an active resale process', function () {
    $context = returBarangOfficeContext();
    $route = returBarangOpenRoute($context);
    $payload = [
        'source_type' => ReturBarang::SOURCE_SALES,
        'barang_keluar_id' => $route->id,
        'outlet_id' => $context['outlet']->id,
        'tanggal_retur' => '2026-07-21 13:00:00',
        'items' => [[
            'barang_id' => $context['barang']->id,
            'qty' => 2,
            'jenis' => 'dus',
            'harga_satuan' => 100000,
            'kondisi' => 'baik',
            'alasan' => 'Dijual kembali',
        ]],
    ];
    $this->actingAs($context['user'])->post(route('retur_barang.store'), $payload)->assertSessionHasNoErrors();
    $retur = ReturBarang::firstOrFail();
    $stock = ReturStock::firstOrFail();
    $this->actingAs($context['user'])->post(route('retur_barang.processes.store', $retur), [
        'process_type' => ReturBarangProcess::TYPE_RESALE,
        'tanggal_proses' => '2026-07-21 14:00:00',
        'items' => [['retur_stock_id' => $stock->id, 'qty' => 2]],
    ])->assertRedirect(route('retur_barang.show', $retur));
    $process = ReturBarangProcess::firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('retur_barang.show', $retur))
        ->assertOk()
        ->assertSee('Jual ke Penjualan Sales')
        ->assertSee('retur_barang_process_id='.$process->id, false)
        ->assertSee('barang_keluar_id='.$route->id, false);
});
