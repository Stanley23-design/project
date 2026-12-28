<?php

namespace App\Http\Controllers;

use App\Models\DailyClosing;
use App\Models\FinancialBalance;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSalesItem;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(['week', 'month', 'year'])],
            'popular_period' => ['nullable', Rule::in(['3_months', '5_months', '7_months', '1_year'])],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $period = $validated['period'] ?? 'week';
        $anchorDate = isset($validated['date'])
            ? CarbonImmutable::parse($validated['date'], config('closing.timezone', 'Asia/Makassar'))->startOfDay()
            : CarbonImmutable::now(config('closing.timezone', 'Asia/Makassar'))->startOfDay();

        [$periodStart, $periodEnd, $periodLabel] = $this->periodRange($period, $anchorDate);

        $previousBalance = (int) DailyClosing::query()->where('closing_date', '<', $periodStart->toDateString())
            ->sum(DB::raw('COALESCE(fresh_money, 0) + COALESCE(fresh_money_bank, 0)'));
        $closingsQuery = DailyClosing::query();
        \App\Queries\ReportDateRange::apply($closingsQuery, 'closing_date', $periodStart->toDateString(), $periodEnd->toDateString(), true);
        $closings = $closingsQuery->orderBy('closing_date')->get([
            'id', 'closing_date', 'fresh_money', 'fresh_money_bank', 'total_inflow', 'total_outflow', 'closed_by_name', 'closed_at',
        ]);

        $runningFreshMoney = $previousBalance;
        $chartRows = [];

        foreach ($closings as $closing) {
            $dailyFreshMoney = (int) $closing->fresh_money + (int) $closing->fresh_money_bank;
            $runningFreshMoney += $dailyFreshMoney;
            $closingDate = CarbonImmutable::parse($closing->closing_date)->startOfDay();

            if ($closingDate->betweenIncluded($periodStart, $periodEnd)) {
                $chartRows[] = [
                    'id' => $closing->id,
                    'date' => $closingDate->toDateString(),
                    'label' => $this->pointLabel($period, $closingDate),
                    'full_label' => $closingDate->translatedFormat('d F Y'),
                    'inflow' => (int) $closing->total_inflow,
                    'outflow' => (int) $closing->total_outflow,
                    'fresh_money' => $dailyFreshMoney,
                    'cumulative' => $runningFreshMoney,
                    'closed_by' => $closing->closed_by_name,
                    'closed_at' => $closing->closed_at?->timezone(config('closing.timezone', 'Asia/Makassar'))->format('d/m/Y H:i'),
                ];
            }
        }

        $periodDelta = (int) collect($chartRows)->sum('fresh_money');
        $periodInflow = (int) collect($chartRows)->sum('inflow');
        $periodOutflow = (int) collect($chartRows)->sum('outflow');
        $currentBalance = $previousBalance + $periodDelta;
        $chartPoints = $this->dailyChartPoints($period, $periodStart, $periodEnd, $previousBalance, $chartRows);
        $popularPeriod = $validated['popular_period'] ?? '3_months';
        $popularPeriodOptions = [
            '3_months' => '3 Bulan',
            '5_months' => '5 Bulan',
            '7_months' => '7 Bulan',
            '1_year' => '1 Tahun',
        ];
        [$popularStart, $popularEnd, $popularPeriodLabel] = $this->popularPeriodRange($popularPeriod, $anchorDate);
        $popularItems = $this->popularItems($popularStart, $popularEnd);
        $utangJatuhTempo = FinancialBalance::query()
            ->where('account_type', FinancialBalance::TYPE_PAYABLE)
            ->where('source_type', FinancialBalance::SOURCE_PURCHASE)
            ->whereRaw('LOWER(TRIM(payment_type)) = ?', ['kredit'])
            ->where('remaining_amount', '>', 0)
            ->whereNotNull('due_date')
            ->orderBy('due_date')
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->limit(5)
            ->get(['id', 'source_code', 'due_date', 'remaining_amount', 'distributor_id']);
        $piutangJatuhTempo = FinancialBalance::query()
            ->where('account_type', FinancialBalance::TYPE_RECEIVABLE)
            ->whereIn('source_type', [
                FinancialBalance::SOURCE_OFFICE_SALE,
                FinancialBalance::SOURCE_ROUTE_SALE,
            ])
            ->whereRaw('LOWER(TRIM(payment_type)) = ?', ['kredit'])
            ->where('remaining_amount', '>', 0)
            ->whereNotNull('due_date')
            ->orderBy('due_date')
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->limit(5)
            ->get(['id', 'source_code', 'due_date', 'remaining_amount', 'outlet_id']);

        return view('dashboard', compact(
            'period',
            'anchorDate',
            'periodStart',
            'periodEnd',
            'periodLabel',
            'chartRows',
            'chartPoints',
            'previousBalance',
            'periodDelta',
            'periodInflow',
            'periodOutflow',
            'currentBalance',
            'popularPeriod',
            'popularPeriodOptions',
            'popularPeriodLabel',
            'popularStart',
            'popularEnd',
            'popularItems',
            'utangJatuhTempo',
            'piutangJatuhTempo'
        ));
    }

    private function popularPeriodRange(string $period, CarbonImmutable $anchorDate): array
    {
        $months = match ($period) {
            '5_months' => 5,
            '7_months' => 7,
            '1_year' => 12,
            default => 3,
        };

        $start = $anchorDate->subMonthsNoOverflow($months - 1)->startOfMonth();
        $end = $anchorDate->endOfDay();
        $label = match ($period) {
            '1_year' => '1 Tahun',
            default => $months.' Bulan',
        };

        return [$start, $end, $label];
    }

    private function popularItems(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $totals = app(\App\Queries\PopularItemQuery::class)->totals($start, $end)
            ->map(fn ($row) => ['name' => $row->name, 'qty' => (int) $row->qty])->all();

        if ($totals === []) {
            return [];
        }

        uasort($totals, static function (array $left, array $right): int {
            return $right['qty'] <=> $left['qty']
                ?: strnatcasecmp($left['name'], $right['name']);
        });

        $topItems = array_slice(array_values($totals), 0, 10);
        $totalQty = array_sum(array_column($topItems, 'qty'));
        $colors = [
            '#0e7490', '#2563eb', '#7c3aed', '#c026d3', '#db2777',
            '#e11d48', '#ea580c', '#ca8a04', '#16a34a', '#0f766e',
        ];

        return collect($topItems)->values()->map(function (array $item, int $index) use ($totalQty, $colors): array {
            return [
                'name' => $item['name'],
                'qty' => (int) $item['qty'],
                'percentage' => $totalQty > 0 ? round(($item['qty'] / $totalQty) * 100, 2) : 0,
                'color' => $colors[$index % count($colors)],
            ];
        })->all();
    }

    private function periodRange(string $period, CarbonImmutable $anchorDate): array
    {
        return match ($period) {
            'month' => [
                $anchorDate->startOfMonth(),
                $anchorDate->endOfMonth(),
                $anchorDate->translatedFormat('F Y'),
            ],
            'year' => [
                $anchorDate->startOfYear(),
                $anchorDate->endOfYear(),
                $anchorDate->format('Y'),
            ],
            default => [
                $anchorDate->startOfWeek(),
                $anchorDate->endOfWeek(),
                $anchorDate->startOfWeek()->format('d/m/Y').' - '.$anchorDate->endOfWeek()->format('d/m/Y'),
            ],
        };
    }

    private function pointLabel(string $period, CarbonImmutable $date): string
    {
        return match ($period) {
            'year' => $date->translatedFormat('d M'),
            'month' => $date->format('d/m'),
            default => $date->translatedFormat('D, d/m'),
        };
    }

    private function dailyChartPoints(
        string $period,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        int $openingBalance,
        array $closingRows
    ): array {
        $rowsByDate = collect($closingRows)->keyBy('date');
        $runningBalance = $openingBalance;
        $points = [];

        for ($date = $periodStart; $date->lte($periodEnd); $date = $date->addDay()) {
            $dateKey = $date->toDateString();
            $closingRow = $rowsByDate->get($dateKey);

            if ($closingRow) {
                $runningBalance = (int) $closingRow['cumulative'];
            }

            $points[] = [
                'id' => $closingRow['id'] ?? null,
                'date' => $dateKey,
                'label' => $this->pointLabel($period, $date),
                'full_label' => $date->translatedFormat('d F Y'),
                'inflow' => (int) ($closingRow['inflow'] ?? 0),
                'outflow' => (int) ($closingRow['outflow'] ?? 0),
                'fresh_money' => (int) ($closingRow['fresh_money'] ?? 0),
                'cumulative' => $runningBalance,
                'closed_by' => $closingRow['closed_by'] ?? '-',
                'closed_at' => $closingRow['closed_at'] ?? null,
                'has_closing' => (bool) $closingRow,
            ];
        }

        return $points;
    }
}
