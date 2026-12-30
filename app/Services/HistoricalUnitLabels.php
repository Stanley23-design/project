<?php

namespace App\Services;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Keeps invoice unit labels independent from subsequent master-data edits. */
class HistoricalUnitLabels
{
    private array $remaining = [];

    public function __construct(array $rows)
    {
        foreach ($rows as $row) {
            $unit = Str::lower($row['jenis'] ?? $row['satuan'] ?? '');
            $key = ((int) ($row['barang_id'] ?? 0)).':'.$unit;
            $this->remaining[$key][] = ($row['custom_unit_snapshot'] ?? null) === 'custom-v1'
                ? ($row['nama_satuan'] ?? strtoupper($unit))
                : strtoupper($unit);
        }
    }

    public function label($barang, string $unit, string $field): string
    {
        $unit = Str::lower($unit);
        $key = ((int) $barang->id).':'.$unit;
        $labels = $this->remaining[$key] ?? [];
        if ($labels !== []) {
            if (count(array_unique($labels)) > 1) {
                throw ValidationException::withMessages([$field => 'Nama satuan lama tidak dapat dipastikan. Periksa detail transaksi sebelum mengubahnya.']);
            }
            $label = array_shift($labels);
            $this->remaining[$key] = $labels;
            return $label;
        }

        $barang->requireSelectableUnit($unit, $field);
        return $barang->unitLabelForTransaction($unit);
    }
}
