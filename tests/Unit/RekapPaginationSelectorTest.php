<?php

use Tests\TestCase;

uses(TestCase::class);

it('supports selectable page sizes on the requested recap pages', function () {
    $pages = [
        [
            'controller' => app_path('Http/Controllers/PembelianBarangController.php'),
            'view' => resource_path('views/pembelian-barang/rekap.blade.php'),
            'pagination' => 'paginate((int) ($filters[\'per_page\'] ?? 10))',
        ],
        [
            'controller' => app_path('Http/Controllers/PenjualanKantorController.php'),
            'view' => resource_path('views/penjualan-kantor/rekap.blade.php'),
            'pagination' => 'paginate((int) ($filters[\'per_page\'] ?? 10))',
        ],
        [
            'controller' => app_path('Http/Controllers/TblBarangkeluarController.php'),
            'view' => resource_path('views/tbl-barangkeluar/rekap.blade.php'),
            'pagination' => 'paginate($perPage)',
        ],
    ];

    foreach ($pages as $page) {
        $controller = file_get_contents($page['controller']);
        $view = file_get_contents($page['view']);

        expect($controller)
            ->toContain("'per_page' => 'nullable|integer|in:5,10,25,50'")
            ->toContain($page['pagination']);

        expect($view)
            ->toContain('name="per_page"')
            ->toContain('@foreach([5, 10, 25, 50] as $size)')
            ->toContain('Per Halaman');
    }
});
