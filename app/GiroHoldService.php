<?php

namespace App;

use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\Pelunasan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GiroHoldService
{
    public function recordOriginal(FinancialBalance $balance, ?string $noGiro): GiroHold
    {
        return DB::transaction(function () use ($balance, $noGiro) {
            $locked = FinancialBalance::query()->lockForUpdate()->findOrFail($balance->id);
            $existing = GiroHold::query()
                ->where('origin_type', 'original')
                ->where('origin_id', $locked->id)
                ->first();

            if ($existing) {
                return $existing;
            }

            if (!$locked->isGiro() || (int) $locked->remaining_amount <= 0) {
                throw ValidationException::withMessages([
                    'payment_type' => 'Hanya transaksi Giro dengan saldo tersisa yang dapat dibuatkan hold Giro.',
                ]);
            }

            return GiroHold::create([
                'financial_balance_id' => $locked->id,
                'pelunasan_id' => null,
                'origin_type' => 'original',
                'origin_id' => $locked->id,
                'account_type' => $locked->account_type,
                'no_giro' => filled($noGiro) ? trim($noGiro) : null,
                'amount' => (int) $locked->remaining_amount,
                'issued_at' => $locked->transaction_date,
                'clearing_date' => $locked->due_date,
            ]);
        }, 3);
    }

    public function recordSettlement(Pelunasan $pelunasan, string $noGiro, string $tanggalCair): GiroHold
    {
        return DB::transaction(function () use ($pelunasan, $noGiro, $tanggalCair) {
            $locked = Pelunasan::query()->lockForUpdate()->with('balance')->findOrFail($pelunasan->id);
            $existing = GiroHold::query()->where('pelunasan_id', $locked->id)->first();

            if ($existing) {
                return $existing;
            }

            if (strtolower(trim((string) $locked->metode_pembayaran)) !== 'giro') {
                throw ValidationException::withMessages([
                    'metode_pembayaran' => 'Hold Giro hanya dapat dibuat dari pelunasan dengan metode Giro.',
                ]);
            }

            if (!Carbon::hasFormat($tanggalCair, 'Y-m-d') || !filled($noGiro) || (int) $locked->total_bayar <= 0 || !$locked->balance) {
                throw ValidationException::withMessages([
                    'no_giro' => 'Nomor Giro, tanggal cair yang valid, dan nilai pelunasan diperlukan.',
                ]);
            }

            $issuedAt = Carbon::parse($locked->tanggal_pelunasan, config('closing.timezone', 'Asia/Makassar'));
            $clearingDate = Carbon::createFromFormat('!Y-m-d', $tanggalCair, config('closing.timezone', 'Asia/Makassar'));

            if ($clearingDate->toDateString() < $issuedAt->toDateString()) {
                throw ValidationException::withMessages([
                    'hari_cair_giro' => 'Tanggal cair Giro tidak boleh sebelum tanggal pelunasan.',
                ]);
            }

            return GiroHold::create([
                'financial_balance_id' => $locked->financial_balance_id,
                'pelunasan_id' => $locked->id,
                'origin_type' => 'pelunasan',
                'origin_id' => $locked->id,
                'account_type' => $locked->account_type,
                'no_giro' => trim($noGiro),
                'amount' => (int) $locked->total_bayar,
                'issued_at' => $issuedAt,
                'clearing_date' => $clearingDate->toDateString(),
            ]);
        }, 3);
    }
}
