<?php

namespace App\Services;

use App\FinancialBalanceService;
use App\Models\FinancialBalance;
use App\Models\PenjualanKantor;
use App\Models\PenjualanSales;
use App\Models\TblBelibarang;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Explicit maintenance only: reports must never reconcile financial history. */
class FinancialBalanceReconciler
{
    private const SOURCES = [
        'penjualan_kantor' => ['penjualan_kantors', 'piutang'],
        'penjualan_sales' => ['penjualan_sales', 'piutang'],
        'barang_masuk' => ['tbl_belibarang', 'utang'],
    ];

    public function inspect(): array
    {
        $report = ['eligible' => 0, 'missing' => 0, 'inconsistent' => 0, 'protected' => 0, 'examples' => []];
        foreach (self::SOURCES as $type => [$table, $account]) {
            $query = $this->sources($type);
            $report['eligible'] += (clone $query)->count();
            $report['missing'] += (clone $query)->whereNull('b.id')->count();
            $different = $this->differences(clone $query);
            $report['inconsistent'] += (clone $different)->whereNotNull('b.id')->count();
            $report['protected'] += $this->protected(clone $different)->count();
            $examples = $different->select('s.source_id', 's.source_code', 'b.id as balance_id')
                ->orderBy('s.source_id')->limit(10)->get();
            foreach ($examples as $row) {
                $report['examples'][] = ['source_type' => $type] + (array) $row;
            }
        }

        return $report;
    }

    public function repair(): array
    {
        $report = $this->inspect();
        $report['repaired'] = 0;
        foreach (self::SOURCES as $type => [$table, $account]) {
            $this->differences($this->sources($type))
                ->select('s.source_id')->orderBy('s.source_id')
                ->chunkById(200, function ($rows) use ($type, $account, &$report) {
                    foreach ($rows as $row) {
                        DB::transaction(function () use ($row, $type, $account, &$report) {
                            $model = match ($type) {
                                'penjualan_kantor' => PenjualanKantor::class,
                                'penjualan_sales' => PenjualanSales::class,
                                'barang_masuk' => TblBelibarang::class,
                            };
                            $source = $model::query()->lockForUpdate()->find($row->source_id);
                            if (!$source) {
                                return;
                            }
                            $balance = FinancialBalance::query()->where('account_type', $account)
                                ->where('source_type', $type)->where('source_id', $row->source_id)
                                ->lockForUpdate()->first();
                            // Never reclassify an instrument or overwrite applied history.
                            if ($balance && ($balance->paid_amount > 0 || $balance->deduction_amount > 0
                                || $balance->pelunasans()->exists() || $balance->potongNotas()->exists()
                                || $balance->giroHolds()->exists())) {
                                return;
                            }
                            $service = app(FinancialBalanceService::class);
                            match ($type) {
                                'penjualan_kantor' => $service->syncOfficeSale($source),
                                'penjualan_sales' => $service->syncRouteSale($source),
                                'barang_masuk' => $service->syncPurchase($source),
                            };
                            $report['repaired']++;
                        });
                    }
                }, 's.source_id', 'source_id');
        }

        $report['after'] = $this->inspect();

        return $report;
    }

    private function sources(string $type): Builder
    {
        [$table, $account] = self::SOURCES[$type];
        $query = DB::table($table.' as n');
        if ($type === 'penjualan_kantor') {
            $query->join('tbl_penjualankantor as m', function ($join) {
                $join->on('m.kd_nota_beli', '=', 'n.kd_nota_beli')
                    ->whereRaw('m.id = (SELECT MIN(first_meta.id) FROM tbl_penjualankantor first_meta WHERE first_meta.kd_nota_beli = n.kd_nota_beli)');
            });
            $paymentAlias = 'm';
            $code = 'n.kd_nota_beli';
            $amount = 'n.grand_total';
        } else {
            $paymentAlias = 'n';
            $code = 'n.kd_nota_p';
            $amount = 'n.total_bayar';
        }
        $query->leftJoin('jenis_pembayarans as p', 'p.id', '=', $paymentAlias.'.jenis_pembayaran_id')
            ->where($paymentAlias.'.sts_batal', false)
            ->where(function ($q) use ($paymentAlias) {
                $q->where($paymentAlias.'.sts_lunas', false)
                    ->orWhere(function ($immediate) {
                        foreach (['cash', 'tunai', 'kas', 'transfer'] as $name) {
                            $immediate->orWhereRaw('LOWER(COALESCE(p.nama_jenis, ?)) LIKE ?', ['', '%'.$name.'%']);
                        }
                    });
            });
        $partyColumn = $type === 'barang_masuk' ? 'n.distributor_id' : 'n.outlet_id';
        if ($type === 'barang_masuk') {
            $query->leftJoin('distributors as party', 'party.id', '=', $partyColumn);
            $partyName = 'COALESCE(party.nama_distributor, n.nama_distributor)';
            $date = 'COALESCE((SELECT header.created_at FROM pembelian_barangs header WHERE header.kd_nota_p = n.kd_nota_p ORDER BY header.id LIMIT 1), n.created_at)';
        } else {
            $query->leftJoin('outlets as party', 'party.id', '=', $partyColumn);
            $partyName = 'party.nama_outlet';
            $date = 'n.tanggal_penjualan';
        }
        $source = $query->selectRaw("n.id as source_id, {$code} as source_code, {$amount} as original_amount,
            p.nama_jenis as payment_type, {$partyColumn} as party_id, {$partyName} as party_name,
            {$date} as transaction_date, COALESCE({$paymentAlias}.tgl_cairkredit, {$paymentAlias}.tgl_cairgiro) as due_date");

        return DB::query()->fromSub($source, 's')
            ->leftJoin('financial_balances as b', function ($join) use ($type, $account) {
                $join->on('b.source_id', '=', 's.source_id')
                    ->where('b.source_type', '=', $type)->where('b.account_type', '=', $account);
            });
    }

    private function differences(Builder $query): Builder
    {
        return $query->where(function ($q) {
            $q->whereNull('b.id')->orWhereColumn('b.source_code', '<>', 's.source_code')
                ->orWhereColumn('b.original_amount', '<>', 's.original_amount')
                ->orWhereRaw("COALESCE(b.payment_type, '') <> COALESCE(s.payment_type, '')")
                ->orWhereRaw('COALESCE(b.outlet_id, b.distributor_id, 0) <> COALESCE(s.party_id, 0)')
                ->orWhereRaw("COALESCE(b.party_name, '') <> COALESCE(s.party_name, '')")
                ->orWhereRaw("COALESCE(b.transaction_date, '') <> COALESCE(s.transaction_date, '')")
                // Maintenance-only normalization: DATE values may be stored with midnight by date casts.
                ->orWhereRaw("COALESCE(SUBSTR(b.due_date, 1, 10), '') <> COALESCE(SUBSTR(s.due_date, 1, 10), '')")
                ->orWhereRaw('b.remaining_amount <> CASE WHEN b.original_amount > b.paid_amount + b.deduction_amount THEN b.original_amount - b.paid_amount - b.deduction_amount ELSE 0 END')
                ->orWhereRaw("b.status <> CASE WHEN b.remaining_amount = 0 THEN 'lunas' WHEN b.paid_amount + b.deduction_amount > 0 THEN 'sebagian' ELSE 'belum_lunas' END");
        });
    }

    private function protected(Builder $query): Builder
    {
        return $query->whereNotNull('b.id')->where(function ($q) {
            $q->where('b.paid_amount', '>', 0)->orWhere('b.deduction_amount', '>', 0);
            foreach (['pelunasans', 'potong_notas', 'giro_holds'] as $table) {
                $q->orWhereExists(fn ($history) => $history->selectRaw('1')->from($table)
                    ->whereColumn($table.'.financial_balance_id', 'b.id'));
            }
        });
    }
}
