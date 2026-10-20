<?php

namespace App\Console\Commands;

use App\Models\Barang;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecalculateBarangUnitPricesCommand extends Command
{
    protected $signature = 'barang:recalculate-unit-prices {--apply : Save the calculated Pack and Pcs prices}';

    protected $description = 'Derive existing Data Barang Pack and Pcs selling prices from the Dus price';

    public function handle(): int
    {
        $count = 0;

        Barang::query()->with('satuan')->chunkById(500, function ($barangs) use (&$count): void {
            $updates = [];

            foreach ($barangs as $barang) {
                $packPerDus = (int) ($barang->satuan?->pack ?? 0);
                $pcsPerDus = (int) ($barang->satuan?->pcs ?? 0);
                $prices = Barang::unitSalePricesFromDus(
                    (int) ($barang->harga_jual_dus ?? 0),
                    $barang->satuan,
                );

                $updates[] = [
                    'id' => $barang->id,
                    'harga_jual_pack' => $packPerDus > 0 ? $prices['harga_jual_pack'] : (int) ($barang->harga_jual_pack ?? 0),
                    'harga_jual_pcs' => $pcsPerDus > 0 ? $prices['harga_jual_pcs'] : (int) ($barang->harga_jual_pcs ?? 0),
                ];
            }

            $count += count($updates);

            if (! $this->option('apply')) {
                return;
            }

            DB::transaction(fn () => $this->updatePriceChunk($updates));
        });

        if ($this->option('apply')) {
            $this->info("Harga jual Pack dan Pcs diperbarui untuk {$count} data barang.");
        } else {
            $this->info("{$count} data barang siap dihitung ulang. Jalankan dengan --apply untuk menyimpan perubahan.");
        }

        return self::SUCCESS;
    }

    private function updatePriceChunk(array $updates): void
    {
        if ($updates === []) {
            return;
        }

        $grammar = DB::connection()->getQueryGrammar();
        $id = $grammar->wrap('id');
        $pack = $grammar->wrap('harga_jual_pack');
        $pcs = $grammar->wrap('harga_jual_pcs');
        $table = $grammar->wrapTable('barangs');
        $packCase = "CASE {$id}";
        $pcsCase = "CASE {$id}";
        $bindings = [];

        foreach ($updates as $update) {
            $packCase .= ' WHEN ? THEN ?';
            $bindings[] = $update['id'];
            $bindings[] = $update['harga_jual_pack'];
        }
        $packCase .= ' END';

        foreach ($updates as $update) {
            $pcsCase .= ' WHEN ? THEN ?';
            $bindings[] = $update['id'];
            $bindings[] = $update['harga_jual_pcs'];
        }
        $pcsCase .= ' END';

        $ids = array_column($updates, 'id');
        $idPlaceholders = implode(', ', array_fill(0, count($ids), '?'));

        DB::update(
            "UPDATE {$table} SET {$pack} = {$packCase}, {$pcs} = {$pcsCase} WHERE {$id} IN ({$idPlaceholders})",
            [...$bindings, ...$ids],
        );
    }
}
