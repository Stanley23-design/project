<?php

namespace App\Services;

use App\Models\Barang;
use App\Queries\StockMovementQuery;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

class BarangStockHistoryService
{
    public function paginate(?Barang $barang, ?Carbon $from, ?Carbon $to, int $perPage): LengthAwarePaginator
    {
        $query = app(StockMovementQuery::class);
        $count = $query->query($barang?->id, $from, $to, 'count')->count();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $keys = $query->query($barang?->id, $from, $to, 'keys')
            ->orderByDesc('occurred_at')->orderByDesc('source_key')->orderByDesc('parent_id')
            ->orderByDesc('line_id')->orderByDesc('nested_id')->forPage($page, $perPage)->get();
        $details = $keys->isEmpty() ? collect() : $query->query($barang?->id, $from, $to, 'rows', $keys->all())
            ->orderByDesc('occurred_at')->orderByDesc('source_key')->orderByDesc('parent_id')
            ->orderByDesc('line_id')->orderByDesc('nested_id')->get();
        $items = $details->map(fn ($row) => [
            'date' => Carbon::parse($row->occurred_at),
            'nama_barang' => $row->nama_barang ?? $barang?->nama_barang ?? '-',
            'jenis_satuan' => $row->jenis_satuan,
            'qty' => (int) $row->qty,
            'kode_nota' => trim((string) ($row->kode_nota ?: '-')),
            'status' => $row->status,
            'total_harga' => (int) $row->total_harga,
        ]);

        return new LengthAwarePaginator($items, $count, $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query(),
        ]);
    }
}
