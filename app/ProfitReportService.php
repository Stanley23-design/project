<?php

namespace App;

use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\Barang;
use App\Support\DiscountCalculator;
use Illuminate\Support\Collection;

class ProfitReportService
{
    /** Calculate the portion of an invoice for which item costs are available. */
    public function partialOffice(PenjualanKantor $sale, Collection $products, ?Collection $estimates = null): array
    {
        $items = collect($sale->items ?? []);
        $estimated = false;
        $incomplete = false;
        $included = $items->filter(function (array $item) use ($products, $sale, $estimates, &$estimated, &$incomplete) {
            $bad = false;
            $product = $this->officeProduct($item, $products);
            [$modal, $factor, $isEstimate] = $this->resolveEstimate($item['harga_modal_snapshot'] ?? $item['harga_modal'] ?? null, $item['modal_unit_factor_snapshot'] ?? null, $product, $sale->tanggal_penjualan, (string) ($item['jenis'] ?? 'dus'), $estimates);
            $estimated = $estimated || $isEstimate;
            $this->unitCost($modal, $product, (string) ($item['jenis'] ?? 'dus'), (int) ($item['qty'] ?? 0), $estimated, $bad, $factor);
            if ($bad) $incomplete = true;
            return !$bad;
        });
        $gross = fn ($line) => (int) ($line['harga_jual'] ?? 0) * (int) ($line['qty'] ?? 0);
        $net = fn ($line) => $gross($line) - $this->itemDiscountValue($line);
        $allNet = max(0, $items->sum($net));
        $keptNet = max(0, $included->sum($net));
        $ratio = $allNet > 0 ? min(1, $keptNet / $allNet) : ($included->count() === $items->count() ? 1 : 0);
        $discount = min($allNet, max(0, (int) ($sale->tblPenjualankantor?->diskon_potongan ?? 0)));
        $modal = 0;
        $itemBonus = 0;
        foreach ($included as $item) {
            $product = $this->officeProduct($item, $products);
            [$itemModal, $factor, $isEstimate] = $this->resolveEstimate($item['harga_modal_snapshot'] ?? $item['harga_modal'] ?? null, $item['modal_unit_factor_snapshot'] ?? null, $product, $sale->tanggal_penjualan, (string) ($item['jenis'] ?? 'dus'), $estimates);
            $estimated = $estimated || $isEstimate;
            $modal += $this->unitCost($itemModal, $product, (string) ($item['jenis'] ?? 'dus'), (int) ($item['qty'] ?? 0), $estimated, $incomplete, $factor);
            foreach ($item['bonus'] ?? [] as $bonus) $itemBonus += $this->bonusValue($bonus, $products->get((int) ($bonus['barang_id'] ?? 0)), $estimated, $incomplete, $sale->tanggal_penjualan, $estimates);
        }
        $notaBonus = 0;
        foreach ($sale->tblPenjualankantor?->bonus ?? [] as $bonus) $notaBonus += $this->bonusValue($bonus, $products->get((int) ($bonus['barang_id'] ?? 0)), $estimated, $incomplete, $sale->tanggal_penjualan, $estimates);
        return $this->result('Penjualan Kantor', $sale->kd_nota_beli, $sale->tanggal_penjualan, $sale->outlet?->nama_outlet,
            $included->sum($gross), $modal, $itemBonus + (int) round($notaBonus * $ratio),
            $included->sum(fn ($item) => $this->itemDiscountValue($item)) + (int) round($discount * $ratio), $estimated, $incomplete)
            + ['has_calculable_items' => $included->isNotEmpty()];
    }

    public function partialSales(PenjualanSales $sale, ?Collection $estimates = null): array
    {
        $lines = collect($sale->items ?? [])->concat($sale->returItems ?? []);
        $estimated = false;
        $incomplete = false;
        $included = $lines->filter(function ($item) use ($sale, $estimates, &$estimated, &$incomplete) {
            $bad = false;
            [$modal, $factor, $isEstimate] = $this->resolveEstimate(data_get($item->info_barang, 'harga_modal_snapshot'), data_get($item->info_barang, 'modal_unit_factor_snapshot'), $item->barang, $sale->tanggal_penjualan, (string) ($item->jenis ?? 'dus'), $estimates);
            $estimated = $estimated || $isEstimate;
            $this->unitCost($modal, $item->barang, (string) ($item->jenis ?? 'dus'), (int) $item->qty, $estimated, $bad, $factor);
            if ($bad) $incomplete = true;
            return !$bad;
        });
        $gross = fn ($item) => (int) $item->harga_jual * (int) $item->qty;
        $lineDiscount = fn ($item) => (int) ($item->nilai_disc_rp ?? 0) + (int) ($item->nilai_disc_1 ?? 0) + (int) ($item->nilai_disc_2 ?? 0);
        $net = fn ($item) => $gross($item) - $lineDiscount($item);
        $allNet = max(0, $lines->sum($net));
        $keptNet = max(0, $included->sum($net));
        $ratio = $allNet > 0 ? min(1, $keptNet / $allNet) : ($included->count() === $lines->count() ? 1 : 0);
        $modal = 0;
        $itemBonus = 0;
        foreach ($included as $item) {
            [$itemModal, $factor, $isEstimate] = $this->resolveEstimate(data_get($item->info_barang, 'harga_modal_snapshot'), data_get($item->info_barang, 'modal_unit_factor_snapshot'), $item->barang, $sale->tanggal_penjualan, (string) ($item->jenis ?? 'dus'), $estimates);
            $estimated = $estimated || $isEstimate;
            $modal += $this->unitCost($itemModal, $item->barang, (string) ($item->jenis ?? 'dus'), (int) $item->qty, $estimated, $incomplete, $factor);
            foreach ($item->itemBonuses ?? [] as $bonus) $itemBonus += $this->bonusValue($bonus, $bonus->barang, $estimated, $incomplete, $sale->tanggal_penjualan, $estimates);
        }
        $notaBonus = 0;
        foreach ($sale->bonuses ?? [] as $bonus) $notaBonus += $this->bonusValue($bonus, $bonus->barang, $estimated, $incomplete, $sale->tanggal_penjualan, $estimates);
        $discount = min($allNet, max(0, (int) ($sale->diskon_potongan ?? 0)));
        return $this->result('Penjualan Sales', $sale->kd_nota_p, $sale->tanggal_penjualan, $sale->outlet?->nama_outlet,
            $included->sum($gross) + (int) round((int) ($sale->nilai_ppn ?? 0) * $ratio), $modal,
            $itemBonus + (int) round($notaBonus * $ratio), $included->sum($lineDiscount) + (int) round($discount * $ratio), $estimated, $incomplete)
            + ['has_calculable_items' => $included->isNotEmpty()];
    }

    public function calculateSales(PenjualanSales $sale, ?Collection $estimates = null): array
    {
        $lines = collect($sale->items ?? [])->concat($sale->returItems ?? []);
        $hargaJual = $lines->sum(function ($item): int {
            return (int) $item->harga_jual * (int) $item->qty;
        }) + (int) ($sale->nilai_ppn ?? 0);
        $lineDiscount = $lines->sum(function ($item): int {
            return (int) ($item->nilai_disc_rp ?? 0)
                + (int) ($item->nilai_disc_1 ?? 0)
                + (int) ($item->nilai_disc_2 ?? 0);
        });
        $subtotal = max(0, $hargaJual - (int) ($sale->nilai_ppn ?? 0) - $lineDiscount);
        $bonusDisc = $lineDiscount + min($subtotal, (int) ($sale->diskon_potongan ?? 0));
        $estimated = false;
        $incomplete = false;
        $modalBarang = $lines->sum(function ($item) use ($sale, $estimates, &$estimated, &$incomplete): int {
            [$snapshot, $factor, $isEstimate] = $this->resolveEstimate(data_get($item->info_barang, 'harga_modal_snapshot'), data_get($item->info_barang, 'modal_unit_factor_snapshot'), $item->barang, $sale->tanggal_penjualan, (string) ($item->jenis ?? 'dus'), $estimates);
            $estimated = $estimated || $isEstimate;
            return $this->unitCost($snapshot, $item->barang, (string) ($item->jenis ?? 'dus'), (int) $item->qty, $estimated, $incomplete, $factor);
        });
        $bonusItem = collect($sale->items ?? [])->sum(function ($item) use ($sale, $estimates, &$estimated, &$incomplete): int {
            return collect($item->itemBonuses ?? [])->sum(function ($bonus) use ($sale, $estimates, &$estimated, &$incomplete): int {
                return $this->bonusValue($bonus, $bonus->barang, $estimated, $incomplete, $sale->tanggal_penjualan, $estimates);
            });
        });
        $bonusNota = collect($sale->bonuses ?? [])->sum(function ($bonus) use ($sale, $estimates, &$estimated, &$incomplete): int {
            return $this->bonusValue($bonus, $bonus->barang, $estimated, $incomplete, $sale->tanggal_penjualan, $estimates);
        });

        return $this->result(
            'Penjualan Sales',
            $sale->kd_nota_p,
            $sale->tanggal_penjualan,
            $sale->outlet?->nama_outlet,
            $hargaJual,
            $modalBarang,
            $bonusItem + $bonusNota,
            $bonusDisc,
            $estimated,
            $incomplete
        );
    }

    public function calculateOffice(PenjualanKantor $sale, Collection $products, ?Collection $estimates = null): array
    {
        $items = collect($sale->items ?? []);
        $hargaJual = $items->sum(function (array $item): int {
            return (int) ($item['harga_jual'] ?? 0) * (int) ($item['qty'] ?? 0);
        });
        $lineDiscount = $items->sum(fn (array $item): int => $this->itemDiscountValue($item));
        $bonusDisc = $lineDiscount + min(max(0, $hargaJual - $lineDiscount), (int) ($sale->tblPenjualankantor?->diskon_potongan ?? 0));
        $estimated = false;
        $incomplete = false;
        $modalBarang = $items->sum(function (array $item) use ($sale, $products, $estimates, &$estimated, &$incomplete): int {
            $product = $this->officeProduct($item, $products);
            [$modal, $factor, $isEstimate] = $this->resolveEstimate($item['harga_modal_snapshot'] ?? $item['harga_modal'] ?? null, $item['modal_unit_factor_snapshot'] ?? null, $product, $sale->tanggal_penjualan, (string) ($item['jenis'] ?? 'dus'), $estimates);
            $estimated = $estimated || $isEstimate;
            return $this->unitCost($modal, $product, (string) ($item['jenis'] ?? 'dus'), (int) ($item['qty'] ?? 0), $estimated, $incomplete, $factor);
        });
        $bonusItem = $items->sum(function (array $item) use ($sale, $products, $estimates, &$estimated, &$incomplete): int {
            return collect($item['bonus'] ?? [])->sum(function ($bonus) use ($sale, $products, $estimates, &$estimated, &$incomplete): int {
                return $this->bonusValue($bonus, $products->get((int) ($bonus['barang_id'] ?? 0)), $estimated, $incomplete, $sale->tanggal_penjualan, $estimates);
            });
        });
        $bonusNota = collect($sale->tblPenjualankantor?->bonus ?? [])
            ->sum(function ($bonus) use ($sale, $products, $estimates, &$estimated, &$incomplete): int {
                return $this->bonusValue($bonus, $products->get((int) ($bonus['barang_id'] ?? 0)), $estimated, $incomplete, $sale->tanggal_penjualan, $estimates);
            });

        return $this->result(
            'Penjualan Kantor',
            $sale->kd_nota_beli,
            $sale->tanggal_penjualan,
            $sale->outlet?->nama_outlet,
            $hargaJual,
            $modalBarang,
            $bonusItem + $bonusNota,
            $bonusDisc,
            $estimated,
            $incomplete
        );
    }

    private function result(
        string $source,
        ?string $nota,
        mixed $tanggal,
        ?string $outlet,
        int $hargaJual,
        int $modalBarang,
        int $bonus,
        int $bonusDisc,
        bool $estimated,
        bool $incomplete
    ): array {
        return [
            'source' => $source,
            'nota' => $nota ?: '-',
            'tanggal' => $tanggal,
            'outlet' => $outlet ?: '-',
            'harga_jual' => $hargaJual,
            'modal_barang' => $modalBarang,
            'bonus' => $bonus,
            'bonus_disc' => $bonusDisc,
            'profit' => $hargaJual - $bonusDisc - $modalBarang - $bonus,
            'is_estimated' => $estimated,
            'is_incomplete' => $incomplete,
        ];
    }

    private function officeProduct(array $item, Collection $products): ?Barang
    {
        $id = (int) ($item['barang_id'] ?? 0);
        if ($id > 0) return $products->get($id);
        $legacyId = (int) ($item['legacy_barang_id'] ?? 0);
        $product = $products->get($legacyId);
        return $product && $product->nama_barang === ($item['nama_barang'] ?? null) ? $product : null;
    }

    private function resolveEstimate(mixed $modal, mixed $factor, ?Barang $product, mixed $date, string $unit, ?Collection $estimates): array
    {
        if ($modal !== null || !$product || !$date || !$estimates) return [$modal, $factor, false];
        $estimate = $estimates->get((int) $product->id);
        $dateText = \Illuminate\Support\Carbon::parse($date)->toDateString();
        if (!$estimate || $dateText < $estimate->period_start || $dateText > $estimate->period_end) return [$modal, $factor, false];
        $factor = $factor ?? match (strtolower($unit ?: 'dus')) {
            'dus' => 1, 'pack' => (int) $estimate->pack_factor, 'pcs' => (int) $estimate->pcs_factor, default => 0,
        };
        return [(int) $estimate->harga_modal, $factor, true];
    }

    private function itemDiscountValue(array $item): int
    {
        $qty = (int) ($item['qty'] ?? 0);
        $price = (int) ($item['harga_jual'] ?? 0);
        $base = $qty * $price;
        $net = isset($item['total_harga']) ? (int) $item['total_harga'] : DiscountCalculator::lineTotal(
            $qty, $price, (int) ($item['disc_rp'] ?? 0), [(float) ($item['disc_1'] ?? 0), (float) ($item['disc_2'] ?? 0)]
        );
        return $base - $net;
    }

    private function bonusValue(mixed $bonus, ?Barang $product, bool &$estimated, bool &$incomplete, mixed $date = null, ?Collection $estimates = null): int
    {
        $profitModal = data_get($bonus, 'profit_modal_snapshot') ?? data_get($bonus, 'info_barang.profit_modal_snapshot');
        $modal = $profitModal ?? data_get($bonus, 'harga_modal_snapshot') ?? data_get($bonus, 'harga_snapshot');
        $unit = (string) data_get($bonus, 'jenis', 'dus');
        $total = data_get($bonus, 'total_nilai');
        if ($profitModal === null && $total !== null && (int) $total === 0) return 0;
        if ($profitModal === null && ($modal === null || (int) $modal === 0) && $total !== null) {
            $estimated = true;
            return (int) $total;
        }
        $factor = data_get($bonus, 'modal_unit_factor_snapshot') ?? data_get($bonus, 'info_barang.modal_unit_factor_snapshot');
        if ($factor === null && in_array(strtolower($unit), ['pack', 'pcs'], true)) {
            [, $factor, $isEstimate] = $this->resolveEstimate(null, null, $product, $date, $unit, $estimates);
            $estimated = $estimated || $isEstimate;
        }
        return $this->unitCost($modal, $product, $unit, (int) data_get($bonus, 'qty', 0), $estimated, $incomplete, $factor);
    }

    private function unitCost(mixed $snapshot, ?Barang $product, string $unit, int $qty, bool &$estimated, bool &$incomplete, mixed $factorSnapshot = null): int
    {
        if ($qty <= 0) return 0;
        if ($snapshot === null) $estimated = true;
        $modal = $snapshot ?? $product?->harga_modal;
        if ($modal === null) { $estimated = true; $incomplete = true; return 0; }
        $unit = strtolower($unit ?: 'dus');
        if ($unit === 'dus') return (int) $modal * $qty;
        if ($factorSnapshot === null) $estimated = true;
        $factor = $factorSnapshot !== null ? (int) $factorSnapshot : match ($unit) { 'pack' => (int) ($product?->satuan?->pack ?? 0), 'pcs' => (int) ($product?->satuan?->pcs ?? 0), default => 0 };
        if ($factor <= 0) { $incomplete = true; return 0; }
        return (int) round((int) $modal * $qty / $factor);
    }
}
