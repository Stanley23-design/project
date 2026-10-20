<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class GiroHold extends Model
{
    public const STATUS_HOLD = 'hold';
    public const STATUS_CAIR = 'cair';

    protected $fillable = [
        'financial_balance_id',
        'pelunasan_id',
        'origin_type',
        'origin_id',
        'account_type',
        'no_giro',
        'amount',
        'issued_at',
        'clearing_date',
    ];

    protected $casts = [
        'amount' => 'integer',
        'issued_at' => 'datetime',
        'clearing_date' => 'date',
    ];

    public function financialBalance()
    {
        return $this->belongsTo(FinancialBalance::class);
    }

    public function pelunasan()
    {
        return $this->belongsTo(Pelunasan::class);
    }

    public function statusAt(CarbonInterface|string|null $asOf = null): string
    {
        if (!$this->clearing_date) {
            return self::STATUS_HOLD;
        }

        $timezone = config('closing.timezone', 'Asia/Makassar');
        $asOfDate = $asOf instanceof CarbonInterface
            ? CarbonImmutable::instance($asOf)->setTimezone($timezone)->startOfDay()
            : CarbonImmutable::parse($asOf ?: 'now', $timezone)->startOfDay();
        $clearingDate = $this->clearing_date instanceof CarbonInterface
            ? CarbonImmutable::instance($this->clearing_date)->setTimezone($timezone)->startOfDay()
            : CarbonImmutable::parse((string) $this->clearing_date, $timezone)->startOfDay();

        return $asOfDate->greaterThanOrEqualTo($clearingDate)
            ? self::STATUS_CAIR
            : self::STATUS_HOLD;
    }
}
