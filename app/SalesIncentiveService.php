<?php

namespace App;

use App\Models\FinancialBalance;
use App\Models\Pelunasan;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\SalesIncentiveEarning;
use Illuminate\Support\Str;

class SalesIncentiveService
{
    public function syncSale(PenjualanSales $sale): ?SalesIncentiveEarning
    {
        $sale->loadMissing(['sales', 'jenisPembayaran']);
        $sourceKey = 'sale:'.$sale->id;
        $paymentName = $sale->jenisPembayaran?->nama_jenis;

        if ($sale->sts_batal
            || !$sale->insentif_enabled
            || !app(FinancialBalanceService::class)->isImmediatePaymentName($paymentName)
            || (float) $sale->insentif_rate <= 0) {
            SalesIncentiveEarning::where('source_key', $sourceKey)->delete();

            return null;
        }

        return SalesIncentiveEarning::updateOrCreate(
            ['source_key' => $sourceKey],
            $this->routeAttributes(
                $sale,
                null,
                SalesIncentiveEarning::TYPE_IMMEDIATE,
                $paymentName,
                $sale->tanggal_penjualan,
                (int) $sale->total_bayar
            )
        );
    }

    public function syncOfficeSale(PenjualanKantor $sale): ?SalesIncentiveEarning
    {
        $sale->loadMissing('tblPenjualankantor.jenisPembayaran');
        $sourceKey = 'office:'.$sale->id;
        $ledger = $sale->tblPenjualankantor;
        $paymentName = $ledger?->jenisPembayaran?->nama_jenis;

        if (!$ledger
            || $ledger->sts_batal
            || !$sale->insentif_enabled
            || !app(FinancialBalanceService::class)->isImmediatePaymentName($paymentName)
            || (float) $sale->insentif_rate <= 0) {
            SalesIncentiveEarning::where('source_key', $sourceKey)->delete();

            return null;
        }

        return SalesIncentiveEarning::updateOrCreate(
            ['source_key' => $sourceKey],
            $this->officeAttributes(
                $sale,
                null,
                SalesIncentiveEarning::TYPE_IMMEDIATE,
                $paymentName,
                $sale->tanggal_penjualan,
                (int) $sale->grand_total
            )
        );
    }

    public function recordPelunasan(Pelunasan $pelunasan): ?SalesIncentiveEarning
    {
        $pelunasan->loadMissing('balance');
        $sourceKey = 'pelunasan:'.$pelunasan->id;
        $balance = $pelunasan->balance;

        if (!$balance
            || $pelunasan->status !== Pelunasan::STATUS_POSTED
            || $pelunasan->metode === Pelunasan::METHOD_POTONG_NOTA
            || $balance->account_type !== FinancialBalance::TYPE_RECEIVABLE) {
            SalesIncentiveEarning::where('source_key', $sourceKey)->delete();

            return null;
        }

        return match ($balance->source_type) {
            FinancialBalance::SOURCE_ROUTE_SALE => $this->recordRoutePelunasan(
                $pelunasan,
                $sourceKey
            ),
            FinancialBalance::SOURCE_OFFICE_SALE => $this->recordOfficePelunasan(
                $pelunasan,
                $sourceKey
            ),
            default => $this->removeSource($sourceKey),
        };
    }

    public function removeForSale(PenjualanSales $sale): void
    {
        SalesIncentiveEarning::where('penjualan_sales_id', $sale->id)->delete();
    }

    public function removeForOfficeSale(PenjualanKantor $sale): void
    {
        SalesIncentiveEarning::where('penjualan_kantor_id', $sale->id)->delete();
    }

    private function recordRoutePelunasan(
        Pelunasan $pelunasan,
        string $sourceKey
    ): ?SalesIncentiveEarning {
        $balance = $pelunasan->balance;
        $sale = PenjualanSales::with(['sales', 'jenisPembayaran'])
            ->find($balance->source_id);
        $paymentName = $sale?->jenisPembayaran?->nama_jenis ?? $balance->payment_type;

        if (!$sale
            || $sale->sts_batal
            || !$sale->insentif_enabled
            || !$this->isCreditOrGiro($paymentName)
            || (float) $sale->insentif_rate <= 0) {
            return $this->removeSource($sourceKey);
        }

        $attributes = $this->routeAttributes(
            $sale,
            $pelunasan,
            SalesIncentiveEarning::TYPE_INSTALLMENT,
            $paymentName,
            $pelunasan->tanggal_pelunasan,
            (int) $pelunasan->total_bayar
        );
        $attributes['incentive_amount'] = $this->installmentAmount(
            $pelunasan,
            SalesIncentiveEarning::CHANNEL_SALES,
            'penjualan_sales_id',
            $sale->id,
            (float) $sale->insentif_rate,
            $sourceKey
        );

        return SalesIncentiveEarning::updateOrCreate(
            ['source_key' => $sourceKey],
            $attributes
        );
    }

    private function recordOfficePelunasan(
        Pelunasan $pelunasan,
        string $sourceKey
    ): ?SalesIncentiveEarning {
        $balance = $pelunasan->balance;
        $sale = PenjualanKantor::with('tblPenjualankantor.jenisPembayaran')
            ->find($balance->source_id);
        $ledger = $sale?->tblPenjualankantor;
        $paymentName = $ledger?->jenisPembayaran?->nama_jenis ?? $balance->payment_type;

        if (!$sale
            || !$ledger
            || $ledger->sts_batal
            || !$sale->insentif_enabled
            || !$this->isCreditOrGiro($paymentName)
            || (float) $sale->insentif_rate <= 0) {
            return $this->removeSource($sourceKey);
        }

        $attributes = $this->officeAttributes(
            $sale,
            $pelunasan,
            SalesIncentiveEarning::TYPE_INSTALLMENT,
            $paymentName,
            $pelunasan->tanggal_pelunasan,
            (int) $pelunasan->total_bayar
        );
        $attributes['incentive_amount'] = $this->installmentAmount(
            $pelunasan,
            SalesIncentiveEarning::CHANNEL_OFFICE,
            'penjualan_kantor_id',
            $sale->id,
            (float) $sale->insentif_rate,
            $sourceKey
        );

        return SalesIncentiveEarning::updateOrCreate(
            ['source_key' => $sourceKey],
            $attributes
        );
    }

    private function installmentAmount(
        Pelunasan $pelunasan,
        string $channel,
        string $saleColumn,
        int $saleId,
        float $rate,
        string $sourceKey
    ): int {
        $priorPaymentBase = (int) Pelunasan::query()
            ->where('financial_balance_id', $pelunasan->financial_balance_id)
            ->where('status', Pelunasan::STATUS_POSTED)
            ->where('metode', '!=', Pelunasan::METHOD_POTONG_NOTA)
            ->where('id', '!=', $pelunasan->id)
            ->sum('total_bayar');
        $priorIncentive = (int) SalesIncentiveEarning::query()
            ->where('sale_channel', $channel)
            ->where($saleColumn, $saleId)
            ->where('earning_type', SalesIncentiveEarning::TYPE_INSTALLMENT)
            ->where('source_key', '!=', $sourceKey)
            ->sum('incentive_amount');
        $cumulativeTarget = (int) round(
            ($priorPaymentBase + (int) $pelunasan->total_bayar) * $rate / 100
        );

        return max(0, $cumulativeTarget - $priorIncentive);
    }

    private function routeAttributes(
        PenjualanSales $sale,
        ?Pelunasan $pelunasan,
        string $type,
        ?string $paymentName,
        $earnedAt,
        int $baseAmount
    ): array {
        return $this->commonAttributes(
            $pelunasan,
            $type,
            $paymentName,
            $earnedAt,
            $baseAmount,
            (float) $sale->insentif_rate
        ) + [
            'penjualan_sales_id' => $sale->id,
            'penjualan_kantor_id' => null,
            'sale_channel' => SalesIncentiveEarning::CHANNEL_SALES,
            'sales_id' => $sale->sales_id,
            'sales_name' => $sale->sales?->nama_karyawan
                ?? data_get($sale->info_penjualan, 'barang_keluar.sales', '-'),
            'nota_code' => $sale->kd_nota_p,
        ];
    }

    private function officeAttributes(
        PenjualanKantor $sale,
        ?Pelunasan $pelunasan,
        string $type,
        ?string $paymentName,
        $earnedAt,
        int $baseAmount
    ): array {
        return $this->commonAttributes(
            $pelunasan,
            $type,
            $paymentName,
            $earnedAt,
            $baseAmount,
            (float) $sale->insentif_rate
        ) + [
            'penjualan_sales_id' => null,
            'penjualan_kantor_id' => $sale->id,
            'sale_channel' => SalesIncentiveEarning::CHANNEL_OFFICE,
            'sales_id' => null,
            'sales_name' => $sale->tblPenjualankantor?->nama_user ?? 'Kantor',
            'nota_code' => $sale->kd_nota_beli,
        ];
    }

    private function commonAttributes(
        ?Pelunasan $pelunasan,
        string $type,
        ?string $paymentName,
        $earnedAt,
        int $baseAmount,
        float $rate
    ): array {
        return [
            'pelunasan_id' => $pelunasan?->id,
            'pelunasan_code' => $pelunasan?->kode_pelunasan,
            'earning_type' => $type,
            'payment_type' => $paymentName,
            'earned_at' => $earnedAt,
            'base_amount' => $baseAmount,
            'rate_percent' => $rate,
            'incentive_amount' => max(0, (int) round($baseAmount * $rate / 100)),
        ];
    }

    private function isCreditOrGiro(?string $paymentName): bool
    {
        return Str::contains(Str::lower((string) $paymentName), ['kredit', 'giro']);
    }

    private function removeSource(string $sourceKey): null
    {
        SalesIncentiveEarning::where('source_key', $sourceKey)->delete();

        return null;
    }
}
