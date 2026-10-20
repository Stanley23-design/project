<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenjualanSalesItemBonus extends Model
{
    protected $table = 'penjualan_sales_item_bonuses';

    protected $fillable = [
        'penjualan_sales_item_id',
        'barang_keluar_item_id',
        'barang_id',
        'qty',
        'jenis',
        'nama_satuan',
        'harga_snapshot',
        'total_nilai',
        'info_barang',
    ];

    protected $casts = [
        'qty' => 'integer',
        'harga_snapshot' => 'integer',
        'total_nilai' => 'integer',
        'info_barang' => 'array',
    ];

    public function penjualanSalesItem()
    {
        return $this->belongsTo(PenjualanSalesItem::class);
    }

    public function barangKeluarItem()
    {
        return $this->belongsTo(TblBarangkeluarItem::class);
    }

    public function barang()
    {
        return $this->belongsTo(Barang::class);
    }
}
