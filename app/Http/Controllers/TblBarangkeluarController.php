<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\Karyawan;
use App\Models\KekuranganBarang;
use App\Models\KekuranganBarangItem;
use App\Models\KekuranganBarangProcess;
use App\Models\ReturBarangProcess;
use App\Models\ReturBarangProcessItem;
use App\Models\StatusKaryawan;
use App\Models\TblBarangkeluar;
use App\Models\TblBarangkeluarItem;
use App\Models\Wilayah;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TblBarangkeluarController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'wilayah_id' => 'nullable|integer|exists:wilayahs,id',
            'closing' => 'nullable|in:0,1,2',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $search = $filters['search'] ?? null;
        $perPage = (int) ($filters['per_page'] ?? 10);

        $barangKeluar = TblBarangkeluar::with('wilayah')
            ->where('is_active', true)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('KD_NOTA_K', 'like', "%{$search}%")
                        ->orWhere('NO_PLAT', 'like', "%{$search}%")
                        ->orWhereHas('wilayah', function ($wilayahQuery) use ($search) {
                            $wilayahQuery->where('nama_wilayah', 'like', "%{$search}%");
                        });
                });
            })
            ->when(! empty($filters['wilayah_id']), function ($query) use ($filters) {
                $query->where('ID_WILAYAH', $filters['wilayah_id']);
            })
            ->when(isset($filters['closing']) && $filters['closing'] !== '', function ($query) use ($filters) {
                $query->where('CLOSING', (int) $filters['closing']);
            })
            ->when(! empty($filters['from_date']), function ($query) use ($filters) {
                $query->where(function ($dateQuery) use ($filters) {
                    $dateQuery->where('TGL_TRANSAKSI', '>=', $filters['from_date'])
                        ->orWhere(function ($legacyQuery) use ($filters) {
                            $legacyQuery->whereNull('TGL_TRANSAKSI')
                                ->where('created_at', '>=', \Carbon\Carbon::parse($filters['from_date'])->startOfDay());
                        });
                });
            })
            ->when(! empty($filters['to_date']), function ($query) use ($filters) {
                $query->where(function ($dateQuery) use ($filters) {
                    $dateQuery->where('TGL_TRANSAKSI', '<', \Carbon\Carbon::parse($filters['to_date'])->addDay()->toDateString())
                        ->orWhere(function ($legacyQuery) use ($filters) {
                            $legacyQuery->whereNull('TGL_TRANSAKSI')
                                ->where('created_at', '<', \Carbon\Carbon::parse($filters['to_date'])->startOfDay()->addDay());
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate($perPage)
            ->appends($request->query());

        $wilayahs = Wilayah::orderBy('nama_wilayah')->get();

        return view('tbl-barangkeluar.rekap', compact('barangKeluar', 'search', 'wilayahs'))
            ->with($filters);
    }

    public function inactive(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'selected_id' => 'nullable|integer|min:1', 'format' => 'nullable|in:options']);
        $query = TblBarangkeluar::where('is_active', false);
        if (($filters['format'] ?? null) === 'options') {
            return \App\Queries\SelectOptions::respond($request, $query, 'KD_NOTA_K', ['id', 'KD_NOTA_K']);
        }

        return view('components.inactive-master-rows', [
            'records' => $query->when($filters['selected_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
                ->when($filters['q'] ?? null, fn ($q, $term) => $q->where('KD_NOTA_K', 'like', '%'.$term.'%'))
                ->latest('id')->simplePaginate(10, ['id', 'KD_NOTA_K'])->withQueryString(),
            'nameColumn' => 'KD_NOTA_K', 'nameHeading' => 'Kode Barang Keluar', 'activationRoute' => 'tbl_barangkeluar.aktivasi',
        ]);
    }

    public function updateActivation(Request $request, int $id)
    {
        $validated = $request->validate(['is_active' => 'required|boolean', 'from_inactive' => 'sometimes|boolean']);
        $active = (bool) $validated['is_active'];
        DB::transaction(function () use ($id, $active) {
            $record = TblBarangkeluar::query()->lockForUpdate()->findOrFail($id);
            if (! $active && (int) $record->CLOSING !== TblBarangkeluar::STATUS_SUDAH_CLOSING) {
                throw ValidationException::withMessages(['is_active' => 'Hanya barang keluar yang sudah closing dapat dinonaktifkan.']);
            }
            $record->is_active = $active;
            $record->save();
        }, 3);

        return redirect()->route('tbl_barangkeluar.index', $request->boolean('from_inactive') ? ['show_nonaktif' => 1] : [])
            ->with('success', $active ? 'Barang keluar berhasil diaktifkan kembali.' : 'Barang keluar berhasil dinonaktifkan.');
    }

    public function create()
    {
        $kd_nota_k = $this->generateKodeNota();
        $wilayahs = Wilayah::active()->orderBy('nama_wilayah')->get();
        $driverStatus = StatusKaryawan::where('nama_status_karyawan', 'driver')->first();
        $salesStatus = StatusKaryawan::where('nama_status_karyawan', 'sales')->first();
        $helperStatus = StatusKaryawan::where('nama_status_karyawan', 'helper')->first();

        $drivers = Karyawan::when($driverStatus, function ($query) use ($driverStatus) {
            $query->where('id_status_karyawan', $driverStatus->id);
        })->orderBy('nama_karyawan')->get();

        $sales = Karyawan::when($salesStatus, function ($query) use ($salesStatus) {
            $query->where('id_status_karyawan', $salesStatus->id);
        })->orderBy('nama_karyawan')->get();

        $helpers = Karyawan::when($helperStatus, function ($query) use ($helperStatus) {
            $query->where('id_status_karyawan', $helperStatus->id);
        })->orderBy('nama_karyawan')->get();

        $barangs = Barang::active()->when(config('features.custom_units', false), fn ($query) => $query->with('satuan'))->orderBy('nama_barang')->get([
            'id',
            'nama_barang',
            'id_satuan',
            'qtystok',
            'stok_sub',
            'stok_super_sub',
        ]);

        return view(config('features.custom_units', false) ? 'tbl-barangkeluar.create-custom' : 'tbl-barangkeluar.create', compact(
            'kd_nota_k',
            'wilayahs',
            'drivers',
            'sales',
            'helpers',
            'barangs'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'KD_NOTA_K' => [
                'required',
                'string',
                'max:20',
                'regex:/^BK-PMD\/\d{4}-\d{4,}$/',
                'unique:tbl_barangkeluar,KD_NOTA_K',
            ],
            'ID_WILAYAH' => 'required|integer|exists:wilayahs,id,is_active,1',
            'ID_SUPIR' => 'required|integer|exists:karyawans,id',
            'ID_SALES' => 'required|integer|exists:karyawans,id',
            'ID_HELPER' => 'nullable|integer|exists:karyawans,id',
            'CATATAN' => 'nullable|string|max:500',
            'NO_PLAT' => 'required|string|max:20',
            'items' => 'required|array|min:1',
            'items.*.barang_id' => 'required|integer|exists:barangs,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.jenis' => 'required|string|in:dus,pack,pcs',
            'biaya_operasional' => 'nullable|array',
            'biaya_operasional.*.komponen' => 'nullable|string|max:255',
            'biaya_operasional.*.harga' => 'nullable|integer|min:0',
        ]);

        $record = DB::transaction(function () use ($validated) {
            if (!Wilayah::whereKey($validated['ID_WILAYAH'])->lockForUpdate()->firstOrFail()->is_active) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ID_WILAYAH' => 'Wilayah tidak aktif.']);
            }
            $lastNumber = TblBarangkeluar::query()
                ->orderByDesc('NO_NOTA_K')
                ->lockForUpdate()
                ->value('NO_NOTA_K');

            $preparedItems = [];
            $seenItems = [];
            $customUnits = (bool) config('features.custom_units', false);
            $unitConfigurations = collect();
            if ($customUnits) {
                $unitIds = Barang::whereIn('id', collect($validated['items'])->pluck('barang_id'))
                    ->whereNotNull('id_satuan')->distinct()->pluck('id_satuan');
                $unitConfigurations = \App\Models\Satuan::whereIn('id', $unitIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
            }

            foreach ($validated['items'] as $index => $submittedItem) {
                $jenis = strtolower($submittedItem['jenis']);
                $duplicateKey = $submittedItem['barang_id'].':'.$jenis;

                if (isset($seenItems[$duplicateKey])) {
                    throw ValidationException::withMessages([
                        "items.{$index}.barang_id" => 'Barang dengan satuan yang sama tidak boleh dipilih dua kali.',
                    ]);
                }
                $seenItems[$duplicateKey] = true;

                $barang = Barang::query()
                    ->whereKey($submittedItem['barang_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                \App\Services\MasterDataUsage::requireActive($barang, "items.{$index}.barang_id");
                if ($customUnits) {
                    $barang->setLockedUnitConfiguration($unitConfigurations, "items.{$index}.jenis");
                    $barang->requireSelectableUnit($jenis, "items.{$index}.jenis");
                }

                $qty = (int) $submittedItem['qty'];
                $stockColumn = $this->stockColumnForUnit($jenis);
                $stockBefore = $this->stockSnapshot($barang);
                $available = (int) ($barang->{$stockColumn} ?? 0);
                $hargaJual = $barang->sellingPriceForUnit($jenis);

                if ($available < $qty) {
                    throw ValidationException::withMessages([
                        "items.{$index}.qty" => "Stok {$barang->nama_barang} ({$jenis}) hanya {$available}.",
                    ]);
                }

                $barang->{$stockColumn} = $available - $qty;
                $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
                $barang->save();

                $preparedItems[] = [
                    'barang_id' => $barang->id,
                    'nama_barang' => $barang->nama_barang,
                    'qty' => $qty,
                    'sisa_qty' => $qty,
                    'jenis' => $jenis,
                    'satuan' => $customUnits ? $barang->unitLabelForTransaction($jenis) : strtoupper($jenis),
                    'harga_jual' => $hargaJual,
                    'total_harga' => $qty * $hargaJual,
                    'stok_sebelum' => $stockBefore,
                    'stok_sesudah' => $this->stockSnapshot($barang),
                ];
                if ($customUnits) {
                    $preparedItems[array_key_last($preparedItems)]['custom_unit_snapshot'] = 'custom-v1';
                }
            }

            $now = now();
            $operationalCosts = $this->sanitizeOperationalCosts($validated['biaya_operasional'] ?? []);
            $record = TblBarangkeluar::create([
                'NO_NOTA_K' => ((int) $lastNumber) + 1,
                'KD_NOTA_K' => $validated['KD_NOTA_K'],
                'ID_WILAYAH' => $validated['ID_WILAYAH'],
                'ID_ADMIN' => auth()->id(),
                'ID_SUPIR' => $validated['ID_SUPIR'],
                'ID_SALES' => $validated['ID_SALES'],
                'ID_HELPER' => $validated['ID_HELPER'] ?? null,
                'CATATAN' => $validated['CATATAN'] ?? null,
                'TGL_TRANSAKSI' => $now->toDateString(),
                'WKT_TRANSAKSI' => $now->format('H:i:s'),
                'UANG_TITIPAN' => 0,
                'NO_PLAT' => trim($validated['NO_PLAT']),
                'CLOSING' => TblBarangkeluar::STATUS_BELUM_CLOSING,
                'INFO_BARANGKELUAR' => [],
                'BIAYA_OPERASIONAL' => $operationalCosts,
                'SISA_STOK' => [],
            ]);

            $operationalTotal = (int) collect($operationalCosts)->sum('harga');
            if ($operationalTotal > 0) {
                $record->operationalExpenseEntries()->create([
                    'user_id' => auth()->id(),
                    'nama_user' => auth()->user()->name,
                    'amount_before' => 0,
                    'amount_after' => $operationalTotal,
                    'amount_delta' => $operationalTotal,
                    'details' => [
                        'source' => 'barang_keluar_create',
                        'items' => $operationalCosts,
                    ],
                ]);
            }

            $itemSnapshots = [];
            foreach ($preparedItems as $preparedItem) {
                $line = $record->items()->create([
                    'KD_NOTA_K' => $record->KD_NOTA_K,
                    'ID_BARANG' => $preparedItem['barang_id'],
                    'QTY' => $preparedItem['qty'],
                    'SISA_QTY' => $preparedItem['sisa_qty'],
                    'JENIS' => $preparedItem['jenis'],
                    'NAMA_SATUAN' => $preparedItem['satuan'],
                    'INFO_BARANG' => $preparedItem,
                ]);

                $itemSnapshots[] = [
                    'item_id' => $line->id,
                    'barang_id' => $preparedItem['barang_id'],
                    'nama_barang' => $preparedItem['nama_barang'],
                    'qty' => $preparedItem['qty'],
                    'jenis' => $preparedItem['jenis'],
                    'satuan' => $preparedItem['satuan'],
                    'harga_jual' => $preparedItem['harga_jual'],
                    'total_harga' => $preparedItem['total_harga'],
                ];
            }

            $record->update([
                'INFO_BARANGKELUAR' => $itemSnapshots,
                'SISA_STOK' => collect($itemSnapshots)->map(function ($item) {
                    return [
                        'item_id' => $item['item_id'],
                        'barang_id' => $item['barang_id'],
                        'nama_barang' => $item['nama_barang'],
                        'qty' => $item['qty'],
                        'jenis' => $item['jenis'],
                    ];
                })->all(),
            ]);

            return $record;
        }, 3);

        return redirect()->route('tbl_barangkeluar.detail', $record->id)
            ->with('success', 'Data barang keluar tersimpan dan stok gudang telah dikurangi.');
    }

    public function detail($id)
    {
        $record = TblBarangkeluar::with([
            'wilayah',
            'supir',
            'sales',
            'helper',
            'items.barang.satuan',
            'kekuranganBarangs.items.barang',
            'kelebihanBarangs.items.barang',
            'returBarangs.items',
        ])->findOrFail($id);

        $displayItems = $this->displayItems($record);
        $reportedShortages = $record->kekuranganBarangs
            ->where('status', '!=', KekuranganBarang::STATUS_CANCELLED)
            ->flatMap->items
            ->groupBy('barang_keluar_item_id')
            ->map(fn ($items) => (int) $items->sum('shortage_qty'));
        $displayItems = $displayItems->map(function (array $item) use ($reportedShortages) {
            if ($item['item_id'] !== null) {
                $item['shortage_qty'] = (int) $reportedShortages->get((int) $item['item_id'], 0);
                $item['physical_qty'] = max(0, (int) $item['sisa_qty'] - $item['shortage_qty']);
            }

            return $item;
        });
        $kelebihanRows = $record->kelebihanBarangs
            ->flatMap(function ($kelebihan) {
                $items = $kelebihan->items->isNotEmpty()
                    ? $kelebihan->items->map(fn ($item) => [
                        'nama_barang' => $item->nama_barang,
                        'qty' => (int) $item->QTY,
                        'jenis' => strtoupper((string) $item->JENIS),
                    ])
                    : collect($kelebihan->INFO_KELEBIHANBARANG ?? []);

                if ($items->isEmpty()) {
                    return [[
                        'record' => $kelebihan,
                        'nama_barang' => '-',
                        'qty' => 0,
                        'jenis' => '-',
                        'status' => $kelebihan->status_label,
                        'status_badge' => $kelebihan->status_badge,
                    ]];
                }

                return $items->map(fn ($item) => [
                    'record' => $kelebihan,
                    'nama_barang' => $item['nama_barang'] ?? '-',
                    'qty' => (int) ($item['qty'] ?? 0),
                    'jenis' => strtoupper((string) ($item['jenis'] ?? '-')),
                    'status' => $kelebihan->status_label,
                    'status_badge' => $kelebihan->status_badge,
                ]);
            })
            ->values();

        return view('tbl-barangkeluar.detail', compact('record', 'displayItems', 'kelebihanRows'));
    }

    public function edit($id)
    {
        $record = TblBarangkeluar::with([
            'wilayah',
            'supir',
            'sales',
            'helper',
            'items.barang',
            'kekuranganBarangs.items',
            'kekuranganBarangs.processes',
        ])->findOrFail($id);

        if ((int) $record->CLOSING === TblBarangkeluar::STATUS_DIBATALKAN) {
            return redirect()->route('tbl_barangkeluar.detail', $record->id)
                ->withErrors(['barang_keluar' => 'Transaksi yang sudah dibatalkan tidak dapat diedit.']);
        }

        if ((int) $record->CLOSING === TblBarangkeluar::STATUS_SUDAH_CLOSING) {
            return redirect()->route('tbl_barangkeluar.detail', $record->id)
                ->withErrors(['barang_keluar' => 'Transaksi barang keluar yang sudah closing tidak dapat diedit.']);
        }

        if ($record->items->isEmpty()) {
            return redirect()->route('tbl_barangkeluar.detail', $record->id)
                ->withErrors(['barang_keluar' => 'Data barang keluar lama belum memiliki baris item yang bisa diedit.']);
        }

        $barangs = Barang::when(config('features.custom_units', false), fn ($query) => $query->with('satuan'))->orderBy('nama_barang')->get([
            'id',
            'nama_barang',
            'id_satuan',
            'qtystok',
            'stok_sub',
            'stok_super_sub',
        ]);

        return view(config('features.custom_units', false) ? 'tbl-barangkeluar.edit-custom' : 'tbl-barangkeluar.edit', compact('record', 'barangs'));
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.line_id' => 'nullable|integer|exists:tbl_keranjangbarangkeluar,id',
            'items.*.barang_id' => 'required|integer|exists:barangs,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.jenis' => 'required|string|in:dus,pack,pcs',
        ]);

        $record = DB::transaction(function () use ($id, $validated) {
            $record = TblBarangkeluar::query()->lockForUpdate()->findOrFail($id);

            if ((int) $record->CLOSING === TblBarangkeluar::STATUS_DIBATALKAN) {
                throw ValidationException::withMessages([
                    'barang_keluar' => 'Transaksi yang sudah dibatalkan tidak dapat diedit.',
                ]);
            }

            $isClosed = (int) $record->CLOSING === TblBarangkeluar::STATUS_SUDAH_CLOSING;
            if ($isClosed) {
                throw ValidationException::withMessages([
                    'barang_keluar' => 'Transaksi barang keluar yang sudah closing tidak dapat diedit.',
                ]);
            }

            $currentLines = $record->items()
                ->with('barang')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($currentLines->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Data barang keluar lama belum memiliki baris item yang bisa diedit.',
                ]);
            }

            $rows = collect($validated['items'])->values();
            $linesById = $currentLines->keyBy('id');
            $submittedExistingIds = $rows
                ->pluck('line_id')
                ->filter()
                ->map(fn ($lineId) => (int) $lineId)
                ->sort()
                ->values()
                ->all();
            $expectedExistingIds = $currentLines
                ->pluck('id')
                ->map(fn ($lineId) => (int) $lineId)
                ->sort()
                ->values()
                ->all();

            if ($submittedExistingIds !== $expectedExistingIds
                || count($submittedExistingIds) !== count(array_unique($submittedExistingIds))) {
                throw ValidationException::withMessages([
                    'items' => 'Semua barang lama harus tetap ada. Ubah QTY atau tambah barang baru.',
                ]);
            }

            $seen = [];
            foreach ($rows as $index => $row) {
                $unit = strtolower((string) $row['jenis']);
                $key = ((int) $row['barang_id']).':'.$unit;
                if (isset($seen[$key])) {
                    throw ValidationException::withMessages([
                        "items.{$index}.barang_id" => 'Barang dengan satuan yang sama tidak boleh dipilih dua kali.',
                    ]);
                }
                $seen[$key] = true;
            }

            $rowsByLine = $rows
                ->filter(fn ($row) => !empty($row['line_id']))
                ->keyBy(fn ($row) => (int) $row['line_id']);

            foreach ($currentLines as $line) {
                $row = $rowsByLine->get((int) $line->id);
                if (!$row) {
                    throw ValidationException::withMessages([
                        'items' => 'Salah satu barang lama tidak terkirim.',
                    ]);
                }

                $unit = strtolower((string) $line->JENIS);
                if ((int) $row['barang_id'] !== (int) $line->ID_BARANG
                    || strtolower((string) $row['jenis']) !== $unit) {
                    throw ValidationException::withMessages([
                        'items' => 'Nama barang dan satuan lama tidak dapat diganti. Tambahkan baris baru untuk barang lain.',
                    ]);
                }

                $barang = Barang::query()->whereKey($line->ID_BARANG)->lockForUpdate()->first();
                if (!$barang) {
                    throw ValidationException::withMessages([
                        'items' => "Master barang {$line->INFO_BARANG['nama_barang']} sudah tidak tersedia.",
                    ]);
                }

                $newQty = (int) $row['qty'];
                $oldQty = (int) $line->QTY;
                $oldSisa = (int) $line->SISA_QTY;
                $usedQty = max(0, $oldQty - $oldSisa);

                if ($newQty < max(1, $usedQty)) {
                    throw ValidationException::withMessages([
                        'items' => "QTY {$barang->nama_barang} tidak boleh lebih kecil dari jumlah terpakai/terjual {$usedQty}.",
                    ]);
                }

                $delta = $newQty - $oldQty;
                if ($delta !== 0) {
                    \App\Services\MasterDataUsage::requireActive($barang, 'items');
                }
                $newSisa = $oldSisa + $delta;
                if ($newSisa < 0) {
                    throw ValidationException::withMessages([
                        'items' => "QTY {$barang->nama_barang} tidak boleh lebih kecil dari jumlah terpakai/terjual {$usedQty}.",
                    ]);
                }

                if ($isClosed) {
                    $oldPhysical = $line->PHYSICAL_QTY === null ? $oldSisa : (int) $line->PHYSICAL_QTY;
                    $oldShortage = max(0, $oldSisa - $oldPhysical);
                    $retainedShortage = min($oldShortage, $newSisa);
                    $newPhysical = $newSisa - $retainedShortage;
                    $restoredShortage = $oldShortage - $retainedShortage;
                    if ($restoredShortage > 0) {
                        $this->addProductStockToWarehouse($barang, $unit, $restoredShortage);
                    }

                    $line->update([
                        'QTY' => $newQty,
                        'SISA_QTY' => $newSisa,
                        'PHYSICAL_QTY' => $newPhysical,
                        'RETURNED_AT' => $line->RETURNED_AT ?? now(),
                        'INFO_BARANG' => $this->routeLineInfo($barang, $newQty, $newSisa, $unit, data_get($line->INFO_BARANG, 'custom_unit_snapshot') === 'custom-v1' ? $line->NAMA_SATUAN : null, data_get($line->INFO_BARANG, 'custom_unit_snapshot') === 'custom-v1'),
                    ]);
                } else {
                    if ($delta > 0) {
                        $this->subtractProductStockFromWarehouse($barang, $unit, $delta);
                    } elseif ($delta < 0) {
                        $this->addProductStockToWarehouse($barang, $unit, abs($delta));
                    }

                    $line->update([
                        'QTY' => $newQty,
                        'SISA_QTY' => $newSisa,
                        'PHYSICAL_QTY' => null,
                        'RETURNED_AT' => null,
                        'INFO_BARANG' => $this->routeLineInfo($barang, $newQty, $newSisa, $unit, data_get($line->INFO_BARANG, 'custom_unit_snapshot') === 'custom-v1' ? $line->NAMA_SATUAN : null, data_get($line->INFO_BARANG, 'custom_unit_snapshot') === 'custom-v1'),
                    ]);
                }
            }

            $customUnits = (bool) config('features.custom_units', false);
            $newRows = $rows->filter(fn ($row) => empty($row['line_id']));
            if (!$customUnits) {
                $newRows = $newRows->values();
            }
            $unitConfigurations = collect();
            if ($customUnits) {
                $unitIds = Barang::whereIn('id', $newRows->pluck('barang_id'))->whereNotNull('id_satuan')->distinct()->pluck('id_satuan');
                $unitConfigurations = \App\Models\Satuan::whereIn('id', $unitIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
            }
            foreach ($newRows as $index => $row) {
                $unit = strtolower((string) $row['jenis']);
                $qty = (int) $row['qty'];
                $barang = Barang::query()
                    ->whereKey((int) $row['barang_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                \App\Services\MasterDataUsage::requireActive($barang, 'items');
                if ($customUnits) {
                    $barang->setLockedUnitConfiguration($unitConfigurations, "items.{$index}.jenis");
                    $barang->requireSelectableUnit($unit, "items.{$index}.jenis");
                }
                $unitLabel = $customUnits ? $barang->unitLabelForTransaction($unit) : strtoupper($unit);
                if (!$isClosed) {
                    $this->subtractProductStockFromWarehouse($barang, $unit, $qty);
                }

                $record->items()->create([
                    'KD_NOTA_K' => $record->KD_NOTA_K,
                    'ID_BARANG' => $barang->id,
                    'QTY' => $qty,
                    'SISA_QTY' => $qty,
                    'PHYSICAL_QTY' => $isClosed ? $qty : null,
                    'JENIS' => $unit,
                    'NAMA_SATUAN' => $unitLabel,
                    'INFO_BARANG' => $this->routeLineInfo($barang, $qty, $qty, $unit, $unitLabel, $customUnits),
                    'RETURNED_AT' => $isClosed ? now() : null,
                ]);
            }

            $lines = $record->items()
                ->with('barang')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $record->update([
                'INFO_BARANGKELUAR' => $this->outgoingItemSnapshots($lines),
                'SISA_STOK' => $this->remainingSnapshots($lines),
            ]);

            if ($isClosed) {
                $this->syncShortageAfterRemainingStockEdit(
                    $record,
                    $this->shortagesFromLines($lines)
                );
            }

            return $record->fresh();
        }, 3);

        return redirect()->route('tbl_barangkeluar.detail', $record->id)
            ->with('success', 'Barang keluar berhasil diperbarui.');
    }

    public function batalkan($id)
    {
        DB::transaction(function () use ($id) {
            $record = TblBarangkeluar::query()->lockForUpdate()->findOrFail($id);

            if ((int) $record->CLOSING === TblBarangkeluar::STATUS_DIBATALKAN) {
                return;
            }

            if ($record->penjualanSales()->where('sts_batal', false)->exists()) {
                throw ValidationException::withMessages([
                    'barang_keluar' => 'Barang keluar memiliki penjualan sales aktif. Batalkan penjualannya terlebih dahulu.',
                ]);
            }

            $shortages = $record->kekuranganBarangs()->with('processes')->lockForUpdate()->get();
            if ($shortages->contains(fn ($shortage) => $shortage->processes
                ->contains(fn ($process) => $process->status === KekuranganBarangProcess::STATUS_ACTIVE))) {
                throw ValidationException::withMessages([
                    'barang_keluar' => 'Barang keluar memiliki proses kekurangan aktif. Batalkan proses tersebut terlebih dahulu.',
                ]);
            }

            $wasClosed = (int) $record->CLOSING === TblBarangkeluar::STATUS_SUDAH_CLOSING;
            $lines = $record->items()->orderBy('id')->lockForUpdate()->get();

            foreach ($lines as $line) {
                $restoreQty = $wasClosed
                    ? max(0, (int) $line->QTY - (int) ($line->PHYSICAL_QTY ?? $line->SISA_QTY))
                    : (int) $line->QTY;

                $this->addStockToWarehouse($line, $restoreQty);
                $line->update([
                    'SISA_QTY' => (int) $line->QTY,
                    'PHYSICAL_QTY' => (int) $line->QTY,
                    'RETURNED_AT' => now(),
                ]);
            }

            foreach ($shortages as $shortage) {
                $shortage->update([
                    'status' => KekuranganBarang::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancelled_by' => auth()->id(),
                ]);
            }

            $remainingStock = $lines->isEmpty()
                ? ($record->SISA_STOK ?: collect($record->INFO_BARANGKELUAR ?? [])->map(function ($item, $index) {
                    return [
                        'legacy_index' => $index,
                        'barang_id' => $item['barang_id'] ?? null,
                        'nama_barang' => $item['nama_barang'] ?? '-',
                        'qty' => (int) ($item['qty'] ?? 0),
                        'jenis' => strtolower((string) ($item['jenis'] ?? 'dus')),
                    ];
                })->all())
                : $this->remainingSnapshots($lines, true);

            $record->update([
                'CLOSING' => TblBarangkeluar::STATUS_DIBATALKAN,
                'SISA_STOK' => $remainingStock,
                'CANCELLED_AT' => now(),
                'CANCELLED_BY' => auth()->id(),
            ]);
        }, 3);

        return redirect()->route('tbl_barangkeluar.detail', $id)
            ->with('success', 'Transaksi dibatalkan dan stok yang terkait telah dikembalikan.');
    }

    public function closing(Request $request, $id)
    {
        $remainingPayload = $this->validateRemainingPayload($request);

        $result = DB::transaction(function () use ($id, $remainingPayload) {
            $record = TblBarangkeluar::query()->lockForUpdate()->findOrFail($id);

            if ((int) $record->CLOSING === TblBarangkeluar::STATUS_DIBATALKAN) {
                throw ValidationException::withMessages([
                    'closing' => 'Transaksi yang dibatalkan tidak dapat di-closing.',
                ]);
            }
            if ((int) $record->CLOSING === TblBarangkeluar::STATUS_SUDAH_CLOSING) {
                throw ValidationException::withMessages([
                    'closing' => 'Transaksi ini sudah di-closing.',
                ]);
            }

            $reconciliation = $this->syncPhysicalQuantities($record, $remainingPayload, true);
            $lines = $record->items()->orderBy('id')->lockForUpdate()->get();

            foreach ($lines as $line) {
                $this->addStockToWarehouse($line, (int) ($line->PHYSICAL_QTY ?? 0));
                $line->update(['RETURNED_AT' => now()]);
            }

            $returnedReturQty = $this->returnUnsoldReturItemsToWarehouse($record);

            $record->update([
                'CLOSING' => TblBarangkeluar::STATUS_SUDAH_CLOSING,
                'SISA_STOK' => $reconciliation['snapshots'],
                'CLOSED_AT' => now(),
                'CLOSED_BY' => auth()->id(),
            ]);

            return [
                'shortage_count' => $record->kekuranganBarangs()
                    ->where('status', '!=', KekuranganBarang::STATUS_CANCELLED)
                    ->count(),
                'returned_retur_qty' => $returnedReturQty,
            ];
        }, 3);

        $returMessage = $result['returned_retur_qty'] > 0
            ? " {$result['returned_retur_qty']} barang retur yang tidak terjual juga dikembalikan ke master barang."
            : '';

        return redirect()->route('tbl_barangkeluar.detail', $id)
            ->with('success', "Closing berhasil. Sisa barang setelah dikurangi seluruh Kekurangan dikembalikan ke gudang.{$returMessage}");
    }

    public function updateSisaStok(Request $request, $id)
    {
        $remainingPayload = $this->validateRemainingPayload($request);

        DB::transaction(function () use ($id, $remainingPayload) {
            $record = TblBarangkeluar::query()->lockForUpdate()->findOrFail($id);

            if ((int) $record->CLOSING === TblBarangkeluar::STATUS_DIBATALKAN) {
                throw ValidationException::withMessages([
                    'sisa_stok' => 'Sisa stok tidak dapat diubah untuk transaksi yang sudah dibatalkan.',
                ]);
            }

            $isClosed = (int) $record->CLOSING === TblBarangkeluar::STATUS_SUDAH_CLOSING;
            if ($isClosed) {
                throw ValidationException::withMessages([
                    'sisa_stok' => 'Sisa stok tidak dapat diubah setelah transaksi barang keluar sudah closing.',
                ]);
            }

            $reconciliation = $this->syncPhysicalQuantities($record, $remainingPayload);

            $record->update([
                'SISA_STOK' => $reconciliation['snapshots'],
            ]);
        }, 3);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Sisa stok berhasil disimpan.',
            ]);
        }

        return redirect()->route('tbl_barangkeluar.detail', $id)
            ->with('success', 'Sisa stok berhasil disimpan.');
    }

    public function searchBarang(Request $request)
    {
        $term = trim((string) $request->get('term', ''));
        $customUnits = (bool) config('features.custom_units', false);

        $barangs = Barang::active()
            ->when($customUnits, fn ($query) => $query->with('satuan'))
            ->when($term !== '', function ($query) use ($term) {
                $query->where('nama_barang', 'like', "%{$term}%");
            })
            ->orderBy('nama_barang')
            ->limit(20)
            ->get(array_merge([
                'id',
                'nama_barang',
                'qtystok',
                'stok_sub',
                'stok_super_sub',
            ], $customUnits ? ['id_satuan'] : []));

        return response()->json($barangs->map(function (Barang $barang) use ($customUnits) {
            $option = [
                'id' => $barang->id,
                'text' => $barang->nama_barang,
                'nama_barang' => $barang->nama_barang,
                'stocks' => $this->stockSnapshot($barang),
            ];
            if ($customUnits) {
                $option['unit_options'] = $barang->unitOptions();
            }
            return $option;
        })->values());
    }

    private function generateKodeNota(): string
    {
        $prefix = 'BK-PMD/'.now()->format('my').'-';
        $lastCode = TblBarangkeluar::where('KD_NOTA_K', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('KD_NOTA_K');

        $nextNumber = 1;
        if ($lastCode && preg_match('/(\d+)$/', $lastCode, $matches)) {
            $nextNumber = (int) $matches[1] + 1;
        }

        return $prefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    private function sanitizeOperationalCosts(array $rows): array
    {
        return collect($rows)
            ->filter(function ($row) {
                return trim((string) ($row['komponen'] ?? '')) !== ''
                    || (int) ($row['harga'] ?? 0) > 0;
            })
            ->map(function ($row) {
                return [
                    'komponen' => trim((string) ($row['komponen'] ?? '')),
                    'harga' => max(0, (int) ($row['harga'] ?? 0)),
                ];
            })
            ->values()
            ->all();
    }

    private function validateRemainingPayload(Request $request): array
    {
        if (is_string($request->input('sisa_stok'))) {
            $decoded = json_decode($request->input('sisa_stok'), true);
            $request->merge(['sisa_stok' => is_array($decoded) ? $decoded : null]);
        }

        $validated = $request->validate([
            'sisa_stok' => 'required|array|min:1',
            'sisa_stok.*.item_id' => 'nullable|integer|min:1',
            'sisa_stok.*.legacy_index' => 'nullable|integer|min:0',
            'sisa_stok.*.qty' => 'required|integer|min:0',
        ]);

        return $validated['sisa_stok'];
    }

    private function syncPhysicalQuantities(TblBarangkeluar $record, array $payload, bool $subtractRecordedShortages = false): array
    {
        $lines = $record->items()->with('barang')->orderBy('id')->lockForUpdate()->get();

        if ($lines->isEmpty()) {
            return [
                'snapshots' => $this->sanitizeLegacyRemainingStock($record, $payload),
                'shortages' => [],
            ];
        }

        $payloadById = collect($payload)->keyBy(function ($item) {
            return (string) ($item['item_id'] ?? '');
        });

        if ($payloadById->count() !== $lines->count()) {
            throw ValidationException::withMessages([
                'sisa_stok' => 'Semua baris barang harus memiliki jumlah sisa yang valid.',
            ]);
        }

        $snapshots = [];
        $shortages = [];
        $stockAdjustments = [];

        foreach ($lines as $line) {
            $submitted = $payloadById->get((string) $line->id);
            if (! $submitted) {
                throw ValidationException::withMessages([
                    'sisa_stok' => 'Baris barang keluar tidak sesuai dengan transaksi.',
                ]);
            }

            $expectedQty = (int) $line->SISA_QTY;
            $physicalQty = $subtractRecordedShortages
                ? max(0, $expectedQty - $this->recordedShortageQtyForLine($line->id))
                : (int) $submitted['qty'];
            $previousPhysicalQty = $line->PHYSICAL_QTY === null
                ? null
                : (int) $line->PHYSICAL_QTY;

            if ($physicalQty > $expectedQty) {
                throw ValidationException::withMessages([
                    'sisa_stok' => "Stok fisik {$line->NAMA_SATUAN} tidak boleh melebihi sisa sistem {$expectedQty}. Catat selisih lebih melalui Kelebihan Barang.",
                ]);
            }

            $line->update(['PHYSICAL_QTY' => $physicalQty]);
            $stockAdjustments[] = [
                'line' => $line,
                'previous_physical_qty' => $previousPhysicalQty,
                'physical_qty' => $physicalQty,
            ];

            $info = $line->INFO_BARANG ?? [];
            $snapshot = [
                'item_id' => $line->id,
                'barang_id' => $line->ID_BARANG,
                'nama_barang' => $line->barang?->nama_barang ?? ($info['nama_barang'] ?? '-'),
                'qty' => $physicalQty,
                'expected_qty' => $expectedQty,
                'shortage_qty' => max(0, $expectedQty - $physicalQty),
                'jenis' => strtolower($line->JENIS),
            ];
            $snapshots[] = $snapshot;

            if ($snapshot['shortage_qty'] > 0) {
                $shortages[] = [
                    'line' => $line,
                    'expected_qty' => $expectedQty,
                    'physical_qty' => $physicalQty,
                    'shortage_qty' => $snapshot['shortage_qty'],
                ];
            }
        }

        return [
            'snapshots' => $snapshots,
            'shortages' => $shortages,
            'stock_adjustments' => $stockAdjustments,
        ];
    }

    private function recordedShortageQtyForLine(int $routeItemId): int
    {
        return (int) KekuranganBarangItem::query()
            ->where('barang_keluar_item_id', $routeItemId)
            ->whereHas('kekuranganBarang', fn ($query) => $query
                ->where('status', '!=', KekuranganBarang::STATUS_CANCELLED))
            ->sum('shortage_qty');
    }

    private function syncClosedRouteAfterRemainingStockEdit(TblBarangkeluar $record, array $reconciliation): void
    {
        foreach ($reconciliation['stock_adjustments'] ?? [] as $adjustment) {
            /** @var TblBarangkeluarItem $line */
            $line = $adjustment['line'];
            $previousPhysicalQty = $adjustment['previous_physical_qty'] === null
                ? 0
                : (int) $adjustment['previous_physical_qty'];
            $physicalQty = (int) $adjustment['physical_qty'];
            $delta = $physicalQty - $previousPhysicalQty;

            if ($delta > 0) {
                $this->addStockToWarehouse($line, $delta);
            } elseif ($delta < 0) {
                $this->subtractStockFromWarehouse($line, abs($delta));
            }

            if (!$line->RETURNED_AT) {
                $line->update(['RETURNED_AT' => now()]);
            }
        }

        $this->syncShortageAfterRemainingStockEdit(
            $record,
            $reconciliation['shortages'] ?? []
        );
    }

    private function syncShortageAfterRemainingStockEdit(TblBarangkeluar $record, array $shortages): ?KekuranganBarang
    {
        $shortagesByLine = collect($shortages)->keyBy(
            fn ($shortage) => (int) $shortage['line']->id
        );

        $header = $record->kekuranganBarang()->lockForUpdate()->first();
        if (!$header) {
            return $this->createShortageFromReconciliation($record, $shortages);
        }

        if ($header->processes()->where('status', KekuranganBarangProcess::STATUS_ACTIVE)->exists()
            || $header->items()->where('resolved_qty', '>', 0)->exists()) {
            throw ValidationException::withMessages([
                'sisa_stok' => 'Kekurangan Barang dari transaksi ini sudah diproses. Batalkan proses kekurangan terlebih dahulu sebelum mengubah sisa stok.',
            ]);
        }

        $itemsByLine = $header->items()->lockForUpdate()->get()->keyBy('barang_keluar_item_id');
        foreach ($shortagesByLine as $lineId => $shortage) {
            /** @var TblBarangkeluarItem $line */
            $line = $shortage['line'];
            $info = $line->INFO_BARANG ?? [];
            $item = $itemsByLine->get($lineId);
            $payload = [
                'barang_id' => $line->ID_BARANG,
                'expected_qty' => $shortage['expected_qty'],
                'physical_qty' => $shortage['physical_qty'],
                'shortage_qty' => $shortage['shortage_qty'],
                'resolved_qty' => 0,
                'jenis' => strtolower($line->JENIS),
                'nama_satuan' => $line->NAMA_SATUAN,
                'info_barang' => [
                    'nama_barang' => $line->barang?->nama_barang
                        ?? ($info['nama_barang'] ?? '-'),
                    'harga_jual' => is_numeric(data_get($info, 'harga_jual'))
                        ? max(0, (int) data_get($info, 'harga_jual'))
                        : ($line->barang?->sellingPriceForUnit((string) $line->JENIS) ?? 0),
                ],
            ];

            if ($item) {
                $item->update($payload);
            } else {
                $header->items()->create($payload + [
                    'barang_keluar_item_id' => $line->id,
                ]);
            }
        }

        foreach ($itemsByLine as $lineId => $item) {
            if ($shortagesByLine->has($lineId)) {
                continue;
            }

            $line = $item->barangKeluarItem()->lockForUpdate()->first();
            $item->update([
                'expected_qty' => $line ? (int) $line->SISA_QTY : (int) $item->expected_qty,
                'physical_qty' => $line ? (int) $line->SISA_QTY : (int) $item->expected_qty,
                'shortage_qty' => 0,
                'resolved_qty' => 0,
            ]);
        }

        $this->refreshShortageStatus($header);

        return $header;
    }

    private function refreshShortageStatus(KekuranganBarang $header): void
    {
        $items = $header->items()->lockForUpdate()->get();
        $resolved = (int) $items->sum('resolved_qty');
        $hasRemaining = $items->contains(fn ($item) => $item->remainingQuantity() > 0);

        $header->update([
            'status' => $hasRemaining
                ? ($resolved > 0 ? KekuranganBarang::STATUS_PARTIAL : KekuranganBarang::STATUS_OPEN)
                : KekuranganBarang::STATUS_RESOLVED,
            'resolved_at' => $hasRemaining ? null : now(),
        ]);
    }

    private function ensureClosedRouteItemsCanBeEdited(TblBarangkeluar $record): void
    {
        $header = $record->kekuranganBarang()->lockForUpdate()->first();
        if (!$header) {
            return;
        }

        if ($header->processes()->where('status', KekuranganBarangProcess::STATUS_ACTIVE)->exists()
            || $header->items()->where('resolved_qty', '>', 0)->exists()) {
            throw ValidationException::withMessages([
                'items' => 'Kekurangan Barang dari transaksi ini sudah diproses. Batalkan proses kekurangan terlebih dahulu sebelum mengedit barang keluar.',
            ]);
        }
    }

    private function shortagesFromLines(Collection $lines): array
    {
        $shortages = [];

        foreach ($lines as $line) {
            /** @var TblBarangkeluarItem $line */
            if ($line->PHYSICAL_QTY === null) {
                continue;
            }

            $shortageQty = max(0, (int) $line->SISA_QTY - (int) $line->PHYSICAL_QTY);
            if ($shortageQty <= 0) {
                continue;
            }

            $shortages[] = [
                'line' => $line,
                'expected_qty' => (int) $line->SISA_QTY,
                'physical_qty' => (int) $line->PHYSICAL_QTY,
                'shortage_qty' => $shortageQty,
            ];
        }

        return $shortages;
    }

    private function createShortageFromReconciliation(TblBarangkeluar $record, array $shortages): ?KekuranganBarang
    {
        if (empty($shortages)) {
            return null;
        }

        $existing = $record->kekuranganBarang()->first();
        if ($existing) {
            return $existing;
        }

        $prefix = 'KB-PMD/'.now()->format('my').'-';
        $lastCode = KekuranganBarang::where('kode_kekurangan', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('kode_kekurangan');
        $lastNumber = $lastCode ? (int) Str::afterLast($lastCode, '-') : 0;
        $code = $prefix.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);

        $record->loadMissing(['wilayah', 'supir', 'sales', 'helper']);
        $header = KekuranganBarang::create([
            'kode_kekurangan' => $code,
            'barang_keluar_id' => $record->id,
            'kd_nota_k' => $record->KD_NOTA_K,
            'user_id' => auth()->id(),
            'tanggal_rekonsiliasi' => now(),
            'status' => KekuranganBarang::STATUS_OPEN,
            'info_kekurangan' => [
                'source' => 'closing',
                'warehouse_adjusted' => false,
                'wilayah' => $record->wilayah?->nama_wilayah,
                'sales' => $record->sales?->nama_karyawan,
                'supir' => $record->supir?->nama_karyawan,
                'helper' => $record->helper?->nama_karyawan,
                'no_plat' => $record->NO_PLAT,
            ],
        ]);

        foreach ($shortages as $shortage) {
            /** @var TblBarangkeluarItem $line */
            $line = $shortage['line'];
            $info = $line->INFO_BARANG ?? [];
            $header->items()->create([
                'barang_keluar_item_id' => $line->id,
                'barang_id' => $line->ID_BARANG,
                'expected_qty' => $shortage['expected_qty'],
                'physical_qty' => $shortage['physical_qty'],
                'shortage_qty' => $shortage['shortage_qty'],
                'resolved_qty' => 0,
                'jenis' => strtolower($line->JENIS),
                'nama_satuan' => $line->NAMA_SATUAN,
                'info_barang' => [
                    'nama_barang' => $line->barang?->nama_barang
                        ?? ($info['nama_barang'] ?? '-'),
                    'harga_jual' => is_numeric(data_get($info, 'harga_jual'))
                        ? max(0, (int) data_get($info, 'harga_jual'))
                        : ($line->barang?->sellingPriceForUnit((string) $line->JENIS) ?? 0),
                ],
            ]);
        }

        return $header;
    }

    private function sanitizeLegacyRemainingStock(TblBarangkeluar $record, array $payload): array
    {
        $legacyItems = collect($record->INFO_BARANGKELUAR ?? [])->values();
        $payloadByIndex = collect($payload)->keyBy(function ($item) {
            return (string) ($item['legacy_index'] ?? '');
        });

        if ($legacyItems->isEmpty() || $payloadByIndex->count() !== $legacyItems->count()) {
            throw ValidationException::withMessages([
                'sisa_stok' => 'Data barang lama tidak lengkap.',
            ]);
        }

        return $legacyItems->map(function ($item, $index) use ($payloadByIndex) {
            $submitted = $payloadByIndex->get((string) $index);
            if (! $submitted) {
                throw ValidationException::withMessages([
                    'sisa_stok' => 'Baris barang lama tidak sesuai dengan transaksi.',
                ]);
            }

            $qty = (int) $submitted['qty'];
            $maximum = (int) ($item['qty'] ?? 0);
            if ($qty > $maximum) {
                throw ValidationException::withMessages([
                    'sisa_stok' => 'Sisa barang tidak boleh melebihi jumlah keluar.',
                ]);
            }

            return [
                'legacy_index' => $index,
                'barang_id' => $item['barang_id'] ?? null,
                'nama_barang' => $item['nama_barang'] ?? '-',
                'qty' => $qty,
                'jenis' => strtolower((string) ($item['jenis'] ?? 'dus')),
            ];
        })->all();
    }

    private function remainingSnapshots(Collection $lines, bool $useOriginalQuantity = false): array
    {
        return $lines->map(function (TblBarangkeluarItem $line) use ($useOriginalQuantity) {
            $info = $line->INFO_BARANG ?? [];

            return [
                'item_id' => $line->id,
                'barang_id' => $line->ID_BARANG,
                'nama_barang' => $line->barang->nama_barang ?? $info['nama_barang'] ?? '-',
                'qty' => $useOriginalQuantity ? (int) $line->QTY : (int) $line->SISA_QTY,
                'physical_qty' => $useOriginalQuantity
                    ? (int) $line->QTY
                    : ($line->PHYSICAL_QTY === null ? null : (int) $line->PHYSICAL_QTY),
                'jenis' => strtolower($line->JENIS),
            ];
        })->values()->all();
    }

    private function outgoingItemSnapshots(Collection $lines): array
    {
        return $lines->map(function (TblBarangkeluarItem $line) {
            $info = $line->INFO_BARANG ?? [];
            $unit = strtolower((string) $line->JENIS);
            $unitPrice = array_key_exists('harga_jual', $info)
                ? (int) $info['harga_jual']
                : (int) ($line->barang?->sellingPriceForUnit($unit) ?? 0);

            return [
                'item_id' => $line->id,
                'barang_id' => $line->ID_BARANG,
                'nama_barang' => $line->barang?->nama_barang ?? ($info['nama_barang'] ?? '-'),
                'qty' => (int) $line->QTY,
                'jenis' => $unit,
                'satuan' => $line->NAMA_SATUAN ?: strtoupper($unit),
                'harga_jual' => $unitPrice,
                'total_harga' => (int) $line->QTY * $unitPrice,
            ];
        })->values()->all();
    }

    private function routeLineInfo(Barang $barang, int $qty, int $sisaQty, string $unit, ?string $unitLabel = null, bool $customSnapshot = false): array
    {
        $unit = strtolower($unit);
        $unitPrice = $barang->sellingPriceForUnit($unit);

        return [
            'barang_id' => $barang->id,
            'nama_barang' => $barang->nama_barang,
            'qty' => $qty,
            'sisa_qty' => $sisaQty,
            'jenis' => $unit,
            'satuan' => $unitLabel ?: strtoupper($unit),
            'harga_jual' => $unitPrice,
            'total_harga' => $qty * $unitPrice,
            'stok_sesudah' => $this->stockSnapshot($barang),
        ] + ($customSnapshot ? ['custom_unit_snapshot' => 'custom-v1'] : []);
    }

    private function displayItems(TblBarangkeluar $record): Collection
    {
        if ($record->items->isNotEmpty()) {
            return $record->items->map(function (TblBarangkeluarItem $line) {
                $info = $line->INFO_BARANG ?? [];
                $unit = strtolower($line->JENIS);
                $unitPrice = array_key_exists('harga_jual', $info)
                    ? (int) $info['harga_jual']
                    : (int) ($line->barang?->sellingPriceForUnit($unit) ?? 0);

                return [
                    'item_id' => $line->id,
                    'legacy_index' => null,
                    'barang_id' => $line->ID_BARANG,
                    'nama_barang' => $line->barang->nama_barang ?? $info['nama_barang'] ?? '-',
                    'qty' => (int) $line->QTY,
                    'sisa_qty' => (int) $line->SISA_QTY,
                    'physical_qty' => $line->PHYSICAL_QTY === null ? null : (int) $line->PHYSICAL_QTY,
                    'shortage_qty' => $line->PHYSICAL_QTY === null
                        ? 0
                        : max(0, (int) $line->SISA_QTY - (int) $line->PHYSICAL_QTY),
                    'jenis' => $unit,
                    'satuan' => $line->NAMA_SATUAN,
                    'harga_jual' => $unitPrice,
                    'total_harga' => array_key_exists('total_harga', $info)
                        ? (int) $info['total_harga']
                        : (int) $line->QTY * $unitPrice,
                    'total_harga_modal' => (int) ($line->barang?->modalTotalForUnit($unit, (int) $line->QTY) ?? 0),
                ];
            })->values();
        }

        $savedRemaining = collect($record->SISA_STOK ?? [])->values();
        $legacyItems = collect($record->INFO_BARANGKELUAR ?? [])->values();
        $legacyProducts = Barang::query()
            ->with('satuan')
            ->whereIn('id', $legacyItems->pluck('barang_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        return $legacyItems->map(function ($item, $index) use ($savedRemaining, $legacyProducts) {
            $unit = strtolower((string) ($item['jenis'] ?? 'dus'));
            $product = $legacyProducts->get((int) ($item['barang_id'] ?? 0));
            $unitPrice = array_key_exists('harga_jual', $item)
                ? (int) $item['harga_jual']
                : (int) ($product?->sellingPriceForUnit($unit) ?? 0);

            return [
                'item_id' => null,
                'legacy_index' => $index,
                'barang_id' => $item['barang_id'] ?? null,
                'nama_barang' => $item['nama_barang'] ?? '-',
                'qty' => (int) ($item['qty'] ?? 0),
                'sisa_qty' => (int) ($savedRemaining[$index]['qty'] ?? $item['qty'] ?? 0),
                'physical_qty' => isset($savedRemaining[$index]['qty'])
                    ? (int) $savedRemaining[$index]['qty']
                    : null,
                'shortage_qty' => 0,
                'jenis' => $unit,
                'satuan' => strtoupper($unit),
                'harga_jual' => $unitPrice,
                'total_harga' => array_key_exists('total_harga', $item)
                    ? (int) $item['total_harga']
                    : (int) ($item['qty'] ?? 0) * $unitPrice,
                'total_harga_modal' => (int) ($product?->modalTotalForUnit($unit, (int) ($item['qty'] ?? 0)) ?? 0),
            ];
        });
    }

    private function addStockToWarehouse(TblBarangkeluarItem $line, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        if (! $line->ID_BARANG) {
            throw ValidationException::withMessages([
                'sisa_stok' => 'Master barang sudah tidak tersedia; stok tidak dapat dikembalikan.',
            ]);
        }

        $barang = Barang::query()->whereKey($line->ID_BARANG)->lockForUpdate()->first();
        if (! $barang) {
            throw ValidationException::withMessages([
                'sisa_stok' => 'Master barang sudah tidak tersedia; stok tidak dapat dikembalikan.',
            ]);
        }

        $this->addProductStockToWarehouse($barang, $line->JENIS, $qty);
    }

    private function subtractStockFromWarehouse(TblBarangkeluarItem $line, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        if (! $line->ID_BARANG) {
            throw ValidationException::withMessages([
                'items' => 'Master barang sudah tidak tersedia; stok tidak dapat dikurangi.',
            ]);
        }

        $barang = Barang::query()->whereKey($line->ID_BARANG)->lockForUpdate()->first();
        if (! $barang) {
            throw ValidationException::withMessages([
                'items' => 'Master barang sudah tidak tersedia; stok tidak dapat dikurangi.',
            ]);
        }

        $this->subtractProductStockFromWarehouse($barang, $line->JENIS, $qty, true);
    }

    private function addProductStockToWarehouse(Barang $barang, string $unit, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        $stockColumn = $this->stockColumnForUnit($unit);
        $barang->{$stockColumn} = (int) ($barang->{$stockColumn} ?? 0) + $qty;
        $barang->normalizeCustomTwoUnitStock();
        $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
        $barang->save();
    }

    private function subtractProductStockFromWarehouse(Barang $barang, string $unit, int $qty, bool $forReversal = false): void
    {
        if ($qty <= 0) {
            return;
        }

        $stockColumn = $this->stockColumnForUnit($unit);
        if ($forReversal) {
            $barang->restoreCustomUnitForReversal($unit, $qty);
        }
        if ((int) ($barang->{$stockColumn} ?? 0) < $qty) {
            throw ValidationException::withMessages([
                'items' => "Stok {$barang->nama_barang} ({$unit}) hanya {$barang->{$stockColumn}}.",
            ]);
        }

        $barang->{$stockColumn} = (int) $barang->{$stockColumn} - $qty;
        $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
        $barang->save();
    }

    private function returnUnsoldReturItemsToWarehouse(TblBarangkeluar $route): int
    {
        $items = ReturBarangProcessItem::query()
            ->whereHas('process', function ($process) use ($route) {
                $process
                    ->where('process_type', ReturBarangProcess::TYPE_RESALE)
                    ->where('status', ReturBarangProcess::STATUS_ACTIVE)
                    ->where('metode_finansial', 'menunggu_penjualan_sales')
                    ->whereHas('returBarang', fn ($retur) => $retur->where(
                        'barang_keluar_id',
                        $route->id
                    ));
            })
            ->whereRaw('qty_terjual + qty_dikembalikan < qty')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $totalReturned = 0;
        foreach ($items as $item) {
            $remaining = max(
                0,
                (int) $item->qty
                    - (int) $item->qty_terjual
                    - (int) $item->qty_dikembalikan
            );
            if ($remaining === 0) {
                continue;
            }

            $barang = $item->barang_id
                ? Barang::query()->whereKey($item->barang_id)->lockForUpdate()->first()
                : null;
            if (! $barang) {
                throw ValidationException::withMessages([
                    'closing' => "Master barang {$item->nama_barang} sudah tidak tersedia; barang retur tidak dapat dikembalikan.",
                ]);
            }

            $stockColumn = $this->stockColumnForUnit($item->jenis);
            $barang->{$stockColumn} = (int) ($barang->{$stockColumn} ?? 0) + $remaining;
            $barang->normalizeCustomTwoUnitStock();
            $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
            $barang->save();

            $item->update([
                'qty_dikembalikan' => (int) $item->qty_dikembalikan + $remaining,
            ]);
            $totalReturned += $remaining;
        }

        return $totalReturned;
    }

    private function stockColumnForUnit(string $unit): string
    {
        return match (strtolower($unit)) {
            'dus' => 'qtystok',
            'pack' => 'stok_sub',
            'pcs' => 'stok_super_sub',
            default => throw ValidationException::withMessages([
                'items' => 'Satuan barang tidak valid.',
            ]),
        };
    }

    private function stockSnapshot(Barang $barang): array
    {
        return [
            'dus' => (int) $barang->qtystok,
            'pack' => (int) ($barang->stok_sub ?? 0),
            'pcs' => (int) ($barang->stok_super_sub ?? 0),
        ];
    }
}
