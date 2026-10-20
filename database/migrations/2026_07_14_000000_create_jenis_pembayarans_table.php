<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Payment types are required by the transaction metadata tables below.
    public function up(): void
    {
        Schema::create('jenis_pembayarans', function (Blueprint $table) {
            $table->id();
            $table->string('nama_jenis')->unique();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\DB::table('jenis_pembayarans')->insert([
            ['nama_jenis' => 'Cash', 'created_at' => now(), 'updated_at' => now()],
            ['nama_jenis' => 'Giro', 'created_at' => now(), 'updated_at' => now()],
            ['nama_jenis' => 'Transfer', 'created_at' => now(), 'updated_at' => now()],
            ['nama_jenis' => 'Kredit', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('jenis_pembayarans');
    }
};
