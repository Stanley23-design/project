@php
    use App\Support\NavigationAccess;

    $sidebarSections = [
        [
            'label' => 'Utama',
            'menus' => [
                [
                    'type' => 'link',
                    'label' => 'Dashboard',
                    'href' => route('dashboard'),
                    'active' => request()->routeIs('dashboard'),
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'master-data',
                    'label' => 'Master Data',
                    'active' => request()->routeIs(
                        'satuan.*',
                        'barang.*',
                        'wilayah.*',
                        'jenispembayaran.*',
                        'distributor.*',
                        'outlet.*',
                        'status_outlet.*',
                        'karyawan.*',
                        'status_karyawan.*'
                    ),
                    'items' => [
                        ['label' => 'Data Satuan', 'href' => route('satuan.index'), 'active' => request()->routeIs('satuan.*')],
                        [
                            'id' => 'data-barang',
                            'label' => 'Data Barang',
                            'active' => request()->routeIs('barang.*'),
                            'children' => [
                                ['label' => 'Input Data Barang', 'href' => route('barang.index'), 'active' => request()->routeIs('barang.index', 'barang.edit')],
                                ['label' => 'Kartu Stok', 'href' => route('barang.stock_history'), 'active' => request()->routeIs('barang.stock_history')],
                            ],
                        ],
                        ['label' => 'Data Wilayah', 'href' => route('wilayah.index'), 'active' => request()->routeIs('wilayah.*')],
                        ['label' => 'Jenis Pembayaran', 'href' => route('jenispembayaran.index'), 'active' => request()->routeIs('jenispembayaran.*')],
                        ['label' => 'Data Distributor', 'href' => route('distributor.index'), 'active' => request()->routeIs('distributor.*')],
                        [
                            'id' => 'data-outlet',
                            'label' => 'Data Outlet',
                            'active' => request()->routeIs('outlet.*', 'status_outlet.*'),
                            'children' => [
                                ['label' => 'Nama Outlet', 'href' => route('outlet.index'), 'active' => request()->routeIs('outlet.*')],
                                ['label' => 'Status Outlet', 'href' => route('status_outlet.index'), 'active' => request()->routeIs('status_outlet.*')],
                            ],
                        ],
                        [
                            'id' => 'data-karyawan',
                            'label' => 'Data Karyawan',
                            'active' => request()->routeIs('karyawan.*', 'status_karyawan.*'),
                            'children' => [
                                ['label' => 'Nama Karyawan', 'href' => route('karyawan.index'), 'active' => request()->routeIs('karyawan.*')],
                                ['label' => 'Status Karyawan', 'href' => route('status_karyawan.index'), 'active' => request()->routeIs('status_karyawan.*')],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        [
            'label' => 'Transaksi',
            'menus' => [
                [
                    'type' => 'dropdown',
                    'id' => 'barang-masuk',
                    'label' => 'Barang Masuk',
                    'active' => request()->routeIs('pembelian_barang.*'),
                    'items' => [
                        ['label' => 'Input Barang Masuk', 'href' => route('pembelian_barang.index'), 'active' => request()->routeIs('pembelian_barang.index')],
                        ['label' => 'Rekap Barang', 'href' => route('pembelian_barang.rekap'), 'active' => request()->routeIs('pembelian_barang.rekap', 'pembelian_barang.show')],
                    ],
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'penjualan-kantor',
                    'label' => 'Penjualan Kantor',
                    'active' => request()->routeIs('penjualan_kantor.*'),
                    'items' => [
                        ['label' => 'Input Penjualan', 'href' => route('penjualan_kantor.create'), 'active' => request()->routeIs('penjualan_kantor.create')],
                        ['label' => 'Rekap Penjualan', 'href' => route('penjualan_kantor.rekap'), 'active' => request()->routeIs('penjualan_kantor.rekap', 'penjualan_kantor.show')],
                    ],
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'barang-keluar',
                    'label' => 'Barang Keluar',
                    'active' => request()->routeIs('tbl_barangkeluar.*'),
                    'items' => [
                        ['label' => 'Input Barang Keluar', 'href' => route('tbl_barangkeluar.create'), 'active' => request()->routeIs('tbl_barangkeluar.create')],
                        ['label' => 'Rekap Barang Keluar', 'href' => route('tbl_barangkeluar.index'), 'active' => request()->routeIs('tbl_barangkeluar.index', 'tbl_barangkeluar.detail')],
                    ],
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'penjualan-sales',
                    'label' => 'Penjualan Sales',
                    'active' => request()->routeIs('penjualan_sales.*'),
                    'items' => [
                        ['label' => 'Input Penjualan Sales', 'href' => route('penjualan_sales.create'), 'active' => request()->routeIs('penjualan_sales.create', 'penjualan_sales.route_details')],
                        ['label' => 'Rekap Penjualan Sales', 'href' => route('penjualan_sales.rekap'), 'active' => request()->routeIs('penjualan_sales.rekap', 'penjualan_sales.show')],
                    ],
                ],
            ],
        ],
        [
            'label' => 'Kontrol Stok',
            'menus' => [
                [
                    'type' => 'dropdown',
                    'id' => 'kelebihan-barang',
                    'label' => 'Kelebihan Barang',
                    'active' => request()->routeIs('tbl_kelebihanbarang.*'),
                    'items' => [
                        ['label' => 'Input Kelebihan Barang', 'href' => route('tbl_kelebihanbarang.create'), 'active' => request()->routeIs('tbl_kelebihanbarang.create')],
                        ['label' => 'Rekap Kelebihan Barang', 'href' => route('tbl_kelebihanbarang.index'), 'active' => request()->routeIs('tbl_kelebihanbarang.index', 'tbl_kelebihanbarang.show')],
                        ['label' => 'Rekap Penjualan Outlet', 'href' => route('tbl_kelebihanbarang.outlet_sales'), 'active' => request()->routeIs('tbl_kelebihanbarang.outlet_sales', 'tbl_kelebihanbarang.outlet_sales.print', 'tbl_kelebihanbarang.processes.*')],
                    ],
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'kekurangan-barang',
                    'label' => 'Kekurangan Barang',
                    'active' => request()->routeIs('kekurangan_barang.*'),
                    'items' => [
                        ['label' => 'Input Kekurangan Barang', 'href' => route('kekurangan_barang.create'), 'active' => request()->routeIs('kekurangan_barang.create')],
                        ['label' => 'Daftar Kekurangan', 'href' => route('kekurangan_barang.index'), 'active' => request()->routeIs('kekurangan_barang.index', 'kekurangan_barang.show')],
                        ['label' => 'Barang Kembali', 'href' => route('kekurangan_barang.stock_returns'), 'active' => request()->routeIs('kekurangan_barang.stock_returns')],
                        ['label' => 'Penalti Sales', 'href' => route('kekurangan_barang.sales_penalties'), 'active' => request()->routeIs('kekurangan_barang.sales_penalties')],
                        ['label' => 'Penjualan Outlet', 'href' => route('kekurangan_barang.outlet_sales'), 'active' => request()->routeIs('kekurangan_barang.outlet_sales')],
                    ],
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'retur-barang',
                    'label' => 'Retur Barang',
                    'active' => request()->routeIs('retur_barang.*'),
                    'items' => [
                        ['label' => 'Retur Penjualan Kantor', 'href' => route('retur_barang.kantor.create'), 'active' => request()->routeIs('retur_barang.kantor.create')],
                        ['label' => 'Retur Barang Keluar', 'href' => route('retur_barang.barang_keluar.create'), 'active' => request()->routeIs('retur_barang.barang_keluar.create')],
                        ['label' => 'Retur Distributor', 'href' => route('retur_barang.distributor.create'), 'active' => request()->routeIs('retur_barang.distributor.create')],
                        ['label' => 'Rekap Retur', 'href' => route('retur_barang.index'), 'active' => request()->routeIs('retur_barang.index', 'retur_barang.show')],
                        ['label' => 'Retur Stok', 'href' => route('retur_barang.stock'), 'active' => request()->routeIs('retur_barang.stock')],
                        ['label' => 'Rekap Pemutihan', 'href' => route('retur_barang.pemutihan'), 'active' => request()->routeIs('retur_barang.pemutihan')],
                    ],
                ],
            ],
        ],
        [
            'label' => 'Keuangan',
            'menus' => [
                [
                    'type' => 'dropdown',
                    'id' => 'closing-harian',
                    'label' => 'Closing Harian',
                    'active' => request()->routeIs('daily_closing.*'),
                    'items' => [
                        ['label' => 'Summary Hari Ini', 'href' => route('daily_closing.index'), 'active' => request()->routeIs('daily_closing.index')],
                        ['label' => 'Rekap Closing', 'href' => route('daily_closing.rekap'), 'active' => request()->routeIs('daily_closing.rekap', 'daily_closing.show')],
                    ],
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'potong-nota',
                    'label' => 'Potong Nota',
                    'active' => request()->routeIs('potong_nota.*'),
                    'items' => [
                        ['label' => 'Penjualan Kantor', 'href' => route('potong_nota.kantor'), 'active' => request()->routeIs('potong_nota.kantor')],
                        ['label' => 'Sales / Barang Keluar', 'href' => route('potong_nota.barang_keluar'), 'active' => request()->routeIs('potong_nota.barang_keluar')],
                        ['label' => 'Distributor', 'href' => route('potong_nota.distributor'), 'active' => request()->routeIs('potong_nota.distributor')],
                    ],
                ],
                [
                    'type' => 'link',
                    'label' => 'Laporan Profit',
                    'href' => route('laporan_profit.index'),
                    'active' => request()->routeIs('laporan_profit.*'),
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'pelunasan',
                    'label' => 'Pelunasan',
                    'active' => request()->routeIs('pelunasan.*'),
                    'items' => [
                        ['label' => 'Proses Pelunasan Nota', 'href' => route('pelunasan.index'), 'active' => request()->routeIs('pelunasan.index')],
                        ['label' => 'Status Piutang', 'href' => route('pelunasan.piutang'), 'active' => request()->routeIs('pelunasan.piutang')],
                        ['label' => 'Status Utang', 'href' => route('pelunasan.utang'), 'active' => request()->routeIs('pelunasan.utang')],
                        ['label' => 'Status Hold Piutang Giro', 'href' => route('pelunasan.status_hold_piutang'), 'active' => request()->routeIs('pelunasan.status_hold_piutang')],
                        ['label' => 'Status Hold Utang Giro', 'href' => route('pelunasan.status_hold_utang'), 'active' => request()->routeIs('pelunasan.status_hold_utang')],
                    ],
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'insentif-sales',
                    'label' => 'Insentif Sales & Kantor',
                    'active' => request()->routeIs('sales_incentive.*'),
                    'items' => [
                        ['label' => 'Pengaturan Persentase', 'href' => route('sales_incentive.settings'), 'active' => request()->routeIs('sales_incentive.settings')],
                        ['label' => 'Rekap Insentif', 'href' => route('sales_incentive.recap'), 'active' => request()->routeIs('sales_incentive.recap')],
                    ],
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'biaya-operasional',
                    'label' => 'Biaya Operasional',
                    'active' => request()->routeIs('biaya_operasional.*'),
                    'items' => [
                        ['label' => 'Biaya per Barang Keluar', 'href' => route('biaya_operasional.create'), 'active' => request()->routeIs('biaya_operasional.create')],
                        ['label' => 'Rekap Biaya Barang Keluar', 'href' => route('biaya_operasional.index'), 'active' => request()->routeIs('biaya_operasional.index')],
                    ],
                ],
                [
                    'type' => 'dropdown',
                    'id' => 'biaya-pengeluaran',
                    'label' => 'Biaya Pengeluaran',
                    'active' => request()->routeIs('biaya_pengeluaran.*'),
                    'items' => [
                        ['label' => 'Proses Biaya Pengeluaran', 'href' => route('biaya_pengeluaran.create'), 'active' => request()->routeIs('biaya_pengeluaran.create')],
                        ['label' => 'List Biaya Pengeluaran', 'href' => route('biaya_pengeluaran.index'), 'active' => request()->routeIs('biaya_pengeluaran.index', 'biaya_pengeluaran.show')],
                    ],
                ],
            ],
        ],
    ];

    $currentSidebarUser = auth()->user();

    if ($currentSidebarUser?->isAdmin()) {
        $sidebarSections[] = [
            'label' => 'Administrasi',
            'menus' => [
                [
                    'type' => 'dropdown',
                    'id' => 'user-management',
                    'label' => 'User Management',
                    'active' => request()->routeIs('user_management.*'),
                    'items' => [
                        ['label' => 'Input User', 'href' => route('user_management.create'), 'active' => request()->routeIs('user_management.create')],
                        ['label' => 'Daftar Akun', 'href' => route('user_management.index'), 'active' => request()->routeIs('user_management.index', 'user_management.show')],
                    ],
                ],
                [
                    'type' => 'link',
                    'label' => 'Backup Data',
                    'href' => route('database_backup.index'),
                    'active' => request()->routeIs('database_backup.*'),
                ],
            ],
        ];
    }

    $canSeeSidebarItem = function (array $item) use ($currentSidebarUser): bool {
        if (!$currentSidebarUser) {
            return false;
        }

        if ($currentSidebarUser->isAdmin()) {
            return true;
        }

        $accessKey = NavigationAccess::keyForUrl($item['href'] ?? null);

        return $accessKey && $currentSidebarUser->canAccessPage($accessKey);
    };

    $filterSidebarItems = function (array $items) use (&$filterSidebarItems, $canSeeSidebarItem): array {
        return collect($items)
            ->map(function (array $item) use (&$filterSidebarItems, $canSeeSidebarItem) {
                if (!empty($item['children'])) {
                    $item['children'] = $filterSidebarItems($item['children']);

                    return !empty($item['children']) ? $item : null;
                }

                return $canSeeSidebarItem($item) ? $item : null;
            })
            ->filter()
            ->values()
            ->all();
    };

    $sidebarSections = collect($sidebarSections)
        ->map(function (array $section) use ($filterSidebarItems, $canSeeSidebarItem) {
            $section['menus'] = collect($section['menus'])
                ->map(function (array $menu) use ($filterSidebarItems, $canSeeSidebarItem) {
                    if (($menu['type'] ?? 'dropdown') === 'link') {
                        return $canSeeSidebarItem($menu) ? $menu : null;
                    }

                    $menu['items'] = $filterSidebarItems($menu['items'] ?? []);

                    return !empty($menu['items']) ? $menu : null;
                })
                ->filter()
                ->values()
                ->all();

            return !empty($section['menus']) ? $section : null;
        })
        ->filter()
        ->values()
        ->all();

    $initialSidebarMenu = null;
    $initialNestedMenu = null;

    foreach ($sidebarSections as $section) {
        foreach ($section['menus'] as $menu) {
            if (($menu['type'] ?? 'dropdown') === 'dropdown' && ($menu['active'] ?? false)) {
                $initialSidebarMenu = $menu['id'];
            }

            foreach ($menu['items'] ?? [] as $item) {
                if (!empty($item['children']) && ($item['active'] ?? false)) {
                    $initialNestedMenu = $item['id'];
                }
            }
        }
    }
@endphp

<aside
    class="crm-sidebar"
    x-data="{ activeMenu: @js($initialSidebarMenu), nestedMenu: @js($initialNestedMenu) }"
    @keydown.escape.window="activeMenu = null; nestedMenu = null"
>
    <div class="crm-sidebar-brand">
        <span class="crm-sidebar-brand-mark">PMD</span>
        <div>
            <div class="crm-sidebar-brand-title">PMD POS</div>
            <div class="crm-sidebar-brand-subtitle">Navigation</div>
        </div>
    </div>

    <nav class="crm-sidebar-nav" aria-label="Navigasi utama">
        @foreach($sidebarSections as $section)
            <section class="crm-sidebar-section">
                <div class="crm-sidebar-section-title">
                    <span>{{ $section['label'] }}</span>
                    <span class="crm-sidebar-section-line" aria-hidden="true"></span>
                </div>

                @foreach($section['menus'] as $menu)
                    @if(($menu['type'] ?? 'dropdown') === 'link')
                        <a
                            href="{{ $menu['href'] }}"
                            class="crm-sidebar-main-link {{ $menu['active'] ? 'is-active' : '' }}"
                            @if($menu['active']) aria-current="page" @endif
                        >
                            <span>{{ $menu['label'] }}</span>
                        </a>
                    @else
                        <div class="crm-sidebar-menu">
                            <button
                                type="button"
                                class="crm-sidebar-main-link {{ $menu['active'] ? 'is-active' : '' }}"
                                @click="
                                    activeMenu = activeMenu === @js($menu['id']) ? null : @js($menu['id']);
                                    if (activeMenu !== 'master-data') nestedMenu = null;
                                "
                                :class="{ 'is-open': activeMenu === @js($menu['id']) }"
                                :aria-expanded="activeMenu === @js($menu['id'])"
                                aria-controls="sidebar-menu-{{ $menu['id'] }}"
                            >
                                <span>{{ $menu['label'] }}</span>
                                <svg
                                    class="crm-sidebar-chevron"
                                    :class="{ 'is-rotated': activeMenu === @js($menu['id']) }"
                                    viewBox="0 0 20 20"
                                    fill="none"
                                    aria-hidden="true"
                                >
                                    <path d="M5 7.5L10 12.5L15 7.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>

                            <div
                                id="sidebar-menu-{{ $menu['id'] }}"
                                class="crm-sidebar-dropdown"
                                :class="{ 'is-open': activeMenu === @js($menu['id']) }"
                                :aria-hidden="activeMenu !== @js($menu['id'])"
                                :inert="activeMenu !== @js($menu['id'])"
                            >
                                <div class="crm-sidebar-dropdown-inner">
                                    <div class="crm-sidebar-submenu">
                                        @foreach($menu['items'] as $item)
                                            @if(!empty($item['children']))
                                                <div class="crm-sidebar-nested-menu">
                                                    <button
                                                        type="button"
                                                        class="crm-sidebar-sub-link crm-sidebar-nested-trigger {{ $item['active'] ? 'is-active' : '' }}"
                                                        @click="nestedMenu = nestedMenu === @js($item['id']) ? null : @js($item['id'])"
                                                        :aria-expanded="nestedMenu === @js($item['id'])"
                                                        aria-controls="sidebar-nested-{{ $item['id'] }}"
                                                    >
                                                        <span>{{ $item['label'] }}</span>
                                                        <svg
                                                            class="crm-sidebar-nested-chevron"
                                                            :class="{ 'is-rotated': nestedMenu === @js($item['id']) }"
                                                            viewBox="0 0 20 20"
                                                            fill="none"
                                                            aria-hidden="true"
                                                        >
                                                            <path d="M7.5 5L12.5 10L7.5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                                        </svg>
                                                    </button>

                                                    <div
                                                        id="sidebar-nested-{{ $item['id'] }}"
                                                        class="crm-sidebar-dropdown crm-sidebar-nested-dropdown"
                                                        :class="{ 'is-open': nestedMenu === @js($item['id']) }"
                                                        :aria-hidden="nestedMenu !== @js($item['id'])"
                                                        :inert="nestedMenu !== @js($item['id'])"
                                                    >
                                                        <div class="crm-sidebar-dropdown-inner">
                                                            <div class="crm-sidebar-nested-items">
                                                                @foreach($item['children'] as $child)
                                                                    <a
                                                                        href="{{ $child['href'] }}"
                                                                        class="crm-sidebar-sub-link crm-sidebar-child-link {{ $child['active'] ? 'is-active' : '' }}"
                                                                        @if($child['active']) aria-current="page" @endif
                                                                    >
                                                                        {{ $child['label'] }}
                                                                    </a>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            @else
                                                <a
                                                    href="{{ $item['href'] }}"
                                                    class="crm-sidebar-sub-link {{ $item['active'] ? 'is-active' : '' }}"
                                                    @if($item['active']) aria-current="page" @endif
                                                >
                                                    {{ $item['label'] }}
                                                </a>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif
                @endforeach
            </section>
        @endforeach
    </nav>
</aside>

<style>
    .crm-sidebar {
        width: 15rem;
        min-width: 15rem;
        height: 100vh;
        display: flex;
        flex-direction: column;
        color: #e5e7eb;
        background: linear-gradient(180deg, #0b1e3d 0%, #06142b 100%);
        box-shadow: 8px 0 24px rgba(6, 20, 43, .16);
    }

    .crm-sidebar-brand {
        min-height: 4.25rem;
        display: flex;
        align-items: center;
        gap: .55rem;
        padding: .7rem .8rem;
        border-bottom: 1px solid rgba(147, 197, 253, .2);
        background: rgba(255, 255, 255, .025);
    }

    .crm-sidebar-brand-mark {
        width: 2rem;
        height: 2rem;
        display: grid;
        place-items: center;
        flex: 0 0 auto;
        border: 1px solid rgba(191, 219, 254, .35);
        border-radius: .6rem;
        color: #fff;
        background: #2563eb;
        box-shadow: 0 6px 16px rgba(37, 99, 235, .3);
        font-size: calc(.7rem + 1px);
        font-weight: 800;
        letter-spacing: .08em;
    }

    .crm-sidebar-brand-title {
        color: #fff;
        font-size: calc(.9rem + 1px);
        font-weight: 700;
        letter-spacing: .025em;
        line-height: 1.2;
    }

    .crm-sidebar-brand-subtitle {
        margin-top: .15rem;
        color: #93c5fd;
        font-size: calc(.6rem + 1px);
        font-weight: 600;
        letter-spacing: .12em;
        text-transform: uppercase;
    }

    .crm-sidebar-nav {
        flex: 1;
        overflow-y: auto;
        padding: .35rem .4rem .75rem;
        scrollbar-color: rgba(147, 197, 253, .35) transparent;
        scrollbar-width: thin;
    }

    .crm-sidebar-nav::-webkit-scrollbar {
        width: 6px;
    }

    .crm-sidebar-nav::-webkit-scrollbar-thumb {
        border-radius: 999px;
        background: rgba(147, 197, 253, .35);
    }

    .crm-sidebar-section {
        padding-top: .55rem;
    }

    .crm-sidebar-section + .crm-sidebar-section {
        margin-top: .25rem;
    }

    .crm-sidebar-section-title {
        display: flex;
        align-items: center;
        gap: .45rem;
        padding: .25rem .45rem .3rem;
        color: #93c5fd;
        font-size: calc(.6rem + 1px);
        font-weight: 700;
        letter-spacing: .12em;
        text-transform: uppercase;
    }

    .crm-sidebar-section-line {
        height: 1px;
        flex: 1;
        background: linear-gradient(90deg, rgba(147, 197, 253, .35), transparent);
    }

    .crm-sidebar-menu + .crm-sidebar-menu,
    .crm-sidebar-main-link + .crm-sidebar-menu {
        margin-top: .15rem;
    }

    .crm-sidebar-main-link {
        position: relative;
        width: 100%;
        min-height: 2.25rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .45rem;
        padding: .48rem .6rem .48rem .72rem;
        border: 1px solid transparent;
        border-radius: .55rem;
        color: #dbeafe;
        background: transparent;
        font-size: calc(.8rem + 1px);
        font-weight: 600;
        line-height: 1.2;
        text-align: left;
        text-decoration: none;
        transition: transform .18s ease, color .18s ease, background-color .18s ease, border-color .18s ease, box-shadow .18s ease;
    }

    .crm-sidebar-main-link::before {
        position: absolute;
        top: 50%;
        left: .28rem;
        width: 2px;
        height: 0;
        border-radius: 999px;
        background: #60a5fa;
        content: "";
        transform: translateY(-50%);
        transition: height .18s ease;
    }

    .crm-sidebar-main-link:hover {
        color: #fff;
        background: rgba(37, 99, 235, .72);
        border-color: rgba(147, 197, 253, .25);
        box-shadow: 0 5px 14px rgba(3, 12, 28, .18);
        transform: translateX(3px);
    }

    .crm-sidebar-main-link:hover::before,
    .crm-sidebar-main-link.is-active::before,
    .crm-sidebar-main-link.is-open::before {
        height: 1.2rem;
    }

    .crm-sidebar-main-link.is-active,
    .crm-sidebar-main-link.is-open {
        color: #fff;
        background: rgba(30, 64, 175, .7);
        border-color: rgba(147, 197, 253, .2);
    }

    .crm-sidebar-main-link:focus-visible,
    .crm-sidebar-sub-link:focus-visible {
        outline: 2px solid #93c5fd;
        outline-offset: 2px;
    }

    .crm-sidebar-chevron,
    .crm-sidebar-nested-chevron {
        width: .9rem;
        height: .9rem;
        flex: 0 0 auto;
        color: #93c5fd;
        transition: transform .25s ease, color .18s ease;
    }

    .crm-sidebar-main-link:hover .crm-sidebar-chevron {
        color: #fff;
    }

    .crm-sidebar-chevron.is-rotated {
        transform: rotate(180deg);
    }

    .crm-sidebar-dropdown {
        display: grid;
        grid-template-rows: 0fr;
        opacity: 0;
        transition: grid-template-rows .28s ease, opacity .2s ease;
    }

    .crm-sidebar-dropdown.is-open {
        grid-template-rows: 1fr;
        opacity: 1;
    }

    .crm-sidebar-dropdown-inner {
        min-height: 0;
        overflow: hidden;
    }

    .crm-sidebar-submenu {
        margin: .15rem .25rem .3rem .75rem;
        padding: .25rem 0 .25rem .45rem;
        border-left: 1px solid rgba(147, 197, 253, .38);
        background: linear-gradient(90deg, rgba(30, 64, 175, .13), transparent);
    }

    .crm-sidebar-sub-link {
        position: relative;
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .4rem;
        padding: .38rem .5rem .38rem .62rem;
        border: 0;
        border-radius: .5rem;
        color: #bfdbfe;
        background: transparent;
        font-size: calc(.74rem + 1px);
        line-height: 1.2;
        text-align: left;
        text-decoration: none;
        transition: transform .17s ease, color .17s ease, background-color .17s ease;
    }

    .crm-sidebar-sub-link::before {
        position: absolute;
        left: -.6rem;
        width: .35rem;
        height: 1px;
        background: rgba(147, 197, 253, .38);
        content: "";
    }

    .crm-sidebar-sub-link:hover {
        color: #fff;
        background: rgba(37, 99, 235, .48);
        transform: translateX(3px);
    }

    .crm-sidebar-sub-link.is-active {
        color: #fff;
        background: #2563eb;
        box-shadow: 0 4px 12px rgba(37, 99, 235, .25);
        font-weight: 700;
    }

    .crm-sidebar-nested-trigger {
        cursor: pointer;
    }

    .crm-sidebar-nested-chevron.is-rotated {
        transform: rotate(90deg);
    }

    .crm-sidebar-nested-items {
        margin: .1rem 0 .2rem .5rem;
        padding-left: .45rem;
        border-left: 1px dashed rgba(147, 197, 253, .3);
    }

    .crm-sidebar-child-link {
        font-size: calc(.7rem + 1px);
    }

    @media (prefers-reduced-motion: reduce) {
        .crm-sidebar-main-link,
        .crm-sidebar-sub-link,
        .crm-sidebar-chevron,
        .crm-sidebar-nested-chevron,
        .crm-sidebar-dropdown {
            transition: none;
        }
    }
</style>
