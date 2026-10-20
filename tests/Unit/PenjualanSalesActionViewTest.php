<?php

use Tests\TestCase;

uses(TestCase::class);

it('uses the same labeled remove action as penjualan kantor', function () {
    $salesView = file_get_contents(resource_path('views/penjualan-sales/create.blade.php'));
    $kantorView = file_get_contents(resource_path('views/penjualan-kantor/create.blade.php'));
    $actionMarkup = '<div class="item-bonus-actions d-flex flex-wrap justify-content-center gap-1"><button type="button" class="btn btn-sm btn-outline-success item-bonus-toggle" data-item-bonus-toggle aria-expanded="false">Bonus</button><button type="button" class="btn btn-sm btn-outline-danger ';

    expect($kantorView)->toContain($actionMarkup.'btn-remove-row">Hapus</button></div>')
        ->and($salesView)->toContain($actionMarkup.'remove-row">Hapus</button></div>')
        ->and($salesView)->toContain("row.querySelector('.remove-row').addEventListener('click'");
});
