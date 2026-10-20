<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenjualanSalesReturItem extends Model
{
    protected $table = 'penjualan_sales_retur_items';

    protected $fillable = [
        'penjualan_sales_id',
        'retur_barang_process_item_id',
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
        'qty' => 'integer',
        'harga_jual' => 'integer',
        'disc_rp' => 'integer',
        'disc_1' => 'decimal:2',
        'disc_2' => 'decimal:2',
        'nilai_disc_rp' => 'integer',
        'nilai_disc_1' => 'integer',
        'nilai_disc_2' => 'integer',
        'total_harga' => 'integer',
        'info_barang' => 'array',
    ];

    public function penjualanSales()
    {
        return $this->belongsTo(PenjualanSales::class);
    }

    public function returProcessItem()
    {
        return $this->belongsTo(
            ReturBarangProcessItem::class,
            'retur_barang_process_item_id'
        );
    }

    public function barang()
    {
        return $this->belongsTo(Barang::class);
    }
}
