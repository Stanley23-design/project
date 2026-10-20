<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operational_expense_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barang_keluar_id')
                ->constrained('tbl_barangkeluar')
                ->restrictOnDelete();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('nama_user', 100)->nullable();
            $table->unsignedBigInteger('amount_before')->default(0);
            $table->unsignedBigInteger('amount_after')->default(0);
            $table->bigInteger('amount_delta');
            $table->json('details')->nullable();
            $table->timestamps();

            $table->index(['created_at', 'barang_keluar_id'], 'operational_expense_input_index');
        });

        $existingCosts = DB::table('tbl_barangkeluar')
            ->whereNotNull('BIAYA_OPERASIONAL')
            ->where('BIAYA_OPERASIONAL', '!=', '[]')
            ->select([
                'id',
                'ID_ADMIN',
                'BIAYA_OPERASIONAL',
                'created_at',
                'updated_at',
            ])
            ->get();

        foreach ($existingCosts as $record) {
            $items = json_decode((string) $record->BIAYA_OPERASIONAL, true);
            if (!is_array($items)) {
                continue;
            }

            $total = (int) collect($items)->sum(
                fn ($item) => (int) ($item['harga'] ?? 0)
            );
            if ($total <= 0) {
                continue;
            }

            $inputAt = $record->updated_at ?? $record->created_at ?? now();
            DB::table('operational_expense_entries')->insert([
                'barang_keluar_id' => $record->id,
                'user_id' => $record->ID_ADMIN,
                'nama_user' => null,
                'amount_before' => 0,
                'amount_after' => $total,
                'amount_delta' => $total,
                'details' => json_encode([
                    'source' => 'migration_backfill',
                    'items' => $items,
                ]),
                'created_at' => $inputAt,
                'updated_at' => $inputAt,
            ]);
        }

        Schema::create('daily_closings', function (Blueprint $table) {
            $table->id();
            $table->date('closing_date')->unique();
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->unsignedBigInteger('purchases_cash_transfer')->default(0);
            $table->unsignedBigInteger('purchases_credit_giro')->default(0);
            $table->unsignedBigInteger('sales_cash_transfer')->default(0);
            $table->unsignedBigInteger('sales_credit_giro')->default(0);
            $table->unsignedBigInteger('receivable_payments')->default(0);
            $table->unsignedBigInteger('payable_payments')->default(0);
            $table->unsignedBigInteger('sales_expenses')->default(0);
            $table->bigInteger('operational_expenses')->default(0);
            $table->unsignedBigInteger('other_expenses')->default(0);
            $table->unsignedBigInteger('total_inflow')->default(0);
            $table->bigInteger('total_outflow')->default(0);
            $table->bigInteger('fresh_money')->default(0);
            $table->json('transaction_counts')->nullable();
            $table->json('calculation_details')->nullable();
            $table->foreignId('closed_by')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('closed_by_name', 100);
            $table->dateTime('closed_at');
            $table->timestamps();

            $table->index(['closing_date', 'closed_at'], 'daily_closing_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_closings');
        Schema::dropIfExists('operational_expense_entries');
    }
};
