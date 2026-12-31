<?php

namespace App\Http\Controllers;

use App\FinancialBalanceService;
use App\GiroHoldService;
use App\Models\Barang;
use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\PembelianBarang;
use App\Models\TblBelibarang;
use App\Support\DiscountCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PembelianBarangController extends Controller
{
    public function distributorOptions(Request $request)
    {
        $permission = in_array($request->input('context'), ['edit', 'rekap'], true) ? 'pembelian_barang_rekap' : 'pembelian_barang_input';
        abort_unless($request->user()->canAccessPage($permission), 403);
        return \App\Queries\SelectOptions::respond($request, Distributor::query(), 'nama_distributor', ['id', 'nama_distributor']);
    }

    public function create()
    {
        $kd_nota_p = $this->generateKodeNota();

        $distributors = Distributor::whereKey(old('distributor_id', 0))->get(['id', 'nama_distributor']);
        $barangs = Barang::active()->when(config('features.custom_units', false), fn ($query) => $query->with('satuan'))->orderBy('nama_barang')->get([
            'id',
            'nama_barang',
            'id_satuan',
            'harga_modal',
            'qtystok',
            'stok_sub',
            'stok_super_sub',
        ]);
        $jenisPembayarans = JenisPembayaran::orderBy('nama_jenis')->get();

        return view(config('features.custom_units', false) ? 'pembelian-barang.create-custom' : 'pembelian-barang.create', compact(
            'kd_nota_p',
            'distributors',
            'barangs',
            'jenisPembayarans'
        ));
    }

    public function store(Request $request)
    {
        $manualCode = $request->input('kode_nota_manual');
        $request->merge(['kode_nota_manual' => is_string($manualCode) ? trim($manualCode) : $manualCode]);

        $validated = $request->validate([
            'kd_nota_p' => [
                'required',
                'string',
                'max:255',
                'regex:/^PB-PMD\/\d{4}-\d{4,}$/',
                'unique:pembelian_barangs,kd_nota_p',
            ],
            'kode_nota_manual' => 'nullable|string|max:255|unique:pembelian_barangs,kd_nota_p|unique:tbl_belibarang,kd_nota_p',
            'distributor_id' => 'required|exists:distributors,id',
            'items' => 'required|array|min:1',
            'items.*.barang_id' => 'required|integer|exists:barangs,id',
            'items.*.nama_barang' => 'required|string|max:255',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.jenis' => 'required|string|in:dus,pack,pcs',
            'items.*.harga_beli' => 'required|integer|min:0',
            'items.*.disc_rp' => 'nullable|integer|min:0',
            'items.*.disc_1' => 'nullable|numeric|min:0|max:100',
            'items.*.disc_2' => 'nullable|numeric|min:0|max:100',
            'items.*.disc_3' => 'nullable|numeric|min:0|max:100',
            'items.*.bonus' => 'nullable|array',
            'items.*.bonus.*.barang_id' => 'nullable|integer|exists:barangs,id',
            'items.*.bonus.*.nama_barang' => 'nullable|string|max:255',
            'items.*.bonus.*.qty' => 'nullable|integer|min:0',
            'items.*.bonus.*.jenis' => 'nullable|string|in:dus,pack,pcs',
            'bonus' => 'nullable|array',
            'bonus.*.barang_id' => 'nullable|integer|exists:barangs,id',
            'bonus.*.nama_barang' => 'nullable|string|max:255',
            'bonus.*.qty' => 'nullable|integer|min:0',
            'bonus.*.jenis' => 'nullable|string|in:dus,pack,pcs',
            'jenis_pembayaran_id' => 'required|exists:jenis_pembayarans,id',
            'diskon_potongan' => 'nullable|integer|min:0',
            'ppn' => 'nullable|numeric|min:0|max:100',
            'hari_cair_kredit' => 'nullable|integer|min:0',
            'hari_cair_giro' => 'nullable|date_format:Y-m-d',
            'no_giro' => 'nullable|string|max:100',
            'keterangan' => 'nullable|string|max:1000',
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

        foreach ($validated['items'] as $itemIndex => $item) {
            $this->validateBonusRows(
                $item['bonus'] ?? [],
                "items.{$itemIndex}.bonus"
            );
        }
        $this->validateBonusRows($validated['bonus'] ?? []);

        $purchaseLedger = DB::transaction(function () use ($validated) {
            $distributor = Distributor::findOrFail($validated['distributor_id']);
            $productIds = collect($validated['items'])
                ->pluck('barang_id')
                ->concat(collect($validated['items'])->flatMap(fn ($item) => $item['bonus'] ?? [])->pluck('barang_id'))
                ->concat(collect($validated['bonus'] ?? [])->pluck('barang_id'))
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort()
                ->values();
            $unitConfigurations = collect();
            if (config('features.custom_units', false)) {
                $unitIds = Barang::whereIn('id', $productIds)->whereNotNull('id_satuan')->distinct()->pluck('id_satuan');
                $unitConfigurations = \App\Models\Satuan::whereIn('id', $unitIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
            }
            $products = Barang::query()
                ->with('satuan')
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $products->each(fn (Barang $barang) => \App\Services\MasterDataUsage::requireActive($barang, 'is_active'));
            if (config('features.custom_units', false)) {
                $products->each(fn (Barang $barang) => $barang->setLockedUnitConfiguration($unitConfigurations, 'items'));
                foreach ($validated['items'] as $index => $item) {
                    $products->get((int) $item['barang_id'])->requireSelectableUnit($item['jenis'], "items.{$index}.jenis");
                    foreach (($item['bonus'] ?? []) as $bonusIndex => $bonus) {
                        if (!empty($bonus['barang_id'])) {
                            $products->get((int) $bonus['barang_id'])->requireSelectableUnit($bonus['jenis'], "items.{$index}.bonus.{$bonusIndex}.jenis");
                        }
                    }
                }
                foreach (($validated['bonus'] ?? []) as $index => $bonus) {
                    if (!empty($bonus['barang_id'])) {
                        $products->get((int) $bonus['barang_id'])->requireSelectableUnit($bonus['jenis'], "bonus.{$index}.jenis");
                    }
                }
            }
            $initialStock = $products->map(fn (Barang $barang) => $this->stockSnapshot($barang));
            $initialModal = $products->map(fn (Barang $barang) => (int) $barang->harga_modal);
            $baseQuantityDus = $products->mapWithKeys(fn (Barang $barang) => [
                $barang->id => $this->stockQuantityInDus($barang, $initialStock[$barang->id]),
            ])->all();
            $preparedItems = [];
            $subtotal = 0;

            foreach ($validated['items'] as $index => $item) {
                $barang = $products->get((int) $item['barang_id']);

                $this->ensureProductNameMatches($barang, $item['nama_barang'], "items.{$index}.nama_barang");

                $qty = (int) $item['qty'];
                $jenis = Str::lower($item['jenis']);
                $hargaBeli = (int) $item['harga_beli'];
                $discRp = (int) ($item['disc_rp'] ?? 0);
                $disc1 = (float) ($item['disc_1'] ?? 0);
                $disc2 = (float) ($item['disc_2'] ?? 0);
                $disc3 = (float) ($item['disc_3'] ?? 0);

                $totalHarga = DiscountCalculator::lineTotal(
                    $qty,
                    $hargaBeli,
                    $discRp,
                    [$disc1, $disc2, $disc3],
                );

                $stockBefore = [
                    'dus' => (int) $barang->qtystok,
                    'pack' => (int) ($barang->stok_sub ?? 0),
                    'pcs' => (int) ($barang->stok_super_sub ?? 0),
                ];
                $hargaBefore = (int) $initialModal[$barang->id];

                $stockColumn = $this->stockColumnForUnit($jenis);
                $barang->{$stockColumn} = $stockBefore[$jenis] + $qty;
                $barang->normalizeStockToDus();
                $barang->save();

                $preparedItems[] = [
                    'barang_id' => $barang->id,
                    'nama_barang' => $barang->nama_barang,
                    'qty' => $qty,
                    'satuan' => $jenis,
                    'harga_beli' => $hargaBeli,
                    'harga_beli_sebelum' => $hargaBefore,
                    'disc_rp' => $discRp,
                    'disc_1' => $disc1,
                    'disc_2' => $disc2,
                    'disc_3' => $disc3,
                    'total_harga' => $totalHarga,
                    'stok_sebelum' => $stockBefore,
                    'stok_sesudah' => [
                        'dus' => (int) $barang->qtystok,
                        'pack' => (int) ($barang->stok_sub ?? 0),
                        'pcs' => (int) ($barang->stok_super_sub ?? 0),
                    ],
                    'bonus' => [],
                ];
                if (config('features.custom_units', false)) {
                    $preparedItems[array_key_last($preparedItems)]['nama_satuan'] = $barang->unitLabelForTransaction($jenis);
                    $preparedItems[array_key_last($preparedItems)]['custom_unit_snapshot'] = 'custom-v1';
                }
                $subtotal += $totalHarga;
            }

            foreach ($preparedItems as $index => &$preparedItem) {
                $preparedItem['bonus'] = $this->applyBonusStock(
                    $validated['items'][$index]['bonus'] ?? [],
                    "items.{$index}.bonus",
                    $products
                );
            }
            unset($preparedItem);

            $preparedBonus = $this->applyBonusStock($validated['bonus'] ?? [], 'bonus', $products);
            $diskonPotongan = (int) ($validated['diskon_potongan'] ?? 0);
            $ppn = (float) ($validated['ppn'] ?? 0);
            $totalSetelahPotongan = max(0, $subtotal - $diskonPotongan);
            $nilaiPpn = max(0, (int) round($totalSetelahPotongan * ($ppn / 100)));
            $grandTotal = $totalSetelahPotongan + $nilaiPpn;

            $this->applyWeightedAverageModal(
                $products,
                $baseQuantityDus,
                $initialModal->all(),
                $preparedItems,
                $preparedBonus,
                $diskonPotongan,
            );
            foreach ($products as $barang) {
                $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
                $barang->save();
            }

            PembelianBarang::create([
                'kd_nota_p' => $validated['kd_nota_p'],
                'distributor_id' => $distributor->id,
                'items' => $preparedItems,
                'grand_total' => $grandTotal,
                'bonus' => $preparedBonus,
            ]);

            $jenisPembayaran = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id']);
            $jenisNama = Str::lower(trim($jenisPembayaran->nama_jenis));
            $isPaid = in_array($jenisNama, ['cash', 'tunai', 'kas', 'transfer'], true);

            $dataBelibarang = [
                'kd_nota_p' => $validated['kd_nota_p'],
                'user_id' => auth()->id(),
                'nama_user' => auth()->user()->name,
                'distributor_id' => $distributor->id,
                'nama_distributor' => $distributor->nama_distributor,
                'info_distributor' => [
                    'id' => $distributor->id,
                    'nama_distributor' => $distributor->nama_distributor,
                    'no_telp' => $distributor->no_telp,
                ],
                'jenis_pembayaran_id' => $jenisPembayaran->id,
                'diskon_potongan' => $diskonPotongan,
                'ppn' => $ppn,
                'nilai_ppn' => $nilaiPpn,
                'total_bayar' => $grandTotal,
                'sts_lunas' => $isPaid,
                'sts_batal' => false,
                'tgl_lunas' => $isPaid ? now() : null,
                'keterangan' => $validated['keterangan'] ?? null,
                'bonus' => $preparedBonus,
            ];

            if ($jenisNama === 'kredit' && isset($validated['hari_cair_kredit'])) {
                $dataBelibarang['tgl_cairkredit'] = now()->addDays((int) $validated['hari_cair_kredit']);
            }

            if ($jenisNama === 'giro' && isset($validated['hari_cair_giro'])) {
                $dataBelibarang['tgl_cairgiro'] = $validated['hari_cair_giro'];
            }

            $ledger = TblBelibarang::create($dataBelibarang);
            $balance = app(FinancialBalanceService::class)->syncPurchase($ledger);
            if ($balance?->isGiro()) {
                app(GiroHoldService::class)->recordOriginal($balance, $validated['no_giro']);
            }

            return $ledger;
        }, 3);

        return redirect()->route('pembelian_barang.rekap')
            ->with('success', 'Data pembelian barang berhasil disimpan dan stok telah diperbarui.');
    }

    public function rekap(Request $request)
    {
        $request->validate([
            'search' => 'nullable|string|max:100',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'distributor' => 'nullable|string|max:100',
            'distributor_id' => 'nullable|integer|exists:distributors,id',
            'status' => 'nullable|in:batal,lunas,belum_lunas,sebagian',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $filters = $request->only(['search', 'from_date', 'to_date', 'distributor', 'distributor_id', 'status', 'per_page']);
        $filters['per_page'] = (int) ($filters['per_page'] ?? 10);

        $query = PembelianBarang::with([
            'distributor',
            'tblBelibarang.jenisPembayaran',
            'financialBalance',
        ]);

        if (!empty($filters['search'])) {
            $search = mb_strtolower(trim($filters['search']));
            if ($search !== '') {
                $query->where(function ($nested) use ($search) {
                    $nested->whereRaw('LOWER(kd_nota_p) like ?', ["%{$search}%"])
                        ->orWhereHas('distributor', fn ($distributor) => $distributor->whereRaw(
                            'LOWER(nama_distributor) like ?',
                            ["%{$search}%"]
                        ));
                });
            }
        }

        if (!empty($filters['from_date'])) {
            \App\Queries\ReportDateRange::apply($query, 'created_at', $filters['from_date'], null);
        }

        if (!empty($filters['to_date'])) {
            \App\Queries\ReportDateRange::apply($query, 'created_at', null, $filters['to_date']);
        }

        if (!empty($filters['distributor_id'])) {
            $query->where('distributor_id', $filters['distributor_id']);
        } elseif (!empty($filters['distributor'])) {
            $distributorSearch = mb_strtolower(trim($filters['distributor']));
            if ($distributorSearch !== '') {
                $query->whereHas('distributor', fn ($distributor) => $distributor->whereRaw(
                    'LOWER(nama_distributor) like ?',
                    ["%{$distributorSearch}%"]
                ));
            }
        }

        if (!empty($filters['status'])) {
            $query->whereHas('tblBelibarang', function ($ledger) use ($filters) {
                $ledger->where('sts_batal', $filters['status'] === 'batal');

                if ($filters['status'] === 'lunas') {
                    $ledger->where('sts_lunas', true);
                } elseif ($filters['status'] === 'belum_lunas') {
                    $ledger->where('sts_lunas', false);
                }
            });
            if ($filters['status'] === 'sebagian') {
                $query->whereHas('financialBalance', fn ($balance) => $balance->where('status', FinancialBalance::STATUS_PARTIAL));
            }
        }

        $pembelian = $query->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->appends($request->query());
        $distributors = empty($filters['distributor_id']) ? collect() : Distributor::whereKey($filters['distributor_id'])->get(['id', 'nama_distributor']);

        return view('pembelian-barang.rekap', compact('pembelian', 'distributors'))
            ->with([
                'from_date' => $filters['from_date'] ?? null,
                'to_date' => $filters['to_date'] ?? null,
                'distributor' => $filters['distributor'] ?? null,
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'per_page' => $filters['per_page'],
            ]);
    }

    public function printSelected(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:pembelian_barangs,id',
        ]);

        $ids = collect($validated['ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $records = PembelianBarang::with([
            'distributor',
            'tblBelibarang.jenisPembayaran',
        ])
            ->whereIn('id', $ids)
            ->orderBy('created_at')
            ->orderBy('kd_nota_p')
            ->get();

        if ($records->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'ids' => 'Salah satu nota barang masuk yang dipilih tidak ditemukan.',
            ]);
        }

        $financialBalances = FinancialBalance::query()
            ->where('account_type', FinancialBalance::TYPE_PAYABLE)
            ->where('source_type', FinancialBalance::SOURCE_PURCHASE)
            ->whereIn('source_id', $records->pluck('tblBelibarang.id')->filter())
            ->get()
            ->keyBy('source_id');

        return view('pembelian-barang.cetak-rekap', [
            'records' => $records,
            'financialBalances' => $financialBalances,
            'dateFrom' => $records->min('created_at'),
            'dateTo' => $records->max('created_at'),
        ]);
    }

    public function printSingle(PembelianBarang $pembelianBarang)
    {
        $pembelianBarang->load([
            'distributor',
            'tblBelibarang.jenisPembayaran',
            'tblBelibarang.user',
            'financialBalance.pelunasans',
            'financialBalance.giroHolds.payments',
        ]);

        return view('pembelian-barang.cetak', compact('pembelianBarang'));
    }

    public function show(PembelianBarang $pembelianBarang)
    {
        $pembelianBarang->load([
            'distributor',
            'tblBelibarang.jenisPembayaran',
            'tblBelibarang.user',
            'financialBalance.pelunasans',
            'financialBalance.giroHolds.payments',
        ]);

        return view('pembelian-barang.show', compact('pembelianBarang'));
    }

    public function edit(PembelianBarang $pembelianBarang)
    {
        $pembelianBarang->load('tblBelibarang');

        if ($pembelianBarang->tblBelibarang?->sts_batal) {
            return redirect()->route('pembelian_barang.show', $pembelianBarang)
                ->withErrors(['pembelian' => 'Transaksi barang masuk yang dibatalkan tidak dapat diedit.']);
        }

        $pembelianBarang->items = $this->resolveLegacyPurchaseItems($pembelianBarang->items ?? []);
        $distributors = Distributor::whereKey(old('distributor_id', $pembelianBarang->distributor_id))->get(['id', 'nama_distributor']);
        $existingProductIds = array_keys($this->purchaseStockTotals(
            $pembelianBarang->items ?? [],
            $pembelianBarang->bonus ?? $pembelianBarang->tblBelibarang?->bonus ?? [],
        ));
        $barangs = Barang::where(fn ($products) => $products->active()->orWhereIn('id', $existingProductIds))
            ->when(config('features.custom_units', false), fn ($query) => $query->with('satuan'))
            ->orderBy('nama_barang')->get([
            'id',
            'nama_barang',
            'id_satuan',
            'harga_modal',
            'qtystok',
            'stok_sub',
            'stok_super_sub',
        ]);
        $jenisPembayarans = JenisPembayaran::orderBy('nama_jenis')->get();

        return view(config('features.custom_units', false) ? 'pembelian-barang.create-custom' : 'pembelian-barang.create', compact(
            'pembelianBarang',
            'distributors',
            'barangs',
            'jenisPembayarans'
        ));
    }

    public function update(Request $request, PembelianBarang $pembelianBarang)
    {
        $validated = $request->validate([
            'kd_nota_p' => [
                'required',
                'string',
                'max:255',
                'unique:pembelian_barangs,kd_nota_p,'.$pembelianBarang->id,
            ],
            'distributor_id' => 'required|exists:distributors,id',
            'items' => 'required|array|min:1',
            'items.*.barang_id' => 'required|integer|exists:barangs,id',
            'items.*.nama_barang' => 'required|string|max:255',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.jenis' => 'required|string|in:dus,pack,pcs',
            'items.*.harga_beli' => 'required|integer|min:0',
            'items.*.disc_rp' => 'nullable|integer|min:0',
            'items.*.disc_1' => 'nullable|numeric|min:0|max:100',
            'items.*.disc_2' => 'nullable|numeric|min:0|max:100',
            'items.*.disc_3' => 'nullable|numeric|min:0|max:100',
            'items.*.bonus' => 'nullable|array',
            'items.*.bonus.*.barang_id' => 'nullable|integer|exists:barangs,id',
            'items.*.bonus.*.nama_barang' => 'nullable|string|max:255',
            'items.*.bonus.*.qty' => 'nullable|integer|min:0',
            'items.*.bonus.*.jenis' => 'nullable|string|in:dus,pack,pcs',
            'bonus' => 'nullable|array',
            'bonus.*.barang_id' => 'nullable|integer|exists:barangs,id',
            'bonus.*.nama_barang' => 'nullable|string|max:255',
            'bonus.*.qty' => 'nullable|integer|min:0',
            'bonus.*.jenis' => 'nullable|string|in:dus,pack,pcs',
            'jenis_pembayaran_id' => 'required|exists:jenis_pembayarans,id',
            'diskon_potongan' => 'nullable|integer|min:0',
            'ppn' => 'nullable|numeric|min:0|max:100',
            'hari_cair_kredit' => 'nullable|integer|min:0',
            'hari_cair_giro' => 'nullable|date_format:Y-m-d',
            'no_giro' => 'nullable|string|max:100',
            'keterangan' => 'nullable|string|max:1000',
        ]);

        $paymentName = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id'])->nama_jenis;
        if (app(FinancialBalanceService::class)->isGiroPaymentName($paymentName)) {
            $request->validate(['hari_cair_giro' => 'required|date_format:Y-m-d', 'no_giro' => 'required|string|max:100']);
        } elseif (app(FinancialBalanceService::class)->isCreditPaymentName($paymentName)) {
            $request->validate(['hari_cair_kredit' => 'required|integer|min:0']);
        }
        $validated['no_giro'] = app(FinancialBalanceService::class)
            ->validatedGiroNumber($paymentName, $validated['no_giro'] ?? null);

        if ($validated['kd_nota_p'] !== $pembelianBarang->kd_nota_p) {
            throw ValidationException::withMessages([
                'kd_nota_p' => 'Nomor transaksi barang masuk tidak dapat diubah.',
            ]);
        }

        foreach ($validated['items'] as $itemIndex => $item) {
            $this->validateBonusRows(
                $item['bonus'] ?? [],
                "items.{$itemIndex}.bonus"
            );
        }
        $this->validateBonusRows($validated['bonus'] ?? []);

        $purchaseLedger = DB::transaction(function () use ($validated, $pembelianBarang) {
            $purchase = PembelianBarang::query()
                ->lockForUpdate()
                ->findOrFail($pembelianBarang->id);
            $ledger = TblBelibarang::query()
                ->where('kd_nota_p', $purchase->kd_nota_p)
                ->lockForUpdate()
                ->firstOrFail();

            if ($ledger->sts_batal) {
                throw ValidationException::withMessages([
                    'pembelian' => 'Transaksi barang masuk yang dibatalkan tidak dapat diedit.',
                ]);
            }

            $balance = FinancialBalance::query()
                ->where('account_type', FinancialBalance::TYPE_PAYABLE)
                ->where('source_type', FinancialBalance::SOURCE_PURCHASE)
                ->where('source_id', $ledger->id)
                ->lockForUpdate()
                ->first();
            if ($balance?->giroHolds()->exists()) {
                throw ValidationException::withMessages([
                    'pembelian' => 'Transaksi tidak dapat diedit setelah Giro masuk ke Hold Giro.',
                ]);
            }
            $appliedAmount = $balance
                ? (int) $balance->paid_amount + (int) $balance->deduction_amount
                : 0;
            $hasFinancialHistory = $balance
                && ($balance->potongNotas()->exists() || $balance->pelunasans()->exists());
            $isAutomaticImmediateBalance = $balance
                && app(FinancialBalanceService::class)->isImmediatePaymentName($balance->payment_type)
                && !$hasFinancialHistory;

            if ($appliedAmount > 0 && !$isAutomaticImmediateBalance) {
                throw ValidationException::withMessages([
                    'pembelian' => 'Transaksi tidak dapat diedit karena pembayaran atau potongan utang sudah dicatat.',
                ]);
            }

            $oldItems = $this->resolveLegacyPurchaseItems($purchase->items ?? []);
            foreach ($oldItems as $oldItem) {
                if (empty($oldItem['barang_id'])) {
                    throw ValidationException::withMessages([
                        'items' => 'Barang lama tidak cocok dengan Data Barang; transaksi tidak dapat diedit dengan aman.',
                    ]);
                }
            }
            $oldBonus = $purchase->bonus ?? $ledger->bonus ?? [];
            $oldItemBonuses = collect($oldItems)
                ->flatMap(fn ($item) => $item['bonus'] ?? [])
                ->values();
            $newItemBonuses = collect($validated['items'])
                ->flatMap(fn ($item) => $item['bonus'] ?? [])
                ->values();
            $newBonusRows = collect($validated['bonus'] ?? [])
                ->filter(fn ($bonus) => !empty($bonus['barang_id']) || (int) ($bonus['qty'] ?? 0) > 0)
                ->values()
                ->all();
            $affectedProductIds = collect($oldItems)
                ->concat($oldItemBonuses)
                ->concat($oldBonus)
                ->concat($validated['items'])
                ->concat($newItemBonuses)
                ->concat($newBonusRows)
                ->pluck('barang_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort()
                ->values();
            $unitConfigurations = collect();
            if (config('features.custom_units', false)) {
                $unitIds = Barang::whereIn('id', $affectedProductIds)->whereNotNull('id_satuan')->distinct()->pluck('id_satuan');
                $unitConfigurations = \App\Models\Satuan::whereIn('id', $unitIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
            }
            $products = Barang::query()
                ->with('satuan')
                ->whereIn('id', $affectedProductIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if (config('features.custom_units', false)) {
                $products->each(fn (Barang $barang) => $barang->setLockedUnitConfiguration($unitConfigurations, 'items'));
            }

            if ($products->count() !== $affectedProductIds->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Salah satu barang pada transaksi lama sudah tidak tersedia di data master.',
                ]);
            }

            foreach ($validated['items'] as $index => $item) {
                $this->ensureProductNameMatches(
                    $products->get((int) $item['barang_id']),
                    $item['nama_barang'],
                    "items.{$index}.nama_barang"
                );
            }
            foreach ($newBonusRows as $index => $bonus) {
                $this->ensureProductNameMatches(
                    $products->get((int) $bonus['barang_id']),
                    $bonus['nama_barang'],
                    "bonus.{$index}.nama_barang"
                );
            }
            foreach ($validated['items'] as $itemIndex => $item) {
                foreach (($item['bonus'] ?? []) as $bonusIndex => $bonus) {
                    if (empty($bonus['barang_id']) && (int) ($bonus['qty'] ?? 0) === 0) {
                        continue;
                    }
                    $this->ensureProductNameMatches(
                        $products->get((int) $bonus['barang_id']),
                        $bonus['nama_barang'],
                        "items.{$itemIndex}.bonus.{$bonusIndex}.nama_barang"
                    );
                }
            }

            $stockBefore = $products->map(fn (Barang $barang) => $this->stockSnapshot($barang));
            $modalBefore = $products->map(fn (Barang $barang) => (int) $barang->harga_modal)->all();
            $oldStock = $this->purchaseStockTotals($oldItems, $oldBonus);
            $newStock = $this->purchaseStockTotals($validated['items'], $newBonusRows);
            $baseQuantityDus = [];
            foreach ($products as $productId => $barang) {
                $currentQuantityDus = $this->stockQuantityInDus($barang, $stockBefore[$productId]);
                $oldPurchaseQuantityDus = $this->unitTotalsQuantityInDus(
                    $barang,
                    $oldStock[$productId] ?? []
                );
                $baseQuantityDus[$productId] = max(0, $currentQuantityDus - $oldPurchaseQuantityDus);
            }

            foreach ($affectedProductIds as $productId) {
                $barang = $products->get($productId);
                $stockChanged = false;
                foreach (['dus', 'pack', 'pcs'] as $unit) {
                    $oldQty = (int) ($oldStock[$productId][$unit] ?? 0);
                    $newQty = (int) ($newStock[$productId][$unit] ?? 0);
                    $delta = $newQty - $oldQty;
                    $stockChanged = $stockChanged || $delta !== 0;
                    if ($delta !== 0) {
                        \App\Services\MasterDataUsage::requireActive($barang, 'items');
                    }
                    $stockColumn = $this->stockColumnForUnit($unit);
                    if ($delta < 0) {
                        $barang->restoreCustomUnitForReversal($unit, abs($delta));
                    }
                    $currentStock = (int) ($barang->{$stockColumn} ?? 0);
                    $nextStock = $currentStock + $delta;

                    if ($nextStock < 0) {
                        throw ValidationException::withMessages([
                            'items' => "QTY {$barang->nama_barang} ({$unit}) tidak dapat dikurangi. Stok dari transaksi lama sudah terpakai dan stok saat ini hanya {$currentStock}.",
                        ]);
                    }

                    $barang->{$stockColumn} = $nextStock;
                }
                if (!$barang->satuan?->custom_units || $stockChanged) {
                    $barang->normalizeStockToDus();
                }
            }

            $oldPriceBefore = collect($oldItems)
                ->groupBy(fn ($item) => (int) ($item['barang_id'] ?? 0))
                ->map(fn ($items) => (int) ($items->first()['harga_beli_sebelum']
                    ?? $products->get((int) $items->first()['barang_id'])?->harga_modal
                    ?? 0));
            $preparedItems = [];
            $subtotal = 0;

            foreach ($validated['items'] as $item) {
                $barang = $products->get((int) $item['barang_id']);
                $qty = (int) $item['qty'];
                $jenis = Str::lower($item['jenis']);
                $hargaBeli = (int) $item['harga_beli'];
                $discRp = (int) ($item['disc_rp'] ?? 0);
                $disc1 = (float) ($item['disc_1'] ?? 0);
                $disc2 = (float) ($item['disc_2'] ?? 0);
                $disc3 = (float) ($item['disc_3'] ?? 0);
                $totalHarga = $this->calculatePurchaseLineTotal(
                    $qty,
                    $hargaBeli,
                    $discRp,
                    [$disc1, $disc2, $disc3]
                );

                $preparedItems[] = [
                    'barang_id' => $barang->id,
                    'nama_barang' => $barang->nama_barang,
                    'qty' => $qty,
                    'satuan' => $jenis,
                    'harga_beli' => $hargaBeli,
                    'harga_beli_sebelum' => (int) ($oldPriceBefore[$barang->id] ?? $barang->harga_modal),
                    'disc_rp' => $discRp,
                    'disc_1' => $disc1,
                    'disc_2' => $disc2,
                    'disc_3' => $disc3,
                    'total_harga' => $totalHarga,
                    'bonus' => [],
                ];
                $subtotal += $totalHarga;
            }

            foreach ($preparedItems as $index => &$preparedItem) {
                $preparedItem['bonus'] = $this->prepareBonusRows(
                    $validated['items'][$index]['bonus'] ?? [],
                    $products,
                    "items.{$index}.bonus"
                );
            }
            unset($preparedItem);

            $preparedBonus = [];
            foreach ($newBonusRows as $bonus) {
                $barang = $products->get((int) $bonus['barang_id']);
                $qty = (int) $bonus['qty'];
                $jenis = Str::lower($bonus['jenis']);
                $hargaModalSnapshot = (int) $barang->harga_modal;
                $preparedBonus[] = [
                    'barang_id' => $barang->id,
                    'nama_barang' => $barang->nama_barang,
                    'qty' => $qty,
                    'jenis' => $jenis,
                    'harga_modal_snapshot' => $hargaModalSnapshot,
                    'total_nilai' => $hargaModalSnapshot * $qty,
                ];
            }

            if (config('features.custom_units', false)) {
                $itemLabels = new \App\Services\HistoricalUnitLabels($oldItems);
                $itemBonusLabels = new \App\Services\HistoricalUnitLabels($oldItemBonuses->all());
                $bonusLabels = new \App\Services\HistoricalUnitLabels($oldBonus);
                foreach ($preparedItems as $index => &$preparedItem) {
                    $preparedItem['nama_satuan'] = $itemLabels->label($products->get((int) $preparedItem['barang_id']), $preparedItem['satuan'], "items.{$index}.jenis");
                    $preparedItem['custom_unit_snapshot'] = 'custom-v1';
                    foreach ($preparedItem['bonus'] as $bonusIndex => &$bonus) {
                        $bonus['nama_satuan'] = $itemBonusLabels->label($products->get((int) $bonus['barang_id']), $bonus['jenis'], "items.{$index}.bonus.{$bonusIndex}.jenis");
                        $bonus['custom_unit_snapshot'] = 'custom-v1';
                    }
                    unset($bonus);
                }
                unset($preparedItem);
                foreach ($preparedBonus as $index => &$bonus) {
                    $bonus['nama_satuan'] = $bonusLabels->label($products->get((int) $bonus['barang_id']), $bonus['jenis'], "bonus.{$index}.jenis");
                    $bonus['custom_unit_snapshot'] = 'custom-v1';
                }
                unset($bonus);
            }
            $diskonPotongan = (int) ($validated['diskon_potongan'] ?? 0);
            $this->applyWeightedAverageModal(
                $products,
                $baseQuantityDus,
                $modalBefore,
                $preparedItems,
                $preparedBonus,
                $diskonPotongan,
            );

            foreach ($products as $barang) {
                $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
                $barang->save();
            }

            $stockAfter = $products->map(fn (Barang $barang) => $this->stockSnapshot($barang));
            foreach ($preparedItems as &$item) {
                $item['stok_sebelum'] = $stockBefore[$item['barang_id']];
                $item['stok_sesudah'] = $stockAfter[$item['barang_id']];
            }
            unset($item);
            foreach ($preparedBonus as &$bonus) {
                $bonus['stok_sebelum'] = $stockBefore[$bonus['barang_id']];
                $bonus['stok_sesudah'] = $stockAfter[$bonus['barang_id']];
            }
            unset($bonus);

            $ppn = (float) ($validated['ppn'] ?? 0);
            $totalSetelahPotongan = max(0, $subtotal - $diskonPotongan);
            $nilaiPpn = max(0, (int) round($totalSetelahPotongan * ($ppn / 100)));
            $grandTotal = $totalSetelahPotongan + $nilaiPpn;
            $distributor = Distributor::findOrFail($validated['distributor_id']);
            $jenisPembayaran = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id']);
            $jenisNama = Str::lower(trim($jenisPembayaran->nama_jenis));
            $isPaid = app(FinancialBalanceService::class)
                ->isImmediatePaymentName($jenisPembayaran->nama_jenis);

            if ($isPaid && $balance) {
                if ($hasFinancialHistory) {
                    throw ValidationException::withMessages([
                        'jenis_pembayaran_id' => 'Jenis pembayaran tidak dapat diubah menjadi tunai karena sudah memiliki riwayat pembayaran atau potongan.',
                    ]);
                }
                $balance->delete();
            }

            $purchase->update([
                'distributor_id' => $distributor->id,
                'items' => $preparedItems,
                'grand_total' => $grandTotal,
                'bonus' => $preparedBonus,
            ]);
            $ledger->update([
                'distributor_id' => $distributor->id,
                'nama_distributor' => $distributor->nama_distributor,
                'info_distributor' => [
                    'id' => $distributor->id,
                    'nama_distributor' => $distributor->nama_distributor,
                    'no_telp' => $distributor->no_telp,
                ],
                'jenis_pembayaran_id' => $jenisPembayaran->id,
                'diskon_potongan' => $diskonPotongan,
                'ppn' => $ppn,
                'nilai_ppn' => $nilaiPpn,
                'total_bayar' => $grandTotal,
                'tgl_cairkredit' => $jenisNama === 'kredit' && isset($validated['hari_cair_kredit'])
                    ? now()->addDays((int) $validated['hari_cair_kredit'])
                    : null,
                'tgl_cairgiro' => $jenisNama === 'giro' && isset($validated['hari_cair_giro'])
                    ? $validated['hari_cair_giro']
                    : null,
                'sts_lunas' => $isPaid,
                'tgl_lunas' => $isPaid ? ($ledger->tgl_lunas ?? now()) : null,
                'keterangan' => $validated['keterangan'] ?? null,
                'bonus' => $preparedBonus,
            ]);

            $updatedLedger = $ledger->fresh(['distributor', 'jenisPembayaran']);
            $balance = app(FinancialBalanceService::class)->syncPurchase($updatedLedger);
            if ($balance?->isGiro()) {
                app(GiroHoldService::class)->recordOriginal($balance, $validated['no_giro']);
            }

            return $updatedLedger;
        }, 3);

        return redirect()->route('pembelian_barang.show', $pembelianBarang)
            ->with('success', 'Data barang masuk berhasil diperbarui dan selisih stok telah disesuaikan.');
    }

    public function getBarangByName($nama_barang)
    {
        $barang = Barang::active()->where('nama_barang', $nama_barang)->first([
            'id',
            'nama_barang',
            'harga_modal',
            'qtystok',
            'stok_sub',
            'stok_super_sub',
        ]);

        if (!$barang) {
            return response()->json(['barang' => null], 404);
        }

        return response()->json(['barang' => $barang]);
    }

    /**
     * Kept for compatibility with the prepared route. Cost changes are now
     * deferred until the purchase transaction is successfully committed.
     */
    public function updateHargaModal(Request $request)
    {
        $request->validate([
            'barang_id' => 'required|integer|exists:barangs,id',
            'harga_modal' => 'required|integer|min:0',
        ]);

        return response()->json([
            'success' => true,
            'deferred' => true,
            'message' => 'Harga modal akan diperbarui saat transaksi disimpan.',
        ]);
    }

    private function generateKodeNota(): string
    {
        $prefix = 'PB-PMD/'.now()->format('my').'-';
        $lastCode = PembelianBarang::where('kd_nota_p', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('kd_nota_p');

        $nextNumber = 1;
        if ($lastCode && preg_match('/(\d+)$/', $lastCode, $matches)) {
            $nextNumber = (int) $matches[1] + 1;
        }

        return $prefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    private function validateBonusRows(array $bonusRows, string $fieldPrefix = 'bonus'): void
    {
        $seenProducts = [];

        foreach ($bonusRows as $index => $bonus) {
            $hasAnyValue = !empty($bonus['barang_id'])
                || !empty(trim((string) ($bonus['nama_barang'] ?? '')))
                || (int) ($bonus['qty'] ?? 0) > 0
                || !empty($bonus['jenis']);

            if (!$hasAnyValue) {
                continue;
            }

            $messages = [];
            if (empty($bonus['barang_id']) || empty(trim((string) ($bonus['nama_barang'] ?? '')))) {
                $messages["{$fieldPrefix}.{$index}.nama_barang"] = 'Pilih barang bonus yang valid.';
            }
            if ((int) ($bonus['qty'] ?? 0) < 1) {
                $messages["{$fieldPrefix}.{$index}.qty"] = 'QTY bonus minimal 1.';
            }
            if (empty($bonus['jenis'])) {
                $messages["{$fieldPrefix}.{$index}.jenis"] = 'Satuan bonus wajib dipilih.';
            }

            if (!$messages) {
                $key = (int) $bonus['barang_id'].'|'.Str::lower($bonus['jenis']);
                if (isset($seenProducts[$key])) {
                    $messages["{$fieldPrefix}.{$index}.barang_id"] = 'Barang dan satuan bonus yang sama tidak boleh dipilih dua kali dalam satu nota.';
                }
                $seenProducts[$key] = true;
            }

            if ($messages) {
                throw ValidationException::withMessages($messages);
            }
        }
    }

    private function applyBonusStock(array $bonusRows, string $fieldPrefix = 'bonus', $products = null): array
    {
        $preparedBonus = [];

        foreach ($bonusRows as $bonusIndex => $bonus) {
            if (empty($bonus['barang_id']) && (int) ($bonus['qty'] ?? 0) === 0) {
                continue;
            }

            $barang = $products
                ? $products->get((int) $bonus['barang_id'])
                : Barang::query()
                    ->with('satuan')
                    ->whereKey($bonus['barang_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

            $this->ensureProductNameMatches(
                $barang,
                $bonus['nama_barang'],
                "{$fieldPrefix}.{$bonusIndex}.nama_barang"
            );

            $qty = (int) $bonus['qty'];
            $jenis = Str::lower($bonus['jenis']);
            $hargaModalSnapshot = (int) $barang->harga_modal;
            $stockBefore = [
                'dus' => (int) $barang->qtystok,
                'pack' => (int) ($barang->stok_sub ?? 0),
                'pcs' => (int) ($barang->stok_super_sub ?? 0),
            ];

            if ($jenis === 'dus') {
                $barang->qtystok = $stockBefore['dus'] + $qty;
            } elseif ($jenis === 'pack') {
                $barang->stok_sub = $stockBefore['pack'] + $qty;
            } else {
                $barang->stok_super_sub = $stockBefore['pcs'] + $qty;
            }

            $barang->normalizeStockToDus();
            $barang->save();

            $preparedBonus[] = [
                'barang_id' => $barang->id,
                'nama_barang' => $barang->nama_barang,
                'qty' => $qty,
                'jenis' => $jenis,
                'harga_modal_snapshot' => $hargaModalSnapshot,
                'total_nilai' => $hargaModalSnapshot * $qty,
                'stok_sebelum' => $stockBefore,
                'stok_sesudah' => [
                    'dus' => (int) $barang->qtystok,
                    'pack' => (int) ($barang->stok_sub ?? 0),
                    'pcs' => (int) ($barang->stok_super_sub ?? 0),
                ],
            ];
            if (config('features.custom_units', false)) {
                $preparedBonus[array_key_last($preparedBonus)]['nama_satuan'] = $barang->unitLabelForTransaction($jenis);
                $preparedBonus[array_key_last($preparedBonus)]['custom_unit_snapshot'] = 'custom-v1';
            }
        }

        return $preparedBonus;
    }

    private function prepareBonusRows(
        array $bonusRows,
        $products,
        string $fieldPrefix = 'bonus'
    ): array {
        $preparedBonus = [];

        foreach ($bonusRows as $bonusIndex => $bonus) {
            if (empty($bonus['barang_id']) && (int) ($bonus['qty'] ?? 0) === 0) {
                continue;
            }

            $barang = $products->get((int) ($bonus['barang_id'] ?? 0));
            $this->ensureProductNameMatches(
                $barang,
                (string) ($bonus['nama_barang'] ?? ''),
                "{$fieldPrefix}.{$bonusIndex}.nama_barang"
            );

            $qty = (int) $bonus['qty'];
            $jenis = Str::lower($bonus['jenis']);
            $hargaModalSnapshot = (int) $barang->harga_modal;
            $preparedBonus[] = [
                'barang_id' => $barang->id,
                'nama_barang' => $barang->nama_barang,
                'qty' => $qty,
                'jenis' => $jenis,
                'harga_modal_snapshot' => $hargaModalSnapshot,
                'total_nilai' => $hargaModalSnapshot * $qty,
                'stok_sebelum' => $this->stockSnapshot($barang),
                'stok_sesudah' => $this->stockSnapshot($barang),
            ];
        }

        return $preparedBonus;
    }

    private function ensureProductNameMatches(Barang $barang, string $submittedName, string $field): void
    {
        if ($barang->nama_barang !== $submittedName) {
            throw ValidationException::withMessages([
                $field => 'Barang yang dipilih tidak sesuai dengan data master.',
            ]);
        }
    }

    private function stockColumnForUnit(string $unit): string
    {
        return match ($unit) {
            'dus' => 'qtystok',
            'pack' => 'stok_sub',
            'pcs' => 'stok_super_sub',
            default => throw ValidationException::withMessages([
                'items' => 'Satuan barang tidak valid.',
            ]),
        };
    }

    private function resolveLegacyPurchaseItems(array $items): array
    {
        $legacyIds = collect($items)->filter(fn ($item) => empty($item['barang_id']) && !empty($item['legacy_barang_id']))
            ->pluck('legacy_barang_id')->unique()->values();
        $products = Barang::whereIn('id', $legacyIds)->get(['id', 'nama_barang'])->keyBy('id');

        foreach ($items as &$item) {
            if (!empty($item['barang_id']) || empty($item['legacy_barang_id'])) {
                continue;
            }
            $product = $products->get((int) $item['legacy_barang_id']);
            if ($product && $product->nama_barang === ($item['nama_barang'] ?? null)) {
                $item['barang_id'] = $product->id;
            }
        }
        unset($item);

        return $items;
    }

    private function purchaseStockTotals(array $items, array $bonus): array
    {
        $totals = [];

        foreach ($items as $item) {
            $productId = (int) ($item['barang_id'] ?? 0);
            $unit = Str::lower((string) ($item['satuan'] ?? $item['jenis'] ?? ''));
            $qty = (int) ($item['qty'] ?? 0);
            if ($productId < 1 || !in_array($unit, ['dus', 'pack', 'pcs'], true) || $qty < 1) {
                continue;
            }

            $totals[$productId][$unit] = (int) ($totals[$productId][$unit] ?? 0) + $qty;

            foreach (($item['bonus'] ?? []) as $itemBonus) {
                $bonusProductId = (int) ($itemBonus['barang_id'] ?? 0);
                $bonusUnit = Str::lower((string) ($itemBonus['satuan'] ?? $itemBonus['jenis'] ?? ''));
                $bonusQty = (int) ($itemBonus['qty'] ?? 0);
                if ($bonusProductId < 1 || !in_array($bonusUnit, ['dus', 'pack', 'pcs'], true) || $bonusQty < 1) {
                    continue;
                }

                $totals[$bonusProductId][$bonusUnit] = (int) ($totals[$bonusProductId][$bonusUnit] ?? 0) + $bonusQty;
            }
        }

        foreach ($bonus as $item) {
            $productId = (int) ($item['barang_id'] ?? 0);
            $unit = Str::lower((string) ($item['satuan'] ?? $item['jenis'] ?? ''));
            $qty = (int) ($item['qty'] ?? 0);
            if ($productId < 1 || !in_array($unit, ['dus', 'pack', 'pcs'], true) || $qty < 1) {
                continue;
            }

            $totals[$productId][$unit] = (int) ($totals[$productId][$unit] ?? 0) + $qty;
        }

        return $totals;
    }

    /**
     * Recalculate master modal per Dus from the remaining stock and this receipt.
     * Nota potongan is allocated equally per paid input quantity; PPN is never
     * part of inventory cost, and bonus quantity contributes no purchase value.
     */
    private function applyWeightedAverageModal(
        $products,
        array $baseQuantityDus,
        array $baseModal,
        array $items,
        array $wholeNoteBonus,
        int $diskonPotongan,
    ): void {
        $netLineValues = $this->purchaseLineValuesAfterNotaDiscount($items, $diskonPotongan);
        $incomingValueByProduct = [];
        $incomingQuantityDusByProduct = [];

        foreach ($items as $index => $item) {
            $productId = (int) ($item['barang_id'] ?? 0);
            $barang = $products->get($productId);
            if (!$barang) {
                continue;
            }

            $qty = max(0, (int) ($item['qty'] ?? 0));
            $netLineValue = max(0, (float) ($netLineValues[$index] ?? 0));
            $unit = Str::lower((string) ($item['satuan'] ?? $item['jenis'] ?? ''));

            $incomingValueByProduct[$productId] = (float) ($incomingValueByProduct[$productId] ?? 0) + $netLineValue;
            $incomingQuantityDusByProduct[$productId] = (float) ($incomingQuantityDusByProduct[$productId] ?? 0)
                + $this->quantityInDus($barang, $unit, $qty);

            foreach (($item['bonus'] ?? []) as $bonus) {
                $this->addFreeBonusQuantity(
                    $products,
                    $bonus,
                    $incomingQuantityDusByProduct
                );
            }
        }

        foreach ($wholeNoteBonus as $bonus) {
            $this->addFreeBonusQuantity($products, $bonus, $incomingQuantityDusByProduct);
        }

        foreach ($products as $productId => $barang) {
            $startingQuantity = max(0, (float) ($baseQuantityDus[$productId] ?? 0));
            $incomingQuantity = max(0, (float) ($incomingQuantityDusByProduct[$productId] ?? 0));
            $totalQuantity = $startingQuantity + $incomingQuantity;
            if ($totalQuantity <= 0) {
                continue;
            }

            $startingValue = $startingQuantity * (int) ($baseModal[$productId] ?? $barang->harga_modal ?? 0);
            $incomingValue = max(0, (float) ($incomingValueByProduct[$productId] ?? 0));
            $averageModal = ($startingValue + $incomingValue) / $totalQuantity;
            $barang->harga_modal = (int) (
                round($averageModal / 100, 0, PHP_ROUND_HALF_UP) * 100
            );
        }
    }

    /**
     * Allocate nota potongan evenly per paid quantity, while capping any line
     * at zero cost and redistributing its unused discount across remaining lines.
     */
    private function purchaseLineValuesAfterNotaDiscount(array $items, int $diskonPotongan): array
    {
        $netValues = [];
        $quantities = [];
        foreach ($items as $index => $item) {
            $netValues[$index] = max(0, (float) ($item['total_harga'] ?? 0));
            $quantities[$index] = max(0, (int) ($item['qty'] ?? 0));
        }

        $discountRemaining = min(
            max(0, $diskonPotongan),
            array_sum($netValues),
        );

        while ($discountRemaining > 0.000001) {
            $activeIndexes = array_keys(array_filter(
                $netValues,
                fn ($value, $index) => $value > 0 && ($quantities[$index] ?? 0) > 0,
                ARRAY_FILTER_USE_BOTH,
            ));
            if (!$activeIndexes) {
                break;
            }

            $activeQuantity = array_sum(array_map(fn ($index) => $quantities[$index], $activeIndexes));
            if ($activeQuantity <= 0) {
                break;
            }

            $discountPerQuantity = $discountRemaining / $activeQuantity;
            $saturatedIndexes = array_values(array_filter(
                $activeIndexes,
                fn ($index) => $discountPerQuantity >= ($netValues[$index] / $quantities[$index]) - 0.000001,
            ));

            if (!$saturatedIndexes) {
                foreach ($activeIndexes as $index) {
                    $netValues[$index] = max(0, $netValues[$index] - ($discountPerQuantity * $quantities[$index]));
                }
                $discountRemaining = 0;
                break;
            }

            foreach ($saturatedIndexes as $index) {
                $discountRemaining -= $netValues[$index];
                $netValues[$index] = 0;
            }
        }

        return $netValues;
    }

    private function addFreeBonusQuantity($products, array $bonus, array &$quantityDusByProduct): void
    {
        $productId = (int) ($bonus['barang_id'] ?? 0);
        $barang = $products->get($productId);
        $qty = max(0, (int) ($bonus['qty'] ?? 0));
        if (!$barang || $qty === 0) {
            return;
        }

        $unit = Str::lower((string) ($bonus['satuan'] ?? $bonus['jenis'] ?? ''));
        $quantityDusByProduct[$productId] = (float) ($quantityDusByProduct[$productId] ?? 0)
            + $this->quantityInDus($barang, $unit, $qty);
    }

    private function stockQuantityInDus(Barang $barang, array $stock): float
    {
        return $this->unitTotalsQuantityInDus($barang, $stock);
    }

    private function unitTotalsQuantityInDus(Barang $barang, array $unitTotals): float
    {
        $quantity = 0.0;
        foreach (['dus', 'pack', 'pcs'] as $unit) {
            $quantity += $this->quantityInDus(
                $barang,
                $unit,
                max(0, (int) ($unitTotals[$unit] ?? 0))
            );
        }

        return $quantity;
    }

    private function quantityInDus(Barang $barang, string $unit, int|float $quantity): float
    {
        if ($quantity <= 0) {
            return 0.0;
        }

        $unit = Str::lower($unit);
        if ($unit === 'dus') {
            return (float) $quantity;
        }

        $unitsPerDus = match ($unit) {
            'pack' => (int) ($barang->satuan?->pack ?? 0),
            'pcs' => (int) ($barang->satuan?->pcs ?? 0),
            default => 0,
        };

        if ($unitsPerDus <= 0) {
            throw ValidationException::withMessages([
                'items' => "Konversi satuan {$unit} per Dus belum diatur untuk {$barang->nama_barang}.",
            ]);
        }

        return (float) $quantity / $unitsPerDus;
    }

    private function stockSnapshot(Barang $barang): array
    {
        return [
            'dus' => (int) $barang->qtystok,
            'pack' => (int) ($barang->stok_sub ?? 0),
            'pcs' => (int) ($barang->stok_super_sub ?? 0),
        ];
    }

    private function calculatePurchaseLineTotal(
        int $qty,
        int $price,
        int $discountPerUnit,
        array $percentageDiscounts
    ): int {
        return DiscountCalculator::lineTotal(
            $qty,
            $price,
            $discountPerUnit,
            $percentageDiscounts,
        );
    }
}
