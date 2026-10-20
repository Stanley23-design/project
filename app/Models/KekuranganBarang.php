<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KekuranganBarang extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'kode_kekurangan',
        'barang_keluar_id',
        'kd_nota_k',
        'user_id',
        'tanggal_rekonsiliasi',
        'status',
        'catatan',
        'info_kekurangan',
        'resolved_at',
        'cancelled_at',
        'cancelled_by',
    ];

    protected $casts = [
        'tanggal_rekonsiliasi' => 'datetime',
        'info_kekurangan' => 'array',
        'resolved_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function barangKeluar()
    {
        return $this->belongsTo(TblBarangkeluar::class, 'barang_keluar_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(KekuranganBarangItem::class);
    }

    public function processes()
    {
        return $this->hasMany(KekuranganBarangProcess::class);
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
