<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_proseskelebihanbarang', function (Blueprint $table) {
            $table->string('TIPE_PROSES', 30)->default('return_stock')->after('KD_NOTA_KB');
            $table->string('KD_NOTA_PROSES', 40)->nullable()->after('TIPE_PROSES');
            $table->unsignedBigInteger('ID_OUTLET')->nullable()->after('KD_NOTA_PROSES');
            $table->unsignedBigInteger('TOTAL_HARGA')->default(0)->after('ID_OUTLET');
            $table->foreign('ID_OUTLET', 'proses_kelebihan_outlet_fk')
                ->references('id')->on('outlets')->nullOnDelete();
            $table->index(['TIPE_PROSES', 'TGL_TRANSAKSI'], 'proses_kelebihan_type_date_idx');
            $table->unique('KD_NOTA_PROSES', 'proses_kelebihan_code_unique');
        });

        Schema::table('tbl_keranjangproseskelebihan', function (Blueprint $table) {
            $table->unsignedBigInteger('HARGA_JUAL')->default(0)->after('QTY');
            $table->unsignedBigInteger('TOTAL_HARGA')->default(0)->after('HARGA_JUAL');
        });
    }

    public function down(): void
    {
        Schema::table('tbl_keranjangproseskelebihan', function (Blueprint $table) {
            $table->dropColumn(['HARGA_JUAL', 'TOTAL_HARGA']);
        });

        Schema::table('tbl_proseskelebihanbarang', function (Blueprint $table) {
            $table->dropForeign('proses_kelebihan_outlet_fk');
            $table->dropIndex('proses_kelebihan_type_date_idx');
            $table->dropUnique('proses_kelebihan_code_unique');
            $table->dropColumn(['TIPE_PROSES', 'KD_NOTA_PROSES', 'ID_OUTLET', 'TOTAL_HARGA']);
        });
    }
};
