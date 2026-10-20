<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barangs', function (Blueprint $table) {
            $table->integer('stok_sub')->nullable()->after('qtystok');
            $table->integer('stok_super_sub')->nullable()->after('stok_sub');
        });
    }

    public function down(): void
    {
        Schema::table('barangs', function (Blueprint $table) {
            $table->dropColumn(['stok_sub', 'stok_super_sub']);
        });
    }
};