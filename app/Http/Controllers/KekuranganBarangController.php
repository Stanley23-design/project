<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\KekuranganBarang;
use App\Models\KekuranganBarangItem;
use App\Models\KekuranganBarangProcess;
use App\Models\KekuranganBarangResolution;
use App\Models\Outlet;
use App\Models\PenjualanSales;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KekuranganBarangController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->validateListFilters($request, true);

        $kekurangan = KekuranganBarang::with([
            'barangKeluar.sales',
            'barangKeluar.wilayah',
            'items',
        ])
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('kode_kekurangan', 'like', "%{$search}%")
                        ->orWhere('kd_nota_k', 'like', "%{$search}%")
                        ->orWhereHas('barangKeluar.sales', function ($sales) use ($search) {
                            $sales->where('nama_karyawan', 'like', "%{$search}%");
                        });
                });
            })
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'tanggal_rekonsiliasi', $date, null))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'tanggal_rekonsiliasi', null, $date))
            ->orderByDesc('tanggal_rekonsiliasi')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->appends($request->query());

        return view('kekurangan-barang.index', compact('kekurangan', 'filters'));
    }

    public function create(Request $request)
    {
        $validated = $request->validate([
            'barang_keluar_id' => 'nullable|integer|exists:tbl_barangkeluar,id',
        ]);

        $routes = TblBarangkeluar::with(['sales', 'wilayah'])
            ->where('CLOSING', TblBarangkeluar::STATUS_BELUM_CLOSING)
            ->orderByDesc('TGL_TRANSAKSI')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $selectedRoute = null;
        if ($validated['barang_keluar_id'] ?? null) {
            $selectedRoute = TblBarangkeluar::with([
                'sales',
                'supir',
                'helper',
                'wilayah',
                'items.barang',
            ])
                ->where('CLOSING', TblBarangkeluar::STATUS_BELUM_CLOSING)
                ->findOrFail($validated['barang_keluar_id']);
        }

        $kodeKekurangan = $this->nextReferenceCode('KB-PMD/');

        return view('kekurangan-barang.create', compact('routes', 'selectedRoute', 'kodeKekurangan'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'barang_keluar_id' => 'required|integer|exists:tbl_barangkeluar,id',
            'tanggal_rekonsiliasi' => 'required|date',
            'catatan' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|distinct|exists:tbl_keranjangbarangkeluar,id',
            'items.*.qty' => 'required|integer|min:0',
        ]);

        $header = DB::transaction(function () use ($validated) {
            $route = TblBarangkeluar::with(['sales', 'supir', 'helper', 'wilayah'])
                ->lockForUpdate()
                ->findOrFail($validated['barang_keluar_id']);

            if ((int) $route->CLOSING !== TblBarangkeluar::STATUS_BELUM_CLOSING) {
                throw ValidationException::withMessages([
                    'barang_keluar_id' => 'Kekurangan manual hanya dapat dibuat dari Barang Keluar yang belum closing.',
                ]);
            }
            $submitted = collect($validated['items'])->keyBy('item_id');
            $lines = $route->items()->with('barang')->lockForUpdate()->get()->keyBy('id');
            $reportedByLine = KekuranganBarangItem::query()
                ->whereIn('barang_keluar_item_id', $lines->keys())
                ->whereHas('kekuranganBarang', fn ($query) => $query
                    ->where('barang_keluar_id', $route->id)
                    ->where('status', '!=', KekuranganBarang::STATUS_CANCELLED))
                ->selectRaw('barang_keluar_item_id, SUM(shortage_qty) AS reported_qty')
                ->groupBy('barang_keluar_item_id')
                ->pluck('reported_qty', 'barang_keluar_item_id');
            $selected = $submitted->filter(fn ($row) => (int) $row['qty'] > 0);
            if ($selected->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Masukkan minimal satu jumlah barang yang kurang.',
                ]);
            }

            foreach ($selected as $lineId => $row) {
                $line = $lines->get((int) $lineId);
                if (!$line) {
                    throw ValidationException::withMessages([
                        'items' => 'Barang yang dipilih tidak berasal dari transaksi Barang Keluar ini.',
                    ]);
                }

                $qty = (int) $row['qty'];
                $remainingAvailable = max(0, (int) $line->SISA_QTY - (int) $reportedByLine->get($line->id, 0));
                if ($qty > $remainingAvailable) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah kekurangan {$line->NAMA_SATUAN} tidak boleh melebihi sisa barang keluar yang belum dicatat kurang {$remainingAvailable}.",
                    ]);
                }
            }

            $code = $this->nextReferenceCode('KB-PMD/', true);
            $header = KekuranganBarang::create([
                'kode_kekurangan' => $code,
                'barang_keluar_id' => $route->id,
                'kd_nota_k' => $route->KD_NOTA_K,
                'user_id' => auth()->id(),
                'tanggal_rekonsiliasi' => $validated['tanggal_rekonsiliasi'],
                'status' => KekuranganBarang::STATUS_OPEN,
                'catatan' => $validated['catatan'] ?? null,
                'info_kekurangan' => [
                    'source' => 'manual',
                    'warehouse_adjusted' => false,
                    'wilayah' => $route->wilayah?->nama_wilayah,
                    'sales' => $route->sales?->nama_karyawan,
                    'supir' => $route->supir?->nama_karyawan,
                    'helper' => $route->helper?->nama_karyawan,
                    'no_plat' => $route->NO_PLAT,
                ],
            ]);

            foreach ($selected as $lineId => $row) {
                /** @var TblBarangkeluarItem $line */
                $line = $lines->get((int) $lineId);
                $qty = (int) $row['qty'];
                $reportedBefore = (int) $reportedByLine->get($line->id, 0);
                $info = $line->INFO_BARANG ?? [];
                $savedSellingPrice = data_get($info, 'harga_jual');
                $header->items()->create([
                    'barang_keluar_item_id' => $line->id,
                    'barang_id' => $line->ID_BARANG,
                    'expected_qty' => (int) $line->SISA_QTY,
                    'physical_qty' => max(0, (int) $line->SISA_QTY - $reportedBefore - $qty),
                    'shortage_qty' => $qty,
                    'resolved_qty' => 0,
                    'jenis' => strtolower((string) $line->JENIS),
                    'nama_satuan' => $line->NAMA_SATUAN,
                    'info_barang' => [
                        'nama_barang' => $line->barang?->nama_barang ?? ($info['nama_barang'] ?? '-'),
                        'harga_jual' => is_numeric($savedSellingPrice)
                            ? max(0, (int) $savedSellingPrice)
                            : ($line->barang?->sellingPriceForUnit((string) $line->JENIS) ?? 0),
                    ] + (data_get($info, 'custom_unit_snapshot') === 'custom-v1' ? ['custom_unit_snapshot' => 'custom-v1'] : []),
                ]);
            }

            $route->update(['SISA_STOK' => $this->routeSnapshots($route->items()->with('barang')->get())]);

            return $header;
        }, 3);

        return redirect()->route('kekurangan_barang.show', $header)
            ->with('success', 'Input kekurangan barang berhasil disimpan dan stok gudang telah disesuaikan.');
    }

    public function show(KekuranganBarang $kekuranganBarang)
    {
        $this->loadShortage($kekuranganBarang);

        return view('kekurangan-barang.show', compact('kekuranganBarang'));
    }

    public function processForm(KekuranganBarang $kekuranganBarang, string $type)
    {
        $this->assertResolutionType($type);
        $this->loadShortage($kekuranganBarang);

        if (in_array($kekuranganBarang->status, [KekuranganBarang::STATUS_RESOLVED, KekuranganBarang::STATUS_CANCELLED], true)) {
            return redirect()->route('kekurangan_barang.show', $kekuranganBarang)
                ->withErrors(['kekurangan_barang' => 'Transaksi kekurangan ini sudah selesai atau dibatalkan.']);
        }

        $openItems = $kekuranganBarang->items->filter(fn ($item) => $item->remainingQuantity() > 0);
        $outlets = $type === KekuranganBarangResolution::TYPE_OUTLET_CHARGE
            ? Outlet::active()->with(['statusOutlet', 'wilayah'])->orderBy('nama_outlet')->get()
            : collect();
        $referencePreview = $this->nextProcessReferenceCode($type);

        return view('kekurangan-barang.process', compact(
            'kekuranganBarang',
            'type',
            'openItems',
            'outlets',
            'referencePreview'
        ));
    }

    public function storeResolution(Request $request, KekuranganBarang $kekuranganBarang)
    {
        if (!$request->has('items') && $request->filled('item_id')) {
            $request->merge([
                'items' => [[
                    'item_id' => $request->input('item_id'),
                    'qty' => $request->input('qty'),
                    'harga_jual' => $request->input('harga_jual'),
                ]],
            ]);
        }

        $validated = $request->validate([
            'resolution_type' => ['required', Rule::in($this->resolutionTypes())],
            'transaction_at' => 'nullable|date',
            'outlet_id' => [
                'nullable',
                'integer',
                Rule::exists('outlets', 'id')->where('is_active', true),
                Rule::requiredIf(fn () => $request->input('resolution_type') === KekuranganBarangResolution::TYPE_OUTLET_CHARGE),
            ],
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|distinct|exists:kekurangan_barang_items,id',
            'items.*.qty' => 'required|integer|min:0',
            'items.*.harga_jual' => [
                'nullable',
                'integer',
                'min:0',
                Rule::requiredIf(fn () => $request->input('resolution_type') === KekuranganBarangResolution::TYPE_OUTLET_CHARGE),
            ],
            'catatan' => 'nullable|string|max:1000',
        ]);

        $process = DB::transaction(function () use ($validated, $kekuranganBarang) {
            $header = KekuranganBarang::with('barangKeluar')
                ->lockForUpdate()
                ->findOrFail($kekuranganBarang->id);

            if (in_array($header->status, [KekuranganBarang::STATUS_RESOLVED, KekuranganBarang::STATUS_CANCELLED], true)) {
                throw ValidationException::withMessages([
                    'kekurangan_barang' => 'Transaksi kekurangan ini sudah selesai atau dibatalkan.',
                ]);
            }

            $rows = collect($validated['items'])->filter(fn ($row) => (int) $row['qty'] > 0)->values();
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Masukkan minimal satu jumlah barang yang akan diproses.',
                ]);
            }

            $items = KekuranganBarangItem::with(['barang', 'barangKeluarItem'])
                ->where('kekurangan_barang_id', $header->id)
                ->whereIn('id', $rows->pluck('item_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($items->count() !== $rows->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Salah satu barang tidak berasal dari transaksi kekurangan yang dipilih.',
                ]);
            }

            $type = $validated['resolution_type'];
            if ($type === KekuranganBarangResolution::TYPE_OUTLET_CHARGE) {
                $outlet = Outlet::lockForUpdate()->findOrFail($validated['outlet_id']);
                \App\Services\MasterDataUsage::requireActive($outlet, 'outlet_id');
            }
            $salesId = in_array($type, [
                KekuranganBarangResolution::TYPE_SALES_CHARGE,
                KekuranganBarangResolution::TYPE_OUTLET_CHARGE,
            ], true) ? $header->barangKeluar?->ID_SALES : null;

            if (in_array($type, [
                KekuranganBarangResolution::TYPE_SALES_CHARGE,
                KekuranganBarangResolution::TYPE_OUTLET_CHARGE,
            ], true) && !$salesId) {
                throw ValidationException::withMessages([
                    'resolution_type' => 'Barang Keluar ini tidak memiliki sales yang dapat dihubungkan.',
                ]);
            }

            $reference = $this->nextProcessReferenceCode($type, true);
            $process = KekuranganBarangProcess::create([
                'kekurangan_barang_id' => $header->id,
                'reference_code' => $reference,
                'resolution_type' => $type,
                'outlet_id' => $type === KekuranganBarangResolution::TYPE_OUTLET_CHARGE
                    ? $validated['outlet_id']
                    : null,
                'sales_id' => $salesId,
                'user_id' => auth()->id(),
                'transaction_at' => $validated['transaction_at'] ?? now(),
                'total_amount' => 0,
                'status' => KekuranganBarangProcess::STATUS_ACTIVE,
                'catatan' => $validated['catatan'] ?? null,
                'info_process' => [
                    'kode_kekurangan' => $header->kode_kekurangan,
                    'kd_nota_k' => $header->kd_nota_k,
                    'sales' => $header->barangKeluar?->sales?->nama_karyawan,
                ],
            ]);

            $total = 0;
            foreach ($rows as $row) {
                /** @var KekuranganBarangItem $item */
                $item = $items->get((int) $row['item_id']);
                $qty = (int) $row['qty'];
                $remaining = $item->remainingQuantity();
                if ($qty > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah {$item->nama_satuan} tidak boleh melebihi sisa kekurangan {$remaining}.",
                    ]);
                }

                $price = match ($type) {
                    KekuranganBarangResolution::TYPE_RETURN_STOCK => 0,
                    KekuranganBarangResolution::TYPE_SALES_CHARGE => $item->sellingPriceForCharge(),
                    default => (int) ($row['harga_jual'] ?? 0),
                };
                $lineTotal = $price * $qty;
                if ($type === KekuranganBarangResolution::TYPE_RETURN_STOCK) {
                    $this->returnToWarehouse($item, $qty);
                }

                $process->resolutions()->create([
                    'item_id' => $item->id,
                    'reference_code' => $reference,
                    'resolution_type' => $type,
                    'qty' => $qty,
                    'harga_jual' => $price,
                    'total_harga' => $lineTotal,
                    'outlet_id' => $process->outlet_id,
                    'sales_id' => $salesId,
                    'user_id' => auth()->id(),
                    'catatan' => $validated['catatan'] ?? null,
                    'info_resolution' => [
                        'kode_kekurangan' => $header->kode_kekurangan,
                        'kd_nota_k' => $header->kd_nota_k,
                        'nama_barang' => $item->barang?->nama_barang
                            ?? ($item->info_barang['nama_barang'] ?? '-'),
                        'nama_satuan' => $item->nama_satuan,
                    ],
                ]);

                $item->update(['resolved_qty' => (int) $item->resolved_qty + $qty]);
                $total += $lineTotal;
            }

            $process->update(['total_amount' => $total]);
            $this->refreshHeaderStatus($header);

            return $process;
        }, 3);

        return redirect()->route('kekurangan_barang.processes.show', $process)
            ->with('success', 'Proses kekurangan barang berhasil disimpan.');
    }

    public function stockReturns(Request $request)
    {
        return $this->processIndex($request, KekuranganBarangResolution::TYPE_RETURN_STOCK);
    }

    public function salesPenalties(Request $request)
    {
        return $this->processIndex($request, KekuranganBarangResolution::TYPE_SALES_CHARGE);
    }

    public function outletSales(Request $request)
    {
        return $this->processIndex($request, KekuranganBarangResolution::TYPE_OUTLET_CHARGE);
    }

    public function printStockReturnsSelected(Request $request)
    {
        return $this->printSelectedProcesses($request, KekuranganBarangResolution::TYPE_RETURN_STOCK);
    }

    public function printSalesPenaltiesSelected(Request $request)
    {
        return $this->printSelectedProcesses($request, KekuranganBarangResolution::TYPE_SALES_CHARGE);
    }

    public function printOutletSalesSelected(Request $request)
    {
        return $this->printSelectedProcesses($request, KekuranganBarangResolution::TYPE_OUTLET_CHARGE);
    }

    private function printSelectedProcesses(Request $request, string $type)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:kekurangan_barang_processes,id',
        ]);

        $records = KekuranganBarangProcess::with([
            'sales',
            'outlet',
            'resolutions',
        ])
            ->where('resolution_type', $type)
            ->whereIn('id', $validated['ids'])
            ->orderBy('transaction_at')
            ->orderBy('id')
            ->get();

        if ($records->count() !== count($validated['ids'])) {
            throw ValidationException::withMessages([
                'ids' => 'Satu atau beberapa proses tidak sesuai dengan daftar yang sedang dicetak.',
            ]);
        }

        return view('kekurangan-barang.cetak-proses', [
            'records' => $records,
            'type' => $type,
            'page' => $this->processPageMeta($type),
            'dateFrom' => $records->min('transaction_at'),
            'dateTo' => $records->max('transaction_at'),
        ]);
    }

    public function processShow(KekuranganBarangProcess $process)
    {
        $process->load([
            'kekuranganBarang.barangKeluar.wilayah',
            'kekuranganBarang.barangKeluar.supir',
            'kekuranganBarang.barangKeluar.sales',
            'kekuranganBarang.barangKeluar.helper',
            'outlet.statusOutlet',
            'outlet.wilayah',
            'sales',
            'user',
            'cancelledBy',
            'resolutions.item.barang',
        ]);

        return view('kekurangan-barang.process-show', compact('process'));
    }

    public function processPrint(KekuranganBarangProcess $process)
    {
        $isSalesCharge = $process->resolution_type === KekuranganBarangResolution::TYPE_SALES_CHARGE;
        $isOutletCharge = $process->resolution_type === KekuranganBarangResolution::TYPE_OUTLET_CHARGE;
        abort_unless($isSalesCharge || $isOutletCharge, 404);

        $process->load([
            'kekuranganBarang.barangKeluar.wilayah',
            'kekuranganBarang.barangKeluar.sales',
            'outlet.statusOutlet',
            'outlet.wilayah',
            'sales',
            'user',
            'resolutions.item.barang',
        ]);

        $view = $isOutletCharge
            ? 'kekurangan-barang.cetak-penjualan-outlet'
            : 'kekurangan-barang.cetak-proses-detail';

        return view($view, compact('process'));
    }

    public function cancelProcess(KekuranganBarangProcess $process)
    {
        DB::transaction(function () use ($process) {
            $locked = KekuranganBarangProcess::with(['resolutions.item'])
                ->lockForUpdate()
                ->findOrFail($process->id);
            if ($locked->status === KekuranganBarangProcess::STATUS_CANCELLED) {
                return;
            }

            foreach ($locked->resolutions as $resolution) {
                $item = KekuranganBarangItem::query()->lockForUpdate()->findOrFail($resolution->item_id);
                if ($locked->resolution_type === KekuranganBarangResolution::TYPE_RETURN_STOCK) {
                    $this->subtractWarehouseStock((int) $item->barang_id, (string) $item->jenis, (int) $resolution->qty);
                }
                $item->update([
                    'resolved_qty' => max(0, (int) $item->resolved_qty - (int) $resolution->qty),
                ]);
            }

            $locked->update([
                'status' => KekuranganBarangProcess::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
            ]);
            $this->refreshHeaderStatus($locked->kekuranganBarang()->lockForUpdate()->firstOrFail());
        }, 3);

        return redirect()->route('kekurangan_barang.processes.show', $process)
            ->with('success', 'Proses kekurangan dibatalkan dan saldo terkait telah dikembalikan.');
    }

    public function cancel(KekuranganBarang $kekuranganBarang)
    {
        DB::transaction(function () use ($kekuranganBarang) {
            $header = KekuranganBarang::with(['items', 'barangKeluar'])
                ->lockForUpdate()
                ->findOrFail($kekuranganBarang->id);
            if ($header->status === KekuranganBarang::STATUS_CANCELLED) {
                return;
            }
            if ($header->processes()->where('status', KekuranganBarangProcess::STATUS_ACTIVE)->exists()) {
                throw ValidationException::withMessages([
                    'kekurangan_barang' => 'Batalkan semua proses barang kembali, penalti sales, atau penjualan outlet terlebih dahulu.',
                ]);
            }

            if (($header->info_kekurangan['source'] ?? null) === 'manual'
                && ($header->info_kekurangan['warehouse_adjusted'] ?? false)) {
                foreach ($header->items as $item) {
                    $this->returnToWarehouse($item, (int) $item->shortage_qty);
                    $line = $item->barangKeluarItem()->lockForUpdate()->first();
                    if ($line) {
                        $line->update([
                            'PHYSICAL_QTY' => (int) ($line->PHYSICAL_QTY ?? 0) + (int) $item->shortage_qty,
                        ]);
                    }
                }

                if ($header->barangKeluar) {
                    $header->barangKeluar->update([
                        'SISA_STOK' => $this->routeSnapshots(
                            $header->barangKeluar->items()->with('barang')->get()
                        ),
                    ]);
                }
            }

            $header->update([
                'status' => KekuranganBarang::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
            ]);
        }, 3);

        return redirect()->route('kekurangan_barang.show', $kekuranganBarang)
            ->with('success', 'Transaksi kekurangan barang dibatalkan.');
    }

    private function processIndex(Request $request, string $type)
    {
        $filters = $this->validateListFilters($request, false);
        $processes = KekuranganBarangProcess::with([
            'kekuranganBarang.barangKeluar',
            'sales',
            'outlet',
            'resolutions.item.barang',
        ])
            ->where('resolution_type', $type)
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('reference_code', 'like', "%{$search}%")
                        ->orWhereHas('kekuranganBarang', function ($shortage) use ($search) {
                            $shortage->where('kode_kekurangan', 'like', "%{$search}%")
                                ->orWhere('kd_nota_k', 'like', "%{$search}%");
                        })
                        ->orWhereHas('sales', fn ($sales) => $sales->where('nama_karyawan', 'like', "%{$search}%"))
                        ->orWhereHas('outlet', fn ($outlet) => $outlet->where('nama_outlet', 'like', "%{$search}%"));
                });
            })
            ->when($filters['process_status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'transaction_at', $date, null))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'transaction_at', null, $date))
            ->orderByDesc('transaction_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->appends($request->query());

        $page = $this->processPageMeta($type);

        return view('kekurangan-barang.process-index', compact('processes', 'filters', 'type', 'page'));
    }

    private function validateListFilters(Request $request, bool $includeHeaderStatus): array
    {
        $rules = [
            'search' => 'nullable|string|max:100',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ];
        $rules[$includeHeaderStatus ? 'status' : 'process_status'] = $includeHeaderStatus
            ? 'nullable|in:open,partial,resolved,cancelled'
            : 'nullable|in:active,cancelled';

        return $request->validate($rules);
    }

    private function loadShortage(KekuranganBarang $header): void
    {
        $header->load([
            'barangKeluar.wilayah',
            'barangKeluar.supir',
            'barangKeluar.sales',
            'barangKeluar.helper',
            'user',
            'cancelledBy',
            'items.barang',
            'items.barangKeluarItem',
            'processes' => fn ($query) => $query->orderByDesc('transaction_at')->orderByDesc('id'),
            'processes.outlet',
            'processes.sales',
            'processes.resolutions.item.barang',
        ]);
    }

    private function refreshHeaderStatus(KekuranganBarang $header): void
    {
        $items = $header->items()->lockForUpdate()->get();
        $resolved = (int) $items->sum('resolved_qty');
        $hasRemaining = $items->contains(fn (KekuranganBarangItem $item) => $item->remainingQuantity() > 0);

        $header->update([
            'status' => $hasRemaining
                ? ($resolved > 0 ? KekuranganBarang::STATUS_PARTIAL : KekuranganBarang::STATUS_OPEN)
                : KekuranganBarang::STATUS_RESOLVED,
            'resolved_at' => $hasRemaining ? null : now(),
        ]);
    }

    private function nextProcessReferenceCode(string $type, bool $lock = false): string
    {
        $prefix = match ($type) {
            KekuranganBarangResolution::TYPE_RETURN_STOCK => 'KMB-PMD/',
            KekuranganBarangResolution::TYPE_SALES_CHARGE => 'PJS-PMD/',
            KekuranganBarangResolution::TYPE_OUTLET_CHARGE => 'PJO-PMD/',
            default => throw ValidationException::withMessages(['resolution_type' => 'Jenis proses tidak valid.']),
        };
        $code = $this->nextReferenceCode($prefix, $lock, KekuranganBarangProcess::query(), 'reference_code');

        if ($type !== KekuranganBarangResolution::TYPE_SALES_CHARGE) {
            return $code;
        }

        $periodPrefix = $prefix.now()->format('my').'-';
        $saleCode = PenjualanSales::where('kd_nota_p', 'like', $periodPrefix.'%')
            ->orderByDesc('id')
            ->value('kd_nota_p');
        $processNumber = (int) Str::afterLast($code, '-');
        $saleNumber = $saleCode ? (int) Str::afterLast($saleCode, '-') : 0;

        return $periodPrefix.str_pad((string) (max($processNumber - 1, $saleNumber) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function nextReferenceCode(
        string $basePrefix,
        bool $lock = false,
        $query = null,
        string $column = 'kode_kekurangan'
    ): string {
        $prefix = $basePrefix.now()->format('my').'-';
        $query ??= KekuranganBarang::query();
        $builder = $query->where($column, 'like', $prefix.'%')->orderByDesc('id');
        if ($lock) {
            $builder->lockForUpdate();
        }
        $lastCode = $builder->value($column);
        $lastNumber = $lastCode ? (int) Str::afterLast($lastCode, '-') : 0;

        return $prefix.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    private function returnToWarehouse(KekuranganBarangItem $item, int $qty): void
    {
        $this->addWarehouseStock((int) $item->barang_id, (string) $item->jenis, $qty);
    }

    private function addWarehouseStock(int $barangId, string $unit, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }
        $barang = Barang::query()->whereKey($barangId)->lockForUpdate()->first();
        if (!$barang) {
            throw ValidationException::withMessages(['items' => 'Master barang tidak tersedia.']);
        }
        $column = $this->stockColumn($unit);
        $barang->{$column} = (int) ($barang->{$column} ?? 0) + $qty;
        $barang->normalizeCustomTwoUnitStock();
        $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
        $barang->save();
    }

    private function subtractWarehouseStock(int $barangId, string $unit, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }
        $barang = Barang::query()->whereKey($barangId)->lockForUpdate()->first();
        if (!$barang) {
            throw ValidationException::withMessages(['items' => 'Master barang tidak tersedia.']);
        }
        $column = $this->stockColumn($unit);
        $barang->restoreCustomUnitForReversal($unit, $qty);
        if ((int) ($barang->{$column} ?? 0) < $qty) {
            throw ValidationException::withMessages([
                'items' => "Stok gudang {$barang->nama_barang} tidak cukup untuk penyesuaian/pembatalan.",
            ]);
        }
        $barang->{$column} = (int) $barang->{$column} - $qty;
        $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
        $barang->save();
    }

    private function stockColumn(string $unit): string
    {
        return match (strtolower($unit)) {
            'dus' => 'qtystok',
            'pack' => 'stok_sub',
            'pcs' => 'stok_super_sub',
            default => throw ValidationException::withMessages(['items' => 'Satuan barang tidak valid.']),
        };
    }

    private function routeSnapshots(Collection $lines): array
    {
        return $lines->map(function (TblBarangkeluarItem $line) {
            $info = $line->INFO_BARANG ?? [];
            $physical = $line->PHYSICAL_QTY === null ? null : (int) $line->PHYSICAL_QTY;

            return [
                'item_id' => $line->id,
                'barang_id' => $line->ID_BARANG,
                'nama_barang' => $line->barang?->nama_barang ?? ($info['nama_barang'] ?? '-'),
                'qty' => $physical ?? (int) $line->SISA_QTY,
                'expected_qty' => (int) $line->SISA_QTY,
                'shortage_qty' => $physical === null ? 0 : max(0, (int) $line->SISA_QTY - $physical),
                'jenis' => strtolower((string) $line->JENIS),
            ];
        })->values()->all();
    }

    private function assertResolutionType(string $type): void
    {
        if (!in_array($type, $this->resolutionTypes(), true)) {
            abort(404);
        }
    }

    private function resolutionTypes(): array
    {
        return [
            KekuranganBarangResolution::TYPE_RETURN_STOCK,
            KekuranganBarangResolution::TYPE_SALES_CHARGE,
            KekuranganBarangResolution::TYPE_OUTLET_CHARGE,
        ];
    }

    private function processPageMeta(string $type): array
    {
        return match ($type) {
            KekuranganBarangResolution::TYPE_RETURN_STOCK => [
                'title' => 'Barang Kembali',
                'subtitle' => 'Riwayat barang kekurangan yang ditemukan dan dikembalikan ke gudang',
                'color' => 'success',
            ],
            KekuranganBarangResolution::TYPE_SALES_CHARGE => [
                'title' => 'Penalti Sales',
                'subtitle' => 'Riwayat kekurangan barang yang dibebankan kepada sales rute',
                'color' => 'danger',
            ],
            KekuranganBarangResolution::TYPE_OUTLET_CHARGE => [
                'title' => 'Penjualan Outlet',
                'subtitle' => 'Riwayat kekurangan barang yang dijual dan dibebankan kepada outlet',
                'color' => 'primary',
            ],
        };
    }
}
