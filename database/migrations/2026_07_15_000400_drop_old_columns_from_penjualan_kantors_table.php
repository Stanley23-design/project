<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Compatibility marker. The JSON conversion immediately before this
        // migration already removes the legacy item columns.
    }

    public function down(): void
    {
        // The conversion migration owns the rollback for those columns.
    }
};
