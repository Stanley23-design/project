<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KekuranganBarangItem extends Model
{
    protected $fillable = [
        'kekurangan_barang_id',
        'barang_keluar_item_id',
        'barang_id',
        'expected_qty',
        'physical_qty',
        'shortage_qty',
        'resolved_qty',
        'jenis',
        'nama_satuan',
        'info_barang',
    ];

    protected $casts = [
        'expected_qty' => 'integer',
        'physical_qty' => 'integer',
        'shortage_qty' => 'integer',
        'resolved_qty' => 'integer',
        'info_barang' => 'array',
    ];

    public function kekuranganBarang()
    {
        return $this->belongsTo(KekuranganBarang::class);
    }

    public function barangKeluarItem()
    {
        return $this->belongsTo(TblBarangkeluarItem::class, 'barang_keluar_item_id');
    }

    public function barang()
    {
        return $this->belongsTo(Barang::class);
    }

    public function resolutions()
    {
        return $this->hasMany(KekuranganBarangResolution::class, 'item_id');
    }

    public function remainingQuantity(): int
    {
        return max(0, (int) $this->shortage_qty - (int) $this->resolved_qty);
    }

    /**
     * Return the selling price that must be used when charging a sales person
     * for this missing item. New shortage records keep the price snapshot from
     * the original Barang Keluar line; older records fall back to the unit
     * price currently stored on the master item.
     */
    public function sellingPriceForCharge(): int
    {
        $savedPrice = data_get($this->info_barang, 'harga_jual');
        if (is_numeric($savedPrice)) {
            return max(0, (int) $savedPrice);
        }

        if ($this->relationLoaded('barangKeluarItem')) {
            $linePrice = data_get($this->barangKeluarItem?->INFO_BARANG, 'harga_jual');
            if (is_numeric($linePrice)) {
                return max(0, (int) $linePrice);
            }
        }

        return max(0, (int) ($this->barang?->sellingPriceForUnit((string) $this->jenis) ?? 0));
    }
}
