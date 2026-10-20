<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kekurangan_barangs', function (Blueprint $table) {
            $table->index('barang_keluar_id', 'kekurangan_barangs_route_index');
            $table->dropUnique('kekurangan_barangs_barang_keluar_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('kekurangan_barangs', function (Blueprint $table) {
            $table->dropIndex('kekurangan_barangs_route_index');
            $table->unique('barang_keluar_id', 'kekurangan_barangs_barang_keluar_id_unique');
        });
    }
};
