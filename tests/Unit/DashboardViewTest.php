<?php

use App\Models\User;
use App\Models\FinancialBalance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class);

it('renders the fresh money chart as a compact card with hover values', function () {
    config(['view.compiled' => sys_get_temp_dir()]);

    Auth::setUser(new User([
        'name' => 'Dashboard Admin',
        'is_admin' => true,
    ]));

    $html = view('dashboard', [
        'period' => 'week',
        'anchorDate' => CarbonImmutable::parse('2026-08-30'),
        'periodLabel' => '24/08/2026 - 30/08/2026',
        'chartRows' => [],
        'chartPoints' => [[
            'date' => '2026-08-30',
            'label' => 'Sun, 30/08',
            'full_label' => '30 August 2026',
            'inflow' => 100000,
            'outflow' => 25000,
            'fresh_money' => 75000,
            'cumulative' => 75000,
            'closed_by' => 'Dashboard Admin',
            'closed_at' => '30/08/2026 18:00',
            'has_closing' => true,
        ]],
        'popularPeriod' => '3_months',
        'popularPeriodLabel' => '3 Bulan',
        'popularPeriodOptions' => [
            '3_months' => '3 Bulan',
            '5_months' => '5 Bulan',
            '7_months' => '7 Bulan',
            '1_year' => '1 Tahun',
        ],
        'popularItems' => [[
            'name' => 'Pop mie',
            'qty' => 5,
            'percentage' => 100,
            'color' => '#0e7490',
        ]],
        'utangJatuhTempo' => collect([
            new FinancialBalance([
                'id' => 42,
                'source_code' => 'PB-PMD/0926-0012',
                'due_date' => '2026-09-23',
                'remaining_amount' => 135943920,
            ]),
        ]),
        'piutangJatuhTempo' => collect([
            new FinancialBalance([
                'id' => 84,
                'source_code' => 'PJS-PMD/0926-0007',
                'due_date' => '2026-09-24',
                'remaining_amount' => 2750000,
            ]),
        ]),
    ])->render();

    expect($html)
        ->toContain('data-chart-layout="compact"')
        ->toContain('data-chart-alignment="left"')
        ->toContain('data-axis-layout="spaced"')
        ->toContain('class="axis-label y-axis-label"')
        ->toContain('class="axis-label x-axis-label"')
        ->toContain('data-tooltip-total=')
        ->toContain('id="freshMoneyTooltip"')
        ->toContain('name="popular_period" value="3_months"')
        ->toContain('data-popular-chart="top-10"')
        ->toContain('class="popular-pie"')
        ->toContain('data-popular-period="3_months"')
        ->toContain('data-popular-name="Pop mie"')
        ->toContain('data-popular-qty="5"')
        ->toContain('data-dashboard-section="utang-jatuh-tempo"')
        ->toContain('Kode Pembelian')
        ->toContain('Jatuh Tempo')
        ->toContain('Sisa Utang')
        ->toContain('PB-PMD/0926-0012')
        ->toContain('Bayar')
        ->toContain('data-dashboard-section="piutang-jatuh-tempo"')
        ->toContain('Kode Penjualan')
        ->toContain('Sisa Piutang')
        ->toContain('PJS-PMD/0926-0007');
});
