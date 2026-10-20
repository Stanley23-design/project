<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BiayaPengeluaranItem extends Model
{
    protected $table = 'tbl_keranjangbiayapengeluaran';

    protected $fillable = [
        'BIAYA_KELUAR_ID',
        'KD_NOTA_BK',
        'NAMA_KOMPONEN',
        'HARGA',
    ];

    protected $casts = [
        'HARGA' => 'integer',
    ];

    public function biayaPengeluaran()
    {
        return $this->belongsTo(BiayaPengeluaran::class, 'BIAYA_KELUAR_ID');
    }
}
