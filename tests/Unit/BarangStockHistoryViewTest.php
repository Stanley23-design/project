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

it('supports the selected page size for stock history pagination', function () {
    $controllerPath = app_path('Http/Controllers/BarangStockHistoryController.php');
    $controller = file_get_contents($controllerPath);

    expect($controller)
        ->toContain("'per_page' => ['nullable', 'integer', 'in:5,10,25,50']")
        ->toContain('$perPage = (int) ($validated[\'per_page\'] ?? 10);')
        ->toContain('\'per_page\' => $perPage');
});
