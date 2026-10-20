<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kekurangan_barang_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kekurangan_barang_id')
                ->constrained('kekurangan_barangs')
                ->restrictOnDelete();
            $table->string('reference_code', 30)->unique();
            $table->string('resolution_type', 30)->index();
            $table->foreignId('outlet_id')->nullable()
                ->constrained('outlets')
                ->nullOnDelete();
            $table->foreignId('sales_id')->nullable()
                ->constrained('karyawans')
                ->nullOnDelete();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->dateTime('transaction_at');
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('status', 20)->default('active')->index();
            $table->text('catatan')->nullable();
            $table->json('info_process')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['transaction_at', 'resolution_type'], 'kekurangan_process_date_type_index');
        });

        Schema::table('kekurangan_barang_resolutions', function (Blueprint $table) {
            $table->foreignId('process_id')->nullable()->after('id')
                ->constrained('kekurangan_barang_processes')
                ->cascadeOnDelete();
        });

        if (Schema::hasIndex(
            'kekurangan_barang_resolutions',
            'kekurangan_barang_resolutions_reference_code_unique'
        )) {
            Schema::table('kekurangan_barang_resolutions', function (Blueprint $table) {
                $table->dropUnique('kekurangan_barang_resolutions_reference_code_unique');
            });
        }

        if (!Schema::hasIndex(
            'kekurangan_barang_resolutions',
            'kekurangan_resolution_reference_index'
        )) {
            Schema::table('kekurangan_barang_resolutions', function (Blueprint $table) {
                $table->index('reference_code', 'kekurangan_resolution_reference_index');
            });
        }

        $legacyReferences = DB::table('kekurangan_barang_resolutions')
            ->whereNull('process_id')
            ->select('reference_code')
            ->distinct()
            ->pluck('reference_code');

        foreach ($legacyReferences as $reference) {
            $rows = DB::table('kekurangan_barang_resolutions')
                ->where('reference_code', $reference)
                ->orderBy('id')
                ->get();
            $first = $rows->first();
            if (!$first) {
                continue;
            }

            $shortageId = DB::table('kekurangan_barang_items')
                ->where('id', $first->item_id)
                ->value('kekurangan_barang_id');
            if (!$shortageId) {
                continue;
            }

            $processId = DB::table('kekurangan_barang_processes')->insertGetId([
                'kekurangan_barang_id' => $shortageId,
                'reference_code' => $reference,
                'resolution_type' => $first->resolution_type,
                'outlet_id' => $first->outlet_id,
                'sales_id' => $first->sales_id,
                'user_id' => $first->user_id,
                'transaction_at' => $first->created_at ?? now(),
                'total_amount' => (int) $rows->sum('total_harga'),
                'status' => 'active',
                'catatan' => $first->catatan,
                'info_process' => json_encode([
                    'migrated_from' => 'legacy_resolution',
                    'reference_code' => $reference,
                ]),
                'created_at' => $first->created_at ?? now(),
                'updated_at' => now(),
            ]);

            DB::table('kekurangan_barang_resolutions')
                ->where('reference_code', $reference)
                ->update(['process_id' => $processId]);
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex(
            'kekurangan_barang_resolutions',
            'kekurangan_resolution_reference_index'
        )) {
            Schema::table('kekurangan_barang_resolutions', function (Blueprint $table) {
                $table->dropIndex('kekurangan_resolution_reference_index');
            });
        }

        Schema::table('kekurangan_barang_resolutions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('process_id');
        });

        Schema::dropIfExists('kekurangan_barang_processes');
    }
};
