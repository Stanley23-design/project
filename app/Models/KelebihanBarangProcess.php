<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KelebihanBarangProcess extends Model
{
    public const TYPE_RETURN_STOCK = 'return_stock';

    public const TYPE_OUTLET_SALE = 'outlet_sale';

    protected $table = 'tbl_proseskelebihanbarang';

    protected $fillable = [
        'KELEBIHAN_BARANG_ID',
        'KD_NOTA_KB',
        'TIPE_PROSES',
        'KD_NOTA_PROSES',
        'ID_OUTLET',
        'TOTAL_HARGA',
        'ID_ADMIN',
        'TGL_TRANSAKSI',
        'WKT_TRANSAKSI',
        'CATATAN',
        'STS_BATAL',
        'CANCELLED_AT',
        'CANCELLED_BY',
    ];

    protected $casts = [
        'KELEBIHAN_BARANG_ID' => 'integer',
        'ID_OUTLET' => 'integer',
        'TOTAL_HARGA' => 'integer',
        'TGL_TRANSAKSI' => 'date',
        'STS_BATAL' => 'boolean',
        'CANCELLED_AT' => 'datetime',
    ];

    public function header(): BelongsTo
    {
        return $this->belongsTo(TblKelebihanbarang::class, 'KELEBIHAN_BARANG_ID');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ID_ADMIN');
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'ID_OUTLET');
    }

    public function items(): HasMany
    {
        return $this->hasMany(KelebihanBarangProcessItem::class, 'PROSES_KELEBIHAN_ID');
    }
}
