<?php

namespace App\Support;

final class DiscountCalculator
{
    /**
     * Apply a per-unit Rupiah discount before percentage discounts.
     * Percentage stages are kept unrounded until the final line total.
     */
    public static function lineTotal(
        int $qty,
        int $unitPrice,
        int $discountRupiah,
        array $percentageDiscounts,
    ): int {
        $total = max(0, ($qty * $unitPrice) - ($discountRupiah * $qty));

        foreach ($percentageDiscounts as $discount) {
            $total -= $total * ((float) $discount / 100);
        }

        return max(0, (int) round($total));
    }

    /**
     * Calculate a sales line while retaining each discount's monetary value.
     * Sales percentage stages continue using the existing per-stage rounding.
     */
    public static function salesLine(
        int $qty,
        int $unitPrice,
        int $discountRupiah,
        float $discountOne,
        float $discountTwo,
    ): array {
        $base = $qty * $unitPrice;
        $discountRupiahValue = $discountRupiah * $qty;
        $afterDiscountRupiah = max(0, $base - $discountRupiahValue);
        $discountOneValue = (int) round($afterDiscountRupiah * $discountOne / 100);
        $afterDiscountOne = max(0, $afterDiscountRupiah - $discountOneValue);
        $discountTwoValue = (int) round($afterDiscountOne * $discountTwo / 100);

        return [
            'nilai_disc_rp' => $discountRupiahValue,
            'nilai_disc_1' => $discountOneValue,
            'nilai_disc_2' => $discountTwoValue,
            'total_harga' => max(0, $afterDiscountOne - $discountTwoValue),
        ];
    }
}
