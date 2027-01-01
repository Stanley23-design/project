<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payment_closing_day_locks', function (Blueprint $table) {
            $table->date('closing_date')->primary();
        });

        Schema::create('payment_correction_audits', function (Blueprint $table) {
            $table->id();
            $table->string('payment_type', 30);
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('financial_balance_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name', 100);
            $table->json('before_values');
            $table->json('after_values');
            $table->timestamp('created_at');
            $table->index(['payment_type', 'payment_id']);
            $table->index(['financial_balance_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_correction_audits');
        Schema::dropIfExists('payment_closing_day_locks');
    }
};
