<?php

use App\Models\Barang;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\PenjualanSalesBonus;
use App\Models\PenjualanSalesItem;
use App\Models\PenjualanSalesItemBonus;
use App\Models\TblPenjualankantor;
use App\Support\NavigationAccess;
use Illuminate\Support\Collection;
use Tests\TestCase;

uses(TestCase::class);

it('calculates sales profit from gross price, combined bonuses, and all discounts', function () {
    expect(class_exists('App\\ProfitReportService'))->toBeTrue();

    $product = (new Barang())->forceFill(['id' => 1, 'harga_modal' => 40]);
    $item = (new PenjualanSalesItem())->forceFill([
        'qty' => 2,
        'harga_jual' => 300,
        'nilai_disc_rp' => 10,
        'nilai_disc_1' => 20,
        'nilai_disc_2' => 30,
    ]);
    $item->setRelation('barang', $product);
    $itemBonus = (new PenjualanSalesItemBonus())->forceFill([
        'qty' => 1,
        'total_nilai' => 10,
        'harga_snapshot' => 10,
    ]);
    $item->setRelation('itemBonuses', collect([$itemBonus]));
    $notaBonus = (new PenjualanSalesBonus())->forceFill([
        'qty' => 1,
        'total_nilai' => 20,
        'harga_snapshot' => 20,
    ]);
    $sale = (new PenjualanSales())->forceFill([
        'kd_nota_p' => 'PJS-TEST-001',
        'total_bayar' => 550,
        'diskon_potongan' => 40,
        'nilai_ppn' => 50,
        'tanggal_penjualan' => '2026-09-20 10:00:00',
    ]);
    $sale->setRelation('items', collect([$item]));
    $sale->setRelation('bonuses', collect([$notaBonus]));

    $result = app('App\\ProfitReportService')->calculateSales($sale);

    expect($result['harga_jual'])->toBe(650)
        ->and($result['modal_barang'])->toBe(80)
        ->and($result['bonus'])->toBe(30)
        ->and($result['bonus_disc'])->toBe(100)
        ->and($result['profit'])->toBe(440);
});

it('calculates office profit from gross price, combined bonuses, and all discounts', function () {
    expect(class_exists('App\\ProfitReportService'))->toBeTrue();

    $product = (new Barang())->forceFill(['id' => 2, 'harga_modal' => 60]);
    $sale = (new PenjualanKantor())->forceFill([
        'kd_nota_beli' => 'PKN-TEST-001',
        'grand_total' => 700,
        'tanggal_penjualan' => '2026-09-20 11:00:00',
        'items' => [[
            'barang_id' => 2,
            'qty' => 2,
            'harga_jual' => 400,
            'disc_rp' => 5,
            'disc_1' => 10,
            'disc_2' => 5,
            'bonus' => [['qty' => 1, 'total_nilai' => 15, 'harga_modal_snapshot' => 15]],
        ]],
    ]);
    $ledger = (new TblPenjualankantor())->forceFill([
        'diskon_potongan' => 24,
        'bonus' => [['qty' => 1, 'total_nilai' => 25, 'harga_modal_snapshot' => 25]],
    ]);
    $sale->setRelation('tblPenjualankantor', $ledger);

    $result = app('App\\ProfitReportService')->calculateOffice($sale, new Collection([2 => $product]));

    expect($result['harga_jual'])->toBe(800)
        ->and($result['modal_barang'])->toBe(120)
        ->and($result['bonus'])->toBe(40)
        ->and($result['bonus_disc'])->toBe(150)
        ->and($result['profit'])->toBe(490);
});

it('wires the profit report route, navigation access, and recap-style view', function () {
    $routes = file_get_contents(base_path('routes/web.php'));
    $access = file_get_contents(base_path('app/Support/NavigationAccess.php'));
    $sidebar = file_get_contents(base_path('resources/views/layouts/sidebar.blade.php'));
    $controller = file_get_contents(base_path('app/Http/Controllers/ProfitReportController.php'));
    $view = file_get_contents(base_path('resources/views/laporan_profit.blade.php'));

    expect($routes)->toContain("ProfitReportController::class, 'index'")
        ->and($access)->toContain("'laporan_profit' => 'Laporan Profit'")
        ->and($sidebar)->toContain("route('laporan_profit.index')")
        ->and(NavigationAccess::keyForRoute('laporan_profit.index'))->toBe('laporan_profit')
        ->and(NavigationAccess::keyForUrl('/laporan-profit'))->toBe('laporan_profit')
        ->and($controller)->toContain("'source' => 'nullable|in:all,kantor,sales'")
        ->toContain('ProfitReportQuery')
        ->and($view)
        ->toContain('name="from_date"')
        ->toContain('name="to_date"')
        ->toContain('>Bonus<')
        ->toContain('Bonus Disc')
        ->toContain('>Profit<');
});
