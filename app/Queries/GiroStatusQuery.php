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
        $payments = DB::table('giro_hold_payments')
            ->select('giro_hold_id')
            ->selectRaw('SUM(amount) AS paid_amount')
            ->groupBy('giro_hold_id');
        $holds = DB::table('giro_holds as h')
            ->join('financial_balances as f', 'f.id', '=', 'h.financial_balance_id')
            ->leftJoinSub($payments, 'p', 'p.giro_hold_id', '=', 'h.id')
            ->where('h.account_type', $accountType)->selectRaw(
                'f.id AS balance_id, h.id AS hold_id, f.outlet_id, f.source_code, f.party_name,
                 h.issued_at AS transaction_date, h.clearing_date AS due_date, h.no_giro,
                 h.amount AS original_amount, COALESCE(p.paid_amount, 0) AS paid_amount, 0 AS deduction_amount,
                 CASE WHEN h.amount - COALESCE(p.paid_amount, 0) > 0 THEN h.amount - COALESCE(p.paid_amount, 0) ELSE 0 END AS remaining_amount,
                 CASE WHEN h.amount - COALESCE(p.paid_amount, 0) <= 0 THEN ? ELSE ? END AS giro_status',
                ['cair', 'hold']);
        $legacy = DB::table('financial_balances as f')->where('f.account_type', $accountType)
            ->whereRaw('LOWER(TRIM(f.payment_type)) = ?', ['giro'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('giro_holds as h')->whereColumn('h.financial_balance_id', 'f.id'))
            ->selectRaw('f.id AS balance_id, NULL AS hold_id, f.outlet_id, f.source_code, f.party_name,
                 f.transaction_date, f.due_date, NULL AS no_giro, f.remaining_amount AS original_amount, 0 AS paid_amount,
                 0 AS deduction_amount, f.remaining_amount AS remaining_amount, ? AS giro_status',
                ['hold']);
        $query = DB::query()->fromSub($holds->unionAll($legacy), 'instruments');
        if ($accountType === 'piutang' && !empty($filters['party_id'])) {
            $query->where('instruments.outlet_id', (int) $filters['party_id']);
        }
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
