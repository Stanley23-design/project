<?php

use Tests\TestCase;

uses(TestCase::class);

it('shows sales penalties as fresh money income', function () {
    $source = file_get_contents(base_path('resources/views/daily-closing.blade.php'));

    expect($source)
        ->toContain('<div class="closing-card closing-card-in closing-card-clickable" data-bs-toggle="modal" data-bs-target="#{{ $closingDetailCards[\'sales_expenses\'][\'id\'] }}"')
        ->toContain('<span class="closing-sign">+</span><span class="closing-label">Kekurangan / Beban Sales</span>')
        ->toContain('<div class="closing-calc-row text-success"><span>Kekurangan / Beban Sales</span><strong>+ {{ $formatMoney($summary[\'sales_expenses\']) }}</strong></div>');
});

it('shows separate cleared Giro income and expense cards', function () {
    $source = file_get_contents(base_path('resources/views/daily-closing.blade.php'));

    expect($source)
        ->toContain("'giro_receivable_cair' => ['id' => 'closingDetailGiroReceivableCair'")
        ->toContain("'giro_payable_cair' => ['id' => 'closingDetailGiroPayableCair'")
        ->toContain('Giro Piutang Cair')
        ->toContain('Giro Utang Cair')
        ->toContain('{{ $formatMoney($summary[\'giro_receivable_cair\'] ?? 0) }}')
        ->toContain('{{ $formatMoney($summary[\'giro_payable_cair\'] ?? 0) }}');
});

it('shows the dashboard cumulative Fresh Money total in closing summary', function () {
    $controller = file_get_contents(base_path('app/Http/Controllers/DailyClosingController.php'));
    $view = file_get_contents(base_path('resources/views/daily-closing.blade.php'));

    expect($controller)
        ->toContain("where('closing_date', '<', CarbonImmutable::parse(\$date)->addDay()->toDateString())")
        ->toContain("COALESCE(fresh_money, 0) + COALESCE(fresh_money_bank, 0)")
        ->toContain("'grandFreshMoney'");

    expect($view)
        ->toContain('Grand fresh money')
        ->toContain('{{ $formatMoney($grandFreshMoney) }}')
        ->toContain('Akumulasi closing tersimpan sampai tanggal terpilih');
});

it('keeps only Giro status and detail actions on Giro status pages', function () {
    $source = file_get_contents(base_path('resources/views/potong-nota/status-keuangan.blade.php'));

    expect($source)
        ->toContain("['hold' => 'Belum Cair', 'cair' => 'Cair']")
        ->toContain("@if(!\$isGiroPage)\n                                    <th>Sumber</th>\n                                    <th>Jenis Bayar</th>\n                                @endif")
        ->toContain("@else\n                                    <th>Jatuh Tempo</th>\n                                    <th class=\"text-end\">Total Awal</th>\n                                    <th class=\"text-end\">Bayar</th>")
        ->toContain("@else\n                                    <th>Jatuh Tempo</th>\n                                    <th class=\"text-end\">Total Awal</th>\n                                    <th class=\"text-end\">Bayar</th>\n                                    <th class=\"text-end\">Potong Nota</th>\n                                    <th class=\"text-end\">Sisa</th>\n                                    <th>Status</th>\n                                @endif")
        ->toContain("@if(!\$isGiroPage && \$record->remaining_amount > 0)")
        ->toContain("\$giroStatusLabels[\$record->giro_status ?? 'hold'] ?? 'Belum Cair'")
        ->toContain('$isGiroPage ? 11 : 13');
});

it('orders Giro status columns after the party and date fields', function () {
    $source = file_get_contents(base_path('resources/views/potong-nota/status-keuangan.blade.php'));
    $tableSource = substr($source, strpos($source, '<thead class="table-dark">'));

    expect($tableSource)
        ->toContain("@if(\$isGiroPage)\n                                    <th class=\"text-end\">Total Awal</th>\n                                    <th class=\"text-end\">Sudah Cair</th>\n                                    <th class=\"text-end\">Sisa</th>\n                                    <th>No Giro</th>\n                                    <th>Tanggal Cair Giro</th>\n                                    <th>Status Giro</th>")
        ->toContain("@if(\$isGiroPage)\n                                        <td class=\"text-end text-nowrap pelunasan-amount\">Rp {{ number_format(\$record->original_amount, 0, ',', '.') }}</td>\n                                        <td class=\"text-end text-nowrap text-success pelunasan-amount\">Rp {{ number_format(\$record->paid_amount, 0, ',', '.') }}</td>\n                                        <td class=\"text-end text-nowrap fw-bold text-danger pelunasan-amount\">Rp {{ number_format(\$record->remaining_amount, 0, ',', '.') }}</td>");
});
