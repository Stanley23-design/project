<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KekuranganBarangProcess extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'kekurangan_barang_id',
        'reference_code',
        'resolution_type',
        'outlet_id',
        'sales_id',
        'user_id',
        'transaction_at',
        'total_amount',
        'status',
        'catatan',
        'info_process',
        'cancelled_at',
        'cancelled_by',
    ];

    protected $casts = [
        'transaction_at' => 'datetime',
        'total_amount' => 'integer',
        'info_process' => 'array',
        'cancelled_at' => 'datetime',
    ];

    public function kekuranganBarang()
    {
        return $this->belongsTo(KekuranganBarang::class);
    }

    public function resolutions()
    {
        return $this->hasMany(KekuranganBarangResolution::class, 'process_id');
    }

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function sales()
    {
        return $this->belongsTo(Karyawan::class, 'sales_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
