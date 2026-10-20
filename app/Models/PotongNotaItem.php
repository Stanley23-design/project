<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PotongNotaItem extends Model
{
    protected $fillable = [
        'potong_nota_id',
        'retur_barang_item_id',
        'retur_barang_process_item_id',
        'barang_id',
        'nama_barang',
        'qty',
        'jenis',
        'nama_satuan',
        'unit_amount',
        'total_amount',
    ];

    protected $casts = [
        'qty' => 'integer',
        'unit_amount' => 'integer',
        'total_amount' => 'integer',
    ];

    public function potongNota()
    {
        return $this->belongsTo(PotongNota::class);
    }

    public function returItem()
    {
        return $this->belongsTo(ReturBarangItem::class, 'retur_barang_item_id');
    }

    public function returProcessItem()
    {
        return $this->belongsTo(ReturBarangProcessItem::class, 'retur_barang_process_item_id');
    }
}
