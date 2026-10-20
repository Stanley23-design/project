<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Runs after penjualan_kantors has been created.
    public function up(): void
    {
        Schema::table('penjualan_kantors', function (Blueprint $table) {
            $table->json('items')->nullable();
            $table->dropForeign(['barang_id']);
            $table->dropColumn([
                'barang_id',
                'qty',
                'jenis',
                'harga_jual',
                'disc_rp',
                'disc_1',
                'disc_2',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('penjualan_kantors', function (Blueprint $table) {
            $table->foreignId('barang_id')->constrained('barangs');
            $table->integer('qty');
            $table->enum('jenis', ['dus', 'pack', 'pcs']);
            $table->integer('harga_jual');
            $table->integer('disc_rp')->default(0);
            $table->integer('disc_1')->default(0);
            $table->integer('disc_2')->default(0);
            $table->dropColumn('items');
        });
    }
};
