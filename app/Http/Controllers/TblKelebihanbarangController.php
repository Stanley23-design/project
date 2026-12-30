<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\KelebihanBarangItem;
use App\Models\KelebihanBarangProcess;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Models\TblKelebihanbarang;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TblKelebihanbarangController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::in(['pending', 'returned', 'cancelled'])],
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $kelebihan = TblKelebihanbarang::query()
            ->with(['barangKeluar.wilayah', 'barangKeluar.sales', 'items'])
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('KD_NOTA_KB', 'like', "%{$search}%")
                        ->orWhere('KD_NOTA_K', 'like', "%{$search}%")
                        ->orWhereHas('barangKeluar.sales', fn ($sales) => $sales->where(
                            'nama_karyawan',
                            'like',
                            "%{$search}%"
                        ));
                });
            })
            ->when(($filters['status'] ?? null) === 'pending', fn ($query) => $query
                ->where('STS', TblKelebihanbarang::STATUS_PENDING)
                ->where('STS_BATAL', false))
            ->when(($filters['status'] ?? null) === 'returned', fn ($query) => $query
                ->where('STS', TblKelebihanbarang::STATUS_RETURNED)
                ->where('STS_BATAL', false))
            ->when(($filters['status'] ?? null) === 'cancelled', fn ($query) => $query
                ->where('STS_BATAL', true))
            ->when($filters['from_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'TGL_TRANSAKSI', $date, null, true))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'TGL_TRANSAKSI', null, $date, true))
            ->orderByDesc('TGL_TRANSAKSI')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->appends($request->query());

        return view('tbl-kelebihanbarang.index', compact('kelebihan', 'filters'));
    }

    public function create(Request $request)
    {
        $validated = $request->validate([
            'barang_keluar_id' => 'nullable|integer|exists:tbl_barangkeluar,id',
        ]);

        $barangKeluars = TblBarangkeluar::query()
            ->with(['sales', 'wilayah'])
            ->where('CLOSING', TblBarangkeluar::STATUS_BELUM_CLOSING)
            ->orderByDesc('TGL_TRANSAKSI')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $selectedRouteId = isset($validated['barang_keluar_id'])
            ? (int) $validated['barang_keluar_id']
            : null;
        $kdNotaKb = $this->nextReferenceCode();

        return view('tbl-kelebihanbarang.create', compact(
            'kdNotaKb',
            'barangKeluars',
            'selectedRouteId'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'barang_keluar_id' => 'required|integer|exists:tbl_barangkeluar,id',
            'tanggal_transaksi' => 'required|date',
            'catatan' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|distinct|exists:tbl_keranjangbarangkeluar,id',
            'items.*.qty' => 'required|integer|min:0|max:1000000',
        ]);

        $header = DB::transaction(function () use ($validated) {
            $route = TblBarangkeluar::query()
                ->with(['wilayah', 'sales', 'supir', 'helper'])
                ->lockForUpdate()
                ->findOrFail($validated['barang_keluar_id']);

            if ((int) $route->CLOSING !== TblBarangkeluar::STATUS_BELUM_CLOSING) {
                throw ValidationException::withMessages([
                    'barang_keluar_id' => 'Kelebihan barang hanya dapat dibuat dari Barang Keluar yang belum closing.',
                ]);
            }

            $submitted = collect($validated['items'])->keyBy('item_id');
            $selected = $submitted->filter(fn ($row) => (int) $row['qty'] > 0);
            if ($selected->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Masukkan minimal satu jumlah barang yang lebih.',
                ]);
            }

            $routeItems = $route->items()
                ->with('barang')
                ->whereIn('id', $selected->keys())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($routeItems->count() !== $selected->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Salah satu barang tidak berasal dari Barang Keluar yang dipilih.',
                ]);
            }
            Barang::whereIn('id', $routeItems->pluck('ID_BARANG')->filter()->unique())
                ->orderBy('id')->lockForUpdate()->get()
                ->each(fn (Barang $barang) => \App\Services\MasterDataUsage::requireActive($barang, 'items'));

            $code = $this->nextReferenceCode(true);
            $jsonItems = $selected->map(function ($row, $lineId) use ($routeItems) {
                /** @var TblBarangkeluarItem $line */
                $line = $routeItems->get((int) $lineId);
                $info = $line->INFO_BARANG ?? [];

                return [
                    'item_id' => $line->id,
                    'barang_id' => $line->ID_BARANG,
                    'nama_barang' => $line->barang?->nama_barang ?? ($info['nama_barang'] ?? '-'),
                    'qty' => (int) $row['qty'],
                    'jenis' => strtolower((string) $line->JENIS),
                    'nama_satuan' => $line->NAMA_SATUAN,
                ];
            })->values()->all();

            $header = TblKelebihanbarang::create([
                'BARANG_KELUAR_ID' => $route->id,
                'KD_NOTA_KB' => $code,
                'KD_NOTA_K' => $route->KD_NOTA_K,
                'ID_ADMIN' => auth()->id(),
                'TGL_TRANSAKSI' => $validated['tanggal_transaksi'],
                'WKT_TRANSAKSI' => now()->format('H:i:s'),
                'STS' => TblKelebihanbarang::STATUS_PENDING,
                'STS_BATAL' => false,
                'CATATAN' => $validated['catatan'] ?? null,
                'INFO_KELEBIHANBARANG' => $jsonItems,
            ]);

            foreach ($selected as $lineId => $row) {
                /** @var TblBarangkeluarItem $line */
                $line = $routeItems->get((int) $lineId);
                $info = $line->INFO_BARANG ?? [];
                $header->items()->create([
                    'BARANG_KELUAR_ITEM_ID' => $line->id,
                    'KD_NOTA_KB' => $code,
                    'KD_NOTA_K' => $route->KD_NOTA_K,
                    'ID_BARANG' => $line->ID_BARANG,
                    'QTY' => (int) $row['qty'],
                    'JENIS' => strtolower((string) $line->JENIS),
                    'NAMA_SATUAN' => $line->NAMA_SATUAN,
                    'INFO_BARANG' => [
                        'nama_barang' => $line->barang?->nama_barang ?? ($info['nama_barang'] ?? '-'),
                        'barang_keluar_qty' => (int) $line->QTY,
                        'sisa_sistem' => (int) $line->SISA_QTY,
                        'fisik_tercatat' => $line->PHYSICAL_QTY === null
                            ? null
                            : (int) $line->PHYSICAL_QTY,
                    ] + (data_get($info, 'custom_unit_snapshot') === 'custom-v1' ? ['custom_unit_snapshot' => 'custom-v1'] : []),
                ]);
            }

            return $header;
        }, 3);

        return redirect()->route('tbl_kelebihanbarang.show', $header)
            ->with('success', 'Kelebihan barang berhasil dicatat. Stok belum berubah sampai Kembali Stok dikonfirmasi.');
    }

    public function show(TblKelebihanbarang $tblKelebihanbarang)
    {
        $this->loadTransaction($tblKelebihanbarang);

        return view('tbl-kelebihanbarang.show', compact('tblKelebihanbarang'));
    }

    public function outletSales(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'status' => ['nullable', Rule::in(['active', 'cancelled'])],
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $processes = $this->outletSaleProcessesQuery()
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('KD_NOTA_PROSES', 'like', "%{$search}%")
                        ->orWhereHas('header', function ($header) use ($search) {
                            $header->where('KD_NOTA_KB', 'like', "%{$search}%")
                                ->orWhere('KD_NOTA_K', 'like', "%{$search}%");
                        })
                        ->orWhereHas('outlet', fn ($outlet) => $outlet->where('nama_outlet', 'like', "%{$search}%"));
                });
            })
            ->when(($filters['status'] ?? null) === 'active', fn ($query) => $query->where('STS_BATAL', false))
            ->when(($filters['status'] ?? null) === 'cancelled', fn ($query) => $query->where('STS_BATAL', true))
            ->when($filters['from_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'TGL_TRANSAKSI', $date, null, true))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'TGL_TRANSAKSI', null, $date, true))
            ->orderByDesc('TGL_TRANSAKSI')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->appends($request->query());

        return view('tbl-kelebihanbarang.outlet-sales-index', compact('processes', 'filters'));
    }

    public function printOutletSalesSelected(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:tbl_proseskelebihanbarang,id',
        ]);

        $records = $this->outletSaleProcessesQuery()
            ->whereIn('id', $validated['ids'])
            ->orderBy('TGL_TRANSAKSI')
            ->orderBy('id')
            ->get();

        if ($records->count() !== count($validated['ids'])) {
            throw ValidationException::withMessages([
                'ids' => 'Satu atau beberapa nota bukan merupakan penjualan outlet dari Kelebihan Barang.',
            ]);
        }

        return view('tbl-kelebihanbarang.outlet-sales-print-selected', [
            'records' => $records,
            'dateFrom' => $records->min('TGL_TRANSAKSI'),
            'dateTo' => $records->max('TGL_TRANSAKSI'),
        ]);
    }

    public function outletSaleShow(KelebihanBarangProcess $process)
    {
        $this->loadOutletSaleProcess($process);

        return view('tbl-kelebihanbarang.outlet-sale-show', compact('process'));
    }

    public function outletSalePrint(KelebihanBarangProcess $process)
    {
        $this->loadOutletSaleProcess($process);

        return view('tbl-kelebihanbarang.outlet-sale-print', compact('process'));
    }

    public function outletSaleForm(Request $request, TblKelebihanbarang $tblKelebihanbarang)
    {
        abort_if($tblKelebihanbarang->STS_BATAL, 404);

        $selection = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|distinct|exists:tbl_keranjang_kelebihanbarang,id',
            'items.*.qty' => 'required|integer|min:1|max:1000000',
        ]);

        $this->loadTransaction($tblKelebihanbarang);
        $selectedRows = collect($selection['items'])->keyBy('item_id');
        $items = $tblKelebihanbarang->items
            ->filter(fn (KelebihanBarangItem $item) => $selectedRows->has($item->id))
            ->values();

        if ($items->count() !== $selectedRows->count()) {
            throw ValidationException::withMessages([
                'items' => 'Salah satu barang bukan bagian dari transaksi kelebihan yang dipilih.',
            ]);
        }

        $selectedQuantities = [];
        foreach ($items as $item) {
            $qty = (int) $selectedRows->get($item->id)['qty'];
            $remaining = $item->remainingQuantity();
            if ($qty > $remaining) {
                throw ValidationException::withMessages([
                    'items' => "Jumlah {$item->NAMA_SATUAN} tidak boleh melebihi sisa barang lebih {$remaining}.",
                ]);
            }
            $selectedQuantities[$item->id] = $qty;
        }

        $outlets = Outlet::active()->with(['statusOutlet', 'wilayah'])
            ->where('id_wilayah', $tblKelebihanbarang->barangKeluar?->ID_WILAYAH)
            ->orderBy('nama_outlet')
            ->get();
        $processCode = $this->nextProcessReferenceCode();

        return view('tbl-kelebihanbarang.penjualan-outlet', compact(
            'tblKelebihanbarang',
            'items',
            'selectedQuantities',
            'outlets',
            'processCode'
        ));
    }

    public function storeOutletSale(Request $request, TblKelebihanbarang $tblKelebihanbarang)
    {
        $wilayahId = $tblKelebihanbarang->barangKeluar()->value('ID_WILAYAH');
        $validated = $request->validate([
            'outlet_id' => [
                'required',
                'integer',
                Rule::exists('outlets', 'id')->where('id_wilayah', $wilayahId)->where('is_active', true),
            ],
            'transaction_at' => 'required|date',
            'catatan' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|distinct|exists:tbl_keranjang_kelebihanbarang,id',
            'items.*.qty' => 'required|integer|min:1|max:1000000',
            'items.*.harga_jual' => 'required|integer|min:0',
        ]);

        DB::transaction(function () use ($validated, $tblKelebihanbarang) {
            $header = TblKelebihanbarang::query()
                ->lockForUpdate()
                ->findOrFail($tblKelebihanbarang->id);

            if ($header->STS_BATAL) {
                throw ValidationException::withMessages([
                    'kelebihan_barang' => 'Transaksi kelebihan barang ini sudah dibatalkan.',
                ]);
            }

            $rows = collect($validated['items'])
                ->filter(fn ($row) => (int) $row['qty'] > 0)
                ->values();
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Masukkan minimal satu jumlah barang yang akan dijual.',
                ]);
            }

            $items = KelebihanBarangItem::query()
                ->where('KELEBIHAN_BARANG_ID', $header->id)
                ->whereIn('id', $rows->pluck('item_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($items->count() !== $rows->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Salah satu barang tidak berasal dari transaksi kelebihan yang dipilih.',
                ]);
            }

            $outlet = Outlet::lockForUpdate()->findOrFail($validated['outlet_id']);
            \App\Services\MasterDataUsage::requireActive($outlet, 'outlet_id');

            $process = KelebihanBarangProcess::create([
                'KELEBIHAN_BARANG_ID' => $header->id,
                'KD_NOTA_KB' => $header->KD_NOTA_KB,
                'TIPE_PROSES' => KelebihanBarangProcess::TYPE_OUTLET_SALE,
                'KD_NOTA_PROSES' => $this->nextProcessReferenceCode(true),
                'ID_OUTLET' => $validated['outlet_id'],
                'TOTAL_HARGA' => 0,
                'ID_ADMIN' => auth()->id(),
                'TGL_TRANSAKSI' => $validated['transaction_at'],
                'WKT_TRANSAKSI' => now()->format('H:i:s'),
                'CATATAN' => $validated['catatan'] ?? null,
                'STS_BATAL' => false,
            ]);

            $total = 0;
            foreach ($rows as $row) {
                /** @var KelebihanBarangItem $item */
                $item = $items->get((int) $row['item_id']);
                $qty = (int) $row['qty'];
                $remaining = $item->remainingQuantity();
                if ($qty > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah {$item->NAMA_SATUAN} tidak boleh melebihi sisa barang lebih {$remaining}.",
                    ]);
                }

                $price = (int) $row['harga_jual'];
                $lineTotal = $price * $qty;
                $process->items()->create([
                    'KELEBIHAN_BARANG_ITEM_ID' => $item->id,
                    'KD_NOTA_KB' => $header->KD_NOTA_KB,
                    'ID_BARANG' => $item->ID_BARANG,
                    'NAMA_BARANG' => $item->nama_barang,
                    'NAMA_SATUAN' => $item->NAMA_SATUAN,
                    'QTY' => $qty,
                    'HARGA_JUAL' => $price,
                    'TOTAL_HARGA' => $lineTotal,
                    'JENIS' => $item->JENIS,
                    'CATATAN' => $validated['catatan'] ?? null,
                    'STS' => 1,
                ]);
                $total += $lineTotal;
            }

            $process->update(['TOTAL_HARGA' => $total]);
            $this->refreshHeaderStatus($header);
        }, 3);

        return redirect()->route('tbl_kelebihanbarang.show', $tblKelebihanbarang)
            ->with('success', 'Penjualan outlet dari barang lebih berhasil dicatat. Stok dan Fresh Money tidak berubah.');
    }

    public function returnStock(Request $request, TblKelebihanbarang $tblKelebihanbarang)
    {
        $validated = $request->validate([
            'catatan' => 'nullable|string|max:1000',
            'items' => 'nullable|array',
            'items.*.item_id' => 'required|integer|distinct|exists:tbl_keranjang_kelebihanbarang,id',
            'items.*.qty' => 'nullable|integer|min:0|max:1000000',
            'items.*.catatan' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($validated, $tblKelebihanbarang) {
            $header = TblKelebihanbarang::query()
                ->lockForUpdate()
                ->findOrFail($tblKelebihanbarang->id);

            if ($header->STS_BATAL) {
                throw ValidationException::withMessages([
                    'kelebihan_barang' => 'Transaksi ini sudah dibatalkan.',
                ]);
            }

            $legacyFullReturn = ! array_key_exists('items', $validated) || $validated['items'] === null;
            $submitted = $legacyFullReturn
                ? $header->items()->get()->map(fn (KelebihanBarangItem $item) => ['item_id' => $item->id])->keyBy('item_id')
                : collect($validated['items'])->keyBy('item_id');
            if ($submitted->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Pilih minimal satu barang yang akan dikembalikan.',
                ]);
            }
            $items = KelebihanBarangItem::query()
                ->where('KELEBIHAN_BARANG_ID', $header->id)
                ->whereIn('id', $submitted->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($items->count() !== $submitted->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Salah satu barang tidak berasal dari transaksi kelebihan yang dipilih.',
                ]);
            }
            if ($items->sum(fn (KelebihanBarangItem $item) => $item->remainingQuantity()) < 1) {
                throw ValidationException::withMessages([
                    'kelebihan_barang' => 'Semua barang lebih pada transaksi ini sudah diproses atau dikembalikan.',
                ]);
            }

            $rows = $legacyFullReturn
                ? $submitted
                : $submitted->filter(fn ($row) => ! array_key_exists('qty', $row)
                    || $row['qty'] === null
                    || (int) $row['qty'] > 0);
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Masukkan minimal satu jumlah barang yang akan dikembalikan.',
                ]);
            }

            $process = KelebihanBarangProcess::create([
                'KELEBIHAN_BARANG_ID' => $header->id,
                'KD_NOTA_KB' => $header->KD_NOTA_KB,
                'TIPE_PROSES' => KelebihanBarangProcess::TYPE_RETURN_STOCK,
                'ID_ADMIN' => auth()->id(),
                'TGL_TRANSAKSI' => now()->toDateString(),
                'WKT_TRANSAKSI' => now()->format('H:i:s'),
                'CATATAN' => $validated['catatan'] ?? null,
                'STS_BATAL' => false,
            ]);

            foreach ($rows as $itemId => $row) {
                /** @var KelebihanBarangItem $item */
                $item = $items->get((int) $itemId);
                $remaining = $item->remainingQuantity();
                $qty = array_key_exists('qty', $row) && $row['qty'] !== null
                    ? (int) $row['qty']
                    : $remaining;
                if ($qty < 1 || $qty > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah {$item->NAMA_SATUAN} harus positif dan tidak boleh melebihi sisa barang lebih {$remaining}.",
                    ]);
                }
                $this->addWarehouseStock($item, $qty);
                $process->items()->create([
                    'KELEBIHAN_BARANG_ITEM_ID' => $item->id,
                    'KD_NOTA_KB' => $header->KD_NOTA_KB,
                    'ID_BARANG' => $item->ID_BARANG,
                    'NAMA_BARANG' => $item->nama_barang,
                    'NAMA_SATUAN' => $item->NAMA_SATUAN,
                    'QTY' => $qty,
                    'HARGA_JUAL' => 0,
                    'TOTAL_HARGA' => 0,
                    'JENIS' => $item->JENIS,
                    'CATATAN' => $row['catatan'] ?? null,
                    'STS' => 1,
                ]);
            }

            $header->update(['TGL_KEMBALI' => now()]);
            $this->refreshHeaderStatus($header);
        }, 3);

        return redirect()->route('tbl_kelebihanbarang.show', $tblKelebihanbarang)
            ->with('success', 'Seluruh barang lebih berhasil dikembalikan ke stok utama.');
    }

    public function cancel(Request $request, TblKelebihanbarang $tblKelebihanbarang)
    {
        $validated = $request->validate([
            'catatan_pembatalan' => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($validated, $tblKelebihanbarang) {
            $header = TblKelebihanbarang::query()
                ->lockForUpdate()
                ->findOrFail($tblKelebihanbarang->id);

            if ($header->STS_BATAL) {
                return;
            }

            $processes = KelebihanBarangProcess::query()
                ->where('KELEBIHAN_BARANG_ID', $header->id)
                ->where('STS_BATAL', false)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            foreach ($processes as $process) {
                $processItems = $process->items()
                    ->where('STS', 1)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                if ($process->TIPE_PROSES === KelebihanBarangProcess::TYPE_RETURN_STOCK) {
                    foreach ($processItems as $processItem) {
                        $sourceItem = KelebihanBarangItem::query()
                            ->where('KELEBIHAN_BARANG_ID', $header->id)
                            ->lockForUpdate()
                            ->find($processItem->KELEBIHAN_BARANG_ITEM_ID);
                        if ($sourceItem) {
                            $this->subtractWarehouseStock($sourceItem, (int) $processItem->QTY);
                        }
                    }
                }

                $process->items()->update(['STS' => 0]);
                $process->update([
                    'STS_BATAL' => true,
                    'CANCELLED_AT' => now(),
                    'CANCELLED_BY' => auth()->id(),
                ]);
            }

            $header->update([
                'STS_BATAL' => true,
                'CANCELLED_AT' => now(),
                'CANCELLED_BY' => auth()->id(),
                'CATATAN' => $this->appendCancellationNote(
                    $header->CATATAN,
                    $validated['catatan_pembatalan'] ?? null
                ),
            ]);
        }, 3);

        return redirect()->route('tbl_kelebihanbarang.show', $tblKelebihanbarang)
            ->with('success', 'Transaksi kelebihan barang berhasil dibatalkan dan perubahan stok telah dibalik.');
    }

    public function cancelOutletSale(KelebihanBarangProcess $process)
    {
        $headerId = (int) $process->KELEBIHAN_BARANG_ID;

        DB::transaction(function () use ($process, $headerId) {
            $header = TblKelebihanbarang::query()->lockForUpdate()->findOrFail($headerId);
            $locked = KelebihanBarangProcess::query()
                ->where('KELEBIHAN_BARANG_ID', $header->id)
                ->lockForUpdate()
                ->findOrFail($process->id);
            abort_unless($locked->TIPE_PROSES === KelebihanBarangProcess::TYPE_OUTLET_SALE, 404);

            if ($locked->STS_BATAL) {
                return;
            }

            $locked->items()->update(['STS' => 0]);
            $locked->update([
                'STS_BATAL' => true,
                'CANCELLED_AT' => now(),
                'CANCELLED_BY' => auth()->id(),
            ]);
            $this->refreshHeaderStatus($header);
        }, 3);

        return redirect()->route('tbl_kelebihanbarang.show', $headerId)
            ->with('success', 'Penjualan outlet dibatalkan; jumlah barang lebih tersedia kembali. Stok dan Fresh Money tidak berubah.');
    }

    public function print(TblKelebihanbarang $tblKelebihanbarang)
    {
        $this->loadTransaction($tblKelebihanbarang);

        return view('tbl-kelebihanbarang.print', compact('tblKelebihanbarang'));
    }

    public function getBarangKeluar(Request $request)
    {
        $validated = $request->validate([
            'barang_keluar_id' => 'nullable|integer|exists:tbl_barangkeluar,id|required_without:kd_nota_k',
            'kd_nota_k' => 'nullable|string|max:30|required_without:barang_keluar_id',
        ]);

        $record = TblBarangkeluar::query()
            ->with(['wilayah', 'supir', 'sales', 'helper', 'items.barang'])
            ->when($validated['barang_keluar_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when($validated['kd_nota_k'] ?? null, fn ($query, $code) => $query->where('KD_NOTA_K', $code))
            ->first();

        if (! $record) {
            return response()->json(null, 404);
        }

        return response()->json([
            'id' => $record->id,
            'kode' => $record->KD_NOTA_K,
            'tanggal_transaksi' => $record->TGL_TRANSAKSI?->format('d-m-Y')
                ?? $record->created_at?->format('d-m-Y H:i')
                ?? '-',
            'nama_supir' => $record->supir?->nama_karyawan ?? '-',
            'nama_helper' => $record->helper?->nama_karyawan ?? '-',
            'nama_sales' => $record->sales?->nama_karyawan ?? '-',
            'wilayah' => $record->wilayah?->nama_wilayah ?? '-',
            'no_plat_mobil' => $record->NO_PLAT ?? '-',
            'status_closing' => match ((int) $record->CLOSING) {
                TblBarangkeluar::STATUS_SUDAH_CLOSING => 'Sudah Closing',
                TblBarangkeluar::STATUS_DIBATALKAN => 'Dibatalkan',
                default => 'Belum Closing',
            },
            'can_create' => (int) $record->CLOSING === TblBarangkeluar::STATUS_BELUM_CLOSING,
            'items' => $record->items->filter(fn ($item) => $item->barang?->is_active !== false)->map(function (TblBarangkeluarItem $item) {
                $info = $item->INFO_BARANG ?? [];

                return [
                    'item_id' => $item->id,
                    'barang_id' => $item->ID_BARANG,
                    'nama_barang' => $item->barang?->nama_barang ?? ($info['nama_barang'] ?? '-'),
                    'qty' => (int) $item->QTY,
                    'sisa_qty' => (int) $item->SISA_QTY,
                    'physical_qty' => $item->PHYSICAL_QTY === null
                        ? null
                        : (int) $item->PHYSICAL_QTY,
                    'jenis' => strtolower((string) $item->JENIS),
                    'satuan' => $item->NAMA_SATUAN,
                ];
            })->values(),
        ]);
    }

    private function loadTransaction(TblKelebihanbarang $header): void
    {
        $header->load([
            'barangKeluar.wilayah',
            'barangKeluar.sales',
            'barangKeluar.supir',
            'barangKeluar.helper',
            'admin',
            'cancelledBy',
            'items' => fn ($items) => $items->withProcessedQuantity(),
            'items.barang',
            'processes.admin',
            'processes.outlet',
            'processes.items.sourceItem',
        ]);
    }

    private function loadOutletSaleProcess(KelebihanBarangProcess $process): void
    {
        abort_unless($process->TIPE_PROSES === KelebihanBarangProcess::TYPE_OUTLET_SALE, 404);

        $process->load([
            'header.barangKeluar.wilayah',
            'header.barangKeluar.sales',
            'header.admin',
            'outlet.statusOutlet',
            'outlet.wilayah',
            'admin',
            'items.sourceItem',
        ]);
    }

    private function outletSaleProcessesQuery()
    {
        return KelebihanBarangProcess::query()
            ->with([
                'header.barangKeluar',
                'outlet',
                'admin',
                'items',
            ])
            ->where('TIPE_PROSES', KelebihanBarangProcess::TYPE_OUTLET_SALE);
    }

    private function nextProcessReferenceCode(bool $lock = false): string
    {
        $prefix = 'PJO-KLB-PMD/'.now()->format('my').'-';
        $query = KelebihanBarangProcess::query()
            ->where('KD_NOTA_PROSES', 'like', $prefix.'%')
            ->orderByDesc('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $lastCode = $query->value('KD_NOTA_PROSES');
        $lastNumber = $lastCode ? (int) Str::afterLast($lastCode, '-') : 0;

        return $prefix.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    private function refreshHeaderStatus(TblKelebihanbarang $header): void
    {
        if ($header->STS_BATAL) {
            return;
        }

        $remaining = $header->items()->get()->sum(
            fn (KelebihanBarangItem $item) => $item->remainingQuantity()
        );
        $header->update([
            'STS' => $remaining === 0
                ? TblKelebihanbarang::STATUS_RETURNED
                : TblKelebihanbarang::STATUS_PENDING,
        ]);
    }

    private function nextReferenceCode(bool $lock = false): string
    {
        $prefix = 'LB-PMD/'.now()->format('my').'-';
        $query = TblKelebihanbarang::query()
            ->where('KD_NOTA_KB', 'like', $prefix.'%')
            ->orderByDesc('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $lastCode = $query->value('KD_NOTA_KB');
        $lastNumber = $lastCode ? (int) Str::afterLast($lastCode, '-') : 0;

        return $prefix.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    private function addWarehouseStock(KelebihanBarangItem $item, int $qty): void
    {
        $barang = $this->lockedBarang($item);
        $column = $this->stockColumn((string) $item->JENIS);
        $barang->{$column} = (int) ($barang->{$column} ?? 0) + $qty;
        $barang->normalizeCustomTwoUnitStock();
        $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
        $barang->save();
    }

    private function subtractWarehouseStock(KelebihanBarangItem $item, int $qty): void
    {
        $barang = $this->lockedBarang($item);
        $column = $this->stockColumn((string) $item->JENIS);
        $barang->restoreCustomUnitForReversal((string) $item->JENIS, $qty);
        $available = (int) ($barang->{$column} ?? 0);
        if ($available < $qty) {
            throw ValidationException::withMessages([
                'kelebihan_barang' => "Stok {$item->nama_barang} tidak cukup untuk membatalkan pengembalian.",
            ]);
        }
        $barang->{$column} = $available - $qty;
        $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
        $barang->save();
    }

    private function lockedBarang(KelebihanBarangItem $item): Barang
    {
        if (! $item->ID_BARANG) {
            throw ValidationException::withMessages([
                'kelebihan_barang' => "Master barang {$item->nama_barang} tidak tersedia.",
            ]);
        }
        $barang = Barang::query()->whereKey($item->ID_BARANG)->lockForUpdate()->first();
        if (! $barang) {
            throw ValidationException::withMessages([
                'kelebihan_barang' => "Master barang {$item->nama_barang} tidak tersedia.",
            ]);
        }

        return $barang;
    }

    private function stockColumn(string $unit): string
    {
        return match (strtolower($unit)) {
            'dus' => 'qtystok',
            'pack' => 'stok_sub',
            'pcs' => 'stok_super_sub',
            default => throw ValidationException::withMessages([
                'kelebihan_barang' => 'Satuan barang tidak valid.',
            ]),
        };
    }

    private function appendCancellationNote(?string $existing, ?string $reason): ?string
    {
        $existing = trim((string) $existing);
        $reason = trim((string) $reason);

        if ($reason === '') {
            return $existing !== '' ? $existing : null;
        }

        return ($existing !== '' ? $existing."\n" : '').'Pembatalan: '.$reason;
    }
}
