<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pelunasan extends Model
{
    public const STATUS_POSTED = 'posted';
    public const METHOD_PAYMENT = 'pelunasan';
    public const METHOD_POTONG_NOTA = 'potong_nota';

    protected $fillable = [
        'kode_pelunasan',
        'financial_balance_id',
        'potong_nota_id',
        'account_type',
        'user_id',
        'nama_user',
        'tanggal_pelunasan',
        'metode',
        'metode_pembayaran',
        'total_bayar',
        'saldo_sebelum',
        'saldo_sesudah',
        'pelunasan_penuh',
        'status',
        'keterangan',
    ];

    protected $casts = [
        'tanggal_pelunasan' => 'datetime',
        'total_bayar' => 'integer',
        'saldo_sebelum' => 'integer',
        'saldo_sesudah' => 'integer',
        'pelunasan_penuh' => 'boolean',
    ];

    public function balance()
    {
        return $this->belongsTo(FinancialBalance::class, 'financial_balance_id');
    }

    public function potongNota()
    {
        return $this->belongsTo(PotongNota::class);
    }

    public function incentiveEarning()
    {
        return $this->hasOne(SalesIncentiveEarning::class);
    }

    public function giroHold()
    {
        return $this->hasOne(GiroHold::class);
    }
}
