<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PlatformSettings
{
    public function get(): array
    {
        $stored = json_decode(DB::table('system_configurations')->where('key', 'monitoring')->value('value') ?? '{}', true);

        return ['allowed_hosts' => $stored['allowed_hosts'] ?? ['*'], 'environment_allowed_hosts' => config('monitoring.allowed_hosts'),
            'max_response_bytes' => min($stored['max_response_bytes'] ?? 2097152, config('monitoring.max_response_bytes')),
            'minimum_interval_seconds' => 60, 'maximum_timeout_seconds' => 30];
    }
}
