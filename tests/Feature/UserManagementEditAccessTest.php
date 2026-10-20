<?php

use App\Models\User;

it('stores selected edit permissions separately from page access when creating a user', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->post(route('user_management.store'), [
        'username' => 'editor01',
        'password' => 'secret123',
        'page_access' => ['penjualan_sales_rekap'],
        'edit_access' => ['barang_keluar_rekap'],
    ])->assertRedirect(route('user_management.index'));

    $created = User::where('username', 'editor01')->firstOrFail();
    expect($created->page_access)->toBe(['penjualan_sales_rekap'])
        ->and($created->edit_access)->toBe(['barang_keluar_rekap']);
});

it('stores an explicit empty edit permission list when creating a user without any boxes checked', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->post(route('user_management.store'), [
        'username' => 'viewer01',
        'password' => 'secret123',
        'page_access' => ['penjualan_sales_rekap'],
    ])->assertRedirect(route('user_management.index'));

    $created = User::where('username', 'viewer01')->firstOrFail();
    expect($created->edit_access)->toBe([]);
});

it('updates an existing user edit permissions without changing page access or credentials', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create([
        'username' => 'existing-user',
        'password' => 'hashed-password',
        'page_access' => ['penjualan_sales_rekap'],
        'edit_access' => null,
    ]);
    $originalPassword = $user->password;

    $this->actingAs($admin)->put(route('user_management.update_edit_access', $user), [
        'edit_access' => ['barang_keluar_rekap'],
    ])->assertRedirect(route('user_management.index'));

    $user->refresh();
    expect($user->edit_access)->toBe(['barang_keluar_rekap'])
        ->and($user->page_access)->toBe(['penjualan_sales_rekap'])
        ->and($user->username)->toBe('existing-user')
        ->and($user->password)->toBe($originalPassword);
});

it('rejects non-admin access to edit permissions for existing users', function () {
    User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($user)
        ->get(route('user_management.edit_access', $target))
        ->assertForbidden();
});

it('disables the edit-permission button for admin accounts but keeps it linked for regular users', function () {
    $admin = User::factory()->create(['is_admin' => true, 'username' => 'admin-row']);
    $user = User::factory()->create(['username' => 'regular-row']);

    $html = $this->actingAs($admin)
        ->get(route('user_management.index'))
        ->assertOk()
        ->getContent();

    preg_match('/<tr>\s*<td class="fw-semibold">admin-row<\/td>.*?<\/tr>/s', $html, $adminRow);
    preg_match('/<tr>\s*<td class="fw-semibold">regular-row<\/td>.*?<\/tr>/s', $html, $regularRow);

    expect($adminRow)->not->toBeEmpty()
        ->and($adminRow[0])->toMatch('/<button\b(?=[^>]*class="[^"]*btn-outline-warning")[^>]*disabled[^>]*>Tombol Edit<\/button>/')
        ->and($adminRow[0])->not->toContain(route('user_management.edit_access', $admin))
        ->and($regularRow)->not->toBeEmpty()
        ->and($regularRow[0])->toContain('href="'.route('user_management.edit_access', $user).'"');
});
