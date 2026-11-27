<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('giro_hold_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('giro_hold_id')->constrained('giro_holds')->restrictOnDelete();
            $table->string('submission_token', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nama_user', 100);
            $table->dateTime('tanggal_pelunasan');
            $table->unsignedBigInteger('amount');
            $table->text('keterangan')->nullable();
            $table->timestamps();

            $table->index(['tanggal_pelunasan', 'giro_hold_id'], 'giro_hold_payments_date_hold_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('giro_hold_payments');
    }
};
