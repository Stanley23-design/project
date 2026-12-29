<?php

use App\Models\TblBarangkeluar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeBiayaOperasionalRoute(User $user, array $overrides = []): TblBarangkeluar
{
    return TblBarangkeluar::create(array_merge([
        'NO_NOTA_K' => 1,
        'KD_NOTA_K' => 'BK-PMD/0726-0001',
        'ID_ADMIN' => $user->id,
        'TGL_TRANSAKSI' => '2026-07-20',
        'WKT_TRANSAKSI' => '08:00:00',
        'UANG_TITIPAN' => 0,
        'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
        'BIAYA_OPERASIONAL' => [],
    ], $overrides));
}

it('stores operational costs on the selected barang keluar record', function () {
    $user = User::factory()->create();
    $record = makeBiayaOperasionalRoute($user);

    $response = $this->actingAs($user)->post(route('biaya_operasional.store'), [
        'barang_keluar_id' => $record->id,
        'items' => [
            ['komponen' => 'Solar', 'harga' => 400000],
            ['komponen' => 'Retribusi', 'harga' => 15000],
        ],
    ]);

    $response->assertRedirect(route('tbl_barangkeluar.detail', $record));

    expect($record->fresh()->BIAYA_OPERASIONAL)->toBe([
        ['komponen' => 'Solar', 'harga' => 400000],
        ['komponen' => 'Retribusi', 'harga' => 15000],
    ])->and($record->fresh()->total_biaya_operasional)->toBe(415000)
        ->and($record->operationalExpenseEntries()->count())->toBe(1)
        ->and($record->operationalExpenseEntries()->first()->amount_delta)->toBe(415000);

    $this->actingAs($user)
        ->get(route('tbl_barangkeluar.detail', $record))
        ->assertOk()
        ->assertSee('Solar')
        ->assertSee('Retribusi')
        ->assertSee('415.000')
        ->assertSee(route('biaya_operasional.create', ['barang_keluar_id' => $record->id]), false);
});

it('loads and replaces existing costs for a barang keluar record', function () {
    $user = User::factory()->create();
    $record = makeBiayaOperasionalRoute($user, [
        'BIAYA_OPERASIONAL' => [
            ['komponen' => 'Solar lama', 'harga' => 300000],
        ],
    ]);

    $this->actingAs($user)
        ->get(route('biaya_operasional.create', ['barang_keluar_id' => $record->id]))
        ->assertOk()
        ->assertSee($record->KD_NOTA_K)
        ->assertSee('Solar lama')
        ->assertSee('300000');

    $this->actingAs($user)->post(route('biaya_operasional.store'), [
        'barang_keluar_id' => $record->id,
        'items' => [
            ['komponen' => 'Solar baru', 'harga' => 450000],
        ],
    ])->assertRedirect(route('tbl_barangkeluar.detail', $record));

    expect($record->fresh()->BIAYA_OPERASIONAL)->toBe([
        ['komponen' => 'Solar baru', 'harga' => 450000],
    ])->and($record->operationalExpenseEntries()->count())->toBe(1)
        ->and($record->operationalExpenseEntries()->first()->amount_delta)->toBe(150000);
});

it('lists only belum closing deliveries in the input dropdown', function () {
    $user = User::factory()->create();
    $closedNewer = makeBiayaOperasionalRoute($user, [
        'NO_NOTA_K' => 11,
        'KD_NOTA_K' => 'BK-TEST-CLOSED-NEWER',
        'TGL_TRANSAKSI' => '2026-07-22',
        'CLOSING' => TblBarangkeluar::STATUS_SUDAH_CLOSING,
    ]);
    $openOlder = makeBiayaOperasionalRoute($user, [
        'NO_NOTA_K' => 12,
        'KD_NOTA_K' => 'BK-TEST-OPEN-OLDER',
        'TGL_TRANSAKSI' => '2026-07-20',
    ]);
    $openNewer = makeBiayaOperasionalRoute($user, [
        'NO_NOTA_K' => 13,
        'KD_NOTA_K' => 'BK-TEST-OPEN-NEWER',
        'TGL_TRANSAKSI' => '2026-07-23',
    ]);
    $closedOlder = makeBiayaOperasionalRoute($user, [
        'NO_NOTA_K' => 14,
        'KD_NOTA_K' => 'BK-TEST-CLOSED-OLDER',
        'TGL_TRANSAKSI' => '2026-07-19',
        'CLOSING' => TblBarangkeluar::STATUS_SUDAH_CLOSING,
    ]);

    $this->actingAs($user)
        ->get(route('biaya_operasional.create'))
        ->assertOk()
        ->assertSeeInOrder([
            $openNewer->KD_NOTA_K,
            $openOlder->KD_NOTA_K,
        ])
        ->assertDontSee($closedNewer->KD_NOTA_K)
        ->assertDontSee($closedOlder->KD_NOTA_K);
});

it('blocks input and saving after barang keluar is closed without changing existing costs', function () {
    $user = User::factory()->create();
    $record = makeBiayaOperasionalRoute($user, [
        'BIAYA_OPERASIONAL' => [['komponen' => 'Solar lama', 'harga' => 50000]],
    ]);
    $this->actingAs($user)->get(route('biaya_operasional.create', ['barang_keluar_id' => $record->id]))->assertOk();
    $record->update(['CLOSING' => TblBarangkeluar::STATUS_SUDAH_CLOSING]);
    $this->get(route('biaya_operasional.create', ['barang_keluar_id' => $record->id]))
        ->assertRedirect(route('biaya_operasional.create'))->assertSessionHasErrors('barang_keluar_id');
    $this->post(route('biaya_operasional.store'), [
        'barang_keluar_id' => $record->id,
        'items' => [['komponen' => 'Tidak boleh disimpan', 'harga' => 100000]],
    ])->assertSessionHasErrors('barang_keluar_id');
    expect($record->fresh()->BIAYA_OPERASIONAL)->toBe([['komponen' => 'Solar lama', 'harga' => 50000]])
        ->and($record->operationalExpenseEntries()->count())->toBe(0);
    $this->get(route('biaya_operasional.show', $record))->assertOk()->assertSee('Solar lama');
});

it('recaps only barang keluar records that have operational costs', function () {
    $user = User::factory()->create();
    $withCosts = makeBiayaOperasionalRoute($user, [
        'BIAYA_OPERASIONAL' => [
            ['komponen' => 'Uang makan', 'harga' => 125000],
            ['komponen' => 'Parkir', 'harga' => 10000],
        ],
    ]);
    makeBiayaOperasionalRoute($user, [
        'NO_NOTA_K' => 2,
        'KD_NOTA_K' => 'BK-PMD/0726-0002',
    ]);

    $this->actingAs($user)
        ->get(route('biaya_operasional.index'))
        ->assertOk()
        ->assertSee($withCosts->KD_NOTA_K)
        ->assertSee('Uang makan')
        ->assertSee('135.000')
        ->assertDontSee('BK-PMD/0726-0002')
        ->assertSee(route('biaya_operasional.show', $withCosts), false)
        ->assertSee(route('biaya_operasional.create', ['barang_keluar_id' => $withCosts->id]), false);
});

it('shows operational cost details from the recap in the expense detail layout', function () {
    $user = User::factory()->create();
    $record = makeBiayaOperasionalRoute($user, [
        'BIAYA_OPERASIONAL' => [
            ['komponen' => 'Solar', 'harga' => 400000],
            ['komponen' => 'Retribusi', 'harga' => 15000],
        ],
    ]);

    $this->actingAs($user)
        ->get(route('biaya_operasional.show', $record))
        ->assertOk()
        ->assertSee('Detail Biaya Operasional')
        ->assertSee('Informasi Transaksi')
        ->assertSee($record->KD_NOTA_K)
        ->assertSee('Detail Transaksi')
        ->assertSee('Solar')
        ->assertSee('Retribusi')
        ->assertSee('Grand Total')
        ->assertSee('415.000')
        ->assertSee(route('biaya_operasional.cetak', $record), false)
        ->assertSee(route('biaya_operasional.index'), false)
        ->assertSee(route('biaya_operasional.create', ['barang_keluar_id' => $record->id]), false);
});

it('opens an individual printable view for an operational cost record', function () {
    $user = User::factory()->create();
    $record = makeBiayaOperasionalRoute($user, [
        'BIAYA_OPERASIONAL' => [
            ['komponen' => 'Solar', 'harga' => 400000],
        ],
    ]);

    $this->actingAs($user)
        ->get(route('biaya_operasional.cetak', $record))
        ->assertOk()
        ->assertSee('Bukti Biaya Operasional')
        ->assertSee($record->KD_NOTA_K)
        ->assertSee('Solar')
        ->assertSee('Grand Total')
        ->assertSee('400.000')
        ->assertSee('window.print()');
});

it('does not change costs on a cancelled barang keluar record', function () {
    $user = User::factory()->create();
    $record = makeBiayaOperasionalRoute($user, [
        'CLOSING' => TblBarangkeluar::STATUS_DIBATALKAN,
        'BIAYA_OPERASIONAL' => [
            ['komponen' => 'Biaya lama', 'harga' => 50000],
        ],
    ]);

    $this->actingAs($user)
        ->from(route('biaya_operasional.create', ['barang_keluar_id' => $record->id]))
        ->post(route('biaya_operasional.store'), [
            'barang_keluar_id' => $record->id,
            'items' => [
                ['komponen' => 'Tidak boleh disimpan', 'harga' => 100000],
            ],
        ])
        ->assertRedirect(route('biaya_operasional.create', ['barang_keluar_id' => $record->id]))
        ->assertSessionHasErrors('barang_keluar_id');

    expect($record->fresh()->BIAYA_OPERASIONAL)->toBe([
        ['komponen' => 'Biaya lama', 'harga' => 50000],
    ]);
});

it('rejects empty or zero-valued operational costs', function () {
    $user = User::factory()->create();
    $record = makeBiayaOperasionalRoute($user);

    $this->actingAs($user)
        ->from(route('biaya_operasional.create', ['barang_keluar_id' => $record->id]))
        ->post(route('biaya_operasional.store'), [
            'barang_keluar_id' => $record->id,
            'items' => [['komponen' => 'Tidak valid', 'harga' => 0]],
        ])
        ->assertRedirect(route('biaya_operasional.create', ['barang_keluar_id' => $record->id]))
        ->assertSessionHasErrors('items.0.harga');

    expect($record->fresh()->BIAYA_OPERASIONAL)->toBe([]);
});
