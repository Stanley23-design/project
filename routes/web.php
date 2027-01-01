<?php

use App\Http\Controllers\BarangController;
use App\Http\Controllers\BarangStockHistoryController;
use App\Http\Controllers\BiayaOperasionalController;
use App\Http\Controllers\BiayaPengeluaranController;
use App\Http\Controllers\DailyClosingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseBackupController;
use App\Http\Controllers\DistributorController;
use App\Http\Controllers\JenisPembayaranController;
use App\Http\Controllers\KaryawanController;
use App\Http\Controllers\KekuranganBarangController;
use App\Http\Controllers\OutletController;
use App\Http\Controllers\PelunasanController;
use App\Http\Controllers\PaymentCorrectionController;
use App\Http\Controllers\PembelianBarangController;
use App\Http\Controllers\PenjualanKantorController;
use App\Http\Controllers\PenjualanSalesController;
use App\Http\Controllers\ProfitReportController;
use App\Http\Controllers\PotongNotaController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReturBarangController;
use App\Http\Controllers\SalesIncentiveController;
use App\Http\Controllers\SatuanController;
use App\Http\Controllers\StatusKaryawanController;
use App\Http\Controllers\StatusOutletController;
use App\Http\Controllers\TblBarangkeluarController;
use App\Http\Controllers\TblKelebihanbarangController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\WilayahController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified', 'page.access'])
    ->name('dashboard');

Route::middleware(['auth', 'page.access'])->group(function () {

    Route::prefix('satuan')->name('satuan.')->group(function () {
        Route::get('/', [SatuanController::class, 'index'])->name('index');
        Route::post('/store', [SatuanController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [SatuanController::class, 'edit'])->name('edit');
        Route::put('/{id}', [SatuanController::class, 'update'])->name('update');
        Route::delete('/{id}', [SatuanController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('barang')->name('barang.')->group(function () {
        Route::get('/', [BarangController::class, 'index'])->name('index');
        Route::get('/kartu-stok', [BarangStockHistoryController::class, 'index'])->name('stock_history');
        Route::get('/nonaktif', [BarangController::class, 'inactive'])->name('inactive');
        Route::get('/retur-stock-options', [BarangController::class, 'returStockOptions'])->name('retur_stock_options');
        Route::patch('/{id}/aktivasi', [BarangController::class, 'updateActivation'])->middleware('admin.only')->name('aktivasi');
        Route::post('/store', [BarangController::class, 'store'])->name('store');
        Route::post('/send-to-retur-stock', [BarangController::class, 'sendToReturStock'])->name('send_to_retur_stock');
        Route::get('/{id}/edit', [BarangController::class, 'edit'])->name('edit');
        Route::put('/{id}', [BarangController::class, 'update'])->name('update');
        Route::delete('/{id}', [BarangController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('wilayah')->name('wilayah.')->group(function () {
        Route::get('/', [WilayahController::class, 'index'])->name('index');
        Route::get('/nonaktif', [WilayahController::class, 'inactive'])->name('inactive');
        Route::patch('/{id}/aktivasi', [WilayahController::class, 'updateActivation'])->middleware('admin.only')->name('aktivasi');
        Route::post('/store', [WilayahController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [WilayahController::class, 'edit'])->name('edit');
        Route::put('/{id}', [WilayahController::class, 'update'])->name('update');
        Route::delete('/{id}', [WilayahController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('jenispembayaran')->name('jenispembayaran.')->group(function () {
        Route::get('/', [JenisPembayaranController::class, 'index'])->name('index');
        Route::post('/store', [JenisPembayaranController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [JenisPembayaranController::class, 'edit'])->name('edit');
        Route::put('/{id}', [JenisPembayaranController::class, 'update'])->name('update');
        Route::delete('/{id}', [JenisPembayaranController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('status-outlet')->name('status_outlet.')->group(function () {
        Route::get('/', [StatusOutletController::class, 'index'])->name('index');
        Route::post('/store', [StatusOutletController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [StatusOutletController::class, 'edit'])->name('edit');
        Route::put('/{id}', [StatusOutletController::class, 'update'])->name('update');
        Route::delete('/{id}', [StatusOutletController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('status-karyawan')->name('status_karyawan.')->group(function () {
        Route::get('/', [StatusKaryawanController::class, 'index'])->name('index');
        Route::post('/store', [StatusKaryawanController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [StatusKaryawanController::class, 'edit'])->name('edit');
        Route::put('/{id}', [StatusKaryawanController::class, 'update'])->name('update');
        Route::delete('/{id}', [StatusKaryawanController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('karyawan')->name('karyawan.')->group(function () {
        Route::get('/', [KaryawanController::class, 'index'])->name('index');
        Route::post('/store', [KaryawanController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [KaryawanController::class, 'edit'])->name('edit');
        Route::put('/{id}', [KaryawanController::class, 'update'])->name('update');
        Route::delete('/{id}', [KaryawanController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('outlet')->name('outlet.')->group(function () {
        Route::get('/', [OutletController::class, 'index'])->name('index');
        Route::get('/nonaktif', [OutletController::class, 'inactive'])->name('inactive');
        Route::patch('/{id}/aktivasi', [OutletController::class, 'updateActivation'])->middleware('admin.only')->name('aktivasi');
        Route::post('/store', [OutletController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [OutletController::class, 'edit'])->name('edit');
        Route::put('/{id}', [OutletController::class, 'update'])->name('update');
        Route::delete('/{id}', [OutletController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('distributor')->name('distributor.')->group(function () {
        Route::get('/', [DistributorController::class, 'index'])->name('index');
        Route::post('/store', [DistributorController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [DistributorController::class, 'edit'])->name('edit');
        Route::put('/{id}', [DistributorController::class, 'update'])->name('update');
        Route::delete('/{id}', [DistributorController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('pembelian-barang')->name('pembelian_barang.')->group(function () {
        Route::get('/distributor-options', [PembelianBarangController::class, 'distributorOptions'])->withoutMiddleware('page.access')->name('distributor_options');
        Route::get('/', [PembelianBarangController::class, 'create'])->name('index');
        Route::post('/store', [PembelianBarangController::class, 'store'])->name('store');
        Route::get('/rekap', [PembelianBarangController::class, 'rekap'])->name('rekap');
        Route::get('/cetak-rekap', [PembelianBarangController::class, 'printSelected'])->name('print');
        Route::get('/detail/{pembelianBarang}/cetak', [PembelianBarangController::class, 'printSingle'])->name('print_single');
        Route::get('/detail/{pembelianBarang}/edit', [PembelianBarangController::class, 'edit'])->middleware('edit.access:pembelian_barang_rekap')->name('edit');
        Route::put('/detail/{pembelianBarang}', [PembelianBarangController::class, 'update'])->middleware('edit.access:pembelian_barang_rekap')->name('update');
        Route::get('/detail/{pembelianBarang}', [PembelianBarangController::class, 'show'])->name('show');
        Route::get('/barang/{nama_barang}', [PembelianBarangController::class, 'getBarangByName'])->name('getBarangByName');
        Route::post('/barang/update-harga', [PembelianBarangController::class, 'updateHargaModal'])->name('updateHargaModal');
    });

    Route::prefix('barang-keluar')->name('tbl_barangkeluar.')->group(function () {
        Route::get('/', [TblBarangkeluarController::class, 'index'])->name('index');
        Route::get('/create', [TblBarangkeluarController::class, 'create'])->name('create');
        Route::post('/store', [TblBarangkeluarController::class, 'store'])->name('store');
        Route::get('/search-barang', [TblBarangkeluarController::class, 'searchBarang'])->name('searchBarang');
        Route::get('/nonaktif', [TblBarangkeluarController::class, 'inactive'])->name('inactive');
        Route::patch('/{id}/aktivasi', [TblBarangkeluarController::class, 'updateActivation'])->middleware('admin.only')->name('aktivasi');
        Route::get('/{id}/edit', [TblBarangkeluarController::class, 'edit'])->middleware('edit.access:barang_keluar_rekap')->name('edit');
        Route::put('/{id}', [TblBarangkeluarController::class, 'update'])->middleware('edit.access:barang_keluar_rekap')->name('update');
        Route::get('/{id}', [TblBarangkeluarController::class, 'detail'])->name('detail');
        Route::post('/{id}/batalkan', [TblBarangkeluarController::class, 'batalkan'])->name('batalkan');
        Route::post('/{id}/closing', [TblBarangkeluarController::class, 'closing'])->name('closing');
        Route::put('/{id}/sisa-stok', [TblBarangkeluarController::class, 'updateSisaStok'])->name('updateSisaStok');
    });

    Route::prefix('penjualan-kantor')->name('penjualan_kantor.')->group(function () {
        Route::get('/outlet-options', [PenjualanKantorController::class, 'outletOptions'])->withoutMiddleware('page.access')->name('outlet_options');
        Route::get('/create', [PenjualanKantorController::class, 'create'])->name('create');
        Route::post('/store', [PenjualanKantorController::class, 'store'])->name('store');
        Route::get('/rekap', [PenjualanKantorController::class, 'rekap'])->name('rekap');
        Route::get('/cetak-rekap', [PenjualanKantorController::class, 'printSelected'])->name('print');
        Route::get('/detail/{penjualanKantor}/edit', [PenjualanKantorController::class, 'edit'])->middleware('edit.access:penjualan_kantor_rekap')->name('edit');
        Route::put('/detail/{penjualanKantor}', [PenjualanKantorController::class, 'update'])->middleware('edit.access:penjualan_kantor_rekap')->name('update');
        Route::get('/detail/{penjualanKantor}/cetak', [PenjualanKantorController::class, 'printSingle'])->name('print_single');
        Route::get('/detail/{penjualanKantor}', [PenjualanKantorController::class, 'show'])->name('show');
    });

    Route::prefix('penjualan-sales')->name('penjualan_sales.')->group(function () {
        Route::get('/input-options/{resource}', [PenjualanSalesController::class, 'inputOptions'])->withoutMiddleware('page.access')->name('input_options');
        Route::get('/rekap-options/{resource}', [PenjualanSalesController::class, 'recapOptions'])->name('recap_options');
        Route::get('/create', [PenjualanSalesController::class, 'create'])->name('create');
        Route::get('/route/{barangKeluar}', [PenjualanSalesController::class, 'routeDetails'])->name('route_details');
        Route::post('/store', [PenjualanSalesController::class, 'store'])->name('store');
        Route::get('/rekap', [PenjualanSalesController::class, 'rekap'])->name('rekap');
        Route::get('/cetak-rekap', [PenjualanSalesController::class, 'printSelected'])->name('print');
        Route::get('/{penjualanSales}/edit', [PenjualanSalesController::class, 'edit'])->middleware('edit.access:penjualan_sales_rekap')->name('edit');
        Route::put('/{penjualanSales}', [PenjualanSalesController::class, 'update'])->middleware('edit.access:penjualan_sales_rekap')->name('update');
        Route::get('/{penjualanSales}/cetak', [PenjualanSalesController::class, 'printSingle'])->name('print_single');
        Route::get('/{penjualanSales}', [PenjualanSalesController::class, 'show'])->name('show');
        Route::post('/{penjualanSales}/batalkan', [PenjualanSalesController::class, 'cancel'])->name('cancel');
    });

    Route::prefix('kelebihan-barang')->name('tbl_kelebihanbarang.')->group(function () {
        Route::get('/', [TblKelebihanbarangController::class, 'index'])->name('index');
        Route::get('/penjualan-outlet', [TblKelebihanbarangController::class, 'outletSales'])->name('outlet_sales');
        Route::get('/penjualan-outlet/cetak-terpilih', [TblKelebihanbarangController::class, 'printOutletSalesSelected'])->name('outlet_sales.print');
        Route::get('/proses/{process}/cetak', [TblKelebihanbarangController::class, 'outletSalePrint'])->name('processes.print');
        Route::get('/proses/{process}', [TblKelebihanbarangController::class, 'outletSaleShow'])->name('processes.show');
        Route::get('/create', [TblKelebihanbarangController::class, 'create'])->name('create');
        Route::post('/store', [TblKelebihanbarangController::class, 'store'])->name('store');
        Route::get('/get-barang-keluar', [TblKelebihanbarangController::class, 'getBarangKeluar'])->name('getBarangKeluar');
        Route::get('/{tblKelebihanbarang}/penjualan-outlet', [TblKelebihanbarangController::class, 'outletSaleForm'])
            ->name('outlet_sale.create');
        Route::post('/{tblKelebihanbarang}/penjualan-outlet', [TblKelebihanbarangController::class, 'storeOutletSale'])
            ->name('outlet_sale.store');
        Route::post('/proses/{process}/batalkan', [TblKelebihanbarangController::class, 'cancelOutletSale'])
            ->name('processes.cancel');
        Route::post('/{tblKelebihanbarang}/kembali-stok', [TblKelebihanbarangController::class, 'returnStock'])
            ->name('return_stock');
        Route::post('/{tblKelebihanbarang}/batalkan', [TblKelebihanbarangController::class, 'cancel'])
            ->name('cancel');
        Route::get('/{tblKelebihanbarang}/cetak', [TblKelebihanbarangController::class, 'print'])
            ->name('print');
        Route::get('/{tblKelebihanbarang}', [TblKelebihanbarangController::class, 'show'])->name('show');
    });

    Route::prefix('kekurangan-barang')->name('kekurangan_barang.')->group(function () {
        Route::get('/', [KekuranganBarangController::class, 'index'])->name('index');
        Route::get('/create', [KekuranganBarangController::class, 'create'])->name('create');
        Route::post('/', [KekuranganBarangController::class, 'store'])->name('store');
        Route::get('/barang-kembali', [KekuranganBarangController::class, 'stockReturns'])->name('stock_returns');
        Route::get('/barang-kembali/cetak-terpilih', [KekuranganBarangController::class, 'printStockReturnsSelected'])->name('stock_returns.print');
        Route::get('/penalti-sales', [KekuranganBarangController::class, 'salesPenalties'])->name('sales_penalties');
        Route::get('/penalti-sales/cetak-terpilih', [KekuranganBarangController::class, 'printSalesPenaltiesSelected'])->name('sales_penalties.print');
        Route::get('/penjualan-outlet', [KekuranganBarangController::class, 'outletSales'])->name('outlet_sales');
        Route::get('/penjualan-outlet/cetak-terpilih', [KekuranganBarangController::class, 'printOutletSalesSelected'])->name('outlet_sales.print');
        Route::get('/processes/{process}/cetak', [KekuranganBarangController::class, 'processPrint'])->name('processes.print');
        Route::get('/processes/{process}', [KekuranganBarangController::class, 'processShow'])->name('processes.show');
        Route::post('/processes/{process}/cancel', [KekuranganBarangController::class, 'cancelProcess'])->name('processes.cancel');
        Route::get('/{kekuranganBarang}/process/{type}', [KekuranganBarangController::class, 'processForm'])->name('process');
        Route::post('/{kekuranganBarang}/resolutions', [KekuranganBarangController::class, 'storeResolution'])
            ->name('resolutions.store');
        Route::post('/{kekuranganBarang}/cancel', [KekuranganBarangController::class, 'cancel'])->name('cancel');
        Route::get('/{kekuranganBarang}', [KekuranganBarangController::class, 'show'])->name('show');
    });

    Route::prefix('biaya-operasional')->name('biaya_operasional.')->group(function () {
        Route::get('/', [BiayaOperasionalController::class, 'index'])->name('index');
        Route::get('/cetak-rekap', [BiayaOperasionalController::class, 'printSelected'])->name('print');
        Route::get('/create', [BiayaOperasionalController::class, 'create'])->name('create');
        Route::post('/', [BiayaOperasionalController::class, 'store'])->name('store');
        Route::get('/{record}/cetak', [BiayaOperasionalController::class, 'cetak'])->name('cetak');
        Route::get('/{record}', [BiayaOperasionalController::class, 'show'])->name('show');
    });

    Route::prefix('biaya-pengeluaran')->name('biaya_pengeluaran.')->group(function () {
        Route::get('/', [BiayaPengeluaranController::class, 'index'])->name('index');
        Route::get('/create', [BiayaPengeluaranController::class, 'create'])->name('create');
        Route::post('/', [BiayaPengeluaranController::class, 'store'])->name('store');
        Route::get('/cetak-terpilih', [BiayaPengeluaranController::class, 'printSelected'])->name('print.selected');
        Route::get('/{biayaPengeluaran}/edit', [BiayaPengeluaranController::class, 'edit'])->name('edit');
        Route::put('/{biayaPengeluaran}', [BiayaPengeluaranController::class, 'update'])->name('update');
        Route::get('/{biayaPengeluaran}/cetak', [BiayaPengeluaranController::class, 'cetak'])->name('cetak');
        Route::get('/{biayaPengeluaran}', [BiayaPengeluaranController::class, 'show'])->name('show');
    });

    Route::prefix('closing-harian')->name('daily_closing.')->group(function () {
        Route::get('/', [DailyClosingController::class, 'index'])->name('index');
        Route::post('/', [DailyClosingController::class, 'store'])->name('store');
        Route::get('/rekap', [DailyClosingController::class, 'rekap'])->name('rekap');
        Route::get('/{dailyClosing}', [DailyClosingController::class, 'show'])->name('show');
        Route::post('/{dailyClosing}/backup', [DailyClosingController::class, 'backup'])->name('backup');
    });

    Route::prefix('laporan-profit')->name('laporan_profit.')->group(function () {
        Route::get('/', [ProfitReportController::class, 'index'])->name('index');
    });

    Route::prefix('retur-barang')->name('retur_barang.')->group(function () {
        Route::get('/route-options', [ReturBarangController::class, 'routeOptions'])->withoutMiddleware('page.access')->name('route_options');
        Route::get('/party-options', [ReturBarangController::class, 'partyOptions'])->withoutMiddleware('page.access')->name('party_options');
        Route::get('/', [ReturBarangController::class, 'index'])->name('index');
        Route::get('/create', [ReturBarangController::class, 'create'])->name('create');
        Route::get('/kantor/create', [ReturBarangController::class, 'createKantor'])->name('kantor.create');
        Route::get('/barang-keluar/create', [ReturBarangController::class, 'createBarangKeluar'])->name('barang_keluar.create');
        Route::get('/distributor/create', [ReturBarangController::class, 'createDistributor'])->name('distributor.create');
        Route::post('/distributor', [ReturBarangController::class, 'storeDistributor'])->name('distributor.store');
        Route::get('/stok', [ReturBarangController::class, 'stock'])->name('stock');
        Route::post('/stok/process', [ReturBarangController::class, 'storeStockProcess'])->name('stock.process');
        Route::get('/pemutihan', [ReturBarangController::class, 'pemutihan'])->name('pemutihan');
        Route::get('/pemutihan/detail/{process}', [ReturBarangController::class, 'pemutihanDetail'])->name('pemutihan.detail');
        Route::get('/pemutihan/cetak-terpilih', [ReturBarangController::class, 'printSelectedPemutihan'])->name('pemutihan.print');
        Route::post('/', [ReturBarangController::class, 'store'])->name('store');
        Route::get('/{returBarang}/cetak', [ReturBarangController::class, 'printSingle'])->name('print_single');
        Route::get('/{returBarang}', [ReturBarangController::class, 'show'])->name('show');
        Route::post('/{returBarang}/processes', [ReturBarangController::class, 'storeProcess'])->name('processes.store');
    });

    Route::prefix('potong-nota')->name('potong_nota.')->group(function () {
        Route::get('/options/{source}/{resource}', [PotongNotaController::class, 'selectionOptions'])->name('selection_options');
        Route::get('/penjualan-kantor', [PotongNotaController::class, 'kantor'])->name('kantor');
        Route::get('/penjualan-kantor/cetak-rekap', [PotongNotaController::class, 'printKantorSelected'])->name('kantor.print');
        Route::get('/barang-keluar', [PotongNotaController::class, 'barangKeluar'])->name('barang_keluar');
        Route::get('/barang-keluar/cetak-rekap', [PotongNotaController::class, 'printSalesSelected'])->name('barang_keluar.print');
        Route::get('/distributor', [PotongNotaController::class, 'distributor'])->name('distributor');
        Route::post('/customer', [PotongNotaController::class, 'storeCustomer'])->name('customer.store');
        Route::post('/distributor', [PotongNotaController::class, 'storeDistributor'])->name('distributor.store');
    });

    Route::prefix('pelunasan')->name('pelunasan.')->group(function () {
        Route::get('/koreksi/{type}/{id}', [PaymentCorrectionController::class, 'edit'])->name('correction.edit');
        Route::put('/koreksi/{type}/{id}', [PaymentCorrectionController::class, 'update'])->name('correction.update');
        Route::get('/riwayat-giro/{id}', [PaymentCorrectionController::class, 'giroHistory'])->name('correction.giro_history');
        Route::get('/party-options', [PelunasanController::class, 'partyOptions'])->name('party_options');
        Route::get('/status-party-options', [PelunasanController::class, 'statusPartyOptions'])->withoutMiddleware('page.access')->name('status_party_options');
        Route::get('/', [PelunasanController::class, 'index'])->name('index');
        Route::get('/histori', [PelunasanController::class, 'history'])->name('histori');
        Route::post('/', [PelunasanController::class, 'store'])->name('store');
        Route::get('/cetak-rekap', [PelunasanController::class, 'printSelected'])->name('print');
        Route::get('/nota/{financialBalance}', [PelunasanController::class, 'show'])->name('show');
        Route::get('/status-piutang', [PelunasanController::class, 'piutang'])->name('piutang');
        Route::get('/status-utang', [PelunasanController::class, 'utang'])->name('utang');
        Route::get('/status-hold-piutang-giro', [PelunasanController::class, 'holdPiutangGiro'])->name('status_hold_piutang');
        Route::get('/status-hold-utang-giro', [PelunasanController::class, 'holdUtangGiro'])->name('status_hold_utang');
        Route::get('/hold-giro/{accountType}/{financialBalance}/bayar', [PelunasanController::class, 'createGiroClearing'])
            ->whereIn('accountType', ['piutang', 'utang'])->name('giro_payment.create');
        Route::post('/hold-giro/{accountType}/{financialBalance}/bayar', [PelunasanController::class, 'storeGiroClearing'])
            ->whereIn('accountType', ['piutang', 'utang'])->name('giro_payment.store');
    });

    Route::prefix('insentif-sales')->name('sales_incentive.')->group(function () {
        Route::get('/pengaturan', [SalesIncentiveController::class, 'settings'])->name('settings');
        Route::put('/pengaturan', [SalesIncentiveController::class, 'updateSettings'])->name('settings.update');
        Route::get('/rekap', [SalesIncentiveController::class, 'recap'])->name('recap');
    });

    Route::prefix('user-management')->name('user_management.')->middleware('admin.only')->group(function () {
        Route::get('/create', [UserManagementController::class, 'create'])->name('create');
        Route::post('/', [UserManagementController::class, 'store'])->name('store');
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::get('/{user}/edit-access', [UserManagementController::class, 'editAccess'])->name('edit_access');
        Route::put('/{user}/edit-access', [UserManagementController::class, 'updateEditAccess'])->name('update_edit_access');
        Route::delete('/{user}', [UserManagementController::class, 'destroy'])->name('destroy');
        Route::get('/{user}', [UserManagementController::class, 'show'])->name('show');
    });

    Route::prefix('database-backup')->name('database_backup.')->middleware('admin.only')->group(function () {
        Route::get('/', [DatabaseBackupController::class, 'index'])->name('index');
        Route::post('/', [DatabaseBackupController::class, 'store'])->name('store');
        Route::get('/download/{filename}', [DatabaseBackupController::class, 'download'])->name('download');
        Route::delete('/{filename}', [DatabaseBackupController::class, 'destroy'])->name('destroy');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
