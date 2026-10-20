<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenjualanSalesItem extends Model
{
    protected $table = 'penjualan_sales_items';

    protected $fillable = [
        'penjualan_sales_id',
        'barang_keluar_item_id',
        'barang_id',
        'qty',
        'jenis',
        'nama_satuan',
        'harga_jual',
        'disc_rp',
        'disc_1',
        'disc_2',
        'nilai_disc_rp',
        'nilai_disc_1',
        'nilai_disc_2',
        'total_harga',
        'info_barang',
    ];

    protected $casts = [
        'disc_1' => 'decimal:2',
        'disc_2' => 'decimal:2',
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

    public function itemBonuses()
    {
        return $this->hasMany(PenjualanSalesItemBonus::class);
    }
}
