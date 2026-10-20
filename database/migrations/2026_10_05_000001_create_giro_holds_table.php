<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pelunasans', function (Blueprint $table) {
            $table->string('metode_pembayaran', 20)->nullable()->after('metode');
        });

        Schema::create('giro_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_balance_id')
                ->constrained('financial_balances')->restrictOnDelete();
            $table->foreignId('pelunasan_id')->nullable()->unique()
                ->constrained('pelunasans')->restrictOnDelete();
            $table->string('origin_type', 30);
            $table->unsignedBigInteger('origin_id');
            $table->string('account_type', 20);
            $table->string('no_giro', 100)->nullable();
            $table->unsignedBigInteger('amount');
            $table->dateTime('issued_at');
            $table->date('clearing_date')->nullable();
            $table->timestamps();

            $table->unique(['origin_type', 'origin_id'], 'giro_holds_origin_unique');
            $table->index(['account_type', 'clearing_date'], 'giro_holds_account_clearing_index');
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('giro_holds');

        Schema::table('pelunasans', function (Blueprint $table) {
            $table->dropColumn('metode_pembayaran');
        });
    }
};
