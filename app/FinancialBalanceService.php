<?php

namespace App;

use App\Models\FinancialBalance;
use App\Models\PembelianBarang;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\TblBelibarang;
use App\Models\TblPenjualankantor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinancialBalanceService
{
    public function syncAll(): void
    {
        PenjualanKantor::with(['outlet', 'tblPenjualankantor.jenisPembayaran'])
            ->orderBy('id')->chunkById(200, function ($sales) {
                foreach ($sales as $sale) {
                    $this->syncOfficeSale($sale);
                }
            });

        PenjualanSales::with(['outlet', 'jenisPembayaran'])
            ->orderBy('id')->chunkById(200, function ($sales) {
                foreach ($sales as $sale) {
                    $this->syncRouteSale($sale);
                }
            });

        TblBelibarang::with(['distributor', 'jenisPembayaran'])
            ->orderBy('id')->chunkById(200, function ($purchases) {
                foreach ($purchases as $purchase) {
                    $this->syncPurchase($purchase);
                }
            });
    }

    public function syncOfficeSale(PenjualanKantor $sale): ?FinancialBalance
    {
        $sale->loadMissing(['outlet', 'tblPenjualankantor.jenisPembayaran']);
        $meta = $sale->tblPenjualankantor;
        $existing = $this->findExisting(FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::SOURCE_OFFICE_SALE, $sale->id);

        if (!$meta) {
            return $existing;
        }
        if ($meta->sts_batal) {
            return $this->removeUnusedBalance($existing);
        }

        $attributes = [
            'account_type' => FinancialBalance::TYPE_RECEIVABLE,
            'source_type' => FinancialBalance::SOURCE_OFFICE_SALE,
            'source_id' => $sale->id,
            'source_code' => $sale->kd_nota_beli,
            'outlet_id' => $sale->outlet_id,
            'distributor_id' => null,
            'party_name' => $sale->outlet?->nama_outlet,
            'transaction_date' => $sale->tanggal_penjualan,
            'due_date' => $meta->tgl_cairkredit ?? $meta->tgl_cairgiro,
            'payment_type' => $meta->jenisPembayaran?->nama_jenis,
            'original_amount' => (int) $sale->grand_total,
            'source_snapshot' => ['outlet' => $sale->outlet?->nama_outlet, 'kode_penjualan' => $sale->kd_nota_beli],
        ];

        if ($this->isImmediatePaymentName($meta->jenisPembayaran?->nama_jenis)) {
            return $this->upsertImmediateBalance($existing, $attributes);
        }

        return $meta->sts_lunas ? $existing : $this->upsertBalance($existing, $attributes);
    }

    public function syncRouteSale(PenjualanSales $sale): ?FinancialBalance
    {
        $sale->loadMissing(['outlet', 'jenisPembayaran']);
        $existing = $this->findExisting(FinancialBalance::TYPE_RECEIVABLE, FinancialBalance::SOURCE_ROUTE_SALE, $sale->id);

        if ($sale->sts_batal) {
            return $this->removeUnusedBalance($existing);
        }

        $attributes = [
            'account_type' => FinancialBalance::TYPE_RECEIVABLE,
            'source_type' => FinancialBalance::SOURCE_ROUTE_SALE,
            'source_id' => $sale->id,
            'source_code' => $sale->kd_nota_p,
            'outlet_id' => $sale->outlet_id,
            'distributor_id' => null,
            'party_name' => $sale->outlet?->nama_outlet,
            'transaction_date' => $sale->tanggal_penjualan,
            'due_date' => $sale->tgl_cairkredit ?? $sale->tgl_cairgiro,
            'payment_type' => $sale->jenisPembayaran?->nama_jenis,
            'original_amount' => (int) $sale->total_bayar,
            'source_snapshot' => [
                'outlet' => $sale->outlet?->nama_outlet,
                'kode_penjualan' => $sale->kd_nota_p,
                'kode_barang_keluar' => $sale->kd_nota_k,
            ],
        ];

        if ($this->isImmediatePaymentName($sale->jenisPembayaran?->nama_jenis)) {
            return $this->upsertImmediateBalance($existing, $attributes);
        }

        return $sale->sts_lunas ? $existing : $this->upsertBalance($existing, $attributes);
    }

    public function syncPurchase(TblBelibarang $purchase): ?FinancialBalance
    {
        $purchase->loadMissing(['distributor', 'jenisPembayaran']);
        $existing = $this->findExisting(FinancialBalance::TYPE_PAYABLE, FinancialBalance::SOURCE_PURCHASE, $purchase->id);

        if ($purchase->sts_batal) {
            return $this->removeUnusedBalance($existing);
        }

        $purchaseDate = PembelianBarang::where('kd_nota_p', $purchase->kd_nota_p)->value('created_at') ?? $purchase->created_at;

        $attributes = [
            'account_type' => FinancialBalance::TYPE_PAYABLE,
            'source_type' => FinancialBalance::SOURCE_PURCHASE,
            'source_id' => $purchase->id,
            'source_code' => $purchase->kd_nota_p,
            'outlet_id' => null,
            'distributor_id' => $purchase->distributor_id,
            'party_name' => $purchase->distributor?->nama_distributor ?? $purchase->nama_distributor,
            'transaction_date' => $purchaseDate,
            'due_date' => $purchase->tgl_cairkredit ?? $purchase->tgl_cairgiro,
            'payment_type' => $purchase->jenisPembayaran?->nama_jenis,
            'original_amount' => (int) $purchase->total_bayar,
            'source_snapshot' => [
                'distributor' => $purchase->distributor?->nama_distributor ?? $purchase->nama_distributor,
                'kode_pembelian' => $purchase->kd_nota_p,
            ],
        ];

        if ($this->isImmediatePaymentName($purchase->jenisPembayaran?->nama_jenis)) {
            return $this->upsertImmediateBalance($existing, $attributes);
        }

        return $purchase->sts_lunas ? $existing : $this->upsertBalance($existing, $attributes);
    }

    public function apply(FinancialBalance $balance, int $amount, string $allocation): FinancialBalance
    {
        $locked = FinancialBalance::query()->lockForUpdate()->findOrFail($balance->id);
        if ($amount <= 0 || $amount > (int) $locked->remaining_amount) {
            throw ValidationException::withMessages(['total_bayar' => 'Nilai harus lebih dari nol dan tidak boleh melebihi sisa saldo.']);
        }

        if ($allocation === 'deduction') {
            $locked->deduction_amount = (int) $locked->deduction_amount + $amount;
        } else {
            $locked->paid_amount = (int) $locked->paid_amount + $amount;
        }

        $locked->remaining_amount = max(0, (int) $locked->original_amount - (int) $locked->paid_amount - (int) $locked->deduction_amount);
        $locked->status = $this->statusFor($locked);
        $locked->save();
        $this->syncSourceStatus($locked);

        return $locked;
    }

    /** Replace one recorded payment amount while holding the balance row lock. */
    public function correctPaymentAmount(FinancialBalance $balance, int $oldAmount, int $newAmount): FinancialBalance
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Payment corrections require a database transaction.');
        }

        $locked = FinancialBalance::query()->lockForUpdate()->findOrFail($balance->id);
        $values = app(\App\Services\PaymentCorrectionBalance::class)->calculate($locked, $oldAmount, $newAmount);
        $locked->fill($values)->save();
        $this->syncSourceStatus($locked);

        return $locked;
    }

    public function isImmediatePaymentName(?string $name): bool
    {
        $normalized = Str::lower(trim((string) $name));

        return $normalized !== '' && Str::contains($normalized, ['cash', 'tunai', 'kas', 'transfer']);
    }

    public function isGiroPaymentName(?string $name): bool
    {
        return Str::lower(trim((string) $name)) === 'giro';
    }

    public function isCreditPaymentName(?string $name): bool
    {
        return Str::lower(trim((string) $name)) === 'kredit';
    }

    public function validatedGiroNumber(?string $paymentName, ?string $noGiro): ?string
    {
        if (!$this->isGiroPaymentName($paymentName)) {
            return null;
        }

        $normalized = trim((string) $noGiro);
        if ($normalized === '') {
            throw ValidationException::withMessages([
                'no_giro' => 'Nomor Giro wajib diisi untuk transaksi dengan pembayaran Giro.',
            ]);
        }

        return $normalized;
    }

    private function findExisting(string $accountType, string $sourceType, int $sourceId): ?FinancialBalance
    {
        return FinancialBalance::where([
            'account_type' => $accountType,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ])->first();
    }

    private function upsertBalance(?FinancialBalance $balance, array $attributes): FinancialBalance
    {
        $balance ??= new FinancialBalance();
        $alreadyApplied = (int) $balance->paid_amount + (int) $balance->deduction_amount;
        $attributes['remaining_amount'] = max(0, (int) $attributes['original_amount'] - $alreadyApplied);
        $attributes['status'] = $attributes['remaining_amount'] === 0
            ? FinancialBalance::STATUS_PAID
            : ($alreadyApplied > 0 ? FinancialBalance::STATUS_PARTIAL : FinancialBalance::STATUS_UNPAID);
        $balance->fill($attributes)->save();

        return $balance;
    }

    private function upsertImmediateBalance(?FinancialBalance $balance, array $attributes): FinancialBalance
    {
        $balance ??= new FinancialBalance();
        $attributes['paid_amount'] = (int) $attributes['original_amount'];
        $attributes['deduction_amount'] = 0;
        $attributes['remaining_amount'] = 0;
        $attributes['status'] = FinancialBalance::STATUS_PAID;
        $balance->fill($attributes)->save();

        return $balance;
    }

    private function removeUnusedBalance(?FinancialBalance $balance): ?FinancialBalance
    {
        if (!$balance) {
            return null;
        }

        $hasFinancialHistory = $balance->potongNotas()->exists()
            || $balance->pelunasans()->exists()
            || $balance->giroHolds()->exists();
        if (!$hasFinancialHistory) {
            $balance->delete();

            return null;
        }

        return $balance;
    }

    private function statusFor(FinancialBalance $balance): string
    {
        if ((int) $balance->remaining_amount === 0) {
            return FinancialBalance::STATUS_PAID;
        }

        return ((int) $balance->paid_amount + (int) $balance->deduction_amount) > 0
            ? FinancialBalance::STATUS_PARTIAL
            : FinancialBalance::STATUS_UNPAID;
    }

    private function syncSourceStatus(FinancialBalance $balance): void
    {
        $paid = $balance->status === FinancialBalance::STATUS_PAID;
        $attributes = ['sts_lunas' => $paid, 'tgl_lunas' => $paid ? now() : null];

        match ($balance->source_type) {
            FinancialBalance::SOURCE_OFFICE_SALE => TblPenjualankantor::where('kd_nota_beli', $balance->source_code)->update($attributes),
            FinancialBalance::SOURCE_ROUTE_SALE => PenjualanSales::whereKey($balance->source_id)->update($attributes),
            FinancialBalance::SOURCE_PURCHASE => TblBelibarang::whereKey($balance->source_id)->update($attributes),
            default => null,
        };
    }
}
