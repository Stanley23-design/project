<?php

use Tests\TestCase;

uses(TestCase::class);

it('wires a dedicated Retur Barang detail print view', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/ReturBarangController.php'));
    $detail = file_get_contents(base_path('resources/views/retur-barang/show.blade.php'));
    $recap = file_get_contents(base_path('resources/views/retur-barang/index.blade.php'));
    $print = file_exists(base_path('resources/views/retur-barang/cetak.blade.php'))
        ? file_get_contents(base_path('resources/views/retur-barang/cetak.blade.php'))
        : '';

    expect($routes)
        ->toContain("ReturBarangController::class, 'printSingle'")
        ->and($controller)
        ->toContain('public function printSingle(ReturBarang $returBarang)')
        ->and($detail)
        ->toContain("route('retur_barang.print_single', \$returBarang)")
        ->and($recap)
        ->toContain('Status Potong Nota')
        ->not->toContain('nilai_potong_nota')
        ->and($print)
        ->toContain('Nota Retur Barang')
        ->toContain('Informasi Retur')
        ->toContain('Barang Diterima')
        ->toContain('window.print()')
        ->not->toContain('Potong Nota')
        ->not->toContain('nilai_potong_nota');
});
