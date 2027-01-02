<?php

namespace App\Http\Controllers;

use App\FinancialBalanceService;
use App\GiroHoldClearingService;
use App\GiroHoldService;
use App\SalesIncentiveService;
use App\Models\Distributor;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Queries\GiroStatusQuery;
use App\Queries\FinancialStatusQuery;
use App\Models\Outlet;
use App\Models\PembelianBarang;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\Pelunasan;
use App\Models\TblBelibarang;
use App\Models\Wilayah;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PelunasanController extends Controller
{
    public function statusPartyOptions(Request $request)
    {
        $type = $request->input('jenis');
        abort_unless(in_array($type, [FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::TYPE_PAYABLE], true), 422);
        $giro = $request->query('giro') === '1';
        abort_if($giro && $type !== FinancialBalance::TYPE_RECEIVABLE, 422);
        $access = $giro ? 'pelunasan_hold_piutang' : ($type === FinancialBalance::TYPE_RECEIVABLE ? 'pelunasan_piutang' : 'pelunasan_utang');
        abort_unless($request->user()->canAccessPage($access), 403);

        return $type === FinancialBalance::TYPE_RECEIVABLE
            ? \App\Queries\SelectOptions::respond($request, Outlet::with('wilayah:id,nama_wilayah'), 'nama_outlet', ['id', 'nama_outlet', 'id_wilayah'], fn ($outlet) => [
                'id' => (string) $outlet->id,
                'text' => $outlet->nama_outlet.($outlet->wilayah ? ' ('.$outlet->wilayah->nama_wilayah.')' : ''),
            ])
            : \App\Queries\SelectOptions::respond($request, Distributor::query(), 'nama_distributor', ['id', 'nama_distributor']);
    }

    public function partyOptions(Request $request)
    {
        abort_unless($request->user()->canAccessPage('pelunasan_input'), 403);
        $type = $request->input('jenis', FinancialBalance::TYPE_PAYABLE);
        if (!in_array($type, [FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::TYPE_PAYABLE], true)) {
            return response()->json(['errors' => ['jenis' => ['Jenis akun tidak valid.']]], 422);
        }
        return $type === FinancialBalance::TYPE_RECEIVABLE
            ? \App\Queries\SelectOptions::respond($request, Outlet::active()->with('wilayah:id,nama_wilayah'), 'nama_outlet', ['id', 'nama_outlet', 'id_wilayah'], fn ($outlet) => [
                'id' => (string) $outlet->id,
                'text' => $outlet->nama_outlet.($outlet->wilayah ? ' ('.$outlet->wilayah->nama_wilayah.')' : ''),
            ])
            : \App\Queries\SelectOptions::respond($request, Distributor::query(), 'nama_distributor', ['id', 'nama_distributor']);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'jenis' => ['nullable', Rule::in([FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::TYPE_PAYABLE])],
            'party_id' => 'nullable|integer',
            'financial_balance_id' => 'nullable|integer|exists:financial_balances,id',
            'nota_search' => 'nullable|string|max:100',
            'nota_page' => 'nullable|integer|min:1',
        ]);
        $type = $filters['jenis'] ?? FinancialBalance::TYPE_PAYABLE;
        $partyId = isset($filters['party_id']) ? (int) $filters['party_id'] : null;
        $parties = !$partyId ? collect() : ($type === FinancialBalance::TYPE_RECEIVABLE
            ? Outlet::with('wilayah:id,nama_wilayah')->whereKey($partyId)->get(['id', 'nama_outlet', 'id_wilayah'])
            : Distributor::whereKey($partyId)->get(['id', 'nama_distributor']));
        $balanceQuery = FinancialBalance::with(['outlet', 'distributor'])
            ->where('account_type', $type)
            ->where('remaining_amount', '>', 0)
            ->whereRaw('LOWER(TRIM(payment_type)) = ?', ['kredit'])
            ->when($partyId, function ($query) use ($type, $partyId) {
                $query->where(
                    $type === FinancialBalance::TYPE_RECEIVABLE ? 'outlet_id' : 'distributor_id',
                    $partyId
                );
            });
        $balanceQuery->when($filters['nota_search'] ?? null, fn ($query, $search) => $query->where('source_code', 'like', '%'.$search.'%'));
        $selectedBalance = $partyId && !empty($filters['financial_balance_id'])
            ? (clone $balanceQuery)->find((int) $filters['financial_balance_id']) : null;
        $page = (int) ($filters['nota_page'] ?? 1);
        if ($selectedBalance && !isset($filters['nota_page'])) {
            $rank = (clone $balanceQuery)->where(function ($query) use ($selectedBalance) {
                $query->where('transaction_date', '<', $selectedBalance->transaction_date)
                    ->orWhere(fn ($same) => $same->where('transaction_date', $selectedBalance->transaction_date)->where('id', '<=', $selectedBalance->id));
            })->count();
            $page = max(1, (int) ceil($rank / 20));
        }
        $balances = $partyId
            ? $balanceQuery->orderBy('transaction_date')->orderBy('id')->paginate(20, ['*'], 'nota_page', $page)->withQueryString()
            : collect();
        if ($selectedBalance) {
            $selectedBalance->load(['pelunasans' => fn ($query) => $query->orderByDesc('tanggal_pelunasan')]);
        }

        return view('potong-nota.pelunasan', compact(
            'type',
            'parties',
            'partyId',
            'balances',
            'selectedBalance'
        ));
    }

    public function history(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:150',
            'jenis' => ['nullable', Rule::in([FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::TYPE_PAYABLE])],
            'metode' => ['nullable', Rule::in(['potong_nota', 'pelunasan', 'cash', 'transfer', 'giro', 'lainnya'])],
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'per_page' => ['nullable', Rule::in([5, 10, 25, 50])],
        ]);

        $records = Pelunasan::with('balance')
            // Giro instruments are listed on Hold Giro pages, not in this payment-history table.
            // Exclude both current channelled settlements and legacy rows that stored Giro in metode.
            ->where(function ($query) {
                $query->whereRaw("LOWER(TRIM(COALESCE(metode_pembayaran, ''))) <> ?", ['giro'])
                    ->where(function ($query) {
                        $query->whereNotNull('metode_pembayaran')
                            ->orWhereRaw("LOWER(TRIM(COALESCE(metode, ''))) <> ?", ['giro']);
                    });
            })
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('kode_pelunasan', 'like', "%{$search}%")
                        ->orWhereHas('balance', fn ($balanceQuery) => $balanceQuery
                            ->where('source_code', 'like', "%{$search}%")
                            ->orWhere('party_name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['jenis'] ?? null, fn ($query, $type) => $query->where('account_type', $type))
            ->when($filters['metode'] ?? null, function ($query, $method) {
                match ($method) {
                    'potong_nota' => $query->where('metode', Pelunasan::METHOD_POTONG_NOTA),
                    'pelunasan' => $query->where('metode', Pelunasan::METHOD_PAYMENT)->whereNull('metode_pembayaran'),
                    'cash' => $query->where(function ($query) {
                        $query->where('metode_pembayaran', 'cash')
                            ->orWhere(fn ($legacyQuery) => $legacyQuery->whereNull('metode_pembayaran')->where('metode', 'cash'));
                    }),
                    'transfer' => $query->where(function ($query) {
                        $query->where('metode_pembayaran', 'transfer')
                            ->orWhere(fn ($legacyQuery) => $legacyQuery
                                ->whereNull('metode_pembayaran')->where('metode', 'transfer'));
                    }),
                    'giro' => $query->where(function ($query) {
                        $query->where('metode_pembayaran', 'giro')
                            ->orWhere(fn ($legacyQuery) => $legacyQuery
                                ->whereNull('metode_pembayaran')->where('metode', 'giro'));
                    }),
                    'lainnya' => $query->whereNull('metode_pembayaran')
                        ->whereNotIn('metode', [Pelunasan::METHOD_POTONG_NOTA, Pelunasan::METHOD_PAYMENT, 'cash', 'transfer', 'giro']),
                };
            })
            ->when($filters['from_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'tanggal_pelunasan', $date, null))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => \App\Queries\ReportDateRange::apply($query, 'tanggal_pelunasan', null, $date))
            ->orderByDesc('tanggal_pelunasan')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->withQueryString();

        return view('potong-nota.histori-pelunasan', compact('records', 'filters'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'jenis' => ['required', Rule::in([FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::TYPE_PAYABLE])],
            'financial_balance_id' => 'required|integer|exists:financial_balances,id',
            'tanggal_pelunasan' => 'required|date',
            'metode_pembayaran' => ['required', Rule::in(['cash', 'transfer', 'giro'])],
            'total_bayar' => 'nullable|integer|min:1',
            'pelunasan_penuh' => 'nullable|boolean',
            'no_giro' => 'nullable|string|max:100',
            'hari_cair_giro' => 'nullable|required_if:metode_pembayaran,giro|date_format:Y-m-d',
            'keterangan' => 'nullable|string|max:1000',
        ]);

        if ($validated['metode_pembayaran'] === 'giro') {
            $validated['no_giro'] = trim((string) ($validated['no_giro'] ?? ''));
            if ($validated['no_giro'] === '') {
                throw ValidationException::withMessages(['no_giro' => 'Nomor Giro wajib diisi.']);
            }
        }

        $pelunasan = DB::transaction(function () use ($validated) {
            $balance = FinancialBalance::lockForUpdate()->findOrFail($validated['financial_balance_id']);
            if ($balance->account_type !== $validated['jenis']
                || !app(FinancialBalanceService::class)->isCreditPaymentName($balance->payment_type)
                || (int) $balance->remaining_amount <= 0) {
                throw ValidationException::withMessages(['financial_balance_id' => 'Hanya saldo Kredit yang masih terbuka dan sesuai jenis akun yang dapat dilunasi.']);
            }

            $before = (int) $balance->remaining_amount;
            $amount = !empty($validated['pelunasan_penuh']) ? $before : (int) ($validated['total_bayar'] ?? 0);
            if ($amount <= 0 || $amount > $before) {
                throw ValidationException::withMessages(['total_bayar' => 'Total bayar harus lebih dari nol dan tidak boleh melebihi sisa saldo.']);
            }

            $updated = app(FinancialBalanceService::class)->apply($balance, $amount, 'payment');

            $pelunasan = Pelunasan::create([
                'kode_pelunasan' => $this->nextCode(),
                'financial_balance_id' => $updated->id,
                'potong_nota_id' => null,
                'account_type' => $updated->account_type,
                'user_id' => auth()->id(),
                'nama_user' => auth()->user()->name,
                'tanggal_pelunasan' => Carbon::parse($validated['tanggal_pelunasan']),
                'metode' => Pelunasan::METHOD_PAYMENT,
                'metode_pembayaran' => $validated['metode_pembayaran'],
                'total_bayar' => $amount,
                'saldo_sebelum' => $before,
                'saldo_sesudah' => (int) $updated->remaining_amount,
                'pelunasan_penuh' => (int) $updated->remaining_amount === 0,
                'status' => Pelunasan::STATUS_POSTED,
                'keterangan' => $validated['keterangan'] ?? null,
            ]);

            if ($validated['metode_pembayaran'] === 'giro') {
                app(GiroHoldService::class)->recordSettlement(
                    $pelunasan,
                    $validated['no_giro'],
                    $validated['hari_cair_giro']
                );
            }

            return $pelunasan;
        }, 3);

        app(SalesIncentiveService::class)->recordPelunasan($pelunasan);

        $redirectFilters = [
            'jenis' => $validated['jenis'],
            'party_id' => $pelunasan->balance?->outlet_id ?? $pelunasan->balance?->distributor_id,
        ];
        if ((int) $pelunasan->saldo_sesudah > 0) {
            $redirectFilters['financial_balance_id'] = $pelunasan->financial_balance_id;
        }

        return redirect()->route('pelunasan.index', $redirectFilters)
            ->with('success', "Pelunasan {$pelunasan->kode_pelunasan} berhasil disimpan.");
    }

    public function show(FinancialBalance $financialBalance)
    {
        $financialBalance->load([
            'pelunasans' => fn ($query) => $query->orderBy('tanggal_pelunasan'),
            'potongNotas',
        ]);

        $nota = match ($financialBalance->source_type) {
            FinancialBalance::SOURCE_OFFICE_SALE => $this->officeSaleNota($financialBalance),
            FinancialBalance::SOURCE_ROUTE_SALE => $this->routeSaleNota($financialBalance),
            FinancialBalance::SOURCE_PURCHASE => $this->purchaseNota($financialBalance),
            default => abort(404, 'Sumber nota tidak dikenali.'),
        };

        return view('potong-nota.nota-detail', compact('financialBalance', 'nota'));
    }

    public function piutang(Request $request)
    {
        return $this->statusPage($request, FinancialBalance::TYPE_RECEIVABLE);
    }

    public function utang(Request $request)
    {
        return $this->statusPage($request, FinancialBalance::TYPE_PAYABLE);
    }

    public function holdPiutangGiro(Request $request)
    {
        return $this->statusPage($request, FinancialBalance::TYPE_RECEIVABLE, true);
    }

    public function holdUtangGiro(Request $request)
    {
        return $this->statusPage($request, FinancialBalance::TYPE_PAYABLE, true);
    }

    public function createGiroClearing(Request $request, string $accountType, FinancialBalance $financialBalance)
    {
        $this->authorizeGiroClearing($request, $accountType, $financialBalance);
        $hold = $this->resolveGiroHold($request, $accountType, $financialBalance);
        $clearingService = app(GiroHoldClearingService::class);
        $remainingAmount = $hold
            ? $clearingService->remainingAmount($hold)
            : max(0, (int) $financialBalance->remaining_amount);

        abort_if($remainingAmount <= 0, 404);

        $originalAmount = (int) ($hold?->amount ?? $financialBalance->remaining_amount);
        $paidAmount = max(0, $originalAmount - $remainingAmount);
        $returnRoute = $accountType === FinancialBalance::TYPE_RECEIVABLE
            ? 'pelunasan.status_hold_piutang'
            : 'pelunasan.status_hold_utang';
        $formRoute = route('pelunasan.giro_payment.store', array_merge(Arr::except($request->query(), [
            'giro_hold_id', 'financialBalance', 'accountType',
        ]), [
            'accountType' => $accountType,
            'financialBalance' => $financialBalance->id,
        ], $hold ? ['giro_hold_id' => $hold->id] : []));

        return view('potong-nota.giro-clearing', [
            'accountType' => $accountType,
            'balance' => $financialBalance,
            'hold' => $hold,
            'originalAmount' => $originalAmount,
            'paidAmount' => $paidAmount,
            'remainingAmount' => $remainingAmount,
            'formRoute' => $formRoute,
            'returnRoute' => $returnRoute,
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function storeGiroClearing(Request $request, string $accountType, FinancialBalance $financialBalance)
    {
        $this->authorizeGiroClearing($request, $accountType, $financialBalance);
        $validated = $request->validate([
            'giro_hold_id' => 'nullable|integer',
            'submission_token' => 'required|uuid',
            'tanggal_pelunasan' => 'required|date',
            'total_bayar' => 'nullable|integer|min:1',
            'pelunasan_penuh' => 'nullable|boolean',
            'keterangan' => 'nullable|string|max:1000',
        ]);

        $hold = $this->resolveGiroHold($request, $accountType, $financialBalance, $validated['giro_hold_id'] ?? null);
        $clearingService = app(GiroHoldClearingService::class);
        $returnRoute = $accountType === FinancialBalance::TYPE_RECEIVABLE
            ? 'pelunasan.status_hold_piutang'
            : 'pelunasan.status_hold_utang';
        $returnQuery = Arr::except($request->query(), [
            'giro_hold_id', 'financialBalance', 'accountType',
        ]);
        if ($hold && $clearingService->existingPayment($hold, $validated['submission_token'])) {
            return redirect()->route($returnRoute, $returnQuery)
                ->with('success', 'Pembayaran pencairan Giro sudah pernah dicatat.');
        }

        $remainingAmount = $hold
            ? $clearingService->remainingAmount($hold)
            : max(0, (int) $financialBalance->remaining_amount);
        $amount = !empty($validated['pelunasan_penuh'])
            ? $remainingAmount
            : (int) ($validated['total_bayar'] ?? 0);

        if ($amount <= 0 || $amount > $remainingAmount) {
            throw ValidationException::withMessages([
                'total_bayar' => 'Total bayar harus lebih dari nol dan tidak boleh melebihi sisa Giro yang belum cair.',
            ]);
        }

        $paidAt = Carbon::parse($validated['tanggal_pelunasan'], config('closing.timezone', 'Asia/Makassar'));
        if ($hold) {
            $clearingService->recordPayment(
                $hold,
                $paidAt,
                $amount,
                $validated['submission_token'],
                $validated['keterangan'] ?? null
            );
        } else {
            $clearingService->recordLegacyOriginalPayment(
                $financialBalance,
                $paidAt,
                $amount,
                $validated['submission_token'],
                $validated['keterangan'] ?? null
            );
        }

        return redirect()->route($returnRoute, $returnQuery)
            ->with('success', 'Pembayaran pencairan Giro berhasil dicatat.');
    }

    public function printSelected(Request $request)
    {
        $validated = $request->validate([
            'jenis' => ['required', Rule::in([
                FinancialBalance::TYPE_RECEIVABLE,
                FinancialBalance::TYPE_PAYABLE,
            ])],
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'required|integer|distinct|exists:financial_balances,id',
            'wilayah_id' => 'nullable|integer|exists:wilayahs,id',
        ]);

        $ids = collect($validated['ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $records = FinancialBalance::query()
            ->where('account_type', $validated['jenis'])
            ->whereIn('id', $ids)
            ->orderBy('transaction_date')
            ->orderBy('source_code')
            ->get();

        if ($records->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'ids' => 'Salah satu nota yang dipilih tidak sesuai dengan jenis piutang atau utang.',
            ]);
        }

        return view('potong-nota.status-print', [
            'records' => $records,
            'type' => $validated['jenis'],
            'dateFrom' => $records->min('transaction_date'),
            'dateTo' => $records->max('transaction_date'),
            'selectedWilayah' => $validated['jenis'] === FinancialBalance::TYPE_RECEIVABLE && !empty($validated['wilayah_id'])
                ? Wilayah::find($validated['wilayah_id'], ['id', 'nama_wilayah'])
                : null,
        ]);
    }

    private function authorizeGiroClearing(Request $request, string $accountType, FinancialBalance $balance): void
    {
        abort_unless(
            in_array($accountType, [FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::TYPE_PAYABLE], true)
                && $balance->account_type === $accountType,
            404
        );

        $accessKey = $accountType === FinancialBalance::TYPE_RECEIVABLE
            ? 'pelunasan_hold_piutang'
            : 'pelunasan_hold_utang';
        abort_unless($request->user()?->canAccessPage($accessKey), 403);
    }

    private function resolveGiroHold(
        Request $request,
        string $accountType,
        FinancialBalance $balance,
        ?int $holdId = null
    ): ?GiroHold {
        $holdId ??= $request->integer('giro_hold_id') ?: null;

        if ($holdId) {
            return GiroHold::query()
                ->whereKey($holdId)
                ->where('financial_balance_id', $balance->id)
                ->where('account_type', $accountType)
                ->firstOrFail();
        }

        $originalHold = $balance->giroHolds()
            ->where('origin_type', 'original')
            ->where('account_type', $accountType)
            ->first();

        if ($originalHold) {
            return $originalHold;
        }

        abort_unless($balance->isGiro(), 404);

        return null;
    }

    private function statusPage(Request $request, string $type, bool $giroOnly = false)
    {
        $giroAsOfDate = Carbon::now(config('closing.timezone', 'Asia/Makassar'))->startOfDay();
        $statusValues = $giroOnly
            ? [FinancialBalance::GIRO_STATUS_HOLD, FinancialBalance::GIRO_STATUS_CAIR]
            : [
                FinancialBalance::STATUS_UNPAID,
                FinancialBalance::STATUS_PARTIAL,
                FinancialBalance::STATUS_PAID,
            ];
        $filterRules = [
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|array',
            'status.*' => [Rule::in($statusValues)],
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'per_page' => 'nullable|integer|in:5,10,25,50',
        ];
        if (!$giroOnly || $type === FinancialBalance::TYPE_RECEIVABLE) {
            $filterRules['party_id'] = 'nullable|integer|min:1|exists:'.($type === FinancialBalance::TYPE_RECEIVABLE ? 'outlets' : 'distributors').',id';
        }
        if ($type === FinancialBalance::TYPE_RECEIVABLE) {
            $filterRules['wilayah_ids'] = 'nullable|array|max:'.($giroOnly ? '2' : '1');
            $filterRules['wilayah_ids.*'] = 'nullable|integer|distinct|exists:wilayahs,id';
            if (!$giroOnly) {
                $filterRules['manual_nota'] = 'nullable|array';
                $filterRules['manual_nota.*'] = 'nullable|string|max:100';
            }
        }
        if ($type === FinancialBalance::TYPE_RECEIVABLE && !$giroOnly && $request->exists('manual_nota')) {
            $manualNotes = $request->input('manual_nota');
            $request->merge(['manual_nota' => is_array($manualNotes) ? $manualNotes : [$manualNotes]]);
        }
        $filters = $request->validate($filterRules);
        $filters['status'] = array_values($filters['status'] ?? []);
        $filters['wilayah_ids'] = array_map('intval', array_filter($filters['wilayah_ids'] ?? [], fn ($id) => $id !== null && $id !== ''));
        $filters['manual_nota'] = array_values(array_unique(array_filter(
            array_map(fn ($code) => trim((string) $code), $filters['manual_nota'] ?? []),
            fn ($code) => $code !== ''
        )));

        if ($giroOnly) {
            $query = app(GiroStatusQuery::class)->query($type, $filters, $giroAsOfDate);
            $summary = (clone $query)->selectRaw('COALESCE(SUM(original_amount), 0) AS original, COALESCE(SUM(remaining_amount), 0) AS remaining')->first();
            $totalOriginal = (int) $summary->original;
            $totalRemaining = (int) $summary->remaining;
            $records = $query->orderByDesc('transaction_date')->orderByDesc('balance_id')->orderByDesc('hold_id')
                ->paginate((int) ($filters['per_page'] ?? 10))->withQueryString();
            $balances = FinancialBalance::with(['outlet', 'distributor'])
                ->whereIn('id', $records->getCollection()->pluck('balance_id')->unique())->get()->keyBy('id');
            $records->setCollection($records->getCollection()->map(function ($instrument) use ($balances) {
                $row = clone $balances->get($instrument->balance_id);
                foreach (['original_amount', 'paid_amount', 'deduction_amount', 'remaining_amount', 'transaction_date', 'due_date', 'no_giro', 'giro_status'] as $field) {
                    $row->setAttribute($field, $instrument->$field);
                }
                $row->setAttribute('payment_type', 'Giro');
                $row->setAttribute('giro_hold_id', $instrument->hold_id);
                return $row;
            }));
        } else {
            $query = app(FinancialStatusQuery::class)->normal($type, $filters);
            $summary = (clone $query)->toBase()->selectRaw('COALESCE(SUM(original_amount), 0) AS original, COALESCE(SUM(remaining_amount), 0) AS remaining')->first();
            $totalOriginal = (int) $summary->original;
            $totalRemaining = (int) $summary->remaining;
            $records = $query->with(['outlet', 'distributor'])->orderByDesc('transaction_date')->orderByDesc('id')
                ->paginate((int) ($filters['per_page'] ?? 10))->withQueryString();
        }

        $isGiroPage = $giroOnly;

        $wilayahs = $type === FinancialBalance::TYPE_RECEIVABLE
            ? Wilayah::orderBy('nama_wilayah')->get()
            : collect();
        $selectedParty = !empty($filters['party_id'])
            ? ($type === FinancialBalance::TYPE_RECEIVABLE
                ? Outlet::with('wilayah:id,nama_wilayah')->find($filters['party_id'], ['id', 'nama_outlet', 'id_wilayah'])
                : Distributor::find($filters['party_id'], ['id', 'nama_distributor']))
            : null;

        return view('potong-nota.status-keuangan', compact(
            'records',
            'filters',
            'wilayahs',
            'type',
            'totalOriginal',
            'totalRemaining',
            'isGiroPage',
            'giroAsOfDate',
            'selectedParty'
        ));
    }

    private function nextCode(): string
    {
        $prefix = 'PLN-PMD/'.now()->format('my').'-';
        $last = Pelunasan::where('kode_pelunasan', 'like', $prefix.'%')
            ->orderByDesc('id')->lockForUpdate()->value('kode_pelunasan');
        $number = $last ? (int) Str::afterLast($last, '-') : 0;

        return $prefix.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }

    private function purchaseNota(FinancialBalance $balance): array
    {
        $ledger = TblBelibarang::with([
            'pembelianBarang.distributor',
            'jenisPembayaran',
        ])->findOrFail($balance->source_id);
        $purchase = $ledger->pembelianBarang
            ?? PembelianBarang::with('distributor')->where('kd_nota_p', $balance->source_code)->firstOrFail();
        $items = collect($purchase->items ?? [])->map(fn ($item) => [
            'name' => $item['nama_barang'] ?? '-',
            'qty' => (int) ($item['qty'] ?? 0),
            'unit' => strtoupper((string) ($item['satuan'] ?? $item['jenis'] ?? '-')),
            'price' => (int) ($item['harga_beli'] ?? 0),
            'discount' => $this->discountLabel($item, 3),
            'total' => (int) ($item['total_harga'] ?? 0),
        ])->values();

        return [
            'title' => 'Nota Barang Masuk',
            'code' => $purchase->kd_nota_p,
            'date' => $purchase->created_at,
            'party_label' => 'Distributor',
            'party_name' => $purchase->distributor?->nama_distributor ?? $ledger->nama_distributor ?? '-',
            'party_phone' => $purchase->distributor?->no_telp ?? data_get($ledger->info_distributor, 'no_telp', '-'),
            'payment_type' => $ledger->jenisPembayaran?->nama_jenis ?? $balance->payment_type ?? '-',
            'admin' => $ledger->nama_user ?? '-',
            'meta' => [],
            'items' => $items,
            'bonuses' => collect($purchase->bonus ?? $ledger->bonus ?? [])->map(fn ($item) => [
                'name' => $item['nama_barang'] ?? '-',
                'qty' => (int) ($item['qty'] ?? 0),
                'unit' => strtoupper((string) ($item['jenis'] ?? '-')),
            ])->values(),
            'subtotal' => (int) $items->sum('total'),
            'discount' => (int) ($ledger->diskon_potongan ?? 0),
            'ppn_rate' => (float) ($ledger->ppn ?? 0),
            'ppn_value' => (int) ($ledger->nilai_ppn ?? 0),
            'grand_total' => (int) ($ledger->total_bayar ?? $purchase->grand_total),
            'notes' => $ledger->keterangan,
        ];
    }

    private function officeSaleNota(FinancialBalance $balance): array
    {
        $sale = PenjualanKantor::with([
            'outlet.statusOutlet',
            'outlet.wilayah',
            'tblPenjualankantor.jenisPembayaran',
        ])->findOrFail($balance->source_id);
        $ledger = $sale->tblPenjualankantor;
        $items = collect($sale->items ?? [])->map(fn ($item) => [
            'name' => $item['nama_barang'] ?? '-',
            'qty' => (int) ($item['qty'] ?? 0),
            'unit' => strtoupper((string) ($item['jenis'] ?? '-')),
            'price' => (int) ($item['harga_jual'] ?? 0),
            'discount' => $this->discountLabel($item, 2),
            'total' => (int) ($item['total_harga'] ?? 0),
        ])->values();

        return [
            'title' => 'Nota Penjualan Kantor',
            'code' => $sale->kd_nota_beli,
            'date' => $sale->tanggal_penjualan,
            'party_label' => 'Outlet',
            'party_name' => $sale->outlet?->nama_outlet ?? '-',
            'party_phone' => $sale->outlet?->no_telp ?? '-',
            'payment_type' => $ledger?->jenisPembayaran?->nama_jenis ?? $balance->payment_type ?? '-',
            'admin' => $ledger?->nama_user ?? '-',
            'meta' => [
                ['label' => 'Wilayah', 'value' => $sale->outlet?->wilayah?->nama_wilayah ?? '-'],
                ['label' => 'Status Outlet', 'value' => $sale->outlet?->statusOutlet?->nama_status_outlet ?? '-'],
                ['label' => 'Insentif', 'value' => $sale->insentif_enabled
                    ? rtrim(rtrim(number_format((float) $sale->insentif_rate, 4, '.', ''), '0'), '.').'%' : 'Tidak'],
            ],
            'items' => $items,
            'bonuses' => collect($ledger?->bonus ?? [])->map(fn ($item) => [
                'name' => $item['nama_barang'] ?? '-',
                'qty' => (int) ($item['qty'] ?? 0),
                'unit' => strtoupper((string) ($item['jenis'] ?? '-')),
            ])->values(),
            'subtotal' => (int) $items->sum('total'),
            'discount' => (int) ($ledger?->diskon_potongan ?? 0),
            'ppn_rate' => 0,
            'ppn_value' => 0,
            'grand_total' => (int) $sale->grand_total,
            'notes' => $ledger?->keterangan,
        ];
    }

    private function routeSaleNota(FinancialBalance $balance): array
    {
        $sale = PenjualanSales::with([
            'outlet.wilayah',
            'jenisPembayaran',
            'sales',
            'items.barang',
            'returItems.barang',
            'bonuses.barang',
        ])->findOrFail($balance->source_id);
        $items = $sale->items->concat($sale->returItems)->map(function ($item) {
            $isReturnItem = (string) data_get($item->info_barang, 'source') === 'retur_barang';

            return [
                'name' => ($item->barang?->nama_barang ?? data_get($item->info_barang, 'nama_barang', '-'))
                    .($isReturnItem ? ' (RETUR)' : ''),
                'qty' => (int) $item->qty,
                'unit' => strtoupper((string) ($item->nama_satuan ?: $item->jenis)),
                'price' => (int) $item->harga_jual,
                'discount' => $this->discountLabel([
                    'disc_rp' => $item->disc_rp,
                    'disc_1' => $item->disc_1,
                    'disc_2' => $item->disc_2,
                ], 2),
                'total' => (int) $item->total_harga,
            ];
        })->values();

        return [
            'title' => 'Nota Penjualan Sales',
            'code' => $sale->kd_nota_p,
            'date' => $sale->tanggal_penjualan,
            'party_label' => 'Outlet',
            'party_name' => $sale->outlet?->nama_outlet ?? '-',
            'party_phone' => $sale->outlet?->no_telp ?? '-',
            'payment_type' => $sale->jenisPembayaran?->nama_jenis ?? $balance->payment_type ?? '-',
            'admin' => $sale->nama_user ?? '-',
            'meta' => [
                ['label' => 'Barang Keluar', 'value' => $sale->kd_nota_k ?? '-'],
                ['label' => 'Sales', 'value' => $sale->sales?->nama_karyawan ?? '-'],
                ['label' => 'Wilayah', 'value' => $sale->outlet?->wilayah?->nama_wilayah ?? '-'],
                ['label' => 'Insentif', 'value' => $sale->insentif_enabled
                    ? rtrim(rtrim(number_format((float) $sale->insentif_rate, 4, '.', ''), '0'), '.').'%'
                    : 'Tidak'],
            ],
            'items' => $items,
            'bonuses' => $sale->bonuses->map(fn ($item) => [
                'name' => $item->barang?->nama_barang ?? data_get($item->info_barang, 'nama_barang', '-'),
                'qty' => (int) $item->qty,
                'unit' => strtoupper((string) ($item->nama_satuan ?: $item->jenis)),
            ])->values(),
            'subtotal' => (int) $sale->subtotal,
            'discount' => (int) $sale->diskon_potongan,
            'ppn_rate' => (float) $sale->ppn,
            'ppn_value' => (int) $sale->nilai_ppn,
            'grand_total' => (int) $sale->total_bayar,
            'notes' => $sale->keterangan,
        ];
    }

    private function discountLabel(array $item, int $percentageCount): string
    {
        $parts = [];
        $discountPerUnit = (int) ($item['disc_rp'] ?? 0);
        if ($discountPerUnit > 0) {
            $parts[] = 'Rp '.number_format($discountPerUnit, 0, ',', '.').'/unit';
        }
        for ($index = 1; $index <= $percentageCount; $index++) {
            $discount = (float) ($item["disc_{$index}"] ?? 0);
            if ($discount > 0) {
                $parts[] = rtrim(rtrim(number_format($discount, 2, '.', ''), '0'), '.').'%';
            }
        }

        return $parts ? implode(' + ', $parts) : '-';
    }
}
