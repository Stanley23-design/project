<?php

namespace App\Services;

use App\Models\FinancialBalance;
use Illuminate\Validation\ValidationException;

/** Calculates corrected balances without persisting them. */
final class PaymentCorrectionBalance
{
    public function calculate(FinancialBalance $balance, int $oldAmount, int $newAmount): array
    {
        $paid = (int) $balance->paid_amount;
        $deductions = (int) $balance->deduction_amount;
        $original = (int) $balance->original_amount;
        if ($oldAmount < 0 || $newAmount < 0 || $paid < $oldAmount) {
            throw ValidationException::withMessages(['total_bayar' => 'Nilai pembayaran atau saldo tidak valid.']);
        }
        $correctedPaid = $paid - $oldAmount + $newAmount;
        if ($correctedPaid + $deductions > $original) {
            throw ValidationException::withMessages(['total_bayar' => 'Total pembayaran tidak boleh melebihi nilai nota.']);
        }
        $remaining = $original - $correctedPaid - $deductions;
        $status = $remaining === 0 ? FinancialBalance::STATUS_PAID
            : (($correctedPaid + $deductions) > 0 ? FinancialBalance::STATUS_PARTIAL : FinancialBalance::STATUS_UNPAID);

        return ['paid_amount' => $correctedPaid, 'remaining_amount' => $remaining, 'status' => $status];
    }
}
