<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenjualanSalesBonus extends Model
{
    protected $table = 'penjualan_sales_bonuses';

    protected $fillable = [
        'penjualan_sales_id',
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
        'info_barang' => 'array',
    ];

    public function penjualanSales()
    {
        return $this->belongsTo(PenjualanSales::class);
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
