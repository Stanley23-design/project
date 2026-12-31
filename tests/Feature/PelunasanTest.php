<?php

use App\Models\Barang;
use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\Outlet;
use App\Models\Pelunasan;
use App\Models\PenjualanKantor;
use App\Models\Satuan;
use App\Models\StatusOutlet;
use App\Models\TblPenjualankantor;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('gives piutang print payment columns more writing space without losing the outlet column', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $balance = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_ROUTE_SALE,
        'source_id' => 81001,
        'source_code' => 'PJS-WIDTH-TEST',
        'party_name' => 'Outlet Print Test',
        'transaction_date' => '2026-12-01 10:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 100000,
        'paid_amount' => 0,
        'deduction_amount' => 0,
        'remaining_amount' => 100000,
        'status' => FinancialBalance::STATUS_UNPAID,
    ]);
    $response = $this->actingAs($user)->get(route('pelunasan.print', [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE, 'ids' => [$balance->id],
    ]))->assertOk()->assertSee('Outlet Print Test')->assertSee('Rp 100.000');
    $document = new DOMDocument();
    @$document->loadHTML($response->getContent());
    $columns = (new DOMXPath($document))->query('//table/colgroup/col');
    expect($columns->length)->toBe(7);
    $widths = [];
    foreach ($columns as $column) {
        preg_match('/width\s*:\s*(\d+)%/', $column->getAttribute('style'), $match);
        $widths[] = (int) ($match[1] ?? 0);
    }
    expect(array_sum($widths))->toBe(100)
        ->and($widths[2])->toBeGreaterThanOrEqual(20)
        ->and(min(array_slice($widths, 4)))->toBeGreaterThanOrEqual(11)
        ->and(array_sum(array_slice($widths, 4)))->toBeGreaterThanOrEqual(36);
});

it('keeps a cash purchase out of status utang while its nota detail remains printable', function () {
    $user = User::factory()->create();
    $supplier = Distributor::create([
        'nama_distributor' => 'Distributor Nota Cash',
        'no_telp' => '081234567800',
    ]);
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $barang = Barang::create([
        'nama_barang' => 'Barang Nota Cash',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 80,
        'grand_total' => 800,
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    $this->actingAs($user)->post(route('pembelian_barang.store'), [
        'kd_nota_p' => 'PB-PMD/0826-9901',
        'distributor_id' => $supplier->id,
        'items' => [[
            'barang_id' => $barang->id,
            'nama_barang' => $barang->nama_barang,
            'qty' => 2,
            'jenis' => 'dus',
            'harga_beli' => 100,
            'disc_rp' => 0,
            'disc_1' => 0,
            'disc_2' => 0,
            'disc_3' => 0,
        ]],
        'jenis_pembayaran_id' => $cash->id,
        'diskon_potongan' => 0,
        'ppn' => 0,
    ])->assertSessionHasNoErrors();

    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_PURCHASE)->firstOrFail();
    expect($balance->payment_type)->toBe('Cash')
        ->and($balance->original_amount)->toBe(200)
        ->and($balance->paid_amount)->toBe(200)
        ->and($balance->remaining_amount)->toBe(0)
        ->and($balance->status)->toBe(FinancialBalance::STATUS_PAID);

    $this->actingAs($user)
        ->get(route('pelunasan.utang'))
        ->assertOk()
        ->assertSee('Jenis Bayar')
        ->assertDontSee('Cash')
        ->assertDontSee($balance->source_code);

    $this->actingAs($user)
        ->get(route('pelunasan.show', $balance))
        ->assertOk()
        ->assertSee('Nota Barang Masuk')
        ->assertSee('Barang Nota Cash')
        ->assertSee('Cetak Nota')
        ->assertSee('Pembayaran Cash diterima langsung')
        ->assertSee('@page { size: 210mm 330mm;', false)
        ->assertSee('font-family: Arial, Helvetica, sans-serif !important', false)
        ->assertSee('th, td { font-size: 13px !important;', false);
});

it('keeps a cash office sale out of status piutang while its nota detail remains available', function () {
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar Nota']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Grosir Nota']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Nota Cash',
        'id_status_outlet' => $status->id,
        'id_wilayah' => $wilayah->id,
        'no_telp' => '081234567801',
    ]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();
    $sale = PenjualanKantor::create([
        'kd_nota_beli' => 'PKN-PMD/0826-9901',
        'tanggal_penjualan' => '2026-08-11 09:30:00',
        'outlet_id' => $outlet->id,
        'items' => [[
            'nama_barang' => 'Barang Kantor Cash',
            'qty' => 3,
            'jenis' => 'pack',
            'harga_jual' => 50,
            'disc_rp' => 0,
            'disc_1' => 0,
            'disc_2' => 0,
            'total_harga' => 150,
        ]],
        'grand_total' => 150,
    ]);
    TblPenjualankantor::create([
        'kd_nota_beli' => $sale->kd_nota_beli,
        'nama_user' => $user->name,
        'jenis_pembayaran_id' => $cash->id,
        'diskon_potongan' => 0,
        'sts_lunas' => true,
        'tgl_lunas' => '2026-08-11 09:30:00',
    ]);

    // Direct fixture creation must maintain its balance, like the source store action.
    app(\App\FinancialBalanceService::class)->syncOfficeSale($sale);

    $this->actingAs($user)
        ->get(route('pelunasan.piutang'))
        ->assertOk()
        ->assertDontSee($sale->kd_nota_beli)
        ->assertDontSee('Cash');

    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_OFFICE_SALE)->firstOrFail();
    $this->actingAs($user)
        ->get(route('pelunasan.show', $balance))
        ->assertOk()
        ->assertSee('Nota Penjualan Kantor')
        ->assertSee('Outlet Nota Cash')
        ->assertSee('Barang Kantor Cash')
        ->assertSee('Lunas');
});

it('filters piutang by an inclusive date range and more than one status', function () {
    $user = User::factory()->create();

    $outsideRange = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => 8101,
        'source_code' => 'PKN-OUTSIDE-RANGE',
        'party_name' => 'Outlet Di Luar Periode',
        'transaction_date' => '2026-08-01 08:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 100000,
        'paid_amount' => 0,
        'deduction_amount' => 0,
        'remaining_amount' => 100000,
        'status' => FinancialBalance::STATUS_UNPAID,
    ]);
    $partial = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => 8102,
        'source_code' => 'PKN-IN-RANGE-PARTIAL',
        'party_name' => 'Outlet Sebagian',
        'transaction_date' => '2026-08-10 10:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 200000,
        'paid_amount' => 50000,
        'deduction_amount' => 0,
        'remaining_amount' => 150000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);
    $paid = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_ROUTE_SALE,
        'source_id' => 8103,
        'source_code' => 'PJS-IN-RANGE-PAID',
        'party_name' => 'Outlet Lunas',
        'transaction_date' => '2026-08-15 16:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 300000,
        'paid_amount' => 300000,
        'deduction_amount' => 0,
        'remaining_amount' => 0,
        'status' => FinancialBalance::STATUS_PAID,
    ]);
    Pelunasan::create([
        'kode_pelunasan' => 'PLN-TEST-PAID-TRANSFER',
        'financial_balance_id' => $paid->id,
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'nama_user' => 'Tester',
        'tanggal_pelunasan' => '2026-08-15 17:00:00',
        'metode' => Pelunasan::METHOD_PAYMENT,
        'metode_pembayaran' => 'transfer',
        'total_bayar' => 300000,
        'saldo_sebelum' => 300000,
        'saldo_sesudah' => 0,
        'pelunasan_penuh' => true,
        'status' => Pelunasan::STATUS_POSTED,
    ]);
    FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_id' => 8104,
        'source_code' => 'PB-WRONG-ACCOUNT',
        'party_name' => 'Distributor Bukan Piutang',
        'transaction_date' => '2026-08-12 11:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 400000,
        'paid_amount' => 100000,
        'deduction_amount' => 0,
        'remaining_amount' => 300000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);

    $this->actingAs($user)
        ->get(route('pelunasan.piutang', [
            'from_date' => '2026-08-05',
            'to_date' => '2026-08-20',
            'status' => [FinancialBalance::STATUS_PARTIAL, FinancialBalance::STATUS_PAID],
        ]))
        ->assertOk()
        ->assertSee($partial->source_code)
        ->assertSee($paid->source_code)
        ->assertDontSee($outsideRange->source_code)
        ->assertDontSee('PB-WRONG-ACCOUNT')
        ->assertSee('name="from_date"', false)
        ->assertSee('name="to_date"', false)
        ->assertSee('name="status[]"', false)
        ->assertSee('name="ids[]"', false)
        ->assertSee('Cetak Nota Terpilih')
        ->assertSee(route('pelunasan.print'), false);
});

it('prints selected piutang and utang notes in separate landscape recap tables', function () {
    $user = User::factory()->create();
    $credit = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => 8201,
        'source_code' => 'PKN-PRINT-CREDIT',
        'party_name' => 'Outlet Print Kredit',
        'transaction_date' => '2026-08-08 09:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 500000,
        'paid_amount' => 200000,
        'deduction_amount' => 50000,
        'remaining_amount' => 250000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);
    $giro = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_ROUTE_SALE,
        'source_id' => 8202,
        'source_code' => 'PJS-PRINT-GIRO',
        'party_name' => 'Outlet Print Giro',
        'transaction_date' => '2026-08-12 14:00:00',
        'payment_type' => 'Giro',
        'original_amount' => 600000,
        'paid_amount' => 100000,
        'deduction_amount' => 0,
        'remaining_amount' => 500000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);
    $payable = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_id' => 8203,
        'source_code' => 'PB-PRINT-UTANG',
        'party_name' => 'Distributor Print',
        'transaction_date' => '2026-08-14 10:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 700000,
        'paid_amount' => 0,
        'deduction_amount' => 0,
        'remaining_amount' => 700000,
        'status' => FinancialBalance::STATUS_UNPAID,
    ]);

    $this->actingAs($user)
        ->get(route('pelunasan.print', [
            'jenis' => FinancialBalance::TYPE_RECEIVABLE,
            'ids' => [$credit->id, $giro->id],
        ]))
        ->assertOk()
        ->assertSee('Rekap Piutang')
        ->assertSee('Nama Outlet')
        ->assertSee('Total Piutang')
        ->assertSee('Tunai / Trans')
        ->assertSee('Giro')
        ->assertSee('Sisa Piutang')
        ->assertSee('Grand Total Piutang')
        ->assertSee('<td class="manual-entry"></td>', false)
        ->assertDontSee('Jenis Bayar')
        ->assertDontSee('Potong Nota')
        ->assertDontSee('<th>Status</th>', false)
        ->assertSee($credit->source_code)
        ->assertSee($giro->source_code)
        ->assertDontSee($payable->source_code)
        ->assertSee('08-08-2026')
        ->assertSee('12-08-2026')
        ->assertSee('@page { size: 210mm 330mm;', false)
        ->assertSee('font-family: Arial, Helvetica, sans-serif !important', false)
        ->assertSee('font-size: 13px !important;', false);

    $this->actingAs($user)
        ->get(route('pelunasan.print', [
            'jenis' => FinancialBalance::TYPE_PAYABLE,
            'ids' => [$payable->id],
        ]))
        ->assertOk()
        ->assertSee('Rekap Utang')
        ->assertSee('Distributor')
        ->assertSee('Total Utang')
        ->assertDontSee('Sisa Utang')
        ->assertSee('Grand Total Utang')
        ->assertSee($payable->source_code)
        ->assertDontSee($credit->source_code);
});

it('adds multiple manually selected piutang notes from other wilayahs without duplicates', function () {
    config(['view.compiled' => sys_get_temp_dir()]);

    $user = User::factory()->create();
    $wilayahA = Wilayah::create(['nama_wilayah' => 'Wilayah A Manual Test']);
    $wilayahB = Wilayah::create(['nama_wilayah' => 'Wilayah B Manual Test']);
    $wilayahC = Wilayah::create(['nama_wilayah' => 'Wilayah C Manual Test']);
    $status = StatusOutlet::create(['nama_status_outlet' => 'Grosir Manual Test']);
    $outletA = Outlet::create(['nama_outlet' => 'Outlet A Manual Test', 'id_status_outlet' => $status->id, 'id_wilayah' => $wilayahA->id, 'no_telp' => '081234560001']);
    $outletB = Outlet::create(['nama_outlet' => 'Outlet B Manual Test', 'id_status_outlet' => $status->id, 'id_wilayah' => $wilayahB->id, 'no_telp' => '081234560002']);
    $outletC = Outlet::create(['nama_outlet' => 'Outlet C Manual Test', 'id_status_outlet' => $status->id, 'id_wilayah' => $wilayahC->id, 'no_telp' => '081234560003']);
    $attributes = [
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
        'transaction_date' => '2026-08-10 10:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 100000,
        'paid_amount' => 0,
        'deduction_amount' => 0,
        'remaining_amount' => 100000,
        'status' => FinancialBalance::STATUS_UNPAID,
    ];
    $wilayahANota = FinancialBalance::create($attributes + [
        'source_id' => 9001, 'source_code' => 'PKN-WILAYAH-A-MANUAL', 'outlet_id' => $outletA->id, 'party_name' => $outletA->nama_outlet,
    ]);
    $wilayahBNota = FinancialBalance::create($attributes + [
        'source_id' => 9002, 'source_code' => 'PKN-WILAYAH-B-MANUAL', 'outlet_id' => $outletB->id, 'party_name' => $outletB->nama_outlet,
    ]);
    $wilayahCNota = FinancialBalance::create($attributes + [
        'source_id' => 9003, 'source_code' => 'PKN-WILAYAH-C-MANUAL', 'outlet_id' => $outletC->id, 'party_name' => $outletC->nama_outlet,
    ]);

    $response = $this->actingAs($user)->get(route('pelunasan.piutang', [
        'wilayah_ids' => [$wilayahA->id],
        'manual_nota' => [$wilayahBNota->source_code, $wilayahCNota->source_code, '', $wilayahBNota->source_code],
    ]))->assertOk();

    expect($response->viewData('records')->getCollection()->modelKeys())
        ->toContain($wilayahANota->id, $wilayahBNota->id, $wilayahCNota->id)
        ->and($response->viewData('records')->total())->toBe(3)
        ->and($response->viewData('totalOriginal'))->toBe(300000);
    $response->assertSee('id="toggle-manual-nota"', false)
        ->assertSee('name="manual_nota[]"', false)
        ->assertSee('+ Tambah Nota')
        ->assertSee('name="wilayah_ids[]"', false)
        ->assertSee('name="wilayah_id" value="'.$wilayahA->id.'"', false);

    $this->get(route('pelunasan.print', [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE,
        'ids' => [$wilayahANota->id, $wilayahBNota->id],
        'wilayah_id' => $wilayahA->id,
    ]))->assertOk()->assertSee('Wilayah: Wilayah A Manual Test')
        ->assertSee($wilayahANota->source_code)->assertSee($wilayahBNota->source_code)
        ->assertSee('@page { size: 210mm 330mm; margin: 8mm 5mm; }', false);

    $this->get(route('pelunasan.print', [
        'jenis' => FinancialBalance::TYPE_RECEIVABLE, 'ids' => [$wilayahANota->id],
    ]))->assertOk()->assertDontSee('Wilayah:');

    $duplicateResponse = $this->actingAs($user)->get(route('pelunasan.piutang', [
        'wilayah_ids' => [$wilayahA->id],
        'manual_nota' => $wilayahANota->source_code,
    ]))->assertOk();
    expect($duplicateResponse->viewData('records')->total())->toBe(1)
        ->and($duplicateResponse->viewData('records')->getCollection()->modelKeys())->toBe([$wilayahANota->id]);

    $legacyScalarResponse = $this->actingAs($user)->get(route('pelunasan.piutang', [
        'wilayah_ids' => [$wilayahA->id],
        'manual_nota' => $wilayahBNota->source_code,
    ]))->assertOk();
    expect($legacyScalarResponse->viewData('records')->total())->toBe(2)
        ->and($legacyScalarResponse->viewData('records')->getCollection()->modelKeys())->toContain($wilayahBNota->id);
});
