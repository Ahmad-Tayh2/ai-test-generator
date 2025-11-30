<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageLog extends Model
{
    protected $fillable = [
        'user_id',
        'test_generation_job_id',
        'action',
        'files_count',
        'functions_count',
        'tokens_consumed',
        'cost',
        'details',
    ];

    protected $casts = [
        'cost' => 'decimal:4',
        'details' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function testGenerationJob(): BelongsTo
    {
        return $this->belongsTo(TestGenerationJob::class);
    }
}
