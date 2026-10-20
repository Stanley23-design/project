<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penjualan_sales_item_bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penjualan_sales_item_id')
                ->constrained('penjualan_sales_items')
                ->cascadeOnDelete();
            $table->foreignId('barang_keluar_item_id')
                ->constrained('tbl_keranjangbarangkeluar')
                ->restrictOnDelete();
            $table->foreignId('barang_id')
                ->nullable()
                ->constrained('barangs')
                ->nullOnDelete();
            $table->unsignedInteger('qty');
            $table->string('jenis', 20);
            $table->string('nama_satuan', 100);
            $table->unsignedBigInteger('harga_snapshot')->default(0);
            $table->unsignedBigInteger('total_nilai')->default(0);
            $table->json('info_barang')->nullable();
            $table->timestamps();

            $table->unique(
                ['penjualan_sales_item_id', 'barang_keluar_item_id'],
                'penjualan_sales_item_bonus_line_unique'
            );
            $table->index('barang_keluar_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penjualan_sales_item_bonuses');
    }
};
