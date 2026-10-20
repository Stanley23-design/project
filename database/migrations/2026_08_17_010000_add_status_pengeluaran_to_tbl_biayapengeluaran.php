<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_biayapengeluaran', function (Blueprint $table) {
            $table->string('STATUS_PENGELUARAN', 30)
                ->nullable()
                ->after('NAMA_ADMIN');
            $table->index('STATUS_PENGELUARAN', 'biayapengeluaran_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('tbl_biayapengeluaran', function (Blueprint $table) {
            $table->dropIndex('biayapengeluaran_status_index');
            $table->dropColumn('STATUS_PENGELUARAN');
        });
    }
};
