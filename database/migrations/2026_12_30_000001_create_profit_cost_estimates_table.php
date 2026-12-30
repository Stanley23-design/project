<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('profit_cost_estimates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('barang_id')->unique();
            $table->bigInteger('harga_modal');
            $table->integer('pack_factor');
            $table->integer('pcs_factor');
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('captured_at');
        });
        $capturedAt = now();
        DB::transaction(function () use ($capturedAt) {
            DB::table('barangs as b')->leftJoin('satuans as s', 's.id', '=', 'b.id_satuan')
                ->whereNotNull('b.harga_modal')->select(['b.id', 'b.harga_modal', 's.pack', 's.pcs'])->orderBy('b.id')
                ->chunk(500, function ($rows) use ($capturedAt) {
                    DB::table('profit_cost_estimates')->insert($rows->map(fn ($row) => [
                        'barang_id' => $row->id, 'harga_modal' => $row->harga_modal,
                        'pack_factor' => (int) ($row->pack ?? 0), 'pcs_factor' => (int) ($row->pcs ?? 0),
                        'period_start' => '2026-10-01', 'period_end' => '2026-12-31', 'captured_at' => $capturedAt,
                    ])->all());
                });
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profit_cost_estimates');
    }
};
