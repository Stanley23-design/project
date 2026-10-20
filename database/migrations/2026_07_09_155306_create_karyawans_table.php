<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('karyawans', function (Blueprint $table) {
            $table->id();

            $table->string('nama_karyawan');

            $table->unsignedBigInteger('id_status_karyawan');
            $table->string('no_telp');

            $table->timestamps();

            $table->foreign('id_status_karyawan')->references('id')->on('status_karyawans');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('karyawans');
    }
};