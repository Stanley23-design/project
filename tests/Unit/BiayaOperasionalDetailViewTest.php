<?php

use App\Models\TblBarangkeluar;
use App\Models\User;
use App\Models\BiayaPengeluaran;
use App\Models\BiayaPengeluaranItem;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class);

it('registers a named detail route for a biaya operasional record', function () {
    $route = app('router')->getRoutes()->getByName('biaya_operasional.show');

    expect($route)->not->toBeNull()
        ->and($route->methods())->toContain('GET')
        ->and($route->getActionName())->toContain('BiayaOperasionalController@show');
});

it('registers a named individual print route for a biaya operasional record', function () {
    $route = app('router')->getRoutes()->getByName('biaya_operasional.cetak');

    expect($route)->not->toBeNull()
        ->and($route->methods())->toContain('GET')
        ->and($route->getActionName())->toContain('BiayaOperasionalController@cetak');
});

it('renders operational cost components and the grand total in the detail layout', function () {
    Auth::setUser((new User())->forceFill(['name' => 'Admin Test', 'is_admin' => true]));

    $record = (new TblBarangkeluar())->forceFill([
        'id' => 7,
        'KD_NOTA_K' => 'BK-PMD/0926-0007',
        'TGL_TRANSAKSI' => '2026-09-30',
        'WKT_TRANSAKSI' => '09:15:00',
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'BIAYA_OPERASIONAL' => [
            ['komponen' => 'Solar', 'harga' => 400000],
            ['komponen' => 'Retribusi', 'harga' => 15000],
        ],
    ]);
    $record->setRelation('sales', null);
    $record->setRelation('supir', null);
    $record->setRelation('helper', null);
    $record->setRelation('wilayah', null);

    $html = view('biaya-operasional.show', ['record' => $record])->render();

    expect($html)
        ->toContain('Detail Biaya Operasional')
        ->toContain('BK-PMD/0926-0007')
        ->toContain(route('biaya_operasional.cetak', $record))
        ->toContain('Solar')
        ->toContain('Retribusi')
        ->toContain('Grand Total')
        ->toContain('415.000');
});

it('renders a printable operational cost receipt with the same expense print structure', function () {
    Auth::setUser((new User())->forceFill(['name' => 'Admin Test', 'is_admin' => true]));

    $record = (new TblBarangkeluar())->forceFill([
        'id' => 7,
        'KD_NOTA_K' => 'BK-PMD/0926-0007',
        'TGL_TRANSAKSI' => '2026-09-30',
        'WKT_TRANSAKSI' => '09:15:00',
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'BIAYA_OPERASIONAL' => [
            ['komponen' => 'Solar', 'harga' => 400000],
            ['komponen' => 'Retribusi', 'harga' => 15000],
        ],
    ]);
    $record->setRelation('sales', null);
    $record->setRelation('supir', null);
    $record->setRelation('helper', null);
    $record->setRelation('wilayah', null);

    $html = view('biaya-operasional.cetak', ['record' => $record])->render();

    expect($html)
        ->toContain('Bukti Biaya Operasional')
        ->toContain('BK-PMD/0926-0007')
        ->toContain('Belum Closing')
        ->toContain('Solar')
        ->toContain('Retribusi')
        ->toContain('Grand Total')
        ->toContain('415.000')
        ->toContain('window.print()')
        ->toContain('<title>Bukti Biaya Operasional</title>')
        ->not->toContain('Log Out');
});

it('renders a standalone Biaya Pengeluaran cetak page', function () {
    Auth::setUser((new User())->forceFill(['name' => 'Admin Test', 'is_admin' => true]));

    $expense = (new BiayaPengeluaran())->forceFill([
        'id' => 8,
        'KD_NOTA_BK' => 'BP-PMD/0926-0008',
        'TGL_TRANSAKSI' => '2026-09-30',
        'WKT_TRANSAKSI' => '09:30:00',
        'NAMA_ADMIN' => 'Admin Test',
        'STATUS_PENGELUARAN' => BiayaPengeluaran::STATUS_OFFICE,
        'TOTAL_BAYAR' => 100000,
        'CATATAN' => 'Keperluan kantor',
    ]);
    $expense->setRelation('items', collect([
        (new BiayaPengeluaranItem())->forceFill([
            'NAMA_KOMPONEN' => 'Pulpen',
            'HARGA' => 100000,
        ]),
    ]));

    $html = view('biaya-pengeluaran.cetak', ['biayaPengeluaran' => $expense])->render();

    expect($html)
        ->toContain('Bukti Biaya Pengeluaran')
        ->toContain('BP-PMD/0926-0008')
        ->toContain('Pulpen')
        ->toContain('100.000')
        ->toContain('<title>Bukti Biaya Pengeluaran</title>')
        ->not->toContain('Log Out');
});
