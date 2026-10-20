<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tbl_barangkeluar', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('NO_NOTA_K');
            $table->string('KD_NOTA_K', 20)->unique();
            $table->text('KD_NOTA_PS')->nullable();
            $table->foreignId('ID_WILAYAH')->nullable()
                ->constrained('wilayahs')
                ->nullOnDelete();
            $table->foreignId('ID_ADMIN')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('ID_SUPIR')->nullable()
                ->constrained('karyawans')
                ->nullOnDelete();
            $table->foreignId('ID_SALES')->nullable()
                ->constrained('karyawans')
                ->nullOnDelete();
            $table->foreignId('ID_HELPER')->nullable()
                ->constrained('karyawans')
                ->nullOnDelete();
            $table->string('CATATAN', 500)->nullable();
            $table->date('TGL_TRANSAKSI');
            $table->time('WKT_TRANSAKSI');
            $table->unsignedBigInteger('UANG_TITIPAN')->default(0);
            $table->string('NO_PLAT', 20)->nullable();
            $table->unsignedTinyInteger('CLOSING')->default(0);
            $table->json('INFO_BARANGKELUAR')->nullable();
            $table->json('BIAYA_OPERASIONAL')->nullable();
            $table->json('SISA_STOK')->nullable();
            $table->timestamp('CLOSED_AT')->nullable();
            $table->foreignId('CLOSED_BY')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('CANCELLED_AT')->nullable();
            $table->foreignId('CANCELLED_BY')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tbl_keranjangbarangkeluar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('BARANG_KELUAR_ID')
                ->constrained('tbl_barangkeluar')
                ->cascadeOnDelete();
            $table->string('KD_NOTA_K', 20)->index();
            $table->foreignId('ID_BARANG')->nullable()
                ->constrained('barangs')
                ->nullOnDelete();
            $table->unsignedInteger('QTY');
            $table->unsignedInteger('SISA_QTY');
            $table->string('JENIS', 20);
            $table->string('NAMA_SATUAN', 100);
            $table->json('INFO_BARANG')->nullable();
            $table->timestamp('RETURNED_AT')->nullable();
            $table->timestamps();

            $table->unique(
                ['BARANG_KELUAR_ID', 'ID_BARANG', 'JENIS'],
                'barangkeluar_item_unit_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_keranjangbarangkeluar');
        Schema::dropIfExists('tbl_barangkeluar');
    }
};
