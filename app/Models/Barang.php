<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Barang extends Model
{
    use HasFactory;

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }

    protected $fillable = [
        'nama_barang',
        'id_satuan',
        'qtystok',
        'stok_sub',
        'stok_super_sub',
        'harga_modal',
        'harga_jual_dus',
        'harga_jual_pack',
        'harga_jual_pcs',
        'grand_total',
    ];

    public function satuan()
    {
        return $this->belongsTo(Satuan::class, 'id_satuan');
    }

    public function barangKeluarItems()
    {
        return $this->hasMany(TblBarangkeluarItem::class, 'ID_BARANG');
    }

    public function sellingPriceForUnit(string $unit): int
    {
        return match (strtolower($unit)) {
            'dus' => (int) ($this->harga_jual_dus ?? 0),
            'pack' => (int) ($this->harga_jual_pack ?? 0),
            'pcs' => (int) ($this->harga_jual_pcs ?? 0),
            default => 0,
        };
    }

    public function modalTotalForUnit(string $unit, int $quantity): int
    {
        $unitsPerDus = match (strtolower($unit)) {
            'dus' => 1,
            'pack' => (int) ($this->satuan?->pack ?? 0),
            'pcs' => (int) ($this->satuan?->pcs ?? 0),
            default => 0,
        };

        if ($unitsPerDus <= 0 || $quantity <= 0) {
            return 0;
        }

        return (int) round(
            ((int) ($this->harga_modal ?? 0) * $quantity) / $unitsPerDus,
            0,
            PHP_ROUND_HALF_UP,
        );
    }

    /**
     * Derive lower-unit selling prices from the price of one Dus.
     *
     * Unit prices are rounded to the nearest hundred using half-up rounding
     * (for example, 12,550 becomes 12,600 and 12,549 becomes 12,500).
     */
    public static function unitSalePricesFromDus(
        int $hargaJualDus,
        ?Satuan $satuan,
        ?int $packFallback = null,
        ?int $pcsFallback = null,
    ): array {
        $roundToHundred = static fn (float $price): int => (int) (
            round($price / 100, 0, PHP_ROUND_HALF_UP) * 100
        );

        $packPerDus = (int) ($satuan?->pack ?? 0);
        $pcsPerDus = (int) ($satuan?->pcs ?? 0);

        return [
            'harga_jual_dus' => $hargaJualDus,
            'harga_jual_pack' => $packPerDus > 0
                ? $roundToHundred($hargaJualDus / $packPerDus)
                : (int) ($packFallback ?? 0),
            'harga_jual_pcs' => $pcsPerDus > 0
                ? $roundToHundred($hargaJualDus / $pcsPerDus)
                : (int) ($pcsFallback ?? 0),
        ];
    }

    /**
     * Fold complete lower-unit quantities into the Dus stock column.
     *
     * Satuan stores cumulative quantities per Dus (for example, 12 packs
     * and 144 pcs per Dus). Any incomplete Dus remains represented as Pack
     * and Pcs so no stock is lost.
     */
    public function normalizeStockToDus(): void
    {
        $packPerDus = (int) ($this->satuan?->pack ?? 0);
        $pcsPerDus = (int) ($this->satuan?->pcs ?? 0);

        if ($packPerDus <= 0 || $pcsPerDus <= 0 || $pcsPerDus % $packPerDus !== 0) {
            return;
        }

        $pcsPerPack = intdiv($pcsPerDus, $packPerDus);
        if ($pcsPerPack <= 0) {
            return;
        }

        $pcs = max(0, (int) ($this->stok_super_sub ?? 0));
        $pack = max(0, (int) ($this->stok_sub ?? 0));
        $totalPackEquivalent = $pack + intdiv($pcs, $pcsPerPack);
        $dusFromLowerUnits = intdiv($totalPackEquivalent, $packPerDus);

        if ($dusFromLowerUnits <= 0) {
            return;
        }

        $packsRequired = $dusFromLowerUnits * $packPerDus;
        $packsUsed = min($pack, $packsRequired);
        $pcsUsed = ($packsRequired - $packsUsed) * $pcsPerPack;

        $this->qtystok = max(0, (int) ($this->qtystok ?? 0)) + $dusFromLowerUnits;
        $this->stok_sub = $pack - $packsUsed;
        $this->stok_super_sub = $pcs - $pcsUsed;
    }

}
