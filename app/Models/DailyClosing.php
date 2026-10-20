<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyClosing extends Model
{
    protected $fillable = [
        'closing_date',
        'period_start',
        'period_end',
        'purchases_cash_transfer',
        'purchases_credit_giro',
        'sales_cash_transfer',
        'sales_credit_giro',
        'giro_receivable_cair',
        'giro_payable_cair',
        'receivable_payments',
        'payable_payments',
        'sales_expenses',
        'operational_expenses',
        'other_expenses',
        'purchase_bonus_value',
        'sales_bonus_value',
        'retur_damage_loss',
        'total_inflow',
        'total_outflow',
        'fresh_money',
        'fresh_money_bank',
        'transaction_counts',
        'calculation_details',
        'closed_by',
        'closed_by_name',
        'closed_at',
    ];

    protected $casts = [
        'closing_date' => 'date',
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'purchases_cash_transfer' => 'integer',
        'purchases_credit_giro' => 'integer',
        'sales_cash_transfer' => 'integer',
        'sales_credit_giro' => 'integer',
        'giro_receivable_cair' => 'integer',
        'giro_payable_cair' => 'integer',
        'receivable_payments' => 'integer',
        'payable_payments' => 'integer',
        'sales_expenses' => 'integer',
        'operational_expenses' => 'integer',
        'other_expenses' => 'integer',
        'purchase_bonus_value' => 'integer',
        'sales_bonus_value' => 'integer',
        'retur_damage_loss' => 'integer',
        'total_inflow' => 'integer',
        'total_outflow' => 'integer',
        'fresh_money' => 'integer',
        'fresh_money_bank' => 'integer',
        'transaction_counts' => 'array',
        'calculation_details' => 'array',
        'closed_at' => 'datetime',
    ];

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
