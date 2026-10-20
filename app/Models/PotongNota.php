<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PotongNota extends Model
{
    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'kode_potong_nota',
        'account_type',
        'financial_balance_id',
        'retur_barang_id',
        'retur_barang_process_id',
        'user_id',
        'nama_user',
        'tanggal_potong_nota',
        'total_amount',
        'status',
        'catatan',
    ];

    protected $casts = [
        'tanggal_potong_nota' => 'datetime',
        'total_amount' => 'integer',
    ];

    public function balance()
    {
        return $this->belongsTo(FinancialBalance::class, 'financial_balance_id');
    }

    public function returBarang()
    {
        return $this->belongsTo(ReturBarang::class);
    }

    public function returProcess()
    {
        return $this->belongsTo(ReturBarangProcess::class, 'retur_barang_process_id');
    }

    public function items()
    {
        return $this->hasMany(PotongNotaItem::class);
    }

    public function pelunasan()
    {
        return $this->hasOne(Pelunasan::class);
    }
}
