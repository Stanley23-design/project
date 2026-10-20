<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Services\BarangStockHistoryService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BarangStockHistoryController extends Controller
{
    public function index(Request $request, BarangStockHistoryService $history): mixed
    {
        $validated = $request->validate([
            'barang_id' => ['nullable', 'integer', 'exists:barangs,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'in:5,10,25,50'],
        ]);

        $barangs = Barang::query()
            ->orderBy('nama_barang')
            ->get(['id', 'nama_barang']);

        $selectedBarang = !empty($validated['barang_id'])
            ? $barangs->firstWhere('id', (int) $validated['barang_id'])
            : null;

        $from = !empty($validated['from'])
            ? Carbon::parse($validated['from'])
            : null;
        $to = !empty($validated['to'])
            ? Carbon::parse($validated['to'])
            : null;
        $perPage = (int) ($validated['per_page'] ?? 10);
        $rows = $history->paginate($selectedBarang, $from, $to, $perPage);

        return view('barang.kartu-stok', [
            'barangs' => $barangs,
            'rows' => $rows,
            'filters' => [
                'barang_id' => $validated['barang_id'] ?? null,
                'from' => $validated['from'] ?? null,
                'to' => $validated['to'] ?? null,
                'per_page' => $perPage,
            ],
        ]);
    }
}
