<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['outlets', 'barangs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('is_active')->default(true);
                $table->index(['is_active', 'id']);
            });
        }
    }

    public function down(): void
    {
        foreach (['outlets', 'barangs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['is_active', 'id']);
                $table->dropColumn('is_active');
            });
        }
    }
};
