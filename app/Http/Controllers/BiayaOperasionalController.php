<?php

namespace App\Http\Controllers;

use App\Models\TblBarangkeluar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BiayaOperasionalController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'closing' => 'nullable|in:0,1,2',
            'barang_keluar_id' => 'nullable|integer|exists:tbl_barangkeluar,id',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $filters['per_page'] = (int) ($filters['per_page'] ?? 10);

        $query = TblBarangkeluar::query()
            ->with(['sales', 'supir', 'helper', 'wilayah'])
            ->whereNotNull('BIAYA_OPERASIONAL')
            ->where('BIAYA_OPERASIONAL', '!=', '[]')
            ->when($filters['barang_keluar_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('KD_NOTA_K', 'like', "%{$search}%")
                        ->orWhere('NO_PLAT', 'like', "%{$search}%")
                        ->orWhereHas('sales', fn ($sales) => $sales->where('nama_karyawan', 'like', "%{$search}%"))
                        ->orWhereHas('wilayah', fn ($wilayah) => $wilayah->where('nama_wilayah', 'like', "%{$search}%"));
                });
            })
            ->when($filters['from_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'TGL_TRANSAKSI', $date, null, true))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'TGL_TRANSAKSI', null, $date, true))
            ->when(isset($filters['closing']), fn ($query) => $query->where('CLOSING', (int) $filters['closing']));

        $total = (int) (clone $query)
            ->get(['id', 'BIAYA_OPERASIONAL'])
            ->sum(fn (TblBarangkeluar $record) => $record->total_biaya_operasional);

        $records = $query
            ->orderByDesc('TGL_TRANSAKSI')
            ->orderByDesc('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        return view('biaya-operasional.index', compact('records', 'filters', 'total'));
    }

    public function show(TblBarangkeluar $record)
    {
        $record->load(['sales', 'supir', 'helper', 'wilayah']);

        return view('biaya-operasional.show', compact('record'));
    }

    public function cetak(TblBarangkeluar $record)
    {
        $record->load(['sales', 'supir', 'helper', 'wilayah']);

        return view('biaya-operasional.cetak', compact('record'));
    }

    public function printSelected(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:tbl_barangkeluar,id',
        ]);

        $records = TblBarangkeluar::query()
            ->with('wilayah')
            ->whereNotNull('BIAYA_OPERASIONAL')
            ->where('BIAYA_OPERASIONAL', '!=', '[]')
            ->whereIn('id', $validated['ids'])
            ->orderBy('TGL_TRANSAKSI')
            ->orderBy('id')
            ->get();

        if ($records->count() !== count($validated['ids'])) {
            throw ValidationException::withMessages([
                'ids' => 'Satu atau beberapa Barang Keluar tidak memiliki Biaya Operasional.',
            ]);
        }

        return view('biaya-operasional.cetak-rekap', [
            'records' => $records,
            'dateFrom' => $records->min('TGL_TRANSAKSI'),
            'dateTo' => $records->max('TGL_TRANSAKSI'),
        ]);
    }

    public function create(Request $request)
    {
        $validated = $request->validate([
            'barang_keluar_id' => 'nullable|integer|exists:tbl_barangkeluar,id',
        ]);

        $routes = TblBarangkeluar::query()
            ->with(['sales', 'wilayah'])
            ->where('CLOSING', TblBarangkeluar::STATUS_BELUM_CLOSING)
            ->orderByDesc('TGL_TRANSAKSI')
            ->orderByDesc('id')
            ->get();

        $selectedRoute = null;
        if (isset($validated['barang_keluar_id'])) {
            $selectedRoute = TblBarangkeluar::with(['sales', 'supir', 'helper', 'wilayah'])
                ->findOrFail($validated['barang_keluar_id']);
            if ((int) $selectedRoute->CLOSING !== TblBarangkeluar::STATUS_BELUM_CLOSING) {
                return redirect()->route('biaya_operasional.create')
                    ->withErrors(['barang_keluar_id' => 'Biaya operasional hanya dapat diinput untuk Barang Keluar yang belum closing.']);
            }
        }

        return view('biaya-operasional.create', compact('routes', 'selectedRoute'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'barang_keluar_id' => 'required|integer|exists:tbl_barangkeluar,id',
            'items' => 'required|array|min:1|max:50',
            'items.*.komponen' => 'required|string|max:255',
            'items.*.harga' => 'required|integer|min:1|max:999999999999',
        ]);

        $record = DB::transaction(function () use ($validated) {
            $record = TblBarangkeluar::query()
                ->lockForUpdate()
                ->findOrFail($validated['barang_keluar_id']);

            if ((int) $record->CLOSING === TblBarangkeluar::STATUS_DIBATALKAN) {
                throw ValidationException::withMessages([
                    'barang_keluar_id' => 'Biaya operasional tidak dapat diubah karena Barang Keluar sudah dibatalkan.',
                ]);
            }
            if ((int) $record->CLOSING !== TblBarangkeluar::STATUS_BELUM_CLOSING) {
                throw ValidationException::withMessages([
                    'barang_keluar_id' => 'Biaya operasional hanya dapat diinput untuk Barang Keluar yang belum closing.',
                ]);
            }

            $amountBefore = $record->total_biaya_operasional;
            $items = collect($validated['items'])
                ->map(fn (array $item) => [
                    'komponen' => trim($item['komponen']),
                    'harga' => (int) $item['harga'],
                ])
                ->values()
                ->all();
            $amountAfter = (int) collect($items)->sum('harga');

            $record->update(['BIAYA_OPERASIONAL' => $items]);
            if ($amountBefore !== $amountAfter) {
                $record->operationalExpenseEntries()->create([
                    'user_id' => auth()->id(),
                    'nama_user' => auth()->user()->name,
                    'amount_before' => $amountBefore,
                    'amount_after' => $amountAfter,
                    'amount_delta' => $amountAfter - $amountBefore,
                    'details' => [
                        'source' => 'biaya_operasional_update',
                        'items' => $items,
                    ],
                ]);
            }

            return $record;
        }, 3);

        return redirect()->route('tbl_barangkeluar.detail', $record)
            ->with('success', 'Biaya operasional untuk '.$record->KD_NOTA_K.' berhasil disimpan.');
    }
}
