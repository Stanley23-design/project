<?php

namespace App\Models;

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

    public function payments()
    {
        return $this->hasMany(GiroHoldPayment::class);
    }

    public function statusAt(CarbonInterface|string|null $asOf = null): string
    {
        return (int) $this->payments()->sum('amount') >= (int) $this->amount
            ? self::STATUS_CAIR
            : self::STATUS_HOLD;
    }
}
