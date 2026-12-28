<?php

namespace App\Queries;

use App\Models\FinancialBalance;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class FinancialStatusQuery
{
    public function normal(string $accountType, array $filters): Builder
    {
        $query = FinancialBalance::query()->where('account_type', $accountType)
            ->whereRaw('LOWER(TRIM(payment_type)) = ?', ['kredit'])
            ->where(function ($q) {
                $q->where('remaining_amount', '>', 0)->orWhere('deduction_amount', '>', 0)
                    ->orWhereHas('pelunasans', fn ($payments) => $payments->where(function ($channel) {
                        $channel->whereNull('metode_pembayaran')->orWhereRaw('LOWER(TRIM(metode_pembayaran)) <> ?', ['giro']);
                    }));
            });
        if ($accountType === FinancialBalance::TYPE_RECEIVABLE && !empty($filters['wilayah_ids'])) {
            $query->where(function ($wilayahQuery) use ($filters) {
                $wilayahQuery->whereHas('outlet', fn ($q) => $q->whereIn('id_wilayah', $filters['wilayah_ids']));

                if (!empty($filters['manual_nota'])) {
                    $wilayahQuery->orWhereIn('source_code', $filters['manual_nota']);
                }
            });
        }
        if (!empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->where('source_code', 'like', $search)->orWhere('party_name', 'like', $search));
        }
        if (!empty($filters['party_id'])) {
            $query->where($accountType === FinancialBalance::TYPE_RECEIVABLE ? 'outlet_id' : 'distributor_id', (int) $filters['party_id']);
        }
        if (!empty($filters['status'])) {
            $query->whereIn('status', $filters['status']);
        }
        if (!empty($filters['from_date'])) {
            $query->where('transaction_date', '>=', Carbon::parse($filters['from_date'])->startOfDay()->format('Y-m-d H:i:s'));
        }
        if (!empty($filters['to_date'])) {
            $query->where('transaction_date', '<', Carbon::parse($filters['to_date'])->startOfDay()->addDay()->format('Y-m-d H:i:s'));
        }
        return $query;
    }
}
