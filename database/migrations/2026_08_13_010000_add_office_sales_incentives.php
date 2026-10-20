<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_incentive_settings', function (Blueprint $table) {
            $table->decimal('office_cash_transfer_percent', 7, 4)
                ->default(0)->after('credit_giro_percent');
            $table->decimal('office_credit_giro_percent', 7, 4)
                ->default(0)->after('office_cash_transfer_percent');
        });

        Schema::table('penjualan_kantors', function (Blueprint $table) {
            $table->boolean('insentif_enabled')->default(false)->after('grand_total');
            $table->decimal('insentif_rate', 7, 4)->default(0)->after('insentif_enabled');
        });

        Schema::table('sales_incentive_earnings', function (Blueprint $table) {
            $table->foreignId('penjualan_sales_id')->nullable()->change();
            $table->foreignId('penjualan_kantor_id')->nullable()
                ->after('penjualan_sales_id')
                ->constrained('penjualan_kantors')->cascadeOnDelete();
            $table->string('sale_channel', 20)->default('sales')
                ->after('penjualan_kantor_id');
            $table->index(
                ['penjualan_kantor_id', 'earning_type'],
                'sales_incentive_office_type_index'
            );
            $table->index(
                ['sale_channel', 'earned_at'],
                'sales_incentive_channel_date_index'
            );
        });
    }

    public function down(): void
    {
        DB::table('sales_incentive_earnings')
            ->where('sale_channel', 'kantor')
            ->delete();

        Schema::table('sales_incentive_earnings', function (Blueprint $table) {
            $table->dropIndex('sales_incentive_office_type_index');
            $table->dropIndex('sales_incentive_channel_date_index');
            $table->dropConstrainedForeignId('penjualan_kantor_id');
            $table->dropColumn('sale_channel');
            $table->foreignId('penjualan_sales_id')->nullable(false)->change();
        });

        Schema::table('penjualan_kantors', function (Blueprint $table) {
            $table->dropColumn(['insentif_enabled', 'insentif_rate']);
        });

        Schema::table('sales_incentive_settings', function (Blueprint $table) {
            $table->dropColumn([
                'office_cash_transfer_percent',
                'office_credit_giro_percent',
            ]);
        });
    }
};
