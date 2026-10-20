<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalExpenseEntry extends Model
{
    protected $fillable = [
        'barang_keluar_id',
        'user_id',
        'nama_user',
        'amount_before',
        'amount_after',
        'amount_delta',
        'details',
    ];

    protected $casts = [
        'amount_before' => 'integer',
        'amount_after' => 'integer',
        'amount_delta' => 'integer',
        'details' => 'array',
    ];

    public function barangKeluar()
    {
        return $this->belongsTo(TblBarangkeluar::class, 'barang_keluar_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
