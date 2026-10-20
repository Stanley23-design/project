<?php

use Tests\TestCase;

uses(TestCase::class);

it('scopes the shared border treatment to every rekap filter section', function () {
    $views = [
        'pembelian-barang/rekap.blade.php',
        'penjualan-kantor/rekap.blade.php',
        'tbl-barangkeluar/rekap.blade.php',
        'penjualan-sales/rekap.blade.php',
        'tbl-kelebihanbarang/index.blade.php',
        'biaya-pengeluaran/index.blade.php',
        'biaya-operasional/index.blade.php',
        'retur-barang/index.blade.php',
        'retur-barang/pemutihan.blade.php',
        'kekurangan-barang/index.blade.php',
        'kekurangan-barang/process-index.blade.php',
        'laporan_profit.blade.php',
        'sales-incentive/recap.blade.php',
        'daily-closing-rekap.blade.php',
        'potong-nota/status-keuangan.blade.php',
    ];

    foreach ($views as $relativePath) {
        $view = file_get_contents(resource_path('views/'.$relativePath));

        expect($view)->toMatch('/<form\b(?=[^>]*\bclass="[^"]*\brekap-filter\b)[^>]*>/i');
    }
});

it('applies one consistent thicker border to all controls in rekap filter sections', function () {
    $styles = file_get_contents(base_path('resources/css/app.css'));

    expect($styles)
        ->toContain('.rekap-filter .form-control')
        ->toContain('.rekap-filter .form-select')
        ->toContain('.rekap-filter .form-check-input')
        ->toContain('.rekap-filter .select2-container .select2-selection--single')
        ->toContain('border: 2px solid #6c757d;');
});
