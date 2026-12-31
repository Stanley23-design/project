<?php

use Tests\TestCase;

uses(TestCase::class);

it('provides a read-only barang stock history page in the data barang menu', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $sidebar = file_get_contents(base_path('resources/views/layouts/sidebar.blade.php'));

    expect($routes)
        ->toContain("BarangStockHistoryController::class, 'index'")
        ->toContain("->name('stock_history')")
        ->not->toContain("Route::post('/kartu-stok'");

    expect($sidebar)
        ->toContain("route('barang.stock_history')")
        ->toContain("routeIs('barang.stock_history')");
});

it('shows the stock history columns without write actions', function () {
    $viewPath = resource_path('views/barang/kartu-stok.blade.php');

    expect(file_exists($viewPath))->toBeTrue();

    $view = file_get_contents($viewPath);

    expect($view)
        ->toContain('Tanggal')
        ->toContain('Nama Barang')
        ->toContain('Jenis Satuan')
        ->toContain('Qty')
        ->toContain('Kode Nota')
        ->toContain('Status')
        ->toContain('Total Harga')
        ->toContain('method="GET"')
        ->toContain('name="barang_id"')
        ->toContain('name="per_page"')
        ->toContain('@foreach([5, 10, 25, 50] as $size)')
        ->toContain('select2')
        ->toContain('vendor/jquery/jquery-3.7.1.min.js')
        ->toContain('border: 2px solid #6c757d')
        ->toContain('align-items: center')
        ->toContain('links(\'pagination.master-data\')')
        ->not->toContain('method="POST"')
        ->not->toContain('route(\'barang.store\')')
        ->not->toContain('route(\'barang.update\')')
        ->not->toContain('route(\'barang.destroy\')');
});

it('renders side-by-side solid filter and reset buttons on the stock history page', function () {
    $user = new \App\Models\User();
    $user->name = 'UI Test';
    $user->is_admin = true;
    \Illuminate\Support\Facades\Auth::setUser($user);

    $rows = new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 10);
    $html = view('barang.kartu-stok', [
        'barangs' => collect(),
        'filters' => [],
        'rows' => $rows,
    ])->render();

    expect(str_contains($html, 'class="col-12 col-lg-2 d-flex gap-2"'))->toBeTrue()
        ->and(str_contains($html, 'btn btn-primary'))->toBeTrue()
        ->and(str_contains($html, '>Filter</button>'))->toBeTrue()
        ->and(str_contains($html, 'btn btn-secondary'))->toBeTrue()
        ->and(str_contains($html, '>Reset</a>'))->toBeTrue();
});

it('renders Details actions in the barang keluar, kelebihan, and retur recaps', function () {
    $user = new \App\Models\User();
    $user->name = 'UI Test';
    $user->is_admin = true;
    \Illuminate\Support\Facades\Auth::setUser($user);

    $wilayah = (object) ['nama_wilayah' => 'Test Region'];
    $barangKeluarRecord = new \App\Models\TblBarangkeluar([
        'KD_NOTA_K' => 'BK-TEST-001',
        'TGL_TRANSAKSI' => now(),
        'WKT_TRANSAKSI' => '10:00:00',
        'NO_PLAT' => 'TEST',
        'CLOSING' => 0,
    ]);
    $barangKeluarRecord->id = 1;
    $barangKeluarRecord->setRelation('wilayah', $wilayah);
    $kelebihanRecord = new \App\Models\TblKelebihanbarang([
        'KD_NOTA_KB' => 'LB-TEST-001',
        'KD_NOTA_K' => 'BK-TEST-001',
        'TGL_TRANSAKSI' => now(),
        'STS' => 0,
        'INFO_KELEBIHANBARANG' => [],
    ]);
    $kelebihanRecord->id = 2;
    $kelebihanRecord->setRelation('items', collect());
    $kelebihanRecord->setRelation('barangKeluar', (object) [
        'sales' => (object) ['nama_karyawan' => 'Test Sales'],
        'wilayah' => $wilayah,
    ]);
    $returRecord = new \App\Models\ReturBarang([
        'kode_retur' => 'RTR-TEST-001',
        'source_type' => 'kantor',
        'status' => 'received',
        'tanggal_retur' => now(),
        'info_source' => ['kode' => 'PKN-TEST-001', 'outlet' => 'Test Outlet'],
    ]);
    $returRecord->id = 3;
    $returRecord->setRelation('items', collect([(object) [
        'qty_retur' => 1,
        'stock' => (object) ['qty_sisa' => 1],
    ]]));
    $returRecord->setRelation('outlet', (object) ['nama_outlet' => 'Test Outlet']);
    $returRecord->setRelation('barangKeluar', null);
    $returRecord->setRelation('processes', collect());

    $barangKeluarHtml = view('tbl-barangkeluar.rekap', [
        'barangKeluar' => new \Illuminate\Pagination\LengthAwarePaginator([$barangKeluarRecord], 1, 10),
        'search' => '',
        'wilayahs' => collect(),
    ])->render();
    $kelebihanHtml = view('tbl-kelebihanbarang.index', [
        'kelebihan' => new \Illuminate\Pagination\LengthAwarePaginator([$kelebihanRecord], 1, 10),
        'filters' => [],
    ])->render();
    $returHtml = view('retur-barang.index', [
        'records' => new \Illuminate\Pagination\LengthAwarePaginator([$returRecord], 1, 10),
        'filters' => [],
    ])->render();

    expect(str_contains($barangKeluarHtml, 'class="btn btn-sm btn-outline-primary">Details</a>'))->toBeTrue()
        ->and(str_contains($kelebihanHtml, 'class="btn btn-sm btn-outline-primary">Details</a>'))->toBeTrue()
        ->and(str_contains($returHtml, 'class="btn btn-sm btn-outline-primary">Details</a>'))->toBeTrue();
});

it('supports the selected page size for stock history pagination', function () {
    $controllerPath = app_path('Http/Controllers/BarangStockHistoryController.php');
    $controller = file_get_contents($controllerPath);

    expect($controller)
        ->toContain("'per_page' => ['nullable', 'integer', 'in:5,10,25,50']")
        ->toContain('$perPage = (int) ($validated[\'per_page\'] ?? 10);')
        ->toContain('\'per_page\' => $perPage');
});
