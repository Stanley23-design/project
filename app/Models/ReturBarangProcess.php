<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturBarangProcess extends Model
{
    public const TYPE_MAIN_STOCK = 'main_stock';
    public const TYPE_RESALE = 'resale';
    public const TYPE_DAMAGED = 'damaged';
    public const TYPE_DISTRIBUTOR = 'distributor';

    public const STATUS_ACTIVE = 'active';

    protected $fillable = [
        'kode_proses',
        'retur_barang_id',
        'process_type',
        'outlet_id',
        'distributor_id',
        'user_id',
        'nama_user',
        'tanggal_proses',
        'metode_finansial',
        'nilai_transaksi',
        'status',
        'catatan',
        'info_pihak',
    ];

    protected $casts = [
        'tanggal_proses' => 'datetime',
        'nilai_transaksi' => 'integer',
        'info_pihak' => 'array',
    ];

    public function returBarang()
    {
        return $this->belongsTo(ReturBarang::class);
    }

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function distributor()
    {
        return $this->belongsTo(Distributor::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(ReturBarangProcessItem::class);
    }

    public function potongNotas()
    {
        return $this->hasMany(PotongNota::class);
    }
}
