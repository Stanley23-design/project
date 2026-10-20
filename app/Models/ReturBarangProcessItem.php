<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturBarangProcessItem extends Model
{
    protected $fillable = [
        'retur_barang_process_id',
        'retur_stock_id',
        'barang_id',
        'nama_barang',
        'qty',
        'qty_terjual',
        'qty_dikembalikan',
        'jenis',
        'nama_satuan',
        'harga_satuan',
        'total_nilai',
        'info_barang',
    ];

    protected $casts = [
        'qty' => 'integer',
        'qty_terjual' => 'integer',
        'qty_dikembalikan' => 'integer',
        'harga_satuan' => 'integer',
        'total_nilai' => 'integer',
        'info_barang' => 'array',
    ];

    public function process()
    {
        return $this->belongsTo(ReturBarangProcess::class, 'retur_barang_process_id');
    }

    public function stock()
    {
        return $this->belongsTo(ReturStock::class, 'retur_stock_id');
    }

    public function barang()
    {
        return $this->belongsTo(Barang::class);
    }

    public function potongNotaItems()
    {
        return $this->hasMany(PotongNotaItem::class);
    }

    public function penjualanSalesReturItems()
    {
        return $this->hasMany(
            PenjualanSalesReturItem::class,
            'retur_barang_process_item_id'
        );
    }
}
