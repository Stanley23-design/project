<?php

use App\Models\PembelianBarang;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config(['view.compiled' => sys_get_temp_dir()]);
    Auth::setUser(new User(['name' => 'Admin', 'username' => 'admin', 'is_admin' => true]));
});

it('renders edit buttons in each transaction detail header', function () {
    $purchase = new PembelianBarang([
        'kd_nota_p' => 'PB-PMD/0926-001',
        'items' => [],
        'grand_total' => 0,
    ]);
    $purchase->id = 101;
    $purchase->setRelation('distributor', null);
    $purchase->setRelation('tblBelibarang', null);

    $office = new PenjualanKantor([
        'kd_nota_beli' => 'PKN-PMD/0926-001',
        'items' => [],
        'grand_total' => 0,
    ]);
    $office->id = 102;
    $office->setRelation('outlet', null);
    $office->setRelation('tblPenjualankantor', null);
    $office->setRelation('returBarangs', new Collection());

    $sales = new PenjualanSales([
        'kd_nota_p' => 'PJS-PMD/0926-001',
        'kd_nota_k' => 'BK-PMD/0926-001',
        'items' => [],
        'subtotal' => 0,
        'diskon_potongan' => 0,
        'ppn' => 0,
        'nilai_ppn' => 0,
        'total_bayar' => 0,
        'sts_batal' => false,
    ]);
    $sales->id = 103;
    $sales->setRelation('items', new Collection());
    $sales->setRelation('bonuses', new Collection());
    $sales->setRelation('returItems', new Collection());
    $sales->setRelation('returBarangs', new Collection());
    $sales->setRelation('outlet', null);
    $sales->setRelation('wilayah', null);
    $sales->setRelation('sales', null);
    $sales->setRelation('supir', null);
    $sales->setRelation('helper', null);
    $sales->setRelation('user', null);
    $sales->setRelation('jenisPembayaran', null);
    $sales->setRelation('barangKeluar', null);
    $sales->setRelation('cancelledBy', null);

    $render = fn (string $view, string $variable, object $model) => view($view, [
        $variable => $model,
        'errors' => new ViewErrorBag(),
    ])->render();

    expect($render('pembelian-barang.show', 'pembelianBarang', $purchase))
        ->toContain('>Edit</a>')
        ->toContain(route('pembelian_barang.edit', $purchase));

    expect($render('penjualan-kantor.show', 'penjualanKantor', $office))
        ->toContain('>Edit</a>')
        ->toContain(route('penjualan_kantor.edit', $office));

    expect($render('penjualan-sales.show', 'penjualanSales', $sales))
        ->toContain('>Edit</a>')
        ->toContain(route('penjualan_sales.edit', $sales));
});
