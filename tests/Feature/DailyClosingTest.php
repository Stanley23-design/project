<?php

use App\DailyClosingCalculator;
use App\Models\Barang;
use App\Models\BiayaPengeluaran;
use App\Models\DailyClosing;
use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\KekuranganBarang;
use App\Models\KekuranganBarangProcess;
use App\Models\KekuranganBarangResolution;
use App\Models\OperationalExpenseEntry;
use App\Models\Outlet;
use App\Models\Pelunasan;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\ReturBarang;
use App\Models\ReturBarangProcess;
use App\Models\Satuan;
use App\Models\StatusOutlet;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Models\TblBelibarang;
use App\Models\TblPenjualankantor;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\DatabaseBackupService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('saves the closing before creating a backup for a user with closing-page access', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-06 12:00:00', 'Asia/Makassar'));
    User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create([
        'is_admin' => false,
        'page_access' => ['closing_summary'],
    ]);
    $filename = 'projectt_backup_20260706_120000.sql.gz';

    $backupService = Mockery::mock(DatabaseBackupService::class);
    $backupService->shouldReceive('create')
        ->once()
        ->with('closing', false)
        ->andReturnUsing(function () use ($filename) {
            expect(DailyClosing::whereDate('closing_date', '2026-07-06')->exists())->toBeTrue();

            return ['filename' => $filename];
        });
    $this->app->instance(DatabaseBackupService::class, $backupService);

    $response = $this->actingAs($user)
        ->post(route('daily_closing.store'), ['closing_date' => '2026-07-06']);

    $closing = DailyClosing::whereDate('closing_date', '2026-07-06')->firstOrFail();
    $response->assertRedirect(route('daily_closing.show', $closing))
        ->assertSessionHas('success', fn (string $message) => str_contains($message, $filename))
        ->assertSessionMissing('backup_error');

    $this->actingAs($user)
        ->get(route('daily_closing.show', $closing))
        ->assertOk()
        ->assertSee('Sudah Closing');
});

it('keeps a closing saved and offers a retry when its backup fails', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-06 12:00:00', 'Asia/Makassar'));
    User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create([
        'is_admin' => false,
        'page_access' => ['closing_summary'],
    ]);
    $attempt = 0;

    $backupService = Mockery::mock(DatabaseBackupService::class);
    $backupService->shouldReceive('create')
        ->twice()
        ->with('closing', false)
        ->andReturnUsing(function () use (&$attempt) {
            $attempt++;

            if ($attempt === 1) {
                throw new RuntimeException('Backup directory is unavailable.');
            }

            return ['filename' => 'projectt_backup_20260706_120100.sql.gz'];
        });
    $this->app->instance(DatabaseBackupService::class, $backupService);

    $this->actingAs($user)
        ->post(route('daily_closing.store'), ['closing_date' => '2026-07-06'])
        ->assertRedirect()
        ->assertSessionHas('backup_error');

    $closing = DailyClosing::whereDate('closing_date', '2026-07-06')->firstOrFail();
    $savedFreshMoney = $closing->fresh_money;

    $this->actingAs($user)
        ->get(route('daily_closing.show', $closing))
        ->assertOk()
        ->assertSee('Ulangi Backup')
        ->assertSee(route('daily_closing.backup', $closing), false);

    $this->actingAs($user)
        ->post(route('daily_closing.backup', $closing))
        ->assertRedirect(route('daily_closing.show', $closing))
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'projectt_backup_20260706_120100.sql.gz'))
        ->assertSessionMissing('backup_error');

    expect($closing->fresh()->fresh_money)->toBe($savedFreshMoney);
});

it('groups every source by system input day and calculates fresh money once', function () {
    $inputTime = CarbonImmutable::parse('2026-07-06 01:00:00', 'UTC');
    $this->travelTo($inputTime);

    $user = User::factory()->create(['name' => 'Admin Closing', 'is_admin' => true]);
    $cash = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();
    $credit = JenisPembayaran::where('nama_jenis', 'Kredit')->firstOrFail();
    $distributor = Distributor::create([
        'nama_distributor' => 'Supplier Closing',
        'no_telp' => '081200000001',
    ]);
    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar']);
    $statusOutlet = StatusOutlet::create(['nama_status_outlet' => 'Grosir']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Closing',
        'id_status_outlet' => $statusOutlet->id,
        'id_wilayah' => $wilayah->id,
        'no_telp' => '081200000002',
    ]);
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $bonusProduct = Barang::create([
        'nama_barang' => 'Bonus Closing',
        'id_satuan' => $satuan->id,
        'qtystok' => 10,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 11000,
        'grand_total' => 110000,
    ]);
    $barangKeluar = TblBarangkeluar::create([
        'NO_NOTA_K' => 1,
        'KD_NOTA_K' => 'BK-PMD/0726-9001',
        'ID_ADMIN' => $user->id,
        'TGL_TRANSAKSI' => '2026-07-05',
        'WKT_TRANSAKSI' => '08:00:00',
        'UANG_TITIPAN' => 0,
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'BIAYA_OPERASIONAL' => [],
    ]);
    $routeLine = TblBarangkeluarItem::create([
        'BARANG_KELUAR_ID' => $barangKeluar->id,
        'KD_NOTA_K' => $barangKeluar->KD_NOTA_K,
        'ID_BARANG' => $bonusProduct->id,
        'QTY' => 10,
        'SISA_QTY' => 10,
        'JENIS' => 'dus',
        'NAMA_SATUAN' => 'DUS',
        'INFO_BARANG' => ['nama_barang' => $bonusProduct->nama_barang],
    ]);

    TblBelibarang::create([
        'kd_nota_p' => 'PB-PMD/0726-9001',
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'distributor_id' => $distributor->id,
        'nama_distributor' => $distributor->nama_distributor,
        'jenis_pembayaran_id' => $cash->id,
        'total_bayar' => 100000,
        'sts_lunas' => true,
        'tgl_lunas' => $inputTime,
        'sts_batal' => false,
        'bonus' => [[
            'barang_id' => $bonusProduct->id,
            'nama_barang' => $bonusProduct->nama_barang,
            'qty' => 1,
            'jenis' => 'dus',
            'harga_modal_snapshot' => 5000,
            'total_nilai' => 5000,
        ]],
    ]);
    TblBelibarang::create([
        'kd_nota_p' => 'PB-PMD/0726-9002',
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'distributor_id' => $distributor->id,
        'nama_distributor' => $distributor->nama_distributor,
        'jenis_pembayaran_id' => $credit->id,
        'total_bayar' => 200000,
        'sts_lunas' => false,
        'sts_batal' => false,
    ]);

    $officeCash = PenjualanKantor::create([
        'kd_nota_beli' => 'PKN-PMD/0726-9001',
        'tanggal_penjualan' => '2026-07-05 09:00:00',
        'outlet_id' => $outlet->id,
        'items' => [],
        'grand_total' => 300000,
    ]);
    TblPenjualankantor::create([
        'kd_nota_beli' => $officeCash->kd_nota_beli,
        'nama_user' => $user->name,
        'jenis_pembayaran_id' => $cash->id,
        'sts_lunas' => true,
        'tgl_lunas' => $inputTime,
        'sts_batal' => false,
        'bonus' => [[
            'barang_id' => $bonusProduct->id,
            'nama_barang' => $bonusProduct->nama_barang,
            'qty' => 1,
            'jenis' => 'dus',
            'harga_modal_snapshot' => 7000,
            'total_nilai' => 7000,
        ]],
    ]);

    $officeCredit = PenjualanKantor::create([
        'kd_nota_beli' => 'PKN-PMD/0726-9002',
        'tanggal_penjualan' => '2026-07-05 09:30:00',
        'outlet_id' => $outlet->id,
        'items' => [],
        'grand_total' => 250000,
    ]);
    TblPenjualankantor::create([
        'kd_nota_beli' => $officeCredit->kd_nota_beli,
        'nama_user' => $user->name,
        'jenis_pembayaran_id' => $credit->id,
        'sts_lunas' => false,
        'sts_batal' => false,
    ]);

    $routeCashSale = PenjualanSales::create([
        'kd_nota_p' => 'PJS-PMD/0726-9001',
        'barang_keluar_id' => $barangKeluar->id,
        'kd_nota_k' => $barangKeluar->KD_NOTA_K,
        'outlet_id' => $outlet->id,
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'jenis_pembayaran_id' => $cash->id,
        'tanggal_penjualan' => '2026-07-05 10:00:00',
        'subtotal' => 500000,
        'total_bayar' => 500000,
        'sts_lunas' => true,
        'tgl_lunas' => $inputTime,
        'sts_batal' => false,
    ]);
    $routeCashSale->bonuses()->create([
        'barang_keluar_item_id' => $routeLine->id,
        'barang_id' => $bonusProduct->id,
        'qty' => 1,
        'jenis' => 'dus',
        'nama_satuan' => 'DUS',
        'harga_snapshot' => 11000,
        'total_nilai' => 11000,
        'info_barang' => ['nama_barang' => $bonusProduct->nama_barang],
    ]);
    PenjualanSales::create([
        'kd_nota_p' => 'PJS-PMD/0726-9002',
        'barang_keluar_id' => $barangKeluar->id,
        'kd_nota_k' => $barangKeluar->KD_NOTA_K,
        'outlet_id' => $outlet->id,
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'jenis_pembayaran_id' => $credit->id,
        'tanggal_penjualan' => '2026-07-05 10:30:00',
        'subtotal' => 400000,
        'total_bayar' => 400000,
        'sts_lunas' => false,
        'sts_batal' => false,
    ]);

    $receivable = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
        'source_id' => 9001,
        'source_code' => 'PIUTANG-9001',
        'outlet_id' => $outlet->id,
        'party_name' => $outlet->nama_outlet,
        'transaction_date' => '2026-07-01 00:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 100000,
        'paid_amount' => 60000,
        'remaining_amount' => 40000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);
    $payable = FinancialBalance::create([
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'source_type' => FinancialBalance::SOURCE_PURCHASE,
        'source_id' => 9002,
        'source_code' => 'UTANG-9002',
        'distributor_id' => $distributor->id,
        'party_name' => $distributor->nama_distributor,
        'transaction_date' => '2026-07-01 00:00:00',
        'payment_type' => 'Kredit',
        'original_amount' => 100000,
        'paid_amount' => 70000,
        'remaining_amount' => 30000,
        'status' => FinancialBalance::STATUS_PARTIAL,
    ]);

    Pelunasan::create([
        'kode_pelunasan' => 'PLN-PMD/0726-9001',
        'financial_balance_id' => $receivable->id,
        'account_type' => FinancialBalance::TYPE_RECEIVABLE,
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'tanggal_pelunasan' => '2026-07-06 12:00:00',
        'metode' => 'cash',
        'total_bayar' => 60000,
        'saldo_sebelum' => 100000,
        'saldo_sesudah' => 40000,
        'status' => Pelunasan::STATUS_POSTED,
    ]);
    Pelunasan::create([
        'kode_pelunasan' => 'PLN-PMD/0726-9002',
        'financial_balance_id' => $payable->id,
        'account_type' => FinancialBalance::TYPE_PAYABLE,
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'tanggal_pelunasan' => '2026-07-06 12:30:00',
        'metode' => 'transfer',
        'total_bayar' => 70000,
        'saldo_sebelum' => 100000,
        'saldo_sesudah' => 30000,
        'status' => Pelunasan::STATUS_POSTED,
    ]);

    $shortage = KekuranganBarang::create([
        'kode_kekurangan' => 'KB-PMD/0726-9001',
        'barang_keluar_id' => $barangKeluar->id,
        'kd_nota_k' => $barangKeluar->KD_NOTA_K,
        'user_id' => $user->id,
        'tanggal_rekonsiliasi' => '2026-07-05 13:00:00',
        'status' => KekuranganBarang::STATUS_RESOLVED,
    ]);
    KekuranganBarangProcess::create([
        'kekurangan_barang_id' => $shortage->id,
        'reference_code' => 'PJS-PMD/0726-9901',
        'resolution_type' => KekuranganBarangResolution::TYPE_SALES_CHARGE,
        'user_id' => $user->id,
        'transaction_at' => '2026-07-05 13:30:00',
        'total_amount' => 20000,
        'status' => KekuranganBarangProcess::STATUS_ACTIVE,
    ]);

    OperationalExpenseEntry::create([
        'barang_keluar_id' => $barangKeluar->id,
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'amount_before' => 0,
        'amount_after' => 30000,
        'amount_delta' => 30000,
        'details' => ['items' => [['komponen' => 'Solar', 'harga' => 30000]]],
    ]);
    BiayaPengeluaran::create([
        'KD_NOTA_BK' => 'BP-PMD/0726-9001',
        'ID_ADMIN' => $user->id,
        'NAMA_ADMIN' => $user->name,
        'TGL_TRANSAKSI' => '2026-07-05',
        'WKT_TRANSAKSI' => '14:00:00',
        'TOTAL_BAYAR' => 40000,
    ]);

    $retur = ReturBarang::create([
        'kode_retur' => 'RTR-PMD/0726-9001',
        'source_type' => ReturBarang::SOURCE_SALES,
        'barang_keluar_id' => $barangKeluar->id,
        'outlet_id' => $outlet->id,
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'tanggal_retur' => '2026-07-06 08:00:00',
        'status' => ReturBarang::STATUS_RECEIVED,
    ]);
    $returItem = $retur->items()->create([
        'barang_id' => $bonusProduct->id,
        'nama_barang' => $bonusProduct->nama_barang,
        'qty_dijual' => 2,
        'qty_retur' => 2,
        'qty_sisa' => 2,
        'jenis' => 'dus',
        'nama_satuan' => 'DUS',
        'harga_satuan' => 11000,
        'nilai_retur' => 22000,
        'kondisi' => 'rusak',
        'alasan' => 'Barang rusak',
    ]);
    $returStock = $returItem->stock()->create([
        'barang_id' => $bonusProduct->id,
        'kode_retur' => $retur->kode_retur,
        'nama_barang' => $bonusProduct->nama_barang,
        'jenis' => 'dus',
        'nama_satuan' => 'DUS',
        'qty_diterima' => 2,
        'qty_sisa' => 2,
    ]);
    $damagedProcess = $retur->processes()->create([
        'kode_proses' => 'PRT-PMD/0726-9001',
        'process_type' => ReturBarangProcess::TYPE_DAMAGED,
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'tanggal_proses' => '2026-07-06 09:00:00',
        'nilai_transaksi' => 22000,
        'status' => ReturBarangProcess::STATUS_ACTIVE,
    ]);
    $damagedProcess->items()->create([
        'retur_stock_id' => $returStock->id,
        'barang_id' => $bonusProduct->id,
        'nama_barang' => $bonusProduct->nama_barang,
        'qty' => 2,
        'jenis' => 'dus',
        'nama_satuan' => 'DUS',
        'harga_satuan' => 11000,
        'total_nilai' => 22000,
    ]);

    $summary = app(DailyClosingCalculator::class)->calculate('2026-07-06');

    expect($summary['purchases_cash_transfer'])->toBe(100000)
        ->and($summary['purchases_credit_giro'])->toBe(200000)
        ->and($summary['sales_cash_transfer'])->toBe(800000)
        ->and($summary['sales_credit_giro'])->toBe(650000)
        ->and($summary['receivable_payments'])->toBe(60000)
        ->and($summary['payable_payments'])->toBe(70000)
        ->and($summary['sales_expenses'])->toBe(20000)
        ->and($summary['operational_expenses'])->toBe(30000)
        ->and($summary['other_expenses'])->toBe(40000)
        ->and($summary['purchase_bonus_value'])->toBe(5000)
        ->and($summary['sales_bonus_value'])->toBe(18000)
        ->and($summary['retur_damage_loss'])->toBe(22000)
        ->and($summary['total_inflow'])->toBe(880000)
        ->and($summary['total_outflow'])->toBe(240000)
        ->and($summary['fresh_money'])->toBe(640000)
        ->and($summary['calculation_details']['retur_damage']['affects_fresh_money'])->toBeFalse()
        ->and($summary['calculation_details']['fresh_money_formula']['information_only'])->toContain('retur_damage_loss')
        ->and($summary['calculation_details']['sales']['office_cash_transfer'])->toBe(300000)
        ->and($summary['calculation_details']['sales']['route_cash_transfer'])->toBe(500000)
        ->and($summary['calculation_details']['bonus']['purchase'])->toBe(5000)
        ->and($summary['calculation_details']['bonus']['office_sales'])->toBe(7000)
        ->and($summary['calculation_details']['bonus']['route_sales'])->toBe(11000);

    $this->actingAs($user)
        ->get(route('daily_closing.index', ['date' => '2026-07-06']))
        ->assertOk()
        ->assertSee('Closing / Summary Report')
        ->assertSee('Bonus Barang Masuk (Informasi)')
        ->assertSee('Bonus Penjualan Kantor / Sales (Informasi)')
        ->assertSee('Pemutihan / Barang Rusak (Informasi)')
        ->assertSee('Pemutihan / Barang Rusak (Informasi saja)')
        ->assertSee('Rp 640.000,-')
        ->assertSee('Closing menyimpan snapshot permanen dan membuat backup database di folder POS_BACKUP.');

    $this->actingAs($user)
        ->post(route('daily_closing.store'), ['closing_date' => '2026-07-06'])
        ->assertRedirect();

    $closing = DailyClosing::whereDate('closing_date', '2026-07-06')->firstOrFail();
    expect($closing->fresh_money)->toBe(640000)
        ->and($closing->retur_damage_loss)->toBe(22000)
        ->and($closing->sales_cash_transfer)->toBe(800000)
        ->and($closing->purchase_bonus_value)->toBe(5000)
        ->and($closing->sales_bonus_value)->toBe(18000);

    PenjualanSales::create([
        'kd_nota_p' => 'PJS-PMD/0726-9003',
        'barang_keluar_id' => $barangKeluar->id,
        'kd_nota_k' => $barangKeluar->KD_NOTA_K,
        'outlet_id' => $outlet->id,
        'user_id' => $user->id,
        'nama_user' => $user->name,
        'jenis_pembayaran_id' => $cash->id,
        'tanggal_penjualan' => '2026-07-06 15:00:00',
        'subtotal' => 900000,
        'total_bayar' => 900000,
        'sts_lunas' => true,
        'sts_batal' => false,
    ]);

    $this->actingAs($user)
        ->get(route('daily_closing.show', $closing))
        ->assertOk()
        ->assertSee('Sudah Closing')
        ->assertSee('Rp 640.000,-')
        ->assertDontSee('Rp 1.500.000,-');

    $this->travelTo(CarbonImmutable::parse('2026-07-06 17:00:00', 'UTC'));
    $nextDay = app(DailyClosingCalculator::class)->calculate('2026-07-07');
    expect($nextDay['fresh_money'])->toBe(0)
        ->and($nextDay['sales_cash_transfer'])->toBe(0);

    $this->actingAs($user)
        ->get(route('daily_closing.index'))
        ->assertOk()
        ->assertSee('value="2026-07-07"', false)
        ->assertSee('Rp 0,-');

    $this->actingAs($user)
        ->get(route('daily_closing.rekap', [
            'from_date' => '2026-07-01',
            'to_date' => '2026-07-31',
        ]))
        ->assertOk()
        ->assertSee('Rekap Closing Harian')
        ->assertSee('Bonus Masuk')
        ->assertSee('Bonus Penjualan')
        ->assertSee('06/07/2026')
        ->assertSee('Rp 640.000,-');
});
