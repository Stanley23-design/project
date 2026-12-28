<x-app-layout>

@php
    $formatMoney = fn ($amount) => 'Rp '.number_format((int) $amount, 0, ',', '.').',-';
    $periodOptions = ['week' => 'Minggu', 'month' => 'Bulan', 'year' => 'Tahun'];
    $rows = collect($chartRows);
    $pointsSource = collect($chartPoints);
    $values = $pointsSource->pluck('cumulative')->push(0);
    $minValue = (int) $values->min();
    $maxValue = (int) $values->max();

    $axisStep = max(75000000, (int) ceil(($maxValue - $minValue) / (6 * 75000000)) * 75000000);
    $axisMax = max($axisStep, (int) ceil($maxValue / $axisStep) * $axisStep);
    $axisMin = min(-$axisStep, (int) floor($minValue / $axisStep) * $axisStep);
    $range = max(1, $axisMax - $axisMin);
    $svgWidth = 720;
    $svgHeight = 270;
    // Reserve enough room for the longest formatted Y-axis value (including its sign).
    $leftPad = 100;
    $rightPad = 20;
    $topPad = 20;
    // Keep the X-axis labels below the plot so they do not collide with the bottom grid label.
    $bottomPad = 60;
    $plotWidth = $svgWidth - $leftPad - $rightPad;
    $plotHeight = $svgHeight - $topPad - $bottomPad;
    $pointCount = max(1, $pointsSource->count());
    $toY = fn ($value) => $topPad + (($axisMax - (int) $value) / $range) * $plotHeight;
    $zeroY = $toY(0);
    $points = $pointsSource->values()->map(function ($row, $index) use ($leftPad, $plotWidth, $pointCount, $toY) {
        $x = $pointCount === 1 ? $leftPad + ($plotWidth / 2) : $leftPad + (($plotWidth / ($pointCount - 1)) * $index);
        $chartValue = (int) ($row['cumulative'] ?? 0);
        $y = $toY($chartValue);

        return ['x' => round($x, 2), 'y' => round($y, 2), 'chart_value' => $chartValue, 'row' => $row];
    });
    $polyline = $points->map(fn ($point) => $point['x'].','.$point['y'])->implode(' ');
    $gridValues = collect();
    for ($value = $axisMax; $value >= $axisMin; $value -= $axisStep) {
        $gridValues->push($value);
    }
    $popularPeriod = $popularPeriod ?? '3_months';
    $popularPeriodLabel = $popularPeriodLabel ?? '3 Bulan';
    $popularPeriodOptions = $popularPeriodOptions ?? [
        '3_months' => '3 Bulan',
        '5_months' => '5 Bulan',
        '7_months' => '7 Bulan',
        '1_year' => '1 Tahun',
    ];
    $popularItems = collect($popularItems ?? []);
    $utangJatuhTempo = collect($utangJatuhTempo ?? []);
    $piutangJatuhTempo = collect($piutangJatuhTempo ?? []);
    $popularTotalQty = (int) $popularItems->sum('qty');
    $popularPieRadius = 46;
    $popularPieStart = -90;
@endphp

<div class="dashboard-page py-3" data-chart-alignment="left">
    <div class="dashboard-grid">
    <div class="dashboard-main-column">
    <div class="card border-0 dashboard-chart-card" data-chart-layout="compact">
        <div class="card-header dashboard-chart-header">
            <div class="dashboard-chart-heading">
                <div class="dashboard-chart-copy">
                    <span class="dashboard-chart-kicker">Grand Fresh Money</span>
                    <h5 class="dashboard-chart-title">Grafik Summary</h5>
                    <small class="dashboard-chart-subtitle">
                        {{ $periodOptions[$period] }}: {{ $periodLabel }} · Akumulasi Fresh Money + Bank · 1 titik = 1 hari
                    </small>
                </div>
                <form method="GET" action="{{ route('dashboard') }}" class="dashboard-filter" aria-label="Filter grafik summary">
                    <input type="hidden" name="popular_period" value="{{ $popularPeriod }}">
                    <label class="visually-hidden" for="dashboard-period">Periode</label>
                    <select id="dashboard-period" name="period" class="form-select form-select-sm" onchange="this.form.submit()">
                        @foreach($periodOptions as $value => $label)
                            <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <label class="visually-hidden" for="dashboard-date">Tanggal acuan</label>
                    <input id="dashboard-date" type="date" name="date" class="form-control form-control-sm" value="{{ $anchorDate->toDateString() }}" onchange="this.form.submit()">
                </form>
            </div>
        </div>

        <div class="card-body dashboard-chart-body">
            <div class="fresh-chart-frame">
                <svg class="fresh-chart" viewBox="0 0 {{ $svgWidth }} {{ $svgHeight }}" data-axis-layout="spaced" role="img" aria-label="Grafik Grand Fresh Money berjalan">
                    @foreach($gridValues as $gridValue)
                        @php $gridY = $toY($gridValue); @endphp
                        <line x1="{{ $leftPad }}" y1="{{ $gridY }}" x2="{{ $svgWidth - $rightPad }}" y2="{{ $gridY }}" class="grid-line" />
                        <text x="{{ $leftPad - 14 }}" y="{{ $gridY + 6 }}" text-anchor="end" class="axis-label y-axis-label">{{ number_format($gridValue, 0, ',', '.') }}</text>
                    @endforeach

                    <line x1="{{ $leftPad }}" y1="{{ $zeroY }}" x2="{{ $svgWidth - $rightPad }}" y2="{{ $zeroY }}" class="zero-line" />
                    <polyline points="{{ $polyline }}" class="fresh-line" />

                    @foreach($points as $point)
                        <circle
                            cx="{{ $point['x'] }}"
                            cy="{{ $point['y'] }}"
                            r="{{ !empty($point['row']['has_closing']) ? 5.5 : 3.5 }}"
                            class="fresh-chart-point {{ !empty($point['row']['has_closing']) ? 'fresh-point' : 'carried-point' }}"
                            tabindex="0"
                            data-tooltip-date="{{ $point['row']['full_label'] }}"
                            data-tooltip-daily="{{ $formatMoney($point['row']['fresh_money']) }}"
                            data-tooltip-total="{{ $formatMoney($point['row']['cumulative']) }}"
                            data-tooltip-status="{{ !empty($point['row']['has_closing']) ? 'Ada closing' : 'Tidak ada closing, saldo dibawa dari hari sebelumnya' }}"
                        >
                            <title>
                                {{ $point['row']['full_label'] }}
                                | Perubahan Fresh Money + Bank {{ $formatMoney($point['row']['fresh_money']) }}
                                | Grand Fresh Money {{ $formatMoney($point['row']['cumulative']) }}
                                | {{ !empty($point['row']['has_closing']) ? 'Ada closing' : 'Tidak ada closing, saldo dibawa dari hari sebelumnya' }}
                            </title>
                        </circle>
                    @endforeach

                    @foreach($points as $index => $point)
                        @if($points->count() <= 10 || $index === 0 || $index === $points->count() - 1 || $index % max(1, (int) floor($points->count() / 5)) === 0)
                            @php
                                $isFirstPoint = $index === 0;
                                $isLastPoint = $index === $points->count() - 1;
                                $labelAnchor = $isFirstPoint ? 'start' : ($isLastPoint ? 'end' : 'middle');
                                $labelX = $isFirstPoint ? $point['x'] + 2 : ($isLastPoint ? $point['x'] - 2 : $point['x']);
                            @endphp
                            <text x="{{ $labelX }}" y="{{ $svgHeight - 12 }}" text-anchor="{{ $labelAnchor }}" class="axis-label x-axis-label">{{ $point['row']['label'] }}</text>
                        @endif
                    @endforeach
                </svg>
                <div id="freshMoneyTooltip" class="fresh-money-tooltip" aria-hidden="true"></div>
            </div>
        </div>
    </div>

    <div class="card border-0 dashboard-due-card" data-dashboard-section="utang-jatuh-tempo">
        <div class="card-header dashboard-due-header">
            Notifikasi Jatuh Tempo Utang
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0 dashboard-due-table">
                    <thead class="table-dark">
                        <tr>
                            <th scope="col">Kode Pembelian</th>
                            <th scope="col">Jatuh Tempo</th>
                            <th scope="col" class="text-end">Sisa Utang</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($utangJatuhTempo as $utang)
                            <tr>
                                <td class="fw-semibold">{{ $utang->source_code }}</td>
                                <td>{{ $utang->due_date?->format('d-m-Y') ?? '-' }}</td>
                                <td class="text-end text-danger fw-semibold">Rp {{ number_format($utang->remaining_amount, 0, ',', '.') }},-</td>
                                <td>
                                    <a href="{{ route('pelunasan.index', ['jenis' => \App\Models\FinancialBalance::TYPE_PAYABLE, 'party_id' => $utang->distributor_id, 'financial_balance_id' => $utang->id]) }}" class="btn btn-sm btn-success">Bayar</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">Tidak ada utang aktif.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card border-0 dashboard-due-card" data-dashboard-section="piutang-jatuh-tempo">
        <div class="card-header dashboard-due-header">
            Notifikasi Jatuh Tempo Piutang
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0 dashboard-due-table">
                    <thead class="table-dark">
                        <tr>
                            <th scope="col">Kode Penjualan</th>
                            <th scope="col">Jatuh Tempo</th>
                            <th scope="col" class="text-end">Sisa Piutang</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($piutangJatuhTempo as $piutang)
                            <tr>
                                <td class="fw-semibold">{{ $piutang->source_code }}</td>
                                <td>{{ $piutang->due_date?->format('d-m-Y') ?? '-' }}</td>
                                <td class="text-end text-danger fw-semibold">Rp {{ number_format($piutang->remaining_amount, 0, ',', '.') }},-</td>
                                <td>
                                    <a href="{{ route('pelunasan.index', ['jenis' => \App\Models\FinancialBalance::TYPE_RECEIVABLE, 'party_id' => $piutang->outlet_id, 'financial_balance_id' => $piutang->id]) }}" class="btn btn-sm btn-success">Bayar</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">Tidak ada piutang aktif.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    </div>

    <div class="card border-0 popular-items-card" data-popular-chart="top-10" data-popular-period="{{ $popularPeriod }}">
        <div class="card-header popular-items-header">
            <div class="popular-items-heading">
                <div>
                    <span class="popular-items-kicker">Penjualan</span>
                    <h5 class="popular-items-title">Produk Terlaris</h5>
                    <small class="popular-items-subtitle">Top 10 berdasarkan jumlah terjual</small>
                </div>
                <form method="GET" action="{{ route('dashboard') }}" class="popular-filter" aria-label="Filter produk terlaris">
                    <input type="hidden" name="period" value="{{ $period }}">
                    <input type="hidden" name="date" value="{{ $anchorDate->toDateString() }}">
                    <label class="visually-hidden" for="popular-period">Periode produk terlaris</label>
                    <select id="popular-period" name="popular_period" class="form-select form-select-sm" onchange="this.form.submit()">
                        @foreach($popularPeriodOptions as $value => $label)
                            <option value="{{ $value }}" @selected($popularPeriod === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>
        <div class="card-body popular-items-body">
            @if($popularItems->isNotEmpty())
                <div class="popular-chart-layout">
                    <div class="popular-pie-wrap">
                        <svg class="popular-pie" viewBox="0 0 100 100" role="img" aria-label="Pie chart produk terlaris periode {{ $popularPeriodLabel }}">
                            @foreach($popularItems as $item)
                                @php
                                    $itemShare = $popularTotalQty > 0 ? ((int) $item['qty'] / $popularTotalQty) : 0;
                                    $itemSweep = $itemShare * 360;
                                    $startAngle = $popularPieStart;
                                    $endAngle = $startAngle + $itemSweep;
                                    $startPoint = [
                                        'x' => 50 + ($popularPieRadius * cos(deg2rad($startAngle))),
                                        'y' => 50 + ($popularPieRadius * sin(deg2rad($startAngle))),
                                    ];
                                    $endPoint = [
                                        'x' => 50 + ($popularPieRadius * cos(deg2rad($endAngle))),
                                        'y' => 50 + ($popularPieRadius * sin(deg2rad($endAngle))),
                                    ];
                                    $largeArc = $itemSweep > 180 ? 1 : 0;
                                    $path = $itemSweep >= 359.99
                                        ? 'M 50 50 L 50 4 A 46 46 0 1 1 50 96 A 46 46 0 1 1 50 4 Z'
                                        : sprintf(
                                            'M 50 50 L %.3f %.3f A 46 46 0 %d 1 %.3f %.3f Z',
                                            $startPoint['x'],
                                            $startPoint['y'],
                                            $largeArc,
                                            $endPoint['x'],
                                            $endPoint['y']
                                        );
                                    $popularPieStart = $endAngle;
                                @endphp
                                <path
                                    d="{{ $path }}"
                                    class="popular-pie-slice"
                                    fill="{{ $item['color'] }}"
                                    stroke="#fff"
                                    stroke-width="1.2"
                                    tabindex="0"
                                    data-popular-name="{{ $item['name'] }}"
                                    data-popular-qty="{{ $item['qty'] }}"
                                    data-popular-percent="{{ $item['percentage'] }}"
                                >
                                    <title>{{ $item['name'] }}: {{ number_format($item['qty'], 0, ',', '.') }} ({{ number_format($item['percentage'], 2, ',', '.') }}%)</title>
                                </path>
                            @endforeach
                        </svg>
                        <div class="popular-pie-center" aria-hidden="true">
                            <span>Top 10</span>
                            <strong>{{ number_format($popularTotalQty, 0, ',', '.') }}</strong>
                            <small>unit</small>
                        </div>
                    </div>
                    <ol class="popular-legend" aria-label="Daftar produk terlaris">
                        @foreach($popularItems as $item)
                            <li class="popular-legend-item">
                                <span class="popular-legend-swatch" style="background-color: {{ $item['color'] }}"></span>
                                <span class="popular-legend-name">{{ $item['name'] }}</span>
                                <strong>{{ number_format($item['qty'], 0, ',', '.') }}</strong>
                                <small>{{ number_format($item['percentage'], 2, ',', '.') }}%</small>
                            </li>
                        @endforeach
                    </ol>
                </div>
            @else
                <div class="popular-empty-state">Belum ada penjualan pada periode {{ $popularPeriodLabel }}.</div>
            @endif
            <div id="popularItemsTooltip" class="popular-items-tooltip" aria-hidden="true"></div>
        </div>
    </div>
    </div>
</div>

<style>
    .dashboard-page {
        width: 100%;
    }

    .dashboard-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(260px, 340px);
        align-items: start;
        gap: 1rem;
        width: 100%;
        max-width: none;
    }

    .dashboard-chart-card {
        width: 100%;
        max-width: 760px;
        overflow: visible;
        border-top: 3px solid #0e7490;
        border-radius: 1rem;
        background: #fff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, .1);
    }

    .dashboard-main-column {
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .dashboard-main-column .dashboard-chart-card {
        max-width: none;
    }

    .dashboard-due-card {
        width: 100%;
        overflow: visible;
        border-top: 3px solid #f59e0b;
        border-radius: 1rem;
        background: #fff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, .1);
    }

    .dashboard-due-header {
        padding: .8rem 1.05rem;
        border: 0;
        border-radius: 1rem 1rem 0 0;
        background: linear-gradient(135deg, #fff7ed 0%, #fffbeb 100%);
        color: #78350f;
        font-size: .9rem;
        font-weight: 800;
    }

    .dashboard-due-table {
        font-size: .78rem;
    }

    .dashboard-due-table th,
    .dashboard-due-table td {
        padding: .55rem .75rem;
        white-space: nowrap;
    }

    .dashboard-chart-header {
        padding: 1rem 1.15rem .8rem;
        border: 0;
        border-radius: 1rem 1rem 0 0;
        background: linear-gradient(135deg, #f8fafc 0%, #ecfeff 100%);
    }

    .dashboard-chart-heading {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 1rem;
    }

    .dashboard-chart-copy {
        min-width: 0;
    }

    .dashboard-chart-kicker {
        display: block;
        margin-bottom: .15rem;
        color: #0e7490;
        font-size: .68rem;
        font-weight: 800;
        letter-spacing: .13em;
        text-transform: uppercase;
    }

    .dashboard-chart-title {
        margin: 0;
        color: #0f172a;
        font-size: 1.08rem;
        font-weight: 800;
        line-height: 1.2;
    }

    .dashboard-chart-subtitle {
        display: block;
        margin-top: .35rem;
        color: #64748b;
        font-size: .72rem;
        line-height: 1.4;
    }

    .dashboard-filter {
        width: min(100%, 15rem);
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: .5rem;
        flex: 0 0 auto;
    }

    .dashboard-filter .form-select,
    .dashboard-filter .form-control {
        min-height: 2.1rem;
        border-color: #cbd5e1;
        border-radius: .55rem;
        color: #334155;
        font-size: .74rem;
    }

    .dashboard-chart-body {
        padding: .6rem 1.15rem 1rem;
    }

    .popular-items-card {
        width: 100%;
        overflow: visible;
        border-top: 3px solid #be123c;
        border-radius: 1rem;
        background: #fff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, .1);
    }

    .popular-items-header {
        padding: 1rem 1.05rem .8rem;
        border: 0;
        border-radius: 1rem 1rem 0 0;
        background: linear-gradient(135deg, #fff1f2 0%, #fff7ed 100%);
    }

    .popular-items-heading {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: .75rem;
    }

    .popular-items-kicker {
        display: block;
        margin-bottom: .15rem;
        color: #be123c;
        font-size: .64rem;
        font-weight: 800;
        letter-spacing: .12em;
        text-transform: uppercase;
    }

    .popular-items-title {
        margin: 0;
        color: #0f172a;
        font-size: 1rem;
        font-weight: 800;
        line-height: 1.2;
    }

    .popular-items-subtitle {
        display: block;
        margin-top: .35rem;
        color: #64748b;
        font-size: .68rem;
        line-height: 1.35;
    }

    .popular-filter {
        flex: 0 0 6.3rem;
    }

    .popular-filter .form-select {
        min-height: 2rem;
        border-color: #fecdd3;
        border-radius: .55rem;
        color: #334155;
        font-size: .68rem;
    }

    .popular-items-body {
        position: relative;
        padding: .9rem 1rem 1rem;
    }

    .popular-chart-layout {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: .8rem;
    }

    .popular-pie-wrap {
        position: relative;
        width: 100%;
        aspect-ratio: 1;
    }

    .popular-pie {
        display: block;
        width: 100%;
        height: 100%;
    }

    .popular-pie-slice {
        cursor: pointer;
        outline: none;
        transform-origin: 50% 50%;
        transition: filter .15s ease, opacity .15s ease;
    }

    .popular-pie-slice:hover,
    .popular-pie-slice:focus {
        filter: brightness(1.08) drop-shadow(0 3px 5px rgba(15, 23, 42, .2));
        opacity: .92;
    }

    .popular-pie-center {
        position: absolute;
        top: 50%;
        left: 50%;
        display: flex;
        flex-direction: column;
        align-items: center;
        line-height: 1.1;
        pointer-events: none;
        transform: translate(-50%, -50%);
    }

    .popular-pie-center span,
    .popular-pie-center small {
        color: #64748b;
        font-size: .62rem;
        font-weight: 700;
    }

    .popular-pie-center strong {
        margin: .18rem 0;
        color: #0f172a;
        font-size: 1.15rem;
    }

    .popular-legend {
        width: 100%;
        max-height: 13rem;
        overflow-y: auto;
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .popular-legend-item {
        display: grid;
        grid-template-columns: .55rem minmax(0, 1fr) auto auto;
        align-items: center;
        gap: .4rem;
        padding: .34rem 0;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        font-size: .7rem;
    }

    .popular-legend-item:last-child {
        border-bottom: 0;
    }

    .popular-legend-swatch {
        width: .55rem;
        height: .55rem;
        border-radius: .15rem;
    }

    .popular-legend-name {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .popular-legend-item strong {
        color: #0f172a;
        font-size: .72rem;
    }

    .popular-legend-item small {
        min-width: 2.5rem;
        color: #64748b;
        font-size: .62rem;
        text-align: right;
    }

    .popular-empty-state {
        padding: 2.5rem .5rem;
        color: #64748b;
        font-size: .76rem;
        text-align: center;
    }

    .popular-items-tooltip {
        position: absolute;
        z-index: 5;
        min-width: 10rem;
        max-width: 14rem;
        padding: .55rem .65rem;
        border-radius: .6rem;
        background: rgba(15, 23, 42, .95);
        color: #fff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, .25);
        font-size: .72rem;
        line-height: 1.35;
        pointer-events: none;
        opacity: 0;
        transform: translate(12px, -100%);
        transition: opacity .12s ease;
    }

    .popular-items-tooltip.is-visible {
        opacity: 1;
    }

    .popular-items-tooltip strong,
    .popular-items-tooltip span {
        display: block;
    }

    .popular-items-tooltip strong {
        color: #fda4af;
    }

    .fresh-chart-frame {
        width: 100%;
        overflow: visible;
        padding: .25rem 0 0;
        position: relative;
    }

    .fresh-chart {
        width: 100%;
        max-width: 720px;
        min-width: 0;
        display: block;
    }

    .grid-line {
        stroke: #e5e7eb;
        stroke-width: 1;
    }

    .zero-line {
        stroke: #94a3b8;
        stroke-width: 1.2;
        stroke-dasharray: 5 5;
    }

    .fresh-line {
        fill: none;
        stroke: #0e7490;
        stroke-width: 3;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .fresh-point {
        fill: #fff;
        stroke: #0e7490;
        stroke-width: 2.5;
    }

    .carried-point {
        fill: #cbd5e1;
        stroke: #94a3b8;
        stroke-width: 2;
    }

    .fresh-chart-point {
        cursor: pointer;
        outline: none;
        transition: stroke-width .15s ease, filter .15s ease;
    }

    .fresh-chart-point:hover,
    .fresh-chart-point:focus {
        stroke-width: 4;
        filter: drop-shadow(0 3px 5px rgba(15, 23, 42, .22));
    }

    .axis-label {
        fill: #64748b;
        font-size: 12px;
        font-weight: 600;
    }

    .fresh-money-tooltip {
        position: absolute;
        z-index: 5;
        min-width: 12rem;
        max-width: 15rem;
        padding: .6rem .7rem;
        border-radius: .65rem;
        background: rgba(15, 23, 42, .95);
        color: #fff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, .25);
        font-size: .76rem;
        line-height: 1.35;
        pointer-events: none;
        opacity: 0;
        transform: translate(14px, -100%);
        transition: opacity .12s ease;
    }

    .fresh-money-tooltip.is-visible {
        opacity: 1;
    }

    .fresh-money-tooltip strong,
    .fresh-money-tooltip span {
        display: block;
    }

    .fresh-money-tooltip .tooltip-total {
        margin-top: .35rem;
        color: #67e8f9;
        font-weight: 800;
        font-size: .86rem;
    }

    @media (max-width: 768px) {
        .dashboard-grid {
            grid-template-columns: 1fr;
        }

        .dashboard-chart-card {
            max-width: none;
        }

        .dashboard-chart-heading {
            align-items: stretch;
            flex-direction: column;
        }

        .dashboard-filter {
            width: 100%;
            grid-template-columns: 1fr;
        }

        .dashboard-chart-subtitle {
            max-width: 34rem;
        }
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const frame = document.querySelector('.fresh-chart-frame');
        const tooltip = document.getElementById('freshMoneyTooltip');

        if (!frame || !tooltip) {
            return;
        }

        const moveTooltip = (event) => {
            const frameRect = frame.getBoundingClientRect();
            const x = event.clientX - frameRect.left + frame.scrollLeft;
            const y = event.clientY - frameRect.top + frame.scrollTop;

            tooltip.style.left = `${x}px`;
            tooltip.style.top = `${y}px`;
        };

        const showTooltip = (point, event = null) => {
            tooltip.innerHTML = `
                <strong>${point.dataset.tooltipDate}</strong>
                <span>Perubahan Fresh Money + Bank: ${point.dataset.tooltipDaily}</span>
                <span class="tooltip-total">Grand Fresh Money: ${point.dataset.tooltipTotal}</span>
                <span>${point.dataset.tooltipStatus}</span>
            `;
            tooltip.classList.add('is-visible');
            tooltip.setAttribute('aria-hidden', 'false');

            if (event) {
                moveTooltip(event);
                return;
            }

            const pointRect = point.getBoundingClientRect();
            const fakeEvent = {
                clientX: pointRect.left + (pointRect.width / 2),
                clientY: pointRect.top + (pointRect.height / 2),
            };
            moveTooltip(fakeEvent);
        };

        const hideTooltip = () => {
            tooltip.classList.remove('is-visible');
            tooltip.setAttribute('aria-hidden', 'true');
        };

        document.querySelectorAll('.fresh-chart-point').forEach((point) => {
            point.addEventListener('mouseenter', (event) => showTooltip(point, event));
            point.addEventListener('mousemove', moveTooltip);
            point.addEventListener('mouseleave', hideTooltip);
            point.addEventListener('focus', () => showTooltip(point));
            point.addEventListener('blur', hideTooltip);
        });
    });

    document.addEventListener('DOMContentLoaded', () => {
        const frame = document.querySelector('.popular-items-body');
        const tooltip = document.getElementById('popularItemsTooltip');

        if (!frame || !tooltip) {
            return;
        }

        const escapeHtml = (value) => {
            const element = document.createElement('span');
            element.textContent = String(value ?? '');
            return element.innerHTML;
        };

        const moveTooltip = (event) => {
            const frameRect = frame.getBoundingClientRect();
            tooltip.style.left = `${event.clientX - frameRect.left + frame.scrollLeft}px`;
            tooltip.style.top = `${event.clientY - frameRect.top + frame.scrollTop}px`;
        };

        const showTooltip = (slice, event = null) => {
            tooltip.innerHTML = `
                <strong>${escapeHtml(slice.dataset.popularName)}</strong>
                <span>Terjual: ${escapeHtml(slice.dataset.popularQty)} unit</span>
                <span>${escapeHtml(slice.dataset.popularPercent)}% dari Top 10</span>
            `;
            tooltip.classList.add('is-visible');
            tooltip.setAttribute('aria-hidden', 'false');

            if (event) {
                moveTooltip(event);
                return;
            }

            const sliceRect = slice.getBoundingClientRect();
            moveTooltip({
                clientX: sliceRect.left + (sliceRect.width / 2),
                clientY: sliceRect.top + (sliceRect.height / 2),
            });
        };

        const hideTooltip = () => {
            tooltip.classList.remove('is-visible');
            tooltip.setAttribute('aria-hidden', 'true');
        };

        document.querySelectorAll('.popular-pie-slice').forEach((slice) => {
            slice.addEventListener('mouseenter', (event) => showTooltip(slice, event));
            slice.addEventListener('mousemove', moveTooltip);
            slice.addEventListener('mouseleave', hideTooltip);
            slice.addEventListener('focus', () => showTooltip(slice));
            slice.addEventListener('blur', hideTooltip);
        });
    });
</script>

</x-app-layout>
