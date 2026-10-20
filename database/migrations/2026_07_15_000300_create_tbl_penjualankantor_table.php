<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Requires jenis_pembayarans from the previous day.
    public function up(): void
    {
        Schema::create('tbl_penjualankantor', function (Blueprint $table) {
            $table->id();
            $table->string('kd_nota_beli');
            $table->string('nama_user');
            $table->foreignId('jenis_pembayaran_id')->nullable()->constrained('jenis_pembayarans')->nullOnDelete();
            $table->integer('diskon_potongan')->nullable();
            $table->dateTime('tgl_cairkredit')->nullable();
            $table->dateTime('tgl_cairgiro')->nullable();
            $table->text('keterangan')->nullable();
            $table->json('bonus')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_penjualankantor');
    }
};
