<?php

namespace App;

use App\Models\FinancialBalance;
use App\Models\GiroHold;
use App\Models\GiroHoldPayment;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GiroHoldClearingService
{
    public function remainingAmount(GiroHold $hold): int
    {
        return max(0, (int) $hold->amount - (int) $hold->payments()->sum('amount'));
    }

    public function existingPayment(GiroHold $hold, string $submissionToken): ?GiroHoldPayment
    {
        $existing = GiroHoldPayment::query()->where('submission_token', $submissionToken)->first();
        if (!$existing) {
            return null;
        }

        if ((int) $existing->giro_hold_id !== (int) $hold->id) {
            throw ValidationException::withMessages([
                'submission_token' => 'Token pembayaran Giro sudah digunakan untuk instrumen lain.',
            ]);
        }

        return $existing;
    }

    public function recordPayment(
        GiroHold $hold,
        CarbonInterface $paidAt,
        int $amount,
        string $submissionToken,
        ?string $note
    ): GiroHoldPayment {
        return DB::transaction(function () use ($hold, $paidAt, $amount, $submissionToken, $note) {
            if ($existing = $this->existingPayment($hold, $submissionToken)) {
                return $existing;
            }

            $originalBalance = $hold->origin_type === 'original'
                ? FinancialBalance::query()->lockForUpdate()->findOrFail($hold->financial_balance_id)
                : null;
            $lockedHold = GiroHold::query()->lockForUpdate()->findOrFail($hold->id);
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'total_bayar' => 'Total bayar harus lebih dari nol.',
                ]);
            }

            $remaining = $this->remainingAmount($lockedHold);
            if ($remaining <= 0 || $amount > $remaining) {
                throw ValidationException::withMessages([
                    'total_bayar' => 'Total bayar tidak boleh melebihi sisa Giro yang belum cair.',
                ]);
            }

            $user = auth()->user();

            $payment = GiroHoldPayment::create([
                'giro_hold_id' => $lockedHold->id,
                'submission_token' => $submissionToken,
                'user_id' => $user?->id,
                'nama_user' => $user?->name ?? 'System',
                'tanggal_pelunasan' => $paidAt,
                'amount' => $amount,
                'keterangan' => $note,
            ]);

            if ($originalBalance) {
                app(FinancialBalanceService::class)->apply($originalBalance, $amount, 'payment');
            }

            return $payment;
        }, 3);
    }

    public function recordLegacyOriginalPayment(
        FinancialBalance $balance,
        CarbonInterface $paidAt,
        int $amount,
        string $submissionToken,
        ?string $note
    ): GiroHoldPayment {
        return DB::transaction(function () use ($balance, $paidAt, $amount, $submissionToken, $note) {
            $existingPayment = GiroHoldPayment::query()->where('submission_token', $submissionToken)->first();
            if ($existingPayment) {
                if ((int) $existingPayment->giroHold?->financial_balance_id !== (int) $balance->id) {
                    throw ValidationException::withMessages([
                        'submission_token' => 'Token pembayaran Giro sudah digunakan untuk instrumen lain.',
                    ]);
                }

                return $existingPayment;
            }

            $lockedBalance = FinancialBalance::query()->lockForUpdate()->findOrFail($balance->id);
            if (!$lockedBalance->isGiro()) {
                throw ValidationException::withMessages([
                    'financial_balance_id' => 'Hanya Giro yang dapat diproses dari halaman Hold Giro.',
                ]);
            }

            $hold = GiroHold::query()
                ->where('origin_type', 'original')
                ->where('origin_id', $lockedBalance->id)
                ->first();

            if (!$hold) {
                $hold = app(GiroHoldService::class)->recordOriginal($lockedBalance, null);
            }

            return $this->recordPayment($hold, $paidAt, $amount, $submissionToken, $note);
        }, 3);
    }
}
