<?php

namespace App;

use App\Models\BiayaPengeluaran;
use App\Models\Barang;
use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\KekuranganBarangProcess;
use App\Models\KekuranganBarangResolution;
use App\Models\OperationalExpenseEntry;
use App\Models\Pelunasan;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\ReturBarangProcess;
use App\Models\ReturBarangProcessItem;
use App\Models\TblBelibarang;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class DailyClosingCalculator
{
    public function __construct(
        private readonly FinancialBalanceService $financialBalanceService
    ) {
    }

    public function calculate(string|CarbonInterface $date): array
    {
        [$closingDate, $periodStart, $periodEnd] = $this->inputPeriod($date);

        // Read the union of input-day and payment-day invoices once, then keep the two classifications separate.
        $purchaseSource = TblBelibarang::with(['jenisPembayaran', 'pembelianBarang'])
            ->where('sts_batal', false)
            ->where(function ($query) use ($periodStart, $periodEnd) {
                $query->whereBetween('created_at', [$periodStart, $periodEnd])
                    ->orWhere(fn ($paid) => $paid->whereBetween('tgl_lunas', [$periodStart, $periodEnd])->where('sts_lunas', true));
            })->get();
        $officeSource = PenjualanKantor::with(['outlet', 'tblPenjualankantor.jenisPembayaran'])
            ->whereHas('tblPenjualankantor', fn ($ledger) => $ledger->where('sts_batal', false))
            ->where(function ($query) use ($periodStart, $periodEnd) {
                $query->whereBetween('created_at', [$periodStart, $periodEnd])
                    ->orWhereHas('tblPenjualankantor', fn ($paid) => $paid->whereBetween('tgl_lunas', [$periodStart, $periodEnd])
                        ->where('sts_lunas', true)->where('sts_batal', false));
            })->get()->filter(fn (PenjualanKantor $sale) => $sale->tblPenjualankantor && !$sale->tblPenjualankantor->sts_batal);
        $routeSource = PenjualanSales::with(['outlet', 'jenisPembayaran', 'bonuses.barang', 'items.itemBonuses.barang'])
            ->where('sts_batal', false)
            ->where(function ($query) use ($periodStart, $periodEnd) {
                $query->whereBetween('created_at', [$periodStart, $periodEnd])
                    ->orWhere(fn ($paid) => $paid->whereBetween('tgl_lunas', [$periodStart, $periodEnd])->where('sts_lunas', true));
            })->get();

        $within = fn ($date) => $date !== null && CarbonImmutable::parse($date)->betweenIncluded($periodStart, $periodEnd);
        $purchaseBonusSource = $purchaseSource->filter(fn ($row) => $within($row->created_at));
        $officeSalesBonusSource = $officeSource->filter(fn ($row) => $within($row->created_at));
        $routeSalesBonusSource = $routeSource->filter(fn ($row) => $within($row->created_at));
        $cashPurchases = $purchaseSource->filter(fn ($row) => $row->sts_lunas && $within($row->tgl_lunas)
            && $this->isImmediate($row->jenisPembayaran?->nama_jenis));
        $cashOfficeSales = $officeSource->filter(fn ($row) => $row->tblPenjualankantor->sts_lunas && $within($row->tblPenjualankantor->tgl_lunas)
            && $this->isImmediate($row->tblPenjualankantor->jenisPembayaran?->nama_jenis));
        $cashRouteSales = $routeSource->filter(fn ($row) => $row->sts_lunas && $within($row->tgl_lunas)
            && $this->isImmediate($row->jenisPembayaran?->nama_jenis));

        $bankOfficeSales = $cashOfficeSales->filter(fn (PenjualanKantor $sale) => $this->isTransfer(
            $sale->tblPenjualankantor?->jenisPembayaran?->nama_jenis
        ));
        $bankRouteSales = $cashRouteSales->filter(fn (PenjualanSales $sale) => $this->isTransfer(
            $sale->jenisPembayaran?->nama_jenis
        ));

        $deferredPurchases = $purchaseBonusSource->filter(
            fn (TblBelibarang $purchase) => !$this->isImmediate(
                $purchase->jenisPembayaran?->nama_jenis
            )
        );

        $deferredOfficeSales = $officeSalesBonusSource->filter(
            fn (PenjualanKantor $sale) => !$this->isImmediate(
                $sale->tblPenjualankantor?->jenisPembayaran?->nama_jenis
            )
        );

        $deferredRouteSales = $routeSalesBonusSource->filter(
            fn (PenjualanSales $sale) => !$this->isImmediate(
                $sale->jenisPembayaran?->nama_jenis
            )
        );

        $payments = Pelunasan::with('balance')
            ->whereBetween('tanggal_pelunasan', [$periodStart, $periodEnd])
            ->where('status', Pelunasan::STATUS_POSTED)
            ->where('metode', '!=', Pelunasan::METHOD_POTONG_NOTA)
            ->get();
        $legacyPayments = $payments->filter(fn (Pelunasan $payment) => $payment->metode_pembayaran === null);
        $bankTransferPayments = $payments->filter(fn (Pelunasan $payment) =>
            strtolower(trim((string) $payment->metode_pembayaran)) === 'transfer'
        );
        $receivablePayments = $legacyPayments->where('account_type', FinancialBalance::TYPE_RECEIVABLE);
        $payablePayments = $legacyPayments->where('account_type', FinancialBalance::TYPE_PAYABLE);
        $bankTransferReceivables = $bankTransferPayments->where('account_type', FinancialBalance::TYPE_RECEIVABLE);
        $bankTransferPayables = $bankTransferPayments->where('account_type', FinancialBalance::TYPE_PAYABLE);

        $salesExpenses = KekuranganBarangProcess::with(['outlet', 'sales'])
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->where('resolution_type', KekuranganBarangResolution::TYPE_SALES_CHARGE)
            ->where('status', KekuranganBarangProcess::STATUS_ACTIVE)
            ->get();

        $giroReceivables = $this->clearedGiroBalances(
            FinancialBalance::TYPE_RECEIVABLE,
            $closingDate
        );
        $giroPayables = $this->clearedGiroBalances(
            FinancialBalance::TYPE_PAYABLE,
            $closingDate
        );
        $clearedGiroReceivables = $this->clearedGiroHolds(FinancialBalance::TYPE_RECEIVABLE, $closingDate);
        $clearedGiroPayables = $this->clearedGiroHolds(FinancialBalance::TYPE_PAYABLE, $closingDate);

        $operationalExpenses = OperationalExpenseEntry::with('barangKeluar')
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->get();

        $otherExpenses = BiayaPengeluaran::query()
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->get();

        $damagedReturnItems = ReturBarangProcessItem::with([
            'barang.satuan',
            'stock.returItem.barang.satuan',
            'process.returBarang',
        ])
            ->whereHas('process', function ($query) use ($periodStart, $periodEnd) {
                $query->where('process_type', ReturBarangProcess::TYPE_DAMAGED)
                    ->where('status', ReturBarangProcess::STATUS_ACTIVE)
                    ->whereBetween('tanggal_proses', [$periodStart, $periodEnd]);
            })
            ->get();

        $purchaseCashAmount = $this->sum($cashPurchases, 'total_bayar');
        $purchaseDeferredAmount = $this->sum($deferredPurchases, 'total_bayar');
        $officeCashAmount = $this->sum($cashOfficeSales, 'grand_total');
        $officeDeferredAmount = $this->sum($deferredOfficeSales, 'grand_total');
        $routeCashAmount = $this->sum($cashRouteSales, 'total_bayar');
        $routeDeferredAmount = $this->sum($deferredRouteSales, 'total_bayar');
        $receivableAmount = $this->sum($receivablePayments, 'total_bayar');
        $payableAmount = $this->sum($payablePayments, 'total_bayar');
        $salesExpenseAmount = $this->sum($salesExpenses, 'total_amount');
        $operationalAmount = $this->sum($operationalExpenses, 'amount_delta');
        $otherExpenseAmount = $this->sum($otherExpenses, 'TOTAL_BAYAR');
        $returDamageLossAmount = (int) $damagedReturnItems->sum(
            fn (ReturBarangProcessItem $item) => $this->returDamageLossValue($item)
        );
        $purchaseBonusAmount = (int) $purchaseBonusSource->sum(
            fn (TblBelibarang $purchase) => $this->bonusValueWithItems(
                $purchase->bonus ?? [],
                $purchase->pembelianBarang?->items ?? []
            )
        );
        $officeSalesBonusAmount = (int) $officeSalesBonusSource->sum(
            fn (PenjualanKantor $sale) => $this->bonusValueWithItems(
                $sale->tblPenjualankantor?->bonus ?? [],
                $sale->items ?? []
            )
        );
        $routeSalesBonusAmount = (int) $routeSalesBonusSource->sum(
            fn (PenjualanSales $sale) => $this->routeBonusValue($sale)
        );

        $giroReceivableCairAmount = $this->sum($giroReceivables, 'remaining_amount');
        $giroPayableCairAmount = $this->sum($giroPayables, 'remaining_amount');
        $bankSalesAmount = $this->sum($bankOfficeSales, 'grand_total')
            + $this->sum($bankRouteSales, 'total_bayar');
        $bankSettlementTransferAmount = $this->sum($bankTransferReceivables, 'total_bayar')
            - $this->sum($bankTransferPayables, 'total_bayar');
        $bankClearedGiroAmount = $this->sum($clearedGiroReceivables, 'amount')
            - $this->sum($clearedGiroPayables, 'amount');
        $bankFreshMoney = $bankSalesAmount + $bankSettlementTransferAmount + $bankClearedGiroAmount;

        $salesCashAmount = $officeCashAmount + $routeCashAmount;
        $freshMoneySalesAmount = $salesCashAmount - $bankSalesAmount;
        $salesDeferredAmount = $officeDeferredAmount + $routeDeferredAmount;
        $salesBonusAmount = $officeSalesBonusAmount + $routeSalesBonusAmount;
        $totalInflow = $freshMoneySalesAmount
            + $receivableAmount
            + $giroReceivableCairAmount
            + $salesExpenseAmount;
        $totalOutflow = $purchaseCashAmount
            + $payableAmount
            + $giroPayableCairAmount
            + $operationalAmount
            + $otherExpenseAmount;

        return [
            'closing_date' => $closingDate,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'purchases_cash_transfer' => $purchaseCashAmount,
            'purchases_credit_giro' => $purchaseDeferredAmount,
            'sales_cash_transfer' => $salesCashAmount,
            'sales_credit_giro' => $salesDeferredAmount,
            'giro_receivable_cair' => $giroReceivableCairAmount,
            'giro_payable_cair' => $giroPayableCairAmount,
            'receivable_payments' => $receivableAmount,
            'payable_payments' => $payableAmount,
            'sales_expenses' => $salesExpenseAmount,
            'operational_expenses' => $operationalAmount,
            'other_expenses' => $otherExpenseAmount,
            'purchase_bonus_value' => $purchaseBonusAmount,
            'sales_bonus_value' => $salesBonusAmount,
            'retur_damage_loss' => $returDamageLossAmount,
            'total_inflow' => $totalInflow,
            'total_outflow' => $totalOutflow,
            'fresh_money' => $totalInflow - $totalOutflow,
            'fresh_money_bank' => $bankFreshMoney,
            'transaction_counts' => [
                'purchases_cash_transfer' => $cashPurchases->count(),
                'purchases_credit_giro' => $deferredPurchases->count(),
                'office_sales_cash_transfer' => $cashOfficeSales->count(),
                'office_sales_credit_giro' => $deferredOfficeSales->count(),
                'route_sales_cash_transfer' => $cashRouteSales->count(),
                'bank_sales_transfer' => $bankOfficeSales->count() + $bankRouteSales->count(),
                'route_sales_credit_giro' => $deferredRouteSales->count(),
                'giro_receivable_cair' => $giroReceivables->count(),
                'giro_payable_cair' => $giroPayables->count(),
                'bank_transfer_settlements' => $bankTransferPayments->count(),
                'bank_giro_cair' => $clearedGiroReceivables->count() + $clearedGiroPayables->count(),
                'receivable_payments' => $receivablePayments->count(),
                'payable_payments' => $payablePayments->count(),
                'sales_expenses' => $salesExpenses->count(),
                'operational_expenses' => $operationalExpenses->count(),
                'other_expenses' => $otherExpenses->count(),
                'retur_damage_items' => $damagedReturnItems->count(),
                'retur_damage_qty' => (int) $damagedReturnItems->sum('qty'),
                'purchase_bonus_items' => $purchaseBonusSource->sum(
                    fn (TblBelibarang $purchase) => $this->bonusCountWithItems(
                        $purchase->bonus ?? [],
                        $purchase->pembelianBarang?->items ?? []
                    )
                ),
                'office_sales_bonus_items' => $officeSalesBonusSource->sum(
                    fn (PenjualanKantor $sale) => $this->bonusCountWithItems(
                        $sale->tblPenjualankantor?->bonus ?? [],
                        $sale->items ?? []
                    )
                ),
                'route_sales_bonus_items' => $routeSalesBonusSource->sum(
                    fn (PenjualanSales $sale) => $this->routeBonusCount($sale)
                ),
            ],
            'calculation_details' => [
                'timezone' => config('closing.timezone', 'Asia/Makassar'),
                'date_basis' => 'payment_date',
                'sales' => [
                    'office_cash_transfer' => $officeCashAmount,
                    'route_cash_transfer' => $routeCashAmount,
                    'cash_for_fresh_money' => $freshMoneySalesAmount,
                    'office_credit_giro' => $officeDeferredAmount,
                    'route_credit_giro' => $routeDeferredAmount,
                ],
                'bank' => [
                    'office_sales_transfer' => $this->sum($bankOfficeSales, 'grand_total'),
                    'route_sales_transfer' => $this->sum($bankRouteSales, 'total_bayar'),
                    'pelunasan_transfer_piutang' => $this->sum($bankTransferReceivables, 'total_bayar'),
                    'pelunasan_transfer_utang' => $this->sum($bankTransferPayables, 'total_bayar'),
                    'giro_piutang_cair' => $this->sum($clearedGiroReceivables, 'amount'),
                    'giro_utang_cair' => $this->sum($clearedGiroPayables, 'amount'),
                    'total' => $bankFreshMoney,
                ],
                'giro' => [
                    'receivable_cair' => $giroReceivableCairAmount,
                    'payable_cair' => $giroPayableCairAmount,
                    'new_receivable_cair_bank' => $this->sum($clearedGiroReceivables, 'amount'),
                    'new_payable_cair_bank' => $this->sum($clearedGiroPayables, 'amount'),
                    'date_basis' => 'clearing_date',
                    'as_of_date' => $closingDate,
                ],
                'bonus' => [
                    'purchase' => $purchaseBonusAmount,
                    'office_sales' => $officeSalesBonusAmount,
                    'route_sales' => $routeSalesBonusAmount,
                    'date_basis' => 'created_at',
                ],
                'retur_damage' => [
                    'loss' => $returDamageLossAmount,
                    'item_count' => $damagedReturnItems->count(),
                    'qty' => (int) $damagedReturnItems->sum('qty'),
                    'affects_fresh_money' => false,
                    'date_basis' => 'tanggal_proses',
                    'process_type' => ReturBarangProcess::TYPE_DAMAGED,
                ],
                'detail_rows' => [
                    'purchases_cash_transfer' => $this->purchaseRows($cashPurchases, 'total_bayar', 'tgl_lunas'),
                    'purchases_credit_giro' => $this->purchaseRows($deferredPurchases, 'total_bayar', 'created_at'),
                    'payable_payments' => $this->paymentRows($payablePayments),
                    'purchase_bonus_value' => $this->purchaseBonusRows($purchaseBonusSource),
                    'sales_cash_transfer' => $this->salesRows($cashOfficeSales, $cashRouteSales, false),
                    'sales_credit_giro' => $this->salesRows($deferredOfficeSales, $deferredRouteSales, false),
                    'giro_receivable_cair' => $this->giroRows($giroReceivables, 'Giro Piutang Cair'),
                    'giro_payable_cair' => $this->giroRows($giroPayables, 'Giro Utang Cair'),
                    'bank_settlements' => array_merge(
                        $this->paymentRows($bankTransferReceivables),
                        $this->paymentRows($bankTransferPayables)
                    ),
                    'bank_giro_cair' => array_merge(
                        $this->giroHoldRows($clearedGiroReceivables, 'Giro Piutang Cair'),
                        $this->giroHoldRows($clearedGiroPayables, 'Giro Utang Cair')
                    ),
                    'sales_expenses' => $this->salesExpenseRows($salesExpenses),
                    'retur_damage_loss' => $this->returDamageRows($damagedReturnItems),
                    'sales_bonus_value' => $this->salesRows($officeSalesBonusSource, $routeSalesBonusSource, true),
                    'receivable_payments' => $this->paymentRows($receivablePayments),
                    'operational_expenses' => $this->operationalExpenseRows($operationalExpenses),
                    'other_expenses' => $this->otherExpenseRows($otherExpenses),
                ],
                'purchase_payment_methods' => $this->groupByPaymentType(
                    $cashPurchases,
                    fn (TblBelibarang $purchase) => $purchase->jenisPembayaran?->nama_jenis,
                    'total_bayar'
                ),
                'sales_payment_methods' => $this->salesPaymentMethods(
                    $cashOfficeSales,
                    $cashRouteSales
                ),
                'settlement_methods' => $payments
                    ->groupBy(fn (Pelunasan $payment) => strtolower((string) ($payment->metode_pembayaran ?: $payment->metode)))
                    ->map(fn (Collection $group) => [
                        'count' => $group->count(),
                        'amount' => $this->sum($group, 'total_bayar'),
                    ])
                    ->all(),
                'fresh_money_formula' => [
                    'income' => [
                        'sales_cash_excluding_transfer',
                        'receivable_payments',
                        'giro_receivable_cair',
                        'sales_expenses',
                    ],
                    'expense' => [
                        'purchases_cash_transfer',
                        'payable_payments',
                        'giro_payable_cair',
                        'operational_expenses',
                        'other_expenses',
                    ],
                    'excluded_non_cash' => [
                        'purchases_credit_giro',
                        'sales_credit_giro',
                        'sales_transfer_bank',
                        'retur_damage_loss',
                        'purchase_bonus_value',
                        'sales_bonus_value',
                        'potong_nota',
                        'nota_created_without_cash_payment',
                    ],
                    'bank_only' => [
                        'pelunasan_transfer',
                        'pelunasan_giro_on_clearing_date',
                        'original_giro_on_clearing_date',
                    ],
                    'information_only' => [
                        'purchases_credit_giro',
                        'sales_credit_giro',
                        'retur_damage_loss',
                        'purchase_bonus_value',
                        'sales_bonus_value',
                    ],
                ],
            ],
        ];
    }

    private function inputPeriod(string|CarbonInterface $date): array
    {
        $timezone = config('closing.timezone', 'Asia/Makassar');
        $storageTimezone = config('app.timezone', 'UTC');
        $localDate = $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)->setTimezone($timezone)->startOfDay()
            : CarbonImmutable::parse($date, $timezone)->startOfDay();

        return [
            $localDate->toDateString(),
            $localDate->setTimezone($storageTimezone),
            $localDate->endOfDay()->setTimezone($storageTimezone),
        ];
    }

    private function isImmediate(?string $paymentName): bool
    {
        return $this->financialBalanceService->isImmediatePaymentName($paymentName);
    }

    private function isTransfer(?string $paymentName): bool
    {
        return str_contains(strtolower(trim((string) $paymentName)), 'transfer');
    }

    private function sum(Collection $records, string $field): int
    {
        return (int) $records->sum(fn ($record) => (int) $record->{$field});
    }

    private function bonusValue(array $bonuses): int
    {
        return (int) collect($bonuses)->sum(function ($bonus) {
            $total = (int) ($bonus['total_nilai'] ?? 0);

            return $total ?: (int) ($bonus['harga_modal_snapshot'] ?? 0)
                * (int) ($bonus['qty'] ?? 0);
        });
    }

    private function bonusValueWithItems(array $bonuses, array $items): int
    {
        return $this->bonusValue($bonuses) + collect($items)->sum(
            fn ($item) => $this->bonusValue($item['bonus'] ?? [])
        );
    }

    private function bonusCount(array $bonuses): int
    {
        return collect($bonuses)
            ->filter(fn ($bonus) => (int) ($bonus['qty'] ?? 0) > 0)
            ->count();
    }

    private function bonusCountWithItems(array $bonuses, array $items): int
    {
        return $this->bonusCount($bonuses) + collect($items)->sum(
            fn ($item) => $this->bonusCount($item['bonus'] ?? [])
        );
    }

    private function routeBonusValue(PenjualanSales $sale): int
    {
        return (int) $sale->bonuses->sum(
            fn ($bonus) => (int) $bonus->total_nilai
                ?: (int) $bonus->harga_snapshot * (int) $bonus->qty
        ) + (int) $sale->items->flatMap(fn ($item) => $item->itemBonuses)
            ->sum(fn ($bonus) => (int) $bonus->total_nilai
                ?: (int) $bonus->harga_snapshot * (int) $bonus->qty);
    }

    private function routeBonusCount(PenjualanSales $sale): int
    {
        return $sale->bonuses->filter(fn ($bonus) => (int) $bonus->qty > 0)->count()
            + $sale->items->flatMap(fn ($item) => $item->itemBonuses)
                ->filter(fn ($bonus) => (int) $bonus->qty > 0)->count();
    }

    private function itemBonusArrays(array $items): array
    {
        return collect($items)
            ->flatMap(fn ($item) => $item['bonus'] ?? [])
            ->filter(fn ($bonus) => is_array($bonus))
            ->values()
            ->all();
    }

    private function routeBonusSummary(PenjualanSales $sale): ?string
    {
        $rows = $sale->bonuses
            ->map(fn ($bonus) => [
                'nama_barang' => $bonus->nama_barang ?? $bonus->info_barang['nama_barang'] ?? 'Bonus',
                'qty' => $bonus->qty,
                'jenis' => $bonus->nama_satuan,
            ])
            ->values()
            ->all();
        $rows = array_merge($rows, $sale->items->flatMap(fn ($item) => $item->itemBonuses->map(fn ($bonus) => [
            'nama_barang' => $bonus->barang?->nama_barang ?? $bonus->info_barang['nama_barang'] ?? 'Bonus',
            'qty' => $bonus->qty,
            'jenis' => $bonus->nama_satuan,
        ]))->values()->all());

        return $this->bonusSummary($rows);
    }

    private function returDamageLossValue(ReturBarangProcessItem $item): int
    {
        $barang = $item->barang ?: $item->stock?->returItem?->barang;

        if ($barang) {
            return (int) $item->qty * $this->modalPriceForUnit($barang, $item->jenis);
        }

        if ((int) $item->total_nilai > 0) {
            return (int) $item->total_nilai;
        }

        $unitPrice = (int) ($item->harga_satuan ?: ($item->stock?->returItem?->harga_satuan ?? 0));

        return (int) $item->qty * $unitPrice;
    }

    private function modalPriceForUnit(Barang $barang, ?string $unit): int
    {
        $modal = (int) ($barang->harga_modal ?? 0);

        return match (strtolower((string) $unit)) {
            'pack' => $this->divideModalByRatio($modal, (int) ($barang->satuan?->pack ?? 0)),
            'pcs' => $this->divideModalByRatio($modal, (int) ($barang->satuan?->pcs ?? 0)),
            default => $modal,
        };
    }

    private function divideModalByRatio(int $modal, int $ratio): int
    {
        if ($ratio <= 0) {
            return $modal;
        }

        return (int) round($modal / $ratio);
    }

    private function purchaseRows(Collection $purchases, string $amountField, string $dateField): array
    {
        return $purchases
            ->map(fn (TblBelibarang $purchase) => $this->detailRow(
                $purchase->kd_nota_p,
                $purchase->{$dateField} ?? $purchase->created_at,
                $purchase->nama_distributor ?: ($purchase->info_distributor['nama_distributor'] ?? '-'),
                $purchase->jenisPembayaran?->nama_jenis ?: 'Tidak diketahui',
                (int) $purchase->{$amountField},
                $purchase->keterangan
            ))
            ->values()
            ->all();
    }

    private function purchaseBonusRows(Collection $purchases): array
    {
        return $purchases
            ->map(function (TblBelibarang $purchase) {
                $items = $purchase->pembelianBarang?->items ?? [];
                $bonuses = array_merge($purchase->bonus ?? [], $this->itemBonusArrays($items));
                $amount = $this->bonusValue($bonuses);

                return $amount > 0
                    ? $this->detailRow(
                        $purchase->kd_nota_p,
                        $purchase->created_at,
                        $purchase->nama_distributor ?: ($purchase->info_distributor['nama_distributor'] ?? '-'),
                        'Bonus Barang Masuk',
                        $amount,
                        $this->bonusSummary($bonuses)
                    )
                    : null;
            })
            ->filter()
            ->values()
            ->all();
    }

    private function salesRows(Collection $officeSales, Collection $routeSales, bool $bonusOnly): array
    {
        $officeRows = $officeSales->map(function (PenjualanKantor $sale) use ($bonusOnly) {
            $bonuses = array_merge(
                $sale->tblPenjualankantor?->bonus ?? [],
                $this->itemBonusArrays($sale->items ?? [])
            );
            $amount = $bonusOnly
                ? $this->bonusValue($bonuses)
                : (int) $sale->grand_total;

            if ($bonusOnly && $amount <= 0) {
                return null;
            }

            return $this->detailRow(
                $sale->kd_nota_beli,
                $bonusOnly
                    ? $sale->created_at
                    : ($sale->tblPenjualankantor?->tgl_lunas ?? $sale->tanggal_penjualan ?? $sale->created_at),
                $sale->outlet?->nama_outlet ?: '-',
                'Kantor - '.($bonusOnly
                    ? 'Bonus'
                    : ($sale->tblPenjualankantor?->jenisPembayaran?->nama_jenis ?: 'Tidak diketahui')),
                $amount,
                $bonusOnly ? $this->bonusSummary($bonuses) : null
            );
        });

        $routeRows = $routeSales->map(function (PenjualanSales $sale) use ($bonusOnly) {
            $amount = $bonusOnly
                ? $this->routeBonusValue($sale)
                : (int) $sale->total_bayar;

            if ($bonusOnly && $amount <= 0) {
                return null;
            }

            return $this->detailRow(
                $sale->kd_nota_p,
                $bonusOnly
                    ? $sale->created_at
                    : ($sale->tgl_lunas ?? $sale->tanggal_penjualan ?? $sale->created_at),
                $sale->outlet?->nama_outlet ?: '-',
                'Sales - '.($bonusOnly
                    ? 'Bonus'
                    : ($sale->jenisPembayaran?->nama_jenis ?: 'Tidak diketahui')),
                $amount,
                $bonusOnly ? $this->routeBonusSummary($sale) : null
            );
        });

        return $officeRows
            ->concat($routeRows)
            ->filter()
            ->values()
            ->all();
    }

    private function clearedGiroBalances(string $accountType, string $closingDate): Collection
    {
        return FinancialBalance::query()
            ->where('account_type', $accountType)
            ->whereRaw('LOWER(TRIM(payment_type)) = ?', ['giro'])
            ->whereDoesntHave('giroHolds')
            ->whereNotNull('due_date')
            ->where('due_date', '>=', $closingDate)
            ->where('due_date', '<', CarbonImmutable::parse($closingDate)->addDay()->toDateString())
            ->where('remaining_amount', '>', 0)
            ->orderBy('due_date')
            ->orderBy('source_code')
            ->get();
    }

    private function clearedGiroHolds(string $accountType, string $closingDate): Collection
    {
        return GiroHold::with('financialBalance')
            ->where('account_type', $accountType)
            ->where('clearing_date', '>=', $closingDate)
            ->where('clearing_date', '<', CarbonImmutable::parse($closingDate)->addDay()->toDateString())
            ->orderBy('clearing_date')
            ->orderBy('id')
            ->get();
    }

    private function giroRows(Collection $balances, string $type): array
    {
        return $balances
            ->map(fn (FinancialBalance $balance) => $this->detailRow(
                $balance->source_code,
                $balance->due_date,
                $balance->party_name ?: '-',
                $type,
                (int) $balance->remaining_amount,
                'Status Giro: Cair'
            ))
            ->values()
            ->all();
    }

    private function giroHoldRows(Collection $holds, string $type): array
    {
        return $holds
            ->map(fn (GiroHold $hold) => $this->detailRow(
                $hold->financialBalance?->source_code ?: $hold->no_giro,
                $hold->clearing_date,
                $hold->financialBalance?->party_name ?: '-',
                $type,
                (int) $hold->amount,
                trim('No Giro: '.($hold->no_giro ?: '-').' · '.($hold->origin_type === 'pelunasan' ? 'Pelunasan Kredit' : 'Giro transaksi'))
            ))
            ->values()
            ->all();
    }

    private function paymentRows(Collection $payments): array
    {
        return $payments
            ->map(fn (Pelunasan $payment) => $this->detailRow(
                $payment->balance?->source_code ?: $payment->kode_pelunasan,
                $payment->tanggal_pelunasan,
                $payment->balance?->party_name ?: '-',
                ucfirst((string) $payment->account_type).' - '.($payment->metode_pembayaran
                    ? 'Pelunasan '.ucfirst((string) $payment->metode_pembayaran)
                    : ucfirst((string) $payment->metode)),
                (int) $payment->total_bayar,
                'Kode pelunasan: '.$payment->kode_pelunasan
            ))
            ->values()
            ->all();
    }

    private function salesExpenseRows(Collection $processes): array
    {
        return $processes
            ->map(fn (KekuranganBarangProcess $process) => $this->detailRow(
                $process->reference_code ?: 'KB-'.$process->id,
                $process->transaction_at ?? $process->created_at,
                trim(($process->sales?->nama_karyawan ?? '').' / '.($process->outlet?->nama_outlet ?? ''), ' /') ?: '-',
                'Beban Sales',
                (int) $process->total_amount,
                $process->catatan
            ))
            ->values()
            ->all();
    }

    private function operationalExpenseRows(Collection $expenses): array
    {
        return $expenses
            ->map(fn (OperationalExpenseEntry $expense) => $this->detailRow(
                $expense->barangKeluar?->KD_NOTA_K ?: 'BO-'.$expense->id,
                $expense->created_at,
                $expense->nama_user ?: '-',
                'Biaya Operasional',
                (int) $expense->amount_delta,
                $this->operationalExpenseSummary($expense->details ?? [])
            ))
            ->values()
            ->all();
    }

    private function otherExpenseRows(Collection $expenses): array
    {
        return $expenses
            ->map(fn (BiayaPengeluaran $expense) => $this->detailRow(
                $expense->KD_NOTA_BK ?: 'BK-'.$expense->id,
                $expense->TGL_TRANSAKSI ?? $expense->created_at,
                $expense->NAMA_ADMIN ?: '-',
                $expense->status_label,
                (int) $expense->TOTAL_BAYAR,
                $expense->CATATAN
            ))
            ->values()
            ->all();
    }

    private function returDamageRows(Collection $items): array
    {
        return $items
            ->map(fn (ReturBarangProcessItem $item) => $this->detailRow(
                $item->process?->kode_proses ?: 'PM-'.$item->id,
                $item->process?->tanggal_proses ?? $item->created_at,
                $item->process?->returBarang?->kode_retur ?: '-',
                'Rusak / Musnahkan',
                $this->returDamageLossValue($item),
                $item->nama_barang.' x '.(int) $item->qty.' '.strtoupper((string) $item->jenis)
            ))
            ->values()
            ->all();
    }

    private function detailRow(
        ?string $code,
        mixed $date,
        ?string $party,
        ?string $type,
        int $amount,
        ?string $note = null
    ): array {
        return [
            'code' => $code ?: '-',
            'date' => $this->formatDetailDate($date),
            'party' => $party ?: '-',
            'type' => $type ?: '-',
            'amount' => $amount,
            'note' => $note ?: null,
        ];
    }

    private function formatDetailDate(mixed $date): string
    {
        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date)
                ->timezone(config('closing.timezone', 'Asia/Makassar'))
                ->format('d/m/Y H:i');
        }

        if ($date) {
            return CarbonImmutable::parse($date)
                ->timezone(config('closing.timezone', 'Asia/Makassar'))
                ->format('d/m/Y H:i');
        }

        return '-';
    }

    private function bonusSummary(array $bonuses): ?string
    {
        $summary = collect($bonuses)
            ->filter(fn ($bonus) => (int) ($bonus['qty'] ?? 0) > 0)
            ->map(fn ($bonus) => ($bonus['nama_barang'] ?? $bonus['nama'] ?? 'Bonus').' x '.(int) ($bonus['qty'] ?? 0).' '.strtoupper((string) ($bonus['jenis'] ?? $bonus['satuan'] ?? '')))
            ->implode(', ');

        return $summary ?: null;
    }

    private function operationalExpenseSummary(array $details): ?string
    {
        $summary = collect($details)
            ->filter(fn ($detail) => is_array($detail))
            ->map(fn ($detail) => ($detail['label'] ?? $detail['nama'] ?? $detail['keterangan'] ?? 'Biaya').': Rp '.number_format((int) ($detail['amount'] ?? $detail['nilai'] ?? 0), 0, ',', '.').',-')
            ->implode(', ');

        return $summary ?: null;
    }

    private function groupByPaymentType(
        Collection $records,
        callable $paymentName,
        string $amountField
    ): array {
        return $records
            ->groupBy(fn ($record) => $paymentName($record) ?: 'Tidak diketahui')
            ->map(fn (Collection $group) => [
                'count' => $group->count(),
                'amount' => $this->sum($group, $amountField),
            ])
            ->all();
    }

    private function salesPaymentMethods(Collection $officeSales, Collection $routeSales): array
    {
        $rows = $officeSales
            ->map(fn (PenjualanKantor $sale) => [
                'payment' => $sale->tblPenjualankantor?->jenisPembayaran?->nama_jenis ?: 'Tidak diketahui',
                'amount' => (int) $sale->grand_total,
            ])
            ->concat($routeSales->map(fn (PenjualanSales $sale) => [
                'payment' => $sale->jenisPembayaran?->nama_jenis ?: 'Tidak diketahui',
                'amount' => (int) $sale->total_bayar,
            ]));

        return $rows
            ->groupBy('payment')
            ->map(fn (Collection $group) => [
                'count' => $group->count(),
                'amount' => (int) $group->sum('amount'),
            ])
            ->all();
    }
}
