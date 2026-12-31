<?php

use App\Models\KekuranganBarangProcess;
use App\Models\KekuranganBarangResolution;
use App\Models\Outlet;
use Tests\TestCase;

uses(TestCase::class);

it('renders outlet process details as an invoice with saved item totals', function () {
    $line = new KekuranganBarangResolution([
        'qty' => 2,
        'harga_jual' => 6250,
        'total_harga' => 12500,
        'info_resolution' => [
            'nama_barang' => 'Pop Mie',
            'nama_satuan' => 'dus',
        ],
    ]);
    $line->setRelation('item', null);

    $process = new KekuranganBarangProcess([
        'reference_code' => 'PJO-PMD/0926-0001',
        'transaction_at' => '2026-09-29 14:30:00',
        'total_amount' => 12500,
    ]);
    $process->setRelation('outlet', new Outlet(['nama_outlet' => 'Outlet Makassar']));
    $process->setRelation('resolutions', collect([$line]));

    $html = view('kekurangan-barang.cetak-penjualan-outlet', compact('process'))->render();

    expect($html)
        ->toContain('Nota Penjualan Outlet')
        ->toContain('alt="Logo PMD"')
        ->toContain('PUTRA MANDIRI')
        ->toContain('PJO-PMD/0926-0001')
        ->toContain('Outlet Makassar')
        ->toContain('Pop Mie')
        ->toContain('2')
        ->toContain('DUS')
        ->toContain('Rp 6.250,-')
        ->toContain('Rp 12.500,-')
        ->toContain('@page { size: 210mm 330mm;')
        ->toContain('font-family: Arial, Helvetica, sans-serif !important');
});
