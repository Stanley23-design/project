<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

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

    public function unitOptions(): array
    {
        return $this->satuan?->unitOptions() ?? [
            'dus' => ['label' => 'Dus', 'quantity' => 1],
            'pack' => ['label' => 'Pack', 'quantity' => null],
            'pcs' => ['label' => 'Pcs', 'quantity' => null],
        ];
    }

    public function requireSelectableUnit(string $unit, string $field): void
    {
        if (!isset($this->unitOptions()[strtolower($unit)])) {
            throw ValidationException::withMessages([$field => 'Satuan tidak tersedia untuk barang ini.']);
        }
    }

    public function setLockedUnitConfiguration(\Illuminate\Support\Collection $configurations, string $field): void
    {
        if ($this->id_satuan !== null && !$configurations->has($this->id_satuan)) {
            throw ValidationException::withMessages([$field => 'Satuan barang berubah. Muat ulang formulir dan coba lagi.']);
        }
        $this->setRelation('satuan', $configurations->get($this->id_satuan));
    }

    public function unitLabelForTransaction(string $unit): string
    {
        $unit = strtolower($unit);
        return $this->satuan?->custom_units
            ? ($this->unitOptions()[$unit]['label'] ?? strtoupper($unit))
            : strtoupper($unit);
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

        if ($this->satuan?->custom_units) {
            $availableUnits = $this->satuan->unitOptions();
            if ($packPerDus > 0 && $pcsPerDus <= 0 && !isset($availableUnits['pcs'])) {
                $packs = max(0, (int) ($this->stok_sub ?? 0));
                $whole = intdiv($packs, $packPerDus);
                if ($whole > 0) {
                    $this->qtystok = max(0, (int) ($this->qtystok ?? 0)) + $whole;
                    $this->stok_sub = $packs % $packPerDus;
                }
                return;
            }
            if ($pcsPerDus > 0 && $packPerDus <= 0 && !isset($availableUnits['pack'])) {
                $pieces = max(0, (int) ($this->stok_super_sub ?? 0));
                $whole = intdiv($pieces, $pcsPerDus);
                if ($whole > 0) {
                    $this->qtystok = max(0, (int) ($this->qtystok ?? 0)) + $whole;
                    $this->stok_super_sub = $pieces % $pcsPerDus;
                }
                return;
            }
        }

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

    public function normalizeCustomTwoUnitStock(): void
    {
        if (!config('features.custom_units', false) || !$this->satuan?->custom_units) {
            return;
        }
        $options = $this->satuan->unitOptions();
        if ((isset($options['pack']) && !isset($options['pcs'])) || (isset($options['pcs']) && !isset($options['pack']))) {
            $this->normalizeStockToDus();
        }
    }

    public function restoreCustomUnitForReversal(string $unit, int $quantity): void
    {
        if (!config('features.custom_units', false) || !$this->satuan?->custom_units || $quantity <= 0) {
            return;
        }
        $options = $this->satuan->unitOptions();
        $unit = strtolower($unit);
        $column = null;
        $factor = 0;
        if ($unit === 'pack' && isset($options['pack']) && !isset($options['pcs'])) {
            $column = 'stok_sub';
            $factor = (int) ($this->satuan->pack ?? 0);
        } elseif ($unit === 'pcs' && isset($options['pcs']) && !isset($options['pack'])) {
            $column = 'stok_super_sub';
            $factor = (int) ($this->satuan->pcs ?? 0);
        }
        if ($column === null || $factor <= 0) {
            return;
        }
        $available = (int) ($this->{$column} ?? 0);
        $missing = $quantity - $available;
        if ($missing <= 0) {
            return;
        }
        $whole = intdiv($missing + $factor - 1, $factor);
        if ((int) ($this->qtystok ?? 0) < $whole) {
            return;
        }
        $this->qtystok = (int) $this->qtystok - $whole;
        $this->{$column} = $available + ($whole * $factor);
    }

}
