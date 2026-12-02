<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('client_conduct_phrase_suggestions', function (Blueprint $table) {
            $table->id();
            $table->string('phrase', 150);
            $table->string('reason', 20);
            $table->unsignedSmallInteger('report_count')->default(0);
            $table->json('source_report_ids');
            $table->string('status', 20)->default('pending');
            $table->timestamps();

            $table->unique(['phrase', 'reason']);
            $table->index(['status', 'report_count']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_conduct_phrase_suggestions');
    }
};
