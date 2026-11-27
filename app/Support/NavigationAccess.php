<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class NavigationAccess
{
    public static function editableTransactionPages(): array
    {
        return [
            'pembelian_barang_rekap' => 'Rekap Barang Masuk',
            'penjualan_kantor_rekap' => 'Rekap Penjualan Kantor',
            'barang_keluar_rekap' => 'Rekap Barang Keluar',
            'penjualan_sales_rekap' => 'Rekap Penjualan Sales',
        ];
    }

    public static function pageSections(): array
    {
        return [
            'Utama' => [
                'dashboard' => 'Dashboard',
            ],
            'Master Data' => [
                'satuan' => 'Data Satuan',
                'barang' => 'Data Barang',
                'wilayah' => 'Data Wilayah',
                'jenis_pembayaran' => 'Jenis Pembayaran',
                'distributor' => 'Data Distributor',
                'outlet' => 'Nama Outlet',
                'status_outlet' => 'Status Outlet',
                'karyawan' => 'Nama Karyawan',
                'status_karyawan' => 'Status Karyawan',
            ],
            'Transaksi' => [
                'pembelian_barang_input' => 'Input Barang Masuk',
                'pembelian_barang_rekap' => 'Rekap Barang Masuk',
                'penjualan_kantor_input' => 'Input Penjualan Kantor',
                'penjualan_kantor_rekap' => 'Rekap Penjualan Kantor',
                'barang_keluar_input' => 'Input Barang Keluar',
                'barang_keluar_rekap' => 'Rekap Barang Keluar',
                'penjualan_sales_input' => 'Input Penjualan Sales',
                'penjualan_sales_rekap' => 'Rekap Penjualan Sales',
            ],
            'Kontrol Stok' => [
                'kelebihan_barang_input' => 'Input Kelebihan Barang',
                'kelebihan_barang_rekap' => 'Rekap Kelebihan Barang',
                'kekurangan_barang_input' => 'Input Kekurangan Barang',
                'kekurangan_barang_rekap' => 'Daftar Kekurangan Barang',
                'kekurangan_barang_stock_returns' => 'Barang Kembali',
                'kekurangan_barang_sales_penalties' => 'Penalti Sales',
                'kekurangan_barang_outlet_sales' => 'Penjualan Outlet',
                'retur_kantor' => 'Retur Penjualan Kantor',
                'retur_barang_keluar' => 'Retur Barang Keluar',
                'retur_distributor' => 'Retur Distributor',
                'retur_rekap' => 'Rekap Retur',
                'retur_stok' => 'Retur Stok',
                'retur_pemutihan' => 'Rekap Pemutihan',
            ],
            'Keuangan' => [
                'closing_summary' => 'Closing Summary Hari Ini',
                'closing_rekap' => 'Rekap Closing',
                'laporan_profit' => 'Laporan Profit',
                'potong_nota_kantor' => 'Potong Nota Penjualan Kantor',
                'potong_nota_barang_keluar' => 'Potong Nota Sales / Barang Keluar',
                'potong_nota_distributor' => 'Potong Nota Distributor',
                'pelunasan_input' => 'Proses Pelunasan Nota',
                'pelunasan_piutang' => 'Status Piutang',
                'pelunasan_utang' => 'Status Utang',
                'pelunasan_hold_piutang' => 'Status Hold Piutang Giro',
                'pelunasan_hold_utang' => 'Status Hold Utang Giro',
                'insentif_settings' => 'Pengaturan Insentif',
                'insentif_rekap' => 'Rekap Insentif',
                'biaya_operasional_input' => 'Input Biaya Operasional',
                'biaya_operasional_rekap' => 'Rekap Biaya Operasional',
                'biaya_pengeluaran_input' => 'Input Biaya Pengeluaran',
                'biaya_pengeluaran_rekap' => 'List Biaya Pengeluaran',
            ],
        ];
    }

    public static function allPageKeys(): array
    {
        return collect(self::pageSections())
            ->flatMap(fn (array $pages) => array_keys($pages))
            ->values()
            ->all();
    }

    public static function labelForKey(string $key): string
    {
        foreach (self::pageSections() as $pages) {
            if (array_key_exists($key, $pages)) {
                return $pages[$key];
            }
        }

        return $key;
    }

    public static function defaultRouteNameFor(User $user): string
    {
        if ($user->isAdmin()) {
            return 'dashboard';
        }

        $firstKey = collect($user->page_access ?? [])
            ->first(fn (string $key) => (bool) self::routeNameForKey($key));

        return self::routeNameForKey((string) $firstKey) ?? 'dashboard';
    }

    public static function routeNameForKey(?string $key): ?string
    {
        return match ($key) {
            'dashboard' => 'dashboard',
            'satuan' => 'satuan.index',
            'barang' => 'barang.index',
            'wilayah' => 'wilayah.index',
            'jenis_pembayaran' => 'jenispembayaran.index',
            'distributor' => 'distributor.index',
            'outlet' => 'outlet.index',
            'status_outlet' => 'status_outlet.index',
            'karyawan' => 'karyawan.index',
            'status_karyawan' => 'status_karyawan.index',
            'pembelian_barang_input' => 'pembelian_barang.index',
            'pembelian_barang_rekap' => 'pembelian_barang.rekap',
            'penjualan_kantor_input' => 'penjualan_kantor.create',
            'penjualan_kantor_rekap' => 'penjualan_kantor.rekap',
            'barang_keluar_input' => 'tbl_barangkeluar.create',
            'barang_keluar_rekap' => 'tbl_barangkeluar.index',
            'penjualan_sales_input' => 'penjualan_sales.create',
            'penjualan_sales_rekap' => 'penjualan_sales.rekap',
            'kelebihan_barang_input' => 'tbl_kelebihanbarang.create',
            'kelebihan_barang_rekap' => 'tbl_kelebihanbarang.index',
            'kekurangan_barang_input' => 'kekurangan_barang.create',
            'kekurangan_barang_rekap' => 'kekurangan_barang.index',
            'kekurangan_barang_stock_returns' => 'kekurangan_barang.stock_returns',
            'kekurangan_barang_sales_penalties' => 'kekurangan_barang.sales_penalties',
            'kekurangan_barang_outlet_sales' => 'kekurangan_barang.outlet_sales',
            'retur_kantor' => 'retur_barang.kantor.create',
            'retur_barang_keluar' => 'retur_barang.barang_keluar.create',
            'retur_distributor' => 'retur_barang.distributor.create',
            'retur_rekap' => 'retur_barang.index',
            'retur_stok' => 'retur_barang.stock',
            'retur_pemutihan' => 'retur_barang.pemutihan',
            'closing_summary' => 'daily_closing.index',
            'closing_rekap' => 'daily_closing.rekap',
            'laporan_profit' => 'laporan_profit.index',
            'potong_nota_kantor' => 'potong_nota.kantor',
            'potong_nota_barang_keluar' => 'potong_nota.barang_keluar',
            'potong_nota_distributor' => 'potong_nota.distributor',
            'pelunasan_input' => 'pelunasan.index',
            'pelunasan_piutang' => 'pelunasan.piutang',
            'pelunasan_utang' => 'pelunasan.utang',
            'pelunasan_hold_piutang' => 'pelunasan.status_hold_piutang',
            'pelunasan_hold_utang' => 'pelunasan.status_hold_utang',
            'insentif_settings' => 'sales_incentive.settings',
            'insentif_rekap' => 'sales_incentive.recap',
            'biaya_operasional_input' => 'biaya_operasional.create',
            'biaya_operasional_rekap' => 'biaya_operasional.index',
            'biaya_pengeluaran_input' => 'biaya_pengeluaran.create',
            'biaya_pengeluaran_rekap' => 'biaya_pengeluaran.index',
            default => null,
        };
    }

    public static function keyForRoute(?string $routeName, ?Request $request = null): ?string
    {
        if (!$routeName) {
            return null;
        }

        return match (true) {
            $routeName === 'dashboard' => 'dashboard',

            Str::startsWith($routeName, 'satuan.') => 'satuan',
            Str::startsWith($routeName, 'barang.') => 'barang',
            Str::startsWith($routeName, 'wilayah.') => 'wilayah',
            Str::startsWith($routeName, 'jenispembayaran.') => 'jenis_pembayaran',
            Str::startsWith($routeName, 'distributor.') => 'distributor',
            Str::startsWith($routeName, 'outlet.') => 'outlet',
            Str::startsWith($routeName, 'status_outlet.') => 'status_outlet',
            Str::startsWith($routeName, 'karyawan.') => 'karyawan',
            Str::startsWith($routeName, 'status_karyawan.') => 'status_karyawan',

            in_array($routeName, [
                'pembelian_barang.index',
                'pembelian_barang.store',
                'pembelian_barang.getBarangByName',
                'pembelian_barang.updateHargaModal',
            ], true) => 'pembelian_barang_input',
            Str::startsWith($routeName, 'pembelian_barang.') => 'pembelian_barang_rekap',

            in_array($routeName, ['penjualan_kantor.create', 'penjualan_kantor.store'], true) => 'penjualan_kantor_input',
            Str::startsWith($routeName, 'penjualan_kantor.') => 'penjualan_kantor_rekap',

            in_array($routeName, ['tbl_barangkeluar.create', 'tbl_barangkeluar.store'], true) => 'barang_keluar_input',
            $routeName === 'tbl_barangkeluar.searchBarang' => null,
            Str::startsWith($routeName, 'tbl_barangkeluar.') => 'barang_keluar_rekap',

            in_array($routeName, [
                'penjualan_sales.create',
                'penjualan_sales.route_details',
                'penjualan_sales.store',
            ], true) => 'penjualan_sales_input',
            Str::startsWith($routeName, 'penjualan_sales.') => 'penjualan_sales_rekap',

            in_array($routeName, [
                'tbl_kelebihanbarang.create',
                'tbl_kelebihanbarang.store',
                'tbl_kelebihanbarang.getBarangKeluar',
            ], true) => 'kelebihan_barang_input',
            Str::startsWith($routeName, 'tbl_kelebihanbarang.') => 'kelebihan_barang_rekap',

            in_array($routeName, ['kekurangan_barang.create', 'kekurangan_barang.store'], true) => 'kekurangan_barang_input',
            $routeName === 'kekurangan_barang.stock_returns' => 'kekurangan_barang_stock_returns',
            $routeName === 'kekurangan_barang.sales_penalties' => 'kekurangan_barang_sales_penalties',
            $routeName === 'kekurangan_barang.outlet_sales' => 'kekurangan_barang_outlet_sales',
            Str::startsWith($routeName, 'kekurangan_barang.') => 'kekurangan_barang_rekap',

            $routeName === 'retur_barang.kantor.create' => 'retur_kantor',
            $routeName === 'retur_barang.barang_keluar.create' => 'retur_barang_keluar',
            in_array($routeName, ['retur_barang.create', 'retur_barang.store'], true) => self::returStoreKey($request),
            Str::startsWith($routeName, 'retur_barang.distributor.') => 'retur_distributor',
            $routeName === 'retur_barang.stock' || $routeName === 'retur_barang.stock.process' => 'retur_stok',
            $routeName === 'retur_barang.pemutihan' => 'retur_pemutihan',
            Str::startsWith($routeName, 'retur_barang.') => 'retur_rekap',

            in_array($routeName, ['daily_closing.index', 'daily_closing.store', 'daily_closing.show', 'daily_closing.backup'], true) => 'closing_summary',
            Str::startsWith($routeName, 'daily_closing.') => 'closing_rekap',

            Str::startsWith($routeName, 'laporan_profit.') => 'laporan_profit',

            $routeName === 'potong_nota.kantor' || $routeName === 'potong_nota.kantor.print' => 'potong_nota_kantor',
            $routeName === 'potong_nota.barang_keluar' || $routeName === 'potong_nota.barang_keluar.print' => 'potong_nota_barang_keluar',
            $routeName === 'potong_nota.distributor' || $routeName === 'potong_nota.distributor.store' => 'potong_nota_distributor',
            $routeName === 'potong_nota.customer.store' => self::potongNotaStoreKey($request),

            $routeName === 'pelunasan.index' || $routeName === 'pelunasan.store' => 'pelunasan_input',
            $routeName === 'pelunasan.piutang' => 'pelunasan_piutang',
            $routeName === 'pelunasan.utang' => 'pelunasan_utang',
            $routeName === 'pelunasan.status_hold_piutang' => 'pelunasan_hold_piutang',
            $routeName === 'pelunasan.status_hold_utang' => 'pelunasan_hold_utang',
            in_array($routeName, ['pelunasan.giro_payment.create', 'pelunasan.giro_payment.store'], true)
                => $request?->route('accountType') === 'piutang' ? 'pelunasan_hold_piutang' : 'pelunasan_hold_utang',
            Str::startsWith($routeName, 'pelunasan.') => null,

            $routeName === 'sales_incentive.settings' || $routeName === 'sales_incentive.settings.update' => 'insentif_settings',
            Str::startsWith($routeName, 'sales_incentive.') => 'insentif_rekap',

            $routeName === 'biaya_operasional.create' || $routeName === 'biaya_operasional.store' => 'biaya_operasional_input',
            Str::startsWith($routeName, 'biaya_operasional.') => 'biaya_operasional_rekap',

            $routeName === 'biaya_pengeluaran.create' || $routeName === 'biaya_pengeluaran.store' => 'biaya_pengeluaran_input',
            Str::startsWith($routeName, 'biaya_pengeluaran.') => 'biaya_pengeluaran_rekap',

            default => null,
        };
    }

    public static function keyForUrl(?string $url): ?string
    {
        $path = trim((string) parse_url((string) $url, PHP_URL_PATH), '/');

        return match (true) {
            $path === 'dashboard' => 'dashboard',
            $path === 'satuan' => 'satuan',
            $path === 'barang' => 'barang',
            $path === 'wilayah' => 'wilayah',
            $path === 'jenispembayaran' => 'jenis_pembayaran',
            $path === 'distributor' => 'distributor',
            $path === 'outlet' => 'outlet',
            $path === 'status-outlet' => 'status_outlet',
            $path === 'karyawan' => 'karyawan',
            $path === 'status-karyawan' => 'status_karyawan',
            $path === 'pembelian-barang' => 'pembelian_barang_input',
            $path === 'pembelian-barang/rekap' => 'pembelian_barang_rekap',
            $path === 'penjualan-kantor/create' => 'penjualan_kantor_input',
            $path === 'penjualan-kantor/rekap' => 'penjualan_kantor_rekap',
            $path === 'barang-keluar/create' => 'barang_keluar_input',
            $path === 'barang-keluar' => 'barang_keluar_rekap',
            $path === 'penjualan-sales/create' => 'penjualan_sales_input',
            $path === 'penjualan-sales/rekap' => 'penjualan_sales_rekap',
            $path === 'kelebihan-barang/create' => 'kelebihan_barang_input',
            $path === 'kelebihan-barang' => 'kelebihan_barang_rekap',
            $path === 'kelebihan-barang/penjualan-outlet' => 'kelebihan_barang_rekap',
            $path === 'kekurangan-barang/create' => 'kekurangan_barang_input',
            $path === 'kekurangan-barang' => 'kekurangan_barang_rekap',
            $path === 'kekurangan-barang/barang-kembali' => 'kekurangan_barang_stock_returns',
            $path === 'kekurangan-barang/penalti-sales' => 'kekurangan_barang_sales_penalties',
            $path === 'kekurangan-barang/penjualan-outlet' => 'kekurangan_barang_outlet_sales',
            $path === 'retur-barang/kantor/create' => 'retur_kantor',
            $path === 'retur-barang/barang-keluar/create' => 'retur_barang_keluar',
            $path === 'retur-barang/distributor/create' => 'retur_distributor',
            $path === 'retur-barang' => 'retur_rekap',
            $path === 'retur-barang/stok' => 'retur_stok',
            $path === 'retur-barang/pemutihan' => 'retur_pemutihan',
            $path === 'closing-harian' => 'closing_summary',
            $path === 'closing-harian/rekap' => 'closing_rekap',
            $path === 'laporan-profit' => 'laporan_profit',
            $path === 'potong-nota/penjualan-kantor' => 'potong_nota_kantor',
            $path === 'potong-nota/barang-keluar' => 'potong_nota_barang_keluar',
            $path === 'potong-nota/distributor' => 'potong_nota_distributor',
            $path === 'pelunasan' => 'pelunasan_input',
            $path === 'pelunasan/status-piutang' => 'pelunasan_piutang',
            $path === 'pelunasan/status-utang' => 'pelunasan_utang',
            $path === 'pelunasan/status-hold-piutang-giro' => 'pelunasan_hold_piutang',
            $path === 'pelunasan/status-hold-utang-giro' => 'pelunasan_hold_utang',
            $path === 'insentif-sales/pengaturan' => 'insentif_settings',
            $path === 'insentif-sales/rekap' => 'insentif_rekap',
            $path === 'biaya-operasional/create' => 'biaya_operasional_input',
            $path === 'biaya-operasional' => 'biaya_operasional_rekap',
            $path === 'biaya-pengeluaran/create' => 'biaya_pengeluaran_input',
            $path === 'biaya-pengeluaran' => 'biaya_pengeluaran_rekap',
            default => null,
        };
    }

    private static function returStoreKey(?Request $request): string
    {
        return match ((string) $request?->input('source_type')) {
            'kantor' => 'retur_kantor',
            default => 'retur_barang_keluar',
        };
    }

    private static function potongNotaStoreKey(?Request $request): string
    {
        return match ((string) $request?->input('source_type')) {
            'barang_keluar', 'sales' => 'potong_nota_barang_keluar',
            default => 'potong_nota_kantor',
        };
    }
}
