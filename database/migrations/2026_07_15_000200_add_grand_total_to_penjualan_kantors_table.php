<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Runs after penjualan_kantors has been created.
    public function up(): void
    {
        Schema::table('penjualan_kantors', function (Blueprint $table) {
            $table->integer('grand_total')->nullable()->after('outlet_id');
        });
    }

    public function down(): void
    {
        Schema::table('penjualan_kantors', function (Blueprint $table) {
            $table->dropColumn('grand_total');
        });
    }
};
