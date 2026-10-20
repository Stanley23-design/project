<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class FinancialBalance extends Model
{
    public const TYPE_RECEIVABLE = 'piutang';
    public const TYPE_PAYABLE = 'utang';

    public const SOURCE_OFFICE_SALE = 'penjualan_kantor';
    public const SOURCE_ROUTE_SALE = 'penjualan_sales';
    public const SOURCE_PURCHASE = 'barang_masuk';

    public const STATUS_UNPAID = 'belum_lunas';
    public const STATUS_PARTIAL = 'sebagian';
    public const STATUS_PAID = 'lunas';
    public const GIRO_STATUS_HOLD = 'hold';
    public const GIRO_STATUS_CAIR = 'cair';

    protected $fillable = [
        'account_type',
        'source_type',
        'source_id',
        'source_code',
        'outlet_id',
        'distributor_id',
        'party_name',
        'transaction_date',
        'due_date',
        'payment_type',
        'original_amount',
        'paid_amount',
        'deduction_amount',
        'remaining_amount',
        'status',
        'source_snapshot',
    ];

    protected $casts = [
        'transaction_date' => 'datetime',
        'due_date' => 'date',
        'original_amount' => 'integer',
        'paid_amount' => 'integer',
        'deduction_amount' => 'integer',
        'remaining_amount' => 'integer',
        'source_snapshot' => 'array',
    ];

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function distributor()
    {
        return $this->belongsTo(Distributor::class);
    }

    public function potongNotas()
    {
        return $this->hasMany(PotongNota::class);
    }

    public function pelunasans()
    {
        return $this->hasMany(Pelunasan::class);
    }

    public function giroHolds()
    {
        return $this->hasMany(GiroHold::class);
    }

    public function getAppliedAmountAttribute(): int
    {
        return (int) $this->paid_amount + (int) $this->deduction_amount;
    }

    public function isGiro(): bool
    {
        return Str::lower(trim((string) $this->payment_type)) === 'giro';
    }

    public function giroStatus(CarbonInterface|string|null $asOf = null): ?string
    {
        if (!$this->isGiro()) {
            return null;
        }

        if (!$this->due_date) {
            return self::GIRO_STATUS_HOLD;
        }

        $timezone = config('closing.timezone', 'Asia/Makassar');
        $asOfDate = $asOf instanceof CarbonInterface
            ? CarbonImmutable::instance($asOf)->setTimezone($timezone)->startOfDay()
            : CarbonImmutable::parse($asOf ?: 'now', $timezone)->startOfDay();
        $dueDate = $this->due_date instanceof CarbonInterface
            ? CarbonImmutable::instance($this->due_date)->setTimezone($timezone)->startOfDay()
            : CarbonImmutable::parse((string) $this->due_date, $timezone)->startOfDay();

        return $asOfDate->greaterThanOrEqualTo($dueDate)
            ? self::GIRO_STATUS_CAIR
            : self::GIRO_STATUS_HOLD;
    }
}
