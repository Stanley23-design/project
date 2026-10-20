<?php

namespace App;

use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use Illuminate\Support\Collection;

class ProfitReportService
{
    public function calculateSales(PenjualanSales $sale): array
    {
        $lines = collect($sale->items ?? [])->concat($sale->returItems ?? []);
        $hargaJual = $lines->sum(function ($item): int {
            return (int) $item->harga_jual * (int) $item->qty;
        }) + (int) ($sale->nilai_ppn ?? 0);
        $bonusDisc = $lines->sum(function ($item): int {
            return (int) ($item->nilai_disc_rp ?? 0)
                + (int) ($item->nilai_disc_1 ?? 0)
                + (int) ($item->nilai_disc_2 ?? 0);
        }) + (int) ($sale->diskon_potongan ?? 0);
        $modalBarang = $lines->sum(function ($item): int {
            $modal = (int) ($item->barang?->harga_modal
                ?? data_get($item->info_barang, 'harga_modal_snapshot', 0));

            return $modal * (int) $item->qty;
        });
        $bonusItem = collect($sale->items ?? [])->sum(
            fn ($item): int => collect($item->itemBonuses ?? [])->sum(fn ($bonus) => $this->bonusValue($bonus))
        );
        $bonusNota = collect($sale->bonuses ?? [])->sum(fn ($bonus) => $this->bonusValue($bonus));

        return $this->result(
            'Penjualan Sales',
            $sale->kd_nota_p,
            $sale->tanggal_penjualan,
            $sale->outlet?->nama_outlet,
            $hargaJual,
            $modalBarang,
            $bonusItem + $bonusNota,
            $bonusDisc
        );
    }

    public function calculateOffice(PenjualanKantor $sale, Collection $products): array
    {
        $items = collect($sale->items ?? []);
        $hargaJual = $items->sum(function (array $item): int {
            return (int) ($item['harga_jual'] ?? 0) * (int) ($item['qty'] ?? 0);
        });
        $bonusDisc = $items->sum(fn (array $item): int => $this->itemDiscountValue($item))
            + (int) ($sale->tblPenjualankantor?->diskon_potongan ?? 0);
        $modalBarang = $items->sum(function (array $item) use ($products): int {
            $modal = data_get($item, 'harga_modal_snapshot');
            if ($modal === null) {
                $modal = data_get($item, 'harga_modal');
            }
            if ($modal === null) {
                $modal = $products->get((int) ($item['barang_id'] ?? 0))?->harga_modal ?? 0;
            }

            return (int) $modal * (int) ($item['qty'] ?? 0);
        });
        $bonusItem = $items->sum(
            fn (array $item): int => collect($item['bonus'] ?? [])->sum(fn ($bonus) => $this->bonusValue($bonus))
        );
        $bonusNota = collect($sale->tblPenjualankantor?->bonus ?? [])
            ->sum(fn ($bonus) => $this->bonusValue($bonus));

        return $this->result(
            'Penjualan Kantor',
            $sale->kd_nota_beli,
            $sale->tanggal_penjualan,
            $sale->outlet?->nama_outlet,
            $hargaJual,
            $modalBarang,
            $bonusItem + $bonusNota,
            $bonusDisc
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
        int $bonusDisc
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
        ];
    }

    private function itemDiscountValue(array $item): int
    {
        $qty = (int) ($item['qty'] ?? 0);
        $price = (int) ($item['harga_jual'] ?? 0);
        $base = $qty * $price;
        $discountOne = (int) round($base * (float) ($item['disc_1'] ?? 0) / 100);
        $afterDiscountOne = max(0, $base - $discountOne);
        $discountTwo = (int) round($afterDiscountOne * (float) ($item['disc_2'] ?? 0) / 100);

        return ($qty * (int) ($item['disc_rp'] ?? 0)) + $discountOne + $discountTwo;
    }

    private function bonusValue(mixed $bonus): int
    {
        $total = is_array($bonus)
            ? ($bonus['total_nilai'] ?? null)
            : ($bonus->total_nilai ?? null);
        if ($total !== null) {
            return (int) $total;
        }

        $modal = is_array($bonus)
            ? ($bonus['harga_modal_snapshot'] ?? $bonus['harga_snapshot'] ?? 0)
            : ($bonus->harga_modal_snapshot ?? $bonus->harga_snapshot ?? 0);
        $qty = is_array($bonus) ? ($bonus['qty'] ?? 0) : ($bonus->qty ?? 0);

        return (int) $modal * (int) $qty;
    }
}
