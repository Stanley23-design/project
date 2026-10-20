<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tbl_biayapengeluaran', function (Blueprint $table) {
            $table->id();
            $table->string('KD_NOTA_BK', 40)->unique();
            $table->foreignId('ID_ADMIN')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('NAMA_ADMIN', 100);
            $table->string('CATATAN', 500)->nullable();
            $table->date('TGL_TRANSAKSI');
            $table->time('WKT_TRANSAKSI');
            $table->unsignedBigInteger('TOTAL_BAYAR');
            $table->timestamps();

            $table->index(['TGL_TRANSAKSI', 'KD_NOTA_BK'], 'biayapengeluaran_date_code_index');
        });

        Schema::create('tbl_keranjangbiayapengeluaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('BIAYA_KELUAR_ID')
                ->constrained('tbl_biayapengeluaran')
                ->cascadeOnDelete();
            $table->string('KD_NOTA_BK', 40)->index();
            $table->string('NAMA_KOMPONEN', 150);
            $table->unsignedBigInteger('HARGA');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_keranjangbiayapengeluaran');
        Schema::dropIfExists('tbl_biayapengeluaran');
    }
};
