<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('retur_barang_process_items', function (Blueprint $table) {
            $table->unsignedInteger('qty_terjual')->default(0)->after('qty');
            $table->unsignedInteger('qty_dikembalikan')->default(0)->after('qty_terjual');
        });

        Schema::create('penjualan_sales_retur_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penjualan_sales_id')
                ->constrained('penjualan_sales')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('retur_barang_process_item_id');
            $table->foreign(
                'retur_barang_process_item_id',
                'ps_retur_item_process_item_fk'
            )->references('id')
                ->on('retur_barang_process_items')
                ->restrictOnDelete();
            $table->foreignId('barang_id')->nullable()
                ->constrained('barangs')
                ->nullOnDelete();
            $table->unsignedInteger('qty');
            $table->string('jenis', 20);
            $table->string('nama_satuan', 100);
            $table->unsignedBigInteger('harga_jual');
            $table->unsignedBigInteger('disc_rp')->default(0);
            $table->decimal('disc_1', 5, 2)->default(0);
            $table->decimal('disc_2', 5, 2)->default(0);
            $table->unsignedBigInteger('nilai_disc_rp')->default(0);
            $table->unsignedBigInteger('nilai_disc_1')->default(0);
            $table->unsignedBigInteger('nilai_disc_2')->default(0);
            $table->unsignedBigInteger('total_harga');
            $table->json('info_barang')->nullable();
            $table->timestamps();

            $table->unique(
                ['penjualan_sales_id', 'retur_barang_process_item_id'],
                'ps_retur_item_sale_process_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penjualan_sales_retur_items');

        Schema::table('retur_barang_process_items', function (Blueprint $table) {
            $table->dropColumn(['qty_terjual', 'qty_dikembalikan']);
        });
    }
};
