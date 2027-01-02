<?php

namespace App\Http\Controllers;

use App\FinancialBalanceService;
use App\GiroHoldService;
use App\SalesIncentiveService;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\KekuranganBarangProcess;
use App\Models\KekuranganBarangResolution;
use App\Models\Outlet;
use App\Models\PenjualanSales;
use App\Models\ReturBarangProcess;
use App\Models\ReturBarangProcessItem;
use App\Models\SalesIncentiveSetting;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Support\DiscountCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PenjualanSalesController extends Controller
{
    private function availableRoutes(): \Illuminate\Database\Eloquent\Builder
    {
        return TblBarangkeluar::with(['wilayah', 'supir', 'sales', 'helper'])
            ->where('CLOSING', TblBarangkeluar::STATUS_BELUM_CLOSING)
            ->where(function ($query) {
                $query->whereHas('items', fn ($items) => $items->where('SISA_QTY', '>', 0))
                    ->orWhereHas('returBarangs.processes', function ($processes) {
                        $processes->where('process_type', ReturBarangProcess::TYPE_RESALE)
                            ->where('metode_finansial', 'menunggu_penjualan_sales')
                            ->whereHas('items', fn ($items) => $items->whereRaw('qty_terjual + qty_dikembalikan < qty'));
                    });
            });
    }

    public function inputOptions(Request $request, string $resource)
    {
        $page = $request->input('context') === 'edit' ? 'penjualan_sales_rekap' : 'penjualan_sales_input';
        abort_unless($request->user()->canAccessPage($page), 403);
        abort_unless(in_array($resource, ['routes', 'outlets'], true), 404);
        if ($resource === 'routes') {
            return \App\Queries\SelectOptions::respond($request, $this->availableRoutes(), 'KD_NOTA_K',
                ['id', 'KD_NOTA_K', 'ID_WILAYAH', 'ID_SALES', 'ID_SUPIR', 'ID_HELPER'], fn ($route) => [
                    'id' => (string) $route->id,
                    'text' => $route->KD_NOTA_K.' | '.($route->sales?->nama_karyawan ?? '-').' | '.($route->wilayah?->nama_wilayah ?? '-'),
                    'url' => route('penjualan_sales.route_details', $route),
                    'detail_url' => route('tbl_barangkeluar.detail', $route),
                ]);
        }
        $route = TblBarangkeluar::find((int) $request->input('route_id'));
        $outlets = Outlet::with(['statusOutlet', 'wilayah']);
        if ($page === 'penjualan_sales_input') {
            $outlets->active();
        }
        if (!$route) {
            $outlets->whereRaw('1 = 0');
        } elseif ($route->ID_WILAYAH) {
            $outlets->where('id_wilayah', $route->ID_WILAYAH);
        }
        return \App\Queries\SelectOptions::respond($request, $outlets, 'nama_outlet',
            ['id', 'nama_outlet', 'id_status_outlet', 'id_wilayah'], fn ($outlet) => [
                'id' => (string) $outlet->id, 'text' => $outlet->nama_outlet,
                'status' => $outlet->statusOutlet?->nama_status_outlet ?? '-',
                'wilayah' => $outlet->wilayah?->nama_wilayah ?? '-', 'wilayah_id' => $outlet->id_wilayah,
            ]);
    }

    public function create(Request $request)
    {
        $kdNotaP = $this->generateKodeNota();
        $processId = old('retur_barang_process_id', $request->query('retur_barang_process_id'));
        $routeId = old('barang_keluar_id', $request->query('barang_keluar_id', session('continue_sales_route_id')));
        $returnOnlyMode = filled($processId) || filled($request->query('barang_keluar_id'));
        $resaleProcess = null;
        if ($returnOnlyMode) {
            $resaleProcess = ReturBarangProcess::with('returBarang.barangKeluar', 'returBarang.outlet', 'items')
                ->whereKey($processId)->first();
            $route = TblBarangkeluar::query()->where('CLOSING', TblBarangkeluar::STATUS_BELUM_CLOSING)->find($routeId);
            if (!$resaleProcess || !$route
                || $resaleProcess->process_type !== ReturBarangProcess::TYPE_RESALE
                || $resaleProcess->status !== ReturBarangProcess::STATUS_ACTIVE
                || $resaleProcess->metode_finansial !== 'menunggu_penjualan_sales'
                || (int) $resaleProcess->returBarang?->barang_keluar_id !== (int) $route->id
                || !$resaleProcess->items->contains(fn ($item) => (int) $item->qty > (int) $item->qty_terjual + (int) $item->qty_dikembalikan)) {
                abort(404);
            }
        }
        $routes = $this->availableRoutes()->whereKey($routeId ?: 0)->get();
        $outletsQuery = Outlet::active()->with(['statusOutlet', 'wilayah']);
        if ($returnOnlyMode) {
            $outletsQuery->where('id_wilayah', $resaleProcess->returBarang->barangKeluar->ID_WILAYAH ?? 0)
                ->whereKey(old('outlet_id', $resaleProcess->returBarang->outlet_id));
        } else {
            $outletsQuery->whereKey(old('outlet_id', 0));
        }
        $outlets = $outletsQuery->get();
        $jenisPembayarans = JenisPembayaran::orderBy('nama_jenis')->get();
        $incentiveSetting = SalesIncentiveSetting::current();

        return view('penjualan-sales.create', compact(
            'kdNotaP',
            'routes',
            'outlets',
            'jenisPembayarans',
            'incentiveSetting',
            'returnOnlyMode',
            'resaleProcess',
            'routeId'
        ));
    }

    public function routeDetails(Request $request, TblBarangkeluar $barangKeluar)
    {
        if ((int) $barangKeluar->CLOSING !== TblBarangkeluar::STATUS_BELUM_CLOSING) {
            throw ValidationException::withMessages([
                'barang_keluar_id' => 'Barang keluar ini sudah tidak aktif.',
            ]);
        }

        $editSale = null;
        if ($request->filled('edit_sale_id')) {
            $editSale = PenjualanSales::with(['items.itemBonuses', 'bonuses', 'returItems'])
                ->findOrFail((int) $request->input('edit_sale_id'));
            if ($editSale->sts_batal || (int) $editSale->barang_keluar_id !== (int) $barangKeluar->id) {
                throw ValidationException::withMessages([
                    'edit_sale_id' => 'Penjualan yang diedit tidak sesuai dengan Barang Keluar ini.',
                ]);
            }
        }
        $resaleProcess = null;
        if ($request->filled('retur_barang_process_id')) {
            $resaleProcess = ReturBarangProcess::with('returBarang')
                ->whereKey((int) $request->input('retur_barang_process_id'))->first();
            if (!$resaleProcess
                || $resaleProcess->process_type !== ReturBarangProcess::TYPE_RESALE
                || $resaleProcess->status !== ReturBarangProcess::STATUS_ACTIVE
                || $resaleProcess->metode_finansial !== 'menunggu_penjualan_sales'
                || (int) $resaleProcess->returBarang?->barang_keluar_id !== (int) $barangKeluar->id) {
                throw ValidationException::withMessages([
                    'retur_barang_process_id' => 'Proses retur tidak sesuai dengan Barang Keluar ini.',
                ]);
            }
        }
        $oldItemBonuses = collect($editSale?->items ?? [])
            ->flatMap(fn ($item) => $item->itemBonuses ?? []);
        $oldNormalByLine = collect($editSale?->items ?? [])
            ->concat($editSale?->bonuses ?? [])
            ->concat($oldItemBonuses)
            ->groupBy('barang_keluar_item_id')
            ->map(fn ($rows) => (int) $rows->sum('qty'));
        $oldReturByItem = collect($editSale?->returItems ?? [])
            ->groupBy('retur_barang_process_item_id')
            ->map(fn ($rows) => (int) $rows->sum('qty'));

        $barangKeluar->load([
            'wilayah',
            'supir',
            'sales',
            'helper',
            'items' => fn ($query) => $query
                ->where(function ($query) use ($oldNormalByLine) {
                    $query->where('SISA_QTY', '>', 0);
                    if ($oldNormalByLine->isNotEmpty()) {
                        $query->orWhereIn('id', $oldNormalByLine->keys());
                    }
                })
                ->orderBy('id'),
            'items.barang',
        ]);

        $returItems = ReturBarangProcessItem::with([
            'barang',
            'process.returBarang',
        ])
            ->whereHas('process', function ($process) use ($barangKeluar) {
                $process
                    ->where('process_type', ReturBarangProcess::TYPE_RESALE)
                    ->where('metode_finansial', 'menunggu_penjualan_sales')
                    ->whereHas('returBarang', fn ($retur) => $retur->where(
                        'barang_keluar_id',
                        $barangKeluar->id
                    ));
            })
            ->when($resaleProcess, fn ($query) => $query->where('retur_barang_process_id', $resaleProcess->id))
            ->where(function ($query) use ($oldReturByItem) {
                $query->whereRaw('qty_terjual + qty_dikembalikan < qty');
                if ($oldReturByItem->isNotEmpty()) {
                    $query->orWhereIn('id', $oldReturByItem->keys());
                }
            })
            ->orderBy('id')
            ->get();
        $normalItems = $barangKeluar->items;
        if (!$editSale) {
            $normalItems = $normalItems->reject(fn ($item) => $item->barang?->is_active === false);
            $returItems = $returItems->reject(fn ($item) => $item->barang?->is_active === false);
        }

        return response()->json([
            'id' => $barangKeluar->id,
            'kd_nota_k' => $barangKeluar->KD_NOTA_K,
            'kd_nota_ps' => $barangKeluar->KD_NOTA_PS,
            'wilayah_id' => $barangKeluar->ID_WILAYAH,
            'wilayah' => $barangKeluar->wilayah?->nama_wilayah ?? '-',
            'sales' => $barangKeluar->sales?->nama_karyawan ?? '-',
            'supir' => $barangKeluar->supir?->nama_karyawan ?? '-',
            'helper' => $barangKeluar->helper?->nama_karyawan ?? '-',
            'no_plat' => $barangKeluar->NO_PLAT ?? '-',
            'items' => $resaleProcess ? collect() : $normalItems->map(function (TblBarangkeluarItem $line) use ($oldNormalByLine) {
                $snapshot = $line->INFO_BARANG ?? [];
                $unit = strtolower($line->JENIS);

                return [
                    'id' => $line->id,
                    'barang_id' => $line->ID_BARANG,
                    'nama_barang' => $line->barang?->nama_barang
                        ?? ($snapshot['nama_barang'] ?? '-'),
                    'stok' => (int) $line->SISA_QTY + (int) ($oldNormalByLine[$line->id] ?? 0),
                    'jenis' => $unit,
                    'satuan' => $line->NAMA_SATUAN ?: strtoupper($line->JENIS),
                    'harga_modal' => (int) ($line->barang?->harga_modal ?? 0),
                    'harga_jual' => $line->barang?->sellingPriceForUnit($unit) ?? 0,
                ];
            })->values(),
            'return_only' => (bool) $resaleProcess,
            'retur_barang_process_id' => $resaleProcess?->id,
            'retur_items' => $returItems->map(function (ReturBarangProcessItem $item) use ($oldReturByItem) {
                $unit = strtolower($item->jenis);

                return [
                    'id' => $item->id,
                    'retur_barang_process_item_id' => $item->id,
                    'kode_retur' => $item->process?->returBarang?->kode_retur,
                    'nama_barang' => $item->barang?->nama_barang ?? $item->nama_barang,
                    'stok' => max(
                        0,
                        (int) $item->qty
                            - (int) $item->qty_terjual
                            - (int) $item->qty_dikembalikan
                            + (int) ($oldReturByItem[$item->id] ?? 0)
                    ),
                    'jenis' => $unit,
                    'satuan' => $item->nama_satuan ?: strtoupper($unit),
                    'harga_jual' => $item->barang?->sellingPriceForUnit($unit) ?? 0,
                ];
            })->values(),
        ]);
    }

    public function store(Request $request)
    {
        $manualCode = $request->input('kode_nota_manual');
        $request->merge(['kode_nota_manual' => is_string($manualCode) ? trim($manualCode) : $manualCode]);

        $validated = $request->validate([
            'kd_nota_p' => 'required|string|max:25|unique:penjualan_sales,kd_nota_p',
            'kode_nota_manual' => 'nullable|string|max:25|unique:penjualan_sales,kd_nota_p',
            'barang_keluar_id' => 'required|integer|exists:tbl_barangkeluar,id',
            'tanggal_penjualan' => 'required|date',
            'outlet_id' => 'required|integer|exists:outlets,id',
            'retur_barang_process_id' => 'nullable|integer|exists:retur_barang_processes,id',
            'jenis_pembayaran_id' => 'required|integer|exists:jenis_pembayarans,id',
            'items' => 'nullable|array',
            'items.*.barang_keluar_item_id' => 'nullable|integer|exists:tbl_keranjangbarangkeluar,id',
            'items.*.qty' => 'nullable|integer|min:0',
            'items.*.harga_jual' => 'nullable|integer|min:0',
            'items.*.disc_rp' => 'nullable|integer|min:0',
            'items.*.disc_1' => 'nullable|numeric|min:0|max:100',
            'items.*.disc_2' => 'nullable|numeric|min:0|max:100',
            'items.*.bonus' => 'nullable|array',
            'items.*.bonus.*.barang_keluar_item_id' => 'nullable|integer|exists:tbl_keranjangbarangkeluar,id',
            'items.*.bonus.*.qty' => 'nullable|integer|min:0',
            'diskon_potongan' => 'nullable|integer|min:0',
            'ppn' => 'nullable|numeric|min:0|max:100',
            'insentif_enabled' => 'nullable|boolean',
            'hari_cair_kredit' => 'nullable|integer|min:0',
            'hari_cair_giro' => 'nullable|date_format:Y-m-d',
            'no_giro' => 'nullable|string|max:100',
            'keterangan' => 'nullable|string|max:1000',
            'bonus' => 'nullable|array',
            'bonus.*.barang_keluar_item_id' => 'nullable|integer|exists:tbl_keranjangbarangkeluar,id',
            'bonus.*.qty' => 'nullable|integer|min:0',
            'retur_items' => 'nullable|array',
            'retur_items.*.retur_barang_process_item_id' => 'required|integer|exists:retur_barang_process_items,id',
            'retur_items.*.qty' => 'nullable|integer|min:0',
            'retur_items.*.harga_jual' => 'nullable|integer|min:0',
            'retur_items.*.disc_rp' => 'nullable|integer|min:0',
            'retur_items.*.disc_1' => 'nullable|numeric|min:0|max:100',
            'retur_items.*.disc_2' => 'nullable|numeric|min:0|max:100',
        ]);

        if (!in_array($validated['kode_nota_manual'] ?? null, [null, ''], true)) {
            $validated['kd_nota_p'] = $validated['kode_nota_manual'];
        }
        unset($validated['kode_nota_manual']);

        $paymentName = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id'])->nama_jenis;
        if (app(FinancialBalanceService::class)->isGiroPaymentName($paymentName)) {
            $request->validate(['hari_cair_giro' => 'required|date_format:Y-m-d', 'no_giro' => 'required|string|max:100']);
        } elseif (app(FinancialBalanceService::class)->isCreditPaymentName($paymentName)) {
            $request->validate(['hari_cair_kredit' => 'required|integer|min:0']);
        }
        $validated['no_giro'] = app(FinancialBalanceService::class)
            ->validatedGiroNumber($paymentName, $validated['no_giro'] ?? null);

        foreach ($validated['items'] ?? [] as $itemIndex => $item) {
            $this->assertNoDuplicateLines(
                collect($item['bonus'] ?? [])
                    ->filter(fn ($row) => !empty($row['barang_keluar_item_id']) && (int) ($row['qty'] ?? 0) > 0)
                    ->pluck('barang_keluar_item_id')
                    ->all(),
                "items.{$itemIndex}.bonus"
            );
        }

        $sale = DB::transaction(function () use ($validated) {
            $route = TblBarangkeluar::query()
                ->lockForUpdate()
                ->findOrFail($validated['barang_keluar_id']);

            if ((int) $route->CLOSING !== TblBarangkeluar::STATUS_BELUM_CLOSING) {
                throw ValidationException::withMessages([
                    'barang_keluar_id' => 'Barang keluar sudah di-closing atau dibatalkan.',
                ]);
            }
            $this->assertOutletMatchesRoute((int) $validated['outlet_id'], $route);
            $returnOnlyProcess = null;
            if (!empty($validated['retur_barang_process_id'])) {
                $returnOnlyProcess = ReturBarangProcess::with('returBarang')
                    ->lockForUpdate()->find($validated['retur_barang_process_id']);
                if (!$returnOnlyProcess
                    || $returnOnlyProcess->process_type !== ReturBarangProcess::TYPE_RESALE
                    || $returnOnlyProcess->status !== ReturBarangProcess::STATUS_ACTIVE
                    || $returnOnlyProcess->metode_finansial !== 'menunggu_penjualan_sales'
                    || (int) $returnOnlyProcess->returBarang?->barang_keluar_id !== (int) $route->id) {
                    throw ValidationException::withMessages([
                        'retur_barang_process_id' => 'Proses retur tidak sesuai dengan Barang Keluar ini.',
                    ]);
                }
            }

            $submittedNormalRows = collect($validated['items'] ?? [])->values();
            if ($submittedNormalRows->contains(
                fn ($row) => (int) ($row['qty'] ?? 0) > 0
                    && empty($row['barang_keluar_item_id'])
            )) {
                throw ValidationException::withMessages([
                    'items' => 'Pilih barang rute untuk setiap QTY penjualan yang diisi.',
                ]);
            }
            $normalRows = $submittedNormalRows
                ->filter(fn ($row) => !empty($row['barang_keluar_item_id'])
                    && (int) ($row['qty'] ?? 0) > 0)
                ->values();
            $bonusRows = collect($validated['bonus'] ?? [])
                ->filter(fn ($row) => !empty($row['barang_keluar_item_id']) && (int) ($row['qty'] ?? 0) > 0)
                ->values();
            $itemBonusRows = $normalRows
                ->flatMap(fn ($row) => collect($row['bonus'] ?? [])
                    ->filter(fn ($bonus) => !empty($bonus['barang_keluar_item_id']) && (int) ($bonus['qty'] ?? 0) > 0))
                ->values();
            if ($returnOnlyProcess && ($submittedNormalRows->contains(fn ($row) => !empty($row['barang_keluar_item_id']) || (int) ($row['qty'] ?? 0) > 0)
                || $submittedNormalRows->contains(fn ($row) => collect($row['bonus'] ?? [])->contains(
                    fn ($bonus) => !empty($bonus['barang_keluar_item_id']) || (int) ($bonus['qty'] ?? 0) > 0
                ))
                || $bonusRows->isNotEmpty() || $itemBonusRows->isNotEmpty())) {
                throw ValidationException::withMessages([
                    'items' => 'Mode jual barang retur hanya menerima barang dari proses retur yang dipilih.',
                ]);
            }
            $returRows = collect($validated['retur_items'] ?? [])
                ->filter(fn ($row) => (int) ($row['qty'] ?? 0) > 0)
                ->values();

            if ($normalRows->isEmpty() && $returRows->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Isi minimal satu QTY penjualan dari stok rute atau barang retur.',
                ]);
            }

            $this->assertNoDuplicateLines($normalRows->pluck('barang_keluar_item_id')->all(), 'items');
            $this->assertNoDuplicateLines($bonusRows->pluck('barang_keluar_item_id')->all(), 'bonus');
            $this->assertNoDuplicateLines(
                $returRows->pluck('retur_barang_process_item_id')->all(),
                'retur_items'
            );

            $requestedByLine = [];
            foreach ($normalRows as $row) {
                $lineId = (int) $row['barang_keluar_item_id'];
                $requestedByLine[$lineId] = ($requestedByLine[$lineId] ?? 0) + (int) $row['qty'];
            }
            foreach ($bonusRows as $row) {
                $lineId = (int) $row['barang_keluar_item_id'];
                $requestedByLine[$lineId] = ($requestedByLine[$lineId] ?? 0) + (int) $row['qty'];
            }
            foreach ($itemBonusRows as $row) {
                $lineId = (int) $row['barang_keluar_item_id'];
                $requestedByLine[$lineId] = ($requestedByLine[$lineId] ?? 0) + (int) $row['qty'];
            }

            $routeLines = TblBarangkeluarItem::with('barang')
                ->where('BARANG_KELUAR_ID', $route->id)
                ->whereIn('id', array_keys($requestedByLine))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($routeLines->count() !== count($requestedByLine)) {
                throw ValidationException::withMessages([
                    'items' => 'Ada barang yang tidak berasal dari kode barang keluar yang dipilih.',
                ]);
            }

            foreach ($requestedByLine as $lineId => $qty) {
                $line = $routeLines->get($lineId);
                if ($line->barang) {
                    \App\Services\MasterDataUsage::requireActive($line->barang, 'items');
                }
                if ((int) $line->SISA_QTY < $qty) {
                    $name = $line->barang?->nama_barang
                        ?? ($line->INFO_BARANG['nama_barang'] ?? 'Barang');
                    throw ValidationException::withMessages([
                        'items' => "Stok rute {$name} ({$line->NAMA_SATUAN}) hanya {$line->SISA_QTY}.",
                    ]);
                }
            }

            $returRequestedByItem = $returRows
                ->mapWithKeys(fn ($row) => [
                    (int) $row['retur_barang_process_item_id'] => (int) $row['qty'],
                ]);
            $returProcessItems = ReturBarangProcessItem::with([
                'barang',
                'process.returBarang',
            ])
                ->whereIn('id', $returRequestedByItem->keys())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($returProcessItems->count() !== $returRequestedByItem->count()) {
                throw ValidationException::withMessages([
                    'retur_items' => 'Ada barang retur yang tidak ditemukan.',
                ]);
            }

            foreach ($returRequestedByItem as $itemId => $qty) {
                $item = $returProcessItems->get($itemId);
                if ($item->barang) {
                    \App\Services\MasterDataUsage::requireActive($item->barang, 'retur_items');
                }
                $process = $item?->process;
                $available = (int) $item->qty
                    - (int) $item->qty_terjual
                    - (int) $item->qty_dikembalikan;

                if (!$process
                    || $process->process_type !== ReturBarangProcess::TYPE_RESALE
                    || $process->metode_finansial !== 'menunggu_penjualan_sales'
                    || (int) $process->returBarang?->barang_keluar_id !== (int) $route->id
                    || ($returnOnlyProcess && (int) $process->id !== (int) $returnOnlyProcess->id)) {
                    throw ValidationException::withMessages([
                        'retur_items' => 'Barang retur tidak berasal dari kode Barang Keluar yang dipilih.',
                    ]);
                }
                if ($qty > $available) {
                    throw ValidationException::withMessages([
                        'retur_items' => "Barang retur {$item->nama_barang} hanya tersedia {$available} {$item->nama_satuan}.",
                    ]);
                }
            }

            $preparedItems = [];
            $preparedReturItems = [];
            $subtotal = 0;
            foreach ($normalRows as $row) {
                $line = $routeLines->get((int) $row['barang_keluar_item_id']);
                $calculation = $this->calculateLine(
                    (int) $row['qty'],
                    (int) $row['harga_jual'],
                    (int) ($row['disc_rp'] ?? 0),
                    (float) ($row['disc_1'] ?? 0),
                    (float) ($row['disc_2'] ?? 0)
                );
                $subtotal += $calculation['total_harga'];
                $preparedItems[] = array_merge($calculation, [
                    'line' => $line,
                    'qty' => (int) $row['qty'],
                    'item_bonus_rows' => collect($row['bonus'] ?? [])
                        ->filter(fn ($bonus) => !empty($bonus['barang_keluar_item_id'])
                            && (int) ($bonus['qty'] ?? 0) > 0)
                        ->values()
                        ->all(),
                ]);
            }

            foreach ($returRows as $row) {
                $item = $returProcessItems->get(
                    (int) $row['retur_barang_process_item_id']
                );
                $calculation = $this->calculateLine(
                    (int) $row['qty'],
                    (int) ($row['harga_jual'] ?? 0),
                    (int) ($row['disc_rp'] ?? 0),
                    (float) ($row['disc_1'] ?? 0),
                    (float) ($row['disc_2'] ?? 0)
                );
                $subtotal += $calculation['total_harga'];
                $preparedReturItems[] = array_merge($calculation, [
                    'item' => $item,
                    'qty' => (int) $row['qty'],
                ]);
            }

            $invoiceDiscount = (int) ($validated['diskon_potongan'] ?? 0);
            $afterInvoiceDiscount = max(0, $subtotal - $invoiceDiscount);
            $ppn = (float) ($validated['ppn'] ?? 0);
            $ppnValue = (int) round($afterInvoiceDiscount * $ppn / 100);
            $total = $afterInvoiceDiscount + $ppnValue;
            $payment = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id']);
            $paymentName = Str::lower(trim($payment->nama_jenis));
            $isPaid = Str::contains($paymentName, ['cash', 'tunai', 'kas', 'transfer']);
            $transactionDate = Carbon::parse($validated['tanggal_penjualan'], 'Asia/Makassar');
            $insentifEnabled = (bool) ($validated['insentif_enabled'] ?? false);
            $insentifRate = $insentifEnabled
                ? SalesIncentiveSetting::current()->rateForPayment($payment->nama_jenis)
                : 0;

            $sale = PenjualanSales::create([
                'kd_nota_p' => $validated['kd_nota_p'],
                'barang_keluar_id' => $route->id,
                'kd_nota_k' => $route->KD_NOTA_K,
                'kd_nota_ps' => $route->KD_NOTA_PS,
                'outlet_id' => $validated['outlet_id'],
                'user_id' => auth()->id(),
                'nama_user' => auth()->user()->name,
                'wilayah_id' => $route->ID_WILAYAH,
                'supir_id' => $route->ID_SUPIR,
                'sales_id' => $route->ID_SALES,
                'helper_id' => $route->ID_HELPER,
                'jenis_pembayaran_id' => $payment->id,
                'tanggal_penjualan' => $transactionDate->copy()->utc(),
                'subtotal' => $subtotal,
                'diskon_potongan' => $invoiceDiscount,
                'ppn' => $ppn,
                'nilai_ppn' => $ppnValue,
                'total_bayar' => $total,
                'intensif' => $insentifEnabled ? round($total * $insentifRate / 100, 2) : 0,
                'insentif_enabled' => $insentifEnabled,
                'insentif_rate' => $insentifRate,
                'tgl_cairkredit' => Str::contains($paymentName, 'kredit')
                    ? $transactionDate->copy()->addDays((int) ($validated['hari_cair_kredit'] ?? 0))->toDateString()
                    : null,
                'tgl_cairgiro' => Str::contains($paymentName, 'giro')
                    ? ($validated['hari_cair_giro'] ?? null)
                    : null,
                'tgl_lunas' => $isPaid ? now() : null,
                'sts_lunas' => $isPaid,
                'sts_batal' => false,
                'sts_hold' => false,
                'sts_pajak' => $ppn > 0,
                'sts_kirim' => 0,
                'keterangan' => $validated['keterangan'] ?? null,
                'info_penjualan' => $this->saleSnapshot($route, $validated['outlet_id'], $payment),
            ]);

            foreach ($preparedItems as $prepared) {
                $line = $prepared['line'];
                $snapshot = $line->INFO_BARANG ?? [];
                $saleItem = $sale->items()->create([
                    'barang_keluar_item_id' => $line->id,
                    'barang_id' => $line->ID_BARANG,
                    'qty' => $prepared['qty'],
                    'jenis' => strtolower($line->JENIS),
                    'nama_satuan' => $line->NAMA_SATUAN,
                    'harga_jual' => $prepared['harga_jual'],
                    'disc_rp' => $prepared['disc_rp'],
                    'disc_1' => $prepared['disc_1'],
                    'disc_2' => $prepared['disc_2'],
                    'nilai_disc_rp' => $prepared['nilai_disc_rp'],
                    'nilai_disc_1' => $prepared['nilai_disc_1'],
                    'nilai_disc_2' => $prepared['nilai_disc_2'],
                    'total_harga' => $prepared['total_harga'],
                    'info_barang' => [
                        'nama_barang' => $line->barang?->nama_barang
                            ?? ($snapshot['nama_barang'] ?? '-'),
                    ] + app(\App\Services\SaleCostSnapshot::class)->capture($line->barang, (string) $line->JENIS),
                ]);
                foreach ($prepared['item_bonus_rows'] as $bonusIndex => $bonusRow) {
                    $bonusLine = $routeLines->get((int) $bonusRow['barang_keluar_item_id']);
                    $bonusSnapshot = $bonusLine->INFO_BARANG ?? [];
                    $bonusQty = (int) $bonusRow['qty'];
                    $bonusModal = (int) ($bonusLine->barang?->harga_modal ?? 0);
                    $saleItem->itemBonuses()->create([
                        'barang_keluar_item_id' => $bonusLine->id,
                        'barang_id' => $bonusLine->ID_BARANG,
                        'qty' => $bonusQty,
                        'jenis' => strtolower($bonusLine->JENIS),
                        'nama_satuan' => $bonusLine->NAMA_SATUAN,
                        'harga_snapshot' => $bonusModal,
                        'total_nilai' => $bonusModal * $bonusQty,
                        'info_barang' => [
                            'nama_barang' => $bonusLine->barang?->nama_barang
                                ?? ($bonusSnapshot['nama_barang'] ?? '-'),
                        ] + app(\App\Services\SaleCostSnapshot::class)->captureBonus($bonusLine->barang, (string) $bonusLine->JENIS),
                    ]);
                }
            }

            foreach ($preparedReturItems as $prepared) {
                $item = $prepared['item'];
                $sale->returItems()->create([
                    'retur_barang_process_item_id' => $item->id,
                    'barang_id' => $item->barang_id,
                    'qty' => $prepared['qty'],
                    'jenis' => strtolower($item->jenis),
                    'nama_satuan' => $item->nama_satuan,
                    'harga_jual' => $prepared['harga_jual'],
                    'disc_rp' => $prepared['disc_rp'],
                    'disc_1' => $prepared['disc_1'],
                    'disc_2' => $prepared['disc_2'],
                    'nilai_disc_rp' => $prepared['nilai_disc_rp'],
                    'nilai_disc_1' => $prepared['nilai_disc_1'],
                    'nilai_disc_2' => $prepared['nilai_disc_2'],
                    'total_harga' => $prepared['total_harga'],
                    'info_barang' => [
                        'nama_barang' => $item->barang?->nama_barang ?? $item->nama_barang,
                        'source' => 'retur_barang',
                        'kode_retur' => $item->process?->returBarang?->kode_retur,
                    ] + app(\App\Services\SaleCostSnapshot::class)->capture($item->barang, (string) $item->jenis),
                ]);

                $item->update([
                    'qty_terjual' => (int) $item->qty_terjual + $prepared['qty'],
                ]);
            }

            foreach ($bonusRows as $row) {
                $line = $routeLines->get((int) $row['barang_keluar_item_id']);
                $snapshot = $line->INFO_BARANG ?? [];
                $qty = (int) $row['qty'];
                $hargaSnapshot = (int) ($line->barang?->harga_modal ?? 0);
                $sale->bonuses()->create([
                    'barang_keluar_item_id' => $line->id,
                    'barang_id' => $line->ID_BARANG,
                    'qty' => $qty,
                    'jenis' => strtolower($line->JENIS),
                    'nama_satuan' => $line->NAMA_SATUAN,
                    'harga_snapshot' => $hargaSnapshot,
                    'total_nilai' => $hargaSnapshot * $qty,
                    'info_barang' => [
                        'nama_barang' => $line->barang?->nama_barang
                            ?? ($snapshot['nama_barang'] ?? '-'),
                    ] + app(\App\Services\SaleCostSnapshot::class)->captureBonus($line->barang, (string) $line->JENIS),
                ]);
            }

            foreach ($requestedByLine as $lineId => $qty) {
                $line = $routeLines->get($lineId);
                $line->update([
                    'SISA_QTY' => (int) $line->SISA_QTY - $qty,
                    'PHYSICAL_QTY' => null,
                ]);
            }
            $this->syncRouteSnapshot($route);

            $balance = app(FinancialBalanceService::class)->syncRouteSale($sale);
            if ($balance?->isGiro()) {
                app(GiroHoldService::class)->recordOriginal($balance, $validated['no_giro']);
            }

            return $sale;
        }, 3);

        app(SalesIncentiveService::class)->syncSale($sale);

        $returnProcessId = $validated['retur_barang_process_id'] ?? null;
        if ($returnProcessId && ReturBarangProcess::whereKey($returnProcessId)
            ->where('status', ReturBarangProcess::STATUS_ACTIVE)
            ->where('metode_finansial', 'menunggu_penjualan_sales')
            ->whereHas('items', fn ($items) => $items->whereRaw('qty_terjual + qty_dikembalikan < qty'))
            ->exists()) {
            return redirect()->route('penjualan_sales.create', [
                'barang_keluar_id' => $sale->barang_keluar_id,
                'retur_barang_process_id' => $returnProcessId,
            ])->with('success', 'Penjualan sales berhasil disimpan dan stok rute telah diperbarui.');
        }

        return redirect()->route('penjualan_sales.create')
            ->with('continue_sales_route_id', $sale->barang_keluar_id)
            ->with('success', 'Penjualan sales berhasil disimpan dan stok rute telah diperbarui.');
    }

    public function recapOptions(Request $request, string $resource)
    {
        // This endpoint uses the same page permission as the recap, including direct calls.
        abort_unless($request->user()->canAccessPage('penjualan_sales_rekap'), 403);
        abort_unless(in_array($resource, ['outlets', 'routes'], true), 404);
        $validator = \Illuminate\Support\Facades\Validator::make($request->query(), [
            'q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:50', 'selected_id' => 'nullable|integer|min:1',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        $filters = $validator->validated();
        $query = $resource === 'outlets' ? Outlet::query() : TblBarangkeluar::with('wilayah')
            ->whereIn('KD_NOTA_K', PenjualanSales::query()->select('kd_nota_k')->whereNotNull('kd_nota_k'));
        $column = $resource === 'outlets' ? 'nama_outlet' : 'KD_NOTA_K';
        $query->when($filters['selected_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filters['q'] ?? null, fn ($q, $search) => $q->where($column, 'like', '%'.$search.'%'))
            ->orderBy($column)->orderBy('id');
        $limit = (int) ($filters['limit'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);
        $rows = $query->offset(($page - 1) * $limit)->limit($limit + 1)
            ->get($resource === 'outlets' ? ['id', 'nama_outlet'] : ['id', 'KD_NOTA_K', 'ID_WILAYAH']);
        return response()->json(['results' => $rows->take($limit)->map(fn ($row) => [
            'id' => (string) $row->id,
            'text' => $resource === 'outlets' ? $row->nama_outlet
                : $row->KD_NOTA_K.($row->wilayah ? ' | '.$row->wilayah->nama_wilayah : ''),
        ])->values(), 'pagination' => ['more' => $rows->count() > $limit]]);
    }

    public function rekap(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'barang_keluar' => 'nullable|string|max:100',
            'outlet' => 'nullable|string|max:100',
            'barang_keluar_id' => 'nullable|integer|exists:tbl_barangkeluar,id',
            'outlet_id' => 'nullable|integer|exists:outlets,id',
            'jenis_pembayaran_id' => 'nullable|integer|exists:jenis_pembayarans,id',
            'status' => 'nullable|in:aktif,batal,lunas,belum_lunas,sebagian',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $query = PenjualanSales::select(['id', 'kd_nota_p', 'kd_nota_k', 'tanggal_penjualan',
            'outlet_id', 'jenis_pembayaran_id', 'total_bayar', 'sts_batal', 'sts_lunas'])->with([
            'outlet:id,nama_outlet',
            'jenisPembayaran:id,nama_jenis',
            'financialBalance:id,source_id,status',
            'items:id,penjualan_sales_id,barang_id,qty,info_barang',
            'items.barang:id,nama_barang',
            'items.itemBonuses:id,penjualan_sales_item_id,barang_id,qty,info_barang',
            'items.itemBonuses.barang:id,nama_barang',
            'returItems:id,penjualan_sales_id,barang_id,qty,info_barang',
            'returItems.barang:id,nama_barang',
        ])
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('kd_nota_p', 'like', "%{$search}%")
                        ->orWhere('kd_nota_k', 'like', "%{$search}%")
                        ->orWhereHas('outlet', fn ($outlet) => $outlet->where('nama_outlet', 'like', "%{$search}%"));
                });
            })
            ->when($filters['barang_keluar_id'] ?? null, fn ($query, $id) => $query->where('barang_keluar_id', $id))
            ->when(empty($filters['barang_keluar_id']) ? ($filters['barang_keluar'] ?? null) : null, function ($query, $search) {
                $search = mb_strtolower(trim((string) $search));

                return $search === ''
                    ? $query
                    : $query->whereRaw('LOWER(kd_nota_k) like ?', ["%{$search}%"]);
            })
            ->when($filters['outlet_id'] ?? null, fn ($query, $id) => $query->where('outlet_id', $id))
            ->when(empty($filters['outlet_id']) ? ($filters['outlet'] ?? null) : null, function ($query, $search) {
                $search = mb_strtolower(trim((string) $search));

                return $search === ''
                    ? $query
                    : $query->whereHas('outlet', fn ($outlet) => $outlet->whereRaw(
                        'LOWER(nama_outlet) like ?',
                        ["%{$search}%"]
                    ));
            })
            ->when($filters['jenis_pembayaran_id'] ?? null, fn ($query, $id) => $query->where('jenis_pembayaran_id', $id))
            ->when($filters['from_date'] ?? null, fn ($query, $date) => $query->where('tanggal_penjualan', '>=', Carbon::parse($date, 'Asia/Makassar')->startOfDay()->utc()))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => $query->where('tanggal_penjualan', '<', Carbon::parse($date, 'Asia/Makassar')->startOfDay()->addDay()->utc()))
            ->when($filters['status'] ?? null, function ($query, $status) {
                return match ($status) {
                    'aktif' => $query->where('sts_batal', false),
                    'batal' => $query->where('sts_batal', true),
                    'lunas' => $query->where('sts_batal', false)->where('sts_lunas', true),
                    'belum_lunas' => $query->where('sts_batal', false)->where('sts_lunas', false),
                    'sebagian' => $query->where('sts_batal', false)->whereHas('financialBalance', fn ($balance) => $balance->where('status', \App\Models\FinancialBalance::STATUS_PARTIAL)),
                };
            });

        $penjualan = $query->orderByDesc('tanggal_penjualan')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->appends($request->query());
        $jenisPembayarans = JenisPembayaran::orderBy('nama_jenis')->get();
        $outlets = empty($filters['outlet_id']) ? collect() : Outlet::whereKey($filters['outlet_id'])->get(['id', 'nama_outlet']);
        $barangKeluars = TblBarangkeluar::with('wilayah')
            ->whereIn('KD_NOTA_K', PenjualanSales::query()
                ->select('kd_nota_k')
                ->whereNotNull('kd_nota_k')
                ->distinct())
            ->whereKey($filters['barang_keluar_id'] ?? 0)
            ->orderByDesc('id')
            ->get(['id', 'KD_NOTA_K', 'ID_WILAYAH']);

        return view('penjualan-sales.rekap', compact(
            'penjualan',
            'jenisPembayarans',
            'outlets',
            'barangKeluars',
            'filters'
        ));
    }

    public function printSelected(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:penjualan_sales,id',
        ]);

        $ids = collect($validated['ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $records = PenjualanSales::with([
            'outlet.wilayah',
            'jenisPembayaran',
            'financialBalance',
        ])
            ->whereIn('id', $ids)
            ->orderBy('tanggal_penjualan')
            ->orderBy('kd_nota_p')
            ->get();

        if ($records->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'ids' => 'Salah satu nota penjualan sales yang dipilih tidak ditemukan.',
            ]);
        }

        return view('penjualan-sales.cetak-rekap', [
            'records' => $records,
            'dateFrom' => $records->min('tanggal_penjualan'),
            'dateTo' => $records->max('tanggal_penjualan'),
        ]);
    }

    public function printSingle(PenjualanSales $penjualanSales)
    {
        $penjualanSales->load([
            'barangKeluar',
            'outlet.statusOutlet',
            'outlet.wilayah',
            'wilayah',
            'supir',
            'sales',
            'helper',
            'user',
            'jenisPembayaran',
            'financialBalance.pelunasans',
            'financialBalance.giroHolds.payments',
            'items.barang',
            'items.itemBonuses.barang',
            'returItems.barang',
            'returItems.returProcessItem.process.returBarang',
            'bonuses.barang',
            'cancelledBy',
            'returBarangs.items',
        ]);

        return view('penjualan-sales.cetak', compact('penjualanSales'));
    }

    public function edit(PenjualanSales $penjualanSales)
    {
        $penjualanSales->load([
            'barangKeluar.wilayah',
            'barangKeluar.supir',
            'barangKeluar.sales',
            'barangKeluar.helper',
            'items.itemBonuses',
            'bonuses',
            'returItems',
        ]);

        if ($penjualanSales->sts_batal) {
            return redirect()->route('penjualan_sales.show', $penjualanSales)
                ->withErrors(['penjualan_sales' => 'Transaksi penjualan sales yang dibatalkan tidak dapat diedit.']);
        }
        if ($penjualanSales->returBarangs()->exists()) {
            return redirect()->route('penjualan_sales.show', $penjualanSales)
                ->withErrors(['penjualan_sales' => 'Transaksi tidak dapat diedit karena sudah memiliki Retur Barang.']);
        }
        if (!$penjualanSales->barangKeluar
            || (int) $penjualanSales->barangKeluar->CLOSING !== TblBarangkeluar::STATUS_BELUM_CLOSING) {
            return redirect()->route('penjualan_sales.show', $penjualanSales)
                ->withErrors(['penjualan_sales' => 'Transaksi tidak dapat diedit setelah Barang Keluar di-closing atau dibatalkan.']);
        }

        $routes = collect([$penjualanSales->barangKeluar]);
        $outlets = Outlet::with(['statusOutlet', 'wilayah'])->whereKey(old('outlet_id', $penjualanSales->outlet_id))->get();
        $jenisPembayarans = JenisPembayaran::orderBy('nama_jenis')->get();
        $incentiveSetting = SalesIncentiveSetting::current();

        return view('penjualan-sales.create', compact(
            'penjualanSales',
            'routes',
            'outlets',
            'jenisPembayarans',
            'incentiveSetting'
        ));
    }

    public function update(Request $request, PenjualanSales $penjualanSales)
    {
        $validated = $request->validate([
            'kd_nota_p' => [
                'required',
                'string',
                'max:25',
                'unique:penjualan_sales,kd_nota_p,'.$penjualanSales->id,
            ],
            'barang_keluar_id' => 'required|integer|exists:tbl_barangkeluar,id',
            'tanggal_penjualan' => 'required|date',
            'outlet_id' => 'required|integer|exists:outlets,id',
            'jenis_pembayaran_id' => 'required|integer|exists:jenis_pembayarans,id',
            'items' => 'nullable|array',
            'items.*.barang_keluar_item_id' => 'nullable|integer|exists:tbl_keranjangbarangkeluar,id',
            'items.*.qty' => 'nullable|integer|min:0',
            'items.*.harga_jual' => 'nullable|integer|min:0',
            'items.*.disc_rp' => 'nullable|integer|min:0',
            'items.*.disc_1' => 'nullable|numeric|min:0|max:100',
            'items.*.disc_2' => 'nullable|numeric|min:0|max:100',
            'items.*.bonus' => 'nullable|array',
            'items.*.bonus.*.barang_keluar_item_id' => 'nullable|integer|exists:tbl_keranjangbarangkeluar,id',
            'items.*.bonus.*.qty' => 'nullable|integer|min:0',
            'diskon_potongan' => 'nullable|integer|min:0',
            'ppn' => 'nullable|numeric|min:0|max:100',
            'insentif_enabled' => 'nullable|boolean',
            'hari_cair_kredit' => 'nullable|integer|min:0',
            'hari_cair_giro' => 'nullable|date_format:Y-m-d',
            'no_giro' => 'nullable|string|max:100',
            'keterangan' => 'nullable|string|max:1000',
            'bonus' => 'nullable|array',
            'bonus.*.barang_keluar_item_id' => 'nullable|integer|exists:tbl_keranjangbarangkeluar,id',
            'bonus.*.qty' => 'nullable|integer|min:0',
            'retur_items' => 'nullable|array',
            'retur_items.*.retur_barang_process_item_id' => 'required|integer|exists:retur_barang_process_items,id',
            'retur_items.*.qty' => 'nullable|integer|min:0',
            'retur_items.*.harga_jual' => 'nullable|integer|min:0',
            'retur_items.*.disc_rp' => 'nullable|integer|min:0',
            'retur_items.*.disc_1' => 'nullable|numeric|min:0|max:100',
            'retur_items.*.disc_2' => 'nullable|numeric|min:0|max:100',
        ]);

        $paymentName = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id'])->nama_jenis;
        if (app(FinancialBalanceService::class)->isGiroPaymentName($paymentName)) {
            $request->validate(['hari_cair_giro' => 'required|date_format:Y-m-d', 'no_giro' => 'required|string|max:100']);
        } elseif (app(FinancialBalanceService::class)->isCreditPaymentName($paymentName)) {
            $request->validate(['hari_cair_kredit' => 'required|integer|min:0']);
        }
        $validated['no_giro'] = app(FinancialBalanceService::class)
            ->validatedGiroNumber($paymentName, $validated['no_giro'] ?? null);

        if ($validated['kd_nota_p'] !== $penjualanSales->kd_nota_p) {
            throw ValidationException::withMessages([
                'kd_nota_p' => 'Nomor transaksi penjualan sales tidak dapat diubah.',
            ]);
        }
        if ((int) $validated['barang_keluar_id'] !== (int) $penjualanSales->barang_keluar_id) {
            throw ValidationException::withMessages([
                'barang_keluar_id' => 'Kode Barang Keluar tidak dapat diubah saat mengedit penjualan.',
            ]);
        }

        foreach ($validated['items'] ?? [] as $itemIndex => $item) {
            $this->assertNoDuplicateLines(
                collect($item['bonus'] ?? [])
                    ->filter(fn ($row) => !empty($row['barang_keluar_item_id']) && (int) ($row['qty'] ?? 0) > 0)
                    ->pluck('barang_keluar_item_id')
                    ->all(),
                "items.{$itemIndex}.bonus"
            );
        }

        $sale = DB::transaction(function () use ($validated, $penjualanSales) {
            $sale = PenjualanSales::query()->lockForUpdate()->findOrFail($penjualanSales->id);
            if ($sale->sts_batal) {
                throw ValidationException::withMessages([
                    'penjualan_sales' => 'Transaksi penjualan sales yang dibatalkan tidak dapat diedit.',
                ]);
            }
            if ($sale->returBarangs()->exists()) {
                throw ValidationException::withMessages([
                    'penjualan_sales' => 'Transaksi tidak dapat diedit karena sudah memiliki Retur Barang.',
                ]);
            }

            $route = TblBarangkeluar::query()->lockForUpdate()->findOrFail($sale->barang_keluar_id);
            if ((int) $route->CLOSING !== TblBarangkeluar::STATUS_BELUM_CLOSING) {
                throw ValidationException::withMessages([
                    'barang_keluar_id' => 'Penjualan tidak dapat diedit setelah Barang Keluar di-closing atau dibatalkan.',
                ]);
            }
            $this->assertOutletMatchesRoute((int) $validated['outlet_id'], $route, (int) $sale->outlet_id !== (int) $validated['outlet_id']);

            $balance = FinancialBalance::query()
                ->where('account_type', FinancialBalance::TYPE_RECEIVABLE)
                ->where('source_type', FinancialBalance::SOURCE_ROUTE_SALE)
                ->where('source_id', $sale->id)
                ->lockForUpdate()
                ->first();
            if ($balance?->giroHolds()->exists()) {
                throw ValidationException::withMessages([
                    'penjualan_sales' => 'Transaksi tidak dapat diedit setelah Giro masuk ke Hold Giro.',
                ]);
            }
            $hasFinancialHistory = $balance
                && ($balance->potongNotas()->exists() || $balance->pelunasans()->exists());
            $isAutomaticImmediateBalance = $balance
                && app(FinancialBalanceService::class)->isImmediatePaymentName($balance->payment_type)
                && !$hasFinancialHistory;
            $appliedAmount = $balance
                ? (int) $balance->paid_amount + (int) $balance->deduction_amount
                : 0;
            if ($appliedAmount > 0 && !$isAutomaticImmediateBalance) {
                throw ValidationException::withMessages([
                    'penjualan_sales' => 'Transaksi tidak dapat diedit karena pembayaran atau potongan piutang sudah dicatat.',
                ]);
            }

            $oldItems = $sale->items()->with('itemBonuses')->lockForUpdate()->get();
            $oldBonuses = $sale->bonuses()->lockForUpdate()->get();
            $oldItemBonuses = $oldItems->flatMap(fn ($item) => $item->itemBonuses);
            $oldReturItems = $sale->returItems()->lockForUpdate()->get();
            $submittedNormalRows = collect($validated['items'] ?? [])->values();
            if ($submittedNormalRows->contains(
                fn ($row) => (int) ($row['qty'] ?? 0) > 0 && empty($row['barang_keluar_item_id'])
            )) {
                throw ValidationException::withMessages([
                    'items' => 'Pilih barang rute untuk setiap QTY penjualan yang diisi.',
                ]);
            }
            $normalRows = $submittedNormalRows
                ->filter(fn ($row) => !empty($row['barang_keluar_item_id']) && (int) ($row['qty'] ?? 0) > 0)
                ->values();
            $bonusRows = collect($validated['bonus'] ?? [])
                ->filter(fn ($row) => !empty($row['barang_keluar_item_id']) && (int) ($row['qty'] ?? 0) > 0)
                ->values();
            $itemBonusRows = $normalRows
                ->flatMap(fn ($row) => collect($row['bonus'] ?? [])
                    ->filter(fn ($bonus) => !empty($bonus['barang_keluar_item_id']) && (int) ($bonus['qty'] ?? 0) > 0))
                ->values();
            $returRows = collect($validated['retur_items'] ?? [])
                ->filter(fn ($row) => (int) ($row['qty'] ?? 0) > 0)
                ->values();
            if ($normalRows->isEmpty() && $returRows->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Isi minimal satu QTY penjualan dari stok rute atau barang retur.',
                ]);
            }

            $this->assertNoDuplicateLines($normalRows->pluck('barang_keluar_item_id')->all(), 'items');
            $this->assertNoDuplicateLines($bonusRows->pluck('barang_keluar_item_id')->all(), 'bonus');
            $this->assertNoDuplicateLines($returRows->pluck('retur_barang_process_item_id')->all(), 'retur_items');

            $oldByLine = $oldItems->concat($oldBonuses)->concat($oldItemBonuses)
                ->groupBy('barang_keluar_item_id')
                ->map(fn ($rows) => (int) $rows->sum('qty'));
            $newByLine = $normalRows->concat($bonusRows)->concat($itemBonusRows)
                ->groupBy('barang_keluar_item_id')
                ->map(fn ($rows) => (int) $rows->sum('qty'));
            $affectedLineIds = $oldByLine->keys()->concat($newByLine->keys())
                ->map(fn ($id) => (int) $id)->unique()->sort()->values();
            $routeLines = TblBarangkeluarItem::with('barang')
                ->where('BARANG_KELUAR_ID', $route->id)
                ->whereIn('id', $affectedLineIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($routeLines->count() !== $affectedLineIds->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Ada barang yang tidak berasal dari kode Barang Keluar transaksi ini.',
                ]);
            }
            foreach ($newByLine as $lineId => $qty) {
                $line = $routeLines->get((int) $lineId);
                $available = (int) $line->SISA_QTY + (int) ($oldByLine[$lineId] ?? 0);
                if ($qty > $available) {
                    $name = $line->barang?->nama_barang ?? ($line->INFO_BARANG['nama_barang'] ?? 'Barang');
                    throw ValidationException::withMessages([
                        'items' => "Stok rute {$name} ({$line->NAMA_SATUAN}) hanya {$available}.",
                    ]);
                }
            }

            $oldReturByItem = $oldReturItems
                ->groupBy('retur_barang_process_item_id')
                ->map(fn ($rows) => (int) $rows->sum('qty'));
            $newReturByItem = $returRows
                ->groupBy('retur_barang_process_item_id')
                ->map(fn ($rows) => (int) $rows->sum('qty'));
            $affectedReturIds = $oldReturByItem->keys()->concat($newReturByItem->keys())
                ->map(fn ($id) => (int) $id)->unique()->sort()->values();
            $returProcessItems = ReturBarangProcessItem::with(['barang', 'process.returBarang'])
                ->whereIn('id', $affectedReturIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($returProcessItems->count() !== $affectedReturIds->count()) {
                throw ValidationException::withMessages([
                    'retur_items' => 'Ada barang retur lama atau baru yang tidak ditemukan.',
                ]);
            }
            foreach ($newReturByItem as $itemId => $qty) {
                $item = $returProcessItems->get((int) $itemId);
                $process = $item?->process;
                $available = (int) $item->qty
                    - (int) $item->qty_terjual
                    - (int) $item->qty_dikembalikan
                    + (int) ($oldReturByItem[$itemId] ?? 0);
                if (!$process
                    || $process->process_type !== ReturBarangProcess::TYPE_RESALE
                    || $process->metode_finansial !== 'menunggu_penjualan_sales'
                    || (int) $process->returBarang?->barang_keluar_id !== (int) $route->id) {
                    throw ValidationException::withMessages([
                        'retur_items' => 'Barang retur tidak berasal dari kode Barang Keluar transaksi ini.',
                    ]);
                }
                if ($qty > $available) {
                    throw ValidationException::withMessages([
                        'retur_items' => "Barang retur {$item->nama_barang} hanya tersedia {$available} {$item->nama_satuan}.",
                    ]);
                }
            }

            $preparedItems = [];
            $preparedReturItems = [];
            $subtotal = 0;
            foreach ($normalRows as $row) {
                $line = $routeLines->get((int) $row['barang_keluar_item_id']);
                $calculation = $this->calculateLine(
                    (int) $row['qty'],
                    (int) ($row['harga_jual'] ?? 0),
                    (int) ($row['disc_rp'] ?? 0),
                    (float) ($row['disc_1'] ?? 0),
                    (float) ($row['disc_2'] ?? 0)
                );
                $subtotal += $calculation['total_harga'];
                $preparedItems[] = $calculation + [
                    'line' => $line,
                    'qty' => (int) $row['qty'],
                    'item_bonus_rows' => collect($row['bonus'] ?? [])
                        ->filter(fn ($bonus) => !empty($bonus['barang_keluar_item_id'])
                            && (int) ($bonus['qty'] ?? 0) > 0)
                        ->values()
                        ->all(),
                ];
            }
            foreach ($returRows as $row) {
                $item = $returProcessItems->get((int) $row['retur_barang_process_item_id']);
                $calculation = $this->calculateLine(
                    (int) $row['qty'],
                    (int) ($row['harga_jual'] ?? 0),
                    (int) ($row['disc_rp'] ?? 0),
                    (float) ($row['disc_1'] ?? 0),
                    (float) ($row['disc_2'] ?? 0)
                );
                $subtotal += $calculation['total_harga'];
                $preparedReturItems[] = $calculation + ['item' => $item, 'qty' => (int) $row['qty']];
            }

            $invoiceDiscount = (int) ($validated['diskon_potongan'] ?? 0);
            $afterInvoiceDiscount = max(0, $subtotal - $invoiceDiscount);
            $ppn = (float) ($validated['ppn'] ?? 0);
            $ppnValue = (int) round($afterInvoiceDiscount * $ppn / 100);
            $total = $afterInvoiceDiscount + $ppnValue;
            $payment = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id']);
            $paymentName = Str::lower(trim($payment->nama_jenis));
            $isPaid = app(FinancialBalanceService::class)->isImmediatePaymentName($payment->nama_jenis);
            $transactionDate = Carbon::parse($validated['tanggal_penjualan'], 'Asia/Makassar');
            $insentifEnabled = (bool) ($validated['insentif_enabled'] ?? false);
            $insentifRate = $insentifEnabled
                ? SalesIncentiveSetting::current()->rateForPayment($payment->nama_jenis)
                : 0;

            if ($balance && !$hasFinancialHistory && ($isAutomaticImmediateBalance || $isPaid)) {
                $balance->delete();
            }

            $sale->update([
                'outlet_id' => $validated['outlet_id'],
                'jenis_pembayaran_id' => $payment->id,
                'tanggal_penjualan' => $transactionDate->copy()->utc(),
                'subtotal' => $subtotal,
                'diskon_potongan' => $invoiceDiscount,
                'ppn' => $ppn,
                'nilai_ppn' => $ppnValue,
                'total_bayar' => $total,
                'intensif' => $insentifEnabled ? round($total * $insentifRate / 100, 2) : 0,
                'insentif_enabled' => $insentifEnabled,
                'insentif_rate' => $insentifRate,
                'tgl_cairkredit' => Str::contains($paymentName, 'kredit')
                    ? $transactionDate->copy()->addDays((int) ($validated['hari_cair_kredit'] ?? 0))->toDateString()
                    : null,
                'tgl_cairgiro' => Str::contains($paymentName, 'giro')
                    ? ($validated['hari_cair_giro'] ?? null)
                    : null,
                'tgl_lunas' => $isPaid ? ($sale->tgl_lunas ?? now()) : null,
                'sts_lunas' => $isPaid,
                'sts_pajak' => $ppn > 0,
                'keterangan' => $validated['keterangan'] ?? null,
                'info_penjualan' => $this->saleSnapshot($route, $validated['outlet_id'], $payment),
            ]);

            $sale->items()->delete();
            $sale->bonuses()->delete();
            $sale->returItems()->delete();
            foreach ($preparedItems as $prepared) {
                $line = $prepared['line'];
                $snapshot = $line->INFO_BARANG ?? [];
                $saleItem = $sale->items()->create([
                    'barang_keluar_item_id' => $line->id,
                    'barang_id' => $line->ID_BARANG,
                    'qty' => $prepared['qty'],
                    'jenis' => Str::lower($line->JENIS),
                    'nama_satuan' => $line->NAMA_SATUAN,
                    'harga_jual' => $prepared['harga_jual'],
                    'disc_rp' => $prepared['disc_rp'],
                    'disc_1' => $prepared['disc_1'],
                    'disc_2' => $prepared['disc_2'],
                    'nilai_disc_rp' => $prepared['nilai_disc_rp'],
                    'nilai_disc_1' => $prepared['nilai_disc_1'],
                    'nilai_disc_2' => $prepared['nilai_disc_2'],
                    'total_harga' => $prepared['total_harga'],
                    'info_barang' => ['nama_barang' => $line->barang?->nama_barang ?? ($snapshot['nama_barang'] ?? '-')]
                        + app(\App\Services\SaleCostSnapshot::class)->preserveOrCapture(
                            $oldItems->firstWhere('barang_keluar_item_id', $line->id) ? ($oldItems->firstWhere('barang_keluar_item_id', $line->id)->info_barang ?? []) : null,
                            $line->barang, (string) $line->JENIS,
                            (string) ($oldItems->firstWhere('barang_keluar_item_id', $line->id)?->jenis ?? $line->JENIS)
                        ),
                ]);
                foreach ($prepared['item_bonus_rows'] as $bonusRow) {
                    $bonusLine = $routeLines->get((int) $bonusRow['barang_keluar_item_id']);
                    $bonusSnapshot = $bonusLine->INFO_BARANG ?? [];
                    $bonusQty = (int) $bonusRow['qty'];
                    $oldBonus = $oldItems->firstWhere('barang_keluar_item_id', $line->id)?->itemBonuses?->firstWhere('barang_keluar_item_id', $bonusLine->id);
                    $bonusModal = (int) ($bonusLine->barang?->harga_modal ?? 0);
                    $saleItem->itemBonuses()->create([
                        'barang_keluar_item_id' => $bonusLine->id,
                        'barang_id' => $bonusLine->ID_BARANG,
                        'qty' => $bonusQty,
                        'jenis' => strtolower($bonusLine->JENIS),
                        'nama_satuan' => $bonusLine->NAMA_SATUAN,
                        'harga_snapshot' => $bonusModal,
                        'total_nilai' => $bonusModal * $bonusQty,
                        'info_barang' => ['nama_barang' => $bonusLine->barang?->nama_barang ?? ($bonusSnapshot['nama_barang'] ?? '-')]
                            + app(\App\Services\SaleCostSnapshot::class)->preserveOrCaptureBonus($oldBonus ? ($oldBonus->info_barang ?? []) : null, $bonusLine->barang, (string) $bonusLine->JENIS, (string) ($oldBonus?->jenis ?? $bonusLine->JENIS)),
                    ]);
                }
            }
            foreach ($preparedReturItems as $prepared) {
                $item = $prepared['item'];
                $sale->returItems()->create([
                    'retur_barang_process_item_id' => $item->id,
                    'barang_id' => $item->barang_id,
                    'qty' => $prepared['qty'],
                    'jenis' => Str::lower($item->jenis),
                    'nama_satuan' => $item->nama_satuan,
                    'harga_jual' => $prepared['harga_jual'],
                    'disc_rp' => $prepared['disc_rp'],
                    'disc_1' => $prepared['disc_1'],
                    'disc_2' => $prepared['disc_2'],
                    'nilai_disc_rp' => $prepared['nilai_disc_rp'],
                    'nilai_disc_1' => $prepared['nilai_disc_1'],
                    'nilai_disc_2' => $prepared['nilai_disc_2'],
                    'total_harga' => $prepared['total_harga'],
                    'info_barang' => [
                        'nama_barang' => $item->barang?->nama_barang ?? $item->nama_barang,
                        'source' => 'retur_barang',
                        'kode_retur' => $item->process?->returBarang?->kode_retur,
                    ] + app(\App\Services\SaleCostSnapshot::class)->preserveOrCapture(
                        $oldReturItems->firstWhere('retur_barang_process_item_id', $item->id) ? ($oldReturItems->firstWhere('retur_barang_process_item_id', $item->id)->info_barang ?? []) : null,
                        $item->barang, (string) $item->jenis,
                        (string) ($oldReturItems->firstWhere('retur_barang_process_item_id', $item->id)?->jenis ?? $item->jenis)
                    ),
                ]);
            }
            foreach ($bonusRows as $row) {
                $line = $routeLines->get((int) $row['barang_keluar_item_id']);
                $snapshot = $line->INFO_BARANG ?? [];
                $qty = (int) $row['qty'];
                $oldBonus = $oldBonuses->firstWhere('barang_keluar_item_id', $line->id);
                $hargaSnapshot = (int) ($line->barang?->harga_modal ?? 0);
                $sale->bonuses()->create([
                    'barang_keluar_item_id' => $line->id,
                    'barang_id' => $line->ID_BARANG,
                    'qty' => $qty,
                    'jenis' => Str::lower($line->JENIS),
                    'nama_satuan' => $line->NAMA_SATUAN,
                    'harga_snapshot' => $hargaSnapshot,
                    'total_nilai' => $hargaSnapshot * $qty,
                    'info_barang' => ['nama_barang' => $line->barang?->nama_barang ?? ($snapshot['nama_barang'] ?? '-')]
                        + app(\App\Services\SaleCostSnapshot::class)->preserveOrCaptureBonus($oldBonus ? ($oldBonus->info_barang ?? []) : null, $line->barang, (string) $line->JENIS, (string) ($oldBonus?->jenis ?? $line->JENIS)),
                ]);
            }

            foreach ($affectedLineIds as $lineId) {
                $line = $routeLines->get($lineId);
                $next = (int) $line->SISA_QTY
                    + (int) ($oldByLine[$lineId] ?? 0)
                    - (int) ($newByLine[$lineId] ?? 0);
                if ($next < 0 || $next > (int) $line->QTY) {
                    throw ValidationException::withMessages([
                        'items' => 'Stok rute tidak konsisten; perubahan dihentikan agar stok tidak salah.',
                    ]);
                }
                $line->update(['SISA_QTY' => $next, 'PHYSICAL_QTY' => null]);
            }
            foreach ($affectedReturIds as $itemId) {
                $item = $returProcessItems->get($itemId);
                $nextSold = (int) $item->qty_terjual
                    - (int) ($oldReturByItem[$itemId] ?? 0)
                    + (int) ($newReturByItem[$itemId] ?? 0);
                if ($nextSold < 0 || $nextSold + (int) $item->qty_dikembalikan > (int) $item->qty) {
                    throw ValidationException::withMessages([
                        'retur_items' => 'Stok barang retur tidak konsisten; perubahan dihentikan agar stok tidak salah.',
                    ]);
                }
                $item->update(['qty_terjual' => $nextSold]);
            }
            $this->syncRouteSnapshot($route);

            $balance = app(FinancialBalanceService::class)->syncRouteSale($sale);
            if ($balance?->isGiro()) {
                app(GiroHoldService::class)->recordOriginal($balance, $validated['no_giro']);
            }

            return $sale->fresh(['outlet', 'jenisPembayaran']);
        }, 3);

        app(SalesIncentiveService::class)->syncSale($sale);

        return redirect()->route('penjualan_sales.show', $sale)
            ->with('success', 'Penjualan sales berhasil diperbarui dan selisih stok rute telah disesuaikan.');
    }

    public function show(PenjualanSales $penjualanSales)
    {
        $penjualanSales->load([
            'barangKeluar',
            'outlet.statusOutlet',
            'outlet.wilayah',
            'wilayah',
            'supir',
            'sales',
            'helper',
            'user',
            'jenisPembayaran',
            'items.barang',
            'items.itemBonuses.barang',
            'returItems.barang',
            'returItems.returProcessItem.process.returBarang',
            'bonuses.barang',
            'cancelledBy',
            'returBarangs.items',
            'financialBalance.pelunasans',
            'financialBalance.giroHolds.payments',
        ]);

        return view('penjualan-sales.show', compact('penjualanSales'));
    }

    public function cancel(PenjualanSales $penjualanSales)
    {
        DB::transaction(function () use ($penjualanSales) {
            $sale = PenjualanSales::query()->lockForUpdate()->findOrFail($penjualanSales->id);
            if ($sale->sts_batal) {
                return;
            }
            if ($sale->returBarangs()->exists()) {
                throw ValidationException::withMessages([
                    'penjualan_sales' => 'Penjualan memiliki Retur Barang. Selesaikan melalui alur retur dan transaksi asal tidak dapat dibatalkan.',
                ]);
            }

            $balance = FinancialBalance::query()
                ->where('account_type', FinancialBalance::TYPE_RECEIVABLE)
                ->where('source_type', FinancialBalance::SOURCE_ROUTE_SALE)
                ->where('source_id', $sale->id)
                ->lockForUpdate()
                ->first();
            if ($balance?->giroHolds()->exists()) {
                throw ValidationException::withMessages([
                    'penjualan_sales' => 'Penjualan tidak dapat dibatalkan setelah Giro masuk ke Hold Giro.',
                ]);
            }

            $route = TblBarangkeluar::query()->lockForUpdate()->findOrFail($sale->barang_keluar_id);
            if ((int) $route->CLOSING !== TblBarangkeluar::STATUS_BELUM_CLOSING) {
                throw ValidationException::withMessages([
                    'penjualan_sales' => 'Penjualan tidak dapat dibatalkan setelah barang keluar di-closing atau dibatalkan.',
                ]);
            }

            $sale->load(['items.itemBonuses', 'returItems', 'bonuses']);
            $restoreByLine = [];
            foreach ($sale->items as $item) {
                $restoreByLine[$item->barang_keluar_item_id] =
                    ($restoreByLine[$item->barang_keluar_item_id] ?? 0) + (int) $item->qty;
            }
            foreach ($sale->bonuses as $bonus) {
                $restoreByLine[$bonus->barang_keluar_item_id] =
                    ($restoreByLine[$bonus->barang_keluar_item_id] ?? 0) + (int) $bonus->qty;
            }
            foreach ($sale->items as $saleItem) {
                foreach ($saleItem->itemBonuses as $bonus) {
                    $restoreByLine[$bonus->barang_keluar_item_id] =
                        ($restoreByLine[$bonus->barang_keluar_item_id] ?? 0) + (int) $bonus->qty;
                }
            }

            $restoreReturByItem = $sale->returItems
                ->groupBy('retur_barang_process_item_id')
                ->map(fn ($items) => (int) $items->sum('qty'));
            $returProcessItems = ReturBarangProcessItem::query()
                ->whereIn('id', $restoreReturByItem->keys())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($restoreReturByItem as $itemId => $qty) {
                $item = $returProcessItems->get($itemId);
                if (!$item || (int) $item->qty_terjual < $qty) {
                    throw ValidationException::withMessages([
                        'penjualan_sales' => 'Stok barang retur tidak konsisten; pembatalan dihentikan agar stok tidak berlebih.',
                    ]);
                }
                $item->update([
                    'qty_terjual' => (int) $item->qty_terjual - $qty,
                ]);
            }

            $lines = TblBarangkeluarItem::where('BARANG_KELUAR_ID', $route->id)
                ->whereIn('id', array_keys($restoreByLine))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($restoreByLine as $lineId => $qty) {
                $line = $lines->get($lineId);
                if (!$line || (int) $line->SISA_QTY + $qty > (int) $line->QTY) {
                    throw ValidationException::withMessages([
                        'penjualan_sales' => 'Stok rute tidak konsisten; pembatalan dihentikan agar stok tidak berlebih.',
                    ]);
                }
                $line->update([
                    'SISA_QTY' => (int) $line->SISA_QTY + $qty,
                    'PHYSICAL_QTY' => null,
                ]);
            }

            $sale->update([
                'sts_batal' => true,
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
            ]);
            app(SalesIncentiveService::class)->removeForSale($sale);
            app(FinancialBalanceService::class)->syncRouteSale($sale);
            $this->syncRouteSnapshot($route);
        }, 3);

        return redirect()->route('penjualan_sales.show', $penjualanSales)
            ->with('success', 'Penjualan dibatalkan. Stok normal dikembalikan ke rute dan barang retur dikembalikan ke antrean penjualan retur.');
    }

    private function generateKodeNota(): string
    {
        $prefix = 'PJS-PMD/'.now()->format('my').'-';
        $lastCode = PenjualanSales::where('kd_nota_p', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('kd_nota_p');
        $lastPenaltyCode = KekuranganBarangProcess::where(
            'resolution_type',
            KekuranganBarangResolution::TYPE_SALES_CHARGE
        )
            ->where('reference_code', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('reference_code');
        $lastNumber = max(
            $lastCode ? (int) Str::afterLast($lastCode, '-') : 0,
            $lastPenaltyCode ? (int) Str::afterLast($lastPenaltyCode, '-') : 0,
        );

        return $prefix.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    private function assertNoDuplicateLines(array $lineIds, string $field): void
    {
        if (count($lineIds) !== count(array_unique(array_map('intval', $lineIds)))) {
            throw ValidationException::withMessages([
                $field => 'Barang dengan satuan yang sama tidak boleh dipilih dua kali pada bagian ini.',
            ]);
        }
    }

    private function assertOutletMatchesRoute(int $outletId, TblBarangkeluar $route, bool $requireActive = true): void
    {
        $outlet = Outlet::query()->lockForUpdate()->findOrFail($outletId);
        if ($requireActive) {
            \App\Services\MasterDataUsage::requireActive($outlet, 'outlet_id');
        }

        if ((int) $outlet->id_wilayah !== (int) $route->ID_WILAYAH) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Outlet harus berada di wilayah yang sama dengan Barang Keluar yang dipilih.',
            ]);
        }
    }

    private function calculateLine(
        int $qty,
        int $price,
        int $discountRupiah,
        float $discountOne,
        float $discountTwo
    ): array {
        $calculation = DiscountCalculator::salesLine(
            $qty,
            $price,
            $discountRupiah,
            $discountOne,
            $discountTwo,
        );

        return [
            'harga_jual' => $price,
            'disc_rp' => $discountRupiah,
            'disc_1' => $discountOne,
            'disc_2' => $discountTwo,
            ...$calculation,
        ];
    }

    private function saleSnapshot(
        TblBarangkeluar $route,
        int $outletId,
        JenisPembayaran $payment
    ): array {
        $route->loadMissing(['wilayah', 'supir', 'sales', 'helper']);
        $outlet = Outlet::with(['statusOutlet', 'wilayah'])->findOrFail($outletId);

        return [
            'outlet' => [
                'nama' => $outlet->nama_outlet,
                'status' => $outlet->statusOutlet?->nama_status_outlet,
                'wilayah' => $outlet->wilayah?->nama_wilayah,
            ],
            'barang_keluar' => [
                'kode' => $route->KD_NOTA_K,
                'wilayah' => $route->wilayah?->nama_wilayah,
                'sales' => $route->sales?->nama_karyawan,
                'supir' => $route->supir?->nama_karyawan,
                'helper' => $route->helper?->nama_karyawan,
                'no_plat' => $route->NO_PLAT,
            ],
            'jenis_pembayaran' => $payment->nama_jenis,
        ];
    }

    private function syncRouteSnapshot(TblBarangkeluar $route): void
    {
        $lines = $route->items()->with('barang')->orderBy('id')->get();
        $route->update([
            'SISA_STOK' => $lines->map(function (TblBarangkeluarItem $line) {
                $snapshot = $line->INFO_BARANG ?? [];

                return [
                    'item_id' => $line->id,
                    'barang_id' => $line->ID_BARANG,
                    'nama_barang' => $line->barang?->nama_barang
                        ?? ($snapshot['nama_barang'] ?? '-'),
                    'qty' => (int) $line->SISA_QTY,
                    'jenis' => strtolower($line->JENIS),
                ];
            })->values()->all(),
        ]);
    }
}
