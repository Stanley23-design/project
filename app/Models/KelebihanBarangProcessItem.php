<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KelebihanBarangProcessItem extends Model
{
    protected $table = 'tbl_keranjangproseskelebihan';

    protected $fillable = [
        'PROSES_KELEBIHAN_ID',
        'KELEBIHAN_BARANG_ITEM_ID',
        'KD_NOTA_KB',
        'ID_BARANG',
        'NAMA_BARANG',
        'NAMA_SATUAN',
        'QTY',
        'HARGA_JUAL',
        'TOTAL_HARGA',
        'JENIS',
        'CATATAN',
        'STS',
    ];

    protected $casts = [
        'PROSES_KELEBIHAN_ID' => 'integer',
        'KELEBIHAN_BARANG_ITEM_ID' => 'integer',
        'ID_BARANG' => 'integer',
        'QTY' => 'integer',
        'HARGA_JUAL' => 'integer',
        'TOTAL_HARGA' => 'integer',
        'STS' => 'integer',
    ];

    public function process(): BelongsTo
    {
        return $this->belongsTo(KelebihanBarangProcess::class, 'PROSES_KELEBIHAN_ID');
    }

    public function sourceItem(): BelongsTo
    {
        return $this->belongsTo(KelebihanBarangItem::class, 'KELEBIHAN_BARANG_ITEM_ID');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'ID_BARANG');
    }
}
