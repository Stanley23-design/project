<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenjualanKantor extends Model
{
    protected $table = 'penjualan_kantors';

    protected $fillable = [
        'kd_nota_beli',
        'tanggal_penjualan',
        'outlet_id',
        'items',
        'grand_total',
        'insentif_enabled',
        'insentif_rate',
    ];

    protected $casts = [
        'tanggal_penjualan' => 'datetime',
        'items' => 'array',
        'insentif_enabled' => 'boolean',
        'insentif_rate' => 'decimal:4',
    ];

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function tblPenjualankantor()
    {
        return $this->hasOne(TblPenjualankantor::class, 'kd_nota_beli', 'kd_nota_beli');
    }

    public function financialBalance()
    {
        return $this->hasOne(FinancialBalance::class, 'source_id')
            ->where('account_type', FinancialBalance::TYPE_RECEIVABLE)
            ->where('source_type', FinancialBalance::SOURCE_OFFICE_SALE);
    }

    public function returBarangs()
    {
        return $this->hasMany(ReturBarang::class, 'penjualan_kantor_id');
    }

    public function incentiveEarnings()
    {
        return $this->hasMany(SalesIncentiveEarning::class);
    }
}
