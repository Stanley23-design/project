<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penjualan_sales', function (Blueprint $table) {
            $table->id();
            $table->string('kd_nota_p', 25)->unique();
            $table->foreignId('barang_keluar_id')
                ->constrained('tbl_barangkeluar')
                ->restrictOnDelete();
            $table->string('kd_nota_k', 20)->index();
            $table->text('kd_nota_ps')->nullable();
            $table->foreignId('outlet_id')
                ->constrained('outlets')
                ->restrictOnDelete();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('nama_user', 100);
            $table->foreignId('wilayah_id')->nullable()
                ->constrained('wilayahs')
                ->nullOnDelete();
            $table->foreignId('supir_id')->nullable()
                ->constrained('karyawans')
                ->nullOnDelete();
            $table->foreignId('sales_id')->nullable()
                ->constrained('karyawans')
                ->nullOnDelete();
            $table->foreignId('helper_id')->nullable()
                ->constrained('karyawans')
                ->nullOnDelete();
            $table->foreignId('jenis_pembayaran_id')->nullable()
                ->constrained('jenis_pembayarans')
                ->nullOnDelete();
            $table->dateTime('tanggal_penjualan');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('diskon_potongan')->default(0);
            $table->decimal('ppn', 5, 2)->default(0);
            $table->unsignedBigInteger('nilai_ppn')->default(0);
            $table->unsignedBigInteger('total_bayar')->default(0);
            $table->decimal('intensif', 12, 2)->default(0);
            $table->date('tgl_cairkredit')->nullable();
            $table->date('tgl_cairgiro')->nullable();
            $table->dateTime('tgl_lunas')->nullable();
            $table->boolean('sts_lunas')->default(false);
            $table->boolean('sts_batal')->default(false);
            $table->boolean('sts_hold')->default(false);
            $table->boolean('sts_pajak')->default(false);
            $table->unsignedTinyInteger('sts_kirim')->default(0);
            $table->text('keterangan')->nullable();
            $table->json('info_penjualan')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['tanggal_penjualan', 'sts_batal']);
            $table->index(['outlet_id', 'sts_lunas']);
        });

        Schema::create('penjualan_sales_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penjualan_sales_id')
                ->constrained('penjualan_sales')
                ->cascadeOnDelete();
            $table->foreignId('barang_keluar_item_id')
                ->constrained('tbl_keranjangbarangkeluar')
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
                ['penjualan_sales_id', 'barang_keluar_item_id'],
                'penjualan_sales_route_item_unique'
            );
        });

        Schema::create('penjualan_sales_bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penjualan_sales_id')
                ->constrained('penjualan_sales')
                ->cascadeOnDelete();
            $table->foreignId('barang_keluar_item_id')
                ->constrained('tbl_keranjangbarangkeluar')
                ->restrictOnDelete();
            $table->foreignId('barang_id')->nullable()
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
                ['penjualan_sales_id', 'barang_keluar_item_id'],
                'penjualan_sales_bonus_route_item_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penjualan_sales_bonuses');
        Schema::dropIfExists('penjualan_sales_items');
        Schema::dropIfExists('penjualan_sales');
    }
};
