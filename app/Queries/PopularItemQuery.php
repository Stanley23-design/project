<?php

namespace App\Queries;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class PopularItemQuery
{
    public function totals(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $sales = DB::table('penjualan_sales_items as i')->join('penjualan_sales as n', 'n.id', '=', 'i.penjualan_sales_id')
            ->leftJoin('barangs as p', 'p.id', '=', 'i.barang_id')->where('n.sts_batal', false);
        ReportDateRange::apply($sales, 'n.tanggal_penjualan', $from->toDateString(), $to->toDateString());
        $name = 'COALESCE(p.nama_barang, '.JsonRows::value('i.info_barang', 'nama_barang').', '.JsonRows::value('i.info_barang', 'nama').')';
        $sales->selectRaw("i.barang_id, TRIM({$name}) AS name, i.qty, 0 AS source_rank, i.id AS parent_id, 0 AS line_id");
        $office = DB::table('penjualan_kantors as n')->crossJoin(DB::raw(JsonRows::source('n', 'n.items', '$[*]', 'j')))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tbl_penjualankantor as m')
                ->whereColumn('m.kd_nota_beli', 'n.kd_nota_beli')->where('m.sts_batal', true));
        ReportDateRange::apply($office, 'n.tanggal_penjualan', $from->toDateString(), $to->toDateString());
        $office->selectRaw(JsonRows::integer(JsonRows::value('j.value', 'barang_id')).' AS barang_id, TRIM(COALESCE('
            .JsonRows::value('j.value', 'nama_barang').', '.JsonRows::value('j.value', 'nama').')) AS name, '
            .JsonRows::integer('COALESCE('.JsonRows::value('j.value', 'qty').', 0)').' AS qty, 1 AS source_rank, n.id AS parent_id, '.JsonRows::ordinal('j').' AS line_id');
        $lines = DB::query()->fromSub($sales->unionAll($office), 'lines')->where('qty', '>', 0)->where('name', '<>', '');
        $textId = DB::getDriverName() === 'sqlite' ? 'CAST(barang_id AS TEXT)' : 'CAST(barang_id AS CHAR)';
        $identity = DB::getDriverName() === 'sqlite'
            ? "CASE WHEN COALESCE(barang_id, 0) <> 0 THEN 'id:' || {$textId} ELSE 'name:' || LOWER(name) END"
            : "CASE WHEN COALESCE(barang_id, 0) <> 0 THEN CONCAT('id:', {$textId}) ELSE CONCAT('name:', LOWER(name)) END";
        $numbered = $lines->selectRaw("name, SUM(qty) OVER (PARTITION BY {$identity}) AS qty,
            ROW_NUMBER() OVER (PARTITION BY {$identity} ORDER BY source_rank, parent_id, line_id) AS position");
        return DB::query()->fromSub($numbered, 'ranked')->where('position', 1)->get(['name', 'qty']);
    }
}
