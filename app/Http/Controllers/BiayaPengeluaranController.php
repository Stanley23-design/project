<?php

namespace App\Http\Controllers;

use App\Models\BiayaPengeluaran;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BiayaPengeluaranController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'status_pengeluaran' => ['nullable', Rule::in(array_keys(BiayaPengeluaran::statusOptions()))],
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);
        $filters['per_page'] = (int) ($filters['per_page'] ?? 10);

        $query = $this->filteredQuery($filters);
        $total = (int) (clone $query)->sum('TOTAL_BAYAR');
        $records = $query
            ->with(['items', 'admin'])
            ->orderByDesc('TGL_TRANSAKSI')
            ->orderByDesc('WKT_TRANSAKSI')
            ->orderByDesc('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        return view('biaya-pengeluaran.index', compact('records', 'filters', 'total'));
    }

    public function create()
    {
        return view('biaya-pengeluaran.create', [
            'previewCode' => $this->nextCode(now()),
            'statusOptions' => BiayaPengeluaran::statusOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateExpense($request);

        $record = DB::transaction(function () use ($validated, $request) {
            $now = now();
            $items = collect($validated['items'])
                ->map(fn (array $item) => [
                    'NAMA_KOMPONEN' => trim($item['nama_komponen']),
                    'HARGA' => (int) $item['harga'],
                ])
                ->values();
            $total = (int) $items->sum('HARGA');
            $code = $this->nextCode($now, true);

            $record = BiayaPengeluaran::create([
                'KD_NOTA_BK' => $code,
                'ID_ADMIN' => $request->user()->id,
                'NAMA_ADMIN' => $request->user()->name,
                'STATUS_PENGELUARAN' => $validated['status_pengeluaran'],
                'CATATAN' => filled($validated['catatan'] ?? null)
                    ? trim($validated['catatan'])
                    : null,
                'TGL_TRANSAKSI' => $now->toDateString(),
                'WKT_TRANSAKSI' => $now->format('H:i:s'),
                'TOTAL_BAYAR' => $total,
            ]);

            $record->items()->createMany(
                $items->map(fn (array $item) => $item + ['KD_NOTA_BK' => $code])->all()
            );

            return $record;
        }, 3);

        return redirect()
            ->route('biaya_pengeluaran.show', $record)
            ->with('success', "Biaya pengeluaran {$record->KD_NOTA_BK} berhasil disimpan.");
    }

    public function edit(BiayaPengeluaran $biayaPengeluaran)
    {
        $biayaPengeluaran->load('items');

        return view('biaya-pengeluaran.create', [
            'isEdit' => true,
            'biayaPengeluaran' => $biayaPengeluaran,
            'previewCode' => $biayaPengeluaran->KD_NOTA_BK,
            'statusOptions' => BiayaPengeluaran::statusOptions(),
            'formItems' => $biayaPengeluaran->items->map(fn ($item) => [
                'nama_komponen' => $item->NAMA_KOMPONEN,
                'harga' => $item->HARGA,
            ])->values()->all(),
        ]);
    }

    public function update(Request $request, BiayaPengeluaran $biayaPengeluaran)
    {
        $validated = $this->validateExpense($request);

        DB::transaction(function () use ($validated, $biayaPengeluaran): void {
            $items = collect($validated['items'])
                ->map(fn (array $item) => [
                    'NAMA_KOMPONEN' => trim($item['nama_komponen']),
                    'HARGA' => (int) $item['harga'],
                ])
                ->values();

            $biayaPengeluaran->update([
                'STATUS_PENGELUARAN' => $validated['status_pengeluaran'],
                'CATATAN' => filled($validated['catatan'] ?? null)
                    ? trim($validated['catatan'])
                    : null,
                'TOTAL_BAYAR' => (int) $items->sum('HARGA'),
            ]);

            $biayaPengeluaran->items()->delete();
            $biayaPengeluaran->items()->createMany(
                $items->map(fn (array $item) => $item + [
                    'KD_NOTA_BK' => $biayaPengeluaran->KD_NOTA_BK,
                ])->all()
            );
        }, 3);

        return redirect()
            ->route('biaya_pengeluaran.show', $biayaPengeluaran)
            ->with('success', "Biaya pengeluaran {$biayaPengeluaran->KD_NOTA_BK} berhasil diperbarui.");
    }

    public function show(BiayaPengeluaran $biayaPengeluaran)
    {
        $biayaPengeluaran->load(['items', 'admin']);

        return view('biaya-pengeluaran.show', compact('biayaPengeluaran'));
    }

    public function cetak(BiayaPengeluaran $biayaPengeluaran)
    {
        $biayaPengeluaran->load(['items', 'admin']);

        return view('biaya-pengeluaran.cetak', compact('biayaPengeluaran'));
    }

    public function printSelected(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:tbl_biayapengeluaran,id'],
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'status_pengeluaran' => ['nullable', Rule::in(array_keys(BiayaPengeluaran::statusOptions()))],
        ]);

        $filters = [
            'from_date' => $validated['from_date'] ?? null,
            'to_date' => $validated['to_date'] ?? null,
            'status_pengeluaran' => $validated['status_pengeluaran'] ?? null,
        ];
        $ids = collect($validated['ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $records = $this->filteredQuery($filters)
            ->whereIn('id', $ids)
            ->with(['items', 'admin'])
            ->orderBy('TGL_TRANSAKSI')
            ->orderBy('WKT_TRANSAKSI')
            ->orderBy('id')
            ->get();

        if ($records->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'ids' => 'Satu atau beberapa biaya pengeluaran tidak tersedia pada filter yang dipilih.',
            ]);
        }

        return view('biaya-pengeluaran.cetak-terpilih', [
            'records' => $records,
            'filters' => $filters,
        ]);
    }

    private function filteredQuery(array $filters): Builder
    {
        return BiayaPengeluaran::query()
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('KD_NOTA_BK', 'like', "%{$search}%")
                        ->orWhere('NAMA_ADMIN', 'like', "%{$search}%")
                        ->orWhere('CATATAN', 'like', "%{$search}%")
                        ->orWhereHas('items', fn (Builder $items) => $items
                            ->where('NAMA_KOMPONEN', 'like', "%{$search}%"));
                });
            })
            ->when($filters['from_date'] ?? null, fn (Builder $query, string $date) => \App\Queries\ReportDateRange::apply($query, 'TGL_TRANSAKSI', $date, null, true))
            ->when($filters['to_date'] ?? null, fn (Builder $query, string $date) => \App\Queries\ReportDateRange::apply($query, 'TGL_TRANSAKSI', null, $date, true))
            ->when($filters['status_pengeluaran'] ?? null, fn (Builder $query, string $status) => $query
                ->where('STATUS_PENGELUARAN', $status));
    }

    private function validateExpense(Request $request): array
    {
        return $request->validate([
            'status_pengeluaran' => ['required', Rule::in(array_keys(BiayaPengeluaran::statusOptions()))],
            'catatan' => 'nullable|string|max:500',
            'items' => 'required|array|min:1|max:50',
            'items.*.nama_komponen' => 'required|string|max:150',
            'items.*.harga' => 'required|integer|min:1|max:999999999999',
        ]);
    }

    private function nextCode(CarbonInterface $date, bool $lock = false): string
    {
        $prefix = 'BP-PMD/'.$date->format('my').'-';
        $query = BiayaPengeluaran::query()
            ->where('KD_NOTA_BK', 'like', $prefix.'%')
            ->orderByDesc('KD_NOTA_BK');

        if ($lock) {
            $query->lockForUpdate();
        }

        $lastCode = $query->value('KD_NOTA_BK');
        $lastSequence = $lastCode
            ? (int) substr($lastCode, strrpos($lastCode, '-') + 1)
            : 0;

        return $prefix.str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT);
    }
}
