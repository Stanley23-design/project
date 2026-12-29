<?php

use App\Models\DailyClosing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders a compact closing recap without losing its values or detail link', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $closing = DailyClosing::create([
        'closing_date' => '2026-10-09', 'period_start' => '2026-10-09 00:00:00',
        'period_end' => '2026-10-09 23:59:59', 'fresh_money' => 12345678,
        'sales_cash_transfer' => 1000000, 'closed_by_name' => 'Tester', 'closed_at' => '2026-10-09 20:00:00',
    ]);

    $this->actingAs($user)->get(route('daily_closing.rekap', [
        'from_date' => '2026-10-01', 'to_date' => '2026-10-31',
    ]))->assertOk()
        ->assertSee('closing-recap-table', false)
        ->assertSee('Beli Kredit/Giro')->assertSee('Pemutihan (Informasi)')
        ->assertSee('Rp 1.000.000,-')->assertSee('Rp 12.345.678,-')
        ->assertSee(route('daily_closing.show', $closing), false);
});
