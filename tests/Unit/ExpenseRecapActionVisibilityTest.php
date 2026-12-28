<?php

use App\Models\BiayaPengeluaran;
use App\Models\TblBarangkeluar;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

uses(TestCase::class);

function expenseRecapViewUser(): void
{
    $user = new User();
    $user->name = 'View Test';
    $user->is_admin = true;
    Illuminate\Support\Facades\Auth::setUser($user);
}

it('keeps individual expense print actions on the detail page and out of the recap table', function () {
    expenseRecapViewUser();

    $record = new BiayaPengeluaran([
        'KD_NOTA_BK' => 'BP-TEST-0001',
        'NAMA_ADMIN' => 'Admin Test',
        'STATUS_PENGELUARAN' => BiayaPengeluaran::STATUS_OFFICE,
        'TGL_TRANSAKSI' => now()->toDateString(),
        'WKT_TRANSAKSI' => '10:00:00',
        'TOTAL_BAYAR' => 25000,
        'CATATAN' => 'Test expense',
    ]);
    $record->id = 1;
    $record->setRelation('items', collect([(object) [
        'NAMA_KOMPONEN' => 'Test item',
        'HARGA' => 25000,
    ]]));

    $records = new LengthAwarePaginator([$record], 1, 10);
    $recap = view('biaya-pengeluaran.index', [
        'records' => $records,
        'total' => 25000,
        'filters' => ['per_page' => 10],
    ])->render();
    $detail = view('biaya-pengeluaran.show', ['biayaPengeluaran' => $record])->render();
    $rowPrintUrl = route('biaya_pengeluaran.cetak', $record);

    expect(str_contains($recap, $rowPrintUrl))->toBeFalse()
        ->and(str_contains($detail, $rowPrintUrl))->toBeTrue();
});

it('keeps the operational-cost edit action on the detail page and out of the recap table', function () {
    expenseRecapViewUser();

    $record = new TblBarangkeluar([
        'KD_NOTA_K' => 'BK-TEST-0001',
        'TGL_TRANSAKSI' => now()->toDateString(),
        'WKT_TRANSAKSI' => '10:00:00',
        'NO_PLAT' => 'TEST',
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'BIAYA_OPERASIONAL' => [['komponen' => 'Solar', 'harga' => 10000]],
    ]);
    $record->id = 1;
    $record->setRelation('sales', (object) ['nama_karyawan' => 'Sales Test']);
    $record->setRelation('wilayah', (object) ['nama_wilayah' => 'Test Region']);
    $record->setRelation('supir', (object) ['nama_karyawan' => 'Driver Test']);
    $record->setRelation('helper', (object) ['nama_karyawan' => 'Helper Test']);

    $recap = view('biaya-operasional.index', [
        'records' => new LengthAwarePaginator([$record], 1, 10),
        'total' => 10000,
        'filters' => ['per_page' => 10],
    ])->render();
    $detail = view('biaya-operasional.show', ['record' => $record])->render();
    $rowEditUrl = route('biaya_operasional.create', ['barang_keluar_id' => $record->id]);

    expect(str_contains($recap, $rowEditUrl))->toBeFalse()
        ->and(str_contains($detail, $rowEditUrl))->toBeTrue();
});

it('shows every operational cost component in an info tooltip instead of a recap column', function () {
    expenseRecapViewUser();

    $record = new TblBarangkeluar([
        'KD_NOTA_K' => 'BK-TEST-0002',
        'TGL_TRANSAKSI' => now()->toDateString(),
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'BIAYA_OPERASIONAL' => [
            ['komponen' => 'Solar', 'harga' => 1000],
            ['komponen' => 'Parkir', 'harga' => 2000],
            ['komponen' => 'Tol', 'harga' => 3000],
            ['komponen' => 'Komponen keempat', 'harga' => 4000],
        ],
    ]);
    $record->id = 2;
    foreach (['sales', 'wilayah', 'supir', 'helper'] as $relation) {
        $record->setRelation($relation, null);
    }

    $recap = view('biaya-operasional.index', [
        'records' => new LengthAwarePaginator([$record], 1, 10),
        'total' => 10000,
        'filters' => ['per_page' => 10],
    ])->render();

    expect($recap)->toContain('data-bs-custom-class="expense-components-tooltip"')
        ->toContain('Komponen keempat: Rp 4.000')
        ->toContain('id="operational-cost-print-selected"')
        ->toContain(route('biaya_operasional.show', $record))
        ->not->toContain('<th>Komponen Biaya</th>');
});

it('shows every expense component in an info tooltip instead of a recap column', function () {
    expenseRecapViewUser();

    $record = new BiayaPengeluaran([
        'KD_NOTA_BK' => 'BP-TEST-0002',
        'NAMA_ADMIN' => 'Admin Test',
        'STATUS_PENGELUARAN' => BiayaPengeluaran::STATUS_OFFICE,
        'TGL_TRANSAKSI' => now()->toDateString(),
        'WKT_TRANSAKSI' => '10:00:00',
        'TOTAL_BAYAR' => 10000,
    ]);
    $record->id = 2;
    $record->setRelation('items', collect([
        (object) ['NAMA_KOMPONEN' => 'Solar', 'HARGA' => 1000],
        (object) ['NAMA_KOMPONEN' => 'Parkir', 'HARGA' => 2000],
        (object) ['NAMA_KOMPONEN' => 'Tol', 'HARGA' => 3000],
        (object) ['NAMA_KOMPONEN' => 'Komponen keempat', 'HARGA' => 4000],
    ]));

    $recap = view('biaya-pengeluaran.index', [
        'records' => new LengthAwarePaginator([$record], 1, 10),
        'total' => 10000,
        'filters' => ['per_page' => 10],
    ])->render();

    expect($recap)->toContain('data-bs-custom-class="expense-components-tooltip"')
        ->toContain('Komponen keempat: Rp 4.000')
        ->toContain('id="expense-list-print-selected"')
        ->toContain(route('biaya_pengeluaran.show', $record))
        ->not->toContain('<th>Komponen</th>');
});
