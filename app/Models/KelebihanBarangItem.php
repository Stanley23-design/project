<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KelebihanBarangItem extends Model
{
    protected $table = 'tbl_keranjang_kelebihanbarang';

    protected $fillable = [
        'KELEBIHAN_BARANG_ID',
        'BARANG_KELUAR_ITEM_ID',
        'KD_NOTA_KB',
        'KD_NOTA_K',
        'ID_BARANG',
        'QTY',
        'JENIS',
        'NAMA_SATUAN',
        'INFO_BARANG',
    ];

    protected $casts = [
        'KELEBIHAN_BARANG_ID' => 'integer',
        'BARANG_KELUAR_ITEM_ID' => 'integer',
        'ID_BARANG' => 'integer',
        'QTY' => 'integer',
        'INFO_BARANG' => 'array',
    ];

    public function header(): BelongsTo
    {
        return $this->belongsTo(TblKelebihanbarang::class, 'KELEBIHAN_BARANG_ID');
    }

    public function routeItem(): BelongsTo
    {
        return $this->belongsTo(TblBarangkeluarItem::class, 'BARANG_KELUAR_ITEM_ID');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'ID_BARANG');
    }

    public function processItems(): HasMany
    {
        return $this->hasMany(KelebihanBarangProcessItem::class, 'KELEBIHAN_BARANG_ITEM_ID');
    }

    public function remainingQuantity(): int
    {
        if (array_key_exists('active_processed_qty', $this->getAttributes())) {
            return max(0, (int) $this->QTY - (int) $this->active_processed_qty);
        }
        $consumed = $this->processItems()
            ->where('STS', 1)
            ->whereHas('process', fn ($query) => $query->where('STS_BATAL', false))
            ->sum('QTY');

        return max(0, (int) $this->QTY - (int) $consumed);
    }

    public function scopeWithProcessedQuantity($query)
    {
        return $query->withSum(['processItems as active_processed_qty' => fn ($items) => $items
            ->where('STS', 1)->whereHas('process', fn ($process) => $process->where('STS_BATAL', false))], 'QTY');
    }

    public function getNamaBarangAttribute(): string
    {
        return $this->barang?->nama_barang ?? ($this->INFO_BARANG['nama_barang'] ?? '-');
    }
}
