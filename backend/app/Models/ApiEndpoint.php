<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiEndpoint extends Model
{
    protected $fillable = ['project_id', 'name', 'url', 'method', 'headers', 'body', 'expected_status', 'interval_seconds', 'timeout_seconds', 'slow_threshold_ms', 'failure_threshold', 'active'];

    protected $hidden = ['headers', 'body'];

    protected function casts(): array
    {
        return ['headers' => 'encrypted:array', 'body' => 'encrypted', 'active' => 'boolean', 'next_check_at' => 'datetime', 'last_checked_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(MonitoringResult::class);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }
}
