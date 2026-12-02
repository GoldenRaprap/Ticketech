<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();
        $phrases = [
            'claim your prize now',
            'guaranteed investment returns',
            'double your money today',
            'crypto giveaway',
        ];

        DB::table('client_conduct_phrases')->insert(
            array_map(fn (string $phrase): array => [
                'phrase' => $phrase,
                'reason' => 'spam',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ], $phrases),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('client_conduct_phrases')
            ->where('reason', 'spam')
            ->whereIn('phrase', [
                'claim your prize now',
                'guaranteed investment returns',
                'double your money today',
                'crypto giveaway',
            ])
            ->delete();
    }
};
