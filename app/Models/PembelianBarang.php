<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Distributor;
use App\Models\TblBelibarang;

class PembelianBarang extends Model
{
    use HasFactory;

    protected $fillable = [
        'kd_nota_p',
        'distributor_id',
        'items',
        'grand_total',
        'bonus',
    ];

    protected $casts = [
        'items' => 'array',
        'bonus' => 'array',
        'grand_total' => 'integer',
    ];

    public function distributor()
    {
        return $this->belongsTo(Distributor::class);
    }

    public function tblBelibarang()
    {
        return $this->hasOne(TblBelibarang::class, 'kd_nota_p', 'kd_nota_p');
    }

    public function financialBalance()
    {
        return $this->hasOneThrough(
            FinancialBalance::class, TblBelibarang::class,
            'kd_nota_p', 'source_id', 'kd_nota_p', 'id'
        )->where('financial_balances.account_type', FinancialBalance::TYPE_PAYABLE)
            ->where('financial_balances.source_type', FinancialBalance::SOURCE_PURCHASE);
    }
}
