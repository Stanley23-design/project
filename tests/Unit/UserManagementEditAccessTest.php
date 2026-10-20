<?php

use App\Http\Controllers\UserManagementController;
use App\Models\User;
use Tests\TestCase;

uses(TestCase::class);

it('renders the four Allow Edit choices on the new-user form', function () {
    $admin = new User(['is_admin' => true]);
    $response = $this->actingAs($admin)->get(route('user_management.create'));

    foreach ([
        'pembelian_barang_rekap',
        'penjualan_kantor_rekap',
        'barang_keluar_rekap',
        'penjualan_sales_rekap',
    ] as $pageKey) {
        $response->assertSee('name="edit_access[]"', false)
            ->assertSee('value="'.$pageKey.'"', false);
    }

    $response->assertSee('Allow Edit');
});

it('shows legacy users all four edit permissions selected before they are configured', function () {
    $user = new class extends User
    {
        public function isAdmin(): bool
        {
            return false;
        }
    };
    $user->forceFill([
        'id' => 52,
        'username' => 'legacy-user',
        'name' => 'Legacy User',
        'edit_access' => null,
    ]);

    $admin = new User(['is_admin' => true]);
    app('router')->bind('user', fn () => $user);
    $response = $this->actingAs($admin)->get('/user-management/52/edit-access');

    foreach ([
        'pembelian_barang_rekap',
        'penjualan_kantor_rekap',
        'barang_keluar_rekap',
        'penjualan_sales_rekap',
    ] as $pageKey) {
        expect($response->getContent())->toMatch(
            '/name="edit_access\[\]"(?:(?!>).)*value="'.preg_quote($pageKey, '/').'"(?:(?!>).)*checked/s',
        );
    }
});

it('updates only edit access on an existing user', function () {
    $user = new class extends User
    {
        public bool $wasSaved = false;

        public function isAdmin(): bool
        {
            return false;
        }

        public function save(array $options = []): bool
        {
            $this->wasSaved = true;

            return true;
        }
    };
    $user->forceFill([
        'id' => 53,
        'username' => 'kept-username',
        'password' => 'kept-password-hash',
        'page_access' => ['penjualan_sales_rekap'],
        'edit_access' => null,
    ]);
    $originalPassword = $user->password;
    $admin = new User(['is_admin' => true]);
    app('router')->bind('user', fn () => $user);
    $this->actingAs($admin)->put('/user-management/53/edit-access', [
        'edit_access' => ['barang_keluar_rekap', 'penjualan_sales_rekap'],
    ])->assertRedirect(route('user_management.index'));

    expect($user->wasSaved)->toBeTrue()
        ->and($user->edit_access)->toBe(['barang_keluar_rekap', 'penjualan_sales_rekap'])
        ->and($user->page_access)->toBe(['penjualan_sales_rekap'])
        ->and($user->username)->toBe('kept-username')
        ->and($user->password)->toBe($originalPassword);
});

it('rejects out-of-scope keys when saving edit access', function () {
    $user = new class extends User
    {
        public bool $wasSaved = false;

        public function isAdmin(): bool
        {
            return false;
        }

        public function save(array $options = []): bool
        {
            $this->wasSaved = true;

            return true;
        }
    };
    $user->forceFill(['id' => 54, 'edit_access' => null]);
    $admin = new User(['is_admin' => true]);
    app('router')->bind('user', fn () => $user);
    $this->actingAs($admin)->put('/user-management/54/edit-access', [
        'edit_access' => ['master_data_barang'],
    ])->assertSessionHasErrors('edit_access.0');

    expect($user->wasSaved)->toBeFalse();
});
