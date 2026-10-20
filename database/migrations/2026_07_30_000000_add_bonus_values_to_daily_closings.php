<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_closings', function (Blueprint $table) {
            $table->unsignedBigInteger('purchase_bonus_value')
                ->default(0)
                ->after('other_expenses');
            $table->unsignedBigInteger('sales_bonus_value')
                ->default(0)
                ->after('purchase_bonus_value');
        });

        $this->backfillBonusSnapshots('pembelian_barangs');
        $this->backfillBonusSnapshots('tbl_belibarang');
        $this->backfillBonusSnapshots('tbl_penjualankantor');
    }

    public function down(): void
    {
        Schema::table('daily_closings', function (Blueprint $table) {
            $table->dropColumn([
                'purchase_bonus_value',
                'sales_bonus_value',
            ]);
        });
    }

    private function backfillBonusSnapshots(string $table): void
    {
        $modalPrices = [];

        DB::table($table)
            ->whereNotNull('bonus')
            ->select(['id', 'bonus'])
            ->orderBy('id')
            ->chunkById(200, function ($records) use ($table, &$modalPrices) {
                foreach ($records as $record) {
                    $bonuses = json_decode((string) $record->bonus, true);
                    if (!is_array($bonuses)) {
                        continue;
                    }

                    $changed = false;
                    foreach ($bonuses as &$bonus) {
                        if (!is_array($bonus)
                            || array_key_exists('harga_modal_snapshot', $bonus)) {
                            continue;
                        }

                        $barangId = (int) ($bonus['barang_id'] ?? 0);
                        if ($barangId < 1) {
                            continue;
                        }

                        if (!array_key_exists($barangId, $modalPrices)) {
                            $modalPrices[$barangId] = (int) (
                                DB::table('barangs')
                                    ->where('id', $barangId)
                                    ->value('harga_modal') ?? 0
                            );
                        }

                        $bonus['harga_modal_snapshot'] = $modalPrices[$barangId];
                        $bonus['total_nilai'] = $modalPrices[$barangId]
                            * (int) ($bonus['qty'] ?? 0);
                        $changed = true;
                    }
                    unset($bonus);

                    if ($changed) {
                        DB::table($table)
                            ->where('id', $record->id)
                            ->update(['bonus' => json_encode($bonuses)]);
                    }
                }
            });
    }
};
