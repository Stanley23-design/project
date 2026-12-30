<?php

namespace App\Services;

use App\Models\Barang;

/** Cost and conversion known at the time an item is added to a sale. */
class SaleCostSnapshot
{
    public function capture(?Barang $barang, string $unit): array
    {
        if (!$barang || $barang->harga_modal === null) return [];
        $unit = strtolower($unit ?: 'dus');
        $factor = match ($unit) {
            'dus' => 1,
            'pack' => (int) ($barang->satuan?->pack ?? 0),
            'pcs' => (int) ($barang->satuan?->pcs ?? 0),
            default => 0,
        };
        return ['harga_modal_snapshot' => (int) $barang->harga_modal, 'modal_unit_factor_snapshot' => $factor,
            'modal_pack_factor_snapshot' => (int) ($barang->satuan?->pack ?? 0), 'modal_pcs_factor_snapshot' => (int) ($barang->satuan?->pcs ?? 0)];
    }

    public function preserveOrCapture(?array $previous, ?Barang $barang, string $unit, string $previousUnit): array
    {
        if ($previous === null) return $this->capture($barang, $unit);
        if (!array_key_exists('harga_modal_snapshot', $previous)) return [];
        $saved = array_intersect_key($previous, array_flip(['harga_modal_snapshot', 'modal_unit_factor_snapshot', 'modal_pack_factor_snapshot', 'modal_pcs_factor_snapshot']));
        if (strtolower($unit) !== strtolower($previousUnit)) {
            $saved['modal_unit_factor_snapshot'] = match (strtolower($unit)) {
                'dus' => 1,
                'pack' => $saved['modal_pack_factor_snapshot'] ?? 0,
                'pcs' => $saved['modal_pcs_factor_snapshot'] ?? 0,
                default => 0,
            };
        }
        return $saved;
    }

    public function captureBonus(?Barang $barang, string $unit): array
    {
        $snapshot = $this->capture($barang, $unit);
        if (!$snapshot) return [];
        $snapshot['profit_modal_snapshot'] = $snapshot['harga_modal_snapshot'];
        unset($snapshot['harga_modal_snapshot']);
        return $snapshot;
    }

    public function preserveOrCaptureBonus(?array $previous, ?Barang $barang, string $unit, string $previousUnit): array
    {
        if ($previous === null) return $this->captureBonus($barang, $unit);
        if (!array_key_exists('profit_modal_snapshot', $previous)) return [];
        $saved = $previous;
        $saved['harga_modal_snapshot'] = $previous['profit_modal_snapshot'];
        $result = $this->preserveOrCapture($saved, $barang, $unit, $previousUnit);
        $result['profit_modal_snapshot'] = $result['harga_modal_snapshot'];
        unset($result['harga_modal_snapshot']);
        return $result;
    }
}
