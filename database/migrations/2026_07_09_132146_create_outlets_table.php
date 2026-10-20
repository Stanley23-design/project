<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $table) {
            $table->id();

            $table->string('nama_outlet');

            $table->unsignedBigInteger('id_status_outlet');
            $table->unsignedBigInteger('id_wilayah');
            $table->integer('no_telp');

            $table->timestamps();

            $table->foreign('id_status_outlet')->references('id')->on('status_outlets');
            $table->foreign('id_wilayah')->references('id')->on('wilayahs');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlets');
    }
};