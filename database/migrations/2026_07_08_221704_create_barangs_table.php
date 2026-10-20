<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('barangs', function (Blueprint $table) {
            $table->id();
            $table->string('nama_barang');
            $table->unsignedBigInteger('id_satuan');
            $table->integer('qtystok');
            $table->integer('harga_modal');
            $table->integer('grand_total')->nullable();
            $table->timestamps();

            $table->foreign('id_satuan')->references('id')->on('satuans');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('barangs', function (Blueprint $table) {
            $table->dropForeign(['id_satuan']);
        });

        Schema::dropIfExists('barangs');
    }
};
