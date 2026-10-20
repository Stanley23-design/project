<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KekuranganBarangResolution extends Model
{
    public const TYPE_RETURN_STOCK = 'return_stock';
    public const TYPE_SALES_CHARGE = 'sales_charge';
    public const TYPE_OUTLET_CHARGE = 'outlet_charge';

    protected $fillable = [
        'process_id',
        'item_id',
        'reference_code',
        'resolution_type',
        'qty',
        'harga_jual',
        'total_harga',
        'outlet_id',
        'sales_id',
        'user_id',
        'catatan',
        'info_resolution',
    ];

    protected $casts = [
        'qty' => 'integer',
        'harga_jual' => 'integer',
        'total_harga' => 'integer',
        'info_resolution' => 'array',
    ];

    public function item()
    {
        return $this->belongsTo(KekuranganBarangItem::class, 'item_id');
    }

    public function process()
    {
        return $this->belongsTo(KekuranganBarangProcess::class, 'process_id');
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
}
