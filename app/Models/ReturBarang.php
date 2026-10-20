<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturBarang extends Model
{
    public const SOURCE_KANTOR = 'kantor';
    public const SOURCE_SALES = 'sales';
    public const SOURCE_DISTRIBUTOR = 'distributor';
    public const SOURCE_MAIN_STOCK = 'main_stock';

    public const STATUS_RECEIVED = 'received';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'kode_retur',
        'source_type',
        'penjualan_kantor_id',
        'penjualan_sales_id',
        'barang_keluar_id',
        'outlet_id',
        'user_id',
        'nama_user',
        'tanggal_retur',
        'metode_finansial',
        'status_finansial',
        'nilai_potong_nota',
        'status',
        'catatan',
        'info_source',
    ];

    protected $casts = [
        'tanggal_retur' => 'datetime',
        'nilai_potong_nota' => 'integer',
        'info_source' => 'array',
    ];

    public function penjualanKantor()
    {
        return $this->belongsTo(PenjualanKantor::class);
    }

    public function penjualanSales()
    {
        return $this->belongsTo(PenjualanSales::class);
    }

    public function barangKeluar()
    {
        return $this->belongsTo(TblBarangkeluar::class, 'barang_keluar_id');
    }

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(ReturBarangItem::class);
    }

    public function stocks()
    {
        return $this->hasManyThrough(
            ReturStock::class,
            ReturBarangItem::class,
            'retur_barang_id',
            'retur_barang_item_id'
        );
    }

    public function processes()
    {
        return $this->hasMany(ReturBarangProcess::class);
    }

    public function potongNotas()
    {
        return $this->hasMany(PotongNota::class);
    }

    public function getSourceCodeAttribute(): string
    {
        return (string) ($this->info_source['kode'] ?? '-');
    }

    public function getRemainingQtyAttribute(): int
    {
        if ($this->relationLoaded('stocks')) {
            return (int) $this->stocks->sum('qty_sisa');
        }

        return (int) $this->stocks()->sum('qty_sisa');
    }
}
