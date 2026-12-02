<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tickets', 'deleted_at')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        if (! $this->indexExists('tickets', 'tickets_retention_index')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->index(['status', 'resolved_at', 'deleted_at'], 'tickets_retention_index');
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists('tickets', 'tickets_retention_index')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->dropIndex('tickets_retention_index');
            });
        }

        if (Schema::hasColumn('tickets', 'deleted_at')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $indexes = Schema::getIndexes($table);

        foreach ($indexes as $definition) {
            if (($definition['name'] ?? null) === $index) {
                return true;
            }
        }

        return false;
    }
};
