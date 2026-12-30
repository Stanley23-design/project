<?php

use App\Models\Barang;
use App\Models\KekuranganBarang;
use App\Models\KekuranganBarangProcess;
use App\Models\KekuranganBarangResolution;
use App\Models\Karyawan;
use App\Models\Outlet;
use App\Models\Satuan;
use App\Models\StatusKaryawan;
use App\Models\StatusOutlet;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Models\TblKelebihanbarang;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function barangKeluarTestContext(): array
{
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar']);

    $driverStatus = StatusKaryawan::create(['nama_status_karyawan' => 'driver']);
    $salesStatus = StatusKaryawan::create(['nama_status_karyawan' => 'sales']);
    $helperStatus = StatusKaryawan::create(['nama_status_karyawan' => 'helper']);

    $driver = Karyawan::create([
        'nama_karyawan' => 'Driver Test',
        'id_status_karyawan' => $driverStatus->id,
        'no_telp' => '0811111111',
    ]);
    $sales = Karyawan::create([
        'nama_karyawan' => 'Sales Test',
        'id_status_karyawan' => $salesStatus->id,
        'no_telp' => '0822222222',
    ]);
    $helper = Karyawan::create([
        'nama_karyawan' => 'Helper Test',
        'id_status_karyawan' => $helperStatus->id,
        'no_telp' => '0833333333',
    ]);

    $satuan = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $barang = Barang::create([
        'nama_barang' => 'Barang Route Test',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 5,
        'stok_super_sub' => 20,
        'harga_modal' => 1000,
        'harga_jual_dus' => 1500,
        'harga_jual_pack' => 250,
        'harga_jual_pcs' => 50,
        'grand_total' => 10000,
    ]);

    return compact('user', 'wilayah', 'driver', 'sales', 'helper', 'barang');
}

it('moves stock to barang keluar and reconciles it through closing and cancellation', function () {
    $context = barangKeluarTestContext();

    $response = $this->actingAs($context['user'])->post(route('tbl_barangkeluar.store'), [
        'KD_NOTA_K' => 'BK-PMD/0726-0001',
        'ID_WILAYAH' => $context['wilayah']->id,
        'ID_SUPIR' => $context['driver']->id,
        'ID_SALES' => $context['sales']->id,
        'ID_HELPER' => $context['helper']->id,
        'NO_PLAT' => 'DD 1234 XY',
        'CATATAN' => 'Route test',
        'items' => [[
            'barang_id' => $context['barang']->id,
            'qty' => 4,
            'jenis' => 'dus',
        ]],
        'biaya_operasional' => [[
            'komponen' => 'Solar',
            'harga' => 150000,
        ]],
    ]);

    $record = TblBarangkeluar::firstOrFail();
    $line = TblBarangkeluarItem::firstOrFail();

    $response->assertRedirect(route('tbl_barangkeluar.detail', $record->id));
    expect($context['barang']->fresh()->qtystok)->toBe(6)
        ->and($record->BIAYA_OPERASIONAL[0]['komponen'])->toBe('Solar')
        ->and($line->QTY)->toBe(4)
        ->and($line->SISA_QTY)->toBe(4);

    $kelebihan = TblKelebihanbarang::create([
        'KD_NOTA_KB' => 'KB-PMD/0726-0001',
        'KD_NOTA_K' => $record->KD_NOTA_K,
        'INFO_KELEBIHANBARANG' => [[
            'nama_barang' => 'Barang Route Test',
            'qty' => 2,
            'jenis' => 'pack',
        ]],
    ]);

    $this->actingAs($context['user'])
        ->get(route('tbl_barangkeluar.detail', $record))
        ->assertOk()
        ->assertSee('Informasi Kelebihan Barang')
        ->assertSee($kelebihan->KD_NOTA_KB)
        ->assertSee('Barang Route Test')
        ->assertSee('PACK')
        ->assertSee(route('tbl_kelebihanbarang.show', $kelebihan), false);

    $this->actingAs($context['user'])->putJson(route('tbl_barangkeluar.updateSisaStok', $record->id), [
        'sisa_stok' => [[
            'item_id' => $line->id,
            'qty' => 1,
        ]],
    ])->assertOk();

    expect($line->fresh()->SISA_QTY)->toBe(4)
        ->and($line->fresh()->PHYSICAL_QTY)->toBe(1)
        ->and($context['barang']->fresh()->qtystok)->toBe(6);

    $this->actingAs($context['user'])->post(route('kekurangan_barang.store'), [
        'barang_keluar_id' => $record->id,
        'tanggal_rekonsiliasi' => now()->format('Y-m-d H:i:s'),
        'catatan' => 'Tiga barang hilang',
        'items' => [['item_id' => $line->id, 'qty' => 3]],
    ])->assertSessionHasNoErrors();

    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.closing', $record->id), [
        'sisa_stok' => [[
            'item_id' => $line->id,
            'qty' => 1,
        ]],
    ])->assertRedirect(route('tbl_barangkeluar.detail', $record->id));

    expect($record->fresh()->CLOSING)->toBe(TblBarangkeluar::STATUS_SUDAH_CLOSING)
        ->and($context['barang']->fresh()->qtystok)->toBe(7)
        ->and($line->fresh()->RETURNED_AT)->not->toBeNull()
        ->and($record->fresh()->kekuranganBarang)->not->toBeNull()
        ->and($record->fresh()->kekuranganBarang->items->first()->shortage_qty)->toBe(3);

    $this->actingAs($context['user'])
        ->get(route('tbl_barangkeluar.detail', $record))
        ->assertOk()
        ->assertDontSee('Edit Barang Keluar')
        ->assertDontSee('Edit Sisa Stok');

    $this->actingAs($context['user'])
        ->get(route('tbl_barangkeluar.edit', $record))
        ->assertRedirect(route('tbl_barangkeluar.detail', $record->id))
        ->assertSessionHasErrors('barang_keluar');

    $this->actingAs($context['user'])
        ->put(route('tbl_barangkeluar.update', $record), [
            'items' => [[
                'line_id' => $line->id,
                'barang_id' => $context['barang']->id,
                'qty' => 5,
                'jenis' => 'dus',
            ]],
        ])
        ->assertSessionHasErrors('barang_keluar');

    $this->actingAs($context['user'])
        ->put(route('tbl_barangkeluar.updateSisaStok', $record->id), [
            'sisa_stok' => [[
                'item_id' => $line->id,
                'qty' => 0,
            ]],
        ])
        ->assertSessionHasErrors('sisa_stok');

    expect($line->fresh()->QTY)->toBe(4)
        ->and($line->fresh()->PHYSICAL_QTY)->toBe(1)
        ->and($context['barang']->fresh()->qtystok)->toBe(7);

    $shortage = $record->fresh()->kekuranganBarang;
    $this->actingAs($context['user'])
        ->get(route('tbl_barangkeluar.detail', $record))
        ->assertOk()
        ->assertSee('Informasi Kekurangan Barang')
        ->assertSee($shortage->kode_kekurangan)
        ->assertSee('QTY Kurang')
        ->assertSee('Barang Route Test')
        ->assertSee(route('kekurangan_barang.show', $shortage), false);

    $this->actingAs($context['user'])
        ->post(route('tbl_barangkeluar.batalkan', $record->id))
        ->assertRedirect(route('tbl_barangkeluar.detail', $record->id));

    expect($record->fresh()->CLOSING)->toBe(TblBarangkeluar::STATUS_DIBATALKAN)
        ->and($context['barang']->fresh()->qtystok)->toBe(10)
        ->and($record->fresh()->kekuranganBarang->status)->toBe(KekuranganBarang::STATUS_CANCELLED);
});


it('edits outgoing quantities and adds barang without physical return input', function () {
    $context = barangKeluarTestContext();

    $extraBarang = Barang::create([
        'nama_barang' => 'Barang Tambahan Route',
        'id_satuan' => $context['barang']->id_satuan,
        'qtystok' => 6,
        'stok_sub' => 8,
        'stok_super_sub' => 30,
        'harga_modal' => 2000,
        'harga_jual_dus' => 3000,
        'harga_jual_pack' => 400,
        'harga_jual_pcs' => 75,
        'grand_total' => 12000,
    ]);

    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.store'), [
        'KD_NOTA_K' => 'BK-PMD/0726-0088',
        'ID_WILAYAH' => $context['wilayah']->id,
        'ID_SUPIR' => $context['driver']->id,
        'ID_SALES' => $context['sales']->id,
        'ID_HELPER' => $context['helper']->id,
        'NO_PLAT' => 'DD 8888 XY',
        'items' => [[
            'barang_id' => $context['barang']->id,
            'qty' => 4,
            'jenis' => 'dus',
        ]],
    ])->assertSessionHasNoErrors();

    $record = TblBarangkeluar::firstOrFail();
    $line = TblBarangkeluarItem::firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('tbl_barangkeluar.edit', $record))
        ->assertOk()
        ->assertSee('Edit Barang Keluar')
        ->assertSee('QTY Keluar')
        ->assertDontSee('Fisik Kembali');

    $this->actingAs($context['user'])->put(route('tbl_barangkeluar.update', $record), [
        'items' => [[
            'line_id' => $line->id,
            'barang_id' => $context['barang']->id,
            'qty' => 5,
            'jenis' => 'dus',
        ], [
            'line_id' => '',
            'barang_id' => $extraBarang->id,
            'qty' => 2,
            'jenis' => 'pack',
        ]],
    ])->assertRedirect(route('tbl_barangkeluar.detail', $record->id));

    $lines = $record->fresh()->items()->orderBy('id')->get();
    expect($lines)->toHaveCount(2)
        ->and($lines[0]->QTY)->toBe(5)
        ->and($lines[0]->SISA_QTY)->toBe(5)
        ->and($lines[0]->PHYSICAL_QTY)->toBeNull()
        ->and($lines[1]->ID_BARANG)->toBe($extraBarang->id)
        ->and($lines[1]->QTY)->toBe(2)
        ->and($lines[1]->JENIS)->toBe('pack')
        ->and($context['barang']->fresh()->qtystok)->toBe(5)
        ->and($extraBarang->fresh()->stok_sub)->toBe(6)
        ->and($record->fresh()->INFO_BARANGKELUAR)->toHaveCount(2);
});

it('shows the grand total of every outgoing item below operational costs', function () {
    $context = barangKeluarTestContext();

    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.store'), [
        'KD_NOTA_K' => 'BK-PMD/0726-0099',
        'ID_WILAYAH' => $context['wilayah']->id,
        'ID_SUPIR' => $context['driver']->id,
        'ID_SALES' => $context['sales']->id,
        'ID_HELPER' => $context['helper']->id,
        'NO_PLAT' => 'DD 9999 XY',
        'items' => [[
            'barang_id' => $context['barang']->id,
            'qty' => 2,
            'jenis' => 'dus',
        ], [
            'barang_id' => $context['barang']->id,
            'qty' => 3,
            'jenis' => 'pack',
        ]],
        'biaya_operasional' => [[
            'komponen' => 'Solar',
            'harga' => 100000,
        ]],
    ])->assertSessionHasNoErrors();

    $record = TblBarangkeluar::firstOrFail();
    $lines = $record->items()->orderBy('id')->get();
    expect($lines)->toHaveCount(2)
        ->and($lines[0]->INFO_BARANG['harga_jual'])->toBe(1500)
        ->and($lines[0]->INFO_BARANG['total_harga'])->toBe(3000)
        ->and($lines[1]->INFO_BARANG['harga_jual'])->toBe(250)
        ->and($lines[1]->INFO_BARANG['total_harga'])->toBe(750);

    $this->actingAs($context['user'])
        ->get(route('tbl_barangkeluar.detail', $record))
        ->assertOk()
        ->assertSee('Biaya Operasional')
        ->assertSee('Grand Total Barang Keluar')
        ->assertSee('Rp 2.300,-');
});

it('resolves a closing shortage through stock return, sales, and outlet responsibility', function () {
    $context = barangKeluarTestContext();

    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.store'), [
        'KD_NOTA_K' => 'BK-PMD/0726-0003',
        'ID_WILAYAH' => $context['wilayah']->id,
        'ID_SUPIR' => $context['driver']->id,
        'ID_SALES' => $context['sales']->id,
        'ID_HELPER' => $context['helper']->id,
        'NO_PLAT' => 'DD 5555 XY',
        'items' => [[
            'barang_id' => $context['barang']->id,
            'qty' => 4,
            'jenis' => 'dus',
        ]],
    ]);

    $record = TblBarangkeluar::firstOrFail();
    $line = TblBarangkeluarItem::firstOrFail();

    $this->actingAs($context['user'])->post(route('kekurangan_barang.store'), [
        'barang_keluar_id' => $record->id,
        'tanggal_rekonsiliasi' => now()->format('Y-m-d H:i:s'),
        'catatan' => 'Tiga barang hilang',
        'items' => [['item_id' => $line->id, 'qty' => 3]],
    ])->assertSessionHasNoErrors();

    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.closing', $record), [
        'sisa_stok' => [[
            'item_id' => $line->id,
            'qty' => 1,
        ]],
    ]);

    $shortage = $record->fresh()->kekuranganBarang;
    $shortageItem = $shortage->items->first();

    $this->actingAs($context['user'])->post(route('kekurangan_barang.resolutions.store', $shortage), [
        'item_id' => $shortageItem->id,
        'resolution_type' => KekuranganBarangResolution::TYPE_RETURN_STOCK,
        'qty' => 1,
        'catatan' => 'Barang ditemukan di kendaraan',
    ])->assertRedirect();

    expect($context['barang']->fresh()->qtystok)->toBe(8)
        ->and($shortageItem->fresh()->resolved_qty)->toBe(1)
        ->and($shortage->fresh()->status)->toBe(KekuranganBarang::STATUS_PARTIAL);

    $this->actingAs($context['user'])->post(route('kekurangan_barang.resolutions.store', $shortage), [
        'item_id' => $shortageItem->id,
        'resolution_type' => KekuranganBarangResolution::TYPE_SALES_CHARGE,
        'qty' => 1,
        'harga_jual' => 5000,
        'catatan' => 'Dibebankan ke sales rute',
    ])->assertRedirect();

    $salesResolution = $shortageItem->resolutions()
        ->where('resolution_type', KekuranganBarangResolution::TYPE_SALES_CHARGE)
        ->firstOrFail();

    expect($context['barang']->fresh()->qtystok)->toBe(8)
        ->and($shortageItem->fresh()->resolved_qty)->toBe(2)
        ->and($shortage->fresh()->status)->toBe(KekuranganBarang::STATUS_PARTIAL)
        ->and($salesResolution->sales_id)->toBe($context['sales']->id)
        ->and($salesResolution->harga_jual)->toBe(1500)
        ->and($salesResolution->total_harga)->toBe(1500);

    $outletStatus = StatusOutlet::create(['nama_status_outlet' => 'Aktif']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Tanggung Jawab',
        'id_status_outlet' => $outletStatus->id,
        'id_wilayah' => $context['wilayah']->id,
        'no_telp' => '0812345678',
    ]);

    $this->actingAs($context['user'])->post(route('kekurangan_barang.resolutions.store', $shortage), [
        'item_id' => $shortageItem->id,
        'resolution_type' => KekuranganBarangResolution::TYPE_OUTLET_CHARGE,
        'qty' => 1,
        'harga_jual' => 4000,
        'outlet_id' => $outlet->id,
    ])->assertRedirect();

    $outletResolution = $shortageItem->resolutions()
        ->where('resolution_type', KekuranganBarangResolution::TYPE_OUTLET_CHARGE)
        ->firstOrFail();

    expect($context['barang']->fresh()->qtystok)->toBe(8)
        ->and($shortageItem->fresh()->resolved_qty)->toBe(3)
        ->and($shortage->fresh()->status)->toBe(KekuranganBarang::STATUS_RESOLVED)
        ->and($outletResolution->outlet_id)->toBe($outlet->id)
        ->and($outletResolution->total_harga)->toBe(4000)
        ->and(KekuranganBarangProcess::count())->toBe(3)
        ->and(KekuranganBarangProcess::where('resolution_type', KekuranganBarangResolution::TYPE_SALES_CHARGE)->value('reference_code'))
        ->toStartWith('PJS-PMD/')
        ->and(KekuranganBarangProcess::where('resolution_type', KekuranganBarangResolution::TYPE_OUTLET_CHARGE)->value('reference_code'))
        ->toStartWith('PJO-PMD/');

    $outletProcess = KekuranganBarangProcess::where(
        'resolution_type',
        KekuranganBarangResolution::TYPE_OUTLET_CHARGE
    )->firstOrFail();
    $this->actingAs($context['user'])
        ->post(route('kekurangan_barang.processes.cancel', $outletProcess))
        ->assertRedirect(route('kekurangan_barang.processes.show', $outletProcess));

    $returnProcess = KekuranganBarangProcess::where(
        'resolution_type',
        KekuranganBarangResolution::TYPE_RETURN_STOCK
    )->firstOrFail();
    $this->actingAs($context['user'])
        ->post(route('kekurangan_barang.processes.cancel', $returnProcess))
        ->assertRedirect(route('kekurangan_barang.processes.show', $returnProcess));

    expect($outletProcess->fresh()->status)->toBe(KekuranganBarangProcess::STATUS_CANCELLED)
        ->and($returnProcess->fresh()->status)->toBe(KekuranganBarangProcess::STATUS_CANCELLED)
        ->and($shortageItem->fresh()->resolved_qty)->toBe(1)
        ->and($shortage->fresh()->status)->toBe(KekuranganBarang::STATUS_PARTIAL)
        ->and($context['barang']->fresh()->qtystok)->toBe(7);
});

it('converts a custom two-unit shortage return and reverses it safely on cancellation', function () {
    config()->set('features.custom_units', true);
    $context = barangKeluarTestContext();
    $context['barang']->satuan->update(['custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => null, 'pcs' => null]);
    $context['barang']->update(['qtystok' => 1, 'stok_sub' => 12, 'stok_super_sub' => 0]);
    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.store'), [
        'KD_NOTA_K' => 'BK-PMD/0726-0099', 'ID_WILAYAH' => $context['wilayah']->id,
        'ID_SUPIR' => $context['driver']->id, 'ID_SALES' => $context['sales']->id, 'NO_PLAT' => 'DD 9999 XY',
        'items' => [['barang_id' => $context['barang']->id, 'qty' => 4, 'jenis' => 'pack']],
    ])->assertSessionHasNoErrors();
    $route = TblBarangkeluar::firstOrFail();
    $line = $route->items()->firstOrFail();
    $this->post(route('kekurangan_barang.store'), ['barang_keluar_id' => $route->id, 'tanggal_rekonsiliasi' => now()->format('Y-m-d H:i:s'), 'items' => [['item_id' => $line->id, 'qty' => 2]]])->assertSessionHasNoErrors();
    $shortage = $route->fresh()->kekuranganBarang;
    $this->post(route('kekurangan_barang.resolutions.store', $shortage), ['item_id' => $shortage->items->first()->id, 'resolution_type' => KekuranganBarangResolution::TYPE_RETURN_STOCK, 'qty' => 2])->assertSessionHasNoErrors();
    expect($context['barang']->fresh()->qtystok)->toBe(2)->and($context['barang']->fresh()->stok_sub)->toBe(0);
    $process = KekuranganBarangProcess::where('resolution_type', KekuranganBarangResolution::TYPE_RETURN_STOCK)->firstOrFail();
    $this->post(route('kekurangan_barang.processes.cancel', $process))->assertSessionHasNoErrors();
    expect($context['barang']->fresh()->qtystok)->toBe(1)->and($context['barang']->fresh()->stok_sub)->toBe(8);
});

it('converts complete custom smaller units when a delivery is closed', function () {
    config()->set('features.custom_units', true);
    $context = barangKeluarTestContext();
    $context['barang']->satuan->update(['custom_units' => true, 'nama_dus' => 'Karung', 'nama_pack' => 'Ikat', 'nama_pcs' => null, 'pcs' => null]);
    $context['barang']->update(['qtystok' => 1, 'stok_sub' => 12, 'stok_super_sub' => 0]);
    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.store'), [
        'KD_NOTA_K' => 'BK-PMD/0726-0098', 'ID_WILAYAH' => $context['wilayah']->id,
        'ID_SUPIR' => $context['driver']->id, 'ID_SALES' => $context['sales']->id, 'NO_PLAT' => 'DD 9998 XY',
        'items' => [['barang_id' => $context['barang']->id, 'qty' => 4, 'jenis' => 'pack']],
    ])->assertSessionHasNoErrors();
    $route = TblBarangkeluar::firstOrFail();
    $line = $route->items()->firstOrFail();
    $this->post(route('kekurangan_barang.store'), ['barang_keluar_id' => $route->id, 'tanggal_rekonsiliasi' => now()->format('Y-m-d H:i:s'), 'items' => [['item_id' => $line->id, 'qty' => 2]]])->assertSessionHasNoErrors();
    $this->post(route('tbl_barangkeluar.closing', $route), ['sisa_stok' => [['item_id' => $line->id, 'qty' => 2]]])->assertSessionHasNoErrors();
    expect($context['barang']->fresh()->qtystok)->toBe(2)->and($context['barang']->fresh()->stok_sub)->toBe(0);
});

it('rejects a manual shortage after closing restores stock to the warehouse', function () {
    $context = barangKeluarTestContext();

    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.store'), [
        'KD_NOTA_K' => 'BK-PMD/0726-0004',
        'ID_WILAYAH' => $context['wilayah']->id,
        'ID_SUPIR' => $context['driver']->id,
        'ID_SALES' => $context['sales']->id,
        'ID_HELPER' => $context['helper']->id,
        'NO_PLAT' => 'DD 7777 XY',
        'items' => [[
            'barang_id' => $context['barang']->id,
            'qty' => 4,
            'jenis' => 'dus',
        ]],
    ]);

    $route = TblBarangkeluar::firstOrFail();
    $line = TblBarangkeluarItem::firstOrFail();
    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.closing', $route), [
        'sisa_stok' => [['item_id' => $line->id, 'qty' => 4]],
    ]);

    expect($context['barang']->fresh()->qtystok)->toBe(10)
        ->and($route->fresh()->kekuranganBarang)->toBeNull();

    $response = $this->actingAs($context['user'])->post(route('kekurangan_barang.store'), [
        'barang_keluar_id' => $route->id,
        'tanggal_rekonsiliasi' => now()->format('Y-m-d H:i:s'),
        'catatan' => 'Koreksi setelah closing',
        'items' => [['item_id' => $line->id, 'qty' => 1]],
    ]);

    $response->assertSessionHasErrors('barang_keluar_id');

    expect(KekuranganBarang::count())->toBe(0)
        ->and($route->fresh()->kekuranganBarang)->toBeNull()
        ->and($line->fresh()->PHYSICAL_QTY)->toBe(4)
        ->and($context['barang']->fresh()->qtystok)->toBe(10);
});

it('allows multiple incremental shortages for one route and subtracts them from stock returned at closing', function () {
    $context = barangKeluarTestContext();

    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.store'), [
        'KD_NOTA_K' => 'BK-PMD/1026-0099',
        'ID_WILAYAH' => $context['wilayah']->id,
        'ID_SUPIR' => $context['driver']->id,
        'ID_SALES' => $context['sales']->id,
        'ID_HELPER' => $context['helper']->id,
        'NO_PLAT' => 'DD 9999 XY',
        'items' => [[
            'barang_id' => $context['barang']->id,
            'qty' => 4,
            'jenis' => 'dus',
        ]],
    ])->assertRedirect();

    $route = TblBarangkeluar::firstOrFail();
    $line = TblBarangkeluarItem::firstOrFail();

    $this->actingAs($context['user'])
        ->get(route('kekurangan_barang.create', ['barang_keluar_id' => $route->id]))
        ->assertOk()
        ->assertSee($route->KD_NOTA_K);

    foreach ([1, 2] as $qty) {
        $this->actingAs($context['user'])->post(route('kekurangan_barang.store'), [
            'barang_keluar_id' => $route->id,
            'tanggal_rekonsiliasi' => now()->format('Y-m-d H:i:s'),
            'catatan' => 'Kekurangan tambahan',
            'items' => [['item_id' => $line->id, 'qty' => $qty]],
        ])->assertSessionHasNoErrors();
    }

    expect(KekuranganBarang::where('barang_keluar_id', $route->id)->count())->toBe(2)
        ->and((int) $context['barang']->fresh()->qtystok)->toBe(6)
        ->and($line->fresh()->PHYSICAL_QTY)->toBeNull();

    $this->actingAs($context['user'])->get(route('tbl_barangkeluar.detail', $route))
        ->assertOk()
        ->assertSee(KekuranganBarang::where('barang_keluar_id', $route->id)->orderBy('id')->first()->kode_kekurangan)
        ->assertSee(KekuranganBarang::where('barang_keluar_id', $route->id)->orderByDesc('id')->first()->kode_kekurangan);

    $this->actingAs($context['user'])->post(route('tbl_barangkeluar.closing', $route), [
        'sisa_stok' => [['item_id' => $line->id, 'qty' => 4]],
    ])->assertRedirect(route('tbl_barangkeluar.detail', $route->id));

    expect((int) $context['barang']->fresh()->qtystok)->toBe(7)
        ->and((int) $line->fresh()->PHYSICAL_QTY)->toBe(1)
        ->and((int) collect($route->fresh()->SISA_STOK)->first()['qty'])->toBe(1)
        ->and(KekuranganBarang::where('barang_keluar_id', $route->id)->count())->toBe(2);
});

it('rejects barang keluar when warehouse stock is insufficient', function () {
    $context = barangKeluarTestContext();

    $response = $this->actingAs($context['user'])->from(route('tbl_barangkeluar.create'))
        ->post(route('tbl_barangkeluar.store'), [
            'KD_NOTA_K' => 'BK-PMD/0726-0002',
            'ID_WILAYAH' => $context['wilayah']->id,
            'ID_SUPIR' => $context['driver']->id,
            'ID_SALES' => $context['sales']->id,
            'NO_PLAT' => 'DD 4321 XY',
            'items' => [[
                'barang_id' => $context['barang']->id,
                'qty' => 11,
                'jenis' => 'dus',
            ]],
        ]);

    $response->assertRedirect(route('tbl_barangkeluar.create'))
        ->assertSessionHasErrors('items.0.qty');

    expect(TblBarangkeluar::count())->toBe(0)
        ->and(TblBarangkeluarItem::count())->toBe(0)
        ->and($context['barang']->fresh()->qtystok)->toBe(10);
});
