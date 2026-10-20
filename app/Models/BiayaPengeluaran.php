<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BiayaPengeluaran extends Model
{
    public const STATUS_OFFICE = 'kebutuhan_kantor';

    public const STATUS_VEHICLE = 'kebutuhan_mobil';

    protected $table = 'tbl_biayapengeluaran';

    protected $fillable = [
        'KD_NOTA_BK',
        'ID_ADMIN',
        'NAMA_ADMIN',
        'STATUS_PENGELUARAN',
        'CATATAN',
        'TGL_TRANSAKSI',
        'WKT_TRANSAKSI',
        'TOTAL_BAYAR',
    ];

    protected $casts = [
        'TGL_TRANSAKSI' => 'date',
        'TOTAL_BAYAR' => 'integer',
    ];

    public function items()
    {
        return $this->hasMany(BiayaPengeluaranItem::class, 'BIAYA_KELUAR_ID');
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'ID_ADMIN');
    }

    public static function statusOptions(): array
    {
        return [
            self::STATUS_OFFICE => 'Kebutuhan Kantor',
            self::STATUS_VEHICLE => 'Kebutuhan Mobil',
        ];
    }

    public function getStatusLabelAttribute(): string
    {
        return self::statusOptions()[$this->STATUS_PENGELUARAN] ?? 'Belum Ditentukan';
    }
}
