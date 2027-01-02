<?php

namespace App\Http\Controllers;

use App\FinancialBalanceService;
use App\GiroHoldService;
use App\SalesIncentiveService;
use App\Models\PenjualanKantor;
use App\Models\Outlet;
use App\Models\Barang;
use App\Models\FinancialBalance;
use App\Models\JenisPembayaran;
use App\Models\SalesIncentiveSetting;
use App\Models\TblPenjualankantor;
use App\Support\DiscountCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PenjualanKantorController extends Controller
{
    private $transactionUnitConfigurations;

    public function outletOptions(Request $request)
    {
        $page = in_array($request->input('context'), ['edit', 'rekap'], true) ? 'penjualan_kantor_rekap' : 'penjualan_kantor_input';
        abort_unless($request->user()->canAccessPage($page), 403);
        $outlets = Outlet::with(['statusOutlet', 'wilayah']);
        if ($request->input('context') !== 'rekap') {
            $outlets->active();
        }
        return \App\Queries\SelectOptions::respond($request, $outlets,
            'nama_outlet', ['id', 'nama_outlet', 'id_status_outlet', 'id_wilayah'], fn ($outlet) => [
                'id' => (string) $outlet->id, 'text' => $outlet->nama_outlet,
                'status' => $outlet->statusOutlet?->nama_status_outlet ?? '-',
                'wilayah' => $outlet->wilayah?->nama_wilayah ?? '-',
                'wilayah_id' => $outlet->id_wilayah,
            ]);
    }

    public function create()
    {
        $prefix = 'PKN-PMD/' . now()->format('my') . '-';
        $last = PenjualanKantor::where('kd_nota_beli', 'like', $prefix . '%')
            ->orderBy('id', 'desc')
            ->first();

        if ($last) {
            $parts = explode('-', $last->kd_nota_beli);
            $nextNumber = (int) end($parts) + 1;
        } else {
            $nextNumber = 1;
        }

        $kd_nota_beli = $prefix . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

        $outlets = Outlet::active()->with(['statusOutlet', 'wilayah'])->whereKey(old('outlet_id', 0))->get();
        $barangs = Barang::active()->when(config('features.custom_units', false), fn ($query) => $query->with('satuan'))->orderBy('nama_barang')->get([
            'id',
            'nama_barang',
            'id_satuan',
            'harga_jual_dus',
            'harga_jual_pack',
            'harga_jual_pcs',
            'qtystok',
            'stok_sub',
            'stok_super_sub',
        ]);
        $jenisPembayarans = JenisPembayaran::orderBy('nama_jenis')->get();
        $incentiveSetting = SalesIncentiveSetting::current();

        return view(config('features.custom_units', false) ? 'penjualan-kantor.create-custom' : 'penjualan-kantor.create', compact(
            'kd_nota_beli',
            'outlets',
            'barangs',
            'jenisPembayarans',
            'incentiveSetting'
        ));
    }

    public function store(Request $request)
    {
        $manualCode = $request->input('kode_nota_manual');
        $request->merge(['kode_nota_manual' => is_string($manualCode) ? trim($manualCode) : $manualCode]);

        $validated = $request->validate([
            'kd_nota_beli' => 'required|string|max:255|unique:penjualan_kantors,kd_nota_beli',
            'kode_nota_manual' => 'nullable|string|max:255|unique:penjualan_kantors,kd_nota_beli|unique:tbl_penjualankantor,kd_nota_beli',
            'tanggal_penjualan' => 'required|date',
            'outlet_id' => 'required|exists:outlets,id',
            'jenis_pembayaran_id' => 'required|exists:jenis_pembayarans,id',
            'items' => 'required|array|min:1',
            'items.*.barang_id' => 'required|integer|exists:barangs,id',
            'items.*.nama_barang' => 'required|string|max:255',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.harga_jual' => 'required|integer|min:0',
            'items.*.disc_rp' => 'nullable|integer|min:0',
            'items.*.disc_1' => 'nullable|integer|min:0|max:100',
            'items.*.disc_2' => 'nullable|integer|min:0|max:100',
            'items.*.jenis' => 'required|string|in:dus,pack,pcs',
            'items.*.bonus' => 'nullable|array',
            'items.*.bonus.*.barang_id' => 'nullable|integer|exists:barangs,id',
            'items.*.bonus.*.nama_barang' => 'nullable|string|max:255',
            'items.*.bonus.*.qty' => 'nullable|integer|min:0',
            'items.*.bonus.*.jenis' => 'nullable|string|in:dus,pack,pcs',
            'diskon_potongan' => 'nullable|integer|min:0',
            'insentif_enabled' => 'nullable|boolean',
            'hari_cair_kredit' => 'nullable|integer|min:0',
            'hari_cair_giro' => 'nullable|date_format:Y-m-d',
            'no_giro' => 'nullable|string|max:100',
            'keterangan' => 'nullable|string|max:1000',
            'bonus' => 'nullable|array',
            'bonus.*.barang_id' => 'nullable|integer|exists:barangs,id',
            'bonus.*.nama_barang' => 'nullable|string|max:255',
            'bonus.*.qty' => 'nullable|integer|min:0',
            'bonus.*.jenis' => 'nullable|string|in:dus,pack,pcs',
        ]);

        if (!in_array($validated['kode_nota_manual'] ?? null, [null, ''], true)) {
            $validated['kd_nota_beli'] = $validated['kode_nota_manual'];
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

        $sale = DB::transaction(function () use ($validated) {
            $outlet = Outlet::lockForUpdate()->findOrFail($validated['outlet_id']);
            \App\Services\MasterDataUsage::requireActive($outlet, 'outlet_id');
            if (config('features.custom_units', false)) {
                $productIds = collect($validated['items'])->pluck('barang_id')
                    ->concat(collect($validated['items'])->flatMap(fn ($item) => $item['bonus'] ?? [])->pluck('barang_id'))
                    ->concat(collect($validated['bonus'] ?? [])->pluck('barang_id'))->filter()->unique();
                $unitIds = Barang::whereIn('id', $productIds)->whereNotNull('id_satuan')->distinct()->pluck('id_satuan');
                $this->transactionUnitConfigurations = \App\Models\Satuan::whereIn('id', $unitIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
            }
            $items = [];
            $grandTotal = 0;

            foreach ($validated['items'] as $index => $item) {
                $qty = (int) $item['qty'];
                $jenis = strtolower($item['jenis']);
                $barang = $this->consumeWarehouseStock(
                    (int) $item['barang_id'],
                    $item['nama_barang'],
                    $jenis,
                    $qty,
                    "items.{$index}.qty"
                );
                $hargaJual = (int) $item['harga_jual'];
                $discRp = (int) ($item['disc_rp'] ?? 0);
                $disc1 = (float) ($item['disc_1'] ?? 0);
                $disc2 = (float) ($item['disc_2'] ?? 0);

                $totalHarga = DiscountCalculator::lineTotal(
                    $qty,
                    $hargaJual,
                    $discRp,
                    [$disc1, $disc2],
                );
                $items[] = [
                    'barang_id' => $barang->id,
                    'nama_barang' => $barang->nama_barang,
                    'qty' => $qty,
                    'jenis' => $jenis,
                    'harga_jual' => $hargaJual,
                    'disc_rp' => $discRp,
                    'disc_1' => $disc1,
                    'disc_2' => $disc2,
                    'total_harga' => $totalHarga,
                    'bonus' => [],
                ] + app(\App\Services\SaleCostSnapshot::class)->capture($barang, $jenis);
                if (config('features.custom_units', false)) {
                    $items[array_key_last($items)]['nama_satuan'] = $barang->unitLabelForTransaction($jenis);
                    $items[array_key_last($items)]['custom_unit_snapshot'] = 'custom-v1';
                }
                $grandTotal += $totalHarga;
            }

            foreach ($items as $index => &$item) {
                $item['bonus'] = $this->consumeItemBonusRows(
                    $validated['items'][$index]['bonus'] ?? [],
                    "items.{$index}.bonus"
                );
            }
            unset($item);

            $bonus = [];
            foreach ($validated['bonus'] ?? [] as $bonusIndex => $bonusItem) {
                if (empty($bonusItem['barang_id']) && (int) ($bonusItem['qty'] ?? 0) === 0) {
                    continue;
                }

                $qty = (int) $bonusItem['qty'];
                $jenis = strtolower($bonusItem['jenis']);
                $barang = $this->consumeWarehouseStock(
                    (int) $bonusItem['barang_id'],
                    $bonusItem['nama_barang'],
                    $jenis,
                    $qty,
                    "bonus.{$bonusIndex}.qty"
                );
                $bonus[] = [
                    'barang_id' => $barang->id,
                    'nama_barang' => $barang->nama_barang,
                    'qty' => $qty,
                    'jenis' => $jenis,
                    'harga_modal_snapshot' => (int) $barang->harga_modal,
                    'total_nilai' => (int) $barang->harga_modal * $qty,
                ] + app(\App\Services\SaleCostSnapshot::class)->captureBonus($barang, $jenis);
                if (config('features.custom_units', false)) {
                    $bonus[array_key_last($bonus)]['nama_satuan'] = $barang->unitLabelForTransaction($jenis);
                    $bonus[array_key_last($bonus)]['custom_unit_snapshot'] = 'custom-v1';
                }
            }

            $diskonPotongan = (int) ($validated['diskon_potongan'] ?? 0);
            $grandTotal = max(0, $grandTotal - $diskonPotongan);
            $jenisPembayaran = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id']);
            $insentifEnabled = (bool) ($validated['insentif_enabled'] ?? false);
            $insentifRate = $insentifEnabled
                ? SalesIncentiveSetting::current()->officeRateForPayment($jenisPembayaran->nama_jenis)
                : 0;
            $sale = PenjualanKantor::create([
                'kd_nota_beli' => $validated['kd_nota_beli'],
                'tanggal_penjualan' => Carbon::parse($validated['tanggal_penjualan'], 'Asia/Makassar')->utc(),
                'outlet_id' => $validated['outlet_id'],
                'items' => $items,
                'grand_total' => $grandTotal,
                'insentif_enabled' => $insentifEnabled,
                'insentif_rate' => $insentifRate,
            ]);
            $sale->setRelation('outlet', $outlet);

            $jenisNama = strtolower(trim($jenisPembayaran->nama_jenis));
            $isPaid = app(FinancialBalanceService::class)->isImmediatePaymentName($jenisPembayaran->nama_jenis);
            $dataPenjualan = [
                'kd_nota_beli' => $validated['kd_nota_beli'],
                'nama_user' => auth()->user()->name,
                'jenis_pembayaran_id' => $validated['jenis_pembayaran_id'],
                'tgl_lunas' => $isPaid ? now() : null,
                'sts_lunas' => $isPaid,
                'sts_batal' => false,
                'diskon_potongan' => $diskonPotongan,
                'keterangan' => $validated['keterangan'] ?? null,
                'bonus' => $bonus,
            ];

            if ($jenisNama === 'kredit' && isset($validated['hari_cair_kredit'])) {
                $dataPenjualan['tgl_cairkredit'] = now('Asia/Makassar')->addDays((int) $validated['hari_cair_kredit'])->format('Y-m-d');
            }
            if ($jenisNama === 'giro' && isset($validated['hari_cair_giro'])) {
                $dataPenjualan['tgl_cairgiro'] = $validated['hari_cair_giro'];
            }

            TblPenjualankantor::create($dataPenjualan);

            $balance = app(FinancialBalanceService::class)->syncOfficeSale($sale);
            if ($balance?->isGiro()) {
                app(GiroHoldService::class)->recordOriginal($balance, $validated['no_giro']);
            }

            return $sale;
        }, 3);

        app(SalesIncentiveService::class)->syncOfficeSale($sale);

        return redirect()->route('penjualan_kantor.create')
            ->with('success', '✅ Data penjualan kantor berhasil disimpan.');
    }

    public function rekap(Request $request)
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'outlet' => 'nullable|string|max:100',
            'outlet_id' => 'nullable|integer|exists:outlets,id',
            'status' => 'nullable|in:batal,lunas,belum_lunas,sebagian',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ]);

        $filters = $validated;
        $filters['per_page'] = (int) ($filters['per_page'] ?? 10);

        $query = PenjualanKantor::with(['outlet', 'tblPenjualankantor.jenisPembayaran', 'financialBalance']);

        if (!empty($filters['search'])) {
            $search = mb_strtolower(trim($filters['search']));
            if ($search !== '') {
                $query->where(function ($nested) use ($search) {
                    $nested->whereRaw('LOWER(kd_nota_beli) like ?', ["%{$search}%"])
                        ->orWhereHas('outlet', fn ($outlet) => $outlet->whereRaw(
                            'LOWER(nama_outlet) like ?',
                            ["%{$search}%"]
                        ));
                });
            }
        }

        if (!empty($filters['from_date'])) {
            $query->where('tanggal_penjualan', '>=', Carbon::parse($filters['from_date'], 'Asia/Makassar')->startOfDay()->utc());
        }
        if (!empty($filters['to_date'])) {
            $query->where('tanggal_penjualan', '<', Carbon::parse($filters['to_date'], 'Asia/Makassar')->startOfDay()->addDay()->utc());
        }

        if (!empty($filters['outlet_id'])) {
            $query->where('outlet_id', $filters['outlet_id']);
        } elseif (!empty($filters['outlet'])) {
            $outletSearch = mb_strtolower(trim($filters['outlet']));
            if ($outletSearch !== '') {
                $query->whereHas('outlet', fn ($outlet) => $outlet->whereRaw(
                    'LOWER(nama_outlet) like ?',
                    ["%{$outletSearch}%"]
                ));
            }
        }

        if (!empty($filters['status'])) {
            $query->whereHas('tblPenjualankantor', function ($ledger) use ($filters) {
                $ledger->where('sts_batal', $filters['status'] === 'batal');

                if ($filters['status'] === 'lunas') {
                    $ledger->where('sts_lunas', true);
                } elseif ($filters['status'] === 'belum_lunas') {
                    $ledger->where('sts_lunas', false);
                }
            });
            if ($filters['status'] === 'sebagian') {
                $query->whereHas('financialBalance', fn ($balance) => $balance->where('status', \App\Models\FinancialBalance::STATUS_PARTIAL));
            }
        }

        $penjualan = $query->orderBy('id', 'desc')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->appends($request->query());
        $outlets = empty($filters['outlet_id']) ? collect() : Outlet::whereKey($filters['outlet_id'])->get(['id', 'nama_outlet']);

        return view('penjualan-kantor.rekap', compact('penjualan', 'outlets'))
            ->with([
                'from_date' => $filters['from_date'] ?? null,
                'to_date' => $filters['to_date'] ?? null,
                'outlet' => $filters['outlet'] ?? null,
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'per_page' => $filters['per_page'],
            ]);
    }

    public function printSelected(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:penjualan_kantors,id',
        ]);

        $ids = collect($validated['ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $records = PenjualanKantor::with([
            'outlet.wilayah',
            'tblPenjualankantor.jenisPembayaran',
            'financialBalance',
        ])
            ->whereIn('id', $ids)
            ->orderBy('tanggal_penjualan')
            ->orderBy('kd_nota_beli')
            ->get();

        if ($records->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'ids' => 'Salah satu nota penjualan kantor yang dipilih tidak ditemukan.',
            ]);
        }

        return view('penjualan-kantor.cetak-rekap', [
            'records' => $records,
            'dateFrom' => $records->min('tanggal_penjualan'),
            'dateTo' => $records->max('tanggal_penjualan'),
        ]);
    }

    public function printSingle(PenjualanKantor $penjualanKantor)
    {
        $penjualanKantor->load([
            'outlet.statusOutlet',
            'outlet.wilayah',
            'tblPenjualankantor.jenisPembayaran',
            'financialBalance.pelunasans',
            'financialBalance.giroHolds.payments',
            'returBarangs.items',
        ]);

        return view('penjualan-kantor.cetak', compact('penjualanKantor'));
    }

    public function show(PenjualanKantor $penjualanKantor)
    {
        $penjualanKantor->load([
            'outlet.statusOutlet',
            'outlet.wilayah',
            'tblPenjualankantor.jenisPembayaran',
            'returBarangs.items',
            'financialBalance.pelunasans',
            'financialBalance.giroHolds.payments',
        ]);

        return view('penjualan-kantor.show', compact('penjualanKantor'));
    }

    public function edit(PenjualanKantor $penjualanKantor)
    {
        $penjualanKantor->load('tblPenjualankantor');
        $ledger = $penjualanKantor->tblPenjualankantor;

        if (!$ledger || $ledger->sts_batal) {
            return redirect()->route('penjualan_kantor.show', $penjualanKantor)
                ->withErrors(['penjualan_kantor' => 'Transaksi penjualan kantor yang dibatalkan tidak dapat diedit.']);
        }
        if ($penjualanKantor->returBarangs()->exists()) {
            return redirect()->route('penjualan_kantor.show', $penjualanKantor)
                ->withErrors(['penjualan_kantor' => 'Transaksi tidak dapat diedit karena sudah memiliki Retur Barang.']);
        }

        $outlets = Outlet::with(['statusOutlet', 'wilayah'])
            ->where(fn ($query) => $query->active()->orWhere('outlets.id', $penjualanKantor->outlet_id))
            ->whereKey(old('outlet_id', $penjualanKantor->outlet_id))->get();
        $penjualanKantor->items = $this->resolveLegacyOfficeItems($penjualanKantor->items ?? []);
        $stockAdjustments = $this->saleStockTotals($penjualanKantor->items, $ledger->bonus ?? []);
        $barangs = Barang::where(fn ($products) => $products->active()->orWhereIn('id', array_keys($stockAdjustments)))
            ->when(config('features.custom_units', false), fn ($query) => $query->with('satuan'))
            ->orderBy('nama_barang')->get([
            'id',
            'nama_barang',
            'id_satuan',
            'harga_modal',
            'harga_jual_dus',
            'harga_jual_pack',
            'harga_jual_pcs',
            'qtystok',
            'stok_sub',
            'stok_super_sub',
        ]);
        $jenisPembayarans = JenisPembayaran::orderBy('nama_jenis')->get();
        $incentiveSetting = SalesIncentiveSetting::current();

        return view(config('features.custom_units', false) ? 'penjualan-kantor.create-custom' : 'penjualan-kantor.create', compact(
            'penjualanKantor',
            'outlets',
            'barangs',
            'jenisPembayarans',
            'stockAdjustments',
            'incentiveSetting'
        ));
    }

    public function update(Request $request, PenjualanKantor $penjualanKantor)
    {
        $validated = $request->validate([
            'kd_nota_beli' => [
                'required',
                'string',
                'max:255',
                'unique:penjualan_kantors,kd_nota_beli,'.$penjualanKantor->id,
            ],
            'tanggal_penjualan' => 'required|date',
            'outlet_id' => 'required|exists:outlets,id',
            'jenis_pembayaran_id' => 'required|exists:jenis_pembayarans,id',
            'items' => 'required|array|min:1',
            'items.*.barang_id' => 'required|integer|exists:barangs,id',
            'items.*.nama_barang' => 'required|string|max:255',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.harga_jual' => 'required|integer|min:0',
            'items.*.disc_rp' => 'nullable|integer|min:0',
            'items.*.disc_1' => 'nullable|numeric|min:0|max:100',
            'items.*.disc_2' => 'nullable|numeric|min:0|max:100',
            'items.*.jenis' => 'required|string|in:dus,pack,pcs',
            'items.*.bonus' => 'nullable|array',
            'items.*.bonus.*.barang_id' => 'nullable|integer|exists:barangs,id',
            'items.*.bonus.*.nama_barang' => 'nullable|string|max:255',
            'items.*.bonus.*.qty' => 'nullable|integer|min:0',
            'items.*.bonus.*.jenis' => 'nullable|string|in:dus,pack,pcs',
            'diskon_potongan' => 'nullable|integer|min:0',
            'insentif_enabled' => 'nullable|boolean',
            'hari_cair_kredit' => 'nullable|integer|min:0',
            'hari_cair_giro' => 'nullable|date_format:Y-m-d',
            'no_giro' => 'nullable|string|max:100',
            'keterangan' => 'nullable|string|max:1000',
            'bonus' => 'nullable|array',
            'bonus.*.barang_id' => 'nullable|integer|exists:barangs,id',
            'bonus.*.nama_barang' => 'nullable|string|max:255',
            'bonus.*.qty' => 'nullable|integer|min:0',
            'bonus.*.jenis' => 'nullable|string|in:dus,pack,pcs',
        ]);

        $paymentName = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id'])->nama_jenis;
        if (app(FinancialBalanceService::class)->isGiroPaymentName($paymentName)) {
            $request->validate(['hari_cair_giro' => 'required|date_format:Y-m-d', 'no_giro' => 'required|string|max:100']);
        } elseif (app(FinancialBalanceService::class)->isCreditPaymentName($paymentName)) {
            $request->validate(['hari_cair_kredit' => 'required|integer|min:0']);
        }
        $validated['no_giro'] = app(FinancialBalanceService::class)
            ->validatedGiroNumber($paymentName, $validated['no_giro'] ?? null);

        if ($validated['kd_nota_beli'] !== $penjualanKantor->kd_nota_beli) {
            throw ValidationException::withMessages([
                'kd_nota_beli' => 'Nomor transaksi penjualan kantor tidak dapat diubah.',
            ]);
        }
        foreach ($validated['items'] as $itemIndex => $item) {
            $this->validateBonusRows(
                $item['bonus'] ?? [],
                "items.{$itemIndex}.bonus"
            );
        }
        $this->validateBonusRows($validated['bonus'] ?? []);

        $sale = DB::transaction(function () use ($validated, $penjualanKantor) {
            $sale = PenjualanKantor::query()->lockForUpdate()->findOrFail($penjualanKantor->id);
            if ((int) $validated['outlet_id'] !== (int) $sale->outlet_id) {
                $outlet = Outlet::lockForUpdate()->findOrFail($validated['outlet_id']);
                \App\Services\MasterDataUsage::requireActive($outlet, 'outlet_id');
            }
            $ledger = TblPenjualankantor::query()
                ->where('kd_nota_beli', $sale->kd_nota_beli)
                ->lockForUpdate()
                ->firstOrFail();

            if ($ledger->sts_batal) {
                throw ValidationException::withMessages([
                    'penjualan_kantor' => 'Transaksi penjualan kantor yang dibatalkan tidak dapat diedit.',
                ]);
            }
            if ($sale->returBarangs()->exists()) {
                throw ValidationException::withMessages([
                    'penjualan_kantor' => 'Transaksi tidak dapat diedit karena sudah memiliki Retur Barang.',
                ]);
            }

            $balance = FinancialBalance::query()
                ->where('account_type', FinancialBalance::TYPE_RECEIVABLE)
                ->where('source_type', FinancialBalance::SOURCE_OFFICE_SALE)
                ->where('source_id', $sale->id)
                ->lockForUpdate()
                ->first();
            if ($balance?->giroHolds()->exists()) {
                throw ValidationException::withMessages([
                    'penjualan_kantor' => 'Transaksi tidak dapat diedit setelah Giro masuk ke Hold Giro.',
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
                    'penjualan_kantor' => 'Transaksi tidak dapat diedit karena pembayaran atau potongan piutang sudah dicatat.',
                ]);
            }

            $newBonusRows = collect($validated['bonus'] ?? [])
                ->filter(fn ($row) => !empty($row['barang_id']) || (int) ($row['qty'] ?? 0) > 0)
                ->values()
                ->all();
            $oldItems = $this->resolveLegacyOfficeItems($sale->items ?? []);
            foreach ($oldItems as $oldItem) {
                if (empty($oldItem['barang_id'])) {
                    throw ValidationException::withMessages([
                        'items' => 'Barang lama tidak cocok dengan Data Barang; transaksi tidak dapat diedit dengan aman.',
                    ]);
                }
            }
            $oldBonus = $ledger->bonus ?? [];
            $oldItemBonuses = collect($oldItems)
                ->flatMap(fn ($item) => $item['bonus'] ?? [])
                ->values();
            $newItemBonuses = collect($validated['items'])
                ->flatMap(fn ($item) => $item['bonus'] ?? [])
                ->values();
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
                    'items' => 'Salah satu barang lama sudah tidak tersedia di Data Barang.',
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

            $oldUsage = $this->saleStockTotals($oldItems, $oldBonus);
            $newUsage = $this->saleStockTotals($validated['items'], $newBonusRows);
            foreach ($affectedProductIds as $productId) {
                $barang = $products->get($productId);
                $returnedStock = false;
                foreach (['dus', 'pack', 'pcs'] as $unit) {
                    $column = $this->stockColumnForUnit($unit);
                    $delta = (int) ($oldUsage[$productId][$unit] ?? 0) - (int) ($newUsage[$productId][$unit] ?? 0);
                    if ($delta !== 0) {
                        \App\Services\MasterDataUsage::requireActive($barang, 'items');
                    }
                    $returnedStock = $returnedStock || $delta > 0;
                    $current = (int) ($barang->{$column} ?? 0);
                    $next = $current + $delta;
                    if ($next < 0) {
                        throw ValidationException::withMessages([
                            'items' => "Stok {$barang->nama_barang} untuk ".strtoupper($unit)." tidak mencukupi setelah perubahan.",
                        ]);
                    }
                    $barang->{$column} = $next;
                }
                if ($returnedStock) {
                    $barang->normalizeCustomTwoUnitStock();
                }
            }

            $preparedItems = [];
            $subtotal = 0;
            foreach ($validated['items'] as $item) {
                $barang = $products->get((int) $item['barang_id']);
                $qty = (int) $item['qty'];
                $hargaJual = (int) $item['harga_jual'];
                $discRp = (int) ($item['disc_rp'] ?? 0);
                $disc1 = (float) ($item['disc_1'] ?? 0);
                $disc2 = (float) ($item['disc_2'] ?? 0);
                $totalHarga = DiscountCalculator::lineTotal(
                    $qty,
                    $hargaJual,
                    $discRp,
                    [$disc1, $disc2],
                );
                $preparedItems[] = [
                    'barang_id' => $barang->id,
                    'nama_barang' => $barang->nama_barang,
                    'qty' => $qty,
                    'jenis' => Str::lower($item['jenis']),
                    'harga_jual' => $hargaJual,
                    'disc_rp' => $discRp,
                    'disc_1' => $disc1,
                    'disc_2' => $disc2,
                    'total_harga' => $totalHarga,
                    'bonus' => [],
                ] + app(\App\Services\SaleCostSnapshot::class)->preserveOrCapture(
                    collect($oldItems)->first(fn ($old) => (int) ($old['barang_id'] ?? 0) === (int) $barang->id),
                    $barang, (string) $item['jenis'],
                    (string) (collect($oldItems)->first(fn ($old) => (int) ($old['barang_id'] ?? 0) === (int) $barang->id)['jenis'] ?? $item['jenis'])
                );
                $subtotal += $totalHarga;
            }

            foreach ($preparedItems as $index => &$preparedItem) {
                $preparedItem['bonus'] = $this->prepareBonusRows(
                    $validated['items'][$index]['bonus'] ?? [],
                    $products,
                    "items.{$index}.bonus"
                );
                $oldParent = collect($oldItems)->first(fn ($old) => (int) ($old['barang_id'] ?? 0) === (int) $preparedItem['barang_id'] && strtolower((string) ($old['jenis'] ?? '')) === $preparedItem['jenis']);
                foreach ($preparedItem['bonus'] as &$bonus) {
                    $old = collect($oldParent['bonus'] ?? [])->first(fn ($old) => (int) ($old['barang_id'] ?? 0) === (int) $bonus['barang_id'] && strtolower((string) ($old['jenis'] ?? '')) === $bonus['jenis']);
                    if ($old) {
                        unset($bonus['profit_modal_snapshot'], $bonus['modal_unit_factor_snapshot'], $bonus['modal_pack_factor_snapshot'], $bonus['modal_pcs_factor_snapshot']);
                        $bonus += app(\App\Services\SaleCostSnapshot::class)->preserveOrCaptureBonus($old, $products->get((int) $bonus['barang_id']), $bonus['jenis'], (string) ($old['jenis'] ?? $bonus['jenis']));
                    }
                }
                unset($bonus);
            }
            unset($preparedItem);

            $preparedBonus = [];
            foreach ($newBonusRows as $bonus) {
                $barang = $products->get((int) $bonus['barang_id']);
                $qty = (int) $bonus['qty'];
                $hargaModal = (int) $barang->harga_modal;
                $old = collect($oldBonus)->first(fn ($old) => (int) ($old['barang_id'] ?? 0) === (int) $barang->id && strtolower((string) ($old['jenis'] ?? '')) === strtolower((string) $bonus['jenis']));
                $preparedBonus[] = [
                    'barang_id' => $barang->id,
                    'nama_barang' => $barang->nama_barang,
                    'qty' => $qty,
                    'jenis' => Str::lower($bonus['jenis']),
                    'harga_modal_snapshot' => $hargaModal,
                    'total_nilai' => $hargaModal * $qty,
                ] + app(\App\Services\SaleCostSnapshot::class)->preserveOrCaptureBonus($old, $barang, (string) $bonus['jenis'], (string) ($old['jenis'] ?? $bonus['jenis']));
            }
            if (config('features.custom_units', false)) {
                $itemLabels = new \App\Services\HistoricalUnitLabels($oldItems);
                $itemBonusLabels = new \App\Services\HistoricalUnitLabels($oldItemBonuses->all());
                $bonusLabels = new \App\Services\HistoricalUnitLabels($oldBonus);
                foreach ($preparedItems as $index => &$preparedItem) {
                    $preparedItem['nama_satuan'] = $itemLabels->label($products->get((int) $preparedItem['barang_id']), $preparedItem['jenis'], "items.{$index}.jenis");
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
            foreach ($products as $barang) {
                $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
                $barang->save();
            }

            $diskonPotongan = (int) ($validated['diskon_potongan'] ?? 0);
            $grandTotal = max(0, $subtotal - $diskonPotongan);
            $payment = JenisPembayaran::findOrFail($validated['jenis_pembayaran_id']);
            $paymentName = Str::lower(trim($payment->nama_jenis));
            $isPaid = app(FinancialBalanceService::class)->isImmediatePaymentName($payment->nama_jenis);
            $transactionDate = Carbon::parse($validated['tanggal_penjualan'], 'Asia/Makassar');
            $insentifEnabled = (bool) ($validated['insentif_enabled'] ?? false);
            $insentifRate = $insentifEnabled
                ? SalesIncentiveSetting::current()->officeRateForPayment($payment->nama_jenis)
                : 0;

            if ($balance && !$hasFinancialHistory && ($isAutomaticImmediateBalance || $isPaid)) {
                $balance->delete();
            }

            $sale->update([
                'tanggal_penjualan' => $transactionDate->copy()->utc(),
                'outlet_id' => $validated['outlet_id'],
                'items' => $preparedItems,
                'grand_total' => $grandTotal,
                'insentif_enabled' => $insentifEnabled,
                'insentif_rate' => $insentifRate,
            ]);
            $ledger->update([
                'jenis_pembayaran_id' => $payment->id,
                'diskon_potongan' => $diskonPotongan,
                'tgl_cairkredit' => $paymentName === 'kredit'
                    ? $transactionDate->copy()->addDays((int) ($validated['hari_cair_kredit'] ?? 0))
                    : null,
                'tgl_cairgiro' => $paymentName === 'giro'
                    ? ($validated['hari_cair_giro'] ?? null)
                    : null,
                'tgl_lunas' => $isPaid ? ($ledger->tgl_lunas ?? now()) : null,
                'sts_lunas' => $isPaid,
                'keterangan' => $validated['keterangan'] ?? null,
                'bonus' => $preparedBonus,
            ]);

            $updatedSale = $sale->fresh(['outlet', 'tblPenjualankantor.jenisPembayaran']);
            $balance = app(FinancialBalanceService::class)->syncOfficeSale($updatedSale);
            if ($balance?->isGiro()) {
                app(GiroHoldService::class)->recordOriginal($balance, $validated['no_giro']);
            }

            return $updatedSale;
        }, 3);

        app(SalesIncentiveService::class)->syncOfficeSale($sale);

        return redirect()->route('penjualan_kantor.show', $sale)
            ->with('success', 'Penjualan kantor berhasil diperbarui dan selisih stok telah disesuaikan.');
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
                $key = (int) $bonus['barang_id'].'|'.strtolower($bonus['jenis']);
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

    private function consumeWarehouseStock(
        int $productId,
        string $productName,
        string $unit,
        int $qty,
        string $field
    ): Barang
    {
        $barang = Barang::query()
            ->whereKey($productId)
            ->lockForUpdate()
            ->first();
        if (!$barang || $barang->nama_barang !== $productName) {
            throw ValidationException::withMessages([
                $field => 'Barang yang dipilih tidak sesuai dengan Data Barang.',
            ]);
        }
        \App\Services\MasterDataUsage::requireActive($barang, $field);
        if (config('features.custom_units', false)) {
            $barang->setLockedUnitConfiguration($this->transactionUnitConfigurations ?? collect(), $field);
            $barang->requireSelectableUnit($unit, preg_replace('/\.qty$/', '.jenis', $field));
        }

        $column = match ($unit) {
            'dus' => 'qtystok',
            'pack' => 'stok_sub',
            'pcs' => 'stok_super_sub',
            default => throw ValidationException::withMessages([
                $field => 'Jenis barang harus Dus, Pack, atau Pcs.',
            ]),
        };
        $available = (int) ($barang->{$column} ?? 0);
        if ($qty > $available) {
            throw ValidationException::withMessages([
                $field => "Stok {$barang->nama_barang} untuk ".strtoupper($unit)." hanya {$available}.",
            ]);
        }

        $barang->{$column} = $available - $qty;
        $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
        $barang->save();

        return $barang;
    }

    private function consumeItemBonusRows(array $bonusRows, string $fieldPrefix): array
    {
        $preparedBonus = [];

        foreach ($bonusRows as $bonusIndex => $bonus) {
            if (empty($bonus['barang_id']) && (int) ($bonus['qty'] ?? 0) === 0) {
                continue;
            }

            $qty = (int) $bonus['qty'];
            $jenis = Str::lower($bonus['jenis']);
            $barang = $this->consumeWarehouseStock(
                (int) $bonus['barang_id'],
                (string) $bonus['nama_barang'],
                $jenis,
                $qty,
                "{$fieldPrefix}.{$bonusIndex}.qty"
            );
            $hargaModal = (int) $barang->harga_modal;
            $preparedBonus[] = [
                'barang_id' => $barang->id,
                'nama_barang' => $barang->nama_barang,
                'qty' => $qty,
                'jenis' => $jenis,
                'harga_modal_snapshot' => $hargaModal,
                'total_nilai' => $hargaModal * $qty,
            ] + app(\App\Services\SaleCostSnapshot::class)->captureBonus($barang, $jenis);
            if (config('features.custom_units', false)) {
                $preparedBonus[array_key_last($preparedBonus)]['nama_satuan'] = $barang->unitLabelForTransaction($jenis);
                $preparedBonus[array_key_last($preparedBonus)]['custom_unit_snapshot'] = 'custom-v1';
            }
        }

        return $preparedBonus;
    }

    private function prepareBonusRows(array $bonusRows, $products, string $fieldPrefix): array
    {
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
            $hargaModal = (int) $barang->harga_modal;
            $preparedBonus[] = [
                'barang_id' => $barang->id,
                'nama_barang' => $barang->nama_barang,
                'qty' => $qty,
                'jenis' => Str::lower($bonus['jenis']),
                'harga_modal_snapshot' => $hargaModal,
                'total_nilai' => $hargaModal * $qty,
            ] + app(\App\Services\SaleCostSnapshot::class)->captureBonus($barang, (string) $bonus['jenis']);
        }

        return $preparedBonus;
    }

    private function resolveLegacyOfficeItems(array $items): array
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

    private function saleStockTotals(array $items, array $bonus): array
    {
        $totals = [];
        foreach ($items as $row) {
            $productId = (int) ($row['barang_id'] ?? 0);
            $unit = Str::lower((string) ($row['jenis'] ?? $row['satuan'] ?? ''));
            $qty = (int) ($row['qty'] ?? 0);
            if ($productId < 1 || !in_array($unit, ['dus', 'pack', 'pcs'], true) || $qty < 1) {
                continue;
            }
            $totals[$productId][$unit] = (int) ($totals[$productId][$unit] ?? 0) + $qty;

            foreach (($row['bonus'] ?? []) as $itemBonus) {
                $bonusProductId = (int) ($itemBonus['barang_id'] ?? 0);
                $bonusUnit = Str::lower((string) ($itemBonus['jenis'] ?? $itemBonus['satuan'] ?? ''));
                $bonusQty = (int) ($itemBonus['qty'] ?? 0);
                if ($bonusProductId < 1 || !in_array($bonusUnit, ['dus', 'pack', 'pcs'], true) || $bonusQty < 1) {
                    continue;
                }
                $totals[$bonusProductId][$bonusUnit] = (int) ($totals[$bonusProductId][$bonusUnit] ?? 0) + $bonusQty;
            }
        }

        foreach ($bonus as $row) {
            $productId = (int) ($row['barang_id'] ?? 0);
            $unit = Str::lower((string) ($row['jenis'] ?? $row['satuan'] ?? ''));
            $qty = (int) ($row['qty'] ?? 0);
            if ($productId < 1 || !in_array($unit, ['dus', 'pack', 'pcs'], true) || $qty < 1) {
                continue;
            }
            $totals[$productId][$unit] = (int) ($totals[$productId][$unit] ?? 0) + $qty;
        }

        return $totals;
    }

    private function stockColumnForUnit(string $unit): string
    {
        return match (Str::lower($unit)) {
            'dus' => 'qtystok',
            'pack' => 'stok_sub',
            'pcs' => 'stok_super_sub',
            default => throw ValidationException::withMessages([
                'items' => 'Jenis barang harus Dus, Pack, atau Pcs.',
            ]),
        };
    }

    private function ensureProductNameMatches(?Barang $barang, ?string $name, string $field): void
    {
        if (!$barang || $barang->nama_barang !== $name) {
            throw ValidationException::withMessages([
                $field => 'Barang yang dipilih tidak sesuai dengan Data Barang.',
            ]);
        }
    }
}
