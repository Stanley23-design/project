<?php

use App\Support\NavigationAccess;
use Tests\TestCase;

uses(TestCase::class);

it('uses the existing Kelebihan recap permission for the outlet sale navigation URL', function () {
    expect(NavigationAccess::keyForUrl('/kelebihan-barang/penjualan-outlet'))
        ->toBe('kelebihan_barang_rekap');
});
