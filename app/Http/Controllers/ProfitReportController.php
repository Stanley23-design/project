<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\ProfitReportService;
use App\Queries\ProfitReportQuery;
use Illuminate\Http\Request;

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
            'outlet', 'items.barang', 'items.itemBonuses', 'bonuses', 'returItems.barang',
        ])->whereIn('id', $salesIds)->get()->keyBy('id');
        $productIds = $office->flatMap(fn ($sale) => collect($sale->items ?? [])->pluck('barang_id'))->filter()->unique();
        $products = $productIds->isEmpty() ? collect() : Barang::whereIn('id', $productIds)->get()->keyBy('id');
        $reports->setCollection($reports->getCollection()->map(fn ($header) => $header->source === 'kantor'
            ? $profitReport->calculateOffice($office->get($header->id), $products)
            : $profitReport->calculateSales($sales->get($header->id))));
        $totals = $query->totals($filters);
        return view('laporan_profit', [
            'reports' => $reports,
            'filters' => array_merge(['from_date' => null, 'to_date' => null, 'source' => 'all', 'search' => null, 'per_page' => $perPage], $filters),
            'totalHargaJual' => $totals['harga_jual'],
            'totalModal' => $totals['modal_barang'],
            'totalBonus' => $totals['bonus'],
            'totalBonusDisc' => $totals['bonus_disc'],
            'totalProfit' => $totals['profit'],
        ]);
    }
}
