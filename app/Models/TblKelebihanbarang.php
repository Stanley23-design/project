<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TblKelebihanbarang extends Model
{
    public const STATUS_PENDING = 0;

    public const STATUS_RETURNED = 1;

    protected $table = 'tbl_kelebihanbarang';

    protected $fillable = [
        'BARANG_KELUAR_ID',
        'KD_NOTA_KB',
        'KD_NOTA_K',
        'ID_ADMIN',
        'TGL_TRANSAKSI',
        'WKT_TRANSAKSI',
        'TGL_KEMBALI',
        'STS',
        'STS_BATAL',
        'CATATAN',
        'CANCELLED_AT',
        'CANCELLED_BY',
        'INFO_KELEBIHANBARANG',
    ];

    protected $casts = [
        'BARANG_KELUAR_ID' => 'integer',
        'TGL_TRANSAKSI' => 'date',
        'TGL_KEMBALI' => 'datetime',
        'STS' => 'integer',
        'STS_BATAL' => 'boolean',
        'CANCELLED_AT' => 'datetime',
        'INFO_KELEBIHANBARANG' => 'array',
    ];

    public function barangKeluar(): BelongsTo
    {
        return $this->belongsTo(TblBarangkeluar::class, 'KD_NOTA_K', 'KD_NOTA_K');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ID_ADMIN');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'CANCELLED_BY');
    }

    public function items(): HasMany
    {
        return $this->hasMany(KelebihanBarangItem::class, 'KELEBIHAN_BARANG_ID');
    }

    public function processes(): HasMany
    {
        return $this->hasMany(KelebihanBarangProcess::class, 'KELEBIHAN_BARANG_ID');
    }

    public function isPending(): bool
    {
        return ! $this->STS_BATAL && (int) $this->STS === self::STATUS_PENDING;
    }

    public function isReturned(): bool
    {
        return ! $this->STS_BATAL && (int) $this->STS === self::STATUS_RETURNED;
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->STS_BATAL) {
            return 'Dibatalkan';
        }

        return $this->isReturned() ? 'Selesai Diproses' : 'Menunggu Proses';
    }

    public function getStatusBadgeAttribute(): string
    {
        if ($this->STS_BATAL) {
            return 'bg-danger';
        }

        return $this->isReturned() ? 'bg-success' : 'bg-warning text-dark';
    }
}
