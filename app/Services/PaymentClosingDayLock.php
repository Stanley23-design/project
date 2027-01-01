<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

/** Serializes payment corrections and closing for one business day. */
final class PaymentClosingDayLock
{
    public function acquire(string $date): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('The closing-day lock requires a database transaction.');
        }

        DB::table('payment_closing_day_locks')->insertOrIgnore(['closing_date' => $date]);
        DB::table('payment_closing_day_locks')->where('closing_date', $date)->lockForUpdate()->first();
    }
}
