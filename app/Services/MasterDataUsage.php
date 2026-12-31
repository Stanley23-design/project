<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\KelebihanBarangItem;
use App\Models\Outlet;
use App\Models\ReturBarangProcess;
use App\Models\ReturBarangProcessItem;
use App\Models\ReturStock;
use App\Models\TblBarangkeluar;
use App\Queries\JsonRows;
use App\Queries\StockMovementQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MasterDataUsage
{
    public static function requireActive(Barang|Outlet $record, string $field): void
    {
        if (!$record->is_active) {
            throw ValidationException::withMessages([
                $field => $record instanceof Barang
                    ? 'Barang yang dipilih nonaktif. Aktifkan kembali sebelum membuat transaksi baru.'
                    : 'Outlet yang dipilih nonaktif. Aktifkan kembali sebelum membuat transaksi baru.',
            ]);
        }
    }

    public static function stockLocation(Barang $barang, bool $includeWarehouse = true): ?string
    {
        if ($includeWarehouse && max((int) $barang->qtystok, (int) $barang->stok_sub, (int) $barang->stok_super_sub) > 0) {
            return 'stok gudang';
        }

        if ($barang->barangKeluarItems()->where('SISA_QTY', '>', 0)
            ->whereHas('barangKeluar', fn ($route) => $route->where('CLOSING', TblBarangkeluar::STATUS_BELUM_CLOSING))
            ->exists() || self::legacyDispatchReferences($barang->id, true)) {
            return 'Barang Keluar yang belum closing';
        }

        $hasExcess = KelebihanBarangItem::where('ID_BARANG', $barang->id)
            ->whereHas('header', fn ($header) => $header->where('STS_BATAL', false))
            ->withProcessedQuantity()
            ->cursor()
            ->contains(fn (KelebihanBarangItem $item) => $item->remainingQuantity() > 0);
        if ($hasExcess) {
            return 'stok Kelebihan Barang yang belum diproses';
        }

        if (ReturStock::where('barang_id', $barang->id)->where('qty_sisa', '>', 0)->exists()) {
            return 'Retur Stok';
        }

        if (ReturBarangProcessItem::where('barang_id', $barang->id)
            ->whereRaw('qty > qty_terjual + qty_dikembalikan')
            ->whereHas('process', fn ($process) => $process
                ->where('process_type', ReturBarangProcess::TYPE_RESALE)
                ->where('status', ReturBarangProcess::STATUS_ACTIVE))
            ->exists()) {
            return 'stok retur yang disiapkan untuk Penjualan Sales';
        }

        return null;
    }

    public static function outletHasHistory(Outlet $outlet): bool
    {
        return self::hasReferences($outlet->id, [
            'penjualan_kantors' => 'outlet_id', 'penjualan_sales' => 'outlet_id',
            'financial_balances' => 'outlet_id', 'retur_barangs' => 'outlet_id',
            'retur_barang_processes' => 'outlet_id', 'kekurangan_barang_processes' => 'outlet_id',
            'kekurangan_barang_resolutions' => 'outlet_id', 'tbl_proseskelebihanbarang' => 'ID_OUTLET',
        ]);
    }

    public static function barangHasHistory(Barang $barang): bool
    {
        return self::hasReferences($barang->id, [
            'tbl_keranjangbarangkeluar' => 'ID_BARANG', 'penjualan_sales_items' => 'barang_id',
            'penjualan_sales_bonuses' => 'barang_id', 'penjualan_sales_item_bonuses' => 'barang_id',
            'penjualan_sales_retur_items' => 'barang_id', 'retur_barang_items' => 'barang_id',
            'retur_barang_process_items' => 'barang_id', 'retur_stocks' => 'barang_id',
            'potong_nota_items' => 'barang_id', 'kekurangan_barang_items' => 'barang_id',
            'tbl_keranjang_kelebihanbarang' => 'ID_BARANG', 'tbl_keranjangproseskelebihan' => 'ID_BARANG',
        ]) || self::legacyDispatchReferences($barang->id, false)
            || app(StockMovementQuery::class)->query($barang->id, null, null, 'count')->exists();
    }

    private static function legacyDispatchReferences(int $productId, bool $withRemainingStock): bool
    {
        $query = TblBarangkeluar::query()->whereDoesntHave('items')
            ->crossJoin(DB::raw(JsonRows::source('tbl_barangkeluar', 'INFO_BARANGKELUAR', '$[*]', 'legacy')))
            ->whereRaw(JsonRows::integer(JsonRows::value('legacy.value', 'barang_id')).' = ?', [$productId]);

        if ($withRemainingStock) {
            $query->where('CLOSING', TblBarangkeluar::STATUS_BELUM_CLOSING)
                ->leftJoin(DB::raw(JsonRows::source('tbl_barangkeluar', 'SISA_STOK', '$[*]', 'remaining')), function ($join) {
                    $join->on(DB::raw(JsonRows::ordinal('legacy')), '=', DB::raw(JsonRows::ordinal('remaining')));
                })
                ->whereRaw('COALESCE('.JsonRows::integer(JsonRows::value('remaining.value', 'qty')).', '
                    .JsonRows::integer(JsonRows::value('legacy.value', 'qty')).', 0) > 0');
        }

        return $query->exists();
    }

    private static function hasReferences(int $id, array $references): bool
    {
        foreach ($references as $table => $column) {
            if (DB::table($table)->where($column, $id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
