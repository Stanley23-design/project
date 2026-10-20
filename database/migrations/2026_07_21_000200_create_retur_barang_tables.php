<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retur_barangs', function (Blueprint $table) {
            $table->id();
            $table->string('kode_retur', 30)->unique();
            $table->string('source_type', 20);
            $table->foreignId('penjualan_kantor_id')->nullable()
                ->constrained('penjualan_kantors')->restrictOnDelete();
            $table->foreignId('penjualan_sales_id')->nullable()
                ->constrained('penjualan_sales')->restrictOnDelete();
            $table->foreignId('barang_keluar_id')->nullable()
                ->constrained('tbl_barangkeluar')->restrictOnDelete();
            $table->foreignId('outlet_id')->nullable()
                ->constrained('outlets')->nullOnDelete();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('nama_user', 100);
            $table->dateTime('tanggal_retur');
            $table->string('metode_finansial', 30)->default('potong_nota');
            $table->string('status_finansial', 20)->default('diproses');
            $table->unsignedBigInteger('nilai_potong_nota')->default(0);
            $table->string('status', 20)->default('received');
            $table->text('catatan')->nullable();
            $table->json('info_source')->nullable();
            $table->timestamps();

            $table->index(['source_type', 'tanggal_retur']);
            $table->index(['status', 'status_finansial']);
        });

        Schema::create('retur_barang_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retur_barang_id')
                ->constrained('retur_barangs')->cascadeOnDelete();
            $table->foreignId('penjualan_sales_item_id')->nullable()
                ->constrained('penjualan_sales_items')->restrictOnDelete();
            $table->unsignedInteger('source_item_index')->nullable();
            $table->foreignId('barang_id')->nullable()
                ->constrained('barangs')->nullOnDelete();
            $table->string('nama_barang');
            $table->unsignedInteger('qty_dijual');
            $table->unsignedInteger('qty_retur');
            $table->unsignedInteger('qty_sisa');
            $table->string('jenis', 20);
            $table->string('nama_satuan', 100);
            $table->unsignedBigInteger('harga_satuan')->default(0);
            $table->unsignedBigInteger('nilai_retur')->default(0);
            $table->string('kondisi', 30)->default('baik');
            $table->string('alasan', 255);
            $table->json('info_barang')->nullable();
            $table->timestamps();

            $table->index(['barang_id', 'jenis']);
        });

        Schema::create('retur_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retur_barang_item_id')->unique()
                ->constrained('retur_barang_items')->cascadeOnDelete();
            $table->foreignId('barang_id')->nullable()
                ->constrained('barangs')->nullOnDelete();
            $table->string('kode_retur', 30)->index();
            $table->string('nama_barang');
            $table->string('jenis', 20);
            $table->string('nama_satuan', 100);
            $table->unsignedInteger('qty_diterima');
            $table->unsignedInteger('qty_sisa');
            $table->timestamps();

            $table->index(['barang_id', 'jenis', 'qty_sisa']);
        });

        Schema::create('retur_barang_processes', function (Blueprint $table) {
            $table->id();
            $table->string('kode_proses', 30)->unique();
            $table->foreignId('retur_barang_id')
                ->constrained('retur_barangs')->restrictOnDelete();
            $table->string('process_type', 30);
            $table->foreignId('outlet_id')->nullable()
                ->constrained('outlets')->nullOnDelete();
            $table->foreignId('distributor_id')->nullable()
                ->constrained('distributors')->nullOnDelete();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('nama_user', 100);
            $table->dateTime('tanggal_proses');
            $table->string('metode_finansial', 40)->nullable();
            $table->unsignedBigInteger('nilai_transaksi')->default(0);
            $table->string('status', 20)->default('active');
            $table->text('catatan')->nullable();
            $table->json('info_pihak')->nullable();
            $table->timestamps();

            $table->index(['process_type', 'tanggal_proses']);
        });

        Schema::create('retur_barang_process_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retur_barang_process_id')
                ->constrained('retur_barang_processes')->cascadeOnDelete();
            $table->foreignId('retur_stock_id')
                ->constrained('retur_stocks')->restrictOnDelete();
            $table->foreignId('barang_id')->nullable()
                ->constrained('barangs')->nullOnDelete();
            $table->string('nama_barang');
            $table->unsignedInteger('qty');
            $table->string('jenis', 20);
            $table->string('nama_satuan', 100);
            $table->unsignedBigInteger('harga_satuan')->default(0);
            $table->unsignedBigInteger('total_nilai')->default(0);
            $table->json('info_barang')->nullable();
            $table->timestamps();

            $table->unique(
                ['retur_barang_process_id', 'retur_stock_id'],
                'retur_process_stock_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retur_barang_process_items');
        Schema::dropIfExists('retur_barang_processes');
        Schema::dropIfExists('retur_stocks');
        Schema::dropIfExists('retur_barang_items');
        Schema::dropIfExists('retur_barangs');
    }
};
