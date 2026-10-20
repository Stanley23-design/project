<?php

namespace App\Queries;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** SQL identities and totals, with independent child projections to avoid fan-out. */
class ProfitReportQuery
{
    public function headers(array $filters): Builder
    {
        $branches = [];
        foreach ($this->sources($filters) as $source) {
            $branches[] = $this->source($source, $filters)->selectRaw('n.id, n.tanggal_penjualan AS occurred_at, ? AS source', [$source]);
        }
        return $this->union($branches, 'headers');
    }

    public function totals(array $filters): array
    {
        $parts = [];
        foreach ($this->sources($filters) as $source) {
            if ($source === 'kantor') {
                $lines = $this->source($source, $filters)
                    ->crossJoin(DB::raw(JsonRows::source('n', 'n.items', '$[*]', 'j')))
                    ->leftJoin('barangs as p', 'p.id', '=', DB::raw($this->integerField('j.value', 'barang_id')));
                $qty = $this->integerField('j.value', 'qty');
                $gross = $qty.' * '.$this->integerField('j.value', 'harga_jual');
                $cost = JsonRows::integer('COALESCE('.JsonRows::value('j.value', 'harga_modal_snapshot').', '
                    .JsonRows::value('j.value', 'harga_modal').', p.harga_modal, 0)').' * '.$qty;
                $one = 'ROUND(('.$gross.') * '.$this->decimalField('j.value', 'disc_1').' / 100.0)';
                $after = 'CASE WHEN ('.$gross.') - '.$one.' < 0 THEN 0 ELSE ('.$gross.') - '.$one.' END';
                $two = 'ROUND(('.$after.') * '.$this->decimalField('j.value', 'disc_2').' / 100.0)';
                $parts[] = $this->project(clone $lines, $gross, $cost, '0', $qty.' * '.$this->integerField('j.value', 'disc_rp').' + '.$one.' + '.$two);
                $parts[] = $this->project($lines->crossJoin(DB::raw(JsonRows::source('j', 'j.value', '$.bonus[*]', 'b'))),
                    '0', '0', $this->jsonBonus('b.value'), '0');
                $ledger = $this->source($source, $filters)->join('tbl_penjualankantor as m', 'm.id', '=', DB::raw(
                    '(SELECT MIN(m1.id) FROM tbl_penjualankantor m1 WHERE m1.kd_nota_beli = n.kd_nota_beli)'));
                $parts[] = $this->project(clone $ledger, '0', '0', '0', 'COALESCE(m.diskon_potongan, 0)');
                $parts[] = $this->project($ledger->crossJoin(DB::raw(JsonRows::source('m', 'm.bonus', '$[*]', 'b'))),
                    '0', '0', $this->jsonBonus('b.value'), '0');
            } else {
                foreach (['penjualan_sales_items', 'penjualan_sales_retur_items'] as $table) {
                    $lines = $this->source($source, $filters)->join($table.' as i', 'i.penjualan_sales_id', '=', 'n.id')
                        ->leftJoin('barangs as p', 'p.id', '=', 'i.barang_id');
                    $parts[] = $this->project($lines, 'i.harga_jual * i.qty',
                        'COALESCE(p.harga_modal, '.JsonRows::integer('COALESCE('.JsonRows::value('i.info_barang', 'harga_modal_snapshot').', 0)').') * i.qty',
                        '0', 'COALESCE(i.nilai_disc_rp, 0) + COALESCE(i.nilai_disc_1, 0) + COALESCE(i.nilai_disc_2, 0)');
                }
                $parts[] = $this->project($this->source($source, $filters), 'COALESCE(n.nilai_ppn, 0)', '0', '0', 'COALESCE(n.diskon_potongan, 0)');
                $itemBonuses = $this->source($source, $filters)->join('penjualan_sales_items as i', 'i.penjualan_sales_id', '=', 'n.id')
                    ->join('penjualan_sales_item_bonuses as b', 'b.penjualan_sales_item_id', '=', 'i.id');
                $notaBonuses = $this->source($source, $filters)->join('penjualan_sales_bonuses as b', 'b.penjualan_sales_id', '=', 'n.id');
                foreach ([$itemBonuses, $notaBonuses] as $bonus) {
                    $parts[] = $this->project($bonus, '0', '0', 'COALESCE(b.total_nilai, b.harga_snapshot * b.qty, 0)', '0');
                }
            }
        }
        $row = $this->union($parts, 'components')->selectRaw(
            'COALESCE(SUM(harga_jual), 0) AS harga_jual, COALESCE(SUM(modal_barang), 0) AS modal_barang,
             COALESCE(SUM(bonus), 0) AS bonus, COALESCE(SUM(bonus_disc), 0) AS bonus_disc')->first();
        $totals = array_map('intval', (array) $row);
        $totals['profit'] = $totals['harga_jual'] - $totals['modal_barang'] - $totals['bonus'] - $totals['bonus_disc'];
        return $totals;
    }

    private function union(array $branches, string $alias): Builder
    {
        $union = array_shift($branches);
        foreach ($branches as $branch) {
            $union->unionAll($branch);
        }
        return DB::query()->fromSub($union, $alias);
    }

    private function sources(array $filters): array
    {
        return ($filters['source'] ?? 'all') === 'all' ? ['kantor', 'sales'] : [$filters['source']];
    }

    private function source(string $source, array $filters): Builder
    {
        $office = $source === 'kantor';
        $query = DB::table(($office ? 'penjualan_kantors' : 'penjualan_sales').' as n');
        if ($office) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('tbl_penjualankantor as m')
                ->whereColumn('m.kd_nota_beli', 'n.kd_nota_beli')->where('m.sts_batal', false));
        } else {
            $query->where('n.sts_batal', false);
        }
        if (!empty($filters['from_date'])) {
            $query->where('n.tanggal_penjualan', '>=', Carbon::parse($filters['from_date'])->startOfDay()->format('Y-m-d H:i:s'));
        }
        if (!empty($filters['to_date'])) {
            $query->where('n.tanggal_penjualan', '<', Carbon::parse($filters['to_date'])->startOfDay()->addDay()->format('Y-m-d H:i:s'));
        }
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        if ($search !== '') {
            $query->where(function ($q) use ($office, $search) {
                $q->whereRaw('LOWER(n.'.($office ? 'kd_nota_beli' : 'kd_nota_p').') LIKE ?', ['%'.$search.'%']);
                if (!$office) {
                    $q->orWhereRaw('LOWER(n.kd_nota_k) LIKE ?', ['%'.$search.'%']);
                }
                $q->orWhereExists(fn ($o) => $o->selectRaw('1')->from('outlets as o')
                    ->whereColumn('o.id', 'n.outlet_id')->whereRaw('LOWER(o.nama_outlet) LIKE ?', ['%'.$search.'%']));
            });
        }
        return $query;
    }

    private function project(Builder $query, string $gross, string $cost, string $bonus, string $discount): Builder
    {
        // Reduce each independent source before UNION materialisation. Summing the
        // entire detail union would create a history-sized temporary monetary table.
        return $query->selectRaw("SUM({$gross}) AS harga_jual, SUM({$cost}) AS modal_barang, SUM({$bonus}) AS bonus, SUM({$discount}) AS bonus_disc");
    }

    private function integerField(string $json, string $key): string
    {
        return JsonRows::integer('COALESCE('.JsonRows::value($json, $key).', 0)');
    }

    private function decimalField(string $json, string $key): string
    {
        return 'CAST(COALESCE('.JsonRows::value($json, $key).', 0) AS DECIMAL(20, 8))';
    }

    private function jsonBonus(string $json): string
    {
        return 'COALESCE('.JsonRows::integer(JsonRows::value($json, 'total_nilai')).', '
            .JsonRows::integer('COALESCE('.JsonRows::value($json, 'harga_modal_snapshot').', '.JsonRows::value($json, 'harga_snapshot').', 0)')
            .' * '.$this->integerField($json, 'qty').')';
    }
}
