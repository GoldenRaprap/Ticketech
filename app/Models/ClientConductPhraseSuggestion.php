<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['phrase', 'reason', 'report_count', 'source_report_ids', 'status'])]
class ClientConductPhraseSuggestion extends Model
{
    protected function casts(): array
    {
        return [
            'report_count' => 'integer',
            'source_report_ids' => 'array',
        ];
    }
}
