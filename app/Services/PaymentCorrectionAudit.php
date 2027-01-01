<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Records a correction in the same transaction as its financial changes. */
final class PaymentCorrectionAudit
{
    public function record(string $type, int $paymentId, int $balanceId, User $actor, array $before, array $after): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Payment correction audits require a database transaction.');
        }
        if (!in_array($type, ['pelunasan', 'giro_clearing'], true)) {
            throw new LogicException('Unsupported payment correction type.');
        }

        DB::table('payment_correction_audits')->insert([
            'payment_type' => $type,
            'payment_id' => $paymentId,
            'financial_balance_id' => $balanceId,
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'before_values' => json_encode($before, JSON_THROW_ON_ERROR),
            'after_values' => json_encode($after, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
