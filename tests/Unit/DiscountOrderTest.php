<?php

use App\Support\DiscountCalculator;
use Tests\TestCase;

uses(TestCase::class);

it('applies the rupiah discount before percentage discounts', function () {
    expect(DiscountCalculator::lineTotal(2, 1000, 100, [10, 5]))->toBe(1539);
});

it('records sales discount values after applying the rupiah discount first', function () {
    expect(DiscountCalculator::salesLine(2, 1000, 100, 10, 5))
        ->toMatchArray([
            'nilai_disc_rp' => 200,
            'nilai_disc_1' => 180,
            'nilai_disc_2' => 81,
            'total_harga' => 1539,
        ]);
});

it('uses the same discount order in all three transaction controllers and previews', function () {
    $purchaseController = file_get_contents(base_path('app/Http/Controllers/PembelianBarangController.php'));
    $officeController = file_get_contents(base_path('app/Http/Controllers/PenjualanKantorController.php'));
    $salesController = file_get_contents(base_path('app/Http/Controllers/PenjualanSalesController.php'));
    $purchaseView = file_get_contents(base_path('resources/views/pembelian-barang/create.blade.php'));
    $officeView = file_get_contents(base_path('resources/views/penjualan-kantor/create.blade.php'));
    $salesView = file_get_contents(base_path('resources/views/penjualan-sales/create.blade.php'));

    expect($purchaseController)->toContain('DiscountCalculator::lineTotal')
        ->and($officeController)->toContain('DiscountCalculator::lineTotal')
        ->and($salesController)->toContain('DiscountCalculator::salesLine')
        ->and($purchaseView)->toContain('total -= discRp * qty;')
        ->and($officeView)->toContain('const afterDiscRp = Math.max(0,')
        ->and($officeView)->toContain('base - totalDiscRp);')
        ->and($salesView)->toContain('afterRp = Math.max(0,')
        ->and($salesView)->toContain('base - discRp * qty);');
});
