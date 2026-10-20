<?php

use Tests\TestCase;

uses(TestCase::class);

it('wires the selected outlet Potong Nota print endpoint and report columns', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/PotongNotaController.php'));
    $access = file_get_contents(base_path('app/Support/NavigationAccess.php'));
    $view = file_exists(base_path('resources/views/potong-nota/cetak-rekap-kantor.blade.php'))
        ? file_get_contents(base_path('resources/views/potong-nota/cetak-rekap-kantor.blade.php'))
        : '';

    expect($routes)
        ->toContain("PotongNotaController::class, 'printKantorSelected'")
        ->and($controller)
        ->toContain('public function printKantorSelected(Request $request)')
        ->and($access)
        ->toContain("'potong_nota.kantor.print' => 'potong_nota_kantor'")
        ->and($view)
        ->toContain('Rekap Potong Nota Outlet')
        ->toContain('Kode Potong Nota')
        ->toContain('Tanggal')
        ->toContain('Kode Terima Retur')
        ->toContain('No Faktur Penjualan')
        ->toContain('Nama Outlet / Wilayah')
        ->toContain('Grand Total')
        ->toContain('Total Potong Nota Outlet');
});

it('adds selected-print controls to the outlet Potong Nota history', function () {
    $source = file_get_contents(base_path('resources/views/potong-nota/customer.blade.php'));

    expect($source)
        ->toContain("\$printRoute = \$isSales ? 'potong_nota.barang_keluar.print' : 'potong_nota.kantor.print';")
        ->toContain('name="ids[]"')
        ->toContain('form-check-input')
        ->toContain('id="select-all"')
        ->toContain('id="print-selected"');
});

it('does not stop checkbox setup when no return is selected', function () {
    $source = file_get_contents(base_path('resources/views/potong-nota/customer.blade.php'));

    expect($source)
        ->toContain("const balanceRemaining = document.getElementById('balanceRemaining');")
        ->toContain("if (balanceRemaining) balanceRemaining.textContent = money(total);");
});

it('keeps the outlet Potong Nota print Blade syntactically valid', function () {
    $compiler = new Illuminate\View\Compilers\BladeCompiler(
        new Illuminate\Filesystem\Filesystem(),
        sys_get_temp_dir()
    );
    $compiled = $compiler->compileString(
        file_get_contents(base_path('resources/views/potong-nota/cetak-rekap-kantor.blade.php'))
    );
    $file = tempnam(sys_get_temp_dir(), 'potong-nota-blade-');
    file_put_contents($file, $compiled);

    exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file), $output, $exitCode);
    @unlink($file);

    expect($exitCode)->toBe(0);
});

it('wires selected printing for the Potong Nota Sales page', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/PotongNotaController.php'));
    $view = file_get_contents(base_path('resources/views/potong-nota/customer.blade.php'));
    $access = file_get_contents(base_path('app/Support/NavigationAccess.php'));
    $printView = file_exists(base_path('resources/views/potong-nota/cetak-rekap-sales.blade.php'))
        ? file_get_contents(base_path('resources/views/potong-nota/cetak-rekap-sales.blade.php'))
        : '';

    expect($routes)
        ->toContain("PotongNotaController::class, 'printSalesSelected'")
        ->and($controller)
        ->toContain('public function printSalesSelected(Request $request)')
        ->and($access)
        ->toContain("'potong_nota.barang_keluar.print'")
        ->and($view)
        ->toContain("\$printRoute = \$isSales ? 'potong_nota.barang_keluar.print' : 'potong_nota.kantor.print';")
        ->and($printView)
        ->toContain('Rekap Potong Nota Sales')
        ->toContain('Kode Terima Retur')
        ->toContain('No Faktur Penjualan')
        ->toContain('Total Potong Nota Sales');
});
