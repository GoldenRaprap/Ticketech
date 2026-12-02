<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('scheduled_messages');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This migration removes an unused, never-deployed feature.
    }
};
