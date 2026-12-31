<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\Distributor;
use App\Models\Outlet;
use App\Models\ReturBarang;
use App\Models\ReturBarangProcess;
use App\Models\ReturBarangProcessItem;
use App\Models\ReturStock;
use App\Models\TblBarangkeluar;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReturBarangController extends Controller
{
    public function partyOptions(Request $request)
    {
        $source = $request->input('source');
        $permission = match ($source) {
            'kantor' => 'retur_kantor', 'sales' => 'retur_barang_keluar', 'distributor' => 'retur_distributor', default => null,
        };
        abort_unless($permission, 404);
        abort_unless($request->user()->canAccessPage($permission), 403);
        if ($source === 'distributor') {
            return \App\Queries\SelectOptions::respond($request, Distributor::query(), 'nama_distributor', ['id', 'nama_distributor']);
        }

        $outlets = Outlet::active();
        if ($source === ReturBarang::SOURCE_SALES) {
            $route = TblBarangkeluar::query()->where('CLOSING', \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING)
                ->find((int) $request->input('barang_keluar_id'));
            $route ? $outlets->where('id_wilayah', $route->ID_WILAYAH) : $outlets->whereRaw('1 = 0');
        }

        return \App\Queries\SelectOptions::respond($request, $outlets, 'nama_outlet', ['id', 'nama_outlet']);
    }

    public function routeOptions(Request $request)
    {
        abort_unless($request->user()->canAccessPage('retur_barang_keluar'), 403);

        $routes = \App\Models\TblBarangkeluar::query()
            ->with(['wilayah', 'sales'])
            ->where('CLOSING', \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING);

        return \App\Queries\SelectOptions::respond($request, $routes, 'KD_NOTA_K',
            ['id', 'KD_NOTA_K', 'ID_WILAYAH'], fn ($route) => [
                'id' => (string) $route->id,
                'text' => $route->KD_NOTA_K.' | '.($route->sales?->nama_karyawan ?? '-').' | '.($route->wilayah?->nama_wilayah ?? '-'),
                'wilayah_id' => $route->ID_WILAYAH,
            ]);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'source_type' => 'nullable|in:kantor,sales,distributor,main_stock',
            'status' => 'nullable|in:received,partial,completed',
            'potong_status' => 'nullable|in:belum,sebagian,selesai',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $query = ReturBarang::with(['outlet', 'items.stock', 'barangKeluar', 'penjualanSales.barangKeluar',
            'processes' => fn ($process) => $process->where('process_type', ReturBarangProcess::TYPE_DISTRIBUTOR)->select('id', 'retur_barang_id', 'kode_proses', 'metode_finansial'),
        ])
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('kode_retur', 'like', "%{$search}%")
                        ->orWhereHas('outlet', fn ($outlet) => $outlet->where('nama_outlet', 'like', "%{$search}%"))
                        ->orWhereHas('penjualanKantor', fn ($sale) => $sale->where('kd_nota_beli', 'like', "%{$search}%"))
                        ->orWhereHas('penjualanSales', fn ($sale) => $sale->where('kd_nota_p', 'like', "%{$search}%"))
                        ->orWhereHas('processes', fn ($process) => $process->where('process_type', ReturBarangProcess::TYPE_DISTRIBUTOR)->where('kode_proses', 'like', "%{$search}%"))
                        ->orWhere('info_source', 'like', "%{$search}%");
                });
            })
            ->when($filters['source_type'] ?? null, function ($query, $type) {
                if ($type === ReturBarang::SOURCE_DISTRIBUTOR) {
                    $query->where(fn ($nested) => $nested->where('source_type', $type)
                        ->orWhereHas('processes', fn ($process) => $process->where('process_type', ReturBarangProcess::TYPE_DISTRIBUTOR)));
                } else {
                    $query->where('source_type', $type);
                }
            })
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['potong_status'] ?? null, function ($query, $status) {
                $customerStatus = ['belum' => 'menunggu_potong_nota', 'sebagian' => 'sebagian', 'selesai' => 'selesai'][$status];
                $supplierStatus = ['belum' => 'menunggu_potong_nota_supplier', 'sebagian' => 'potong_nota_supplier_sebagian', 'selesai' => 'potong_nota_supplier'][$status];
                $query->where(function ($nested) use ($customerStatus, $supplierStatus) {
                    $nested->where(fn ($customer) => $customer->whereIn('source_type', ['kantor', 'sales', 'penjualan_kantor', 'penjualan_sales', 'barang_keluar'])->where('status_finansial', $customerStatus))
                        ->orWhereHas('processes', fn ($process) => $process->where('process_type', ReturBarangProcess::TYPE_DISTRIBUTOR)->where('metode_finansial', $supplierStatus));
                });
            })
            ->when($filters['from_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'tanggal_retur', $date, null))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'tanggal_retur', null, $date));

        $records = $query->orderByDesc('tanggal_retur')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->withQueryString();

        return view('retur-barang.index', compact('records', 'filters'));
    }

    public function create(Request $request)
    {
        $route = $request->query('source_type') === ReturBarang::SOURCE_SALES
            ? 'retur_barang.barang_keluar.create'
            : 'retur_barang.kantor.create';

        return redirect()->route($route);
    }

    public function createKantor(Request $request)
    {
        return $this->createForSource($request, ReturBarang::SOURCE_KANTOR);
    }

    public function createBarangKeluar(Request $request)
    {
        return $this->createForSource($request, ReturBarang::SOURCE_SALES);
    }

    public function createDistributor(Request $request)
    {
        $distributors = Distributor::whereKey(old('distributor_id', 0))->get(['id', 'nama_distributor']);
        $stocks = ReturStock::with(['returItem.returBarang.outlet'])
            ->where('qty_sisa', '>', 0)
            ->whereHas('returItem.returBarang', fn ($query) => $query->whereIn('source_type', $this->distributorSourceTypes()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('retur-barang.create-distributor', compact(
            'distributors',
            'stocks'
        ));
    }

    public function storeDistributor(Request $request)
    {
        $validated = $request->validate([
            'distributor_id' => 'required|integer|exists:distributors,id',
            'tanggal_proses' => 'required|date',
            'catatan' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:100',
            'items.*.retur_stock_id' => 'required|integer|exists:retur_stocks,id',
            'items.*.qty' => 'nullable|integer|min:0',
            'items.*.harga_satuan' => 'nullable|integer|min:0|max:999999999999',
        ]);

        $processes = DB::transaction(function () use ($validated) {
            $rows = collect($validated['items'])
                ->filter(fn (array $row) => (int) ($row['qty'] ?? 0) > 0)
                ->values();
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Isi minimal satu qty Retur Stok yang akan dikirim ke distributor.']);
            }
            if ($rows->pluck('retur_stock_id')->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages(['items' => 'Retur Stok yang sama tidak boleh dipilih dua kali.']);
            }
            if ($rows->contains(fn (array $row) => (int) ($row['harga_satuan'] ?? 0) <= 0)) {
                throw ValidationException::withMessages(['items' => 'Nilai klaim per satuan wajib lebih dari nol.']);
            }

            $stocks = ReturStock::with(['returItem.returBarang'])
                ->whereIn('id', $rows->pluck('retur_stock_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $distributor = Distributor::lockForUpdate()->findOrFail($validated['distributor_id']);

            if ($stocks->count() !== $rows->count()) {
                throw ValidationException::withMessages(['items' => 'Ada Retur Stok yang tidak ditemukan.']);
            }
            if ($stocks->contains(fn (ReturStock $stock) => !in_array($stock->returItem->returBarang->source_type, $this->distributorSourceTypes(), true))) {
                throw ValidationException::withMessages(['items' => 'Sumber barang Retur Stok tidak dapat diproses ke distributor.']);
            }

            $prepared = $rows->map(function (array $row, int $index) use ($stocks) {
                $stock = $stocks->get((int) $row['retur_stock_id']);
                $qty = (int) $row['qty'];
                if ($qty > (int) $stock->qty_sisa) {
                    throw ValidationException::withMessages([
                        "items.{$index}.qty" => "Stok retur {$stock->nama_barang} hanya {$stock->qty_sisa} {$stock->nama_satuan}.",
                    ]);
                }

                $price = (int) $row['harga_satuan'];

                return [
                    'stock' => $stock,
                    'retur' => $stock->returItem->returBarang,
                    'qty' => $qty,
                    'harga_satuan' => $price,
                    'total_nilai' => $qty * $price,
                ];
            });

            $tanggal = Carbon::parse($validated['tanggal_proses']);
            $processes = collect();

            foreach ($prepared->groupBy(fn (array $row) => (int) $row['retur']->id) as $group) {
                $retur = $group->first()['retur'];
                if ($retur->status === ReturBarang::STATUS_COMPLETED) {
                    throw ValidationException::withMessages(['items' => "Retur {$retur->kode_retur} sudah selesai diproses."]);
                }

                $process = $retur->processes()->create([
                    'kode_proses' => $this->nextCode('PRT-PMD/', ReturBarangProcess::query(), 'kode_proses', true),
                    'process_type' => ReturBarangProcess::TYPE_DISTRIBUTOR,
                    'outlet_id' => null,
                    'distributor_id' => $distributor->id,
                    'user_id' => auth()->id(),
                    'nama_user' => auth()->user()->name,
                    'tanggal_proses' => $tanggal,
                    'metode_finansial' => 'menunggu_potong_nota_supplier',
                    'nilai_transaksi' => (int) $group->sum('total_nilai'),
                    'status' => ReturBarangProcess::STATUS_ACTIVE,
                    'catatan' => $validated['catatan'] ?? null,
                    'info_pihak' => [
                        'distributor' => $distributor->nama_distributor,
                    ],
                ]);

                foreach ($group as $row) {
                    /** @var ReturStock $stock */
                    $stock = $row['stock'];
                    $qty = (int) $row['qty'];

                    $process->items()->create([
                        'retur_stock_id' => $stock->id,
                        'barang_id' => $stock->barang_id,
                        'nama_barang' => $stock->nama_barang,
                        'qty' => $qty,
                        'jenis' => $stock->jenis,
                        'nama_satuan' => $stock->nama_satuan,
                        'harga_satuan' => $row['harga_satuan'],
                        'total_nilai' => $row['total_nilai'],
                        'info_barang' => ['nama_barang' => $stock->nama_barang],
                    ]);

                    $remaining = (int) $stock->qty_sisa - $qty;
                    $stock->update(['qty_sisa' => $remaining]);
                    $stock->returItem->update(['qty_sisa' => $remaining]);
                }

                $this->syncReturnStatus($retur);
                $processes->push($process);
            }

            return $processes;
        }, 3);

        if ($processes->count() === 1) {
            $process = $processes->first();

            return redirect()->route('retur_barang.show', $process->retur_barang_id)
                ->with('success', 'Retur distributor berhasil diproses dari Retur Stok.');
        }

        return redirect()->route('retur_barang.stock')
            ->with('success', 'Retur distributor berhasil diproses dari beberapa Retur Stok.');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'source_type' => ['required', Rule::in($this->customerSourceTypes())],
            'barang_keluar_id' => [Rule::requiredIf($request->input('source_type') === ReturBarang::SOURCE_SALES), 'nullable', 'integer', 'exists:tbl_barangkeluar,id'],
            'outlet_id' => 'required|integer|exists:outlets,id',
            'tanggal_retur' => 'required|date',
            'catatan' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:100',
            'items.*.barang_id' => 'required|integer|exists:barangs,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.jenis' => 'required|in:dus,pack,pcs',
            'items.*.harga_satuan' => 'required|integer|min:0|max:999999999999',
            'items.*.kondisi' => 'required|in:baik,rusak,kedaluwarsa',
            'items.*.alasan' => 'required|string|max:255',
        ]);

        $retur = DB::transaction(function () use ($validated) {
            $submitted = collect($validated['items'])->values();
            $this->assertNoDuplicateDirectItems($submitted);

            $route = null;
            if ($validated['source_type'] === ReturBarang::SOURCE_SALES) {
                $route = \App\Models\TblBarangkeluar::query()->lockForUpdate()->find($validated['barang_keluar_id']);
                if (!$route || (int) $route->CLOSING !== \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING) {
                    throw ValidationException::withMessages(['barang_keluar_id' => 'Pilih Barang Keluar yang masih aktif dan belum di-closing.']);
                }
            }
            $outlet = Outlet::lockForUpdate()->findOrFail($validated['outlet_id']);
            \App\Services\MasterDataUsage::requireActive($outlet, 'outlet_id');
            if ($route && (int) $outlet->id_wilayah !== (int) $route->ID_WILAYAH) {
                throw ValidationException::withMessages(['outlet_id' => 'Outlet harus berada di wilayah yang sama dengan Barang Keluar.']);
            }
            $customUnits = (bool) config('features.custom_units', false);
            $unitConfigurations = collect();
            if ($customUnits) {
                $unitIds = Barang::whereIn('id', $submitted->pluck('barang_id'))->whereNotNull('id_satuan')->distinct()->pluck('id_satuan');
                $unitConfigurations = \App\Models\Satuan::whereIn('id', $unitIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
            }
            $barangs = Barang::whereIn('id', $submitted->pluck('barang_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($customUnits) {
                $barangs->each(fn (Barang $barang) => $barang->setLockedUnitConfiguration($unitConfigurations, 'items'));
            }

            $prepared = $submitted->map(function (array $row, int $index) use ($barangs, $customUnits) {
                $barang = $barangs->get((int) $row['barang_id']);
                if (!$barang) {
                    throw ValidationException::withMessages([
                        "items.{$index}.barang_id" => 'Master barang tidak ditemukan.',
                    ]);
                }
                \App\Services\MasterDataUsage::requireActive($barang, "items.{$index}.barang_id");

                $qty = (int) $row['qty'];
                $unit = strtolower($row['jenis']);
                if ($customUnits) {
                    $barang->requireSelectableUnit($unit, "items.{$index}.jenis");
                }
                $price = $this->directReturnUnitPrice($barang, $unit, $row['harga_satuan'] ?? null);

                return [
                    'barang' => $barang,
                    'qty' => $qty,
                    'jenis' => $unit,
                    'nama_satuan' => $customUnits ? $barang->unitLabelForTransaction($unit) : $this->unitLabel($unit),
                    'harga_satuan' => $price,
                    'kondisi' => $row['kondisi'],
                    'alasan' => trim($row['alasan']),
                    'nilai_retur' => $price * $qty,
                ];
            });
            $tanggal = Carbon::parse($validated['tanggal_retur']);

            $retur = ReturBarang::create([
                'kode_retur' => $this->nextCode('RTR-PMD/', ReturBarang::query(), 'kode_retur', true),
                'source_type' => $validated['source_type'],
                'penjualan_kantor_id' => null,
                'penjualan_sales_id' => null,
                'barang_keluar_id' => $route?->id,
                'outlet_id' => $outlet->id,
                'user_id' => auth()->id(),
                'nama_user' => auth()->user()->name,
                'tanggal_retur' => $tanggal,
                'metode_finansial' => 'potong_nota',
                'status_finansial' => 'menunggu_potong_nota',
                'nilai_potong_nota' => 0,
                'status' => ReturBarang::STATUS_RECEIVED,
                'catatan' => $validated['catatan'] ?? null,
                'info_source' => [
                    'kode' => 'Tanpa Nota',
                    'tanggal' => $tanggal->format('Y-m-d H:i:s'),
                    'outlet' => $outlet->nama_outlet,
                    'pembayaran' => null,
                    'barang_keluar' => $route?->KD_NOTA_K,
                    'source_mode' => 'direct_customer_return',
                ],
            ]);

            foreach ($prepared as $row) {
                /** @var Barang $barang */
                $barang = $row['barang'];
                $item = $retur->items()->create([
                    'penjualan_sales_item_id' => null,
                    'source_item_index' => null,
                    'barang_id' => $barang->id,
                    'nama_barang' => $barang->nama_barang,
                    'qty_dijual' => $row['qty'],
                    'qty_retur' => $row['qty'],
                    'qty_sisa' => $row['qty'],
                    'jenis' => $row['jenis'],
                    'nama_satuan' => $row['nama_satuan'],
                    'harga_satuan' => $row['harga_satuan'],
                    'nilai_retur' => $row['nilai_retur'],
                    'kondisi' => $row['kondisi'],
                    'alasan' => $row['alasan'],
                    'info_barang' => [
                        'nama_barang' => $barang->nama_barang,
                        'nilai_satuan_retur' => $row['harga_satuan'],
                        'source_mode' => 'direct_customer_return',
                    ] + ($customUnits ? ['custom_unit_snapshot' => 'custom-v1'] : []),
                ]);

                $item->stock()->create([
                    'barang_id' => $barang->id,
                    'kode_retur' => $retur->kode_retur,
                    'nama_barang' => $barang->nama_barang,
                    'jenis' => $row['jenis'],
                    'nama_satuan' => $row['nama_satuan'],
                    'qty_diterima' => $row['qty'],
                    'qty_sisa' => $row['qty'],
                ]);
            }

            return $retur;
        }, 3);

        return redirect()->route('retur_barang.show', $retur)
            ->with('success', 'Retur berhasil diterima tanpa nota dan barang fisik masuk ke Retur Stok. Lanjutkan pengurangan piutang melalui halaman Potong Nota.');
    }

    public function show(ReturBarang $returBarang)
    {
        $returBarang->load([
            'outlet',
            'items.stock',
            'processes.outlet',
            'processes.distributor',
            'processes.items',
        ]);
        $outlets = Outlet::orderBy('nama_outlet')->get(['id', 'nama_outlet']);

        return view('retur-barang.show', compact('returBarang', 'outlets'));
    }

    public function printSingle(ReturBarang $returBarang)
    {
        $returBarang->load([
            'outlet',
            'barangKeluar',
            'items.stock',
            'processes.outlet',
            'processes.distributor',
            'processes.items',
        ]);

        return view('retur-barang.cetak', compact('returBarang'));
    }

    public function stock(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'jenis' => 'nullable|in:dus,pack,pcs',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $query = ReturStock::with(['barang', 'returItem.returBarang.outlet'])
            ->where('qty_sisa', '>', 0)
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('kode_retur', 'like', "%{$search}%")
                        ->orWhere('nama_barang', 'like', "%{$search}%");
                });
            })
            ->when($filters['jenis'] ?? null, fn ($query, $jenis) => $query->where('jenis', $jenis));

        $totalQty = (int) (clone $query)->sum('qty_sisa');
        $stocks = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->withQueryString();

        return view('retur-barang.stock', compact('stocks', 'filters', 'totalQty'));
    }

    public function pemutihan(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'jenis' => 'nullable|in:dus,pack,pcs',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $query = ReturBarangProcessItem::with([
            'process.returBarang.outlet',
            'stock.returItem',
        ])
            ->whereHas('process', function ($process) use ($filters) {
                $process->where('process_type', ReturBarangProcess::TYPE_DAMAGED)
                    ->when($filters['from_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'tanggal_proses', $date, null))
                    ->when($filters['to_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'tanggal_proses', null, $date));
            })
            ->when($filters['jenis'] ?? null, fn ($query, $jenis) => $query->where('jenis', $jenis))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('nama_barang', 'like', "%{$search}%")
                        ->orWhereHas('process', function ($process) use ($search) {
                            $process->where('kode_proses', 'like', "%{$search}%")
                                ->orWhere('nama_user', 'like', "%{$search}%")
                                ->orWhereHas('returBarang', function ($retur) use ($search) {
                                    $retur->where('kode_retur', 'like', "%{$search}%")
                                        ->orWhere('info_source', 'like', "%{$search}%")
                                        ->orWhereHas('outlet', fn ($outlet) => $outlet->where('nama_outlet', 'like', "%{$search}%"));
                                });
                        });
                });
            });

        $summary = DB::query()->fromSub((clone $query)->toBase()->select([
            'retur_barang_process_items.qty', 'retur_barang_process_items.harga_satuan', 'retur_barang_process_items.retur_stock_id',
        ]), 'filtered')->leftJoin('retur_stocks as s', 's.id', '=', 'filtered.retur_stock_id')
            ->leftJoin('retur_barang_items as i', 'i.id', '=', 's.retur_barang_item_id')
            ->selectRaw('COALESCE(SUM(filtered.qty), 0) AS total_qty,
                COALESCE(SUM(filtered.qty * CASE WHEN COALESCE(filtered.harga_satuan, 0) <> 0
                    THEN filtered.harga_satuan ELSE COALESCE(i.harga_satuan, 0) END), 0) AS total_loss')->first();
        $totalQty = (int) $summary->total_qty;
        $totalMoneyLoss = (int) $summary->total_loss;

        $records = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->withQueryString();

        return view('retur-barang.pemutihan', compact(
            'records',
            'filters',
            'totalQty',
            'totalMoneyLoss'
        ));
    }

    public function pemutihanDetail(ReturBarangProcess $process)
    {
        abort_unless($process->process_type === ReturBarangProcess::TYPE_DAMAGED, 404);

        $process->load([
            'returBarang.outlet',
            'returBarang.barangKeluar.wilayah',
            'items.stock.returItem',
            'items.barang',
            'user',
        ]);

        return view('retur-barang.pemutihan-detail', compact('process'));
    }

    public function printSelectedPemutihan(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:retur_barang_process_items,id',
        ]);

        $records = ReturBarangProcessItem::with([
            'process.returBarang.outlet',
            'stock.returItem',
        ])
            ->whereIn('id', $validated['ids'])
            ->whereHas('process', fn ($query) => $query->where('process_type', ReturBarangProcess::TYPE_DAMAGED))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        if ($records->count() !== count($validated['ids'])) {
            throw ValidationException::withMessages([
                'ids' => 'Satu atau beberapa data tidak termasuk dalam Rekap Pemutihan.',
            ]);
        }

        $dates = $records
            ->map(fn (ReturBarangProcessItem $item) => $item->process?->tanggal_proses)
            ->filter();

        return view('retur-barang.cetak-pemutihan', [
            'records' => $records,
            'dateFrom' => $dates->min(),
            'dateTo' => $dates->max(),
        ]);
    }

    public function storeStockProcess(Request $request)
    {
        $validated = $request->validate([
            'process_type' => ['required', Rule::in([
                ReturBarangProcess::TYPE_MAIN_STOCK,
                ReturBarangProcess::TYPE_DAMAGED,
            ])],
            'tanggal_proses' => 'required|date',
            'catatan' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:100',
            'items.*.selected' => 'nullable|boolean',
            'items.*.retur_stock_id' => 'required|integer|exists:retur_stocks,id',
            'items.*.qty' => 'nullable|integer|min:0',
        ]);

        $rows = collect($validated['items'])
            ->filter(fn (array $row) => !empty($row['selected']) && (int) ($row['qty'] ?? 0) > 0)
            ->values();

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Checklist minimal satu barang Retur Stok dan isi qty yang akan diproses.']);
        }

        if ($rows->pluck('retur_stock_id')->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Retur Stok yang sama tidak boleh diproses dua kali.']);
        }

        $result = DB::transaction(function () use ($validated, $rows) {
            $stocks = ReturStock::with(['returItem.returBarang', 'barang.satuan'])
                ->whereIn('id', $rows->pluck('retur_stock_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($stocks->count() !== $rows->count()) {
                throw ValidationException::withMessages(['items' => 'Ada Retur Stok yang tidak ditemukan.']);
            }

            foreach ($rows as $index => $row) {
                $stock = $stocks->get((int) $row['retur_stock_id']);
                $qty = (int) ($row['qty'] ?? 0);

                if ($qty > (int) $stock->qty_sisa) {
                    throw ValidationException::withMessages([
                        "items.{$index}.qty" => "Stok retur {$stock->nama_barang} hanya {$stock->qty_sisa} {$stock->nama_satuan}.",
                    ]);
                }
            }

            $processCount = 0;
            $itemCount = 0;
            $qtyCount = 0;

            $rows->groupBy(function (array $row) use ($stocks) {
                return (int) $stocks->get((int) $row['retur_stock_id'])->returItem->retur_barang_id;
            })->each(function ($groupedRows, $returBarangId) use ($validated, $stocks, &$processCount, &$itemCount, &$qtyCount) {
                $retur = ReturBarang::query()
                    ->lockForUpdate()
                    ->findOrFail($returBarangId);

                $process = $retur->processes()->create([
                    'kode_proses' => $this->nextCode('PRT-PMD/', ReturBarangProcess::query(), 'kode_proses', true),
                    'process_type' => $validated['process_type'],
                    'user_id' => auth()->id(),
                    'nama_user' => auth()->user()->name,
                    'tanggal_proses' => Carbon::parse($validated['tanggal_proses']),
                    'metode_finansial' => null,
                    'nilai_transaksi' => 0,
                    'status' => ReturBarangProcess::STATUS_ACTIVE,
                    'catatan' => $validated['catatan'] ?? null,
                    'info_pihak' => [
                        'outlet' => $retur->outlet->nama_outlet ?? ($retur->info_source['outlet'] ?? null),
                        'distributor' => $retur->info_source['distributor'] ?? null,
                    ],
                ]);

                foreach ($groupedRows as $row) {
                    $stock = $stocks->get((int) $row['retur_stock_id']);
                    $qty = (int) $row['qty'];

                    if ($validated['process_type'] === ReturBarangProcess::TYPE_MAIN_STOCK) {
                        $this->addWarehouseStock((int) $stock->barang_id, $stock->jenis, $qty);
                    }

                    $process->items()->create([
                        'retur_stock_id' => $stock->id,
                        'barang_id' => $stock->barang_id,
                        'nama_barang' => $stock->nama_barang,
                        'qty' => $qty,
                        'jenis' => $stock->jenis,
                        'nama_satuan' => $stock->nama_satuan,
                        'harga_satuan' => 0,
                        'total_nilai' => 0,
                        'info_barang' => ['nama_barang' => $stock->nama_barang] + (data_get($stock->returItem?->info_barang, 'custom_unit_snapshot') === 'custom-v1' ? ['custom_unit_snapshot' => 'custom-v1'] : []),
                    ]);

                    $remaining = (int) $stock->qty_sisa - $qty;
                    $stock->update(['qty_sisa' => $remaining]);
                    $stock->returItem->update(['qty_sisa' => $remaining]);

                    $itemCount++;
                    $qtyCount += $qty;
                }

                $this->syncReturnStatus($retur);
                $processCount++;
            });

            return compact('processCount', 'itemCount', 'qtyCount');
        }, 3);

        return redirect()->route('retur_barang.stock')
            ->with('success', $this->processLabel($validated['process_type'])." berhasil diproses untuk {$result['itemCount']} barang ({$result['qtyCount']} qty).");
    }

    public function storeProcess(Request $request, ReturBarang $returBarang)
    {
        $validated = $request->validate([
            'process_type' => ['required', Rule::in($this->processTypes())],
            'tanggal_proses' => 'required|date',
            'outlet_id' => 'nullable|integer|exists:outlets,id',
            'distributor_id' => 'nullable|integer|exists:distributors,id',
            'catatan' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:100',
            'items.*.retur_stock_id' => 'required|integer|exists:retur_stocks,id',
            'items.*.qty' => 'nullable|integer|min:0',
            'items.*.harga_satuan' => 'nullable|integer|min:0|max:999999999999',
        ]);

        if ($validated['process_type'] === ReturBarangProcess::TYPE_DISTRIBUTOR && empty($validated['distributor_id'])) {
            throw ValidationException::withMessages(['distributor_id' => 'Distributor tujuan wajib dipilih.']);
        }

        $rows = collect($validated['items'])
            ->filter(fn (array $row) => (int) ($row['qty'] ?? 0) > 0)
            ->values();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Isi minimal satu jumlah barang yang akan diproses.']);
        }
        if ($rows->pluck('retur_stock_id')->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Stok retur yang sama tidak boleh diproses dua kali.']);
        }
        if ($validated['process_type'] === ReturBarangProcess::TYPE_DISTRIBUTOR
            && $rows->contains(fn (array $row) => (int) ($row['harga_satuan'] ?? 0) <= 0)) {
            throw ValidationException::withMessages(['items' => 'Harga per satuan wajib lebih dari nol untuk proses finansial ini.']);
        }

        $process = DB::transaction(function () use ($validated, $rows, $returBarang) {
            $retur = ReturBarang::query()->lockForUpdate()->findOrFail($returBarang->id);
            if ($retur->status === ReturBarang::STATUS_COMPLETED) {
                throw ValidationException::withMessages(['items' => 'Seluruh Retur Stok untuk transaksi ini sudah diproses.']);
            }

            if ($validated['process_type'] === ReturBarangProcess::TYPE_RESALE) {
                if (!$retur->barang_keluar_id) {
                    throw ValidationException::withMessages([
                        'process_type' => 'Jual Barang Retur hanya tersedia untuk retur Penjualan Sales yang memiliki kode Barang Keluar.',
                    ]);
                }

                $route = $retur->barangKeluar()->lockForUpdate()->first();
                if (!$route || (int) $route->CLOSING !== \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING) {
                    throw ValidationException::withMessages([
                        'process_type' => 'Barang retur tidak dapat dikirim ke Penjualan Sales karena Barang Keluar asal sudah tidak aktif.',
                    ]);
                }
            }

            $stocks = ReturStock::with('returItem')
                ->whereIn('id', $rows->pluck('retur_stock_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($stocks->count() !== $rows->count()) {
                throw ValidationException::withMessages(['items' => 'Ada Retur Stok yang tidak ditemukan.']);
            }

            $total = 0;
            foreach ($rows as $index => $row) {
                $stock = $stocks->get((int) $row['retur_stock_id']);
                if ((int) $stock->returItem->retur_barang_id !== (int) $retur->id) {
                    throw ValidationException::withMessages(["items.{$index}" => 'Stok tidak berasal dari retur ini.']);
                }
                if ((int) $row['qty'] > (int) $stock->qty_sisa) {
                    throw ValidationException::withMessages([
                        "items.{$index}.qty" => "Stok retur {$stock->nama_barang} hanya {$stock->qty_sisa} {$stock->nama_satuan}.",
                    ]);
                }
                $total += (int) $row['qty'] * (int) ($row['harga_satuan'] ?? 0);
            }

            $outlet = !empty($validated['outlet_id']) ? Outlet::find($validated['outlet_id']) : null;
            $distributor = !empty($validated['distributor_id']) ? Distributor::find($validated['distributor_id']) : null;
            $process = $retur->processes()->create([
                'kode_proses' => $this->nextCode('PRT-PMD/', ReturBarangProcess::query(), 'kode_proses', true),
                'process_type' => $validated['process_type'],
                'outlet_id' => $outlet?->id,
                'distributor_id' => $distributor?->id,
                'user_id' => auth()->id(),
                'nama_user' => auth()->user()->name,
                'tanggal_proses' => Carbon::parse($validated['tanggal_proses']),
                'metode_finansial' => match ($validated['process_type']) {
                    ReturBarangProcess::TYPE_RESALE => 'menunggu_penjualan_sales',
                    ReturBarangProcess::TYPE_DISTRIBUTOR => 'menunggu_potong_nota_supplier',
                    default => null,
                },
                'nilai_transaksi' => $validated['process_type'] === ReturBarangProcess::TYPE_RESALE
                    ? 0
                    : $total,
                'status' => ReturBarangProcess::STATUS_ACTIVE,
                'catatan' => $validated['catatan'] ?? null,
                'info_pihak' => [
                    'outlet' => $outlet?->nama_outlet,
                    'distributor' => $distributor?->nama_distributor,
                ],
            ]);

            foreach ($rows as $row) {
                $stock = $stocks->get((int) $row['retur_stock_id']);
                $qty = (int) $row['qty'];
                $price = $validated['process_type'] === ReturBarangProcess::TYPE_RESALE
                    ? 0
                    : (int) ($row['harga_satuan'] ?? 0);

                if ($validated['process_type'] === ReturBarangProcess::TYPE_MAIN_STOCK) {
                    $this->addWarehouseStock((int) $stock->barang_id, $stock->jenis, $qty);
                }

                $process->items()->create([
                    'retur_stock_id' => $stock->id,
                    'barang_id' => $stock->barang_id,
                    'nama_barang' => $stock->nama_barang,
                    'qty' => $qty,
                    'jenis' => $stock->jenis,
                    'nama_satuan' => $stock->nama_satuan,
                    'harga_satuan' => $price,
                    'total_nilai' => $price * $qty,
                    'info_barang' => ['nama_barang' => $stock->nama_barang] + (data_get($stock->returItem?->info_barang, 'custom_unit_snapshot') === 'custom-v1' ? ['custom_unit_snapshot' => 'custom-v1'] : []),
                ]);

                $remaining = (int) $stock->qty_sisa - $qty;
                $stock->update(['qty_sisa' => $remaining]);
                $stock->returItem->update(['qty_sisa' => $remaining]);
            }

            $this->syncReturnStatus($retur);

            return $process;
        }, 3);

        return redirect()->route('retur_barang.show', $returBarang)
            ->with('success', 'Retur Stok berhasil diproses melalui '.$this->processLabel($process->process_type).'.');
    }

    private function createForSource(Request $request, string $sourceType)
    {
        $this->assertSourceType($sourceType);
        $outlets = Outlet::active()->whereKey(old('outlet_id', 0))->get(['id', 'nama_outlet']);
        $routes = collect();
        if ($sourceType === ReturBarang::SOURCE_SALES) {
            $routes = \App\Models\TblBarangkeluar::query()->where('CLOSING', \App\Models\TblBarangkeluar::STATUS_BELUM_CLOSING)
                ->whereKey(old('barang_keluar_id', 0))->get(['id', 'KD_NOTA_K']);
        }
        $barangs = Barang::active()->when(config('features.custom_units', false), fn ($query) => $query->with('satuan'))->orderBy('nama_barang')->get([
            'id',
            'id_satuan',
            'nama_barang',
            'qtystok',
            'stok_sub',
            'stok_super_sub',
            'harga_modal',
            'harga_jual_dus',
            'harga_jual_pack',
            'harga_jual_pcs',
        ]);

        if ($sourceType === ReturBarang::SOURCE_KANTOR) {
            $pageTitle = 'Input Retur Penjualan Kantor';
            $pageDescription = 'Terima retur dari customer tanpa memilih nota. Potong Nota diproses setelah penerimaan.';
            $sourceLabel = 'Penjualan Kantor';
        } else {
            $pageTitle = 'Input Retur Barang Keluar';
            $pageDescription = 'Pilih Barang Keluar aktif dan outlet dalam wilayah yang sama untuk mencatat retur.';
            $sourceLabel = 'Penjualan Sales / Barang Keluar';
        }

        $lockedSourceType = $sourceType;

        return view(config('features.custom_units', false) ? 'retur-barang.create-custom' : 'retur-barang.create', compact(
            'lockedSourceType',
            'pageTitle',
            'pageDescription',
            'sourceLabel',
            'outlets',
            'barangs',
            'routes'
        ));
    }

    private function addWarehouseStock(int $barangId, string $unit, int $qty): void
    {
        $barang = Barang::with('satuan')->whereKey($barangId)->lockForUpdate()->first();
        if (!$barang) {
            throw ValidationException::withMessages(['items' => 'Master barang tidak tersedia.']);
        }

        $unit = strtolower($unit);
        if (!in_array($unit, ['dus', 'pack', 'pcs'], true)) {
            throw ValidationException::withMessages(['items' => 'Satuan barang tidak valid.']);
        }

        $column = $this->stockColumnForUnit($unit);
        $barang->{$column} = (int) ($barang->{$column} ?? 0) + $qty;
        $barang->normalizeStockToDus();
        $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
        $barang->save();
    }

    private function stockColumnForUnit(string $unit): string
    {
        return match (strtolower($unit)) {
            'dus' => 'qtystok',
            'pack' => 'stok_sub',
            'pcs' => 'stok_super_sub',
            default => throw ValidationException::withMessages(['items' => 'Satuan barang tidak valid.']),
        };
    }

    private function assertNoDuplicateDirectItems($rows): void
    {
        $keys = $rows->map(fn (array $row) => ((int) ($row['barang_id'] ?? 0)).':'.strtolower((string) ($row['jenis'] ?? '')));
        if ($keys->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Barang dan jenis satuan yang sama tidak boleh dipilih lebih dari satu kali.',
            ]);
        }
    }

    private function directReturnUnitPrice(Barang $barang, string $unit, ?int $submittedPrice): int
    {
        $submitted = max(0, (int) ($submittedPrice ?? 0));
        if ($submitted > 0) {
            return $submitted;
        }

        return $barang->sellingPriceForUnit($unit);
    }

    private function unitLabel(string $unit): string
    {
        return match (strtolower($unit)) {
            'dus' => 'DUS',
            'pack' => 'PACK',
            'pcs' => 'PCS',
            default => strtoupper($unit),
        };
    }

    private function syncReturnStatus(ReturBarang $retur): void
    {
        $received = (int) $retur->items()->sum('qty_retur');
        $remaining = (int) $retur->stocks()->sum('retur_stocks.qty_sisa');
        $status = $remaining === 0
            ? ReturBarang::STATUS_COMPLETED
            : ($remaining < $received ? ReturBarang::STATUS_PARTIAL : ReturBarang::STATUS_RECEIVED);
        $retur->update(['status' => $status]);
    }

    private function nextCode(string $basePrefix, $query, string $column, bool $lock = false): string
    {
        $prefix = $basePrefix.now()->format('my').'-';
        $builder = $query->where($column, 'like', $prefix.'%')->orderByDesc('id');
        if ($lock) {
            $builder->lockForUpdate();
        }
        $last = $builder->value($column);
        $number = $last ? (int) Str::afterLast($last, '-') : 0;

        return $prefix.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }

    private function processLabel(string $type): string
    {
        return match ($type) {
            ReturBarangProcess::TYPE_MAIN_STOCK => 'Kembali ke Stok Utama',
            ReturBarangProcess::TYPE_RESALE => 'Penjualan Barang Retur',
            ReturBarangProcess::TYPE_DAMAGED => 'Rusak / Kedaluwarsa',
            ReturBarangProcess::TYPE_DISTRIBUTOR => 'Kirim ke Distributor',
            default => $type,
        };
    }

    private function assertSourceType(string $type): void
    {
        if (!in_array($type, $this->sourceTypes(), true)) {
            abort(404);
        }
    }

    private function sourceTypes(): array
    {
        return [ReturBarang::SOURCE_KANTOR, ReturBarang::SOURCE_SALES];
    }

    private function customerSourceTypes(): array
    {
        return [ReturBarang::SOURCE_KANTOR, ReturBarang::SOURCE_SALES];
    }

    private function distributorSourceTypes(): array
    {
        return [...$this->customerSourceTypes(), ReturBarang::SOURCE_MAIN_STOCK];
    }

    private function processTypes(): array
    {
        return [
            ReturBarangProcess::TYPE_MAIN_STOCK,
            ReturBarangProcess::TYPE_RESALE,
            ReturBarangProcess::TYPE_DAMAGED,
            ReturBarangProcess::TYPE_DISTRIBUTOR,
        ];
    }
}
