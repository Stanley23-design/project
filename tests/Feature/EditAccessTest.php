<?php

use App\Models\Distributor;
use App\Models\Outlet;
use App\Models\PembelianBarang;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\Barang;
use App\Models\Satuan;
use App\Models\StatusOutlet;
use App\Models\TblBelibarang;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Models\TblPenjualankantor;
use App\Models\User;
use App\Models\Wilayah;

function transactionEditAccessFixture(): array
{
    $pageKeys = [
        'pembelian_barang_rekap',
        'penjualan_kantor_rekap',
        'barang_keluar_rekap',
        'penjualan_sales_rekap',
    ];

    $admin = User::factory()->create(['is_admin' => true]);
    $viewer = User::factory()->create([
        'page_access' => $pageKeys,
        'edit_access' => [],
    ]);
    $editor = User::factory()->create([
        'page_access' => $pageKeys,
        'edit_access' => $pageKeys,
    ]);

    $wilayah = Wilayah::create(['nama_wilayah' => 'Makassar']);
    $statusOutlet = StatusOutlet::create(['nama_status_outlet' => 'Grosir']);
    $outlet = Outlet::create([
        'nama_outlet' => 'Outlet Edit Access Test',
        'id_status_outlet' => $statusOutlet->id,
        'id_wilayah' => $wilayah->id,
        'no_telp' => 812345678,
    ]);
    $distributor = Distributor::create([
        'nama_distributor' => 'Distributor Edit Access Test',
        'no_telp' => '0812345678',
    ]);
    $satuan = Satuan::create(['dus' => 1, 'pack' => 10, 'pcs' => 100]);
    $barang = Barang::create([
        'nama_barang' => 'Barang Edit Access Test',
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

    $purchase = PembelianBarang::create([
        'kd_nota_p' => 'PB-PMD/1026-7001',
        'distributor_id' => $distributor->id,
        'items' => [],
        'grand_total' => 0,
        'bonus' => [],
    ]);
    TblBelibarang::create([
        'kd_nota_p' => $purchase->kd_nota_p,
        'user_id' => $admin->id,
        'nama_user' => $admin->name,
        'distributor_id' => $distributor->id,
        'nama_distributor' => $distributor->nama_distributor,
        'info_distributor' => [],
        'total_bayar' => 0,
        'sts_batal' => false,
        'bonus' => [],
    ]);

    $officeSale = PenjualanKantor::create([
        'kd_nota_beli' => 'PKN-PMD/1026-7001',
        'tanggal_penjualan' => now(),
        'outlet_id' => $outlet->id,
        'items' => [],
        'grand_total' => 0,
        'insentif_enabled' => false,
        'insentif_rate' => 0,
    ]);
    TblPenjualankantor::create([
        'kd_nota_beli' => $officeSale->kd_nota_beli,
        'nama_user' => $admin->name,
        'bonus' => [],
        'sts_batal' => false,
    ]);

    $route = TblBarangkeluar::create([
        'NO_NOTA_K' => 7001,
        'KD_NOTA_K' => 'BK-PMD/1026-7001',
        'ID_WILAYAH' => $wilayah->id,
        'ID_ADMIN' => $admin->id,
        'TGL_TRANSAKSI' => '2026-10-07',
        'WKT_TRANSAKSI' => '09:00:00',
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'INFO_BARANGKELUAR' => [],
        'BIAYA_OPERASIONAL' => [['komponen' => 'Solar', 'harga' => 500]],
        'SISA_STOK' => [],
    ]);
    TblBarangkeluarItem::create([
        'BARANG_KELUAR_ID' => $route->id,
        'KD_NOTA_K' => $route->KD_NOTA_K,
        'ID_BARANG' => $barang->id,
        'QTY' => 2,
        'SISA_QTY' => 2,
        'JENIS' => 'dus',
        'NAMA_SATUAN' => 'DUS',
        'INFO_BARANG' => ['nama_barang' => $barang->nama_barang],
    ]);

    $salesSale = PenjualanSales::create([
        'kd_nota_p' => 'PJS-PMD/1026-7001',
        'barang_keluar_id' => $route->id,
        'kd_nota_k' => $route->KD_NOTA_K,
        'outlet_id' => $outlet->id,
        'user_id' => $admin->id,
        'nama_user' => $admin->name,
        'wilayah_id' => $wilayah->id,
        'tanggal_penjualan' => now(),
        'info_penjualan' => [],
        'sts_batal' => false,
    ]);

    return compact('admin', 'viewer', 'editor', 'purchase', 'officeSale', 'route', 'salesSale');
}

it('keeps transaction detail pages visible while hiding only the Edit buttons without edit access', function () {
    $context = transactionEditAccessFixture();
    $details = [
        ['pembelian_barang.show', 'pembelian_barang.edit', $context['purchase']],
        ['penjualan_kantor.show', 'penjualan_kantor.edit', $context['officeSale']],
        ['tbl_barangkeluar.detail', 'tbl_barangkeluar.edit', $context['route']],
        ['penjualan_sales.show', 'penjualan_sales.edit', $context['salesSale']],
    ];

    foreach ($details as [$showRoute, $editRoute, $record]) {
        $this->actingAs($context['viewer'])
            ->get(route($showRoute, $record))
            ->assertOk()
            ->assertDontSee(route($editRoute, $record), false);
    }

    $this->actingAs($context['viewer'])
        ->get(route('tbl_barangkeluar.detail', $context['route']))
        ->assertSee('Closing')
        ->assertSee('Batalkan Transaksi')
        ->assertSee('Edit Biaya');
});

it('forbids direct GET edit and PUT update requests without the matching grant', function () {
    $context = transactionEditAccessFixture();
    $routes = [
        ['pembelian_barang.edit', 'pembelian_barang.update', $context['purchase']],
        ['penjualan_kantor.edit', 'penjualan_kantor.update', $context['officeSale']],
        ['tbl_barangkeluar.edit', 'tbl_barangkeluar.update', $context['route']],
        ['penjualan_sales.edit', 'penjualan_sales.update', $context['salesSale']],
    ];

    foreach ($routes as [$editRoute, $updateRoute, $record]) {
        $this->actingAs($context['viewer'])
            ->get(route($editRoute, $record))
            ->assertForbidden();
        $this->actingAs($context['viewer'])
            ->put(route($updateRoute, $record), [])
            ->assertForbidden();
    }
});

it('shows Edit buttons and permits edit routes when the user has the explicit grants', function () {
    $context = transactionEditAccessFixture();
    $details = [
        ['pembelian_barang.show', 'pembelian_barang.edit', $context['purchase']],
        ['penjualan_kantor.show', 'penjualan_kantor.edit', $context['officeSale']],
        ['tbl_barangkeluar.detail', 'tbl_barangkeluar.edit', $context['route']],
        ['penjualan_sales.show', 'penjualan_sales.edit', $context['salesSale']],
    ];
    $updates = [
        ['pembelian_barang.update', $context['purchase']],
        ['penjualan_kantor.update', $context['officeSale']],
        ['tbl_barangkeluar.update', $context['route']],
        ['penjualan_sales.update', $context['salesSale']],
    ];

    foreach ($details as [$showRoute, $editRoute, $record]) {
        $this->actingAs($context['editor'])
            ->get(route($showRoute, $record))
            ->assertOk()
            ->assertSee(route($editRoute, $record), false);
        $this->actingAs($context['editor'])
            ->get(route($editRoute, $record))
            ->assertOk();

        $this->actingAs($context['admin'])
            ->get(route($editRoute, $record))
            ->assertOk();
    }

    foreach ($updates as [$updateRoute, $record]) {
        $this->actingAs($context['editor'])
            ->put(route($updateRoute, $record), [])
            ->assertStatus(302);

        $this->actingAs($context['admin'])
            ->put(route($updateRoute, $record), [])
            ->assertStatus(302);
    }
});
