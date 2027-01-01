<?php

namespace App\Services;

use App\Models\DailyClosing;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Checks the entry and accounting days after acquiring the shared day lock. */
final class PaymentCorrectionDayGuard
{
    public function __construct(private readonly PaymentClosingDayLock $locks) {}

    public function check(string $createdAt, string $storedPaymentAt, string $requestedLocalAt, bool $giroClearing): void
    {
        $local = config('closing.timezone', 'Asia/Makassar');
        $storage = config('app.timezone', 'UTC');
        $today = CarbonImmutable::now($local)->toDateString();
        $entryDay = CarbonImmutable::parse($createdAt, $storage)->setTimezone($local)->toDateString();
        $paymentDay = $giroClearing
            ? CarbonImmutable::parse($storedPaymentAt, $local)->toDateString()
            : CarbonImmutable::parse($storedPaymentAt, $storage)->setTimezone($local)->toDateString();
        $newDay = CarbonImmutable::parse($requestedLocalAt, $local)->toDateString();

        if ($entryDay !== $today || $paymentDay !== $today || $newDay !== $today) {
            throw ValidationException::withMessages(['tanggal_pelunasan' => 'Perubahan hanya diizinkan pada hari input dan hari pembayaran yang sama di waktu Makassar.']);
        }

        $this->locks->acquire($today);
        if (CarbonImmutable::now($local)->toDateString() !== $today) {
            throw ValidationException::withMessages(['tanggal_pelunasan' => 'Hari sudah berganti. Pembayaran tidak dapat diubah.']);
        }
        // A locking read sees a closing committed while this transaction waited
        // for the day lock, even under MySQL REPEATABLE READ.
        if (DailyClosing::query()->where('closing_date', '>=', $today)
            ->where('closing_date', '<', CarbonImmutable::parse($today)->addDay()->toDateString())
            ->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['tanggal_pelunasan' => 'Pembayaran tidak dapat diubah karena hari tersebut sudah di-closing.']);
        }
    }
}
