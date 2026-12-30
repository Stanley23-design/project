<?php

namespace App\Queries;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Read-only stock movements derived from existing transactions, paginated in SQL. */
class StockMovementQuery
{
    public function query(?int $barangId, ?CarbonInterface $from, ?CarbonInterface $to, string $mode = 'rows', ?array $selectedKeys = null): Builder
    {
        $branches = [];
        foreach (['pembelian_barangs', 'penjualan_kantors'] as $table) {
            $purchase = $table === 'pembelian_barangs';
            $date = $purchase ? 'n.created_at' : 'n.tanggal_penjualan';
            $code = $purchase ? 'n.kd_nota_p' : 'n.kd_nota_beli';
            $status = $purchase ? 'Masuk' : 'Keluar';
            foreach (['item', 'item_bonus', 'nota_bonus'] as $kind) {
                $query = DB::table($table.' as n');
                $snapshot = 'j.value';
                $ordinal = JsonRows::ordinal('j');
                $nested = '0';
                if ($kind === 'nota_bonus' && !$purchase) {
                    $query->join('tbl_penjualankantor as m', 'm.id', '=', DB::raw(
                        '(SELECT MIN(m1.id) FROM tbl_penjualankantor m1 WHERE m1.kd_nota_beli = n.kd_nota_beli)'));
                    $column = 'm.bonus';
                } else {
                    $column = $kind === 'nota_bonus' ? 'n.bonus' : 'n.items';
                }
                $query->crossJoin(DB::raw(JsonRows::source('n', $column, '$[*]', 'j')));
                if ($kind === 'item_bonus') {
                    $query->crossJoin(DB::raw(JsonRows::source('j', 'j.value', '$.bonus[*]', 'b')));
                    $snapshot = 'b.value';
                    $nested = JsonRows::ordinal('b');
                }
                $qty = JsonRows::integer($this->field($snapshot, ['qty', 'QTY']));
                $product = JsonRows::integer($this->field($snapshot, ['barang_id', 'ID_BARANG']));
                $name = $this->field($snapshot, ['nama_barang', 'NAMA_BARANG']);
                $unit = $this->field($snapshot, ['jenis', 'satuan', 'JENIS']);
                $snapshotMarker = $this->field($snapshot, ['custom_unit_snapshot']);
                $savedLabel = $this->field($snapshot, ['nama_satuan']);
                $unit = "CASE WHEN {$snapshotMarker} = 'custom-v1' THEN COALESCE({$savedLabel}, {$unit}) ELSE {$unit} END";
                $amount = $this->amount($snapshot, $qty);
                $this->dateFilter($query, $date, $from, $to);
                $branches[] = $this->project($query, count($branches), $date, 'n.id', $ordinal, $nested,
                    $code, $status, $product, $name, $unit, $qty, $amount, $barangId);
            }
        }

        $query = DB::table('tbl_barangkeluar as n')
            ->join('tbl_keranjangbarangkeluar as i', 'i.BARANG_KELUAR_ID', '=', 'n.id')
            ->leftJoin('barangs as p', 'p.id', '=', 'i.ID_BARANG');
        $this->dateFilter($query, 'n.TGL_TRANSAKSI', $from, $to, true);
        $name = 'COALESCE('.$this->field('i.INFO_BARANG', ['nama_barang', 'NAMA_BARANG']).', p.nama_barang)';
        // Dispatch exposes sale value, not arbitrary master-stock valuation fields.
        $amount = 'COALESCE('.$this->field('i.INFO_BARANG', ['total_harga', 'TOTAL_HARGA']).', i.QTY * COALESCE('
            .$this->field('i.INFO_BARANG', ['harga_jual', 'HARGA_JUAL']).', 0))';
        $dispatchMarker = $this->field('i.INFO_BARANG', ['custom_unit_snapshot']);
        $dispatchUnit = "CASE WHEN {$dispatchMarker} = 'custom-v1' THEN COALESCE(i.NAMA_SATUAN, i.JENIS) ELSE i.JENIS END";
        $branches[] = $this->project($query, count($branches), JsonRows::dateTime('n.TGL_TRANSAKSI', 'n.WKT_TRANSAKSI'),
            'n.id', 'i.id', '0', 'n.KD_NOTA_K', 'Keluar', 'i.ID_BARANG', $name, $dispatchUnit, 'i.QTY', $amount, $barangId);

        $query = DB::table('retur_barangs as n')->join('retur_barang_items as i', 'i.retur_barang_id', '=', 'n.id')
            ->where('n.source_type', 'main_stock');
        $this->dateFilter($query, 'n.tanggal_retur', $from, $to);
        $returnMarker = $this->field('i.info_barang', ['custom_unit_snapshot']);
        $returnUnit = "CASE WHEN {$returnMarker} = 'custom-v1' THEN COALESCE(i.nama_satuan, i.jenis) ELSE i.jenis END";
        $branches[] = $this->project($query, count($branches), 'n.tanggal_retur', 'n.id', 'i.id', '0',
            'n.kode_retur', 'Keluar', 'i.barang_id', 'i.nama_barang', $returnUnit, 'i.qty_retur', 'i.nilai_retur', $barangId);

        $query = DB::table('retur_barang_processes as n')
            ->join('retur_barang_process_items as i', 'i.retur_barang_process_id', '=', 'n.id')
            ->where('n.process_type', 'main_stock')->where('n.status', 'active');
        $this->dateFilter($query, 'n.tanggal_proses', $from, $to);
        $processMarker = $this->field('i.info_barang', ['custom_unit_snapshot']);
        $processUnit = "CASE WHEN {$processMarker} = 'custom-v1' THEN COALESCE(i.nama_satuan, i.jenis) ELSE i.jenis END";
        $branches[] = $this->project($query, count($branches), 'n.tanggal_proses', 'n.id', 'i.id', '0',
            'n.kode_proses', 'Masuk', 'i.barang_id', 'i.nama_barang', $processUnit, 'i.qty', 'i.total_nilai', $barangId);

        $query = DB::table('kekurangan_barang_resolutions as i')
            ->join('kekurangan_barang_processes as n', 'n.id', '=', 'i.process_id')
            ->join('kekurangan_barang_items as s', 's.id', '=', 'i.item_id')
            ->where('i.resolution_type', 'return_stock')->where('n.status', 'active');
        $this->dateFilter($query, 'n.transaction_at', $from, $to);
        $shortageMarker = $this->field('s.info_barang', ['custom_unit_snapshot']);
        $shortageUnit = "CASE WHEN {$shortageMarker} = 'custom-v1' THEN COALESCE(s.nama_satuan, s.jenis) ELSE s.jenis END";
        $branches[] = $this->project($query, count($branches), 'n.transaction_at', 'n.id', 'i.id', '0',
            'i.reference_code', 'Masuk', 's.barang_id', $this->field('s.info_barang', ['nama_barang', 'NAMA_BARANG']),
            $shortageUnit, 'i.qty', 'i.total_harga', $barangId);

        $query = DB::table('tbl_proseskelebihanbarang as n')
            ->join('tbl_keranjangproseskelebihan as i', 'i.PROSES_KELEBIHAN_ID', '=', 'n.id')
            ->leftJoin('tbl_keranjang_kelebihanbarang as s', 's.id', '=', 'i.KELEBIHAN_BARANG_ITEM_ID')
            ->where('n.STS_BATAL', false)->where('n.TIPE_PROSES', 'return_stock');
        $this->dateFilter($query, 'n.TGL_TRANSAKSI', $from, $to, true);
        $surplusMarker = $this->field('s.INFO_BARANG', ['custom_unit_snapshot']);
        $surplusUnit = "CASE WHEN {$surplusMarker} = 'custom-v1' THEN COALESCE(i.NAMA_SATUAN, i.JENIS) ELSE i.JENIS END";
        $branches[] = $this->project($query, count($branches), JsonRows::dateTime('n.TGL_TRANSAKSI', 'n.WKT_TRANSAKSI'),
            'n.id', 'i.id', '0', 'n.KD_NOTA_KB', 'Masuk', 'i.ID_BARANG', 'i.NAMA_BARANG', $surplusUnit, 'i.QTY', '0', $barangId);

        if (!in_array($mode, ['rows', 'keys', 'count'], true)) {
            throw new \InvalidArgumentException('Unknown stock projection mode.');
        }
        foreach ($branches as $source => &$entry) {
            [$branch, $identity] = $entry;
            if ($selectedKeys !== null) {
                $keys = array_filter($selectedKeys, fn ($key) => (int) $key->source_key === $source);
                if (!$keys) {
                    $branch->whereRaw('0 = 1');
                } else {
                    [$parent, $line, $nested] = $identity;
                    $branch->where(function ($where) use ($keys, $parent, $line, $nested) {
                        foreach ($keys as $key) {
                            $where->orWhereRaw("({$parent} = ? AND {$line} = ? AND {$nested} = ?)",
                                [$key->parent_id, $key->line_id, $key->nested_id]);
                        }
                    });
                }
            }
            if ($mode !== 'rows') {
                $branch->select($mode === 'keys' ? $branch->columns[0] : DB::raw('1 AS movement'))
                    ->setBindings([], 'select');
            }
            $entry = $branch;
        }
        unset($entry);
        $union = array_shift($branches);
        foreach ($branches as $branch) {
            $union->unionAll($branch);
        }
        return DB::query()->fromSub($union, 'movements');
    }

    private function field(string $snapshot, array $keys): string
    {
        return 'COALESCE('.implode(', ', array_map(fn ($key) => JsonRows::value($snapshot, $key), $keys)).', NULL)';
    }

    private function amount(string $snapshot, string $qty): string
    {
        $total = $this->field($snapshot, ['total_harga', 'total_nilai', 'nilai_retur', 'TOTAL_HARGA', 'TOTAL_NILAI']);
        $price = $this->field($snapshot, ['harga_beli', 'harga_jual', 'harga_satuan', 'harga_modal_snapshot', 'harga_snapshot']);
        return "COALESCE({$total}, {$qty} * COALESCE({$price}, 0))";
    }

    private function project(Builder $query, int $source, string $date, string $parent, string $line, string $nested,
        string $code, string $status, string $product, string $name, string $unit, string $qty, string $amount, ?int $filter): array
    {
        $query->whereRaw("{$qty} > 0");
        if ($filter !== null) {
            $query->whereRaw("{$product} = ?", [$filter]);
        }
        $query->selectRaw("{$date} AS occurred_at, {$source} AS source_key, {$parent} AS parent_id,
            {$line} AS line_id, {$nested} AS nested_id")
            ->selectRaw("{$code} AS kode_nota, ? AS status,
            {$product} AS barang_id, {$name} AS nama_barang,
            UPPER(COALESCE(NULLIF({$unit}, ''), '-')) AS jenis_satuan, {$qty} AS qty,
            CASE WHEN COALESCE({$amount}, 0) < 0 THEN 0 ELSE COALESCE({$amount}, 0) END AS total_harga", [$status]);

        return [$query, [$parent, $line, $nested]];
    }

    private function dateFilter(Builder $query, string $column, ?CarbonInterface $from, ?CarbonInterface $to, bool $dateOnly = false): void
    {
        if ($from) {
            $query->where($column, '>=', $dateOnly ? $from->toDateString() : $from->copy()->startOfDay()->format('Y-m-d H:i:s'));
        }
        if ($to) {
            $query->where($column, '<', $dateOnly ? $to->copy()->addDay()->toDateString()
                : $to->copy()->startOfDay()->addDay()->format('Y-m-d H:i:s'));
        }
    }
}
