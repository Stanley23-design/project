<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TblBarangkeluarItem extends Model
{
    protected $table = 'tbl_keranjangbarangkeluar';

    protected $fillable = [
        'BARANG_KELUAR_ID',
        'KD_NOTA_K',
        'ID_BARANG',
        'QTY',
        'SISA_QTY',
        'PHYSICAL_QTY',
        'JENIS',
        'NAMA_SATUAN',
        'INFO_BARANG',
        'RETURNED_AT',
    ];

    protected $casts = [
        'QTY' => 'integer',
        'SISA_QTY' => 'integer',
        'PHYSICAL_QTY' => 'integer',
        'INFO_BARANG' => 'array',
        'RETURNED_AT' => 'datetime',
    ];

    public function barangKeluar()
    {
        return $this->belongsTo(TblBarangkeluar::class, 'BARANG_KELUAR_ID');
    }

    public function barang()
    {
        return $this->belongsTo(Barang::class, 'ID_BARANG');
    }

    public function penjualanSalesItems()
    {
        return $this->hasMany(PenjualanSalesItem::class, 'barang_keluar_item_id');
    }

    public function penjualanSalesBonuses()
    {
        return $this->hasMany(PenjualanSalesBonus::class, 'barang_keluar_item_id');
    }

    public function kekuranganBarangItem()
    {
        return $this->hasOne(KekuranganBarangItem::class, 'barang_keluar_item_id');
    }
}
