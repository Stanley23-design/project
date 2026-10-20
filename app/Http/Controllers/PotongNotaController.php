<?php

namespace App\Http\Controllers;

use App\FinancialBalanceService;
use App\Models\FinancialBalance;
use App\Models\Pelunasan;
use App\Models\PotongNota;
use App\Models\PotongNotaItem;
use App\Models\ReturBarang;
use App\Models\ReturBarangItem;
use App\Models\ReturBarangProcess;
use App\Models\ReturBarangProcessItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PotongNotaController extends Controller
{
    public function selectionOptions(Request $request, string $source, string $resource)
    {
        $permission = match ($source) {
            'kantor' => 'potong_nota_kantor', 'sales' => 'potong_nota_barang_keluar',
            'distributor' => 'potong_nota_distributor', default => null,
        };
        abort_unless($permission && in_array($resource, ['returns', 'balances'], true), 404);
        abort_unless($request->user()->canAccessPage($permission), 403);
        $selection = app(\App\Queries\PotongNotaSelectionQuery::class);
        $query = $selection->returns($source);
        if ($resource === 'returns') {
            $column = $source === 'distributor' ? 'kode_proses' : 'kode_retur';
            return \App\Queries\SelectOptions::respond($request, $query, $column, ['*'], fn ($row) => [
                'id' => (string) $row->id, 'text' => $row->{$column}.' | '.($source === 'distributor'
                    ? ($row->distributor?->nama_distributor ?? '-') : ($row->outlet?->nama_outlet ?? data_get($row->info_source, 'outlet', '-'))),
            ]);
        }
        $retur = $query->find((int) $request->input('retur_id'));
        return \App\Queries\SelectOptions::respond($request, $selection->balances($source, $retur), 'source_code',
            ['id', 'source_code', 'remaining_amount'], fn ($balance) => [
                'id' => (string) $balance->id, 'text' => $balance->source_code.' | Sisa Rp '.number_format($balance->remaining_amount, 0, ',', '.'),
                'remaining' => (int) $balance->remaining_amount,
            ]);
    }

    private function initialBalances(string $source, $retur)
    {
        $query = app(\App\Queries\PotongNotaSelectionQuery::class)->balances($source, $retur);
        $selected = array_filter((array) old('financial_balance_ids', old('financial_balance_id') ? [old('financial_balance_id')] : []));
        $rows = (clone $query)->orderBy('transaction_date')->orderBy('id')->limit(20)->get();
        return !$selected ? $rows : $rows->concat((clone $query)->whereIn('id', $selected)->get())->unique('id')->values();
    }

    public function kantor(Request $request)
    {
        return $this->customerPage($request, ReturBarang::SOURCE_KANTOR);
    }

    public function barangKeluar(Request $request)
    {
        return $this->customerPage($request, ReturBarang::SOURCE_SALES);
    }

    public function printKantorSelected(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:potong_notas,id',
        ]);

        $ids = collect($validated['ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $records = PotongNota::with([
            'balance.outlet.wilayah',
            'returBarang.outlet.wilayah',
        ])
            ->where('account_type', FinancialBalance::TYPE_RECEIVABLE)
            ->whereHas('returBarang', fn ($query) => $query->where('source_type', ReturBarang::SOURCE_KANTOR))
            ->whereIn('id', $ids)
            ->orderBy('tanggal_potong_nota')
            ->orderBy('kode_potong_nota')
            ->get();

        if ($records->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'ids' => 'Salah satu Potong Nota outlet yang dipilih tidak ditemukan.',
            ]);
        }

        return view('potong-nota.cetak-rekap-kantor', [
            'records' => $records,
            'dateFrom' => $records->min('tanggal_potong_nota'),
            'dateTo' => $records->max('tanggal_potong_nota'),
        ]);
    }

    public function printSalesSelected(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:potong_notas,id',
        ]);

        $ids = collect($validated['ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $records = PotongNota::with([
            'balance.outlet.wilayah',
            'returBarang.outlet.wilayah',
        ])
            ->where('account_type', FinancialBalance::TYPE_RECEIVABLE)
            ->whereHas('returBarang', fn ($query) => $query->where('source_type', ReturBarang::SOURCE_SALES))
            ->whereIn('id', $ids)
            ->orderBy('tanggal_potong_nota')
            ->orderBy('kode_potong_nota')
            ->get();

        if ($records->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'ids' => 'Salah satu Potong Nota sales yang dipilih tidak ditemukan.',
            ]);
        }

        return view('potong-nota.cetak-rekap-sales', [
            'records' => $records,
            'dateFrom' => $records->min('tanggal_potong_nota'),
            'dateTo' => $records->max('tanggal_potong_nota'),
        ]);
    }

    public function distributor(Request $request)
    {
        $request->validate(['retur_barang_process_id' => 'nullable|integer|exists:retur_barang_processes,id']);

        $selectedProcess = app(\App\Queries\PotongNotaSelectionQuery::class)->returns('distributor')
            ->with(['items' => fn ($query) => $query->withSum('potongNotaItems as allocated_amount', 'total_amount')])
            ->find($request->integer('retur_barang_process_id'));
        $processes = $selectedProcess ? collect([$selectedProcess]) : collect();
        $balances = $this->initialBalances('distributor', $selectedProcess);

        $records = PotongNota::with(['balance.distributor', 'returProcess.returBarang', 'items'])
            ->where('account_type', FinancialBalance::TYPE_PAYABLE)
            ->orderByDesc('tanggal_potong_nota')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('potong-nota.distributor', compact('processes', 'selectedProcess', 'balances', 'records'));
    }

    public function storeCustomer(Request $request)
    {
        $validated = $request->validate([
            'source_type' => ['required', Rule::in([ReturBarang::SOURCE_KANTOR, ReturBarang::SOURCE_SALES])],
            'retur_barang_id' => 'required|integer|exists:retur_barangs,id',
            'financial_balance_id' => 'nullable|integer|exists:financial_balances,id',
            'financial_balance_ids' => 'nullable|array|min:1|max:10',
            'financial_balance_ids.*' => 'integer|exists:financial_balances,id',
            'tanggal_potong_nota' => 'required|date',
            'catatan' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:100',
            'items.*.retur_barang_item_id' => 'required|integer|exists:retur_barang_items,id',
            'items.*.nilai_potong' => 'nullable|integer|min:0',
        ]);

        $potongNotas = DB::transaction(function () use ($validated) {
            $retur = ReturBarang::with('items')->lockForUpdate()->findOrFail($validated['retur_barang_id']);
            if ($retur->source_type !== $validated['source_type']) {
                throw ValidationException::withMessages(['retur_barang_id' => 'Jenis retur tidak sesuai halaman Potong Nota.']);
            }

            $balances = $this->selectedBalances($validated, FinancialBalance::TYPE_RECEIVABLE, 'financial_balance_ids');
            foreach ($balances as $balance) {
                if ((int) $balance->outlet_id !== (int) $retur->outlet_id) {
                    throw ValidationException::withMessages(['financial_balance_ids' => 'Piutang yang dipilih harus milik customer/outlet retur ini.']);
                }
            }

            $rows = collect($validated['items'])->filter(fn ($row) => (int) ($row['nilai_potong'] ?? 0) > 0)->values();
            $this->validateSelectedRows($rows, 'retur_barang_item_id', 'Isi minimal satu nilai rupiah untuk Potong Nota.');
            $items = ReturBarangItem::where('retur_barang_id', $retur->id)
                ->whereIn('id', $rows->pluck('retur_barang_item_id'))
                ->lockForUpdate()->get()->keyBy('id');
            if ($items->count() !== $rows->count()) {
                throw ValidationException::withMessages(['items' => 'Ada barang yang tidak berasal dari retur terpilih.']);
            }

            $used = PotongNotaItem::whereIn('retur_barang_item_id', $items->keys())
                ->selectRaw('retur_barang_item_id, SUM(total_amount) as total_amount')
                ->groupBy('retur_barang_item_id')
                ->pluck('total_amount', 'retur_barang_item_id');
            $prepared = collect();
            foreach ($rows as $index => $row) {
                $item = $items->get((int) $row['retur_barang_item_id']);
                $requested = (int) $row['nilai_potong'];
                $unit = (int) round((int) $item->nilai_retur / max(1, (int) $item->qty_retur));
                $availableAmount = max(0, (int) $item->nilai_retur - (int) ($used[$item->id] ?? 0));
                if ($requested > $availableAmount) {
                    $message = "Sisa nilai {$item->nama_barang} untuk Potong Nota hanya Rp ".number_format($availableAmount, 0, ',', '.').",-";
                    throw ValidationException::withMessages(["items.{$index}.nilai_potong" => $message]);
                }
                // Customer potong nota is monetary; no returned-item quantity is consumed here.
                $prepared->push(['item' => $item, 'qty' => 0, 'unit' => $unit, 'total' => $requested]);
            }

            return $this->postPotongNotaAcrossBalances(
                $balances,
                $prepared,
                $validated['tanggal_potong_nota'],
                $validated['catatan'] ?? null,
                $retur,
                null
            );
        }, 3);

        $route = $validated['source_type'] === ReturBarang::SOURCE_SALES ? 'potong_nota.barang_keluar' : 'potong_nota.kantor';
        $codes = $potongNotas->pluck('kode_potong_nota')->join(', ');

        return redirect()->route($route, ['retur_barang_id' => $validated['retur_barang_id']])
            ->with('success', "Potong Nota {$codes} berhasil diterapkan ke piutang.");
    }

    public function storeDistributor(Request $request)
    {
        $validated = $request->validate([
            'retur_barang_process_id' => 'required|integer|exists:retur_barang_processes,id',
            'financial_balance_id' => 'nullable|integer|exists:financial_balances,id',
            'financial_balance_ids' => 'nullable|array|min:1|max:10',
            'financial_balance_ids.*' => 'integer|exists:financial_balances,id',
            'tanggal_potong_nota' => 'required|date',
            'catatan' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:100',
            'items.*.retur_barang_process_item_id' => 'required|integer|exists:retur_barang_process_items,id',
            'items.*.qty' => 'nullable|integer|min:0',
        ]);

        $potongNotas = DB::transaction(function () use ($validated) {
            $process = ReturBarangProcess::with(['items', 'returBarang'])->lockForUpdate()
                ->findOrFail($validated['retur_barang_process_id']);
            if ($process->process_type !== ReturBarangProcess::TYPE_DISTRIBUTOR) {
                throw ValidationException::withMessages(['retur_barang_process_id' => 'Proses ini bukan pengiriman Retur Stok ke distributor.']);
            }

            $balances = $this->selectedBalances($validated, FinancialBalance::TYPE_PAYABLE, 'financial_balance_ids');
            foreach ($balances as $balance) {
                if ((int) $balance->distributor_id !== (int) $process->distributor_id) {
                    throw ValidationException::withMessages(['financial_balance_ids' => 'Utang yang dipilih harus milik distributor retur ini.']);
                }
            }

            $rows = collect($validated['items'])->filter(fn ($row) => (int) ($row['qty'] ?? 0) > 0)->values();
            $this->validateSelectedRows($rows, 'retur_barang_process_item_id');
            $items = ReturBarangProcessItem::where('retur_barang_process_id', $process->id)
                ->whereIn('id', $rows->pluck('retur_barang_process_item_id'))
                ->lockForUpdate()->get()->keyBy('id');
            if ($items->count() !== $rows->count()) {
                throw ValidationException::withMessages(['items' => 'Ada barang yang tidak berasal dari proses retur distributor terpilih.']);
            }

            $used = PotongNotaItem::whereIn('retur_barang_process_item_id', $items->keys())
                ->selectRaw('retur_barang_process_item_id, SUM(total_amount) as total_amount')
                ->groupBy('retur_barang_process_item_id')
                ->pluck('total_amount', 'retur_barang_process_item_id');
            $prepared = collect();
            foreach ($rows as $index => $row) {
                $item = $items->get((int) $row['retur_barang_process_item_id']);
                $qty = (int) $row['qty'];
                $unit = (int) $item->harga_satuan;
                $requested = $qty * $unit;
                $availableAmount = max(0, (int) $item->total_nilai - (int) ($used[$item->id] ?? 0));
                if ($requested > $availableAmount) {
                    throw ValidationException::withMessages(["items.{$index}.qty" => "Sisa nilai {$item->nama_barang} untuk Potong Nota hanya Rp ".number_format($availableAmount, 0, ',', '.').",-"]);
                }
                $prepared->push(['item' => $item, 'qty' => $qty, 'unit' => $unit, 'total' => $requested]);
            }

            return $this->postPotongNotaAcrossBalances(
                $balances,
                $prepared,
                $validated['tanggal_potong_nota'],
                $validated['catatan'] ?? null,
                null,
                $process
            );
        }, 3);
        $codes = $potongNotas->pluck('kode_potong_nota')->join(', ');

        return redirect()->route('potong_nota.distributor', ['retur_barang_process_id' => $validated['retur_barang_process_id']])
            ->with('success', "Potong Nota {$codes} berhasil diterapkan ke utang distributor.");
    }

    private function customerPage(Request $request, string $sourceType)
    {
        $request->validate(['retur_barang_id' => 'nullable|integer|exists:retur_barangs,id']);

        $selectedReturn = app(\App\Queries\PotongNotaSelectionQuery::class)->returns($sourceType)
            ->with(['items' => fn ($query) => $query->withSum('potongNotaItems as allocated_amount', 'total_amount')])
            ->find($request->integer('retur_barang_id'));
        $returns = $selectedReturn ? collect([$selectedReturn]) : collect();
        $balances = $this->initialBalances($sourceType, $selectedReturn);

        $records = PotongNota::with(['balance.outlet', 'returBarang.barangKeluar', 'items'])
            ->where('account_type', FinancialBalance::TYPE_RECEIVABLE)
            ->whereHas('returBarang', fn ($query) => $query->where('source_type', $sourceType))
            ->orderByDesc('tanggal_potong_nota')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();
        $isSales = $sourceType === ReturBarang::SOURCE_SALES;
        $pageTitle = $isSales ? 'Potong Nota Sales / Barang Keluar' : 'Potong Nota Penjualan Kantor';

        return view('potong-nota.customer', compact(
            'returns', 'selectedReturn', 'balances', 'records', 'isSales', 'pageTitle', 'sourceType'
        ));
    }

    private function postPotongNota(
        FinancialBalance $balance,
        $prepared,
        string $date,
        ?string $notes,
        ?ReturBarang $retur,
        ?ReturBarangProcess $process
    ): PotongNota {
        if ($prepared->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Isi minimal satu qty barang untuk Potong Nota.']);
        }
        $total = (int) $prepared->sum('total');
        if ($total <= 0 || $total > (int) $balance->remaining_amount) {
            throw ValidationException::withMessages(['items' => 'Total Potong Nota harus lebih dari nol dan tidak boleh melebihi sisa saldo.']);
        }

        $prefix = $balance->account_type === FinancialBalance::TYPE_RECEIVABLE ? 'PNO-PMD/' : 'PND-PMD/';
        $potongNota = PotongNota::create([
            'kode_potong_nota' => $this->nextCode($prefix, PotongNota::query(), 'kode_potong_nota'),
            'account_type' => $balance->account_type,
            'financial_balance_id' => $balance->id,
            'retur_barang_id' => $retur?->id,
            'retur_barang_process_id' => $process?->id,
            'user_id' => auth()->id(),
            'nama_user' => auth()->user()->name,
            'tanggal_potong_nota' => Carbon::parse($date),
            'total_amount' => $total,
            'status' => PotongNota::STATUS_POSTED,
            'catatan' => $notes,
        ]);

        foreach ($prepared as $row) {
            $item = $row['item'];
            $potongNota->items()->create([
                'retur_barang_item_id' => $retur ? $item->id : null,
                'retur_barang_process_item_id' => $process ? $item->id : null,
                'barang_id' => $item->barang_id,
                'nama_barang' => $item->nama_barang,
                'qty' => $row['qty'],
                'jenis' => $item->jenis,
                'nama_satuan' => $item->nama_satuan,
                'unit_amount' => $row['unit'],
                'total_amount' => $row['total'],
            ]);
        }

        $before = (int) $balance->remaining_amount;
        $updated = app(FinancialBalanceService::class)->apply($balance, $total, 'deduction');
        Pelunasan::create([
            'kode_pelunasan' => $this->nextCode('PLN-PMD/', Pelunasan::query(), 'kode_pelunasan'),
            'financial_balance_id' => $updated->id,
            'potong_nota_id' => $potongNota->id,
            'account_type' => $updated->account_type,
            'user_id' => auth()->id(),
            'nama_user' => auth()->user()->name,
            'tanggal_pelunasan' => Carbon::parse($date),
            'metode' => Pelunasan::METHOD_POTONG_NOTA,
            'total_bayar' => $total,
            'saldo_sebelum' => $before,
            'saldo_sesudah' => (int) $updated->remaining_amount,
            'pelunasan_penuh' => (int) $updated->remaining_amount === 0,
            'status' => Pelunasan::STATUS_POSTED,
            'keterangan' => 'Potong Nota '.$potongNota->kode_potong_nota.($notes ? ' - '.$notes : ''),
        ]);

        if ($retur) {
            $allocated = (int) $retur->potongNotas()->sum('total_amount');
            $totalValue = (int) $retur->items()->sum('nilai_retur');
            $retur->update([
                'nilai_potong_nota' => $allocated,
                'status_finansial' => $allocated >= $totalValue ? 'selesai' : 'sebagian',
            ]);
        }

        if ($process) {
            $allocated = (int) $process->potongNotas()->sum('total_amount');
            $totalValue = (int) $process->items()->sum('total_nilai');
            $process->update([
                'metode_finansial' => $allocated >= $totalValue ? 'potong_nota_supplier' : 'potong_nota_supplier_sebagian',
            ]);
        }

        return $potongNota;
    }

    private function selectedBalances(array $validated, string $accountType, string $field)
    {
        $ids = collect($validated[$field] ?? [])
            ->when(
                empty($validated[$field] ?? []) && !empty($validated['financial_balance_id'] ?? null),
                fn ($collection) => $collection->push($validated['financial_balance_id'])
            )
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values();

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([$field => 'Pilih minimal satu nota untuk Potong Nota.']);
        }
        if ($ids->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages([$field => 'Nota yang sama tidak boleh dipilih lebih dari satu kali.']);
        }

        $found = FinancialBalance::whereIn('id', $ids)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        if ($found->count() !== $ids->count()) {
            throw ValidationException::withMessages([$field => 'Ada nota yang tidak ditemukan.']);
        }

        $balances = $ids->map(fn (int $id) => $found->get($id));
        foreach ($balances as $balance) {
            if ($balance->account_type !== $accountType || (int) $balance->remaining_amount <= 0) {
                throw ValidationException::withMessages([$field => 'Nota yang dipilih tidak aktif atau sudah lunas.']);
            }
        }

        return $balances;
    }

    private function postPotongNotaAcrossBalances(
        $balances,
        $prepared,
        string $date,
        ?string $notes,
        ?ReturBarang $retur,
        ?ReturBarangProcess $process
    ) {
        if ($prepared->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Isi minimal satu qty barang untuk Potong Nota.']);
        }

        $totalNeeded = (int) $prepared->sum('total');
        $totalBalance = (int) $balances->sum(fn (FinancialBalance $balance) => (int) $balance->remaining_amount);
        if ($totalNeeded <= 0) {
            throw ValidationException::withMessages(['items' => 'Total Potong Nota harus lebih dari nol.']);
        }
        if ($totalNeeded > $totalBalance) {
            throw ValidationException::withMessages([
                'financial_balance_ids' => 'Total Potong Nota melebihi total sisa nota yang dipilih. Tambahkan nota lain untuk memotong sisa nilai retur.',
            ]);
        }

        $pending = $prepared->map(fn (array $row) => [
            'item' => $row['item'],
            'qty_left' => (int) $row['qty'],
            'unit' => max(1, (int) $row['unit']),
            'amount_left' => (int) $row['total'],
        ])->values()->all();
        $created = collect();

        foreach ($balances as $balance) {
            $capacity = (int) $balance->remaining_amount;
            $allocation = collect();

            foreach ($pending as &$row) {
                if ($capacity <= 0) {
                    break;
                }
                if ((int) $row['amount_left'] <= 0) {
                    continue;
                }

                $amount = min($capacity, (int) $row['amount_left']);
                $qty = 0;
                if ((int) $row['qty_left'] > 0) {
                    $qty = $amount >= (int) $row['unit']
                        ? min((int) $row['qty_left'], max(1, intdiv($amount, (int) $row['unit'])))
                        : 1;
                    if ($amount === (int) $row['amount_left']) {
                        $qty = (int) $row['qty_left'];
                    }
                    $qty = min($qty, (int) $row['qty_left']);
                    $row['qty_left'] = max(0, (int) $row['qty_left'] - $qty);
                }

                $allocation->push([
                    'item' => $row['item'],
                    'qty' => $qty,
                    'unit' => $qty > 0 ? (int) round($amount / max(1, $qty)) : (int) $row['unit'],
                    'total' => $amount,
                ]);

                $row['amount_left'] = max(0, (int) $row['amount_left'] - $amount);
                $capacity -= $amount;
            }
            unset($row);

            if ($allocation->isNotEmpty()) {
                $created->push($this->postPotongNota($balance, $allocation, $date, $notes, $retur, $process));
            }
        }

        $remaining = (int) collect($pending)->sum('amount_left');
        if ($remaining > 0) {
            throw ValidationException::withMessages([
                'financial_balance_ids' => 'Masih ada nilai retur yang belum terpotong. Tambahkan nota lain.',
            ]);
        }

        return $created;
    }

    private function validateSelectedRows($rows, string $key, string $emptyMessage = 'Isi minimal satu qty barang untuk Potong Nota.'): void
    {
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['items' => $emptyMessage]);
        }
        if ($rows->pluck($key)->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Barang yang sama tidak boleh dipilih dua kali.']);
        }
    }

    private function nextCode(string $basePrefix, $query, string $column): string
    {
        $prefix = $basePrefix.now()->format('my').'-';
        $last = $query->where($column, 'like', $prefix.'%')->orderByDesc('id')->lockForUpdate()->value($column);
        $number = $last ? (int) Str::afterLast($last, '-') : 0;

        return $prefix.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }
}
