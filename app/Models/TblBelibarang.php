<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TblBelibarang extends Model
{
    protected $table = 'tbl_belibarang';

    protected $fillable = [
        'kd_nota_p',
        'user_id',
        'nama_user',
        'distributor_id',
        'nama_distributor',
        'info_distributor',
        'jenis_pembayaran_id',
        'diskon_potongan',
        'ppn',
        'nilai_ppn',
        'total_bayar',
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
        'info_distributor' => 'array',
        'bonus' => 'array',
        'ppn' => 'float',
        'nilai_ppn' => 'integer',
        'total_bayar' => 'integer',
        'sts_lunas' => 'boolean',
        'sts_batal' => 'boolean',
    ];

    public function jenisPembayaran()
    {
        return $this->belongsTo(JenisPembayaran::class, 'jenis_pembayaran_id');
    }

    public function pembelianBarang()
    {
        return $this->belongsTo(PembelianBarang::class, 'kd_nota_p', 'kd_nota_p');
    }

    public function distributor()
    {
        return $this->belongsTo(Distributor::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
