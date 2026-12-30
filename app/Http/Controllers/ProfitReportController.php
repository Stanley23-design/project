<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\ProfitReportService;
use App\Queries\ProfitReportQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfitReportController extends Controller
{
    public function index(Request $request, ProfitReportService $profitReport, ProfitReportQuery $query)
    {
        $filters = $request->validate([
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'source' => 'nullable|in:all,kantor,sales',
            'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|in:10,25,50',
        ]);
        $perPage = (int) ($filters['per_page'] ?? 10);
        $reports = $query->headers($filters)->orderByDesc('occurred_at')->orderBy('source')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
        $officeIds = $reports->getCollection()->where('source', 'kantor')->pluck('id');
        $salesIds = $reports->getCollection()->where('source', 'sales')->pluck('id');
        $office = $officeIds->isEmpty() ? collect() : PenjualanKantor::with(['outlet', 'tblPenjualankantor'])
            ->whereIn('id', $officeIds)->get()->keyBy('id');
        $sales = $salesIds->isEmpty() ? collect() : PenjualanSales::with([
            'outlet', 'items.barang.satuan', 'items.itemBonuses.barang.satuan', 'bonuses.barang.satuan', 'returItems.barang.satuan',
        ])->whereIn('id', $salesIds)->get()->keyBy('id');
        $productIds = $office->flatMap(function ($sale) {
            $items = collect($sale->items ?? []);
            return $items->pluck('barang_id')->concat($items->pluck('legacy_barang_id'))
                ->concat($items->flatMap(fn ($item) => collect($item['bonus'] ?? [])->pluck('barang_id')))
                ->concat(collect($sale->tblPenjualankantor?->bonus ?? [])->pluck('barang_id'));
        })->filter()->unique();
        $products = $productIds->isEmpty() ? collect() : Barang::with('satuan')->whereIn('id', $productIds)->get()->keyBy('id');
        $estimates = DB::table('profit_cost_estimates')->get()->keyBy('barang_id');
        $reports->setCollection($reports->getCollection()->map(fn ($header) => $header->source === 'kantor'
            ? $profitReport->partialOffice($office->get($header->id), $products, $estimates)
            : $profitReport->partialSales($sales->get($header->id), $estimates)));
        $totals = $query->totals($filters);
        $incompleteCount = 0;
        $partiallyCalculableCount = 0;
        $query->incompleteHeaders($filters)->orderBy('source')->orderBy('id')->chunk(500, function ($headers) use ($profitReport, $estimates, &$totals, &$incompleteCount, &$partiallyCalculableCount) {
            $incompleteCount += $headers->count();
            $officeIds = $headers->where('source', 'kantor')->pluck('id');
            $salesIds = $headers->where('source', 'sales')->pluck('id');
            $office = PenjualanKantor::with(['outlet', 'tblPenjualankantor'])->whereIn('id', $officeIds)->get();
            $sales = PenjualanSales::with(['outlet', 'items.barang.satuan', 'items.itemBonuses.barang.satuan', 'bonuses.barang.satuan', 'returItems.barang.satuan'])->whereIn('id', $salesIds)->get();
            $ids = $office->flatMap(function ($sale) {
                $items = collect($sale->items ?? []);
                return $items->pluck('barang_id')->concat($items->pluck('legacy_barang_id'))
                    ->concat($items->flatMap(fn ($item) => collect($item['bonus'] ?? [])->pluck('barang_id')))
                    ->concat(collect($sale->tblPenjualankantor?->bonus ?? [])->pluck('barang_id'));
            })->filter()->unique();
            $products = Barang::with('satuan')->whereIn('id', $ids)->get()->keyBy('id');
            foreach ($office as $sale) {
                $partial = $profitReport->partialOffice($sale, $products, $estimates);
                $partiallyCalculableCount += (int) $partial['has_calculable_items'];
                $this->adjustProfitTotals($totals, $profitReport->calculateOffice($sale, $products, $estimates), $partial);
            }
            foreach ($sales as $sale) {
                $partial = $profitReport->partialSales($sale, $estimates);
                $partiallyCalculableCount += (int) $partial['has_calculable_items'];
                $this->adjustProfitTotals($totals, $profitReport->calculateSales($sale, $estimates), $partial);
            }
        });
        return view('laporan_profit', [
            'reports' => $reports,
            'filters' => array_merge(['from_date' => null, 'to_date' => null, 'source' => 'all', 'search' => null, 'per_page' => $perPage], $filters),
            'totalHargaJual' => $totals['harga_jual'],
            'totalModal' => $totals['modal_barang'],
            'totalBonus' => $totals['bonus'],
            'totalBonusDisc' => $totals['bonus_disc'],
            'totalProfit' => $totals['profit'],
            'legacyItemsIncomplete' => $query->hasUnresolvedLegacyOfficeItems($filters),
            'incompleteCount' => $incompleteCount,
            'hasCalculableItems' => $reports->total() === 0 || $reports->total() > $incompleteCount || $partiallyCalculableCount > 0,
            'hasHistoricalEstimates' => $estimates->isNotEmpty() && (empty($filters['from_date']) || $filters['from_date'] <= '2026-12-31') && (empty($filters['to_date']) || $filters['to_date'] >= '2026-10-01'),
        ]);
    }

    private function adjustProfitTotals(array &$totals, array $original, array $partial): void
    {
        foreach (['harga_jual', 'modal_barang', 'bonus', 'bonus_disc', 'profit'] as $key) {
            $totals[$key] += $partial[$key] - $original[$key];
        }
    }
}
