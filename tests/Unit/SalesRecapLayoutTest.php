<?php

use App\Models\JenisPembayaran;
use App\Models\Outlet;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\TblPenjualankantor;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

uses(TestCase::class);

it('renders complete sales recap rows in a single-line scrollable table', function (bool $isOffice) {
    Auth::setUser(new User(['name' => 'Layout Test', 'is_admin' => true]));
    view()->share('errors', new ViewErrorBag());

    $manualCode = 'DUMMY-MANUAL-NOTA-261123';
    $outletName = 'Outlet with a long name for the recap table';
    $date = '2026-11-23 12:12:00';
    if ($isOffice) {
        $record = new PenjualanKantor([
            'kd_nota_beli' => $manualCode,
            'tanggal_penjualan' => $date,
            'grand_total' => 25209000,
            'items' => [['nama_barang' => 'Test Item', 'qty' => 1]],
        ]);
        $ledger = new TblPenjualankantor();
        $ledger->setRelation('jenisPembayaran', new JenisPembayaran(['nama_jenis' => 'Transfer']));
        $record->setRelation('tblPenjualankantor', $ledger);
    } else {
        $record = new PenjualanSales([
            'kd_nota_p' => $manualCode,
            'kd_nota_k' => 'BK-PMD/0926-0197',
            'tanggal_penjualan' => $date,
            'total_bayar' => 25209000,
        ]);
        $record->setRelation('items', collect());
        $record->setRelation('returItems', collect());
        $record->setRelation('jenisPembayaran', null);
    }
    $record->id = 1;
    $record->setRelation('financialBalance', null);
    $record->setRelation('outlet', new Outlet(['nama_outlet' => $outletName]));

    $html = view($isOffice ? 'penjualan-kantor.rekap' : 'penjualan-sales.rekap', [
        'penjualan' => new LengthAwarePaginator([$record], 1, 10),
        'outlets' => collect(),
        'barangKeluars' => collect(),
        'jenisPembayarans' => collect(),
        'filters' => [],
    ])->render();
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $table = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " table-responsive ")]/table')->item(0);
    expect($table)->toBeInstanceOf(DOMElement::class);

    $headers = $xpath->query('./thead/tr/th', $table);
    $cells = $xpath->query('./tbody/tr[1]/td', $table);
    $expectedColumns = $isOffice ? 8 : 9;
    expect($headers->length)->toBe($expectedColumns)
        ->and($cells->length)->toBe($expectedColumns)
        ->and(trim($headers->item($isOffice ? 4 : 5)->textContent))->toBe('Pembayaran');

    if ($isOffice) {
        expect(trim($cells->item(4)->textContent))->toBe('Transfer');
    } else {
        expect($table->textContent)->toContain('BK-PMD/0926-0197');
    }

    expect($table->getAttribute('class'))->toMatch('/(?:^|\s)text-nowrap(?:\s|$)/')
        ->and($table->textContent)->not->toContain('Jumlah Item')
        ->and($table->textContent)->toContain($manualCode, '23/11/2026 12:12', $outletName, 'Rp 25.209.000,-')
        ->and($xpath->query('./tbody/tr[1]//button[@data-bs-toggle="tooltip"]', $table)->length)->toBe(1)
        ->and($xpath->query('./tbody/tr[1]//a', $table)->length)->toBe(1);
})->with(['Kantor' => [true], 'Sales' => [false]]);
