<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturStock extends Model
{
    protected $fillable = [
        'retur_barang_item_id',
        'barang_id',
        'kode_retur',
        'nama_barang',
        'jenis',
        'nama_satuan',
        'qty_diterima',
        'qty_sisa',
    ];

    protected $casts = [
        'qty_diterima' => 'integer',
        'qty_sisa' => 'integer',
    ];

    public function returItem()
    {
        return $this->belongsTo(ReturBarangItem::class, 'retur_barang_item_id');
    }

    public function barang()
    {
        return $this->belongsTo(Barang::class);
    }

    public function processItems()
    {
        return $this->hasMany(ReturBarangProcessItem::class);
    }
}
