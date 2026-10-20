<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_closings', function (Blueprint $table) {
            $table->unsignedBigInteger('giro_receivable_cair')
                ->default(0)
                ->after('sales_credit_giro');
            $table->unsignedBigInteger('giro_payable_cair')
                ->default(0)
                ->after('giro_receivable_cair');
        });
    }

    public function down(): void
    {
        Schema::table('daily_closings', function (Blueprint $table) {
            $table->dropColumn(['giro_receivable_cair', 'giro_payable_cair']);
        });
    }
};
