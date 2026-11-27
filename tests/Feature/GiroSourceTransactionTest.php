<?php

use App\FinancialBalanceService;
use App\Models\Barang;
use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\JenisPembayaran;
use App\Models\Karyawan;
use App\Models\Outlet;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\PembelianBarang;
use App\Models\StatusKaryawan;
use App\Models\StatusOutlet;
use App\Models\Satuan;
use App\Models\TblBelibarang;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Models\User;
use App\Models\Wilayah;

function giroSourceContext(): array
{
    $user = User::factory()->create();
    $wilayah = Wilayah::create(['nama_wilayah' => 'Wilayah Giro Test']);
    $outletStatus = StatusOutlet::create(['nama_status_outlet' => 'Grosir Giro Test']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Giro Test',
        'id_status_outlet' => $outletStatus->id,
        'id_wilayah' => $wilayah->id,
        'no_telp' => '081234567890',
    ]);
    $distributor = Distributor::create([
        'nama_distributor' => 'Distributor Giro Test',
        'no_telp' => '081234567891',
    ]);
    $satuan = Satuan::create(['dus' => 1, 'pack' => 6, 'pcs' => 12]);
    $barang = Barang::create([
        'nama_barang' => 'Barang Giro Test',
        'id_satuan' => $satuan->id,
        'qtystok' => 20,
        'stok_sub' => 0,
        'stok_super_sub' => 0,
        'harga_modal' => 100,
        'harga_jual_dus' => 100,
        'grand_total' => 2000,
    ]);

    $driverStatus = StatusKaryawan::create(['nama_status_karyawan' => 'Driver Giro Test']);
    $salesStatus = StatusKaryawan::create(['nama_status_karyawan' => 'Sales Giro Test']);
    $helperStatus = StatusKaryawan::create(['nama_status_karyawan' => 'Helper Giro Test']);
    $driver = Karyawan::create(['nama_karyawan' => 'Driver Giro Test', 'id_status_karyawan' => $driverStatus->id, 'no_telp' => '08111']);
    $sales = Karyawan::create(['nama_karyawan' => 'Sales Giro Test', 'id_status_karyawan' => $salesStatus->id, 'no_telp' => '08222']);
    $helper = Karyawan::create(['nama_karyawan' => 'Helper Giro Test', 'id_status_karyawan' => $helperStatus->id, 'no_telp' => '08333']);
    $route = TblBarangkeluar::create([
        'NO_NOTA_K' => 1,
        'KD_NOTA_K' => 'BK-PMD/1026-GIRO-01',
        'ID_WILAYAH' => $wilayah->id,
        'ID_ADMIN' => $user->id,
        'ID_SUPIR' => $driver->id,
        'ID_SALES' => $sales->id,
        'ID_HELPER' => $helper->id,
        'TGL_TRANSAKSI' => '2026-10-05',
        'WKT_TRANSAKSI' => '08:00:00',
        'NO_PLAT' => 'DD 1000 XX',
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'INFO_BARANGKELUAR' => [],
        'BIAYA_OPERASIONAL' => [],
        'SISA_STOK' => [],
    ]);
    $routeItem = TblBarangkeluarItem::create([
        'BARANG_KELUAR_ID' => $route->id,
        'KD_NOTA_K' => $route->KD_NOTA_K,
        'ID_BARANG' => $barang->id,
        'QTY' => 10,
        'SISA_QTY' => 10,
        'JENIS' => 'dus',
        'NAMA_SATUAN' => 'DUS',
        'INFO_BARANG' => ['nama_barang' => $barang->nama_barang],
    ]);

    return compact('user', 'wilayah', 'outlet', 'distributor', 'barang', 'route', 'routeItem');
}

function giroSourcePayment(string $name = 'Giro'): JenisPembayaran
{
    $payment = JenisPembayaran::where('nama_jenis', 'Giro')->first();

    if ($payment) {
        $payment->update(['nama_jenis' => $name]);

        return $payment->fresh();
    }

    return JenisPembayaran::create(['nama_jenis' => $name]);
}

function giroSourcePayload(string $source, array $context, int $paymentId, ?string $noGiro = null): array
{
    $common = ['jenis_pembayaran_id' => $paymentId, 'hari_cair_giro' => now()->addDays(5)->toDateString()];
    if ($noGiro !== null) {
        $common['no_giro'] = $noGiro;
    }

    return match ($source) {
        'purchase' => array_merge($common, [
            'kd_nota_p' => 'PB-PMD/1026-0001',
            'distributor_id' => $context['distributor']->id,
            'items' => [[
                'barang_id' => $context['barang']->id,
                'nama_barang' => $context['barang']->nama_barang,
                'qty' => 1,
                'jenis' => 'dus',
                'harga_beli' => 100,
            ]],
        ]),
        'office' => array_merge($common, [
            'kd_nota_beli' => 'PKN-PMD/1026-0001',
            'tanggal_penjualan' => '2026-10-05 10:00:00',
            'outlet_id' => $context['outlet']->id,
            'items' => [[
                'barang_id' => $context['barang']->id,
                'nama_barang' => $context['barang']->nama_barang,
                'qty' => 1,
                'jenis' => 'dus',
                'harga_jual' => 100,
            ]],
            'diskon_potongan' => 0,
            'ppn' => 0,
        ]),
        'sales' => array_merge($common, [
            'kd_nota_p' => 'PJS-PMD/1026-0001',
            'barang_keluar_id' => $context['route']->id,
            'tanggal_penjualan' => '2026-10-05 10:00:00',
            'outlet_id' => $context['outlet']->id,
            'items' => [[
                'barang_keluar_item_id' => $context['routeItem']->id,
                'qty' => 1,
                'harga_jual' => 100,
            ]],
            'bonus' => [],
            'diskon_potongan' => 0,
            'ppn' => 0,
        ]),
        default => throw new InvalidArgumentException('Unknown test source.'),
    };
}

function postGiroSource(string $source, array $payload, array $context)
{
    return match ($source) {
        'purchase' => test()->actingAs($context['user'])->post(route('pembelian_barang.store'), $payload),
        'office' => test()->actingAs($context['user'])->post(route('penjualan_kantor.store'), $payload),
        'sales' => test()->actingAs($context['user'])->post(route('penjualan_sales.store'), $payload),
    };
}

it('requires a nonblank giro number for each original giro transaction', function (string $source) {
    $context = giroSourceContext();
    $payment = giroSourcePayment();

    postGiroSource($source, giroSourcePayload($source, $context, $payment->id), $context)
        ->assertSessionHasErrors('no_giro');

    postGiroSource($source, giroSourcePayload($source, $context, $payment->id, '   '), $context)
        ->assertSessionHasErrors('no_giro');
})->with(['purchase', 'office', 'sales']);

it('records the giro number and full original balance for each source transaction', function (string $source) {
    $context = giroSourceContext();
    $payment = giroSourcePayment('  gIrO  ');
    $payload = giroSourcePayload($source, $context, $payment->id, '  GIRO-ORIGINAL-1  ');

    postGiroSource($source, $payload, $context)
        ->assertSessionHasNoErrors();

    $sourceType = match ($source) {
        'purchase' => FinancialBalance::SOURCE_PURCHASE,
        'office' => FinancialBalance::SOURCE_OFFICE_SALE,
        'sales' => FinancialBalance::SOURCE_ROUTE_SALE,
    };
    $balance = FinancialBalance::where('source_type', $sourceType)->sole();
    $hold = GiroHold::where('financial_balance_id', $balance->id)->sole();

    expect($hold->no_giro)->toBe('GIRO-ORIGINAL-1')
        ->and($hold->amount)->toBe($balance->remaining_amount)
        ->and($hold->clearing_date->toDateString())->toBe($payload['hari_cair_giro'])
        ->and($balance->due_date->toDateString())->toBe($payload['hari_cair_giro']);
})->with(['purchase', 'office', 'sales']);

it('leaves non-giro source transactions valid without a giro number', function (string $source) {
    $context = giroSourceContext();
    $payment = JenisPembayaran::where('nama_jenis', 'Cash')->firstOrFail();

    postGiroSource($source, giroSourcePayload($source, $context, $payment->id), $context)
        ->assertSessionHasNoErrors();

    expect(GiroHold::count())->toBe(0);
})->with(['purchase', 'office', 'sales']);

it('clears a zero-day original giro on its issue date for each source transaction', function (string $source) {
    $context = giroSourceContext();
    $payment = giroSourcePayment('gIrO');
    $payload = giroSourcePayload($source, $context, $payment->id, 'GIRO-ZERO-DAY');
    $payload['hari_cair_giro'] = now()->toDateString();
    if (in_array($source, ['office', 'sales'], true)) {
        $payload['tanggal_penjualan'] = now()->format('Y-m-d H:i:s');
    }

    postGiroSource($source, $payload, $context)->assertSessionHasNoErrors();

    $hold = GiroHold::sole();
    expect($hold->clearing_date->toDateString())->toBe($hold->issued_at->toDateString())
        ->and($hold->statusAt($hold->issued_at))->toBe(GiroHold::STATUS_HOLD);
})->with(['purchase', 'office', 'sales']);

it('renders a nomor giro field on all three source transaction forms', function (string $source) {
    $context = giroSourceContext();
    $routeName = match ($source) {
        'purchase' => 'pembelian_barang.index',
        'office' => 'penjualan_kantor.create',
        'sales' => 'penjualan_sales.create',
    };

    $this->actingAs($context['user'])
        ->get(route($routeName))
        ->assertOk()
        ->assertSee('name="no_giro"', false)
        ->assertSee('Nomor Giro');
})->with(['purchase', 'office', 'sales']);

it('blocks editing a source transaction after its giro is placed on hold', function (string $source) {
    $context = giroSourceContext();
    $payment = giroSourcePayment();
    $payload = giroSourcePayload($source, $context, $payment->id, 'GIRO-LOCKED');
    postGiroSource($source, $payload, $context)->assertSessionHasNoErrors();

    [$url, $errorKey] = match ($source) {
        'purchase' => [route('pembelian_barang.update', PembelianBarang::where('kd_nota_p', $payload['kd_nota_p'])->sole()), 'pembelian'],
        'office' => [route('penjualan_kantor.update', PenjualanKantor::where('kd_nota_beli', $payload['kd_nota_beli'])->sole()), 'penjualan_kantor'],
        'sales' => [route('penjualan_sales.update', PenjualanSales::where('kd_nota_p', $payload['kd_nota_p'])->sole()), 'penjualan_sales'],
    };

    $this->actingAs($context['user'])
        ->put($url, $payload)
        ->assertSessionHasErrors($errorKey);
})->with(['purchase', 'office', 'sales']);

it('blocks cancelling a sales note after its giro is placed on hold', function () {
    $context = giroSourceContext();
    $payment = giroSourcePayment();
    $payload = giroSourcePayload('sales', $context, $payment->id, 'GIRO-LOCKED-CANCEL');
    postGiroSource('sales', $payload, $context)->assertSessionHasNoErrors();
    $sale = PenjualanSales::where('kd_nota_p', $payload['kd_nota_p'])->sole();

    $this->actingAs($context['user'])
        ->post(route('penjualan_sales.cancel', $sale))
        ->assertSessionHasErrors('penjualan_sales');

    expect($sale->fresh()->sts_batal)->toBeFalse();
});

it('preserves a financial balance referenced by giro hold history during cleanup', function () {
    $context = giroSourceContext();
    $payment = giroSourcePayment();
    $payload = giroSourcePayload('purchase', $context, $payment->id, 'GIRO-PRESERVE-BALANCE');
    postGiroSource('purchase', $payload, $context)->assertSessionHasNoErrors();
    $ledger = TblBelibarang::where('KD_NOTA_P', $payload['kd_nota_p'])->sole();
    $balance = FinancialBalance::where('source_type', FinancialBalance::SOURCE_PURCHASE)
        ->where('source_id', $ledger->id)
        ->sole();

    $ledger->update(['sts_batal' => true]);
    app(FinancialBalanceService::class)->syncPurchase($ledger->fresh(['distributor', 'jenisPembayaran']));

    expect(FinancialBalance::find($balance->id))->not->toBeNull()
        ->and(GiroHold::where('financial_balance_id', $balance->id)->exists())->toBeTrue();
});
