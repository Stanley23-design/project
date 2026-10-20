<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barangs', function (Blueprint $table) {
            $table->unsignedBigInteger('harga_jual_dus')->default(0)->after('harga_modal');
            $table->unsignedBigInteger('harga_jual_pack')->default(0)->after('harga_jual_dus');
            $table->unsignedBigInteger('harga_jual_pcs')->default(0)->after('harga_jual_pack');
        });

        DB::table('barangs')->update([
            'harga_jual_dus' => DB::raw('harga_modal'),
        ]);
    }

    public function down(): void
    {
        Schema::table('barangs', function (Blueprint $table) {
            $table->dropColumn([
                'harga_jual_dus',
                'harga_jual_pack',
                'harga_jual_pcs',
            ]);
        });
    }
};
