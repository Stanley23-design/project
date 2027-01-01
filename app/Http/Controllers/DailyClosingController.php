<?php

namespace App\Http\Controllers;

use App\DailyClosingCalculator;
use App\Models\DailyClosing;
use App\Services\DatabaseBackupService;
use App\Services\PaymentClosingDayLock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class DailyClosingController extends Controller
{
    private const SUMMARY_FIELDS = [
        'closing_date',
        'period_start',
        'period_end',
        'purchases_cash_transfer',
        'purchases_credit_giro',
        'sales_cash_transfer',
        'sales_credit_giro',
        'giro_receivable_cair',
        'giro_payable_cair',
        'receivable_payments',
        'payable_payments',
        'sales_expenses',
        'operational_expenses',
        'other_expenses',
        'purchase_bonus_value',
        'sales_bonus_value',
        'retur_damage_loss',
        'total_inflow',
        'total_outflow',
        'fresh_money',
        'fresh_money_bank',
        'transaction_counts',
        'calculation_details',
    ];

    public function index(Request $request, DailyClosingCalculator $calculator)
    {
        $validated = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
        ]);
        $selectedDate = $validated['date'] ?? $this->today();
        $this->ensureNotFuture($selectedDate);

        $closing = DailyClosing::query()->where('closing_date', '>=', $selectedDate)
            ->where('closing_date', '<', CarbonImmutable::parse($selectedDate)->addDay()->toDateString())->first();
        $summary = $closing
            ? $this->summaryFromClosing($closing)
            : $calculator->calculate($selectedDate);
        $grandFreshMoney = $this->grandFreshMoneyThrough($selectedDate);

        return view('daily-closing', compact(
            'selectedDate',
            'closing',
            'summary',
            'grandFreshMoney'
        ));
    }

    public function store(Request $request, DailyClosingCalculator $calculator, DatabaseBackupService $backups)
    {
        $validated = $request->validate([
            'closing_date' => 'required|date_format:Y-m-d',
        ]);
        $this->ensureNotFuture($validated['closing_date'], 'closing_date');

        $existing = DailyClosing::query()->where('closing_date', '>=', $validated['closing_date'])
            ->where('closing_date', '<', CarbonImmutable::parse($validated['closing_date'])->addDay()->toDateString())->first();
        if ($existing) {
            return redirect()->route('daily_closing.show', $existing)
                ->with('info', 'Tanggal tersebut sudah pernah di-closing. Rekap tersimpan ditampilkan kembali.');
        }

        // A waiting closing must read the payment values committed by the lock
        // holder, rather than an older REPEATABLE READ snapshot.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            && DB::transactionLevel() === 0 && Schema::hasTable('payment_closing_day_locks')) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }
        [$closing, $created] = DB::transaction(function () use ($validated, $calculator, $request) {
            if (Schema::hasTable('payment_closing_day_locks')) {
                app(PaymentClosingDayLock::class)->acquire($validated['closing_date']);
            }
            $existing = DailyClosing::query()->where('closing_date', '>=', $validated['closing_date'])
                ->where('closing_date', '<', CarbonImmutable::parse($validated['closing_date'])->addDay()->toDateString())
                ->lockForUpdate()->first();
            if ($existing) {
                return [$existing, false];
            }
            $summary = $calculator->calculate($validated['closing_date']);

            return [DailyClosing::create($summary + [
                'closed_by' => $request->user()->id,
                'closed_by_name' => $request->user()->name,
                'closed_at' => now(),
            ]), true];
        }, 3);

        if (!$created) {
            return redirect()->route('daily_closing.show', $closing)
                ->with('info', 'Tanggal tersebut sudah pernah di-closing. Rekap tersimpan ditampilkan kembali.');
        }

        return $this->backupClosing($closing, $backups, true);
    }

    public function backup(DailyClosing $dailyClosing, DatabaseBackupService $backups): \Illuminate\Http\RedirectResponse
    {
        return $this->backupClosing($dailyClosing, $backups, false);
    }

    public function show(DailyClosing $dailyClosing)
    {
        $selectedDate = $dailyClosing->closing_date->toDateString();
        $closing = $dailyClosing;
        $summary = $this->summaryFromClosing($dailyClosing);
        $grandFreshMoney = $this->grandFreshMoneyThrough($selectedDate);

        return view('daily-closing', compact(
            'selectedDate',
            'closing',
            'summary',
            'grandFreshMoney'
        ));
    }

    public function rekap(Request $request)
    {
        $validated = $request->validate([
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d|after_or_equal:from_date',
        ]);
        $fromDate = $validated['from_date']
            ?? CarbonImmutable::now(config('closing.timezone'))->startOfMonth()->toDateString();
        $toDate = $validated['to_date'] ?? $this->today();

        $query = DailyClosing::query();
        \App\Queries\ReportDateRange::apply($query, 'closing_date', $fromDate, $toDate, true);
        $summary = (clone $query)->toBase()->selectRaw('COALESCE(SUM(total_inflow), 0) AS inflow,
            COALESCE(SUM(total_outflow), 0) AS outflow, COALESCE(SUM(fresh_money), 0) AS fresh_money')->first();
        $totals = [
            'inflow' => (int) $summary->inflow,
            'outflow' => (int) $summary->outflow,
            'fresh_money' => (int) $summary->fresh_money,
        ];
        $closings = $query
            ->select(['id', 'closing_date', 'purchases_cash_transfer', 'purchases_credit_giro', 'sales_cash_transfer',
                'sales_credit_giro', 'receivable_payments', 'payable_payments', 'purchase_bonus_value', 'sales_bonus_value',
                'retur_damage_loss', 'sales_expenses', 'operational_expenses', 'other_expenses', 'fresh_money',
                'fresh_money_bank', 'closed_by_name', 'closed_at'])
            ->orderByDesc('closing_date')
            ->paginate(15)
            ->withQueryString();

        return view('daily-closing-rekap', compact(
            'closings',
            'fromDate',
            'toDate',
            'totals'
        ));
    }

    private function summaryFromClosing(DailyClosing $closing): array
    {
        return collect(self::SUMMARY_FIELDS)
            ->mapWithKeys(fn (string $field) => [$field => $closing->{$field}])
            ->all();
    }

    private function backupClosing(
        DailyClosing $closing,
        DatabaseBackupService $backups,
        bool $justClosed
    ): \Illuminate\Http\RedirectResponse {
        try {
            $backup = $backups->create(reason: 'closing', cleanupOldFiles: false);
        } catch (Throwable $exception) {
            report($exception);

            $redirect = redirect()->route('daily_closing.show', $closing);

            if ($justClosed) {
                $redirect->with('success', 'Closing harian berhasil disimpan. Nilai pada rekap tidak akan berubah.');
            }

            return $redirect->with('backup_error', 'Backup belum berhasil dibuat. Periksa folder POS_BACKUP dan konfigurasi database, lalu coba lagi.');
        }

        $message = $justClosed
            ? 'Closing harian berhasil disimpan dan backup dibuat: '.$backup['filename']
            : 'Backup berhasil dibuat: '.$backup['filename'];

        return redirect()->route('daily_closing.show', $closing)->with('success', $message);
    }

    private function grandFreshMoneyThrough(string $date): int
    {
        return (int) DailyClosing::query()
            ->where('closing_date', '<', CarbonImmutable::parse($date)->addDay()->toDateString())
            ->sum(DB::raw('COALESCE(fresh_money, 0) + COALESCE(fresh_money_bank, 0)'));
    }

    private function today(): string
    {
        return CarbonImmutable::now(config('closing.timezone', 'Asia/Makassar'))
            ->toDateString();
    }

    private function ensureNotFuture(string $date, string $field = 'date'): void
    {
        $selected = CarbonImmutable::parse($date, config('closing.timezone'))->startOfDay();
        $today = CarbonImmutable::now(config('closing.timezone'))->startOfDay();

        if ($selected->isAfter($today)) {
            throw ValidationException::withMessages([
                $field => 'Closing tidak dapat dibuat untuk tanggal yang akan datang.',
            ]);
        }
    }
}
