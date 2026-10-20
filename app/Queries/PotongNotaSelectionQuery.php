<?php

namespace App\Queries;

use App\Models\FinancialBalance;
use App\Models\ReturBarang;
use App\Models\ReturBarangProcess;
use Illuminate\Database\Eloquent\Builder;

class PotongNotaSelectionQuery
{
    public function returns(string $source): Builder
    {
        if ($source === 'distributor') {
            return ReturBarangProcess::with(['distributor', 'returBarang'])
                ->where('process_type', ReturBarangProcess::TYPE_DISTRIBUTOR)
                ->whereHas('items', fn ($items) => $items->whereRaw('total_nilai > (SELECT COALESCE(SUM(p.total_amount), 0)
                    FROM potong_nota_items p WHERE p.retur_barang_process_item_id = retur_barang_process_items.id)'));
        }
        return ReturBarang::with(['outlet', 'barangKeluar'])->where('source_type', $source)
            ->whereHas('items', fn ($items) => $items->whereRaw('nilai_retur > (SELECT COALESCE(SUM(p.total_amount), 0)
                FROM potong_nota_items p WHERE p.retur_barang_item_id = retur_barang_items.id)'));
    }

    public function balances(string $source, $retur): Builder
    {
        $supplier = $source === 'distributor';
        return FinancialBalance::where('account_type', $supplier ? FinancialBalance::TYPE_PAYABLE : FinancialBalance::TYPE_RECEIVABLE)
            ->where($supplier ? 'distributor_id' : 'outlet_id', $supplier ? $retur?->distributor_id : $retur?->outlet_id)
            ->where('remaining_amount', '>', 0)->when(!$retur, fn ($query) => $query->whereRaw('1 = 0'));
    }
}
