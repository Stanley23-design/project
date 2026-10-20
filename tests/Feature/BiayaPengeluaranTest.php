<?php

use App\DailyClosingCalculator;
use App\Models\BiayaPengeluaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('stores expense statuses and includes both categories in the list and daily closing', function () {
    $this->travelTo('2026-08-17 10:00:00');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('biaya_pengeluaran.store'), [
            'status_pengeluaran' => BiayaPengeluaran::STATUS_OFFICE,
            'catatan' => 'Pengeluaran kantor',
            'items' => [
                ['nama_komponen' => 'Kertas printer', 'harga' => 25000],
            ],
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($user)
        ->post(route('biaya_pengeluaran.store'), [
            'status_pengeluaran' => BiayaPengeluaran::STATUS_VEHICLE,
            'catatan' => 'Pengeluaran mobil',
            'items' => [
                ['nama_komponen' => 'Bahan bakar', 'harga' => 50000],
            ],
        ])
        ->assertSessionHasNoErrors();

    $office = BiayaPengeluaran::where('STATUS_PENGELUARAN', BiayaPengeluaran::STATUS_OFFICE)->firstOrFail();
    $vehicle = BiayaPengeluaran::where('STATUS_PENGELUARAN', BiayaPengeluaran::STATUS_VEHICLE)->firstOrFail();

    expect($office->status_label)->toBe('Kebutuhan Kantor')
        ->and($office->TOTAL_BAYAR)->toBe(25000)
        ->and($vehicle->status_label)->toBe('Kebutuhan Mobil')
        ->and($vehicle->TOTAL_BAYAR)->toBe(50000)
        ->and(app(DailyClosingCalculator::class)->calculate('2026-08-17')['other_expenses'])->toBe(75000);

    $this->actingAs($user)
        ->get(route('biaya_pengeluaran.index', [
            'from_date' => '2026-08-17',
            'to_date' => '2026-08-17',
        ]))
        ->assertOk()
        ->assertSee('Kebutuhan Kantor')
        ->assertSee('Kebutuhan Mobil')
        ->assertSee($office->KD_NOTA_BK)
        ->assertSee($vehicle->KD_NOTA_BK)
        ->assertSee('Rp 25.000')
        ->assertSee('Rp 50.000');

    $this->actingAs($user)
        ->get(route('biaya_pengeluaran.index', [
            'from_date' => '2026-08-17',
            'to_date' => '2026-08-17',
            'status_pengeluaran' => BiayaPengeluaran::STATUS_OFFICE,
        ]))
        ->assertOk()
        ->assertSee($office->KD_NOTA_BK)
        ->assertDontSee($vehicle->KD_NOTA_BK);

    $this->actingAs($user)
        ->get(route('biaya_pengeluaran.print.selected', [
            'from_date' => '2026-08-17',
            'to_date' => '2026-08-17',
            'ids' => [$office->id, $vehicle->id],
        ]))
        ->assertOk()
        ->assertSee('<th>Kode Biaya Pengeluaran</th>', false)
        ->assertSee('<th>Tanggal</th>', false)
        ->assertSee('<th>Total Biaya</th>', false)
        ->assertSee('Grand Total');
});

it('requires a valid expense status', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('biaya_pengeluaran.store'), [
            'status_pengeluaran' => 'status_tidak_valid',
            'items' => [
                ['nama_komponen' => 'Biaya contoh', 'harga' => 10000],
            ],
        ])
        ->assertSessionHasErrors('status_pengeluaran');

    expect(BiayaPengeluaran::count())->toBe(0);
});

it('edits an expense from its detail page', function () {
    $this->travelTo('2026-08-17 10:00:00');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('biaya_pengeluaran.store'), [
            'status_pengeluaran' => BiayaPengeluaran::STATUS_OFFICE,
            'catatan' => 'Catatan lama',
            'items' => [
                ['nama_komponen' => 'Kertas printer', 'harga' => 25000],
            ],
        ])
        ->assertSessionHasNoErrors();

    $record = BiayaPengeluaran::with('items')->firstOrFail();

    $this->actingAs($user)
        ->get(route('biaya_pengeluaran.show', $record))
        ->assertOk()
        ->assertSee(route('biaya_pengeluaran.edit', $record), false);

    $this->actingAs($user)
        ->get(route('biaya_pengeluaran.edit', $record))
        ->assertOk()
        ->assertSee('Edit Biaya Pengeluaran');

    $this->actingAs($user)
        ->put(route('biaya_pengeluaran.update', $record), [
            'status_pengeluaran' => BiayaPengeluaran::STATUS_VEHICLE,
            'catatan' => 'Catatan baru',
            'items' => [
                ['nama_komponen' => 'Bahan bakar', 'harga' => 50000],
                ['nama_komponen' => 'Parkir', 'harga' => 5000],
            ],
        ])
        ->assertRedirect(route('biaya_pengeluaran.show', $record));

    $record->refresh();
    expect($record->STATUS_PENGELUARAN)->toBe(BiayaPengeluaran::STATUS_VEHICLE)
        ->and($record->CATATAN)->toBe('Catatan baru')
        ->and($record->TOTAL_BAYAR)->toBe(55000)
        ->and($record->items()->count())->toBe(2)
        ->and($record->items()->pluck('NAMA_KOMPONEN')->all())->toBe(['Bahan bakar', 'Parkir']);
});
