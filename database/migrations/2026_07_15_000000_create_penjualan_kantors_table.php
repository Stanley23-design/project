<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Base table: must run before conversion and total-field migrations.
    public function up(): void
    {
        Schema::create('penjualan_kantors', function (Blueprint $table) {
            $table->id();
            $table->string('kd_nota_beli');
            $table->dateTime('tanggal_penjualan');
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('barang_id')->constrained('barangs');
            $table->integer('qty');
            $table->enum('jenis', ['dus', 'pack', 'pcs']);
            $table->integer('harga_jual');
            $table->integer('disc_rp')->default(0);
            $table->integer('disc_1')->default(0);
            $table->integer('disc_2')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penjualan_kantors');
    }
};
