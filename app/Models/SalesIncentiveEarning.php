<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesIncentiveEarning extends Model
{
    public const TYPE_IMMEDIATE = 'cash_transfer';
    public const TYPE_INSTALLMENT = 'pelunasan';
    public const CHANNEL_SALES = 'sales';
    public const CHANNEL_OFFICE = 'kantor';

    protected $fillable = [
        'source_key',
        'penjualan_sales_id',
        'penjualan_kantor_id',
        'sale_channel',
        'pelunasan_id',
        'sales_id',
        'sales_name',
        'nota_code',
        'pelunasan_code',
        'earning_type',
        'payment_type',
        'earned_at',
        'base_amount',
        'rate_percent',
        'incentive_amount',
    ];

    protected $casts = [
        'earned_at' => 'datetime',
        'base_amount' => 'integer',
        'rate_percent' => 'decimal:4',
        'incentive_amount' => 'integer',
    ];

    public function sale()
    {
        return $this->belongsTo(PenjualanSales::class, 'penjualan_sales_id');
    }

    public function officeSale()
    {
        return $this->belongsTo(PenjualanKantor::class, 'penjualan_kantor_id');
    }

    public function pelunasan()
    {
        return $this->belongsTo(Pelunasan::class);
    }

    public function sales()
    {
        return $this->belongsTo(Karyawan::class, 'sales_id');
    }
}
