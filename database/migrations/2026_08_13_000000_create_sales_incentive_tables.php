<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_incentive_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('cash_transfer_percent', 7, 4)->default(0);
            $table->decimal('credit_giro_percent', 7, 4)->default(0);
            $table->foreignId('updated_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('sales_incentive_settings')->insert([
            'id' => 1,
            'cash_transfer_percent' => 0,
            'credit_giro_percent' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('penjualan_sales', function (Blueprint $table) {
            $table->boolean('insentif_enabled')->default(false)->after('intensif');
            $table->decimal('insentif_rate', 7, 4)->default(0)->after('insentif_enabled');
        });

        Schema::create('sales_incentive_earnings', function (Blueprint $table) {
            $table->id();
            $table->string('source_key', 60)->unique();
            $table->foreignId('penjualan_sales_id')
                ->constrained('penjualan_sales')->cascadeOnDelete();
            $table->foreignId('pelunasan_id')->nullable()
                ->constrained('pelunasans')->restrictOnDelete();
            $table->foreignId('sales_id')->nullable()
                ->constrained('karyawans')->nullOnDelete();
            $table->string('sales_name', 150);
            $table->string('nota_code', 40);
            $table->string('pelunasan_code', 40)->nullable();
            $table->string('earning_type', 30);
            $table->string('payment_type', 50)->nullable();
            $table->dateTime('earned_at');
            $table->unsignedBigInteger('base_amount');
            $table->decimal('rate_percent', 7, 4);
            $table->unsignedBigInteger('incentive_amount');
            $table->timestamps();

            $table->index(['earned_at', 'sales_id'], 'sales_incentive_date_sales_index');
            $table->index(['penjualan_sales_id', 'earning_type'], 'sales_incentive_sale_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_incentive_earnings');

        Schema::table('penjualan_sales', function (Blueprint $table) {
            $table->dropColumn(['insentif_enabled', 'insentif_rate']);
        });

        Schema::dropIfExists('sales_incentive_settings');
    }
};
