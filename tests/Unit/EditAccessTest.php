<?php

use App\Models\User;
use App\Support\NavigationAccess;
use Tests\TestCase;

uses(TestCase::class);

function editAccessNonAdmin(array $attributes = []): User
{
    return new class($attributes) extends User
    {
        public function isAdmin(): bool
        {
            return false;
        }
    };
}

it('exposes only the four approved transaction pages as editable', function () {
    expect(NavigationAccess::editableTransactionPages())->toBe([
        'pembelian_barang_rekap' => 'Rekap Barang Masuk',
        'penjualan_kantor_rekap' => 'Rekap Penjualan Kantor',
        'barang_keluar_rekap' => 'Rekap Barang Keluar',
        'penjualan_sales_rekap' => 'Rekap Penjualan Sales',
    ]);
});

it('preserves edit ability for the four transaction pages when edit access is legacy null', function () {
    $user = editAccessNonAdmin(['edit_access' => null]);

    foreach ([
        'pembelian_barang_rekap',
        'penjualan_kantor_rekap',
        'barang_keluar_rekap',
        'penjualan_sales_rekap',
    ] as $pageKey) {
        expect($user->canEditPage($pageKey))->toBeTrue();
    }
});

it('denies every transaction edit when access is explicitly empty', function () {
    $user = editAccessNonAdmin(['edit_access' => []]);

    expect($user->canEditPage('pembelian_barang_rekap'))->toBeFalse()
        ->and($user->canEditPage('penjualan_kantor_rekap'))->toBeFalse()
        ->and($user->canEditPage('barang_keluar_rekap'))->toBeFalse()
        ->and($user->canEditPage('penjualan_sales_rekap'))->toBeFalse();
});

it('grants only the transaction edit page explicitly selected', function () {
    $user = editAccessNonAdmin(['edit_access' => ['barang_keluar_rekap']]);

    expect($user->canEditPage('barang_keluar_rekap'))->toBeTrue()
        ->and($user->canEditPage('penjualan_sales_rekap'))->toBeFalse();
});

it('never grants edit access to an unknown page key, including legacy users', function () {
    $legacyUser = editAccessNonAdmin(['edit_access' => null]);
    $configuredUser = editAccessNonAdmin(['edit_access' => ['unknown_page']]);

    expect($legacyUser->canEditPage('master_data_barang'))->toBeFalse()
        ->and($configuredUser->canEditPage('master_data_barang'))->toBeFalse();
});

it('lets admins edit all four transaction pages without explicit edit access', function () {
    $admin = new User(['is_admin' => true, 'edit_access' => []]);

    expect($admin->canEditPage('pembelian_barang_rekap'))->toBeTrue()
        ->and($admin->canEditPage('penjualan_kantor_rekap'))->toBeTrue()
        ->and($admin->canEditPage('barang_keluar_rekap'))->toBeTrue()
        ->and($admin->canEditPage('penjualan_sales_rekap'))->toBeTrue();
});
