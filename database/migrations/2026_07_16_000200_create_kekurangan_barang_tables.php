<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_keranjangbarangkeluar', function (Blueprint $table) {
            $table->unsignedInteger('PHYSICAL_QTY')->nullable()->after('SISA_QTY');
        });

        Schema::create('kekurangan_barangs', function (Blueprint $table) {
            $table->id();
            $table->string('kode_kekurangan', 25)->unique();
            $table->foreignId('barang_keluar_id')
                ->unique()
                ->constrained('tbl_barangkeluar')
                ->restrictOnDelete();
            $table->string('kd_nota_k', 20)->index();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->dateTime('tanggal_rekonsiliasi');
            $table->string('status', 20)->default('open')->index();
            $table->text('catatan')->nullable();
            $table->json('info_kekurangan')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['tanggal_rekonsiliasi', 'status']);
        });

        Schema::create('kekurangan_barang_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kekurangan_barang_id')
                ->constrained('kekurangan_barangs')
                ->cascadeOnDelete();
            $table->foreignId('barang_keluar_item_id')
                ->constrained('tbl_keranjangbarangkeluar')
                ->restrictOnDelete();
            $table->foreignId('barang_id')->nullable()
                ->constrained('barangs')
                ->nullOnDelete();
            $table->unsignedInteger('expected_qty');
            $table->unsignedInteger('physical_qty');
            $table->unsignedInteger('shortage_qty');
            $table->unsignedInteger('resolved_qty')->default(0);
            $table->string('jenis', 20);
            $table->string('nama_satuan', 100);
            $table->json('info_barang')->nullable();
            $table->timestamps();

            $table->unique(
                ['kekurangan_barang_id', 'barang_keluar_item_id'],
                'kekurangan_route_item_unique'
            );
        });

        Schema::create('kekurangan_barang_resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')
                ->constrained('kekurangan_barang_items')
                ->cascadeOnDelete();
            $table->string('reference_code', 30);
            $table->string('resolution_type', 30)->index();
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('harga_jual')->default(0);
            $table->unsignedBigInteger('total_harga')->default(0);
            $table->foreignId('outlet_id')->nullable()
                ->constrained('outlets')
                ->nullOnDelete();
            $table->foreignId('sales_id')->nullable()
                ->constrained('karyawans')
                ->nullOnDelete();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('catatan')->nullable();
            $table->json('info_resolution')->nullable();
            $table->timestamps();

            $table->index(['item_id', 'resolution_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kekurangan_barang_resolutions');
        Schema::dropIfExists('kekurangan_barang_items');
        Schema::dropIfExists('kekurangan_barangs');

        Schema::table('tbl_keranjangbarangkeluar', function (Blueprint $table) {
            $table->dropColumn('PHYSICAL_QTY');
        });
    }
};
