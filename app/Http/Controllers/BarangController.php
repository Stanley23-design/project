<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\ReturBarang;
use App\Models\Satuan;
use App\Services\MasterDataUsage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BarangController extends Controller
{
    public function returStockOptions(Request $request)
    {
        $customUnits = (bool) config('features.custom_units', false);
        return \App\Queries\SelectOptions::respond($request, Barang::active()->when($customUnits, fn ($query) => $query->with('satuan')), 'nama_barang',
            array_merge(['id', 'nama_barang', 'qtystok', 'stok_sub', 'stok_super_sub'], $customUnits ? ['id_satuan'] : []), fn ($barang) => array_merge([
                'id' => (string) $barang->id,
                'text' => $barang->nama_barang,
                'stock_dus' => (int) $barang->qtystok,
                'stock_pack' => (int) $barang->stok_sub,
                'stock_pcs' => (int) $barang->stok_super_sub,
            ], $customUnits ? ['unit_options' => $barang->unitOptions()] : []));
    }

    public function index(Request $request)
    {
        $search = $request->search;

        $barangs = Barang::active()->with('satuan')
            ->when($search, function ($query) use ($search) {
                $query->where('nama_barang', 'like', "%{$search}%");
            })
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->appends($request->all());

        $satuans = Satuan::all();
        return view(config('features.custom_units', false) ? 'barang.custom' : 'barang.index', compact('barangs', 'search', 'satuans'));
    }

    public function inactive(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'selected_id' => 'nullable|integer|min:1', 'format' => 'nullable|in:options']);
        $query = Barang::where('is_active', false);
        if (($filters['format'] ?? null) === 'options') {
            return \App\Queries\SelectOptions::respond($request, $query, 'nama_barang', ['id', 'nama_barang']);
        }
        return view('components.inactive-master-rows', [
            'records' => $query->when($filters['selected_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->when($filters['q'] ?? null, fn ($q, $term) => $q->where('nama_barang', 'like', '%'.$term.'%'))->latest('id')->simplePaginate(10, ['id', 'nama_barang'])->withQueryString(),
            'nameColumn' => 'nama_barang',
            'nameHeading' => 'Nama Barang',
            'activationRoute' => 'barang.aktivasi',
        ]);
    }

    public function updateActivation(Request $request, int $id)
    {
        $validated = $request->validate(['is_active' => 'required|boolean', 'from_inactive' => 'sometimes|boolean']);
        $active = (bool) $validated['is_active'];

        DB::transaction(function () use ($id, $active) {
            $barang = Barang::lockForUpdate()->findOrFail($id);
            if (!$active && $barang->is_active && ($location = MasterDataUsage::stockLocation($barang))) {
                throw ValidationException::withMessages(['is_active' => "Barang tidak dapat dinonaktifkan karena masih ada di {$location}."]);
            }
            $barang->is_active = $active;
            $barang->save();
        }, 3);

        return redirect()->route('barang.index', $request->boolean('from_inactive') ? ['show_nonaktif' => 1] : [])
            ->with('success', $active ? 'Barang berhasil diaktifkan kembali.' : 'Barang berhasil dinonaktifkan.');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'id_satuan' => 'required|exists:satuans,id',
            'nama_barang' => 'required|string|max:255',
            'qtystok' => 'required|integer|min:0',
            'stok_sub' => 'required|integer|min:0',
            'stok_super_sub' => 'required|integer|min:0',
            'harga_modal' => 'required|integer|min:0',
            'harga_jual_dus' => 'required|integer|min:0',
        ]);

        if (config('features.custom_units', false)) {
            return $this->storeWithCustomUnits($validated);
        }

        $validated = array_merge($validated, Barang::unitSalePricesFromDus(
            (int) $validated['harga_jual_dus'],
            Satuan::findOrFail($validated['id_satuan']),
        ));

        $barang = Barang::create($validated);
        $barang->load('satuan');
        $barang->normalizeStockToDus();
        $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
        $barang->save();

        return redirect()->route('barang.index')
            ->with('success', '✅ Data barang berhasil ditambahkan.');
    }

    public function sendToReturStock(Request $request)
    {
        $validated = $request->validate([
            'barang_id' => 'required|integer|exists:barangs,id',
            'qty' => 'required|integer|min:1',
            'jenis' => 'required|in:dus,pack,pcs',
            'tanggal_retur' => 'required|date',
            'catatan' => 'nullable|string|max:1000',
        ]);

        $retur = DB::transaction(function () use ($validated) {
            $unitConfiguration = null;
            if (config('features.custom_units', false)) {
                $unitId = Barang::whereKey($validated['barang_id'])->value('id_satuan');
                if ($unitId !== null) {
                    $unitConfiguration = Satuan::whereKey($unitId)->sharedLock()->first();
                }
            }
            $barang = Barang::with('satuan')
                ->whereKey($validated['barang_id'])
                ->lockForUpdate()
                ->first();

            if (!$barang) {
                throw ValidationException::withMessages([
                    'barang_id' => 'Master barang tidak ditemukan.',
                ]);
            }
            MasterDataUsage::requireActive($barang, 'barang_id');

            $unit = strtolower($validated['jenis']);
            if (config('features.custom_units', false)) {
                $barang->setLockedUnitConfiguration($unitConfiguration ? collect([$unitConfiguration->id => $unitConfiguration]) : collect(), 'jenis');
                $barang->requireSelectableUnit($unit, 'jenis');
            }
            $stockColumn = $this->stockColumnForUnit($unit);
            $available = (int) ($barang->{$stockColumn} ?? 0);
            $qty = (int) $validated['qty'];

            if ($qty > $available) {
                throw ValidationException::withMessages([
                    'qty' => "Stok {$barang->nama_barang} untuk satuan ".strtoupper($unit)." hanya {$available}.",
                ]);
            }

            $tanggal = Carbon::parse($validated['tanggal_retur']);
            $user = auth()->user();
            $hargaModal = (int) ($barang->harga_modal ?? 0);

            $retur = ReturBarang::create([
                'kode_retur' => $this->nextReturCode(),
                'source_type' => ReturBarang::SOURCE_MAIN_STOCK,
                'penjualan_kantor_id' => null,
                'penjualan_sales_id' => null,
                'barang_keluar_id' => null,
                'outlet_id' => null,
                'user_id' => $user?->id,
                'nama_user' => $user?->name ?? 'system',
                'tanggal_retur' => $tanggal,
                'metode_finansial' => 'internal_transfer',
                'status_finansial' => 'not_applicable',
                'nilai_potong_nota' => 0,
                'status' => ReturBarang::STATUS_RECEIVED,
                'catatan' => $validated['catatan'] ?? null,
                'info_source' => [
                    'kode' => 'Stok Utama',
                    'tanggal' => $tanggal->format('Y-m-d H:i:s'),
                    'source_mode' => 'main_stock_transfer',
                    'barang_id' => $barang->id,
                    'jenis' => $unit,
                ],
            ]);

            $item = $retur->items()->create([
                'penjualan_sales_item_id' => null,
                'source_item_index' => null,
                'barang_id' => $barang->id,
                'nama_barang' => $barang->nama_barang,
                'qty_dijual' => $qty,
                'qty_retur' => $qty,
                'qty_sisa' => $qty,
                'jenis' => $unit,
                'nama_satuan' => config('features.custom_units', false) ? $barang->unitLabelForTransaction($unit) : $this->unitLabel($unit),
                'harga_satuan' => $hargaModal,
                'nilai_retur' => $hargaModal * $qty,
                'kondisi' => 'baik',
                'alasan' => 'Dipindahkan dari Stok Utama ke Retur Stok',
                'info_barang' => [
                    'nama_barang' => $barang->nama_barang,
                    'harga_modal' => $hargaModal,
                    'source_mode' => 'main_stock_transfer',
                ] + (config('features.custom_units', false) ? ['custom_unit_snapshot' => 'custom-v1'] : []),
            ]);

            $item->stock()->create([
                'barang_id' => $barang->id,
                'kode_retur' => $retur->kode_retur,
                'nama_barang' => $barang->nama_barang,
                'jenis' => $unit,
                'nama_satuan' => config('features.custom_units', false) ? $item->nama_satuan : $this->unitLabel($unit),
                'qty_diterima' => $qty,
                'qty_sisa' => $qty,
            ]);

            $barang->{$stockColumn} = $available - $qty;
            $barang->grand_total = (int) ($barang->qtystok ?? 0) * $hargaModal;
            $barang->save();

            return $retur;
        }, 3);

        return redirect()->route('barang.index')
            ->with('success', "{$retur->kode_retur}: {$validated['qty']} {$this->unitLabel($validated['jenis'])} {$retur->items()->value('nama_barang')} berhasil dipindahkan ke Retur Stok.");
    }

    public function edit($id)
    {
        $barang = Barang::with('satuan')->findOrFail($id);

        return response()->json($barang);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'id_satuan' => 'required|exists:satuans,id',
            'nama_barang' => 'required|string|max:255',
            'qtystok' => 'required|integer|min:0',
            'stok_sub' => 'required|integer|min:0',
            'stok_super_sub' => 'required|integer|min:0',
            'harga_modal' => 'required|integer|min:0',
            'harga_jual_dus' => 'required|integer|min:0',
        ]);

        if (config('features.custom_units', false)) {
            return $this->updateWithCustomUnits((int) $id, $validated);
        }

        $validated = array_merge($validated, Barang::unitSalePricesFromDus(
            (int) $validated['harga_jual_dus'],
            Satuan::findOrFail($validated['id_satuan']),
        ));

        DB::transaction(function () use ($id, $validated) {
            $barang = Barang::lockForUpdate()->findOrFail($id);
            MasterDataUsage::requireActive($barang, 'is_active');
            $this->ensureUnitChangeAllowed($barang, $validated);
            $barang->fill($validated)->load('satuan');
            $barang->normalizeStockToDus();
            $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
            $barang->save();
        }, 3);

        return redirect()->route('barang.index')
            ->with('success', '✅ Data barang berhasil diperbarui.');
    }

    private function validateCustomStock(Satuan $satuan, array $validated, ?Barang $existing = null): void
    {
        if (!$satuan->custom_units) {
            return;
        }
        $options = $satuan->unitOptions();
        foreach (['pack' => 'stok_sub', 'pcs' => 'stok_super_sub'] as $unit => $column) {
            $qty = (int) $validated[$column];
            $existingQty = $existing && (int) $existing->id_satuan === (int) $satuan->id ? (int) $existing->{$column} : 0;
            if (!isset($options[$unit]) && $qty > $existingQty) {
                throw ValidationException::withMessages([$column => 'Stok tidak dapat ditambahkan untuk satuan yang tidak digunakan.']);
            }
        }
    }

    private function storeWithCustomUnits(array $validated)
    {
        DB::transaction(function () use ($validated) {
            $satuan = Satuan::whereKey($validated['id_satuan'])->sharedLock()->firstOrFail();
            $this->validateCustomStock($satuan, $validated);
            $values = array_merge($validated, Barang::unitSalePricesFromDus((int) $validated['harga_jual_dus'], $satuan));
            $barang = Barang::create($values);
            $barang->setRelation('satuan', $satuan);
            $barang->normalizeStockToDus();
            $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
            $barang->save();
        }, 3);
        return redirect()->route('barang.index')->with('success', '✅ Data barang berhasil ditambahkan.');
    }

    private function updateWithCustomUnits(int $id, array $validated)
    {
        DB::transaction(function () use ($id, $validated) {
            $previousUnitId = Barang::whereKey($id)->value('id_satuan');
            $unitIds = collect([$previousUnitId, (int) $validated['id_satuan']])->filter()->unique()->sort()->values();
            $units = Satuan::whereIn('id', $unitIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
            $barang = Barang::whereKey($id)->lockForUpdate()->firstOrFail();
            MasterDataUsage::requireActive($barang, 'is_active');
            if ((int) $barang->id_satuan !== (int) $previousUnitId || !$units->has((int) $validated['id_satuan'])) {
                throw ValidationException::withMessages(['id_satuan' => 'Satuan barang berubah. Muat ulang formulir dan coba lagi.']);
            }
            $target = $units->get((int) $validated['id_satuan']);
            $previous = $units->get((int) $previousUnitId);
            $this->validateCustomStock($target, $validated, $barang);
            $changedUnit = (int) $barang->id_satuan !== (int) $target->id;
            $sameConversion = $previous && collect(['dus', 'pack', 'pcs'])->every(fn ($key) => $previous->{$key} == $target->{$key});
            $this->ensureUnitChangeAllowed($barang, $validated);
            $stockUnchanged = collect(['qtystok', 'stok_sub', 'stok_super_sub'])->every(fn ($key) => (int) $barang->{$key} === (int) $validated[$key]);
            $labelOnly = $changedUnit && $sameConversion && $stockUnchanged && (int) $barang->harga_jual_dus === (int) $validated['harga_jual_dus'];
            $preserveCustomPrices = $target->custom_units && (!$changedUnit || $sameConversion)
                && (int) $barang->harga_jual_dus === (int) $validated['harga_jual_dus'];
            $prices = ($labelOnly || $preserveCustomPrices)
                ? ['harga_jual_dus' => (int) $barang->harga_jual_dus, 'harga_jual_pack' => (int) $barang->harga_jual_pack, 'harga_jual_pcs' => (int) $barang->harga_jual_pcs]
                : Barang::unitSalePricesFromDus((int) $validated['harga_jual_dus'], $target);
            $barang->fill(array_merge($validated, $prices))->setRelation('satuan', $target);
            $unitOptions = $target->unitOptions();
            $manualTwoUnitStock = $target->custom_units
                && (isset($unitOptions['pack']) xor isset($unitOptions['pcs']));
            if (!$labelOnly && !$manualTwoUnitStock && !($target->custom_units && $stockUnchanged)) {
                $barang->normalizeStockToDus();
            }
            $barang->grand_total = (int) $barang->qtystok * (int) $barang->harga_modal;
            $barang->save();
        }, 3);
        return redirect()->route('barang.index')->with('success', '✅ Data barang berhasil diperbarui.');
    }

    private function ensureUnitChangeAllowed(Barang $barang, array $validated): void
    {
        if ((int) $barang->id_satuan === (int) $validated['id_satuan']) {
            return;
        }

        if ((int) $barang->stok_sub !== 0 || (int) $barang->stok_super_sub !== 0
            || (int) $validated['stok_sub'] !== 0 || (int) $validated['stok_super_sub'] !== 0) {
            throw ValidationException::withMessages(['id_satuan' => 'Satuan hanya dapat diganti jika stok Pack dan Pcs adalah nol.']);
        }

        if ($location = MasterDataUsage::stockLocation($barang, false)) {
            throw ValidationException::withMessages(['id_satuan' => "Satuan tidak dapat diganti karena barang masih memiliki stok aktif di {$location}."]);
        }
    }

    public function destroy($id)
    {
        DB::transaction(function () use ($id) {
            $barang = Barang::lockForUpdate()->findOrFail($id);
            if (MasterDataUsage::stockLocation($barang) || MasterDataUsage::barangHasHistory($barang)) {
                throw ValidationException::withMessages(['barang' => 'Barang memiliki stok atau riwayat transaksi dan tidak boleh dihapus.']);
            }
            $barang->delete();
        }, 3);

        return redirect()->route('barang.index')
            ->with('success', '🗑️ Data barang berhasil dihapus.');
    }

    private function stockColumnForUnit(string $unit): string
    {
        return match (strtolower($unit)) {
            'dus' => 'qtystok',
            'pack' => 'stok_sub',
            'pcs' => 'stok_super_sub',
            default => throw ValidationException::withMessages(['jenis' => 'Satuan barang tidak valid.']),
        };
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

    private function nextReturCode(): string
    {
        $prefix = 'RTR-PMD/'.now()->format('my').'-';
        $last = ReturBarang::query()
            ->where('kode_retur', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('kode_retur');
        $number = $last ? (int) Str::afterLast($last, '-') : 0;

        return $prefix.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }
}
