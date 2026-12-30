<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('satuans', function (Blueprint $table) {
            $table->boolean('custom_units')->default(false);
            $table->string('nama_dus', 50)->nullable();
            $table->string('nama_pack', 50)->nullable();
            $table->string('nama_pcs', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('satuans', function (Blueprint $table) {
            $table->dropColumn(['custom_units', 'nama_dus', 'nama_pack', 'nama_pcs']);
        });
    }
};
