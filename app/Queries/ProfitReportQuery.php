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
                    ->leftJoin('barangs as p', function ($join) {
                        $this->joinOfficeProduct($join, 'j.value');
                    })
                    ->leftJoin('profit_cost_estimates as pe', function ($join) { $this->joinCostEstimate($join); })
                    ->leftJoin('satuans as su', 'su.id', '=', 'p.id_satuan');
                $qty = $this->integerField('j.value', 'qty');
                $gross = $qty.' * '.$this->integerField('j.value', 'harga_jual');
                $originalModal = 'COALESCE('.JsonRows::value('j.value', 'harga_modal_snapshot').', '.JsonRows::value('j.value', 'harga_modal').')';
                $modal = JsonRows::integer('COALESCE('.$originalModal.', pe.harga_modal, p.harga_modal, 0)');
                $cost = $this->unitCost($modal, JsonRows::value('j.value', 'jenis'), $qty, 'su', $this->estimatedFactor('j.value', JsonRows::value('j.value', 'jenis'), $originalModal));
                $net = $this->officeLineNet('j.value');
                $parts[] = $this->project(clone $lines, $gross, $cost, '0', '('.$gross.') - ('.$net.')');
                $itemBonus = $lines->crossJoin(DB::raw(JsonRows::source('j', 'j.value', '$.bonus[*]', 'b')))
                    ->leftJoin('barangs as bp', 'bp.id', '=', DB::raw($this->integerField('b.value', 'barang_id')))
                    ->leftJoin('satuans as bs', 'bs.id', '=', 'bp.id_satuan');
                $parts[] = $this->project($itemBonus, '0', '0', $this->jsonBonus('b.value', 'bp', 'bs'), '0');
                $ledger = $this->source($source, $filters)->join('tbl_penjualankantor as m', 'm.id', '=', DB::raw(
                    '(SELECT MIN(m1.id) FROM tbl_penjualankantor m1 WHERE m1.kd_nota_beli = n.kd_nota_beli)'));
                $officeSubtotal = '(SELECT COALESCE(SUM('.$this->officeLineNet('di.value').'), 0) FROM '.JsonRows::source('n', 'n.items', '$[*]', 'di').')';
                $parts[] = $this->project(clone $ledger, '0', '0', '0', $this->limitedDiscount('COALESCE(m.diskon_potongan, 0)', $officeSubtotal));
                $notaBonus = $ledger->crossJoin(DB::raw(JsonRows::source('m', 'm.bonus', '$[*]', 'b')))
                    ->leftJoin('barangs as bp', 'bp.id', '=', DB::raw($this->integerField('b.value', 'barang_id')))
                    ->leftJoin('satuans as bs', 'bs.id', '=', 'bp.id_satuan');
                $parts[] = $this->project($notaBonus, '0', '0', $this->jsonBonus('b.value', 'bp', 'bs'), '0');
            } else {
                foreach (['penjualan_sales_items', 'penjualan_sales_retur_items'] as $table) {
                    $lines = $this->source($source, $filters)->join($table.' as i', 'i.penjualan_sales_id', '=', 'n.id')
                        ->leftJoin('barangs as p', 'p.id', '=', 'i.barang_id')
                        ->leftJoin('profit_cost_estimates as pe', function ($join) { $this->joinCostEstimate($join); })
                        ->leftJoin('satuans as su', 'su.id', '=', 'p.id_satuan');
                    $originalModal = JsonRows::value('i.info_barang', 'harga_modal_snapshot');
                    $parts[] = $this->project($lines, 'i.harga_jual * i.qty',
                        $this->unitCost(JsonRows::integer('COALESCE('.$originalModal.', pe.harga_modal, p.harga_modal, 0)'), 'i.jenis', 'i.qty', 'su', $this->estimatedFactor('i.info_barang', 'i.jenis', $originalModal)),
                        '0', 'COALESCE(i.nilai_disc_rp, 0) + COALESCE(i.nilai_disc_1, 0) + COALESCE(i.nilai_disc_2, 0)');
                }
                $salesSubtotal = '(SELECT COALESCE(SUM(si.harga_jual * si.qty - COALESCE(si.nilai_disc_rp, 0) - COALESCE(si.nilai_disc_1, 0) - COALESCE(si.nilai_disc_2, 0)), 0) FROM penjualan_sales_items si WHERE si.penjualan_sales_id = n.id) + (SELECT COALESCE(SUM(ri.harga_jual * ri.qty - COALESCE(ri.nilai_disc_rp, 0) - COALESCE(ri.nilai_disc_1, 0) - COALESCE(ri.nilai_disc_2, 0)), 0) FROM penjualan_sales_retur_items ri WHERE ri.penjualan_sales_id = n.id)';
                $parts[] = $this->project($this->source($source, $filters), 'COALESCE(n.nilai_ppn, 0)', '0', '0', $this->limitedDiscount('COALESCE(n.diskon_potongan, 0)', $salesSubtotal));
                $itemBonuses = $this->source($source, $filters)->join('penjualan_sales_items as i', 'i.penjualan_sales_id', '=', 'n.id')
                    ->join('penjualan_sales_item_bonuses as b', 'b.penjualan_sales_item_id', '=', 'i.id');
                $notaBonuses = $this->source($source, $filters)->join('penjualan_sales_bonuses as b', 'b.penjualan_sales_id', '=', 'n.id');
                foreach ([$itemBonuses, $notaBonuses] as $bonus) {
                    $bonus->leftJoin('barangs as bp', 'bp.id', '=', 'b.barang_id')->leftJoin('satuans as bs', 'bs.id', '=', 'bp.id_satuan');
                    $profitModal = JsonRows::value('b.info_barang', 'profit_modal_snapshot');
                    $bonusCost = $this->unitCost(JsonRows::integer('COALESCE('.$profitModal.', b.harga_snapshot, bp.harga_modal, 0)'), 'b.jenis', 'b.qty', 'bs', $this->bonusFactor('b.info_barang', 'b.jenis'));
                    $parts[] = $this->project($bonus, '0', '0', '(CASE WHEN '.$profitModal.' IS NOT NULL THEN '.$bonusCost.' WHEN b.total_nilai = 0 THEN 0 WHEN (b.harga_snapshot IS NULL OR b.harga_snapshot = 0) AND b.total_nilai IS NOT NULL THEN b.total_nilai ELSE '.$bonusCost.' END)', '0');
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

    public function hasUnresolvedLegacyOfficeItems(array $filters): bool
    {
        if (!in_array('kantor', $this->sources($filters), true)) return false;
        $primaryId = $this->integerField('j.value', 'barang_id');
        $legacyId = $this->integerField('j.value', 'legacy_barang_id');
        return $this->source('kantor', $filters)
            ->crossJoin(DB::raw(JsonRows::source('n', 'n.items', '$[*]', 'j')))
            ->leftJoin('barangs as p', function ($join) { $this->joinOfficeProduct($join, 'j.value'); })
            ->whereRaw("{$primaryId} <= 0 AND {$legacyId} > 0")
            ->whereNull('p.id')
            ->exists();
    }

    /** Invoice IDs containing lines whose cost cannot be computed. */
    public function incompleteHeaders(array $filters): Builder
    {
        $branches = [];
        foreach ($this->sources($filters) as $source) {
            if ($source === 'kantor') {
                $lines = $this->source($source, $filters)
                    ->crossJoin(DB::raw(JsonRows::source('n', 'n.items', '$[*]', 'j')))
                    ->leftJoin('barangs as p', function ($join) { $this->joinOfficeProduct($join, 'j.value'); })
                    ->leftJoin('profit_cost_estimates as pe', function ($join) { $this->joinCostEstimate($join); })
                    ->leftJoin('satuans as su', 'su.id', '=', 'p.id_satuan');
                $originalModal = 'COALESCE('.JsonRows::value('j.value', 'harga_modal_snapshot').', '.JsonRows::value('j.value', 'harga_modal').')';
                $modal = 'COALESCE('.$originalModal.', pe.harga_modal, p.harga_modal)';
                $branches[] = $lines->whereRaw($this->missingCost($modal, JsonRows::value('j.value', 'jenis'), $this->integerField('j.value', 'qty'), $this->estimatedFactor('j.value', JsonRows::value('j.value', 'jenis'), $originalModal)))
                    ->selectRaw("n.id, 'kantor' AS source")->distinct();
            } else {
                foreach (['penjualan_sales_items', 'penjualan_sales_retur_items'] as $table) {
                    $lines = $this->source($source, $filters)->join($table.' as i', 'i.penjualan_sales_id', '=', 'n.id')
                        ->leftJoin('barangs as p', 'p.id', '=', 'i.barang_id')->leftJoin('profit_cost_estimates as pe', function ($join) { $this->joinCostEstimate($join); })->leftJoin('satuans as su', 'su.id', '=', 'p.id_satuan');
                    $originalModal = JsonRows::value('i.info_barang', 'harga_modal_snapshot');
                    $modal = 'COALESCE('.$originalModal.', pe.harga_modal, p.harga_modal)';
                    $branches[] = $lines->whereRaw($this->missingCost($modal, 'i.jenis', 'i.qty', $this->estimatedFactor('i.info_barang', 'i.jenis', $originalModal)))
                        ->selectRaw("n.id, 'sales' AS source")->distinct();
                }
            }
        }
        return $this->union($branches, 'incomplete')->select('id', 'source')->distinct();
    }

    private function missingCost(string $modal, string $unit, string $qty, string $factorSnapshot = 'NULL'): string
    {
        $factorSnapshot = JsonRows::integer($factorSnapshot);
        $kind = "LOWER(COALESCE(NULLIF({$unit}, ''), 'dus'))";
        return "({$qty} > 0 AND ({$modal} IS NULL OR ({$kind} = 'pack' AND COALESCE({$factorSnapshot}, su.pack, 0) <= 0) OR ({$kind} = 'pcs' AND COALESCE({$factorSnapshot}, su.pcs, 0) <= 0) OR {$kind} NOT IN ('dus', 'pack', 'pcs')))";
    }

    private function joinCostEstimate($join, string $product = 'p', string $estimate = 'pe'): void
    {
        $join->on($estimate.'.barang_id', '=', $product.'.id')->whereRaw("DATE(n.tanggal_penjualan) BETWEEN {$estimate}.period_start AND {$estimate}.period_end");
    }

    private function bonusFactor(string $json, string $unit): string
    {
        $saved = JsonRows::value($json, 'modal_unit_factor_snapshot');
        return "COALESCE({$saved}, (SELECT CASE LOWER(COALESCE({$unit}, 'dus')) WHEN 'pack' THEN be.pack_factor WHEN 'pcs' THEN be.pcs_factor ELSE 1 END FROM profit_cost_estimates be WHERE be.barang_id = bp.id AND DATE(n.tanggal_penjualan) BETWEEN be.period_start AND be.period_end LIMIT 1))";
    }

    private function estimatedFactor(string $json, string $unit, string $originalModal): string
    {
        $saved = JsonRows::value($json, 'modal_unit_factor_snapshot');
        return "COALESCE({$saved}, CASE WHEN {$originalModal} IS NULL THEN CASE LOWER(COALESCE({$unit}, 'dus')) WHEN 'pack' THEN pe.pack_factor WHEN 'pcs' THEN pe.pcs_factor ELSE 1 END ELSE NULL END)";
    }

    private function joinOfficeProduct($join, string $json): void
    {
        $primaryId = $this->integerField($json, 'barang_id');
        $legacyId = $this->integerField($json, 'legacy_barang_id');
        $name = JsonRows::value($json, 'nama_barang');
        $exactMatch = DB::getDriverName() === 'sqlite'
            ? "p.nama_barang COLLATE BINARY = {$name} COLLATE BINARY"
            : "BINARY p.nama_barang = BINARY {$name}";
        $join->on('p.id', '=', DB::raw("CASE WHEN {$primaryId} > 0 THEN {$primaryId} ELSE {$legacyId} END"))
            ->whereRaw("({$primaryId} > 0 OR ({$legacyId} > 0 AND {$exactMatch}))");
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
            $query->where('n.tanggal_penjualan', '>=', Carbon::parse($filters['from_date'], 'Asia/Makassar')->startOfDay()->utc()->format('Y-m-d H:i:s'));
        }
        if (!empty($filters['to_date'])) {
            $query->where('n.tanggal_penjualan', '<', Carbon::parse($filters['to_date'], 'Asia/Makassar')->startOfDay()->addDay()->utc()->format('Y-m-d H:i:s'));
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

    private function officeLineNet(string $json): string
    {
        $qty = $this->integerField($json, 'qty');
        $gross = $qty.' * '.$this->integerField($json, 'harga_jual');
        $afterRupiah = '(CASE WHEN ('.$gross.') - '.$qty.' * '.$this->integerField($json, 'disc_rp').' < 0 THEN 0 ELSE ('.$gross.') - '.$qty.' * '.$this->integerField($json, 'disc_rp').' END)';
        $calculated = 'ROUND('.$afterRupiah.' * (1 - '.$this->decimalField($json, 'disc_1').' / 100.0) * (1 - '.$this->decimalField($json, 'disc_2').' / 100.0))';
        return 'COALESCE('.JsonRows::integer(JsonRows::value($json, 'total_harga')).', '.$calculated.')';
    }

    private function limitedDiscount(string $discount, string $subtotal): string
    {
        return '(CASE WHEN '.$discount.' <= 0 THEN 0 WHEN ('.$subtotal.') < 0 THEN 0 WHEN '.$discount.' > ('.$subtotal.') THEN ('.$subtotal.') ELSE '.$discount.' END)';
    }

    private function jsonBonus(string $json, string $product, string $satuan): string
    {
        $total = JsonRows::integer(JsonRows::value($json, 'total_nilai'));
        $profitModal = JsonRows::value($json, 'profit_modal_snapshot');
        $snapshot = 'COALESCE('.$profitModal.', '.JsonRows::value($json, 'harga_modal_snapshot').', '.JsonRows::value($json, 'harga_snapshot').')';
        $modal = JsonRows::integer('COALESCE('.$snapshot.', '.$product.'.harga_modal, 0)');
        $cost = $this->unitCost($modal, JsonRows::value($json, 'jenis'), $this->integerField($json, 'qty'), $satuan, $this->bonusFactor($json, JsonRows::value($json, 'jenis')));
        return '(CASE WHEN '.$profitModal.' IS NOT NULL THEN '.$cost.' WHEN '.$total.' = 0 THEN 0 WHEN ('.$snapshot.' IS NULL OR '.JsonRows::integer($snapshot).' = 0) AND '.$total.' IS NOT NULL THEN '.$total.' ELSE '.$cost.' END)';
    }

    private function unitCost(string $modal, string $unit, string $qty, string $satuan, string $factorSnapshot = 'NULL'): string
    {
        $factorSnapshot = JsonRows::integer($factorSnapshot);
        $kind = "LOWER(COALESCE(NULLIF({$unit}, ''), 'dus'))";
        return "(CASE WHEN {$kind} = 'dus' THEN {$modal} * {$qty} WHEN {$kind} = 'pack' AND COALESCE({$factorSnapshot}, {$satuan}.pack) > 0 THEN ROUND(1.0 * {$modal} * {$qty} / COALESCE({$factorSnapshot}, {$satuan}.pack)) WHEN {$kind} = 'pcs' AND COALESCE({$factorSnapshot}, {$satuan}.pcs) > 0 THEN ROUND(1.0 * {$modal} * {$qty} / COALESCE({$factorSnapshot}, {$satuan}.pcs)) ELSE 0 END)";
    }
}
