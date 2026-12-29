<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TblBarangkeluar extends Model
{
    public const STATUS_BELUM_CLOSING = 0;

    public const STATUS_SUDAH_CLOSING = 1;

    public const STATUS_DIBATALKAN = 2;

    protected $table = 'tbl_barangkeluar';

    protected $fillable = [
        'NO_NOTA_K',
        'KD_NOTA_K',
        'KD_NOTA_PS',
        'ID_WILAYAH',
        'ID_ADMIN',
        'ID_SUPIR',
        'ID_SALES',
        'ID_HELPER',
        'CATATAN',
        'UANG_TITIPAN',
        'NO_PLAT',
        'CLOSING',
        'INFO_BARANGKELUAR',
        'BIAYA_OPERASIONAL',
        'SISA_STOK',
        'TGL_TRANSAKSI',
        'WKT_TRANSAKSI',
        'CLOSED_AT',
        'CLOSED_BY',
        'CANCELLED_AT',
        'CANCELLED_BY',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'NO_NOTA_K' => 'integer',
        'CLOSING' => 'integer',
        'INFO_BARANGKELUAR' => 'array',
        'BIAYA_OPERASIONAL' => 'array',
        'SISA_STOK' => 'array',
        'TGL_TRANSAKSI' => 'date',
        'CLOSED_AT' => 'datetime',
        'CANCELLED_AT' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(TblBarangkeluarItem::class, 'BARANG_KELUAR_ID');
    }

    public function penjualanSales()
    {
        return $this->hasMany(PenjualanSales::class, 'barang_keluar_id');
    }

    public function kekuranganBarang()
    {
        return $this->hasOne(KekuranganBarang::class, 'barang_keluar_id');
    }

    public function kekuranganBarangs()
    {
        return $this->hasMany(KekuranganBarang::class, 'barang_keluar_id');
    }

    public function kelebihanBarangs()
    {
        return $this->hasMany(TblKelebihanbarang::class, 'KD_NOTA_K', 'KD_NOTA_K');
    }

    public function returBarangs()
    {
        return $this->hasMany(ReturBarang::class, 'barang_keluar_id');
    }

    public function operationalExpenseEntries()
    {
        return $this->hasMany(OperationalExpenseEntry::class, 'barang_keluar_id');
    }

    public function wilayah()
    {
        return $this->belongsTo(Wilayah::class, 'ID_WILAYAH');
    }

    public function supir()
    {
        return $this->belongsTo(Karyawan::class, 'ID_SUPIR');
    }

    public function sales()
    {
        return $this->belongsTo(Karyawan::class, 'ID_SALES');
    }

    public function helper()
    {
        return $this->belongsTo(Karyawan::class, 'ID_HELPER');
    }

    public function getTotalBiayaOperasionalAttribute(): int
    {
        return (int) collect($this->BIAYA_OPERASIONAL ?? [])
            ->sum(fn (array $item) => (int) ($item['harga'] ?? 0));
    }
}
