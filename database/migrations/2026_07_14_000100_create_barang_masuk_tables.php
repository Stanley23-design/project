<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembelian_barangs', function (Blueprint $table) {
            $table->id();
            $table->string('kd_nota_p')->unique();
            $table->foreignId('distributor_id')
                ->constrained('distributors')
                ->restrictOnDelete();
            $table->json('items');
            $table->unsignedBigInteger('grand_total')->default(0);
            $table->json('bonus')->nullable();
            $table->timestamps();
        });

        Schema::create('tbl_belibarang', function (Blueprint $table) {
            $table->id();
            $table->string('kd_nota_p')->unique();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('nama_user');
            $table->foreignId('distributor_id')->nullable()
                ->constrained('distributors')
                ->nullOnDelete();
            $table->string('nama_distributor')->nullable();
            $table->json('info_distributor')->nullable();
            $table->foreignId('jenis_pembayaran_id')->nullable()
                ->constrained('jenis_pembayarans')
                ->nullOnDelete();
            $table->unsignedBigInteger('diskon_potongan')->nullable();
            $table->decimal('ppn', 5, 2)->default(0);
            $table->unsignedBigInteger('nilai_ppn')->default(0);
            $table->unsignedBigInteger('total_bayar')->default(0);
            $table->dateTime('tgl_cairkredit')->nullable();
            $table->dateTime('tgl_cairgiro')->nullable();
            $table->dateTime('tgl_lunas')->nullable();
            $table->boolean('sts_lunas')->default(false);
            $table->boolean('sts_batal')->default(false);
            $table->text('keterangan')->nullable();
            $table->json('bonus')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_belibarang');
        Schema::dropIfExists('pembelian_barangs');
    }
};
