<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturBarangItem extends Model
{
    protected $fillable = [
        'retur_barang_id',
        'penjualan_sales_item_id',
        'source_item_index',
        'barang_id',
        'nama_barang',
        'qty_dijual',
        'qty_retur',
        'qty_sisa',
        'jenis',
        'nama_satuan',
        'harga_satuan',
        'nilai_retur',
        'kondisi',
        'alasan',
        'info_barang',
    ];

    protected $casts = [
        'qty_dijual' => 'integer',
        'qty_retur' => 'integer',
        'qty_sisa' => 'integer',
        'harga_satuan' => 'integer',
        'nilai_retur' => 'integer',
        'info_barang' => 'array',
    ];

    public function returBarang()
    {
        return $this->belongsTo(ReturBarang::class);
    }

    public function penjualanSalesItem()
    {
        return $this->belongsTo(PenjualanSalesItem::class);
    }

    public function barang()
    {
        return $this->belongsTo(Barang::class);
    }

    public function stock()
    {
        return $this->hasOne(ReturStock::class);
    }

    public function potongNotaItems()
    {
        return $this->hasMany(PotongNotaItem::class);
    }
}
