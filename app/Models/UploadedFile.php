<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UploadedFile extends Model
{
    protected $fillable = [
        'user_id',
        'original_filename',
        'stored_filename',
        'file_path',
        'language',
        'file_size',
        'estimated_functions',
        'mime_type',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function testGenerationJobs(): HasMany
    {
        return $this->hasMany(TestGenerationJob::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    public function sizeInMB(): float
    {
        return round($this->file_size / 1024 / 1024, 2);
    }
}
