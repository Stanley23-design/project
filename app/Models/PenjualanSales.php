<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenjualanSales extends Model
{
    protected $table = 'penjualan_sales';

    protected $fillable = [
        'kd_nota_p',
        'barang_keluar_id',
        'kd_nota_k',
        'kd_nota_ps',
        'outlet_id',
        'user_id',
        'nama_user',
        'wilayah_id',
        'supir_id',
        'sales_id',
        'helper_id',
        'jenis_pembayaran_id',
        'tanggal_penjualan',
        'subtotal',
        'diskon_potongan',
        'ppn',
        'nilai_ppn',
        'total_bayar',
        'intensif',
        'insentif_enabled',
        'insentif_rate',
        'tgl_cairkredit',
        'tgl_cairgiro',
        'tgl_lunas',
        'sts_lunas',
        'sts_batal',
        'sts_hold',
        'sts_pajak',
        'sts_kirim',
        'keterangan',
        'info_penjualan',
        'cancelled_at',
        'cancelled_by',
    ];

    protected $casts = [
        'tanggal_penjualan' => 'datetime',
        'ppn' => 'decimal:2',
        'intensif' => 'decimal:2',
        'insentif_enabled' => 'boolean',
        'insentif_rate' => 'decimal:4',
        'tgl_cairkredit' => 'date',
        'tgl_cairgiro' => 'date',
        'tgl_lunas' => 'datetime',
        'sts_lunas' => 'boolean',
        'sts_batal' => 'boolean',
        'sts_hold' => 'boolean',
        'sts_pajak' => 'boolean',
        'info_penjualan' => 'array',
        'cancelled_at' => 'datetime',
    ];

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

    public function wilayah()
    {
        return $this->belongsTo(Wilayah::class);
    }

    public function supir()
    {
        return $this->belongsTo(Karyawan::class, 'supir_id');
    }

    public function sales()
    {
        return $this->belongsTo(Karyawan::class, 'sales_id');
    }

    public function helper()
    {
        return $this->belongsTo(Karyawan::class, 'helper_id');
    }

    public function jenisPembayaran()
    {
        return $this->belongsTo(JenisPembayaran::class);
    }

    public function financialBalance()
    {
        return $this->hasOne(FinancialBalance::class, 'source_id')
            ->where('account_type', FinancialBalance::TYPE_RECEIVABLE)
            ->where('source_type', FinancialBalance::SOURCE_ROUTE_SALE);
    }

    public function items()
    {
        return $this->hasMany(PenjualanSalesItem::class);
    }

    public function bonuses()
    {
        return $this->hasMany(PenjualanSalesBonus::class);
    }

    public function itemBonuses()
    {
        return $this->hasManyThrough(
            PenjualanSalesItemBonus::class,
            PenjualanSalesItem::class,
            'penjualan_sales_id',
            'penjualan_sales_item_id'
        );
    }

    public function returItems()
    {
        return $this->hasMany(PenjualanSalesReturItem::class);
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function returBarangs()
    {
        return $this->hasMany(ReturBarang::class, 'penjualan_sales_id');
    }

    public function incentiveEarnings()
    {
        return $this->hasMany(SalesIncentiveEarning::class);
    }
}
