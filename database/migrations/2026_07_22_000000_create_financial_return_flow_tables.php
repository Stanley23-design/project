<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_penjualankantor', function (Blueprint $table) {
            $table->dateTime('tgl_lunas')->nullable()->after('tgl_cairgiro');
            $table->boolean('sts_lunas')->default(false)->after('tgl_lunas');
            $table->boolean('sts_batal')->default(false)->after('sts_lunas');
        });

        Schema::create('financial_balances', function (Blueprint $table) {
            $table->id();
            $table->string('account_type', 20); // piutang | utang
            $table->string('source_type', 30); // penjualan_kantor | penjualan_sales | barang_masuk
            $table->unsignedBigInteger('source_id');
            $table->string('source_code', 40);
            $table->foreignId('outlet_id')->nullable()
                ->constrained('outlets')->nullOnDelete();
            $table->foreignId('distributor_id')->nullable()
                ->constrained('distributors')->nullOnDelete();
            $table->string('party_name')->nullable();
            $table->dateTime('transaction_date');
            $table->date('due_date')->nullable();
            $table->string('payment_type', 50)->nullable();
            $table->unsignedBigInteger('original_amount');
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->unsignedBigInteger('deduction_amount')->default(0);
            $table->unsignedBigInteger('remaining_amount');
            $table->string('status', 20)->default('belum_lunas');
            $table->json('source_snapshot')->nullable();
            $table->timestamps();

            $table->unique(['account_type', 'source_type', 'source_id'], 'financial_balance_source_unique');
            $table->index(['account_type', 'status', 'transaction_date'], 'financial_balance_status_index');
            $table->index(['outlet_id', 'account_type', 'status'], 'financial_balance_outlet_index');
            $table->index(['distributor_id', 'account_type', 'status'], 'financial_balance_distributor_index');
        });

        Schema::create('potong_notas', function (Blueprint $table) {
            $table->id();
            $table->string('kode_potong_nota', 40)->unique();
            $table->string('account_type', 20);
            $table->foreignId('financial_balance_id')
                ->constrained('financial_balances')->restrictOnDelete();
            $table->foreignId('retur_barang_id')->nullable()
                ->constrained('retur_barangs')->restrictOnDelete();
            $table->foreignId('retur_barang_process_id')->nullable()
                ->constrained('retur_barang_processes')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('nama_user', 100);
            $table->dateTime('tanggal_potong_nota');
            $table->unsignedBigInteger('total_amount');
            $table->string('status', 20)->default('posted');
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->index(['account_type', 'tanggal_potong_nota']);
        });

        Schema::create('potong_nota_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('potong_nota_id')
                ->constrained('potong_notas')->cascadeOnDelete();
            $table->foreignId('retur_barang_item_id')->nullable()
                ->constrained('retur_barang_items')->restrictOnDelete();
            $table->foreignId('retur_barang_process_item_id')->nullable()
                ->constrained('retur_barang_process_items')->restrictOnDelete();
            $table->foreignId('barang_id')->nullable()
                ->constrained('barangs')->nullOnDelete();
            $table->string('nama_barang');
            $table->unsignedInteger('qty');
            $table->string('jenis', 20);
            $table->string('nama_satuan', 100);
            $table->unsignedBigInteger('unit_amount');
            $table->unsignedBigInteger('total_amount');
            $table->timestamps();

            $table->index('retur_barang_item_id');
            $table->index('retur_barang_process_item_id');
        });

        Schema::create('pelunasans', function (Blueprint $table) {
            $table->id();
            $table->string('kode_pelunasan', 40)->unique();
            $table->foreignId('financial_balance_id')
                ->constrained('financial_balances')->restrictOnDelete();
            $table->foreignId('potong_nota_id')->nullable()->unique()
                ->constrained('potong_notas')->restrictOnDelete();
            $table->string('account_type', 20);
            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('nama_user', 100);
            $table->dateTime('tanggal_pelunasan');
            $table->string('metode', 40);
            $table->unsignedBigInteger('total_bayar');
            $table->unsignedBigInteger('saldo_sebelum');
            $table->unsignedBigInteger('saldo_sesudah');
            $table->boolean('pelunasan_penuh')->default(false);
            $table->string('status', 20)->default('posted');
            $table->text('keterangan')->nullable();
            $table->timestamps();

            $table->index(['account_type', 'tanggal_pelunasan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pelunasans');
        Schema::dropIfExists('potong_nota_items');
        Schema::dropIfExists('potong_notas');
        Schema::dropIfExists('financial_balances');

        Schema::table('tbl_penjualankantor', function (Blueprint $table) {
            $table->dropColumn(['tgl_lunas', 'sts_lunas', 'sts_batal']);
        });
    }
};
