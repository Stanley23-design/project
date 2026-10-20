<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TblPenjualankantor extends Model
{
    protected $table = 'tbl_penjualankantor';

    protected $fillable = [
        'kd_nota_beli',
        'nama_user',
        'jenis_pembayaran_id',
        'diskon_potongan',
        'tgl_cairkredit',
        'tgl_cairgiro',
        'tgl_lunas',
        'sts_lunas',
        'sts_batal',
        'keterangan',
        'bonus',
    ];

    protected $casts = [
        'tgl_cairkredit' => 'datetime',
        'tgl_cairgiro' => 'datetime',
        'tgl_lunas' => 'datetime',
        'sts_lunas' => 'boolean',
        'sts_batal' => 'boolean',
        'bonus' => 'array',
    ];

    public function jenisPembayaran()
    {
        return $this->belongsTo(JenisPembayaran::class, 'jenis_pembayaran_id');
    }

    public function penjualanKantor()
    {
        return $this->belongsTo(PenjualanKantor::class, 'kd_nota_beli', 'kd_nota_beli');
    }
}
