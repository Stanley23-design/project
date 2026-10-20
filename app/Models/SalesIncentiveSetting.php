<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SalesIncentiveSetting extends Model
{
    protected $fillable = [
        'cash_transfer_percent',
        'credit_giro_percent',
        'office_cash_transfer_percent',
        'office_credit_giro_percent',
        'updated_by',
    ];

    protected $casts = [
        'cash_transfer_percent' => 'decimal:4',
        'credit_giro_percent' => 'decimal:4',
        'office_cash_transfer_percent' => 'decimal:4',
        'office_credit_giro_percent' => 'decimal:4',
    ];

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'cash_transfer_percent' => 0,
            'credit_giro_percent' => 0,
            'office_cash_transfer_percent' => 0,
            'office_credit_giro_percent' => 0,
        ]);
    }

    public function rateForPayment(?string $paymentName): float
    {
        $name = Str::lower(trim((string) $paymentName));

        return Str::contains($name, ['kredit', 'giro'])
            ? (float) $this->credit_giro_percent
            : (float) $this->cash_transfer_percent;
    }

    public function officeRateForPayment(?string $paymentName): float
    {
        $name = Str::lower(trim((string) $paymentName));

        return Str::contains($name, ['kredit', 'giro'])
            ? (float) $this->office_credit_giro_percent
            : (float) $this->office_cash_transfer_percent;
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
