<?php

use App\Models\Barang;
use App\Models\Distributor;
use App\Models\JenisPembayaran;
use App\Models\PembelianBarang;
use App\Models\Satuan;
use App\Models\TblBelibarang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('requires the selected payment details when saving a purchase', function (string $action, string $payment, string $missing) {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Validasi', 'no_telp' => '08123456789']);
    $barang = Barang::create(['nama_barang' => 'Barang Validasi', 'id_satuan' => $satuan->id, 'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'grand_total' => 1000]);
    $payload = ['kd_nota_p' => 'PB-PMD/0726-0096', 'distributor_id' => $supplier->id,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail()->id,
        'items' => [['barang_id' => $barang->id, 'nama_barang' => $barang->nama_barang, 'qty' => 1, 'jenis' => 'dus', 'harga_beli' => 100]]];
    $this->actingAs($user);
    if ($action === 'update') {
        $this->post(route('pembelian_barang.store'), $payload)->assertSessionHasNoErrors();
        $purchase = PembelianBarang::firstOrFail();
        $payload['kd_nota_p'] = $purchase->kd_nota_p;
    }
    $stockBefore = $barang->fresh()->qtystok;
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', $payment)->firstOrFail()->id;
    $payload += ['no_giro' => 'TEST-GIRO-PB', 'hari_cair_giro' => '2026-08-15', 'hari_cair_kredit' => 7];
    unset($payload[$missing]);
    $response = $action === 'update' ? $this->put(route('pembelian_barang.update', $purchase), $payload) : $this->post(route('pembelian_barang.store'), $payload);
    $response->assertSessionHasErrors($missing);
    expect($barang->fresh()->qtystok)->toBe($stockBefore)->and(PembelianBarang::count())->toBe($action === 'update' ? 1 : 0);
})->with([['store', 'Giro', 'no_giro'], ['store', 'Giro', 'hari_cair_giro'], ['update', 'Giro', 'no_giro'], ['update', 'Giro', 'hari_cair_giro'], ['store', 'Kredit', 'hari_cair_kredit'], ['update', 'Kredit', 'hari_cair_kredit']]);

it('stores a due date for zero-day purchase credit', function (string $action) {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Kredit Nol', 'no_telp' => '08123456789']);
    $barang = Barang::create(['nama_barang' => 'Barang Kredit Nol', 'id_satuan' => $satuan->id, 'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'grand_total' => 1000]);
    $payload = ['kd_nota_p' => 'PB-PMD/0726-0096', 'distributor_id' => $supplier->id,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail()->id,
        'items' => [['barang_id' => $barang->id, 'nama_barang' => $barang->nama_barang, 'qty' => 1, 'jenis' => 'dus', 'harga_beli' => 100]]];
    $this->actingAs($user);
    if ($action === 'update') {
        $this->post(route('pembelian_barang.store'), $payload)->assertSessionHasNoErrors();
        $purchase = PembelianBarang::firstOrFail();
        $payload['kd_nota_p'] = $purchase->kd_nota_p;
    }
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id;
    $payload['hari_cair_kredit'] = 0;
    $response = $action === 'update' ? $this->put(route('pembelian_barang.update', $purchase), $payload) : $this->post(route('pembelian_barang.store'), $payload);
    $response->assertSessionHasNoErrors();
    expect(TblBelibarang::firstOrFail()->tgl_cairkredit)->not->toBeNull();
})->with(['store', 'update']);

it('saves a complete purchase Giro with its number and date', function (string $action) {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Giro Valid', 'no_telp' => '08123456789']);
    $barang = Barang::create(['nama_barang' => 'Barang Giro Valid', 'id_satuan' => $satuan->id, 'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'grand_total' => 1000]);
    $payload = ['kd_nota_p' => 'PB-PMD/0726-0095', 'distributor_id' => $supplier->id,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail()->id,
        'items' => [['barang_id' => $barang->id, 'nama_barang' => $barang->nama_barang, 'qty' => 1, 'jenis' => 'dus', 'harga_beli' => 100]]];
    $this->actingAs($user);
    if ($action === 'update') {
        $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id;
        $payload['hari_cair_kredit'] = 7;
        $this->post(route('pembelian_barang.store'), $payload)->assertSessionHasNoErrors();
        $purchase = PembelianBarang::firstOrFail();
        $payload['kd_nota_p'] = $purchase->kd_nota_p;
    }
    $payload['jenis_pembayaran_id'] = JenisPembayaran::where('nama_jenis', 'Giro')->firstOrFail()->id;
    $payload['no_giro'] = 'VALID-GIRO-PEMBELIAN';
    $payload['hari_cair_giro'] = '2026-08-15';
    $response = $action === 'update' ? $this->put(route('pembelian_barang.update', $purchase), $payload) : $this->post(route('pembelian_barang.store'), $payload);
    $response->assertSessionHasNoErrors();
    $hold = \App\Models\GiroHold::firstOrFail();
    expect($hold->no_giro)->toBe('VALID-GIRO-PEMBELIAN')->and($hold->clearing_date->toDateString())->toBe('2026-08-15');
})->with(['store', 'update']);

it('prints purchase unit discounts in the compact invoice without changing stock', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Print', 'no_telp' => '08123456789']);
    $barang = Barang::create(['nama_barang' => 'Barang Print', 'id_satuan' => $satuan->id, 'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'grand_total' => 1000]);
    $payload = [
        'kd_nota_p' => 'PB-PMD/0726-0098', 'distributor_id' => $supplier->id,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail()->id,
        'items' => [['barang_id' => $barang->id, 'nama_barang' => $barang->nama_barang, 'qty' => 1, 'jenis' => 'dus', 'harga_beli' => 1000, 'disc_1' => 10, 'disc_2' => 5, 'disc_3' => 2]],
    ];
    $this->actingAs($user)->post(route('pembelian_barang.store'), $payload)->assertSessionHasNoErrors();
    $purchase = PembelianBarang::firstOrFail();
    $stockBefore = $barang->fresh()->qtystok;
    $this->get(route('pembelian_barang.print_single', $purchase))->assertOk()
        ->assertSee('Diskon Rp')->assertSee('Diskon %')->assertSee('16.21%')
        ->assertDontSee('Informasi Pembayaran')->assertSee('Distributor')
        ->assertSee('alt="Logo PMD"', false)->assertSee('PUTRA MANDIRI');
    expect($barang->fresh()->qtystok)->toBe($stockBefore);
});

it('prints a dated partial payment and remaining amount on a purchase invoice', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Partial Print', 'no_telp' => '08123456789']);
    $barang = Barang::create(['nama_barang' => 'Barang Partial Print', 'id_satuan' => $satuan->id, 'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'grand_total' => 1000]);
    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/0726-0099', 'distributor_id' => $supplier->id,
        'jenis_pembayaran_id' => JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail()->id,
        'hari_cair_kredit' => 30,
        'items' => [['barang_id' => $barang->id, 'nama_barang' => $barang->nama_barang, 'qty' => 1, 'jenis' => 'dus', 'harga_beli' => 1000]],
    ])->assertSessionHasNoErrors();
    $purchase = PembelianBarang::firstOrFail();
    $balance = $purchase->financialBalance;
    $this->post(route('pelunasan.store'), [
        'jenis' => 'utang', 'financial_balance_id' => $balance->id,
        'tanggal_pelunasan' => '2026-07-30 09:00:00',
        'metode_pembayaran' => 'transfer', 'total_bayar' => 400,
    ])->assertSessionHasNoErrors();
    $this->get(route('pembelian_barang.print_single', $purchase))->assertOk()
        ->assertSee('Sebagian')->assertSee('Riwayat Pembayaran')->assertSee('30/07/2026 09:00')
        ->assertSee('Rp 400,-')->assertSee('Rp 600,-');
});

it('loads imported purchase products and reconciles stock when the product is changed', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Legacy', 'no_telp' => '08123456789']);
    $a = Barang::create(['nama_barang' => 'Barang Legacy A', 'id_satuan' => $satuan->id, 'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'grand_total' => 1000]);
    $b = Barang::create(['nama_barang' => 'Barang Legacy B', 'id_satuan' => $satuan->id, 'qtystok' => 5, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'grand_total' => 500]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();
    $payload = [
        'kd_nota_p' => 'PB-PMD/0726-0098', 'distributor_id' => $supplier->id, 'jenis_pembayaran_id' => $cash->id,
        'items' => [['barang_id' => $a->id, 'nama_barang' => $a->nama_barang, 'qty' => 2, 'jenis' => 'dus', 'harga_beli' => 100]],
    ];
    $this->actingAs($user)->post(route('pembelian_barang.store'), $payload)->assertSessionHasNoErrors();
    $purchase = PembelianBarang::firstOrFail();
    $legacy = $purchase->items[0];
    $legacy['legacy_barang_id'] = $legacy['barang_id'];
    unset($legacy['barang_id']);
    $purchase->update(['items' => [$legacy]]);

    $this->get(route('pembelian_barang.edit', $purchase))->assertOk()
        ->assertSee('<option value="'.$a->id.'" selected>Barang Legacy A</option>', false);
    $this->put(route('pembelian_barang.update', $purchase), $payload)->assertSessionHasNoErrors();
    expect($a->fresh()->qtystok)->toBe(12);
    $purchase->refresh()->update(['items' => [$legacy]]);
    $payload['items'][0]['barang_id'] = $b->id;
    $payload['items'][0]['nama_barang'] = $b->nama_barang;
    $this->put(route('pembelian_barang.update', $purchase), $payload)->assertSessionHasNoErrors();
    expect($a->fresh()->qtystok)->toBe(10)->and($b->fresh()->qtystok)->toBe(7);
});

it('blocks an imported purchase edit when the legacy product id does not match the saved name', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Mismatch', 'no_telp' => '08123456789']);
    $a = Barang::create(['nama_barang' => 'Barang Lama A', 'id_satuan' => $satuan->id, 'qtystok' => 10, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'grand_total' => 1000]);
    $b = Barang::create(['nama_barang' => 'Barang Lain B', 'id_satuan' => $satuan->id, 'qtystok' => 5, 'stok_sub' => 0, 'stok_super_sub' => 0, 'harga_modal' => 100, 'grand_total' => 500]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();
    $payload = [
        'kd_nota_p' => 'PB-PMD/0726-0097', 'distributor_id' => $supplier->id, 'jenis_pembayaran_id' => $cash->id,
        'items' => [['barang_id' => $a->id, 'nama_barang' => $a->nama_barang, 'qty' => 2, 'jenis' => 'dus', 'harga_beli' => 100]],
    ];
    $this->actingAs($user)->post(route('pembelian_barang.store'), $payload)->assertSessionHasNoErrors();
    $purchase = PembelianBarang::firstOrFail();
    $legacy = $purchase->items[0];
    $legacy['legacy_barang_id'] = $b->id;
    unset($legacy['barang_id']);
    $purchase->update(['items' => [$legacy]]);

    $this->put(route('pembelian_barang.update', $purchase), $payload)->assertSessionHasErrors('items');
    expect($a->fresh()->qtystok)->toBe(12)->and($b->fresh()->qtystok)->toBe(5)
        ->and($purchase->fresh()->items[0])->not->toHaveKey('barang_id');
});

it('saves barang masuk and applies regular and bonus stock atomically', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Test',
        'no_telp' => '08123456789',
    ]);
    $mainProduct = Barang::create([
        'nama_barang' => 'Barang Utama',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 2,
        'stok_super_sub' => 3,
        'harga_modal' => 80,
        'grand_total' => 800,
    ]);
    $bonusProduct = Barang::create([
        'nama_barang' => 'Barang Bonus',
        'id_satuan' => $satuan->id,
        'qtystok' => 5,
        'stok_sub' => 1,
        'stok_super_sub' => 0,
        'harga_modal' => 50,
        'grand_total' => 250,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $this->actingAs($user)
        ->get(route('pembelian_barang.index'))
        ->assertOk()
        ->assertSee('Bonus Barang')
        ->assertSee('id="btnAddBonus"', false)
        ->assertSee('id="bonusBody"', false)
        ->assertSee('bonus-barang-select', false);

    $response = $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/0726-0001',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => $mainProduct->id,
            'nama_barang' => $mainProduct->nama_barang,
            'qty' => 2,
            'jenis' => 'dus',
            'harga_beli' => 100,
            'disc_rp' => 5,
            'disc_1' => 10,
            'disc_2' => 0,
            'disc_3' => 0,
        ]],
        'bonus' => [[
            'barang_id' => $bonusProduct->id,
            'nama_barang' => $bonusProduct->nama_barang,
            'qty' => 3,
            'jenis' => 'pack',
        ], [
            'barang_id' => $bonusProduct->id,
            'nama_barang' => $bonusProduct->nama_barang,
            'qty' => 2,
            'jenis' => 'pcs',
        ]],
        'jenis_pembayaran_id' => $cash->id,
        'diskon_potongan' => 10,
        'ppn' => 10,
        'keterangan' => 'Test barang masuk',
    ]);

    $response->assertRedirect(route('pembelian_barang.rekap'));

    expect($mainProduct->fresh()->qtystok)->toBe(12)
        ->and($mainProduct->fresh()->harga_modal)->toBe(100)
        ->and($bonusProduct->fresh()->stok_sub)->toBe(4)
        ->and($bonusProduct->fresh()->stok_super_sub)->toBe(2);

    $purchase = PembelianBarang::where('kd_nota_p', 'PB-PMD/0726-0001')->firstOrFail();
    expect($purchase->items[0]['total_harga'])->toBe(171)
        ->and($purchase->grand_total)->toBe(177)
        ->and($purchase->bonus)->toHaveCount(2)
        ->and($purchase->bonus[0])->not->toHaveKey('parent_item_index')
        ->and($purchase->bonus[0])->not->toHaveKey('parent_barang_id')
        ->and($purchase->bonus[0]['harga_modal_snapshot'])->toBe(50)
        ->and($purchase->bonus[0]['total_nilai'])->toBe(150)
        ->and($purchase->bonus[1]['jenis'])->toBe('pcs')
        ->and($purchase->bonus[1]['total_nilai'])->toBe(100);

    $payment = TblBelibarang::where('kd_nota_p', 'PB-PMD/0726-0001')->firstOrFail();
    expect($payment->sts_lunas)->toBeTrue()
        ->and($payment->total_bayar)->toBe(177)
        ->and($payment->nilai_ppn)->toBe(16)
        ->and($payment->bonus[0]['harga_modal_snapshot'])->toBe(50)
        ->and($payment->bonus[0]['total_nilai'])->toBe(150)
        ->and($payment->tgl_lunas)->not->toBeNull();

    $this->actingAs($user)
        ->get(route('pembelian_barang.show', $purchase))
        ->assertOk()
        ->assertSee('Detail Barang Masuk')
        ->assertSee('Barang Utama')
        ->assertSee('Barang Bonus')
        ->assertSee('Informasi Pembayaran')
        ->assertSee('Cetak');

    $this->actingAs($user)
        ->get(route('pembelian_barang.rekap'))
        ->assertOk()
        ->assertSee(route('pembelian_barang.show', $purchase), false)
        ->assertSee('nota-info-button', false)
        ->assertSee('Barang Utama: 2', false)
        ->assertDontSee('Status Bayar')
        ->assertDontSee('detailModal', false);
});

it('does not write a purchase when the selected product is invalid', function () {
    $user = User::factory()->create();
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Test',
        'no_telp' => '08123456789',
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $response = $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/0726-0002',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => 999999,
            'nama_barang' => 'Tidak Ada',
            'qty' => 1,
            'jenis' => 'dus',
            'harga_beli' => 100,
        ]],
        'jenis_pembayaran_id' => $cash->id,
    ]);

    $response->assertSessionHasErrors('items.0.barang_id');
    expect(PembelianBarang::count())->toBe(0)
        ->and(TblBelibarang::count())->toBe(0);
});

it('stores an item-level purchase bonus separately from whole-note bonuses', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Item Bonus Test',
        'no_telp' => '08123456789',
    ]);
    $mainProduct = Barang::create([
        'nama_barang' => 'Barang Utama Item Bonus',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 2,
        'stok_super_sub' => 3,
        'harga_modal' => 80,
        'grand_total' => 800,
    ]);
    $bonusProduct = Barang::create([
        'nama_barang' => 'Bonus Per Item Masuk',
        'id_satuan' => $satuan->id,
        'qtystok' => 5,
        'stok_sub' => 1,
        'stok_super_sub' => 0,
        'harga_modal' => 50,
        'grand_total' => 250,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $this->actingAs($user)
        ->get(route('pembelian_barang.index'))
        ->assertOk()
        ->assertSee('item-bonus-toggle', false);

    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/0726-0101',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => $mainProduct->id,
            'nama_barang' => $mainProduct->nama_barang,
            'qty' => 2,
            'jenis' => 'dus',
            'harga_beli' => 100,
            'bonus' => [[
                'barang_id' => $bonusProduct->id,
                'nama_barang' => $bonusProduct->nama_barang,
                'qty' => 2,
                'jenis' => 'pcs',
            ]],
        ]],
        'jenis_pembayaran_id' => $cash->id,
    ])->assertRedirect(route('pembelian_barang.rekap'));

    $purchase = PembelianBarang::where('kd_nota_p', 'PB-PMD/0726-0101')->firstOrFail();
    expect($purchase->items[0]['bonus'][0]['nama_barang'])->toBe($bonusProduct->nama_barang)
        ->and($purchase->items[0]['bonus'][0]['qty'])->toBe(2)
        ->and($purchase->items[0]['bonus'][0]['jenis'])->toBe('pcs')
        ->and($bonusProduct->fresh()->stok_super_sub)->toBe(2);

    $this->actingAs($user)
        ->get(route('pembelian_barang.show', $purchase))
        ->assertOk()
        ->assertSee('Bonus Per Item Masuk');
});

it('edits barang masuk items prices discounts and bonuses while reconciling stock', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Edit Test',
        'no_telp' => '08123450000',
    ]);
    $firstProduct = Barang::create([
        'nama_barang' => 'Barang Edit Pertama',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 2,
        'stok_super_sub' => 3,
        'harga_modal' => 80,
        'grand_total' => 800,
    ]);
    $secondProduct = Barang::create([
        'nama_barang' => 'Barang Edit Kedua',
        'id_satuan' => $satuan->id,
        'qtystok' => 5,
        'stok_sub' => 1,
        'stok_super_sub' => 0,
        'harga_modal' => 50,
        'grand_total' => 250,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/0726-0099',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => $firstProduct->id,
            'nama_barang' => $firstProduct->nama_barang,
            'qty' => 2,
            'jenis' => 'dus',
            'harga_beli' => 100,
        ]],
        'bonus' => [[
            'barang_id' => $secondProduct->id,
            'nama_barang' => $secondProduct->nama_barang,
            'qty' => 2,
            'jenis' => 'pack',
        ]],
        'jenis_pembayaran_id' => $cash->id,
    ])->assertRedirect(route('pembelian_barang.rekap'));

    $purchase = PembelianBarang::firstOrFail();
    expect($firstProduct->fresh()->qtystok)->toBe(12)
        ->and($firstProduct->fresh()->harga_modal)->toBe(100)
        ->and($secondProduct->fresh()->stok_sub)->toBe(3);

    $this->actingAs($user)
        ->get(route('pembelian_barang.show', $purchase))
        ->assertOk()
        ->assertSee(route('pembelian_barang.edit', $purchase), false);

    $this->actingAs($user)
        ->get(route('pembelian_barang.edit', $purchase))
        ->assertOk()
        ->assertSee('Edit Barang Masuk')
        ->assertSee(route('pembelian_barang.update', $purchase), false)
        ->assertSee('Barang Edit Pertama')
        ->assertSee('Simpan Perubahan');

    $this->actingAs($user)->put(route('pembelian_barang.update', $purchase), [
        'kd_nota_p' => $purchase->kd_nota_p,
        'distributor_id' => $supplier->id,
        'items' => [
            [
                'barang_id' => $firstProduct->id,
                'nama_barang' => $firstProduct->nama_barang,
                'qty' => 1,
                'jenis' => 'dus',
                'harga_beli' => 120,
                'disc_rp' => 10,
                'disc_1' => 0,
                'disc_2' => 0,
                'disc_3' => 0,
            ],
            [
                'barang_id' => $secondProduct->id,
                'nama_barang' => $secondProduct->nama_barang,
                'qty' => 3,
                'jenis' => 'pcs',
                'harga_beli' => 50,
                'disc_rp' => 0,
                'disc_1' => 0,
                'disc_2' => 0,
                'disc_3' => 0,
            ],
        ],
        'bonus' => [
            [
                'barang_id' => $secondProduct->id,
                'nama_barang' => $secondProduct->nama_barang,
                'qty' => 1,
                'jenis' => 'pack',
            ],
            [
                'barang_id' => $firstProduct->id,
                'nama_barang' => $firstProduct->nama_barang,
                'qty' => 2,
                'jenis' => 'pcs',
            ],
        ],
        'jenis_pembayaran_id' => $cash->id,
        'diskon_potongan' => 20,
        'ppn' => 10,
        'keterangan' => 'Nota selesai diedit',
    ])->assertRedirect(route('pembelian_barang.show', $purchase));

    $purchase = $purchase->fresh();
    $ledger = TblBelibarang::where('kd_nota_p', $purchase->kd_nota_p)->firstOrFail();
    expect(PembelianBarang::count())->toBe(1)
        ->and($purchase->items)->toHaveCount(2)
        ->and($purchase->items[0]['qty'])->toBe(1)
        ->and($purchase->items[0]['harga_beli'])->toBe(120)
        ->and($purchase->items[0]['disc_rp'])->toBe(10)
        ->and($purchase->items[1]['satuan'])->toBe('pcs')
        ->and($purchase->bonus)->toHaveCount(2)
        ->and($purchase->bonus[0]['qty'])->toBe(1)
        ->and($purchase->bonus[1]['total_nilai'])->toBe(200)
        ->and($purchase->grand_total)->toBe(264)
        ->and($ledger->total_bayar)->toBe(264)
        ->and($ledger->nilai_ppn)->toBe(24)
        ->and($ledger->keterangan)->toBe('Nota selesai diedit')
        ->and($firstProduct->fresh()->qtystok)->toBe(11)
        ->and($firstProduct->fresh()->stok_super_sub)->toBe(5)
        ->and($firstProduct->fresh()->harga_modal)->toBe(100)
        ->and($secondProduct->fresh()->stok_sub)->toBe(2)
        ->and($secondProduct->fresh()->stok_super_sub)->toBe(3)
        ->and($secondProduct->fresh()->harga_modal)->toBe(0);
});

it('converts regular barang masuk into dus when combined lower units are enough', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Unit Test',
        'no_telp' => '08123456780',
    ]);
    $product = Barang::create([
        'nama_barang' => 'Barang Multi Unit',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 4,
        'stok_super_sub' => 8,
        'harga_modal' => 80,
        'grand_total' => 800,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/0726-0003',
        'distributor_id' => $supplier->id,
        'items' => [
            [
                'barang_id' => $product->id,
                'nama_barang' => $product->nama_barang,
                'qty' => 3,
                'jenis' => 'pack',
                'harga_beli' => 40,
            ],
            [
                'barang_id' => $product->id,
                'nama_barang' => $product->nama_barang,
                'qty' => 5,
                'jenis' => 'pcs',
                'harga_beli' => 10,
            ],
        ],
        'jenis_pembayaran_id' => $cash->id,
    ])->assertRedirect(route('pembelian_barang.rekap'));

    $freshProduct = $product->fresh();
    $purchase = PembelianBarang::where('kd_nota_p', 'PB-PMD/0726-0003')->firstOrFail();
    expect($freshProduct->qtystok)->toBe(12)
        ->and($freshProduct->stok_sub)->toBe(0)
        ->and($freshProduct->stok_super_sub)->toBe(3)
        ->and($purchase->items[0]['satuan'])->toBe('pack')
        ->and($purchase->items[1]['satuan'])->toBe('pcs');
});

it('updates harga modal using the weighted value of current stock and incoming barang masuk', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Weighted Average',
        'no_telp' => '08123456789',
    ]);
    $product = Barang::create([
        'nama_barang' => 'Barang Weighted Average',
        'id_satuan' => $satuan->id,
        'qtystok' => 100,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 1000,
        'grand_total' => 100000,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/1026-1001',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => $product->id,
            'nama_barang' => $product->nama_barang,
            'qty' => 200,
            'jenis' => 'dus',
            'harga_beli' => 1200,
        ]],
        'jenis_pembayaran_id' => $cash->id,
    ])->assertRedirect(route('pembelian_barang.rekap'));

    expect($product->fresh()->harga_modal)->toBe(1100)
        ->and($product->fresh()->grand_total)->toBe(330000);
});

it('includes line discounts, equal nota potongan, and free bonus quantity in purchase modal cost', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Discounted Weighted Average',
        'no_telp' => '08123456789',
    ]);
    $product = Barang::create([
        'nama_barang' => 'Barang Discounted Weighted Average',
        'id_satuan' => $satuan->id,
        'qtystok' => 0,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 500,
        'grand_total' => 0,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/1026-1002',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => $product->id,
            'nama_barang' => $product->nama_barang,
            'qty' => 10,
            'jenis' => 'dus',
            'harga_beli' => 1000,
            'disc_rp' => 100,
            'disc_1' => 10,
            'bonus' => [[
                'barang_id' => $product->id,
                'nama_barang' => $product->nama_barang,
                'qty' => 1,
                'jenis' => 'dus',
            ]],
        ]],
        'diskon_potongan' => 900,
        'ppn' => 11,
        'jenis_pembayaran_id' => $cash->id,
    ])->assertRedirect(route('pembelian_barang.rekap'));

    // Line cost is Rp8,100 after item discounts; nota potongan allocates Rp90
    // per paid unit, leaving Rp7,200 over 10 paid + 1 free Dus. PPN is excluded.
    expect($product->fresh()->harga_modal)->toBe(700);
});

it('rounds weighted harga modal to the nearest hundred with midpoint rounding up', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Modal Rounding',
        'no_telp' => '08123456789',
    ]);
    $midpointProduct = Barang::create([
        'nama_barang' => 'Barang Modal Midpoint',
        'id_satuan' => $satuan->id,
        'qtystok' => 0,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 0,
        'grand_total' => 0,
    ]);
    $downProduct = Barang::create([
        'nama_barang' => 'Barang Modal Dibulatkan Turun',
        'id_satuan' => $satuan->id,
        'qtystok' => 1,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 12400,
        'grand_total' => 12400,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/1026-1004',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => $midpointProduct->id,
            'nama_barang' => $midpointProduct->nama_barang,
            'qty' => 1,
            'jenis' => 'dus',
            'harga_beli' => 12750,
        ], [
            'barang_id' => $downProduct->id,
            'nama_barang' => $downProduct->nama_barang,
            'qty' => 1,
            'jenis' => 'dus',
            'harga_beli' => 12498,
        ]],
        'jenis_pembayaran_id' => $cash->id,
    ])->assertRedirect(route('pembelian_barang.rekap'));

    expect($midpointProduct->fresh()->harga_modal)->toBe(12800)
        ->and($downProduct->fresh()->harga_modal)->toBe(12400);
});

it('does not create a negative acquisition cost when nota potongan exceeds one item line value', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Capped Discount',
        'no_telp' => '08123456789',
    ]);
    $product = Barang::create([
        'nama_barang' => 'Barang Capped Discount',
        'id_satuan' => $satuan->id,
        'qtystok' => 0,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 500,
        'grand_total' => 0,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/1026-1003',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => $product->id,
            'nama_barang' => $product->nama_barang,
            'qty' => 1,
            'jenis' => 'dus',
            'harga_beli' => 1000,
        ], [
            'barang_id' => $product->id,
            'nama_barang' => $product->nama_barang,
            'qty' => 1,
            'jenis' => 'dus',
            'harga_beli' => 0,
        ]],
        'diskon_potongan' => 1000,
        'jenis_pembayaran_id' => $cash->id,
    ])->assertRedirect(route('pembelian_barang.rekap'));

    expect($product->fresh()->harga_modal)->toBe(0);
});
it('uses an optional manual nota code for barang masuk and falls back to the generated code when blank', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $supplier = Distributor::create(['nama_distributor' => 'Supplier Manual Nota', 'no_telp' => '08123456789']);
    $product = Barang::create([
        'nama_barang' => 'Barang Manual Nota',
        'id_satuan' => $satuan->id,
        'qtystok' => 0,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 100,
        'grand_total' => 0,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();
    $payload = [
        'kd_nota_p' => 'PB-PMD/1026-9001',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => $product->id,
            'nama_barang' => $product->nama_barang,
            'qty' => 1,
            'jenis' => 'dus',
            'harga_beli' => 100,
        ]],
        'jenis_pembayaran_id' => $cash->id,
    ];

    $createResponse = $this->actingAs($user)
        ->get(route('pembelian_barang.index'))
        ->assertOk()
        ->assertSee('name="kode_nota_manual"', false);
    preg_match('/name="kd_nota_p" value="([^"]+)"/', $createResponse->getContent(), $generatedCodeMatch);
    $generatedCode = html_entity_decode($generatedCodeMatch[1] ?? '', ENT_QUOTES);
    expect($generatedCode)->not->toBe('');
    $payload['kd_nota_p'] = $generatedCode;

    $this->actingAs($user)
        ->from(route('pembelian_barang.index'))
        ->post(route('pembelian_barang.store'), $payload + [
            'kode_nota_manual' => str_repeat('X', 256),
        ])
        ->assertSessionHasErrors('kode_nota_manual');
    expect(PembelianBarang::count())->toBe(0);

    $this->actingAs($user)->post(route('pembelian_barang.store'), $payload + [
        'kode_nota_manual' => '  SUPPLIER-INV-88  ',
    ])->assertRedirect(route('pembelian_barang.rekap'));

    expect(PembelianBarang::firstOrFail()->kd_nota_p)->toBe('SUPPLIER-INV-88')
        ->and(TblBelibarang::firstOrFail()->kd_nota_p)->toBe('SUPPLIER-INV-88');
    $stockAfterFirstPurchase = $product->fresh()->qtystok;

    $this->actingAs($user)
        ->from(route('pembelian_barang.index'))
        ->post(route('pembelian_barang.store'), array_replace($payload, [
            'kode_nota_manual' => ' SUPPLIER-INV-88 ',
        ]))
        ->assertSessionHasErrors('kode_nota_manual');

    expect(PembelianBarang::count())->toBe(1)
        ->and($product->fresh()->qtystok)->toBe($stockAfterFirstPurchase);

    $this->actingAs($user)->post(route('pembelian_barang.store'), array_replace($payload, [
        'kode_nota_manual' => '',
    ]))->assertRedirect(route('pembelian_barang.rekap'));

    expect(PembelianBarang::orderBy('id')->get()->last()->kd_nota_p)->toBe($generatedCode);
});

it('edits a manual-code purchase with the form’s empty item bonus row', function () {
    $user = User::factory()->create();
    $satuan = Satuan::create(['dus' => 1, 'pack' => 2, 'pcs' => 12]);
    $supplier = Distributor::create([
        'nama_distributor' => 'Supplier Manual Edit',
        'no_telp' => '08123456789',
    ]);
    $product = Barang::create([
        'nama_barang' => 'Barang Manual Edit',
        'id_satuan' => $satuan->id,
        'qtystok' => 0,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 100,
        'grand_total' => 0,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();
    $items = [[
        'barang_id' => $product->id,
        'nama_barang' => $product->nama_barang,
        'qty' => 2,
        'jenis' => 'dus',
        'harga_beli' => 100,
    ]];

    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/1226-9001',
        'kode_nota_manual' => 'SUPPLIER-INV-EDIT-1',
        'distributor_id' => $supplier->id,
        'items' => $items,
        'jenis_pembayaran_id' => $cash->id,
    ])->assertRedirect(route('pembelian_barang.rekap'));

    $purchase = PembelianBarang::where('kd_nota_p', 'SUPPLIER-INV-EDIT-1')->firstOrFail();
    $stockAfterCreate = $product->fresh()->qtystok;
    $editItems = $items;
    $editItems[0]['bonus'] = [[
        'barang_id' => '',
        'nama_barang' => '',
        'qty' => 0,
        'jenis' => '',
    ]];

    $this->actingAs($user)
        ->from(route('pembelian_barang.edit', $purchase))
        ->put(route('pembelian_barang.update', $purchase), [
            'kd_nota_p' => 'SUPPLIER-INV-EDIT-1',
            'distributor_id' => $supplier->id,
            'items' => $editItems,
            'jenis_pembayaran_id' => $cash->id,
            'keterangan' => 'Catatan manual diperbarui',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('pembelian_barang.show', $purchase));

    expect($purchase->fresh()->kd_nota_p)->toBe('SUPPLIER-INV-EDIT-1')
        ->and(TblBelibarang::where('kd_nota_p', 'SUPPLIER-INV-EDIT-1')->firstOrFail()->keterangan)
        ->toBe('Catatan manual diperbarui')
        ->and($product->fresh()->qtystok)->toBe($stockAfterCreate);
});
