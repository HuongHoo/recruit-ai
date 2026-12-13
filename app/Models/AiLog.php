<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Timing and token usage of one Gemini API call, used to report processing time and cost.
 */
class AiLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'succeeded' => 'boolean',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'total_tokens' => 'integer',
        ];
    }
}
