<?php

namespace App\Queries;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class GiroStatusQuery
{
    public function query(string $accountType, array $filters, CarbonInterface $asOf): Builder
    {
        $nextDate = $asOf->copy()->setTimezone(config('closing.timezone', 'Asia/Makassar'))->startOfDay()->addDay()->toDateString();
        $holds = DB::table('giro_holds as h')->join('financial_balances as f', 'f.id', '=', 'h.financial_balance_id')
            ->where('h.account_type', $accountType)->selectRaw(
                'f.id AS balance_id, h.id AS hold_id, f.outlet_id, f.source_code, f.party_name,
                 h.issued_at AS transaction_date, h.clearing_date AS due_date, h.no_giro,
                 h.amount AS original_amount, 0 AS paid_amount, 0 AS deduction_amount, h.amount AS remaining_amount,
                 CASE WHEN h.clearing_date IS NOT NULL AND h.clearing_date < ? THEN ? ELSE ? END AS giro_status',
                [$nextDate, 'cair', 'hold']);
        $legacy = DB::table('financial_balances as f')->where('f.account_type', $accountType)
            ->whereRaw('LOWER(TRIM(f.payment_type)) = ?', ['giro'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('giro_holds as h')->whereColumn('h.financial_balance_id', 'f.id'))
            ->selectRaw('f.id AS balance_id, NULL AS hold_id, f.outlet_id, f.source_code, f.party_name,
                 f.transaction_date, f.due_date, NULL AS no_giro, f.original_amount, f.paid_amount,
                 f.deduction_amount, f.remaining_amount,
                 CASE WHEN f.due_date IS NOT NULL AND f.due_date < ? THEN ? ELSE ? END AS giro_status',
                [$nextDate, 'cair', 'hold']);
        $query = DB::query()->fromSub($holds->unionAll($legacy), 'instruments');
        if ($accountType === 'piutang' && !empty($filters['wilayah_ids'])) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('outlets as o')
                ->whereColumn('o.id', 'instruments.outlet_id')->whereIn('o.id_wilayah', $filters['wilayah_ids']));
        }
        if (!empty($filters['search'])) {
            $needle = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($filters['search']));
            $concat = DB::getDriverName() === 'sqlite'
                ? "COALESCE(source_code, '') || ' ' || COALESCE(party_name, '') || ' ' || COALESCE(no_giro, '')"
                : "CONCAT(COALESCE(source_code, ''), ' ', COALESCE(party_name, ''), ' ', COALESCE(no_giro, ''))";
            $query->whereRaw("LOWER({$concat}) LIKE ? ESCAPE '!'", ['%'.$needle.'%']);
        }
        if (!empty($filters['status'])) {
            $query->whereIn('giro_status', $filters['status']);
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
